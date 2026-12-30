<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\ExaminationQuestion;
use App\Models\ExaminationRevision;
use App\Models\QuestionVersion;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ExaminationQuestion>
 */
class ExaminationQuestionFactory extends Factory
{
    protected $model = ExaminationQuestion::class;

    public function definition(): array
    {
        return [
            'examination_revision_id' => ExaminationRevision::factory(),
            'question_version_id'     => QuestionVersion::factory(),
            'position'                => fake()->numberBetween(1, 50),
            'max_mark'                => fake()->randomFloat(4, 1, 10),
        ];
    }
}
