<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('partners', function (Blueprint $table) {
            $table->string('payout_method', 16)->nullable()->after('pan_number');
            $table->string('bank_name')->nullable()->after('upi_id');
            $table->string('kyc_address_proof_type', 32)->nullable()->after('kyc_pan_path');
            $table->string('kyc_address_front_path')->nullable()->after('kyc_address_proof_type');
            $table->string('kyc_address_back_path')->nullable()->after('kyc_address_front_path');
        });

        Schema::table('partner_registration_verifications', function (Blueprint $table) {
            $table->string('payout_method', 16)->nullable()->after('pan_number');
            $table->string('bank_name')->nullable()->after('upi_id');
            $table->string('kyc_address_proof_type', 32)->nullable()->after('kyc_pan_path');
            $table->string('kyc_address_front_path')->nullable()->after('kyc_address_proof_type');
            $table->string('kyc_address_back_path')->nullable()->after('kyc_address_front_path');
        });
    }

    public function down(): void
    {
        Schema::table('partner_registration_verifications', function (Blueprint $table) {
            $table->dropColumn([
                'payout_method',
                'bank_name',
                'kyc_address_proof_type',
                'kyc_address_front_path',
                'kyc_address_back_path',
            ]);
        });

        Schema::table('partners', function (Blueprint $table) {
            $table->dropColumn([
                'payout_method',
                'bank_name',
                'kyc_address_proof_type',
                'kyc_address_front_path',
                'kyc_address_back_path',
            ]);
        });
    }
};
