<?php

declare(strict_types=1);

namespace App\Policies;

final class AcademicUnitPolicy extends AcademicPolicy
{
    protected string $resource = 'academic-units';
}
