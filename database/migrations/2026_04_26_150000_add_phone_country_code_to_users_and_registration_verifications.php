<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            if (! Schema::hasColumn('users', 'phone_country_code')) {
                $table->string('phone_country_code', 8)->default('+91')->after('phone');
            }
        });

        Schema::table('registration_verifications', function (Blueprint $table) {
            if (! Schema::hasColumn('registration_verifications', 'phone_country_code')) {
                $table->string('phone_country_code', 8)->default('+91')->after('phone');
            }
        });

        DB::table('users')
            ->whereNotNull('phone')
            ->where(function ($query) {
                $query->whereNull('phone_country_code')
                    ->orWhere('phone_country_code', '');
            })
            ->update(['phone_country_code' => '+91']);

        DB::table('registration_verifications')
            ->where(function ($query) {
                $query->whereNull('phone_country_code')
                    ->orWhere('phone_country_code', '');
            })
            ->update(['phone_country_code' => '+91']);
    }

    public function down(): void
    {
        Schema::table('registration_verifications', function (Blueprint $table) {
            if (Schema::hasColumn('registration_verifications', 'phone_country_code')) {
                $table->dropColumn('phone_country_code');
            }
        });

        Schema::table('users', function (Blueprint $table) {
            if (Schema::hasColumn('users', 'phone_country_code')) {
                $table->dropColumn('phone_country_code');
            }
        });
    }
};
