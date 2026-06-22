<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('job_notification_devices') && ! Schema::hasColumn('job_notification_devices', 'provider')) {
            Schema::table('job_notification_devices', function (Blueprint $table): void {
                $table->string('provider', 40)->nullable()->after('channel')->index();
            });
        }

        if (Schema::hasTable('job_notification_campaigns') && ! Schema::hasColumn('job_notification_campaigns', 'provider')) {
            Schema::table('job_notification_campaigns', function (Blueprint $table): void {
                $table->string('provider', 40)->nullable()->after('channel')->index();
                $table->timestamp('last_reconciled_at')->nullable()->after('completed_at');
            });
        }

        if (Schema::hasTable('job_notification_deliveries')) {
            Schema::table('job_notification_deliveries', function (Blueprint $table): void {
                if (! Schema::hasColumn('job_notification_deliveries', 'public_id')) {
                    $table->string('public_id', 40)->nullable()->after('id');
                    $table->unique('public_id');
                }
                if (! Schema::hasColumn('job_notification_deliveries', 'provider')) {
                    $table->string('provider', 40)->nullable()->after('channel')->index();
                }
                if (! Schema::hasColumn('job_notification_deliveries', 'failure_category')) {
                    $table->string('failure_category', 80)->nullable()->after('status')->index();
                }
                if (! Schema::hasColumn('job_notification_deliveries', 'is_retryable')) {
                    $table->boolean('is_retryable')->default(false)->after('failure_category')->index();
                }
                if (! Schema::hasColumn('job_notification_deliveries', 'last_attempt_at')) {
                    $table->timestamp('last_attempt_at')->nullable()->after('failed_at')->index();
                }
                if (! Schema::hasColumn('job_notification_deliveries', 'retry_exhausted_at')) {
                    $table->timestamp('retry_exhausted_at')->nullable()->after('next_retry_at');
                }
                if (! Schema::hasColumn('job_notification_deliveries', 'retry_cancelled_at')) {
                    $table->timestamp('retry_cancelled_at')->nullable()->after('retry_exhausted_at');
                }
                if (! Schema::hasColumn('job_notification_deliveries', 'metadata')) {
                    $table->json('metadata')->nullable()->after('retry_cancelled_at');
                }
            });

            if (! Schema::hasColumn('job_notification_deliveries', 'public_id')) {
                // no-op safeguard for static analysis
            }
        }

        if (! Schema::hasTable('job_notification_delivery_attempts')) {
            Schema::create('job_notification_delivery_attempts', function (Blueprint $table): void {
                $table->id();
                $table->string('public_id', 40)->unique();
                $table->foreignId('delivery_id')->constrained('job_notification_deliveries')->cascadeOnDelete();
                $table->unsignedSmallInteger('attempt_number');
                $table->string('provider', 40)->index();
                $table->string('channel', 40)->index();
                $table->timestamp('started_at')->nullable()->index();
                $table->timestamp('completed_at')->nullable();
                $table->string('status', 40)->index();
                $table->string('response_code', 40)->nullable();
                $table->string('provider_message_id', 190)->nullable();
                $table->string('failure_category', 80)->nullable()->index();
                $table->boolean('is_retryable')->default(false)->index();
                $table->text('error_message')->nullable();
                $table->unsignedInteger('latency_ms')->nullable();
                $table->json('metadata')->nullable();
                $table->timestamps();

                $table->index(['delivery_id', 'created_at'], 'job_notification_attempts_delivery_created_idx');
            });
        }

        if (! Schema::hasTable('job_notification_clicks')) {
            Schema::create('job_notification_clicks', function (Blueprint $table): void {
                $table->id();
                $table->string('public_id', 40)->unique();
                $table->foreignId('delivery_id')->constrained('job_notification_deliveries')->cascadeOnDelete();
                $table->foreignId('campaign_id')->constrained('job_notification_campaigns')->cascadeOnDelete();
                $table->foreignId('device_id')->nullable()->constrained('job_notification_devices')->nullOnDelete();
                $table->timestamp('first_clicked_at')->nullable()->index();
                $table->timestamp('last_clicked_at')->nullable();
                $table->unsignedInteger('click_count')->default(0);
                $table->string('target_url', 2000);
                $table->char('user_agent_hash', 64)->nullable();
                $table->char('ip_hash', 64)->nullable();
                $table->timestamps();

                $table->unique('delivery_id');
                $table->index(['campaign_id', 'first_clicked_at'], 'job_notification_clicks_campaign_clicked_idx');
            });
        }

        if (! Schema::hasTable('job_notification_campaign_metrics')) {
            Schema::create('job_notification_campaign_metrics', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('campaign_id')->constrained('job_notification_campaigns')->cascadeOnDelete();
                $table->unsignedInteger('matched_count')->default(0);
                $table->unsignedInteger('queued_count')->default(0);
                $table->unsignedInteger('sent_count')->default(0);
                $table->unsignedInteger('provider_accepted_count')->default(0);
                $table->unsignedInteger('failed_count')->default(0);
                $table->unsignedInteger('skipped_count')->default(0);
                $table->unsignedInteger('clicked_count')->default(0);
                $table->unsignedInteger('unique_clicked_devices')->default(0);
                $table->unsignedInteger('invalid_subscription_count')->default(0);
                $table->unsignedInteger('expired_subscription_count')->default(0);
                $table->unsignedInteger('permission_revoked_count')->default(0);
                $table->unsignedInteger('transient_failure_count')->default(0);
                $table->unsignedInteger('permanent_failure_count')->default(0);
                $table->unsignedInteger('retry_count')->default(0);
                $table->timestamp('first_sent_at')->nullable();
                $table->timestamp('last_sent_at')->nullable();
                $table->timestamp('completed_at')->nullable();
                $table->decimal('send_rate', 8, 4)->nullable();
                $table->decimal('failure_rate', 8, 4)->nullable();
                $table->decimal('click_rate', 8, 4)->nullable();
                $table->timestamps();

                $table->unique('campaign_id');
            });
        }

        if (! Schema::hasTable('job_notification_daily_metrics')) {
            Schema::create('job_notification_daily_metrics', function (Blueprint $table): void {
                $table->id();
                $table->date('metric_date')->index();
                $table->char('dimensions_hash', 64);
                $table->string('channel', 40)->nullable()->index();
                $table->string('provider', 40)->nullable()->index();
                $table->string('platform', 40)->nullable()->index();
                $table->string('event_type', 80)->nullable()->index();
                $table->unsignedBigInteger('organization_id')->nullable()->index();
                $table->unsignedBigInteger('state_id')->nullable()->index();
                $table->unsignedBigInteger('category_id')->nullable()->index();
                $table->unsignedInteger('devices_total')->default(0);
                $table->unsignedInteger('devices_active')->default(0);
                $table->unsignedInteger('devices_new')->default(0);
                $table->unsignedInteger('devices_paused')->default(0);
                $table->unsignedInteger('devices_disabled')->default(0);
                $table->unsignedInteger('devices_invalid')->default(0);
                $table->unsignedInteger('preferences_created')->default(0);
                $table->unsignedInteger('preferences_removed')->default(0);
                $table->unsignedInteger('campaigns_created')->default(0);
                $table->unsignedInteger('campaigns_sent')->default(0);
                $table->unsignedInteger('deliveries_matched')->default(0);
                $table->unsignedInteger('deliveries_queued')->default(0);
                $table->unsignedInteger('deliveries_sent')->default(0);
                $table->unsignedInteger('deliveries_provider_accepted')->default(0);
                $table->unsignedInteger('deliveries_failed')->default(0);
                $table->unsignedInteger('deliveries_skipped')->default(0);
                $table->unsignedInteger('clicks')->default(0);
                $table->unsignedInteger('unique_click_devices')->default(0);
                $table->timestamps();

                $table->unique(['metric_date', 'dimensions_hash'], 'job_notification_daily_metrics_unique');
            });
        }

        if (! Schema::hasTable('job_notification_provider_metrics')) {
            Schema::create('job_notification_provider_metrics', function (Blueprint $table): void {
                $table->id();
                $table->timestamp('metric_hour')->index();
                $table->string('provider', 40)->index();
                $table->string('channel', 40)->index();
                $table->unsignedInteger('requests_total')->default(0);
                $table->unsignedInteger('requests_accepted')->default(0);
                $table->unsignedInteger('requests_failed')->default(0);
                $table->unsignedInteger('rate_limited_count')->default(0);
                $table->unsignedInteger('timeout_count')->default(0);
                $table->unsignedInteger('invalid_subscription_count')->default(0);
                $table->unsignedInteger('permission_revoked_count')->default(0);
                $table->unsignedInteger('provider_4xx_count')->default(0);
                $table->unsignedInteger('provider_5xx_count')->default(0);
                $table->unsignedInteger('average_latency_ms')->nullable();
                $table->unsignedInteger('p95_latency_ms')->nullable();
                $table->timestamps();

                $table->unique(['metric_hour', 'provider', 'channel'], 'job_notification_provider_metrics_unique');
            });
        }

        if (! Schema::hasTable('job_notification_operational_alerts')) {
            Schema::create('job_notification_operational_alerts', function (Blueprint $table): void {
                $table->id();
                $table->string('public_id', 40)->unique();
                $table->string('alert_type', 80)->index();
                $table->string('severity', 20)->index();
                $table->string('title', 180);
                $table->text('message');
                $table->string('provider', 40)->nullable()->index();
                $table->string('channel', 40)->nullable()->index();
                $table->foreignId('campaign_id')->nullable()->constrained('job_notification_campaigns')->nullOnDelete();
                $table->foreignId('delivery_id')->nullable()->constrained('job_notification_deliveries')->nullOnDelete();
                $table->string('dedupe_key', 120)->index();
                $table->string('active_dedupe_key', 120)->nullable()->unique();
                $table->string('status', 20)->default('open')->index();
                $table->timestamp('triggered_at')->index();
                $table->timestamp('acknowledged_at')->nullable();
                $table->foreignId('acknowledged_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('resolved_at')->nullable();
                $table->json('metadata')->nullable();
                $table->timestamps();
            });
        }

        if (Schema::hasTable('job_notification_devices')) {
            DB::table('job_notification_devices')
                ->whereNull('provider')
                ->orderBy('id')
                ->lazyById()
                ->each(function ($row): void {
                    DB::table('job_notification_devices')->where('id', $row->id)->update([
                        'provider' => $row->channel === 'mobile_push' ? 'onesignal' : 'web_push',
                    ]);
                });
        }

        if (Schema::hasTable('job_notification_campaigns')) {
            DB::table('job_notification_campaigns')
                ->whereNull('provider')
                ->orderBy('id')
                ->lazyById()
                ->each(function ($row): void {
                    DB::table('job_notification_campaigns')->where('id', $row->id)->update([
                        'provider' => $row->channel === 'mobile_push' ? 'onesignal' : 'web_push',
                    ]);
                });
        }

        if (Schema::hasTable('job_notification_deliveries')) {
            DB::table('job_notification_deliveries')
                ->where(function ($query): void {
                    $query->whereNull('provider')->orWhereNull('public_id');
                })
                ->orderBy('id')
                ->lazyById()
                ->each(function ($row): void {
                    DB::table('job_notification_deliveries')->where('id', $row->id)->update([
                        'public_id' => $row->public_id ?: 'JDL-'.strtoupper(Str::random(10)),
                        'provider' => $row->channel === 'mobile_push' ? 'onesignal' : 'web_push',
                    ]);
                });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('job_notification_operational_alerts');
        Schema::dropIfExists('job_notification_provider_metrics');
        Schema::dropIfExists('job_notification_daily_metrics');
        Schema::dropIfExists('job_notification_campaign_metrics');
        Schema::dropIfExists('job_notification_clicks');
        Schema::dropIfExists('job_notification_delivery_attempts');

        if (Schema::hasTable('job_notification_deliveries')) {
            Schema::table('job_notification_deliveries', function (Blueprint $table): void {
                foreach (['public_id', 'provider', 'failure_category', 'is_retryable', 'last_attempt_at', 'retry_exhausted_at', 'retry_cancelled_at', 'metadata'] as $column) {
                    if (Schema::hasColumn('job_notification_deliveries', $column)) {
                        $table->dropColumn($column);
                    }
                }
            });
        }

        if (Schema::hasTable('job_notification_campaigns')) {
            Schema::table('job_notification_campaigns', function (Blueprint $table): void {
                foreach (['provider', 'last_reconciled_at'] as $column) {
                    if (Schema::hasColumn('job_notification_campaigns', $column)) {
                        $table->dropColumn($column);
                    }
                }
            });
        }

        if (Schema::hasTable('job_notification_devices') && Schema::hasColumn('job_notification_devices', 'provider')) {
            Schema::table('job_notification_devices', function (Blueprint $table): void {
                $table->dropColumn('provider');
            });
        }
    }
};
