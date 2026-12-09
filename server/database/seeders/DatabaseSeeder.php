<?php

declare(strict_types=1);

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([ExaminationReferenceSeeder::class, BatchTwoPermissionsSeeder::class, BatchThreePermissionsSeeder::class, BatchFourPermissionsSeeder::class, BatchFivePermissionsSeeder::class, BatchSixPermissionsSeeder::class]);
    }
}
