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
        Schema::create('instructor_assignments', function (Blueprint $table): void {
            $table->engine = 'InnoDB';
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_unicode_ci';
            $table->id();
            $table->unsignedBigInteger('course_offering_id');
            $table->unsignedBigInteger('instructor_id');
            $table->timestamps(6);
            $table->unique(['course_offering_id', 'instructor_id'], 'uq_21_1');
            $table->foreign('course_offering_id', 'fk_21_1')->references('id')->on('course_offerings')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign('instructor_id', 'fk_21_2')->references('user_id')->on('instructor_profiles')->restrictOnDelete()->restrictOnUpdate();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('instructor_assignments');
    }
};
