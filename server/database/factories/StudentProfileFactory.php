<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\StudentProfile;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<StudentProfile>
 *
 * The profile's primary key is user_id, so using this factory as a foreign
 * key value on course_enrollments.student_id resolves to the owning user id.
 */
class StudentProfileFactory extends Factory
{
    protected $model = StudentProfile::class;

    public function definition(): array
    {
        return [
            'user_id'        => User::factory(),
            'student_number' => strtoupper(fake()->unique()->lexify('STU-????????????')),
        ];
    }
}
