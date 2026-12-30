<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\CourseEnrollment;
use App\Models\CourseOffering;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<CourseEnrollment>
 */
class CourseEnrollmentFactory extends Factory
{
    protected $model = CourseEnrollment::class;

    public function definition(): array
    {
        return [
            'course_offering_id' => CourseOffering::factory(),
            'student_id'         => \App\Models\StudentProfile::factory(),
            'status'             => 'active',
        ];
    }
}
