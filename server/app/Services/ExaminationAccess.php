<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\CourseOffering;
use App\Models\User;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/** A scope is derived only from assignments carrying the requested capability. */
final class ExaminationAccess
{
    public function __construct(private AccessControl $access) {}

    public function query(User $u, string $permission, string $table): Builder
    {
        $this->access->require($u, $permission);
        $q = DB::table($table);
        if ($this->access->global($u, $permission)) {
            return $q;
        }
        $units = $this->access->unitIds($u, $permission);
        $assigned = $this->access->assignments($u, $permission)->contains('scope_mode', 'assigned');
        $offers = DB::table('course_offerings')->join('sections', 'sections.id', '=', 'course_offerings.section_id')->join('programs', 'programs.id', '=', 'sections.program_id')
            ->where(function ($w) use ($units, $assigned, $u) {
                $w->whereIn('programs.academic_unit_id', $units);
                if ($assigned) {
                    $w->orWhereExists(fn ($s) => $s->selectRaw('1')->from('instructor_assignments')->whereColumn('instructor_assignments.course_offering_id', 'course_offerings.id')->where('instructor_id', $u->id));
                }
            });
        if ($table === 'examinations') {
            return $q->whereIn('course_offering_id', (clone $offers)->select('course_offerings.id'));
        }
        $courses = DB::table('courses')->where(function ($c) use ($units, $assigned, $offers): void {
            $c->whereIn('academic_unit_id', $units);
            if ($assigned) {
                $c->orWhereIn('id', (clone $offers)->select('course_offerings.course_id'));
            }
        });
        if ($table === 'question_categories') {
            return $q->whereIn('course_id', $courses->select('id'));
        }
        if ($table === 'questions') {
            return $q->whereIn('question_category_id', DB::table('question_categories')->whereIn('course_id', $courses->select('id'))->select('id'));
        }
        if ($table === 'courses') {
            return $courses;
        }
        abort(403);
    }

    public function exam(User $u, string $permission, int $id): object
    {
        $q = $this->query($u, $permission, 'examinations')->where('id', $id);
        if (DB::transactionLevel() > 0) {
            $q->lockForUpdate();
        }

        return $q->firstOrFail();
    }

    public function category(User $u, string $permission, int $id): object
    {
        return $this->query($u, $permission, 'question_categories')->where('id', $id)->firstOrFail();
    }

    public function offering(User $u, string $permission, int $id): object
    {
        $o = DB::table('course_offerings')->where('id', $id)->firstOrFail();
        // Reuse the academic offering scope with THIS examination permission.
        app(AccessControl::class)->scope($u, $permission, 'course-offerings', CourseOffering::query())->findOrFail($id);

        return $o;
    }

    public function question(User $u, string $permission, int $id, bool $edit = false): object
    {
        $q = $this->query($u, $permission, 'questions')->where('id', $id)->firstOrFail();
        if ($edit && $q->author_id !== $u->id && ! $this->access->global($u, $permission)) {
            $cat = DB::table('question_categories')->where('id', $q->question_category_id)->firstOrFail();
            $unit = DB::table('courses')->where('id', $cat->course_id)->value('academic_unit_id');
            abort_unless(in_array((int) $unit, $this->access->unitIds($u, $permission), true), 403);
        }

        return $q;
    }
}
