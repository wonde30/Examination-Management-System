<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\Examination;
use App\Models\ExaminationRevision;
use App\Models\ExaminationType;
use App\Models\GradingScale;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ExaminationRevision>
 */
class ExaminationRevisionFactory extends Factory
{
    protected $model = ExaminationRevision::class;

    public function definition(): array
    {
        $startsAt = fake()->dateTimeBetween('now', '+7 days');
        $endsAt   = fake()->dateTimeBetween($startsAt, '+14 days');

        return [
            'examination_id'      => Examination::factory(),
            'revision_no'         => 1,
            'examination_type_id' => ExaminationType::factory(),
            'title'               => fake()->sentence(),
            'instructions'        => fake()->paragraph(),
            'starts_at'           => $startsAt,
            'ends_at'             => $endsAt,
            'duration_seconds'    => 3600,
            'attempt_limit'       => 1,
            'question_order'      => 'fixed',
            'weight_percent'      => 100.0000,
            'grading_scale_id'    => GradingScale::factory(),
            'rounding_places'     => 2,
            'status'              => 'draft',
        ];
    }
}
