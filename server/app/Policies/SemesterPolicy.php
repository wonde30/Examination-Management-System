<?php

declare(strict_types=1);

namespace App\Policies;

final class SemesterPolicy extends AcademicPolicy
{
    protected string $resource = 'semesters';
}
