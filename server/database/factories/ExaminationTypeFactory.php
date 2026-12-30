<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\ExaminationType;
use Illuminate\Database\Eloquent\Factories\Factory;

class ExaminationTypeFactory extends Factory
{
    protected $model = ExaminationType::class;

    public function definition(): array
    {
        return [
            'code'      => fake()->unique()->lexify('et-??????'),
            'name'      => fake()->randomElement(['Midterm', 'Final', 'Quiz', 'Assignment']),
            'is_active' => true,
        ];
    }
}
