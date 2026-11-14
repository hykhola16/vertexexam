<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        // The native pilot understands HOME only; other screens are intentionally not enabled.
        Schema::create('app_screens', function (Blueprint $table): void {
            $table->id();
            $table->string('screen_id', 32)->unique();
            $table->unsignedBigInteger('draft_revision')->default(0);
            $table->longText('draft_json')->nullable();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
        Schema::create('app_screen_revisions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('screen_id')->constrained('app_screens')->restrictOnDelete();
            $table->unsignedBigInteger('revision');
            $table->longText('document_json');
            $table->char('sha256', 64);
            $table->foreignId('edited_by')->constrained('users')->restrictOnDelete();
            $table->string('note', 250)->nullable();
            $table->timestamp('created_at');
            $table->unique(['screen_id', 'revision']);
        });
        Schema::create('app_releases', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('version')->unique();
            $table->string('screen_key', 32);
            $table->foreignId('draft_snapshot_id')->nullable()->constrained('app_screen_revisions')->nullOnDelete();
            $table->foreignId('restored_from_release_id')->nullable()->constrained('app_releases')->nullOnDelete();
            $table->longText('document_json'); // immutable, self-contained snapshot
            $table->char('sha256', 64);
            $table->unsignedInteger('bytes');
            $table->unsignedInteger('min_app_version_code');
            $table->text('capabilities_json');
            $table->foreignId('published_by')->constrained('users')->restrictOnDelete();
            $table->string('reason', 250);
            $table->timestamp('published_at');
        });
        Schema::create('app_config_state', function (Blueprint $table): void {
            $table->unsignedTinyInteger('id')->primary();
            $table->foreignId('active_release_id')->nullable()->constrained('app_releases')->nullOnDelete();
            $table->unsignedBigInteger('release_sequence')->default(0);
            $table->timestamps();
        });
        DB::table('app_config_state')->insert([
            'id' => 1, 'active_release_id' => null, 'release_sequence' => 0,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        Schema::dropIfExists('app_config_state');
        Schema::dropIfExists('app_releases');
        Schema::dropIfExists('app_screen_revisions');
        Schema::dropIfExists('app_screens');
    }
};
