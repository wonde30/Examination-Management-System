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
        Schema::table('examination_revisions', function (Blueprint $table): void {
            // Optional lab allowlist: JSON array of IPv4/IPv6 addresses or CIDR blocks; null/empty means unrestricted.
            $table->text('allowed_ip_cidrs')->nullable()->after('question_order');
        });
        Schema::table('examination_attempts', function (Blueprint $table): void {
            $table->string('started_ip_address', 45)->nullable()->after('status');
            $table->string('started_user_agent', 1024)->nullable()->after('started_ip_address');
        });
    }

    public function down(): void
    {
        Schema::table('examination_revisions', function (Blueprint $table): void {
            $table->dropColumn('allowed_ip_cidrs');
        });
        Schema::table('examination_attempts', function (Blueprint $table): void {
            $table->dropColumn(['started_ip_address', 'started_user_agent']);
        });
    }
};
