<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payment_transactions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('payment_order_id')->nullable()->unique()->constrained()->nullOnDelete();
            $table->foreignId('pricing_plan_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('ai_coin_pack_id')->nullable()->constrained()->nullOnDelete();
            $table->string('type')->default('subscription');
            $table->string('gateway')->default('cashfree');
            $table->decimal('amount', 10, 2)->default(0);
            $table->string('currency', 8)->default('INR');
            $table->string('payment_id')->nullable()->index();
            $table->string('status')->default('created');
            $table->timestamp('paid_at')->nullable();
            $table->json('meta')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'type', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payment_transactions');
    }
};
