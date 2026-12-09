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
        Schema::create('examination_attempts', function (Blueprint $table): void {
            $table->engine = 'InnoDB';
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_unicode_ci';
            $table->id();
            $table->unsignedBigInteger('examination_eligibility_id');
            $table->unsignedBigInteger('examination_revision_id');
            $table->unsignedInteger('attempt_no');
            $table->dateTime('started_at', 6);
            $table->dateTime('deadline_at', 6);
            $table->dateTime('submitted_at', 6)->nullable();
            $table->enum('status', ['in_progress', 'submitted', 'auto_submitted', 'voided'])->default('in_progress');
            $table->unique(['examination_eligibility_id', 'attempt_no'], 'uq_42_1');
            $table->index(['status', 'deadline_at'], 'ix_42_1');
            $table->foreign('examination_eligibility_id', 'fk_42_1')->references('id')->on('examination_eligibilities')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign('examination_revision_id', 'fk_42_2')->references('id')->on('examination_revisions')->restrictOnDelete()->restrictOnUpdate();
        });
        DB::statement('ALTER TABLE `examination_attempts` ADD CONSTRAINT `ck_42_1` CHECK (attempt_no > 0)');
        DB::statement('ALTER TABLE `examination_attempts` ADD CONSTRAINT `ck_42_2` CHECK (deadline_at > started_at)');
        DB::statement('ALTER TABLE `examination_attempts` ADD CONSTRAINT `ck_42_3` CHECK (submitted_at IS NULL OR submitted_at >= started_at)');
    }

    public function down(): void
    {
        Schema::dropIfExists('examination_attempts');
    }
};
