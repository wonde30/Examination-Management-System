<?php

declare(strict_types=1);

namespace App\Policies;

final class ProgramPolicy extends AcademicPolicy
{
    protected string $resource = 'programs';
}
