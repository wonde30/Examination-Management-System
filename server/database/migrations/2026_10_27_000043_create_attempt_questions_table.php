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
        Schema::create('attempt_questions', function (Blueprint $table): void {
            $table->engine = 'InnoDB';
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_unicode_ci';
            $table->id();
            $table->unsignedBigInteger('examination_attempt_id');
            $table->unsignedBigInteger('examination_question_id');
            $table->unsignedInteger('position');
            $table->unique(['examination_attempt_id', 'examination_question_id'], 'uq_43_1');
            $table->unique(['examination_attempt_id', 'position'], 'uq_43_2');
            $table->foreign('examination_attempt_id', 'fk_43_1')->references('id')->on('examination_attempts')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign('examination_question_id', 'fk_43_2')->references('id')->on('examination_questions')->restrictOnDelete()->restrictOnUpdate();
        });
        DB::statement('ALTER TABLE `attempt_questions` ADD CONSTRAINT `ck_43_1` CHECK (position > 0)');
    }

    public function down(): void
    {
        Schema::dropIfExists('attempt_questions');
    }
};
