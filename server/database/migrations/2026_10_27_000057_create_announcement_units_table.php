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
        Schema::create('announcement_units', function (Blueprint $table): void {
            $table->engine = 'InnoDB';
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_unicode_ci';
            $table->id();
            $table->unsignedBigInteger('announcement_id');
            $table->unsignedBigInteger('academic_unit_id');
            $table->unique(['announcement_id', 'academic_unit_id'], 'uq_57_1');
            $table->foreign('announcement_id', 'fk_57_1')->references('id')->on('announcements')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign('academic_unit_id', 'fk_57_2')->references('id')->on('academic_units')->restrictOnDelete()->restrictOnUpdate();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('announcement_units');
    }
};
