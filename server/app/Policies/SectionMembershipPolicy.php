<?php

declare(strict_types=1);

namespace App\Policies;

final class SectionMembershipPolicy extends AcademicPolicy
{
    protected string $resource = 'section-memberships';
}
