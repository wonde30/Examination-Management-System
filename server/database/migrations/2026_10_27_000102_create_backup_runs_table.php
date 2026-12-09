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
        Schema::create('backup_runs', function (Blueprint $table): void {
            $table->engine = 'InnoDB';
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_unicode_ci';
            $table->id();
            $table->enum('operation', ['backup', 'restore']);
            $table->unsignedBigInteger('source_backup_id')->nullable();
            $table->string('artifact_reference', 255)->nullable();
            $table->string('sha256', 64)->nullable();
            $table->enum('status', ['queued', 'running', 'succeeded', 'failed'])->default('queued');
            $table->unsignedBigInteger('requested_by');
            $table->dateTime('started_at', 6)->nullable();
            $table->dateTime('completed_at', 6)->nullable();
            $table->text('error_message')->nullable();
            $table->foreign('source_backup_id', 'fk_62_1')->references('id')->on('backup_runs')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign('requested_by', 'fk_62_2')->references('id')->on('users')->restrictOnDelete()->restrictOnUpdate();
        });
        DB::statement('ALTER TABLE `backup_runs` ADD CONSTRAINT `ck_62_1` CHECK (completed_at IS NULL OR (started_at IS NOT NULL AND completed_at >= started_at))');
    }

    public function down(): void
    {
        Schema::dropIfExists('backup_runs');
    }
};
