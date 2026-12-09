<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\ResultVersion;
use App\Models\User;
use App\Support\AuthoringInput as Input;
use Illuminate\Support\Facades\DB;

final class ResultWorkflow
{
    public function __construct(private GradingAccess $access, private GradeBook $book, private ResultMath $math, private AuditService $audit) {}

    private function latest(int $result): ?object
    {
        return DB::table('result_versions')->where('result_id', $result)->orderByDesc('version_no')->lockForUpdate()->first();
    }

    public function calculate(User $u, int $attempt, array $d): array
    {
        app(AccessControl::class)->require($u, 'results.calculate');
        $d = Input::data($d, ['expected_version_no' => 'required|integer|min:0|max:4294967294']);

        return $this->access->run($u, 'results.calculate', $attempt, function ($actor, $a) use ($d) {
            $r = DB::table('results')->where('examination_attempt_id', $a->id)->lockForUpdate()->first();
            $old = $r ? $this->latest($r->id) : null;
            $number = $old?->version_no ?? 0;
            if ($number !== (int) $d['expected_version_no']) {
                abort(409, 'A newer result version exists. Reload before calculating.');
            }
            $grades = $this->book->inputs($a);
            if ($old && $old->status === 'draft') {
                $existing = DB::table('result_version_grades')->where('result_version_id', $old->id)->orderBy('grade_revision_id')->pluck('grade_revision_id')->all();
                if ($existing === $grades) {
                    return $this->math->staff($old->id);
                }
            }
            if (! $r) {
                $id = DB::table('results')->insertGetId(['examination_attempt_id' => $a->id]);
                $r = (object) ['id' => $id];
            }
            $id = DB::table('result_versions')->insertGetId(['result_id' => $r->id, 'version_no' => $number + 1, 'status' => 'draft', 'calculated_by' => $actor->id, 'calculated_at' => now('UTC')]);
            foreach ($grades as $grade) {
                DB::table('result_version_grades')->insert(['result_version_id' => $id, 'grade_revision_id' => $grade]);
            }
            if ($old && $old->status !== 'published') {
                DB::table('result_versions')->where('id', $old->id)->update(['status' => 'superseded']);
            }
            $this->math->forVersion($id);
            $this->audit->record('results.calculated', ResultVersion::query()->findOrFail($id), $actor, [], ['version_no' => $number + 1, 'input_count' => count($grades)]);

            return $this->math->staff($id);
        });
    }

    private function currentInputs(object $a, object $v): array
    {
        $latest = $this->book->inputs($a);
        $pinned = DB::table('result_version_grades')->where('result_version_id', $v->id)->orderBy('grade_revision_id')->pluck('grade_revision_id')->all();
        if ($latest !== $pinned) {
            abort(409, 'The result uses older grades. Calculate and review a new version.');
        }$this->math->forVersion($v->id);

        return $pinned;
    }

    public function independent(int $actor, object $v): bool
    {
        return $actor !== $v->calculated_by && ! DB::table('grade_revisions')->whereIn('id', DB::table('result_version_grades')->where('result_version_id', $v->id)->select('grade_revision_id'))->where('graded_by', $actor)->exists();
    }

