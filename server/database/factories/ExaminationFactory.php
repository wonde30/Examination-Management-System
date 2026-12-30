<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\CourseOffering;
use App\Models\Examination;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Examination>
 */
class ExaminationFactory extends Factory
{
    protected $model = Examination::class;

    public function definition(): array
    {
        return [
            'course_offering_id' => CourseOffering::factory(),
            'code'               => strtoupper(fake()->unique()->lexify('EX-??????')),
            'created_by'         => User::factory(),
        ];
    }
}
