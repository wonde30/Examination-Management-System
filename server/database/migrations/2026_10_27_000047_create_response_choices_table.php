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
        Schema::create('response_choices', function (Blueprint $table): void {
            $table->engine = 'InnoDB';
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_unicode_ci';
            $table->id();
            $table->unsignedBigInteger('response_id');
            $table->unsignedBigInteger('question_option_id');
            $table->unique(['response_id', 'question_option_id'], 'uq_47_1');
            $table->foreign('response_id', 'fk_47_1')->references('id')->on('responses')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign('question_option_id', 'fk_47_2')->references('id')->on('question_options')->restrictOnDelete()->restrictOnUpdate();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('response_choices');
    }
};
