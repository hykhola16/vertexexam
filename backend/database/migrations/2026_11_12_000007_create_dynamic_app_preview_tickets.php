<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        // Tickets contain validated presentation only, NEVER private user/exam data.
        Schema::create('app_preview_tickets', function (Blueprint $table): void {
            $table->id();
            $table->string('screen_key', 32);
            $table->char('code_hash', 64)->unique();
            $table->longText('document_json');
            $table->foreignId('issued_by')->constrained('users')->restrictOnDelete();
            $table->timestamp('expires_at')->index();
            $table->timestamp('consumed_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void { Schema::dropIfExists('app_preview_tickets'); }
};
