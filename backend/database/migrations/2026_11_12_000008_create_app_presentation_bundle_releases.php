<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** SDUI-06: immutable, presentation-only snapshots independent of the HOME release. */
return new class extends Migration {
    public function up(): void
    {
        Schema::create('app_presentation_bundle_releases', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('version')->unique();
            $table->longText('document_json');
            $table->char('sha256', 64);
            $table->unsignedInteger('bytes');
            $table->string('changed_screen', 32);
            $table->unsignedBigInteger('source_draft_revision');
            $table->foreignId('published_by')->constrained('users')->restrictOnDelete();
            $table->string('reason', 250);
            $table->timestamp('published_at');
        });
        Schema::create('app_presentation_bundle_state', function (Blueprint $table): void {
            $table->unsignedTinyInteger('id')->primary();
            $table->foreignId('active_release_id')->nullable()->constrained('app_presentation_bundle_releases')->nullOnDelete();
            $table->unsignedBigInteger('release_sequence')->default(0);
            $table->timestamps();
        });
        DB::table('app_presentation_bundle_state')->insert([
            'id' => 1, 'active_release_id' => null, 'release_sequence' => 0,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }
    public function down(): void
    {
        Schema::dropIfExists('app_presentation_bundle_state');
        Schema::dropIfExists('app_presentation_bundle_releases');
    }
};
