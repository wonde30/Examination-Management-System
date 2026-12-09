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
        Schema::create('user_unit_scopes', function (Blueprint $table): void {
            $table->engine = 'InnoDB';
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_unicode_ci';
            $table->id();
            $table->unsignedBigInteger('role_user_id');
            $table->unsignedBigInteger('academic_unit_id');
            $table->unique(['role_user_id', 'academic_unit_id'], 'uq_08_1');
            $table->foreign('role_user_id', 'fk_08_1')->references('id')->on('role_user')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign('academic_unit_id', 'fk_08_2')->references('id')->on('academic_units')->restrictOnDelete()->restrictOnUpdate();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('user_unit_scopes');
    }
};
