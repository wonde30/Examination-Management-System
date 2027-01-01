<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Examination;
use App\Models\ExaminationEligibility;
use App\Models\ExaminationRevision;
use App\Models\User;
use App\Support\AuthoringInput as Input;
use App\Support\NetworkAddresses;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

final class ExaminationAuthoring
{
    public function __construct(private ExaminationAccess $access, private ControlPlane $control, private AuditService $audit) {}

    public function rules(bool $update = false): array
    {
        $required = $update ? 'sometimes' : 'required';

        return ['title' => $required.'|string|max:255', 'instructions' => $required.'|string|max:30000', 'examination_type_id' => $required.'|integer|exists:examination_types,id',
            'starts_at' => $required.'|date_format:Y-m-d\TH:i:s\Z', 'ends_at' => $required.'|date_format:Y-m-d\TH:i:s\Z',
            'duration_seconds' => $required.'|integer|min:1|max:86400', 'attempt_limit' => $required.'|integer|min:1|max:100', 'question_order' => $required.'|in:fixed,random',
            'weight_percent' => $required.'|numeric|decimal:0,4|gt:0|max:100', 'grading_scale_id' => 'nullable|integer|exists:grading_scales,id', 'rounding_places' => $required.'|integer|min:0|max:4',
            'allowed_ip_cidrs' => 'sometimes|nullable|array|max:64', 'allowed_ip_cidrs.*' => 'sometimes|string|max:64'];
    }

    private function validateSettings(array $d, int $offering): array
    {
        $type = DB::table('examination_types')->where('id', $d['examination_type_id'])->firstOrFail();
        if (! $type->is_active) {
            Input::fail('examination_type_id', 'Select an active examination type.');
        }
        $o = DB::table('course_offerings')->where('id', $offering)->firstOrFail();
        if ($o->status !== 'active') {
            Input::fail('course_offering_id', 'Select an active course offering.');
        }
        $section = DB::table('sections')->where('id', $o->section_id)->firstOrFail();
        if (! $section->is_active || ! DB::table('programs')->where('id', $section->program_id)->value('is_active') || ! DB::table('courses')->where('id', $o->course_id)->value('is_active')) {
            Input::fail('course_offering_id', 'The course, section and program must be active.');
        }
        $semester = DB::table('semesters')->where('id', $o->semester_id)->firstOrFail();
        $start = CarbonImmutable::parse($d['starts_at'], 'UTC');
        $end = CarbonImmutable::parse($d['ends_at'], 'UTC');
        if ($end <= $start || $d['duration_seconds'] > $start->diffInSeconds($end)) {
            Input::fail('ends_at', 'Availability must be positive and at least as long as the duration.');
        }
        if ($start->toDateString() < $semester->starts_on || $end->toDateString() > $semester->ends_on) {
            Input::fail('starts_at', 'The examination window must fall within the offering semester.');
        }
        $rules = DB::table('system_settings')->where('key', 'examination.rules')->value('value');
        $rules = $rules ? json_decode($rules, true, flags: JSON_THROW_ON_ERROR) : [];
        if (isset($rules['max_duration_seconds']) && $d['duration_seconds'] > $rules['max_duration_seconds']) {
            Input::fail('duration_seconds', 'Duration exceeds configured examination rules.');
        }
        if (isset($rules['max_attempt_limit']) && $d['attempt_limit'] > $rules['max_attempt_limit']) {
            Input::fail('attempt_limit', 'Attempt limit exceeds configured examination rules.');
        }
        $d['allowed_ip_cidrs'] = $this->encodeCidrs($d['allowed_ip_cidrs'] ?? null);
        $d['starts_at'] = $start->format('Y-m-d H:i:s.u');
        $d['ends_at'] = $end->format('Y-m-d H:i:s.u');

        return $d;
    }

