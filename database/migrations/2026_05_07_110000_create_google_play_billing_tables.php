<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('purchase_transactions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('pricing_plan_id')->nullable()->constrained()->nullOnDelete();
            $table->string('purchase_type')->default('subscription');
            $table->string('source')->default('google_play');
            $table->string('package_name', 190);
            $table->string('product_id', 190);
            $table->string('purchase_token', 255)->unique();
            $table->string('order_id', 255)->nullable()->index();
            $table->string('status', 80)->default('pending');
            $table->string('purchase_state', 80)->nullable();
            $table->string('payment_state', 80)->nullable();
            $table->boolean('acknowledgement_state')->default(false);
            $table->boolean('consumed_state')->default(false);
            $table->boolean('auto_renewing')->default(false);
            $table->timestamp('purchased_at')->nullable();
            $table->timestamp('expiry_at')->nullable();
            $table->timestamp('last_verified_at')->nullable();
            $table->json('raw_response')->nullable();
            $table->json('meta')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'purchase_type', 'status']);
            $table->index(['product_id', 'source']);
        });

        Schema::create('ai_coin_transactions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('ai_coin_pack_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('purchase_transaction_id')->unique()->constrained()->cascadeOnDelete();
            $table->foreignId('wallet_transaction_id')->nullable()->constrained('wallet_transactions')->nullOnDelete();
            $table->string('order_id', 255)->nullable()->index();
            $table->string('purchase_token', 255)->index();
            $table->string('product_id', 190);
            $table->integer('coins')->default(0);
            $table->string('status', 80)->default('pending');
            $table->timestamp('acknowledged_at')->nullable();
            $table->timestamp('consumed_at')->nullable();
            $table->timestamp('granted_at')->nullable();
            $table->json('meta')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'status']);
        });

        DB::table('ai_coin_packs')->updateOrInsert(
            ['slug' => 'play-ai-30'],
            [
                'name' => '30 AI Coins',
                'coins' => 30,
                'bonus_coins' => 0,
                'price' => 29,
                'is_featured' => false,
                'description' => 'Google Play consumable pack for 30 AI coins.',
                'features' => json_encode(['30 AI coins']),
                'is_active' => true,
                'sort_order' => 10,
                'created_at' => now(),
                'updated_at' => now(),
            ]
        );

        DB::table('ai_coin_packs')->updateOrInsert(
            ['slug' => 'play-ai-100'],
            [
                'name' => '100 AI Coins',
                'coins' => 100,
                'bonus_coins' => 0,
                'price' => 79,
                'is_featured' => true,
                'description' => 'Google Play consumable pack for 100 AI coins.',
                'features' => json_encode(['100 AI coins']),
                'is_active' => true,
                'sort_order' => 20,
                'created_at' => now(),
                'updated_at' => now(),
            ]
        );
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_coin_transactions');
        Schema::dropIfExists('purchase_transactions');

        DB::table('ai_coin_packs')->whereIn('slug', ['play-ai-30', 'play-ai-100'])->delete();
    }
};
