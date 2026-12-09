<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\StudentProfile;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

final class AttemptMonitoring
{
    public function __construct(private AccessControl $acl, private ExaminationAccess $access, private AttemptPresenter $presenter) {}

    public function records(User $actor, Collection $attempts): array
    {
        if ($attempts->isEmpty()) {
            return [];
        }
        $versions = DB::table('examination_revisions')->whereIn('id', $attempts->pluck('examination_revision_id'))->pluck('examination_id', 'id');
        $voidable = $this->acl->has($actor, 'attempts.void')
            ? $this->access->query($actor, 'attempts.void', 'examinations')->whereIn('id', $versions->values())->pluck('id')->all() : [];
        $graded = DB::table('grade_revisions')->join('responses', 'responses.id', '=', 'grade_revisions.response_id')
            ->join('attempt_questions', 'attempt_questions.id', '=', 'responses.attempt_question_id')->whereIn('attempt_questions.examination_attempt_id', $attempts->pluck('id'))->distinct()->pluck('attempt_questions.examination_attempt_id')->all();
        $identities = $this->identities($actor, $attempts);
        $receipts = $this->presenter->receipts($attempts);

        return $attempts->values()->map(function ($a, $index) use ($versions, $voidable, $graded, $identities, $receipts) {
            $receipt = $receipts[$index];
            $receipt['student'] = $identities->get($a->examination_eligibility_id);
            $receipt['capabilities'] = ['void' => $a->status === 'in_progress' && ! $receipt['deadline_elapsed'] && in_array($versions->get($a->examination_revision_id), $voidable, true) && ! in_array($a->id, $graded, true)];

            return $receipt;
        })->all();
    }

    /** Identity is an independent capability, never implied by script/result/attempt access. */
    public function identities(User $actor, Collection $attempts): Collection
    {
        if ($attempts->isEmpty() || ! $this->acl->has($actor, 'students.view')) {
            return collect();
        }
        $owners = DB::table('examination_eligibilities')->join('course_enrollments', 'course_enrollments.id', '=', 'examination_eligibilities.course_enrollment_id')
            ->whereIn('examination_eligibilities.id', $attempts->pluck('examination_eligibility_id'))->pluck('course_enrollments.student_id', 'examination_eligibilities.id');
        $students = $this->acl->scope($actor, 'students.view', 'students', StudentProfile::query())->whereKey($owners->values())->with('user')->get()->keyBy('user_id');

        return $owners->map(function ($id) use ($students) {
            $student = $students->get($id);

            return $student ? ['id' => $student->user_id, 'student_number' => $student->student_number, 'name' => $student->user->name] : null;
        });
    }
}
