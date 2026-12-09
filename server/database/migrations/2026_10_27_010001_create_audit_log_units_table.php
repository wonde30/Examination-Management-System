<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('audit_log_units', function (Blueprint $table): void {
            $table->engine = 'InnoDB';
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_unicode_ci';
            $table->id();
            $table->unsignedBigInteger('audit_log_id');
            $table->unsignedBigInteger('academic_unit_id');
            $table->unique(['audit_log_id', 'academic_unit_id'], 'uq_audit_scope');
            $table->foreign('audit_log_id', 'fk_audit_scope_log')->references('id')->on('audit_logs')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign('academic_unit_id', 'fk_audit_scope_unit')->references('id')->on('academic_units')->restrictOnDelete()->restrictOnUpdate();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('audit_log_units');
    }
};
