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
        Schema::create('responses', function (Blueprint $table): void {
            $table->engine = 'InnoDB';
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_unicode_ci';
            $table->id();
            $table->unsignedBigInteger('attempt_question_id');
            $table->unsignedInteger('save_revision')->default(1);
            $table->dateTime('saved_at', 6);
            $table->unique(['attempt_question_id'], 'uq_44_1');
            $table->foreign('attempt_question_id', 'fk_44_1')->references('id')->on('attempt_questions')->restrictOnDelete()->restrictOnUpdate();
        });
        DB::statement('ALTER TABLE `responses` ADD CONSTRAINT `ck_44_1` CHECK (save_revision > 0)');
    }

    public function down(): void
    {
        Schema::dropIfExists('responses');
    }
};
