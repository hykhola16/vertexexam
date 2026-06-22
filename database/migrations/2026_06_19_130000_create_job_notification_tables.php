<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('job_notification_devices')) {
            Schema::create('job_notification_devices', function (Blueprint $table): void {
                $table->id();
                $table->string('public_id', 40)->unique();
                $table->uuid('installation_uuid')->index();
                $table->string('management_secret_hash', 255);
                $table->string('channel', 40)->index();
                $table->string('platform', 40)->index();
                $table->text('push_endpoint')->nullable();
                $table->char('push_endpoint_hash', 64)->nullable()->unique();
                $table->text('push_p256dh')->nullable();
                $table->text('push_auth')->nullable();
                $table->string('push_token', 255)->nullable();
                $table->char('push_token_hash', 64)->nullable()->unique();
                $table->string('device_name', 160)->nullable();
                $table->string('browser_name', 120)->nullable();
                $table->string('browser_version', 60)->nullable();
                $table->string('os_name', 120)->nullable();
                $table->string('os_version', 60)->nullable();
                $table->string('app_version', 60)->nullable();
                $table->string('locale', 20)->nullable();
                $table->string('timezone', 80)->nullable();
                $table->boolean('is_active')->default(true)->index();
                $table->boolean('is_paused')->default(false)->index();
                $table->boolean('is_test_device')->default(false)->index();
                $table->string('permission_status', 40)->default('default')->index();
                $table->unsignedSmallInteger('failure_count')->default(0);
                $table->timestamp('last_seen_at')->nullable()->index();
                $table->timestamp('last_success_at')->nullable();
                $table->timestamp('last_failure_at')->nullable();
                $table->timestamp('disabled_at')->nullable();
                $table->string('disable_reason', 160)->nullable();
                $table->json('metadata')->nullable();
                $table->timestamps();
                $table->softDeletes();
            });
        }

        if (! Schema::hasTable('job_notification_preferences')) {
            Schema::create('job_notification_preferences', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('device_id')->constrained('job_notification_devices')->cascadeOnDelete();
                $table->string('preference_type', 40);
                $table->foreignId('recruitment_id')->nullable()->constrained('job_recruitments')->nullOnDelete();
                $table->string('organization_name', 180)->nullable();
                $table->string('department_name', 180)->nullable();
                $table->string('state_name', 120)->nullable();
                $table->string('district_name', 120)->nullable();
                $table->string('category_name', 120)->nullable();
                $table->string('exam_name', 180)->nullable();
                $table->string('event_type', 80)->nullable();
                $table->boolean('is_enabled')->default(true);
                $table->char('dedupe_key', 64);
                $table->timestamps();

                $table->unique(['device_id', 'dedupe_key'], 'job_notification_preferences_device_dedupe_unique');
                $table->index(['preference_type', 'is_enabled'], 'job_notification_preferences_type_enabled_idx');
            });
        }

        if (! Schema::hasTable('job_notification_events')) {
            Schema::create('job_notification_events', function (Blueprint $table): void {
                $table->id();
                $table->string('public_id', 40)->unique();
                $table->foreignId('recruitment_id')->constrained('job_recruitments')->cascadeOnDelete();
                $table->string('entity_type', 160);
                $table->unsignedBigInteger('entity_id');
                $table->string('event_type', 80)->index();
                $table->string('event_action', 40)->index();
                $table->char('dedupe_key', 64)->unique();
                $table->string('title', 220);
                $table->text('summary')->nullable();
                $table->string('target_url');
                $table->timestamp('occurred_at')->index();
                $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
                $table->json('metadata')->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('job_notification_campaigns')) {
            Schema::create('job_notification_campaigns', function (Blueprint $table): void {
                $table->id();
                $table->string('public_id', 40)->unique();
                $table->foreignId('notification_event_id')->nullable()->constrained('job_notification_events')->nullOnDelete();
                $table->foreignId('recruitment_id')->nullable()->constrained('job_recruitments')->nullOnDelete();
                $table->string('title', 160);
                $table->string('body', 220);
                $table->string('target_url');
                $table->string('image_url')->nullable();
                $table->string('audience_type', 60)->index();
                $table->string('channel', 40)->index();
                $table->string('status', 40)->index();
                $table->boolean('is_test_devices_only')->default(false)->index();
                $table->timestamp('scheduled_at')->nullable()->index();
                $table->timestamp('started_at')->nullable();
                $table->timestamp('completed_at')->nullable();
                $table->timestamp('cancelled_at')->nullable();
                $table->unsignedInteger('total_matched')->default(0);
                $table->unsignedInteger('total_queued')->default(0);
                $table->unsignedInteger('total_sent')->default(0);
                $table->unsignedInteger('total_delivered')->nullable();
                $table->unsignedInteger('total_failed')->default(0);
                $table->unsignedInteger('total_skipped')->default(0);
                $table->foreignId('created_by')->constrained('users')->cascadeOnDelete();
                $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
                $table->json('metadata')->nullable();
                $table->timestamps();

                $table->index(['notification_event_id', 'channel', 'audience_type'], 'job_notification_campaigns_event_channel_audience_idx');
            });
        }

        if (! Schema::hasTable('job_notification_deliveries')) {
            Schema::create('job_notification_deliveries', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('campaign_id')->constrained('job_notification_campaigns')->cascadeOnDelete();
                $table->foreignId('device_id')->constrained('job_notification_devices')->cascadeOnDelete();
                $table->string('channel', 40)->index();
                $table->string('status', 40)->index();
                $table->unsignedSmallInteger('attempt_count')->default(0);
                $table->string('provider_message_id', 190)->nullable();
                $table->string('response_code', 40)->nullable();
                $table->text('response_body')->nullable();
                $table->string('error_code', 80)->nullable();
                $table->text('error_message')->nullable();
                $table->timestamp('queued_at')->nullable()->index();
                $table->timestamp('sent_at')->nullable();
                $table->timestamp('delivered_at')->nullable();
                $table->timestamp('failed_at')->nullable();
                $table->timestamp('next_retry_at')->nullable()->index();
                $table->timestamps();

                $table->unique(['campaign_id', 'device_id', 'channel'], 'job_notification_deliveries_unique_target');
                $table->index(['status', 'next_retry_at'], 'job_notification_deliveries_status_retry_idx');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('job_notification_deliveries');
        Schema::dropIfExists('job_notification_campaigns');
        Schema::dropIfExists('job_notification_events');
        Schema::dropIfExists('job_notification_preferences');
        Schema::dropIfExists('job_notification_devices');
    }
};
