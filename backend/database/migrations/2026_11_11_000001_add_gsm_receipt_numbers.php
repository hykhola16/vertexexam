<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('gsm_receipt_counters', function (Blueprint $table): void {
            $table->string('series', 24)->primary();
            $table->unsignedBigInteger('last_number')->default(0);
            $table->timestamps();
        });

        Schema::table('gsm_contributions', function (Blueprint $table): void {
            $table->string('receipt_number', 32)->nullable()->unique()->after('cf_payment_id');
        });
    }

    public function down(): void
    {
        Schema::table('gsm_contributions', fn (Blueprint $table) => $table->dropColumn('receipt_number'));
        Schema::dropIfExists('gsm_receipt_counters');
    }
};
