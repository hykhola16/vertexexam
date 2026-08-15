<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->string('community_terms_version', 32)->nullable()->after('onboarding_completed_at');
            $table->timestamp('community_terms_accepted_at')->nullable()->after('community_terms_version');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->dropColumn(['community_terms_version', 'community_terms_accepted_at']);
        });
    }
};
