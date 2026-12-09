<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/** Presentation hints only. Every command retains its transactional authorization and state checks. */
final class ExaminationWorkspace
{
    public function __construct(private AccessControl $acl, private ExaminationAccess $access) {}

    public function allowed(User $user, string $permission, int $exam): bool
    {
        return $this->acl->has($user, $permission)
            && $this->access->query($user, $permission, 'examinations')->where('id', $exam)->exists();
    }

    public function context(int $offering): array
    {
        $o = DB::table('course_offerings')->where('id', $offering)->firstOrFail();

        return ['course_offering_id' => $o->id, 'course_id' => $o->course_id, 'section_id' => $o->section_id, 'semester_id' => $o->semester_id];
    }

    public function revision(User $user, array $v): array
    {
        $exam = DB::table('examinations')->where('id', $v['examination_id'])->firstOrFail();
        $id = (int) $v['id'];
        $latest = (int) DB::table('examination_revisions')->where('examination_id', $exam->id)->max('revision_no') === (int) $v['revision_no'];
        $attempts = DB::table('examination_attempts')->where('examination_revision_id', $id)->exists();
        $anyAttempts = $attempts || DB::table('examination_attempts')->whereIn('examination_revision_id', DB::table('examination_revisions')->where('examination_id', $exam->id)->select('id'))->exists();
        $paper = $this->allowed($user, 'examinations.paper', $exam->id);
        $manage = $this->allowed($user, 'examinations.manage', $exam->id);
        $release = $this->allowed($user, 'examinations.release', $exam->id);
        $edited = DB::table('audit_logs')->where('actor_id', $user->id)->where('subject_table', 'examination_revisions')->where('subject_key', (string) $id)
            ->whereIn('action', ['examinations.draft_updated', 'examinations.paper_prepared', 'examinations.revision_created'])->exists();
        $independent = (int) $exam->created_by !== (int) $user->id && ! $edited;
        $approved = DB::table('examination_reviews')->where('examination_revision_id', $id)->where('decision', 'approve')->exists();
        $unexpired = CarbonImmutable::parse($v['ends_at'], 'UTC')->isFuture();
        $canRelease = $latest && $release && ! $attempts && $approved && $unexpired && in_array($v['status'], ['approved', 'scheduled', 'unpublished'], true);
        $v['is_latest'] = $latest;
        $v['context'] = $this->context($exam->course_offering_id);
        $v['capabilities'] = [
            'paper' => $paper,
            'edit_settings' => $latest && $manage && ! $attempts && $v['status'] === 'draft',
            'edit_paper' => $latest && $manage && ! $attempts && $v['status'] === 'draft',
            'submit' => $latest && $manage && ! $attempts && $v['status'] === 'draft' && count($v['questions']) > 0 && $unexpired,
            'review' => $latest && $independent && $v['status'] === 'in_review' && $this->allowed($user, 'examinations.review', $exam->id),
            'schedule' => $canRelease && CarbonImmutable::parse($v['starts_at'], 'UTC')->isFuture(),
            'publish' => $canRelease,
            'unpublish' => $latest && $release && ! $attempts && in_array($v['status'], ['scheduled', 'published'], true),
            'cancel' => $latest && $release && ! $attempts && ! in_array($v['status'], ['cancelled', 'superseded'], true),
            'clone' => $latest && $manage && ! $anyAttempts && in_array($v['status'], ['rejected', 'approved', 'unpublished'], true),
            'eligibility_view' => $this->allowed($user, 'eligibility.view', $exam->id),
            'eligibility_manage' => $this->allowed($user, 'eligibility.manage', $exam->id),
        ];
        if (! $paper) {
            unset($v['instructions'], $v['questions']);
        }

        return $v;
    }
}
