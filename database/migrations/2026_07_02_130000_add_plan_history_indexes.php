<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('payment_transactions') && ! $this->indexExists('payment_transactions', 'payment_transactions_user_paid_at_index')) {
            Schema::table('payment_transactions', function (Blueprint $table) {
                $table->index(['user_id', 'paid_at'], 'payment_transactions_user_paid_at_index');
            });
        }

        if (Schema::hasTable('purchase_transactions') && ! $this->indexExists('purchase_transactions', 'purchase_transactions_user_purchased_at_index')) {
            Schema::table('purchase_transactions', function (Blueprint $table) {
                $table->index(['user_id', 'purchased_at'], 'purchase_transactions_user_purchased_at_index');
            });
        }

        if (Schema::hasTable('payment_orders') && ! $this->indexExists('payment_orders', 'payment_orders_user_checkout_context_index')) {
            Schema::table('payment_orders', function (Blueprint $table) {
                $table->index(['user_id', 'checkout_context'], 'payment_orders_user_checkout_context_index');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('payment_transactions') && $this->indexExists('payment_transactions', 'payment_transactions_user_paid_at_index')) {
            Schema::table('payment_transactions', function (Blueprint $table) {
                $table->dropIndex('payment_transactions_user_paid_at_index');
            });
        }

        if (Schema::hasTable('purchase_transactions') && $this->indexExists('purchase_transactions', 'purchase_transactions_user_purchased_at_index')) {
            Schema::table('purchase_transactions', function (Blueprint $table) {
                $table->dropIndex('purchase_transactions_user_purchased_at_index');
            });
        }

        if (Schema::hasTable('payment_orders') && $this->indexExists('payment_orders', 'payment_orders_user_checkout_context_index')) {
            Schema::table('payment_orders', function (Blueprint $table) {
                $table->dropIndex('payment_orders_user_checkout_context_index');
            });
        }
    }

    private function indexExists(string $table, string $indexName): bool
    {
        $driver = DB::connection()->getDriverName();

        if ($driver === 'sqlite') {
            $indexes = DB::select("PRAGMA index_list('{$table}')");

            foreach ($indexes as $index) {
                if (($index->name ?? null) === $indexName) {
                    return true;
                }
            }

            return false;
        }

        return DB::select('SHOW INDEX FROM '.$table.' WHERE Key_name = ?', [$indexName]) !== [];
    }
};
