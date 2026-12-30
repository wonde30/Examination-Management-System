<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\AcademicUnit;
use App\Models\Course;
use Illuminate\Database\Eloquent\Factories\Factory;

class CourseFactory extends Factory
{
    protected $model = Course::class;

    public function definition(): array
    {
        return [
            'academic_unit_id' => AcademicUnit::factory(),
            'code' => strtoupper(fake()->unique()->lexify('???-????')),
            'name' => fake()->words(3, true),
            'is_active' => true,
        ];
    }
}
