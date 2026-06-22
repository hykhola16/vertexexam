<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('admin_backup_restores', function (Blueprint $table): void {
            $table->id();
            $table->string('public_id', 40)->unique();
            $table->foreignId('admin_backup_id')->constrained('admin_backups')->cascadeOnDelete();
            $table->string('restore_mode', 40)->index();
            $table->string('status', 40)->default('pending')->index();
            $table->string('target_environment', 80)->nullable();
            $table->string('target_connection_name', 80)->nullable()->index();
            $table->string('target_database_name_masked', 190)->nullable();
            $table->string('target_host_masked', 190)->nullable();
            $table->foreignId('requested_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->timestamp('started_at')->nullable()->index();
            $table->timestamp('completed_at')->nullable()->index();
            $table->timestamp('failed_at')->nullable()->index();
            $table->timestamp('cancelled_at')->nullable();
            $table->foreignId('pre_restore_backup_id')->nullable()->constrained('admin_backups')->nullOnDelete();
            $table->timestamp('dry_run_completed_at')->nullable();
            $table->json('dry_run_report')->nullable();
            $table->json('validation_report')->nullable();
            $table->json('smoke_test_report')->nullable();
            $table->json('cutover_report')->nullable();
            $table->string('failure_stage', 80)->nullable();
            $table->text('failure_message')->nullable();
            $table->string('rollback_status', 40)->nullable();
            $table->json('metadata')->nullable();
            $table->timestamps();

            $table->index(['status', 'created_at'], 'admin_backup_restores_status_created_idx');
        });

        Schema::create('admin_backup_restore_steps', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('restore_id')->constrained('admin_backup_restores')->cascadeOnDelete();
            $table->string('step_key', 80)->index();
            $table->string('step_label', 120);
            $table->string('status', 20)->default('pending')->index();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->unsignedBigInteger('duration_ms')->nullable();
            $table->text('message')->nullable();
            $table->json('details')->nullable();
            $table->timestamps();

            $table->index(['restore_id', 'created_at'], 'admin_backup_restore_steps_restore_created_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('admin_backup_restore_steps');
        Schema::dropIfExists('admin_backup_restores');
    }
};
