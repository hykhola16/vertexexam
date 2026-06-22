<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('taxonomy_exams', function (Blueprint $table) {
            $table->string('card_title')->nullable()->after('name');
            $table->string('card_subtitle')->nullable()->after('card_title');
            $table->string('card_state', 20)->nullable()->after('card_subtitle');
        });
    }

    public function down(): void
    {
        Schema::table('taxonomy_exams', function (Blueprint $table) {
            $table->dropColumn([
                'card_title',
                'card_subtitle',
                'card_state',
            ]);
        });
    }
};
