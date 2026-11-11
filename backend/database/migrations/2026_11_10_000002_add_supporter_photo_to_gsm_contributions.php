<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('gsm_contributions', function (Blueprint $table): void {
            $table->string('supporter_photo_path', 500)->nullable()->after('email');
            $table->string('supporter_photo_mime', 40)->nullable()->after('supporter_photo_path');
            $table->unsignedInteger('supporter_photo_size')->nullable()->after('supporter_photo_mime');
        });
    }

    public function down(): void
    {
        Schema::table('gsm_contributions', function (Blueprint $table): void {
            $table->dropColumn(['supporter_photo_path', 'supporter_photo_mime', 'supporter_photo_size']);
        });
    }
};