    public function transition(User $u, int $id, string $action, array $d): array
    {
        $permission = match ($action) {
            'submit' => 'results.calculate','review' => 'results.review','publish' => 'results.publish','revoke' => 'results.revoke',default => throw new \LogicException('Invalid result action.')
        };
        $a = $this->access->versionAttempt($u, $permission, $id);
        $rules = ['expected_status' => 'required|in:draft,in_review,approved,rejected,published,superseded'];
        if ($action === 'review') {
            $rules += ['decision' => 'required|in:approve,reject,request_changes', 'comments' => 'nullable|string|max:5000'];
        }if ($action === 'revoke') {
            $rules['reason'] = 'required|string|max:3000';
        }
        $d = Input::data($d, $rules);

        return $this->access->run($u, $permission, $a->id, function ($actor, $a) use ($id, $action, $d) {
            $v = DB::table('result_versions')->where('id', $id)->lockForUpdate()->firstOrFail();
            if ($v->status !== $d['expected_status']) {
                abort(409, 'The result workflow state changed. Reload before acting.');
            }
            if ($action !== 'revoke' && $this->latest($v->result_id)->id !== $id) {
                abort(409, 'Only the latest result version can progress.');
            }
            $new = $v->status;
            if ($action === 'submit') {
                if ($v->status !== 'draft') {
                    abort(409, 'Only a draft result can be submitted.');
                }$this->currentInputs($a, $v);
                $new = 'in_review';
            } elseif ($action === 'review') {
                if ($v->status !== 'in_review') {
                    abort(409, 'Only an in-review result can receive a decision.');
                }$this->currentInputs($a, $v);
                if (! $this->independent($actor->id, $v)) {
                    abort(403, 'The calculator and selected manual graders cannot approve their own work.');
                }
                if ($d['decision'] !== 'approve' && empty($d['comments'])) {
                    Input::fail('comments', 'Explain rejection or requested changes.');
                }
                DB::table('result_reviews')->insert(['result_version_id' => $id, 'reviewer_id' => $actor->id, 'decision' => $d['decision'], 'comments' => $d['comments'] ?? null, 'reviewed_at' => now('UTC')]);
                $new = $d['decision'] === 'approve' ? 'approved' : 'rejected';
            } elseif ($action === 'publish') {
                if ($v->status !== 'approved') {
                    abort(409, 'Only an independently approved result can be published.');
                }$this->currentInputs($a, $v);
                $review = DB::table('result_reviews')->where('result_version_id', $id)->orderByDesc('id')->first();
                if (! $review || $review->decision !== 'approve' || ! $this->independent($review->reviewer_id, $v)) {
                    abort(409, 'An independent approval record is required.');
                }
                if (DB::table('result_publications')->where('result_version_id', $id)->lockForUpdate()->first()) {
                    abort(409, 'A previously published version cannot be published again. Create and review a new version.');
                }
                $now = now('UTC');
                $oldPublications = DB::table('result_publications')->whereIn('result_version_id', DB::table('result_versions')->where('result_id', $v->result_id)->select('id'))->whereNull('revoked_at')->lockForUpdate()->get();
                foreach ($oldPublications as $p) {
                    DB::table('result_publications')->where('id', $p->id)->update(['revoked_by' => $actor->id, 'revoked_at' => $now, 'revocation_reason' => 'Replaced by result version '.$v->version_no]);
                    DB::table('result_versions')->where('id', $p->result_version_id)->update(['status' => 'superseded']);
                }
                DB::table('result_publications')->insert(['result_version_id' => $id, 'published_by' => $actor->id, 'published_at' => $now]);
                $new = 'published';
            } elseif ($action === 'revoke') {
                if ($v->status !== 'published') {
                    abort(409, 'Only an active publication can be revoked.');
                }$publication = DB::table('result_publications')->where('result_version_id', $id)->whereNull('revoked_at')->lockForUpdate()->first();
                if (! $publication) {
                    abort(409, 'There is no active publication.');
                }
                DB::table('result_publications')->where('id', $publication->id)->update(['revoked_by' => $actor->id, 'revoked_at' => now('UTC'), 'revocation_reason' => $d['reason']]);
                $new = 'approved';
            }
            DB::table('result_versions')->where('id', $id)->update(['status' => $new]);
            if (in_array($action, ['publish', 'revoke'], true)) {
                app(NotificationDispatch::class)->result($id, $action);
            }
            $this->audit->record('results.'.$action, ResultVersion::query()->findOrFail($id), $actor, ['status' => $v->status], ['status' => $new], $action === 'revoke' ? ['reason' => $d['reason']] : []);

            return $this->math->staff($id);
        });
    }
}
