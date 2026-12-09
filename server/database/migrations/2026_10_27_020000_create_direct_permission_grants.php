<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('user_permission_grants', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $t->foreignId('permission_id')->constrained('permissions')->restrictOnDelete();
            $t->enum('scope_mode', ['global', 'unit', 'assigned', 'self']);
            $t->foreignId('granted_by')->constrained('users')->restrictOnDelete();
            $t->unique(['user_id', 'permission_id']);
        });
        Schema::create('permission_grant_units', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_permission_grant_id')->constrained('user_permission_grants')->restrictOnDelete();
            $t->foreignId('academic_unit_id')->constrained('academic_units')->restrictOnDelete();
            $t->unique(['user_permission_grant_id', 'academic_unit_id'], 'uq_permission_grant_unit');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('permission_grant_units');
        Schema::dropIfExists('user_permission_grants');
    }
};
