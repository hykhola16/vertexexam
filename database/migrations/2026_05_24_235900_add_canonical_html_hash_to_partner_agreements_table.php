<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('partner_agreements', function (Blueprint $table) {
            if (! Schema::hasColumn('partner_agreements', 'canonical_html_hash')) {
                $table->string('canonical_html_hash', 128)->nullable()->after('pdf_hash');
            }
        });
    }

    public function down(): void
    {
        Schema::table('partner_agreements', function (Blueprint $table) {
            if (Schema::hasColumn('partner_agreements', 'canonical_html_hash')) {
                $table->dropColumn('canonical_html_hash');
            }
        });
    }
};
