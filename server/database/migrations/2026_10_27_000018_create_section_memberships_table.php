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
        Schema::create('section_memberships', function (Blueprint $table): void {
            $table->engine = 'InnoDB';
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_unicode_ci';
            $table->id();
            $table->unsignedBigInteger('student_program_enrollment_id');
            $table->unsignedBigInteger('section_id');
            $table->unsignedBigInteger('semester_id');
            $table->unique(['student_program_enrollment_id', 'semester_id'], 'uq_18_1');
            $table->foreign('student_program_enrollment_id', 'fk_18_1')->references('id')->on('student_program_enrollments')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign('section_id', 'fk_18_2')->references('id')->on('sections')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign('semester_id', 'fk_18_3')->references('id')->on('semesters')->restrictOnDelete()->restrictOnUpdate();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('section_memberships');
    }
};
