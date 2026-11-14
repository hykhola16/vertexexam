<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('admin_premium_grants', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            // DATETIME avoids legacy MariaDB implicit TIMESTAMP defaults on local XAMPP.
            $table->dateTime('starts_at');
            $table->dateTime('expires_at')->index();
            $table->string('status', 20)->default('active');
            $table->string('reason', 500);
            $table->foreignId('granted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('revoked_at')->nullable();
            $table->foreignId('revoked_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('revocation_reason', 500)->nullable();
            $table->timestamps();
            $table->index(['user_id', 'status', 'expires_at'], 'idx_admin_premium_active');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('admin_premium_grants');
    }
};
