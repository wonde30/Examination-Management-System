<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\AcademicUnitType;
use Illuminate\Database\Eloquent\Factories\Factory;

class AcademicUnitTypeFactory extends Factory
{
    protected $model = AcademicUnitType::class;

    public function definition(): array
    {
        return [
            'code' => fake()->unique()->lexify('aut-??????'),
            'name' => fake()->randomElement(['College', 'Department', 'Institute']),
        ];
    }
}
