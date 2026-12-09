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
        Schema::create('question_options', function (Blueprint $table): void {
            $table->engine = 'InnoDB';
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_unicode_ci';
            $table->id();
            $table->unsignedBigInteger('question_version_id');
            $table->unsignedInteger('position');
            $table->text('body');
            $table->unique(['question_version_id', 'position'], 'uq_26_1');
            $table->foreign('question_version_id', 'fk_26_1')->references('id')->on('question_versions')->restrictOnDelete()->restrictOnUpdate();
        });
        DB::statement('ALTER TABLE `question_options` ADD CONSTRAINT `ck_26_1` CHECK (position > 0)');
    }

    public function down(): void
    {
        Schema::dropIfExists('question_options');
    }
};
