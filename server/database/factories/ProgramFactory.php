<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\AcademicUnit;
use App\Models\Program;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Program>
 */
class ProgramFactory extends Factory
{
    protected $model = Program::class;

    public function definition(): array
    {
        return [
            'academic_unit_id' => AcademicUnit::factory(),
            'code'             => strtoupper(fake()->unique()->lexify('PROG-??????')),
            'name'             => fake()->words(3, true),
            'is_active'        => true,
        ];
    }
}
