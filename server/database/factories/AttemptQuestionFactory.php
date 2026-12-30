<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\AttemptQuestion;
use App\Models\ExaminationAttempt;
use App\Models\ExaminationQuestion;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<AttemptQuestion>
 *
 * Creates an attempt question bound to a fixed examination_questions row
 * (traditional paper delivery snapshot).
 */
class AttemptQuestionFactory extends Factory
{
    protected $model = AttemptQuestion::class;

    public function definition(): array
    {
        return [
            'examination_attempt_id'  => ExaminationAttempt::factory(),
            'examination_question_id' => ExaminationQuestion::factory(),
            'position'                => fake()->numberBetween(1, 50),
        ];
    }
}
