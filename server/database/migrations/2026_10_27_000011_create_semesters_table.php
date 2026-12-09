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
        Schema::create('semesters', function (Blueprint $table): void {
            $table->engine = 'InnoDB';
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_unicode_ci';
            $table->id();
            $table->unsignedBigInteger('academic_year_id');
            $table->string('code', 30);
            $table->date('starts_on');
            $table->date('ends_on');
            $table->unique(['academic_year_id', 'code'], 'uq_11_1');
            $table->foreign('academic_year_id', 'fk_11_1')->references('id')->on('academic_years')->restrictOnDelete()->restrictOnUpdate();
        });
        DB::statement('ALTER TABLE `semesters` ADD CONSTRAINT `ck_11_1` CHECK (ends_on >= starts_on)');
    }

    public function down(): void
    {
        Schema::dropIfExists('semesters');
    }
};
