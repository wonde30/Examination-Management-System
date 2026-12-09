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
        Schema::create('grading_bands', function (Blueprint $table): void {
            $table->engine = 'InnoDB';
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_unicode_ci';
            $table->id();
            $table->unsignedBigInteger('grading_scale_id');
            $table->string('label', 30);
            $table->decimal('lower_percent', 12, 4);
            $table->decimal('upper_percent', 12, 4);
            $table->unique(['grading_scale_id', 'label'], 'uq_35_1');
            $table->foreign('grading_scale_id', 'fk_35_1')->references('id')->on('grading_scales')->restrictOnDelete()->restrictOnUpdate();
        });
        DB::statement('ALTER TABLE `grading_bands` ADD CONSTRAINT `ck_35_1` CHECK (lower_percent >= 0 AND upper_percent <= 100 AND upper_percent > lower_percent)');
    }

    public function down(): void
    {
        Schema::dropIfExists('grading_bands');
    }
};
