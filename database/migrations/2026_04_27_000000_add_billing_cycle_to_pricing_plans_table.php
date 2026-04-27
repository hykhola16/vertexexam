<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pricing_plans', function (Blueprint $table) {
            $table->string('billing_cycle')->default('custom')->after('plan_type');
        });

        DB::table('pricing_plans')
            ->where('duration_days', 30)
            ->update(['billing_cycle' => 'monthly']);

        DB::table('pricing_plans')
            ->where('duration_days', 365)
            ->update(['billing_cycle' => 'yearly']);
    }

    public function down(): void
    {
        Schema::table('pricing_plans', function (Blueprint $table) {
            $table->dropColumn('billing_cycle');
        });
    }
};
