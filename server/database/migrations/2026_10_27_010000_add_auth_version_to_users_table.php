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
        Schema::table('users', function (Blueprint $table): void {
            $table->unsignedInteger('auth_version')->default(1);
        });
        DB::statement('ALTER TABLE `users` ADD CONSTRAINT `ck_users_auth_version` CHECK (auth_version > 0)');
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE `users` DROP CHECK `ck_users_auth_version`');
        Schema::table('users', function (Blueprint $table): void {
            $table->dropColumn('auth_version');
        });
    }
};
