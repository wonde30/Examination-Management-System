<?php

declare(strict_types=1);

namespace App\Policies;

final class InstructorProfilePolicy extends AcademicPolicy
{
    protected string $resource = 'instructors';
}
