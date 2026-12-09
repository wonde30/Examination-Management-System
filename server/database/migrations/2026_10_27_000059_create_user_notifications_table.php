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
        Schema::create('user_notifications', function (Blueprint $table): void {
            $table->engine = 'InnoDB';
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_unicode_ci';
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->string('event_key', 150);
            $table->string('type', 80);
            $table->string('subject', 255);
            $table->text('body');
            $table->unsignedBigInteger('examination_id')->nullable();
            $table->unsignedBigInteger('announcement_id')->nullable();
            $table->dateTime('read_at', 6)->nullable();
            $table->dateTime('created_at', 6);
            $table->unique(['user_id', 'event_key'], 'uq_59_1');
            $table->index(['user_id', 'read_at', 'created_at'], 'ix_59_1');
            $table->foreign('user_id', 'fk_59_1')->references('id')->on('users')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign('examination_id', 'fk_59_2')->references('id')->on('examinations')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign('announcement_id', 'fk_59_3')->references('id')->on('announcements')->restrictOnDelete()->restrictOnUpdate();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('user_notifications');
    }
};
