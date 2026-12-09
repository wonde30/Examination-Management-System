<?php

declare(strict_types=1);

namespace App\Policies;

final class CoursePolicy extends AcademicPolicy
{
    protected string $resource = 'courses';
}
