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
        Schema::create('result_versions', function (Blueprint $table): void {
            $table->engine = 'InnoDB';
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_unicode_ci';
            $table->id();
            $table->unsignedBigInteger('result_id');
            $table->unsignedInteger('version_no');
            $table->enum('status', ['draft', 'in_review', 'approved', 'rejected', 'published', 'superseded'])->default('draft');
            $table->unsignedBigInteger('calculated_by')->nullable();
            $table->dateTime('calculated_at', 6);
            $table->unique(['result_id', 'version_no'], 'uq_51_1');
            $table->foreign('result_id', 'fk_51_1')->references('id')->on('results')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign('calculated_by', 'fk_51_2')->references('id')->on('users')->restrictOnDelete()->restrictOnUpdate();
        });
        DB::statement('ALTER TABLE `result_versions` ADD CONSTRAINT `ck_51_1` CHECK (version_no > 0)');
    }

    public function down(): void
    {
        Schema::dropIfExists('result_versions');
    }
};
