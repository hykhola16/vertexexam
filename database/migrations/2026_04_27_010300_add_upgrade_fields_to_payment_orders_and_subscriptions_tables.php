<?php

use Carbon\Carbon;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('payment_orders', function (Blueprint $table) {
            $table->foreignId('ai_coin_pack_id')->nullable()->after('pricing_plan_id')->constrained()->nullOnDelete();
            $table->string('purchase_type')->default('subscription')->after('payment_session_id');
            $table->string('checkout_context')->default('website')->after('purchase_type');
            $table->timestamp('expires_at')->nullable()->after('paid_at');
        });

        Schema::table('subscriptions', function (Blueprint $table) {
            $table->string('billing_cycle')->default('custom')->after('plan_type');
        });

        $pricingPlanCycles = DB::table('pricing_plans')->pluck('billing_cycle', 'id');

        DB::table('subscriptions')
            ->select(['id', 'pricing_plan_id'])
            ->orderBy('id')
            ->chunkById(200, function ($subscriptions) use ($pricingPlanCycles) {
                foreach ($subscriptions as $subscription) {
                    DB::table('subscriptions')
                        ->where('id', $subscription->id)
                        ->update([
                            'billing_cycle' => (string) ($pricingPlanCycles[$subscription->pricing_plan_id] ?? 'custom'),
                        ]);
                }
            });

        DB::table('payment_orders')
            ->select(['id', 'created_at'])
            ->orderBy('id')
            ->chunkById(200, function ($orders) {
                foreach ($orders as $order) {
                    DB::table('payment_orders')
                        ->where('id', $order->id)
                        ->update([
                            'expires_at' => Carbon::parse($order->created_at)->addMinutes(30),
                        ]);
                }
            });
    }

    public function down(): void
    {
        Schema::table('subscriptions', function (Blueprint $table) {
            $table->dropColumn('billing_cycle');
        });

        Schema::table('payment_orders', function (Blueprint $table) {
            $table->dropConstrainedForeignId('ai_coin_pack_id');
            $table->dropColumn(['purchase_type', 'checkout_context', 'expires_at']);
        });
    }
};
