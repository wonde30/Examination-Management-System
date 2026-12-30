<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\AcademicYear;
use Illuminate\Database\Eloquent\Factories\Factory;

class AcademicYearFactory extends Factory
{
    protected $model = AcademicYear::class;

    public function definition(): array
    {
        $year = fake()->numberBetween(2020, 2030);

        return [
            'code'      => 'AY-' . $year . '-' . ($year + 1) . '-' . strtoupper(fake()->unique()->lexify('??????')),
            'starts_on' => $year . '-09-01',
            'ends_on'   => ($year + 1) . '-07-31',
        ];
    }
}
