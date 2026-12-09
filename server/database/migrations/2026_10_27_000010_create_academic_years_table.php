<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (DB::connection()->getDriverName() !== 'mysql') {
            throw new RuntimeException('This examination schema requires MySQL 8.4. SQLite/PostgreSQL are not supported by this migration set.');
        }
        Schema::create('academic_years', function (Blueprint $table): void {
            $table->engine = 'InnoDB';
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_unicode_ci';
            $table->id();
            $table->string('code', 30);
            $table->date('starts_on');
            $table->date('ends_on');
            $table->unique(['code'], 'uq_10_1');
        });
        DB::statement('ALTER TABLE `academic_years` ADD CONSTRAINT `ck_10_1` CHECK (ends_on >= starts_on)');
    }

    public function down(): void
    {
        Schema::dropIfExists('academic_years');
    }
};
