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
        Schema::create('users', function (Blueprint $table): void {
            $table->engine = 'InnoDB';
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_unicode_ci';
            $table->id();
            $table->string('name', 120);
            $table->string('email', 254);
            $table->dateTime('email_verified_at', 6)->nullable();
            $table->string('password', 255);
            $table->rememberToken();
            $table->boolean('is_active')->default(true);
            $table->timestamps(6);
            $table->unique(['email'], 'uq_01_1');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('users');
    }
};
