<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('audit_logs', function (Blueprint $table) {
            $table->index('created_at', 'idx_audit_logs_created_at');
        });

        Schema::table('examination_attempts', function (Blueprint $table) {
            $table->index(['examination_revision_id', 'status'], 'idx_attempts_revision_status');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('audit_logs', function (Blueprint $table) {
            $table->dropIndex('idx_audit_logs_created_at');
        });

        Schema::table('examination_attempts', function (Blueprint $table) {
            $table->dropIndex('idx_attempts_revision_status');
        });
    }
};