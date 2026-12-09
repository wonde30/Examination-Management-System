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
        Schema::create('result_version_grades', function (Blueprint $table): void {
            $table->engine = 'InnoDB';
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_unicode_ci';
            $table->id();
            $table->unsignedBigInteger('result_version_id');
            $table->unsignedBigInteger('grade_revision_id');
            $table->unique(['result_version_id', 'grade_revision_id'], 'uq_52_1');
            $table->foreign('result_version_id', 'fk_52_1')->references('id')->on('result_versions')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign('grade_revision_id', 'fk_52_2')->references('id')->on('grade_revisions')->restrictOnDelete()->restrictOnUpdate();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('result_version_grades');
    }
};
