<?php

declare(strict_types=1);

namespace App\Policies;

final class StudentProgramEnrollmentPolicy extends AcademicPolicy
{
    protected string $resource = 'student-program-enrollments';
}
