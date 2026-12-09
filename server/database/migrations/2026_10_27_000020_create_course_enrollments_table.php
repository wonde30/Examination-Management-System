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
        Schema::create('course_enrollments', function (Blueprint $table): void {
            $table->engine = 'InnoDB';
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_unicode_ci';
            $table->id();
            $table->unsignedBigInteger('course_offering_id');
            $table->unsignedBigInteger('student_id');
            $table->enum('status', ['active', 'withdrawn', 'completed'])->default('active');
            $table->timestamps(6);
            $table->unique(['course_offering_id', 'student_id'], 'uq_20_1');
            $table->foreign('course_offering_id', 'fk_20_1')->references('id')->on('course_offerings')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign('student_id', 'fk_20_2')->references('user_id')->on('student_profiles')->restrictOnDelete()->restrictOnUpdate();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('course_enrollments');
    }
};
