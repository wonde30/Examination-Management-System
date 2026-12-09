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
        Schema::create('announcements', function (Blueprint $table): void {
            $table->engine = 'InnoDB';
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_unicode_ci';
            $table->id();
            $table->unsignedBigInteger('created_by');
            $table->string('title', 255);
            $table->text('body');
            $table->enum('audience_mode', ['global', 'targeted']);
            $table->dateTime('published_at', 6)->nullable();
            $table->dateTime('expires_at', 6)->nullable();
            $table->timestamps(6);
            $table->foreign('created_by', 'fk_55_1')->references('id')->on('users')->restrictOnDelete()->restrictOnUpdate();
        });
        DB::statement('ALTER TABLE `announcements` ADD CONSTRAINT `ck_55_1` CHECK (expires_at IS NULL OR published_at IS NULL OR expires_at > published_at)');
    }

    public function down(): void
    {
        Schema::dropIfExists('announcements');
    }
};
