<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('admin_mail_threads', function (Blueprint $table) {
            $table->id();
            $table->foreignId('recipient_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('created_by_admin_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('recipient_name')->nullable();
            $table->string('recipient_email');
            $table->string('subject');
            $table->string('status')->default('active');
            $table->string('sync_status')->default('local_only');
            $table->timestamp('last_message_at')->nullable();
            $table->string('last_direction')->default('outgoing');
            $table->json('meta')->nullable();
            $table->timestamps();

            $table->index(['recipient_email', 'last_message_at']);
        });

        Schema::create('admin_mail_messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('thread_id')->constrained('admin_mail_threads')->cascadeOnDelete();
            $table->foreignId('admin_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('recipient_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('direction')->default('outgoing');
            $table->string('status')->default('sent');
            $table->string('from_name')->nullable();
            $table->string('from_email')->nullable();
            $table->string('to_name')->nullable();
            $table->string('to_email');
            $table->string('subject');
            $table->longText('body');
            $table->timestamp('sent_at')->nullable();
            $table->timestamp('received_at')->nullable();
            $table->string('provider_message_id')->nullable();
            $table->text('error_message')->nullable();
            $table->json('meta')->nullable();
            $table->timestamps();

            $table->index(['thread_id', 'created_at']);
        });

        Schema::create('admin_notification_campaigns', function (Blueprint $table) {
            $table->id();
            $table->foreignId('admin_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('title');
            $table->text('body');
            $table->string('type')->default('info');
            $table->string('action_url')->nullable();
            $table->json('channels');
            $table->json('audience')->nullable();
            $table->unsignedInteger('recipient_count')->default(0);
            $table->string('status')->default('queued');
            $table->timestamp('sent_at')->nullable();
            $table->json('meta')->nullable();
            $table->timestamps();
        });

        Schema::create('admin_notification_deliveries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('campaign_id')->constrained('admin_notification_campaigns')->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('channel');
            $table->string('status')->default('queued');
            $table->string('external_message_id')->nullable();
            $table->timestamp('delivered_at')->nullable();
            $table->text('error_message')->nullable();
            $table->json('meta')->nullable();
            $table->timestamps();

            $table->index(['campaign_id', 'channel']);
            $table->index(['user_id', 'channel']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('admin_notification_deliveries');
        Schema::dropIfExists('admin_notification_campaigns');
        Schema::dropIfExists('admin_mail_messages');
        Schema::dropIfExists('admin_mail_threads');
    }
};
