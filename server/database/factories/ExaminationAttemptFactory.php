<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\ExaminationAttempt;
use App\Models\ExaminationEligibility;
use App\Models\ExaminationRevision;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ExaminationAttempt>
 */
class ExaminationAttemptFactory extends Factory
{
    protected $model = ExaminationAttempt::class;

    public function definition(): array
    {
        $startedAt = now()->subHour();

        return [
            'examination_eligibility_id' => ExaminationEligibility::factory(),
            'examination_revision_id'    => ExaminationRevision::factory(),
            'attempt_no'  => 1,
            'started_at'  => $startedAt->format('Y-m-d H:i:s.u'),
            'deadline_at' => $startedAt->addHours(2)->format('Y-m-d H:i:s.u'),
            'status'      => 'in_progress',
        ];
    }
}
