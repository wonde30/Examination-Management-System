<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\ExaminationAttempt;
use App\Models\User;
use App\Support\AuthoringInput as Input;
use App\Support\NetworkAddresses;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

final class ExaminationAttempts
{
    public function __construct(private StudentExaminationAccess $access, private AttemptPresenter $presenter, private AuditService $audit) {}

    public function start(User $u, int $examId, array $d): array
    {
        $this->access->require($u, 'delivery.start');
        $d = Input::data($d, ['expected_attempt_count' => 'required|integer|min:0|max:100']);

        return DB::transaction(function () use ($u, $examId, $d) {
            $actor = $this->access->fresh($u, 'delivery.start');
            // Shared protocol with Batch 3: identity first, then eligibility/revision. No global control-plane lock.
            $exam = DB::table('examinations')->where('id', $examId)->lockForUpdate()->firstOrFail();
            $elig = DB::table('examination_eligibilities')->where('examination_id', $examId)->whereIn('course_enrollment_id', DB::table('course_enrollments')->where('student_id', $actor->id)->select('id'))->lockForUpdate()->firstOrFail();
            $revision = DB::table('examination_revisions')->where('examination_id', $examId)->orderByDesc('revision_no')->lockForUpdate()->firstOrFail();
            $attempts = DB::table('examination_attempts')->where('examination_eligibility_id', $elig->id)->orderBy('attempt_no')->lockForUpdate()->get();
            $live = $attempts->where('status', 'in_progress')->values();
            if ($live->count() > 1) {
                abort(409, 'Multiple live legacy attempts need administrative review.');
            }
            if ($live->isNotEmpty()) {
                $a = $live->first();
                $this->expire($a, $actor);
                if ($a->status !== 'in_progress') {
                    return ['accepted' => false, 'reason' => 'deadline_elapsed', 'resumed' => true, 'attempt' => $this->presenter->receipt($a)];
                }
                $bound = DB::table('examination_revisions')->where('id', $a->examination_revision_id)->firstOrFail();
                $this->guardLab($bound);
                $this->access->context($actor, $elig, $exam, $bound);
                $this->window($bound);

                return ['accepted' => true, 'resumed' => true, 'attempt' => $this->presenter->receipt($a)];
            }
            $this->access->context($actor, $elig, $exam, $revision);
            $this->window($revision);
            $this->guardLab($revision);
            if ($attempts->count() !== (int) $d['expected_attempt_count']) {
                abort(409, 'Attempt count changed. Refresh before starting another attempt.');
            }
            if ($attempts->count() >= $revision->attempt_limit) {
                abort(409, 'Attempt limit reached.');
            }
            $paper = DB::table('examination_questions')->where('examination_revision_id', $revision->id)->orderBy('position')->get();
            if ($paper->isEmpty()) {
                abort(409, 'Released paper is empty.');
            }
            foreach ($paper as $q) {
                app(QuestionBank::class)->assertComplete($q->question_version_id);
            }
            // Read the clock AFTER lock waits and validation. The client never supplies timing fields.
            $now = CarbonImmutable::now('UTC');
            $this->window($revision, $now);
            $deadline = $now->addSeconds($revision->duration_seconds)->min(CarbonImmutable::parse($revision->ends_at, 'UTC'));
            $ip = (string) (request()->ip() ?? '');
            $userAgent = mb_substr((string) (request()->userAgent() ?? ''), 0, 1024);
            $id = DB::table('examination_attempts')->insertGetId(['examination_eligibility_id' => $elig->id, 'examination_revision_id' => $revision->id, 'attempt_no' => 1 + (int) ($attempts->max('attempt_no') ?? 0), 'started_at' => $now->format('Y-m-d H:i:s.u'), 'deadline_at' => $deadline->format('Y-m-d H:i:s.u'), 'status' => 'in_progress', 'started_ip_address' => $ip !== '' ? $ip : null, 'started_user_agent' => $userAgent !== '' ? $userAgent : null]);
            $questions = $paper->all();
            if ($revision->question_order === 'random') {
                for ($i = count($questions) - 1; $i > 0; $i--) {
                    $j = random_int(0, $i);
                    [$questions[$i],$questions[$j]] = [$questions[$j], $questions[$i]];
                }
            }
            foreach ($questions as $i => $q) {
                DB::table('attempt_questions')->insert(['examination_attempt_id' => $id, 'examination_question_id' => $q->id, 'position' => $i + 1]);
            }
            $this->audit->record('attempts.started', ExaminationAttempt::query()->findOrFail($id), $actor, [], [], ['attempt_no' => 1 + (int) ($attempts->max('attempt_no') ?? 0), 'question_count' => count($questions), ...$this->integrityMeta(null)]);

            return ['accepted' => true, 'resumed' => false, 'attempt' => $this->presenter->receipt(DB::table('examination_attempts')->where('id', $id)->firstOrFail())];
        }, 3);
    }

