<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\AcademicUnit;
use App\Models\AcademicUnitType;
use Illuminate\Database\Eloquent\Factories\Factory;

class AcademicUnitFactory extends Factory
{
    protected $model = AcademicUnit::class;

    public function definition(): array
    {
        // Use first existing type or create one — avoids hardcoded seeded IDs.
        $typeId = AcademicUnitType::query()->value('id')
            ?? AcademicUnitType::factory()->create()->id;

        return [
            'parent_id' => null,
            'academic_unit_type_id' => $typeId,
            'code' => strtoupper(fake()->unique()->lexify('??-????')),
            'name' => fake()->words(2, true),
            'is_active' => true,
        ];
    }
}
