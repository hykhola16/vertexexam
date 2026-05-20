<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('taxonomy_questions', function (Blueprint $table) {
            $table->boolean('is_pyq')->default(false)->after('source_name');
            $table->unsignedSmallInteger('pyq_year')->nullable()->after('is_pyq');
            $table->index(['is_pyq', 'pyq_year'], 'taxonomy_questions_pyq_lookup_idx');
        });
    }

    public function down(): void
    {
        Schema::table('taxonomy_questions', function (Blueprint $table) {
            $table->dropIndex('taxonomy_questions_pyq_lookup_idx');
            $table->dropColumn(['is_pyq', 'pyq_year']);
        });
    }
};
