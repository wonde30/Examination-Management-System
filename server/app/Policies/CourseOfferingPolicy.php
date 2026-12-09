<?php

declare(strict_types=1);

namespace App\Policies;

final class CourseOfferingPolicy extends AcademicPolicy
{
    protected string $resource = 'course-offerings';
}
