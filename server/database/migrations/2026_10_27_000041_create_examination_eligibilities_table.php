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
        Schema::create('examination_eligibilities', function (Blueprint $table): void {
            $table->engine = 'InnoDB';
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_unicode_ci';
            $table->id();
            $table->unsignedBigInteger('examination_id');
            $table->unsignedBigInteger('course_enrollment_id');
            $table->enum('status', ['eligible', 'ineligible']);
            $table->text('reason')->nullable();
            $table->unsignedBigInteger('decided_by');
            $table->dateTime('decided_at', 6);
            $table->unique(['examination_id', 'course_enrollment_id'], 'uq_41_1');
            $table->foreign('examination_id', 'fk_41_1')->references('id')->on('examinations')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign('course_enrollment_id', 'fk_41_2')->references('id')->on('course_enrollments')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign('decided_by', 'fk_41_3')->references('id')->on('users')->restrictOnDelete()->restrictOnUpdate();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('examination_eligibilities');
    }
};
