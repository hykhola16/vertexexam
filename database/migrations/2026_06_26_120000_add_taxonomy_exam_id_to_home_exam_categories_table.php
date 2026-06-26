<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('home_exam_categories', function (Blueprint $table) {
            $table->foreignId('taxonomy_exam_id')
                ->nullable()
                ->after('state')
                ->constrained('taxonomy_exams')
                ->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('home_exam_categories', function (Blueprint $table) {
            $table->dropConstrainedForeignId('taxonomy_exam_id');
        });
    }
};
