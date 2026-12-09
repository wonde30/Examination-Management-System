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
        Schema::create('examination_revisions', function (Blueprint $table): void {
            $table->engine = 'InnoDB';
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_unicode_ci';
            $table->id();
            $table->unsignedBigInteger('examination_id');
            $table->unsignedInteger('revision_no');
            $table->string('title', 255);
            $table->text('instructions');
            $table->unsignedBigInteger('examination_type_id');
            $table->dateTime('starts_at', 6);
            $table->dateTime('ends_at', 6);
            $table->unsignedInteger('duration_seconds');
            $table->unsignedInteger('attempt_limit')->default(1);
            $table->enum('question_order', ['fixed', 'random'])->default('fixed');
            $table->decimal('weight_percent', 12, 4);
            $table->unsignedBigInteger('grading_scale_id')->nullable();
            $table->unsignedInteger('rounding_places')->default(2);
            $table->enum('status', ['draft', 'in_review', 'approved', 'rejected', 'scheduled', 'published', 'unpublished', 'cancelled', 'superseded'])->default('draft');
            $table->timestamps(6);
            $table->unique(['examination_id', 'revision_no'], 'uq_38_1');
            $table->index(['status', 'starts_at', 'ends_at'], 'ix_38_1');
            $table->foreign('examination_id', 'fk_38_1')->references('id')->on('examinations')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign('examination_type_id', 'fk_38_2')->references('id')->on('examination_types')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign('grading_scale_id', 'fk_38_3')->references('id')->on('grading_scales')->restrictOnDelete()->restrictOnUpdate();
        });
        DB::statement('ALTER TABLE `examination_revisions` ADD CONSTRAINT `ck_38_1` CHECK (revision_no > 0)');
        DB::statement('ALTER TABLE `examination_revisions` ADD CONSTRAINT `ck_38_2` CHECK (ends_at > starts_at)');
        DB::statement('ALTER TABLE `examination_revisions` ADD CONSTRAINT `ck_38_3` CHECK (duration_seconds > 0 AND attempt_limit > 0)');
        DB::statement('ALTER TABLE `examination_revisions` ADD CONSTRAINT `ck_38_4` CHECK (weight_percent > 0 AND weight_percent <= 100)');
        DB::statement('ALTER TABLE `examination_revisions` ADD CONSTRAINT `ck_38_5` CHECK (rounding_places <= 4)');
    }

    public function down(): void
    {
        Schema::dropIfExists('examination_revisions');
    }
};
