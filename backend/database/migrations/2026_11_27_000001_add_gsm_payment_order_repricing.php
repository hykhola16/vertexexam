<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('gsm_contributions', function (Blueprint $table): void {
            $table->unsignedInteger('cf_order_generation')->default(1)->after('cf_order_id');
        });

        Schema::create('gsm_payment_order_revisions', function (Blueprint $table): void {
            $table->id();
            $table->uuid('contribution_id');
            $table->string('order_id', 64)->unique();
            $table->unsignedInteger('amount_paise');
            $table->string('provider_status', 32)->nullable();
            $table->string('reason', 64)->nullable();
            $table->timestamps();
            $table->foreign('contribution_id')->references('id')->on('gsm_contributions')->cascadeOnDelete();
            $table->index('contribution_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('gsm_payment_order_revisions');
        Schema::table('gsm_contributions', function (Blueprint $table): void {
            $table->dropColumn('cf_order_generation');
        });
    }
};
