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
        Schema::table('role_user', function (Blueprint $table): void {
            $table->dateTime('expires_at', 6)->nullable()->after('scope_mode');
            $table->index(['expires_at'], 'idx_role_user_expires_at');
        });
        Schema::table('user_permission_grants', function (Blueprint $table): void {
            $table->dateTime('expires_at', 6)->nullable()->after('scope_mode');
            $table->index(['expires_at'], 'idx_user_permission_grants_expires_at');
        });
    }

    public function down(): void
    {
        Schema::table('role_user', function (Blueprint $table): void {
            $table->dropIndex('idx_role_user_expires_at');
            $table->dropColumn('expires_at');
        });
        Schema::table('user_permission_grants', function (Blueprint $table): void {
            $table->dropIndex('idx_user_permission_grants_expires_at');
            $table->dropColumn('expires_at');
        });
    }
};
