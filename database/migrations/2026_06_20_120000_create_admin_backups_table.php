<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('admin_backups', function (Blueprint $table): void {
            $table->id();
            $table->string('public_id', 40)->unique();
            $table->string('backup_type', 40)->index();
            $table->string('label', 190)->nullable();
            $table->string('status', 40)->default('pending')->index();
            $table->string('storage_disk', 60)->nullable()->index();
            $table->string('storage_path', 1024)->nullable();
            $table->string('database_filename', 255)->nullable();
            $table->string('package_filename', 255)->nullable();
            $table->unsignedBigInteger('size_bytes')->nullable();
            $table->char('checksum_sha256', 64)->nullable();
            $table->boolean('is_encrypted')->default(false);
            $table->string('source_environment', 60)->nullable();
            $table->string('app_version', 80)->nullable();
            $table->string('php_version', 40)->nullable();
            $table->string('laravel_version', 40)->nullable();
            $table->string('database_driver', 40)->nullable();
            $table->string('database_name_masked', 190)->nullable();
            $table->unsignedInteger('migration_count')->default(0);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('started_at')->nullable()->index();
            $table->timestamp('completed_at')->nullable()->index();
            $table->timestamp('failed_at')->nullable()->index();
            $table->timestamp('retention_until')->nullable()->index();
            $table->text('failure_message')->nullable();
            $table->json('manifest')->nullable();
            $table->json('metadata')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['status', 'created_at'], 'admin_backups_status_created_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('admin_backups');
    }
};
