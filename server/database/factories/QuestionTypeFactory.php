<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\QuestionType;
use Illuminate\Database\Eloquent\Factories\Factory;

class QuestionTypeFactory extends Factory
{
    protected $model = QuestionType::class;

    public function definition(): array
    {
        return [
            'code' => fake()->unique()->lexify('qt-??????'),
            'name' => fake()->randomElement(['Multiple choice', 'True/false', 'Matching', 'Short answer', 'Essay']),
        ];
    }
}
