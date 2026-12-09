<?php

declare(strict_types=1);

namespace App\Policies;

final class CourseEnrollmentPolicy extends AcademicPolicy
{
    protected string $resource = 'course-enrollments';
}
