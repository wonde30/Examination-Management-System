<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\Question;
use App\Models\QuestionType;
use App\Models\QuestionVersion;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<QuestionVersion>
 */
class QuestionVersionFactory extends Factory
{
    protected $model = QuestionVersion::class;

    public function definition(): array
    {
        return [
            'question_id'      => Question::factory(),
            'version_no'       => 1,
            'question_type_id' => QuestionType::factory(),
            'prompt'           => fake()->sentence() . '?',
            'explanation'      => fake()->optional()->paragraph(),
            'created_at'       => now()->format('Y-m-d H:i:s.u'),
        ];
    }
}
