<?php

declare(strict_types=1);

namespace App\Policies;

final class AcademicYearPolicy extends AcademicPolicy
{
    protected string $resource = 'academic-years';
}