    public function read(User $u, int $id): array
    {
        $this->access->require($u, 'delivery.view');

        return DB::transaction(function () use ($u, $id) {
            $actor = $this->access->fresh($u, 'delivery.view');
            $a = $this->access->owned($actor, $id, true);
            $this->expire($a, $actor);
            if ($a->status !== 'in_progress') {
                return $this->presenter->receipt($a);
            }
            $this->access->require($actor, 'delivery.respond');
            $this->activeContext($actor, $a);

            $live = $this->presenter->live($a);
            $this->expire($a, $actor);
            if ($a->status === 'in_progress') {
                // Routine 30-second polling polls must not flood audit_logs; flag client drift only.
                $meta = $this->integrityMeta($a);
                if ($meta['ip_changed'] || $meta['user_agent_changed']) {
                    $this->audit->record('attempts.read', ExaminationAttempt::query()->findOrFail($id), $actor, [], [], $meta);
                }

                return $live;
            }

            return $this->presenter->receipt($a);
        }, 3);
    }

    public function save(User $u, int $id, array $d): array
    {
        $this->access->require($u, 'delivery.respond');
        $d = Input::data($d, ['answers' => 'required|array|min:1|max:50', 'answers.*' => 'required|array:attempt_question_id,expected_save_revision,answer', 'answers.*.attempt_question_id' => 'required|integer|min:1|distinct', 'answers.*.expected_save_revision' => 'required|integer|min:0|max:4294967294', 'answers.*.answer' => 'present']);
        if (! array_is_list($d['answers'])) {
            Input::fail('answers', 'Provide an ordered answer list.');
        }

        return DB::transaction(function () use ($u, $id, $d) {
            $actor = $this->access->fresh($u, 'delivery.respond');
            $a = $this->access->owned($actor, $id, true);
            $this->expire($a, $actor);
            if ($a->status === 'auto_submitted') {
                return ['accepted' => false, 'reason' => 'deadline_elapsed', 'attempt' => $this->presenter->receipt($a), 'saved' => []];
            }
            if ($a->status !== 'in_progress') {
                abort(409, 'This attempt is closed.');
            }
            $this->activeContext($actor, $a);
            if ($this->hasGrades($id)) {
                abort(409, 'A legacy in-progress attempt already has grades. Review its state before changing responses.');
            }
            $plan = [];
            foreach ($d['answers'] as $input) {
                $aq = DB::table('attempt_questions')->where('id', $input['attempt_question_id'])->where('examination_attempt_id', $id)->firstOrFail();
                $pq = DB::table('examination_questions')->where('id', $aq->examination_question_id)->firstOrFail();
                $v = DB::table('question_versions')->where('id', $pq->question_version_id)->firstOrFail();
                $type = DB::table('question_types')->where('id', $v->question_type_id)->value('code');
                $answer = app(AttemptAnswers::class)->normalize($v->id, $type, $input['answer']);
                $old = DB::table('responses')->where('attempt_question_id', $aq->id)->lockForUpdate()->first();
                $revision = $old?->save_revision ?? 0;
                $same = $old && $this->presenter->answer($old->id, $type) === $answer;
                $expected = (int) $input['expected_save_revision'];
                if ($expected !== $revision && ! ($old && $expected === $revision - 1 && $same)) {
                    abort(409, 'A newer answer exists. Refresh and merge deliberately.');
                }
                if ($revision >= 4294967295) {
                    abort(409, 'Response revision limit reached.');
                }
                $plan[] = ['aq' => $aq, 'type' => $type, 'answer' => $answer, 'old' => $old, 'same' => $same, 'replayed' => $expected !== $revision];
            }
            // Do not accept a late batch just because validation began before the deadline.
            $saveAt = CarbonImmutable::now('UTC');
            $this->expire($a, $actor, $saveAt);
            if ($a->status !== 'in_progress') {
                return ['accepted' => false, 'reason' => 'deadline_elapsed', 'attempt' => $this->presenter->receipt($a), 'saved' => []];
            }
            $saved = [];
            $changed = 0;
            foreach ($plan as $p) {
                $old = $p['old'];
                if ($p['same']) {
                    $saved[] = ['attempt_question_id' => $p['aq']->id, 'save_revision' => $old->save_revision, 'saved_at' => CarbonImmutable::parse($old->saved_at, 'UTC')->toISOString(), 'replayed' => $p['replayed']];

                    continue;
                }
                $revision = ($old?->save_revision ?? 0) + 1;
                $at = $saveAt->format('Y-m-d H:i:s.u');
                if ($old) {
                    $response = $old->id;
                    DB::table('responses')->where('id', $response)->update(['save_revision' => $revision, 'saved_at' => $at]);
                } else {
                    $response = DB::table('responses')->insertGetId(['attempt_question_id' => $p['aq']->id, 'save_revision' => $revision, 'saved_at' => $at]);
                }
                app(AttemptAnswers::class)->write($response, $p['type'], $p['answer']);
                $changed++;
                $saved[] = ['attempt_question_id' => $p['aq']->id, 'save_revision' => $revision, 'saved_at' => CarbonImmutable::parse($at, 'UTC')->toISOString(), 'replayed' => false];
            }
            if ($changed) {
                $this->audit->record('attempts.answers_saved', ExaminationAttempt::query()->findOrFail($id), $actor, [], [], ['changed_response_count' => $changed, ...$this->integrityMeta($a)]);
            }

            return ['accepted' => true, 'attempt' => $this->presenter->receipt($a), 'saved' => $saved];
        }, 3);
    }

