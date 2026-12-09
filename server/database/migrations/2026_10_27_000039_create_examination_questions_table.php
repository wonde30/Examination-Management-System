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
        Schema::create('examination_questions', function (Blueprint $table): void {
            $table->engine = 'InnoDB';
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_unicode_ci';
            $table->id();
            $table->unsignedBigInteger('examination_revision_id');
            $table->unsignedBigInteger('question_version_id');
            $table->unsignedInteger('position');
            $table->decimal('max_mark', 12, 4);
            $table->unique(['examination_revision_id', 'question_version_id'], 'uq_39_1');
            $table->unique(['examination_revision_id', 'position'], 'uq_39_2');
            $table->foreign('examination_revision_id', 'fk_39_1')->references('id')->on('examination_revisions')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign('question_version_id', 'fk_39_2')->references('id')->on('question_versions')->restrictOnDelete()->restrictOnUpdate();
        });
        DB::statement('ALTER TABLE `examination_questions` ADD CONSTRAINT `ck_39_1` CHECK (position > 0 AND max_mark > 0)');
    }

    public function down(): void
    {
        Schema::dropIfExists('examination_questions');
    }
};
