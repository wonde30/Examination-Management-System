<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\User;
use App\Support\AcademicRegistry;
use Illuminate\Support\Collection;

/** Batch safe display labels; a relationship never grants access to its referenced record. */
final class AcademicReferences
{
    private const TARGETS = [
        'parent_id' => 'academic-units', 'academic_unit_id' => 'academic-units', 'program_id' => 'programs',
        'academic_year_id' => 'academic-years', 'semester_id' => 'semesters', 'course_id' => 'courses',
        'section_id' => 'sections', 'student_id' => 'students', 'instructor_id' => 'instructors',
        'student_program_enrollment_id' => 'student-program-enrollments', 'course_offering_id' => 'course-offerings',
    ];

    public function __construct(private AccessControl $access) {}

    public function labels(string $resource, Collection $records, User $actor): array
    {
        $result = [];
        foreach (array_intersect(array_keys(self::TARGETS), AcademicRegistry::get($resource)['fields']) as $field) {
            $target = self::TARGETS[$field];
            $permission = AcademicRegistry::get($target)['permission'].'.view';
            if (! $this->access->has($actor, $permission)) {
                continue;
            }
            $ids = $records->pluck($field)->filter()->unique()->all();
            $rows = $this->access->scope($actor, $permission, $target, AcademicRegistry::model($target)->newQuery())->whereKey($ids)->get();
            $result[$field] = $rows->mapWithKeys(function ($row): array {
                $parts = [];
                foreach (['code', 'name', 'student_number', 'employee_number'] as $key) {
                    if ($value = $row->getAttribute($key)) {
                        $parts[] = (string) $value;
                    }
                }
                if ($parts === []) {
                    foreach (['student_id', 'program_id', 'course_id', 'section_id', 'semester_id'] as $key) {
                        if ($value = $row->getAttribute($key)) {
                            $parts[] = str_replace('_id', '', $key).' #'.$value;
                        }
                    }
                }

                return [$row->getKey() => '#'.$row->getKey().($parts ? ' · '.implode(' · ', $parts) : '')];
            })->all();
        }

        return $result;
    }
}
