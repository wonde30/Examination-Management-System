<?php

declare(strict_types=1);

namespace App\Policies;

final class InstructorAssignmentPolicy extends AcademicPolicy
{
    protected string $resource = 'instructor-assignments';
}
