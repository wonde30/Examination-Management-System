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
        Schema::create('questions', function (Blueprint $table): void {
            $table->engine = 'InnoDB';
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_unicode_ci';
            $table->id();
            $table->unsignedBigInteger('question_category_id');
            $table->unsignedBigInteger('author_id');
            $table->enum('status', ['active', 'archived'])->default('active');
            $table->timestamps(6);
            $table->foreign('question_category_id', 'fk_24_1')->references('id')->on('question_categories')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign('author_id', 'fk_24_2')->references('id')->on('users')->restrictOnDelete()->restrictOnUpdate();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('questions');
    }
};
