<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\AcademicYear;
use App\Models\Semester;
use Illuminate\Database\Eloquent\Factories\Factory;

class SemesterFactory extends Factory
{
    protected $model = Semester::class;

    public function definition(): array
    {
        $year = fake()->numberBetween(2020, 2030);
        $sem  = fake()->numberBetween(1, 2);

        return [
            'academic_year_id' => AcademicYear::factory(),
            'code'             => 'SEM-' . $year . '-' . $sem . '-' . strtoupper(fake()->unique()->lexify('??????')),
            'starts_on'        => $year . '-09-01',
            'ends_on'          => $year . '-12-31',
        ];
    }
}