    public function submit(User $u, int $id, array $d): array
    {
        $this->access->require($u, 'delivery.respond');
        Input::data($d, []);

        return DB::transaction(function () use ($u, $id) {
            $actor = $this->access->fresh($u, 'delivery.respond');
            $a = $this->access->owned($actor, $id, true);
            $this->expire($a, $actor);
            if ($a->status === 'voided') {
                abort(409, 'The attempt was voided.');
            }
            if ($a->status === 'submitted') {
                return ['accepted' => true, 'already_submitted' => true, 'attempt' => $this->presenter->receipt($a)];
            }
            if ($a->status === 'auto_submitted') {
                return ['accepted' => false, 'reason' => 'deadline_elapsed', 'attempt' => $this->presenter->receipt($a)];
            }
            $this->activeContext($actor, $a);
            $at = CarbonImmutable::now('UTC');
            $this->expire($a, $actor, $at);
            if ($a->status === 'auto_submitted') {
                return ['accepted' => false, 'reason' => 'deadline_elapsed', 'attempt' => $this->presenter->receipt($a)];
            }
            DB::table('examination_attempts')->where('id', $id)->update(['status' => 'submitted', 'submitted_at' => $at->format('Y-m-d H:i:s.u')]);
            $a->status = 'submitted';
            $a->submitted_at = $at->format('Y-m-d H:i:s.u');
            app(AutomaticGrading::class)->forAttempt($a, $actor);
            $this->audit->record('attempts.submitted', ExaminationAttempt::query()->findOrFail($id), $actor, [], [], ['status' => 'submitted', ...$this->integrityMeta($a)]);

            return ['accepted' => true, 'already_submitted' => false, 'attempt' => $this->presenter->receipt($a)];
        }, 3);
    }