    /** Optional lab allowlist: null/[] stored as NULL, otherwise validated JSON array of addresses/CIDR blocks. */
    private function encodeCidrs(mixed $list): ?string
    {
        if (is_string($list)) {
            return $list === '' ? null : $list;
        }
        $list = $list ?? [];
        if (! is_array($list)) {
            Input::fail('allowed_ip_cidrs', 'Provide an optional list of lab addresses or CIDR blocks.');
        }
        $normalized = [];
        foreach ($list as $entry) {
            $entry = trim((string) $entry);
            if ($entry === '') {
                continue;
            }
            if (! NetworkAddresses::valid($entry)) {
                Input::fail('allowed_ip_cidrs', 'Each allowlist entry must be a valid IPv4/IPv6 address or CIDR block.');
            }
            $normalized[] = $entry;
        }

        return $normalized === [] ? null : json_encode($normalized, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
    }

    public function create(User $u, array $d): array
    {
        app(AccessControl::class)->require($u, 'examinations.manage');
        $d = Input::data($d, ['course_offering_id' => 'required|integer|exists:course_offerings,id', 'code' => 'required|string|max:60', ...$this->rules()]);

        return $this->control->run($u, 'examinations.manage', function ($actor) use ($d) {
            $o = $this->access->offering($actor, 'examinations.manage', (int) $d['course_offering_id']);
            $settings = $d;
            unset($settings['course_offering_id'],$settings['code']);
            $settings = $this->validateSettings($settings, $o->id);
            $id = DB::table('examinations')->insertGetId(['course_offering_id' => $o->id, 'code' => $d['code'], 'created_by' => $actor->id, 'created_at' => now(), 'updated_at' => now()]);
            $revision = DB::table('examination_revisions')->insertGetId(['examination_id' => $id, 'revision_no' => 1, 'status' => 'draft', ...$settings, 'created_at' => now(), 'updated_at' => now()]);
            $this->audit->record('examinations.created', Examination::query()->findOrFail($id), $actor, [], ['revision_id' => $revision]);

            return ['examination_id' => $id, 'revision' => $this->revision($revision)];
        });
    }

    public function revision(int $id): array
    {
        $v = (array) DB::table('examination_revisions')->where('id', $id)->firstOrFail();
        $v['questions'] = DB::table('examination_questions')->where('examination_revision_id', $id)->orderBy('position')->get(['id', 'question_version_id', 'position', 'max_mark'])->all();
        $v['total_marks'] = DB::table('examination_questions')->where('examination_revision_id', $id)->selectRaw('COALESCE(SUM(max_mark),0) AS total')->value('total');
        $v['allowed_ip_cidrs'] = $v['allowed_ip_cidrs'] === null ? null : (json_decode((string) $v['allowed_ip_cidrs'], true) ?? []);

        return $v;
    }

    public function authorizedRevision(User $u, string $permission, int $id): object
    {
        app(AccessControl::class)->require($u, $permission);
        $v = DB::table('examination_revisions')->where('id', $id)->firstOrFail();
        $this->access->exam($u, $permission, $v->examination_id);

        // Re-read after the identity lock; use a current read under MySQL REPEATABLE READ.
        if (DB::transactionLevel() > 0) {
            $v = DB::table('examination_revisions')->where('id', $id)->lockForUpdate()->firstOrFail();
        }

        return $v;
    }

    private function current(object $v, array $d, bool $draft = false): void
    {
        if ($v->updated_at !== $d['expected_updated_at']) {
            abort(409, 'Revision changed. Reload and use its current expected_updated_at.');
        }
        if ((int) DB::table('examination_revisions')->where('examination_id', $v->examination_id)->max('revision_no') !== $v->revision_no) {
            abort(409, 'Only the latest revision may change.');
        }
        if ($draft && $v->status !== 'draft') {
            abort(409, 'Reviewed or released revisions are immutable. Create a new draft revision.');
        }
    }

    private function noAttempts(int $id): void
    {
        if (DB::table('examination_attempts')->where('examination_revision_id', $id)->lockForUpdate()->first()) {
            abort(409, 'Attempts exist; this operation cannot alter their paper.');
        }
    }

    private function stamp(object $v): string
    {
        $old = CarbonImmutable::parse($v->updated_at, 'UTC');
        $now = CarbonImmutable::now('UTC');

        return ($now <= $old ? $old->addMicrosecond() : $now)->format('Y-m-d H:i:s.u');
    }

    public function update(User $u, int $id, array $d): array
    {
        app(AccessControl::class)->require($u, 'examinations.manage');
        $d = Input::data($d, ['expected_updated_at' => 'present|nullable|string|max:30', ...$this->rules(true)]);

        return $this->control->run($u, 'examinations.manage', function ($actor) use ($id, $d) {
            $v = $this->authorizedRevision($actor, 'examinations.manage', $id);
            $this->current($v, $d, true);
            $this->noAttempts($id);
            $exam = $this->access->exam($actor, 'examinations.manage', $v->examination_id);
            $new = array_intersect_key((array) $v, $this->rules());
            unset($d['expected_updated_at']);
            $new = array_replace($new, $d);
            foreach (['starts_at', 'ends_at'] as $field) {
                $new[$field] = CarbonImmutable::parse($new[$field], 'UTC')->format('Y-m-d\TH:i:s\Z');
            }
            $new = $this->validateSettings($new, $exam->course_offering_id);
            DB::table('examination_revisions')->where('id', $id)->update([...$new, 'updated_at' => $this->stamp($v)]);
            $this->audit->record('examinations.draft_updated', ExaminationRevision::query()->findOrFail($id), $actor, [], ['revision_id' => $id]);

            return $this->revision($id);
        });
    }

    public function paper(User $u, int $id, array $d): array
    {
        app(AccessControl::class)->require($u, 'examinations.manage');
        $d = Input::data($d, ['expected_updated_at' => 'present|nullable|string|max:30', 'questions' => 'required|array|min:1|max:300', 'questions.*' => 'required|array:question_version_id,max_mark', 'questions.*.question_version_id' => 'required|integer|min:1|distinct', 'questions.*.max_mark' => 'required|numeric|decimal:0,4|gt:0|max:1000000']);
        if (! array_is_list($d['questions'])) {
            Input::fail('questions', 'Provide an ordered list.');
        }

        return $this->control->run($u, 'examinations.manage', function ($actor) use ($id, $d) {
            $v = $this->authorizedRevision($actor, 'examinations.manage', $id);
            $this->current($v, $d, true);
            $this->noAttempts($id);
            $exam = $this->access->exam($actor, 'examinations.manage', $v->examination_id);
            $course = DB::table('course_offerings')->where('id', $exam->course_offering_id)->value('course_id');
            $seen = [];
            foreach ($d['questions'] as $item) {
                $version = DB::table('question_versions')->where('id', $item['question_version_id'])->firstOrFail();
                $q = $this->access->question($actor, 'question_bank.view', $version->question_id);
                $cat = DB::table('question_categories')->where('id', $q->question_category_id)->firstOrFail();
                if ($q->status !== 'active' || $cat->course_id !== $course || in_array($q->id, $seen)) {
                    Input::fail('questions', 'Use distinct active questions from the offering course.');
                }
                app(QuestionBank::class)->assertComplete((int) $version->id);
                $seen[] = $q->id;
            }
            DB::table('examination_questions')->where('examination_revision_id', $id)->delete();
            foreach ($d['questions'] as $i => $item) {
                DB::table('examination_questions')->insert(['examination_revision_id' => $id, 'position' => $i + 1, ...$item]);
            }
            DB::table('examination_revisions')->where('id', $id)->update(['updated_at' => $this->stamp($v)]);
            $this->audit->record('examinations.paper_prepared', ExaminationRevision::query()->findOrFail($id), $actor, [], ['question_count' => count($d['questions'])]);

            return $this->revision($id);
        });
    }

    public function transition(User $u, int $id, string $action, array $d): array
    {
        $permission = match ($action) {
            'review' => 'examinations.review','schedule','publish','unpublish','cancel' => 'examinations.release',default => 'examinations.manage'
        };
        $rules = ['expected_updated_at' => 'present|nullable|string|max:30'];
        if ($action === 'review') {
            $rules += ['decision' => 'required|in:approve,reject,request_changes', 'comments' => 'nullable|string|max:5000'];
        }
        $d = Input::data($d, $rules);

        return $this->control->run($u, $permission, function ($actor) use ($id, $action, $d, $permission) {
            $v = $this->authorizedRevision($actor, $permission, $id);
            $this->current($v, $d);
            $exam = $this->access->exam($actor, $permission, $v->examination_id);
            $new = $v->status;
            if ($action === 'submit') {
                $this->current($v, $d, true);
                $this->noAttempts($id);
                if (! DB::table('examination_questions')->where('examination_revision_id', $id)->lockForUpdate()->first()) {
                    Input::fail('questions', 'Prepare a nonempty paper before submission.');
                }
                $settings = array_intersect_key((array) $v, $this->rules());
                foreach (['starts_at', 'ends_at'] as $f) {
                    $settings[$f] = CarbonImmutable::parse($settings[$f], 'UTC')->format('Y-m-d\TH:i:s\Z');
                }
                $this->validateSettings($settings, $exam->course_offering_id);
                if (CarbonImmutable::parse($v->ends_at, 'UTC') <= now('UTC')) {
                    Input::fail('ends_at', 'The examination window has already ended.');
                }
                foreach (DB::table('examination_questions')->where('examination_revision_id', $id)->pluck('question_version_id') as $qid) {
                    app(QuestionBank::class)->assertComplete((int) $qid);
                }
                $new = 'in_review';
            } elseif ($action === 'review') {
                if ($v->status !== 'in_review') {
                    abort(409, 'Only an in-review revision can receive a decision.');
                }
                $edited = DB::table('audit_logs')->where('actor_id', $actor->id)->where('subject_table', 'examination_revisions')->where('subject_key', (string) $id)->whereIn('action', ['examinations.draft_updated', 'examinations.paper_prepared', 'examinations.revision_created'])->exists();
                if ($exam->created_by === $actor->id || $edited) {
                    abort(403, 'An independent reviewer is required.');
                }
                if ($d['decision'] !== 'approve' && empty($d['comments'])) {
                    Input::fail('comments', 'Explain rejection or requested changes.');
                }
                DB::table('examination_reviews')->insert(['examination_revision_id' => $id, 'reviewer_id' => $actor->id, 'decision' => $d['decision'], 'comments' => $d['comments'] ?? null, 'reviewed_at' => now()]);
                $new = $d['decision'] === 'approve' ? 'approved' : 'rejected';
            } elseif (in_array($action, ['schedule', 'publish'], true)) {
                $settings = array_intersect_key((array) $v, $this->rules());
                foreach (['starts_at', 'ends_at'] as $f) {
                    $settings[$f] = CarbonImmutable::parse($settings[$f], 'UTC')->format('Y-m-d\TH:i:s\Z');
                }
                $this->validateSettings($settings, $exam->course_offering_id);

                if (! in_array($v->status, ['approved', 'scheduled', 'unpublished'], true)) {
                    abort(409, 'Release requires an approved revision.');
                }
                if (! DB::table('examination_reviews')->where('examination_revision_id', $id)->where('decision', 'approve')->exists()) {
                    abort(409, 'An independent approval record is required.');
                }
                if (CarbonImmutable::parse($v->ends_at, 'UTC') <= now('UTC')) {
                    Input::fail('ends_at', 'Cannot release an expired examination.');
                }
                if ($action === 'schedule' && CarbonImmutable::parse($v->starts_at, 'UTC') <= now('UTC')) {
                    Input::fail('starts_at', 'Scheduling requires a future start. Use publish for a current window.');
                }
                $this->noAttempts($id);
                $new = $action === 'schedule' ? 'scheduled' : 'published';
            } elseif ($action === 'unpublish') {
                if (! in_array($v->status, ['scheduled', 'published'], true)) {
                    abort(409, 'Only a released revision can be unpublished.');
                }
                $this->noAttempts($id);
                $new = 'unpublished';
            } elseif ($action === 'cancel') {
                if (in_array($v->status, ['cancelled', 'superseded'], true)) {
                    abort(409, 'This revision is already closed.');
                }
                $this->noAttempts($id);
                $new = 'cancelled';
            } else {
                abort(404);
            }
            DB::table('examination_revisions')->where('id', $id)->update(['status' => $new, 'updated_at' => $this->stamp($v)]);
            if (in_array($action, ['schedule', 'publish', 'unpublish', 'cancel'], true)) {
                app(NotificationDispatch::class)->examination($id, $action);
            }
            $this->audit->record('examinations.'.$action, ExaminationRevision::query()->findOrFail($id), $actor, ['status' => $v->status], ['status' => $new]);

            return $this->revision($id);
        });
    }

    public function clone(User $u, int $id, array $d): array
    {
        app(AccessControl::class)->require($u, 'examinations.manage');
        $d = Input::data($d, ['expected_updated_at' => 'present|nullable|string|max:30']);

        return $this->control->run($u, 'examinations.manage', function ($actor) use ($id, $d) {
            $v = $this->authorizedRevision($actor, 'examinations.manage', $id);
            $this->current($v, $d);
            if (! in_array($v->status, ['rejected', 'approved', 'unpublished'], true)) {
                abort(409, 'Clone a rejected, approved or unpublished revision.');
            }
            $exam = $this->access->exam($actor, 'examinations.manage', $v->examination_id);
            $revisionIds = DB::table('examination_revisions')->where('examination_id', $exam->id)->pluck('id');
            if (DB::table('examination_attempts')->whereIn('examination_revision_id', $revisionIds)->lockForUpdate()->first()) {
                abort(409, 'This examination already has attempts.');
            }
            $new = (array) $v;
            unset($new['id']);
            $new['revision_no']++;
            $new['status'] = 'draft';
            $new['created_at'] = $new['updated_at'] = $this->stamp($v);
            $newId = DB::table('examination_revisions')->insertGetId($new);
            foreach (DB::table('examination_questions')->where('examination_revision_id', $id)->orderBy('position')->get() as $q) {
                $a = (array) $q;
                unset($a['id']);
                $a['examination_revision_id'] = $newId;
                DB::table('examination_questions')->insert($a);
            }
            DB::table('examination_revisions')->where('id', $id)->update(['status' => 'superseded', 'updated_at' => $this->stamp($v)]);
            $this->audit->record('examinations.revision_created', ExaminationRevision::query()->findOrFail($newId), $actor, [], ['source_revision_id' => $id, 'revision_no' => $new['revision_no']]);

            return $this->revision($newId);
        });
    }

    public function eligibility(User $u, int $examId, array $d): array
    {
        app(AccessControl::class)->require($u, 'eligibility.manage');
        $d = Input::data($d, ['course_enrollment_id' => 'required|integer|exists:course_enrollments,id', 'status' => 'required|in:eligible,ineligible', 'reason' => 'nullable|string|max:3000', 'override_reason' => 'nullable|string|max:3000']);
        if ($d['status'] === 'ineligible' && empty($d['reason'])) {
            Input::fail('reason', 'Explain an ineligibility decision.');
        }

        return $this->control->run($u, 'eligibility.manage', function ($actor) use ($examId, $d) {
            $e = $this->access->exam($actor, 'eligibility.manage', $examId);
            $enrollment = DB::table('course_enrollments')->where('id', $d['course_enrollment_id'])->firstOrFail();
            if ($enrollment->course_offering_id !== $e->course_offering_id) {
                Input::fail('course_enrollment_id', 'Enrollment must belong to this examination offering.');
            }
            if ($d['status'] === 'eligible') {
                if ($enrollment->status !== 'active' || ! DB::table('users')->where('id', $enrollment->student_id)->value('is_active')) {
                    Input::fail('course_enrollment_id', 'Only an active enrolled student may become eligible.');
                }
                $offering = DB::table('course_offerings')->where('id', $e->course_offering_id)->firstOrFail();
                $program = DB::table('sections')->where('id', $offering->section_id)->value('program_id');
                if ($offering->status !== 'active' || ! DB::table('sections')->where('id', $offering->section_id)->value('is_active') || ! DB::table('programs')->where('id', $program)->value('is_active') || ! DB::table('courses')->where('id', $offering->course_id)->value('is_active')) {
                    Input::fail('course_enrollment_id', 'The offering and its academic context must be active.');
                }

                $member = DB::table('section_memberships')->join('student_program_enrollments', 'student_program_enrollments.id', '=', 'section_memberships.student_program_enrollment_id')
                    ->where('student_id', $enrollment->student_id)->where('program_id', $program)->where('student_program_enrollments.status', 'active')->where('section_id', $offering->section_id)->where('semester_id', $offering->semester_id)->exists();
                if (! $member) {
                    Input::fail('course_enrollment_id', 'An active matching admission and section membership are required.');
                }
            }
            $old = DB::table('examination_eligibilities')->where('examination_id', $examId)->where('course_enrollment_id', $enrollment->id)->first();
            $frozen = false;
            if ($old && DB::table('examination_attempts')->where('examination_eligibility_id', $old->id)->lockForUpdate()->first()) {
                $frozen = true;
                // Once the student has started an attempt for this examination, the decision is frozen.
                // Only a global examinations.manage actor supplying an explicit reason may override, and the reason is audited.
                $override = trim((string) ($d['override_reason'] ?? '')) !== '' && app(AccessControl::class)->global($actor, 'examinations.manage');
                if (! $override) {
                    abort(409, 'Eligibility is frozen: the student already has a recorded attempt. Provide an override reason with global examinations.manage authority.');
                }
            }
            $values = ['status' => $d['status'], 'reason' => $d['reason'] ?? null, 'decided_by' => $actor->id, 'decided_at' => now()];
            if ($old) {
                $id = $old->id;
                DB::table('examination_eligibilities')->where('id', $id)->update($values);
            } else {
                $id = DB::table('examination_eligibilities')->insertGetId(['examination_id' => $examId, 'course_enrollment_id' => $enrollment->id, ...$values]);
            }
            if ($d['status'] === 'eligible') {
                $released = DB::table('examination_revisions')->where('examination_id', $examId)->whereIn('status', ['scheduled', 'published'])->orderByDesc('revision_no')->first();
                if ($released) {
                    app(NotificationDispatch::class)->examination($released->id, 'eligible');
                }
            }
            $this->audit->record('examinations.eligibility_decided', ExaminationEligibility::query()->findOrFail($id), $actor, [], [], ['status' => $d['status'], 'frozen_override' => $frozen, 'override_reason' => $frozen ? ($d['override_reason'] ?? null) : null]);

            return (array) DB::table('examination_eligibilities')->where('id', $id)->firstOrFail();
        });
    }
}
