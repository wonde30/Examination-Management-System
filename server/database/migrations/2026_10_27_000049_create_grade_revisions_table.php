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
        Schema::create('grade_revisions', function (Blueprint $table): void {
            $table->engine = 'InnoDB';
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_unicode_ci';
            $table->id();
            $table->unsignedBigInteger('response_id');
            $table->unsignedInteger('revision_no');
            $table->decimal('score', 12, 4);
            $table->enum('method', ['automatic', 'manual']);
            $table->unsignedBigInteger('graded_by')->nullable();
            $table->text('feedback')->nullable();
            $table->dateTime('graded_at', 6);
            $table->unique(['response_id', 'revision_no'], 'uq_49_1');
            $table->foreign('response_id', 'fk_49_1')->references('id')->on('responses')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign('graded_by', 'fk_49_2')->references('id')->on('users')->restrictOnDelete()->restrictOnUpdate();
        });
        DB::statement('ALTER TABLE `grade_revisions` ADD CONSTRAINT `ck_49_1` CHECK (revision_no > 0 AND score >= 0)');
    }

    public function down(): void
    {
        Schema::dropIfExists('grade_revisions');
    }
};