    private function activeContext(User $u, object $a): void
    {
        $elig = DB::table('examination_eligibilities')->where('id', $a->examination_eligibility_id)->sharedLock()->firstOrFail();
        $v = DB::table('examination_revisions')->where('id', $a->examination_revision_id)->firstOrFail();
        $exam = DB::table('examinations')->where('id', $v->examination_id)->firstOrFail();
        $this->access->context($u, $elig, $exam, $v);
        $this->window($v);
        $this->guardLab($v);
    }

    /** Optional lab allowlist on the bound revision: a non-empty list restricts the client address. */
    private function guardLab(object $revision): void
    {
        $list = json_decode((string) ($revision->allowed_ip_cidrs ?? ''), true);
        $list = is_array($list) ? array_values(array_filter($list, 'is_string')) : [];
        if ($list === []) {
            return;
        }
        abort_unless(NetworkAddresses::contains($list, (string) (request()->ip() ?? '')), 403, 'This examination is restricted to the configured laboratory address range.');
    }

    /** Client address/agent evidence for attempt audit entries, flagging drift from the attempt's initial values. */
    private function integrityMeta(?object $attempt): array
    {
        $ip = (string) (request()->ip() ?? '');
        $userAgent = mb_substr((string) (request()->userAgent() ?? ''), 0, 1024);

        return [
            'ip_address' => $ip !== '' ? $ip : null,
            'user_agent' => $userAgent !== '' ? $userAgent : null,
            'ip_changed' => $attempt !== null && $attempt->started_ip_address !== null && $ip !== '' && $ip !== $attempt->started_ip_address,
            'user_agent_changed' => $attempt !== null && $attempt->started_user_agent !== null && $userAgent !== '' && $userAgent !== $attempt->started_user_agent,
        ];
    }

    private function window(object $v, ?CarbonImmutable $now = null): void
    {
        $now ??= CarbonImmutable::now('UTC');
        if ($now < CarbonImmutable::parse($v->starts_at, 'UTC') || $now >= CarbonImmutable::parse($v->ends_at, 'UTC')) {
            abort(409, 'The examination is outside its availability window.');
        }
    }

    /** Caller holds the attempt row lock. A boundary request commits expiry without storing late answers. */
    public function expire(object $a, ?User $actor = null, ?CarbonImmutable $at = null): bool
    {
        if ($a->status !== 'in_progress') {
            return false;
        }
        $end = DB::table('examination_revisions')->where('id', $a->examination_revision_id)->value('ends_at');
        $deadline = CarbonImmutable::parse($a->deadline_at, 'UTC')->min(CarbonImmutable::parse($end, 'UTC'))->max(CarbonImmutable::parse($a->started_at, 'UTC'));
        if (($at ?? CarbonImmutable::now('UTC')) < $deadline) {
            return false;
        }
        $a->status = 'auto_submitted';
        $a->submitted_at = $deadline->format('Y-m-d H:i:s.u');
        DB::table('examination_attempts')->where('id', $a->id)->update(['status' => $a->status, 'submitted_at' => $a->submitted_at]);
        app(AutomaticGrading::class)->forAttempt($a, $actor);
        $this->audit->record('attempts.auto_submitted', ExaminationAttempt::query()->findOrFail($a->id), $actor, [], [], ['status' => 'auto_submitted', 'source' => 'server_deadline', ...$this->integrityMeta($a)]);

        return true;
    }

    public function hasGrades(int $id): bool
    {
        return DB::table('grade_revisions')->whereIn('response_id', DB::table('responses')->whereIn('attempt_question_id', DB::table('attempt_questions')->where('examination_attempt_id', $id)->select('id'))->select('id'))->exists();
    }

    public function expireOne(int $id): bool
    {
        return DB::transaction(function () use ($id) {
            $a = DB::table('examination_attempts')->where('id', $id)->lockForUpdate()->first();

            return $a ? $this->expire($a) : false;
        }, 3);
    }
}
