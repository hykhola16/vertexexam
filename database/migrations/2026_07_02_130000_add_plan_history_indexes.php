<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('payment_transactions', function (Blueprint $table) {
            $table->index(['user_id', 'paid_at'], 'payment_transactions_user_paid_at_index');
        });

        Schema::table('purchase_transactions', function (Blueprint $table) {
            $table->index(['user_id', 'purchased_at'], 'purchase_transactions_user_purchased_at_index');
        });

        Schema::table('payment_orders', function (Blueprint $table) {
            $table->index(['user_id', 'checkout_context'], 'payment_orders_user_checkout_context_index');
        });
    }

    public function down(): void
    {
        Schema::table('payment_transactions', function (Blueprint $table) {
            $table->dropIndex('payment_transactions_user_paid_at_index');
        });

        Schema::table('purchase_transactions', function (Blueprint $table) {
            $table->dropIndex('purchase_transactions_user_purchased_at_index');
        });

        Schema::table('payment_orders', function (Blueprint $table) {
            $table->dropIndex('payment_orders_user_checkout_context_index');
        });
    }
};
