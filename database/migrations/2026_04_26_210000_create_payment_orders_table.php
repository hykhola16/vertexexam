<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payment_orders', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('pricing_plan_id')->nullable()->constrained()->nullOnDelete();
            $table->string('gateway')->default('cashfree');
            $table->string('order_id')->unique();
            $table->string('cf_order_id')->nullable()->index();
            $table->text('payment_session_id')->nullable();
            $table->string('status')->default('created');
            $table->string('currency', 8)->default('INR');
            $table->decimal('amount', 10, 2)->default(0);
            $table->decimal('paid_amount', 10, 2)->nullable();
            $table->string('payment_reference')->nullable();
            $table->string('payment_message')->nullable();
            $table->json('gateway_response')->nullable();
            $table->json('return_payload')->nullable();
            $table->json('webhook_payload')->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->json('meta')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payment_orders');
    }
};
