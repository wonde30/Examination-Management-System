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
        Schema::create('course_offerings', function (Blueprint $table): void {
            $table->engine = 'InnoDB';
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_unicode_ci';
            $table->id();
            $table->unsignedBigInteger('course_id');
            $table->unsignedBigInteger('section_id');
            $table->unsignedBigInteger('semester_id');
            $table->enum('status', ['active', 'closed'])->default('active');
            $table->unique(['course_id', 'section_id', 'semester_id'], 'uq_19_1');
            $table->foreign('course_id', 'fk_19_1')->references('id')->on('courses')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign('section_id', 'fk_19_2')->references('id')->on('sections')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign('semester_id', 'fk_19_3')->references('id')->on('semesters')->restrictOnDelete()->restrictOnUpdate();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('course_offerings');
    }
};
