<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\AcademicUnit;
use App\Models\Course;
use App\Models\CourseOffering;
use App\Models\Section;
use App\Models\Semester;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<CourseOffering>
 */
class CourseOfferingFactory extends Factory
{
    protected $model = CourseOffering::class;

    public function definition(): array
    {
        return [
            'course_id'   => Course::factory(),
            'section_id'  => Section::factory(),
            'semester_id' => Semester::factory(),
            'status'      => 'active',
        ];
    }
}
