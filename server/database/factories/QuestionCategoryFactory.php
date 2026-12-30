<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\Course;
use App\Models\QuestionCategory;
use Illuminate\Database\Eloquent\Factories\Factory;

class QuestionCategoryFactory extends Factory
{
    protected $model = QuestionCategory::class;

    public function definition(): array
    {
        return [
            'course_id' => Course::factory(),
            'name'      => fake()->words(2, true),
        ];
    }
}
