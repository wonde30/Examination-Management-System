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
        Schema::create('response_matches', function (Blueprint $table): void {
            $table->engine = 'InnoDB';
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_unicode_ci';
            $table->id();
            $table->unsignedBigInteger('response_id');
            $table->unsignedBigInteger('left_item_id');
            $table->unsignedBigInteger('right_item_id');
            $table->unique(['response_id', 'left_item_id'], 'uq_48_1');
            $table->foreign('response_id', 'fk_48_1')->references('id')->on('responses')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign('left_item_id', 'fk_48_2')->references('id')->on('matching_left_items')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign('right_item_id', 'fk_48_3')->references('id')->on('matching_right_items')->restrictOnDelete()->restrictOnUpdate();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('response_matches');
    }
};
