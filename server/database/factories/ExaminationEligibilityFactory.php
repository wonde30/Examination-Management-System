<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\CourseEnrollment;
use App\Models\Examination;
use App\Models\ExaminationEligibility;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ExaminationEligibility>
 */
class ExaminationEligibilityFactory extends Factory
{
    protected $model = ExaminationEligibility::class;

    public function definition(): array
    {
        return [
            'examination_id'       => Examination::factory(),
            'course_enrollment_id' => CourseEnrollment::factory(),
            'status'               => 'eligible',
            'decided_by'           => User::factory(),
            'decided_at'           => now()->format('Y-m-d H:i:s.u'),
        ];
    }
}
