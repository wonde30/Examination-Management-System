<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;

final class NotificationDispatch
{
    public function one(int $user, string $key, string $type, string $subject, string $body, ?int $exam = null, ?int $announcement = null): void
    {
        if (! DB::table('users')->where('id', $user)->where('is_active', true)->exists()) {
            return;
        }
        DB::table('user_notifications')->upsert([['user_id' => $user, 'event_key' => $key, 'type' => $type, 'subject' => mb_substr($subject, 0, 255), 'body' => $body, 'examination_id' => $exam, 'announcement_id' => $announcement, 'created_at' => now('UTC')]], ['user_id', 'event_key'], ['event_key']);
    }

    public function examination(int $revision, string $action): void
    {
        $v = DB::table('examination_revisions')->where('id', $revision)->firstOrFail();
        $e = DB::table('examinations')->where('id', $v->examination_id)->firstOrFail();
        $key = 'exam:'.$revision.':'.$action.':'.substr(hash('sha256', (string) $v->updated_at), 0, 20);
        $users = DB::table('examination_eligibilities')->join('course_enrollments', 'course_enrollments.id', '=', 'examination_eligibilities.course_enrollment_id')->where('examination_id', $e->id)->where('examination_eligibilities.status', 'eligible')->where('course_enrollments.status', 'active')->select('course_enrollments.student_id');
        foreach ($users->cursor() as $u) {
            $this->one($u->student_id, $key, 'examination.'.$action, $v->title, 'Examination '.$action.'. Check your examination page for current availability and eligibility.', $e->id);
        }
    }

    public function result(int $version, string $action): void
    {
        $row = DB::table('result_versions as v')->join('results as r', 'r.id', '=', 'v.result_id')->join('examination_attempts as a', 'a.id', '=', 'r.examination_attempt_id')->join('examination_eligibilities as e', 'e.id', '=', 'a.examination_eligibility_id')->join('course_enrollments as c', 'c.id', '=', 'e.course_enrollment_id')->where('v.id', $version)->first(['c.student_id', 'e.examination_id']);
        if ($row) {
            $this->one($row->student_id, 'result:'.$version.':'.$action, 'result.'.$action, 'Examination result '.$action, 'Open your published results page to check the current publication. No score is disclosed in this notification.', $row->examination_id);
        }
    }

    public function reminders(): int
    {
        $count = 0;
        $now = now('UTC');
        foreach (DB::table('examination_revisions')->whereIn('status', ['scheduled', 'published'])->where('starts_at', '<=', $now)->where('ends_at', '>', $now)->cursor() as $v) {
            $rows = DB::table('examination_eligibilities')->join('course_enrollments', 'course_enrollments.id', '=', 'examination_eligibilities.course_enrollment_id')->where('examination_id', $v->examination_id)->where('examination_eligibilities.status', 'eligible')->where('course_enrollments.status', 'active')->get(['student_id']);
            foreach ($rows as $u) {
                $this->one($u->student_id, 'revision:'.$v->id.':available', 'examination.available', $v->title, 'The examination window is open. Starting still requires current eligibility and available attempts.', $v->examination_id);
                $count++;
            }
        }
        foreach (DB::table('examination_attempts as a')->join('examination_eligibilities as e', 'e.id', '=', 'a.examination_eligibility_id')->join('course_enrollments as c', 'c.id', '=', 'e.course_enrollment_id')->where('a.status', 'in_progress')->where('a.deadline_at', '>', $now)->where('a.deadline_at', '<=', $now->copy()->addMinutes(5))->cursor(['a.id', 'c.student_id', 'e.examination_id']) as $a) {
            $this->one($a->student_id, 'attempt:'.$a->id.':deadline', 'attempt.deadline', 'Examination deadline approaching', 'Open your active attempt to check its authoritative server deadline.', $a->examination_id);
            $count++;
        }

        return $count;
    }
}
