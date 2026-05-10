<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('taxonomy_mock_attempts', function (Blueprint $table) {
            $table->json('insight_tracking')->nullable()->after('analysis');
        });
    }

    public function down(): void
    {
        Schema::table('taxonomy_mock_attempts', function (Blueprint $table) {
            $table->dropColumn('insight_tracking');
        });
    }
};
