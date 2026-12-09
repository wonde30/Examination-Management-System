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
        Schema::create('student_program_enrollments', function (Blueprint $table): void {
            $table->engine = 'InnoDB';
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_unicode_ci';
            $table->id();
            $table->unsignedBigInteger('student_id');
            $table->unsignedBigInteger('program_id');
            $table->unsignedInteger('entry_year');
            $table->enum('status', ['active', 'completed', 'withdrawn'])->default('active');
            $table->unique(['student_id', 'program_id', 'entry_year'], 'uq_17_1');
            $table->foreign('student_id', 'fk_17_1')->references('user_id')->on('student_profiles')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign('program_id', 'fk_17_2')->references('id')->on('programs')->restrictOnDelete()->restrictOnUpdate();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('student_program_enrollments');
    }
};
