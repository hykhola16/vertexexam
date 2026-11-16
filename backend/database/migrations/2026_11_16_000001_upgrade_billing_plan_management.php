<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('billing_plans', function (Blueprint $table): void {
            $table->unsignedInteger('revision')->default(1)->after('active');
            $table->timestamp('archived_at')->nullable()->after('revision');
            $table->unsignedBigInteger('archived_by')->nullable()->after('archived_at');
            $table->index(['active', 'archived_at'], 'billing_plans_catalog_status_idx');
        });
    }

    public function down(): void
    {
        Schema::table('billing_plans', function (Blueprint $table): void {
            $table->dropIndex('billing_plans_catalog_status_idx');
            $table->dropColumn(['revision', 'archived_at', 'archived_by']);
        });
    }
};
