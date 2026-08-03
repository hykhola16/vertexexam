<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('registration_verifications', function (Blueprint $table) {
            $table->string('delivery_status', 32)->default('queued')->after('delivery_destination')->index();
            $table->uuid('delivery_attempt_token')->nullable()->after('delivery_status')->unique();
            $table->timestamp('delivery_requested_at')->nullable()->after('delivery_attempt_token');
            $table->timestamp('delivery_started_at')->nullable()->after('delivery_requested_at');
            $table->timestamp('delivered_at')->nullable()->after('delivery_started_at');
            $table->timestamp('delivery_failed_at')->nullable()->after('delivered_at');
            $table->string('delivery_error_code', 64)->nullable()->after('delivery_failed_at');
        });

        Schema::table('registration_verifications', function (Blueprint $table) {
            $table->string('otp_hash')->nullable()->change();
            $table->dateTime('otp_expires_at')->nullable()->change();
        });

        DB::table('registration_verifications')->update([
            'delivery_status' => DB::raw("CASE WHEN delivery_channel = 'whatsapp' THEN 'sent_whatsapp' WHEN delivery_channel = 'email' THEN 'sent_email' ELSE delivery_status END"),
            'delivery_requested_at' => DB::raw('COALESCE(delivery_requested_at, otp_last_sent_at, created_at)'),
            'delivery_started_at' => DB::raw("CASE WHEN delivery_channel IS NOT NULL THEN COALESCE(delivery_started_at, otp_last_sent_at, created_at) ELSE delivery_started_at END"),
            'delivered_at' => DB::raw("CASE WHEN delivery_channel IS NOT NULL THEN COALESCE(delivered_at, otp_last_sent_at, created_at) ELSE delivered_at END"),
        ]);
    }

    public function down(): void
    {
        DB::table('registration_verifications')
            ->whereIn('delivery_status', ['sent_whatsapp', 'sent_email'])
            ->whereNull('otp_hash')
            ->update([
                'otp_hash' => '',
            ]);

        Schema::table('registration_verifications', function (Blueprint $table) {
            $table->dateTime('otp_expires_at')->nullable(false)->change();
            $table->string('otp_hash')->nullable(false)->change();
        });

        Schema::table('registration_verifications', function (Blueprint $table) {
            $table->dropColumn([
                'delivery_status',
                'delivery_attempt_token',
                'delivery_requested_at',
                'delivery_started_at',
                'delivered_at',
                'delivery_failed_at',
                'delivery_error_code',
            ]);
        });
    }
};
