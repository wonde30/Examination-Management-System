<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\GradingScale;
use Illuminate\Database\Eloquent\Factories\Factory;

class GradingScaleFactory extends Factory
{
    protected $model = GradingScale::class;

    public function definition(): array
    {
        return [
            'code'       => fake()->unique()->lexify('gs-??????'),
            'version_no' => 1,
            'name'       => fake()->randomElement(['Standard', 'Letter Grade', 'Pass/Fail']),
        ];
    }
}
