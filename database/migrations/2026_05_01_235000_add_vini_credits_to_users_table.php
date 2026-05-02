<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('users')) {
            return;
        }

        Schema::table('users', function (Blueprint $table) {
            if (! Schema::hasColumn('users', 'vini_credits')) {
                $table->unsignedInteger('vini_credits')->default(0)->after('onboarding_completed_at');
                $table->index('vini_credits');
            }
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('users')) {
            return;
        }

        Schema::table('users', function (Blueprint $table) {
            if (Schema::hasColumn('users', 'vini_credits')) {
                $table->dropIndex(['vini_credits']);
                $table->dropColumn('vini_credits');
            }
        });
    }
};
