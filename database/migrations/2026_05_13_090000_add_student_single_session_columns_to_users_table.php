<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->uuid('student_active_login_uuid')->nullable()->after('last_seen_at')->index();
            $table->string('student_active_login_platform', 24)->nullable()->after('student_active_login_uuid');
            $table->timestamp('student_active_login_at')->nullable()->after('student_active_login_platform');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->dropColumn([
                'student_active_login_uuid',
                'student_active_login_platform',
                'student_active_login_at',
            ]);
        });
    }
};
