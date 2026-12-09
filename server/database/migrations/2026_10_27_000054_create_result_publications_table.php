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
        Schema::create('result_publications', function (Blueprint $table): void {
            $table->engine = 'InnoDB';
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_unicode_ci';
            $table->id();
            $table->unsignedBigInteger('result_version_id');
            $table->unsignedBigInteger('published_by');
            $table->dateTime('published_at', 6);
            $table->unsignedBigInteger('revoked_by')->nullable();
            $table->dateTime('revoked_at', 6)->nullable();
            $table->text('revocation_reason')->nullable();
            $table->unique(['result_version_id'], 'uq_54_1');
            $table->foreign('result_version_id', 'fk_54_1')->references('id')->on('result_versions')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign('published_by', 'fk_54_2')->references('id')->on('users')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign('revoked_by', 'fk_54_3')->references('id')->on('users')->restrictOnDelete()->restrictOnUpdate();
        });
        DB::statement('ALTER TABLE `result_publications` ADD CONSTRAINT `ck_54_1` CHECK (revoked_at IS NULL OR revoked_at >= published_at)');
    }

    public function down(): void
    {
        Schema::dropIfExists('result_publications');
    }
};
