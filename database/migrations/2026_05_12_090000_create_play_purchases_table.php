<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('play_purchases', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('product_id', 190);
            $table->string('purchase_token', 255)->unique();
            $table->string('purchase_type', 40);
            $table->integer('amount')->nullable();
            $table->integer('coins_added')->nullable();
            $table->string('status', 80)->default('pending');
            $table->json('google_response')->nullable();
            $table->timestamp('consumed_at')->nullable();
            $table->timestamp('acknowledged_at')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'purchase_type', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('play_purchases');
    }
};
