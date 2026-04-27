<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ai_coin_packs', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('slug')->unique();
            $table->integer('coins');
            $table->integer('bonus_coins')->default(0);
            $table->integer('price');
            $table->boolean('is_featured')->default(false);
            $table->text('description')->nullable();
            $table->json('features')->nullable();
            $table->boolean('is_active')->default(true);
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::create('ai_coin_balances', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
            $table->integer('balance')->default(0);
            $table->integer('lifetime_credited')->default(0);
            $table->integer('lifetime_debited')->default(0);
            $table->timestamps();
        });

        DB::table('ai_coin_packs')->insert([
            [
                'name' => 'Starter Coins',
                'slug' => 'starter-coins',
                'coins' => 100,
                'bonus_coins' => 0,
                'price' => 99,
                'is_featured' => false,
                'description' => 'Quick top-up for short AI study sessions.',
                'features' => json_encode([
                    '100 AI answer credits',
                    'Works across mentor and AI help',
                    'Instant wallet activation',
                ], JSON_THROW_ON_ERROR),
                'is_active' => true,
                'sort_order' => 1,
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'name' => 'Smart Coins',
                'slug' => 'smart-coins',
                'coins' => 300,
                'bonus_coins' => 50,
                'price' => 249,
                'is_featured' => true,
                'description' => 'Best value for regular mentor and AI usage.',
                'features' => json_encode([
                    '300 base coins + 50 bonus',
                    'Best value pack',
                    'Great for weekly AI study',
                ], JSON_THROW_ON_ERROR),
                'is_active' => true,
                'sort_order' => 2,
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'name' => 'Power Coins',
                'slug' => 'power-coins',
                'coins' => 750,
                'bonus_coins' => 150,
                'price' => 499,
                'is_featured' => false,
                'description' => 'Large pack for heavy AI-driven preparation.',
                'features' => json_encode([
                    '750 base coins + 150 bonus',
                    'Built for heavy AI practice',
                    'Lowest cost per coin',
                ], JSON_THROW_ON_ERROR),
                'is_active' => true,
                'sort_order' => 3,
                'created_at' => now(),
                'updated_at' => now(),
            ],
        ]);
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_coin_balances');
        Schema::dropIfExists('ai_coin_packs');
    }
};
