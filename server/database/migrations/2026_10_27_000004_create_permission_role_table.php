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
        Schema::create('permission_role', function (Blueprint $table): void {
            $table->engine = 'InnoDB';
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_unicode_ci';
            $table->id();
            $table->unsignedBigInteger('role_id');
            $table->unsignedBigInteger('permission_id');
            $table->unique(['role_id', 'permission_id'], 'uq_04_1');
            $table->foreign('role_id', 'fk_04_1')->references('id')->on('roles')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign('permission_id', 'fk_04_2')->references('id')->on('permissions')->restrictOnDelete()->restrictOnUpdate();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('permission_role');
    }
};
