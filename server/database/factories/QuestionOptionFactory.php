<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\QuestionOption;
use App\Models\QuestionVersion;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<QuestionOption>
 *
 * question_options enforces a unique (question_version_id, position) key, so
 * every creation site must supply explicit sequential positions (for example
 * via ->sequence(fn ($seq) => ['position' => $seq->index + 1])). The factory
 * only provides the required prompt body and version reference.
 */
class QuestionOptionFactory extends Factory
{
    protected $model = QuestionOption::class;

    public function definition(): array
    {
        return [
            'question_version_id' => QuestionVersion::factory(),
            'position'            => 1,
            'body'                => fake()->sentence(),
        ];
    }
}
