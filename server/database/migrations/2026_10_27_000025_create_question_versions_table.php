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
        Schema::create('question_versions', function (Blueprint $table): void {
            $table->engine = 'InnoDB';
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_unicode_ci';
            $table->id();
            $table->unsignedBigInteger('question_id');
            $table->unsignedInteger('version_no');
            $table->unsignedBigInteger('question_type_id');
            $table->text('prompt');
            $table->text('explanation')->nullable();
            $table->dateTime('created_at', 6);
            $table->unique(['question_id', 'version_no'], 'uq_25_1');
            $table->foreign('question_id', 'fk_25_1')->references('id')->on('questions')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign('question_type_id', 'fk_25_2')->references('id')->on('question_types')->restrictOnDelete()->restrictOnUpdate();
        });
        DB::statement('ALTER TABLE `question_versions` ADD CONSTRAINT `ck_25_1` CHECK (version_no > 0)');
    }

    public function down(): void
    {
        Schema::dropIfExists('question_versions');
    }
};
