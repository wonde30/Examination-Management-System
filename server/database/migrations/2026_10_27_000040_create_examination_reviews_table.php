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
        Schema::create('examination_reviews', function (Blueprint $table): void {
            $table->engine = 'InnoDB';
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_unicode_ci';
            $table->id();
            $table->unsignedBigInteger('examination_revision_id');
            $table->unsignedBigInteger('reviewer_id');
            $table->enum('decision', ['approve', 'reject', 'request_changes']);
            $table->text('comments')->nullable();
            $table->dateTime('reviewed_at', 6);
            $table->foreign('examination_revision_id', 'fk_40_1')->references('id')->on('examination_revisions')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign('reviewer_id', 'fk_40_2')->references('id')->on('users')->restrictOnDelete()->restrictOnUpdate();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('examination_reviews');
    }
};
