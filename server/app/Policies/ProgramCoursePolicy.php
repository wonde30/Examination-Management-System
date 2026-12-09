<?php

declare(strict_types=1);

namespace App\Policies;

final class ProgramCoursePolicy extends AcademicPolicy
{
    protected string $resource = 'program-courses';
}
