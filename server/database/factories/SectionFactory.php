<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\Program;
use App\Models\Section;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Section>
 */
class SectionFactory extends Factory
{
    protected $model = Section::class;

    public function definition(): array
    {
        return [
            'program_id'  => Program::factory(),
            'code'        => strtoupper(fake()->unique()->lexify('SEC-??????')),
            'cohort_year' => fake()->numberBetween(2020, 2030),
            'is_active'   => true,
        ];
    }
}
