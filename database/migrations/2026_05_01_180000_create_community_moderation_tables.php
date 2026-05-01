<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('doubts', function (Blueprint $table) {
            $table->string('moderation_status', 20)->default('approved')->after('is_hidden');
            $table->string('visibility_status', 20)->default('public')->after('moderation_status');
            $table->unsignedTinyInteger('moderation_score')->nullable()->after('visibility_status');
            $table->string('moderation_reason')->nullable()->after('moderation_score');
            $table->json('moderation_meta')->nullable()->after('moderation_reason');
            $table->timestamp('moderated_at')->nullable()->after('moderation_meta');
            $table->boolean('is_edited')->default(false)->after('moderated_at');
            $table->string('content_fingerprint', 64)->nullable()->after('is_edited');
            $table->index(['moderation_status', 'visibility_status', 'created_at'], 'doubts_moderation_visibility_idx');
            $table->index('content_fingerprint', 'doubts_content_fingerprint_idx');
        });

        Schema::table('doubt_replies', function (Blueprint $table) {
            $table->string('moderation_status', 20)->default('approved')->after('image_url');
            $table->string('visibility_status', 20)->default('public')->after('moderation_status');
            $table->unsignedTinyInteger('moderation_score')->nullable()->after('visibility_status');
            $table->string('moderation_reason')->nullable()->after('moderation_score');
            $table->json('moderation_meta')->nullable()->after('moderation_reason');
            $table->timestamp('moderated_at')->nullable()->after('moderation_meta');
            $table->boolean('is_edited')->default(false)->after('moderated_at');
            $table->string('content_fingerprint', 64)->nullable()->after('is_edited');
            $table->index(['moderation_status', 'visibility_status', 'created_at'], 'replies_moderation_visibility_idx');
            $table->index('content_fingerprint', 'replies_content_fingerprint_idx');
        });

        Schema::create('moderation_rules', function (Blueprint $table) {
            $table->id();
            $table->string('word');
            $table->string('normalized_word')->index();
            $table->string('language', 32)->default('english');
            $table->string('severity', 16)->default('medium');
            $table->string('action', 16)->default('hold');
            $table->boolean('is_regex')->default(false);
            $table->json('variations')->nullable();
            $table->string('category', 32)->default('abuse');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('moderation_logs', function (Blueprint $table) {
            $table->id();
            $table->nullableMorphs('moderatable');
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('stage', 40);
            $table->string('provider', 40)->nullable();
            $table->string('action', 16);
            $table->unsignedTinyInteger('risk_score')->nullable();
            $table->string('reason')->nullable();
            $table->json('matched_terms')->nullable();
            $table->json('meta')->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->index(['stage', 'action', 'created_at']);
        });

        Schema::create('moderation_reports', function (Blueprint $table) {
            $table->id();
            $table->morphs('reportable');
            $table->foreignId('reporter_user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('target_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('reason', 64);
            $table->text('details')->nullable();
            $table->string('status', 20)->default('pending');
            $table->unsignedTinyInteger('weight')->default(1);
            $table->timestamp('auto_hidden_at')->nullable();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->json('meta')->nullable();
            $table->timestamps();
            $table->unique(['reportable_type', 'reportable_id', 'reporter_user_id'], 'moderation_reports_unique_reporter');
        });

        Schema::create('user_moderation_profiles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
            $table->unsignedInteger('approved_posts_count')->default(0);
            $table->unsignedInteger('held_posts_count')->default(0);
            $table->unsignedInteger('blocked_posts_count')->default(0);
            $table->unsignedInteger('violation_count')->default(0);
            $table->unsignedInteger('warning_count')->default(0);
            $table->boolean('is_force_hold')->default(false);
            $table->string('force_hold_reason')->nullable();
            $table->timestamp('muted_until')->nullable();
            $table->timestamp('banned_until')->nullable();
            $table->timestamp('shadow_ban_until')->nullable();
            $table->unsignedTinyInteger('trusted_score')->default(0);
            $table->timestamp('last_violation_at')->nullable();
            $table->json('meta')->nullable();
            $table->timestamps();
        });

        Schema::create('post_edit_histories', function (Blueprint $table) {
            $table->id();
            $table->morphs('editable');
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('version_no')->default(1);
            $table->string('title')->nullable();
            $table->text('description')->nullable();
            $table->text('text')->nullable();
            $table->string('image_url')->nullable();
            $table->json('tags')->nullable();
            $table->string('moderation_status', 20)->default('hold');
            $table->string('moderation_reason')->nullable();
            $table->unsignedTinyInteger('moderation_score')->nullable();
            $table->json('moderation_meta')->nullable();
            $table->boolean('is_applied')->default(false);
            $table->timestamp('submitted_at')->nullable();
            $table->timestamp('applied_at')->nullable();
            $table->timestamps();
        });

        DB::table('doubts')->update([
            'moderation_status' => 'approved',
            'visibility_status' => DB::raw("case when is_hidden = 1 then 'hidden' else 'public' end"),
            'moderation_score' => 5,
            'moderation_reason' => 'legacy_auto_approved',
            'moderated_at' => now(),
        ]);

        DB::table('doubt_replies')->update([
            'moderation_status' => 'approved',
            'visibility_status' => 'public',
            'moderation_score' => 5,
            'moderation_reason' => 'legacy_auto_approved',
            'moderated_at' => now(),
        ]);

        DB::table('moderation_rules')->insert([
            [
                'word' => 'madarchod',
                'normalized_word' => 'madarchod',
                'language' => 'hinglish',
                'severity' => 'critical',
                'action' => 'block',
                'is_regex' => false,
                'variations' => json_encode(['maderchod', 'madrchod', 'maadarchod']),
                'category' => 'abuse',
                'is_active' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'word' => 'मादरचोद',
                'normalized_word' => 'मादरचोद',
                'language' => 'devanagari',
                'severity' => 'critical',
                'action' => 'block',
                'is_regex' => false,
                'variations' => json_encode(['मादरचोद', 'मदरचोद']),
                'category' => 'abuse',
                'is_active' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'word' => 'bhosdi',
                'normalized_word' => 'bhosdi',
                'language' => 'hinglish',
                'severity' => 'critical',
                'action' => 'block',
                'is_regex' => false,
                'variations' => json_encode(['bhosd', 'bhosdike', 'bhosdika']),
                'category' => 'abuse',
                'is_active' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'word' => 'randi',
                'normalized_word' => 'randi',
                'language' => 'hinglish',
                'severity' => 'high',
                'action' => 'block',
                'is_regex' => false,
                'variations' => json_encode(['randi', 'rnd', 'raandi']),
                'category' => 'sexual',
                'is_active' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'word' => 'fuck you',
                'normalized_word' => 'fuck you',
                'language' => 'english',
                'severity' => 'high',
                'action' => 'block',
                'is_regex' => false,
                'variations' => json_encode(['fcku', 'fk you', 'f u']),
                'category' => 'abuse',
                'is_active' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'word' => 'kill',
                'normalized_word' => 'kill',
                'language' => 'english',
                'severity' => 'critical',
                'action' => 'hold',
                'is_regex' => false,
                'variations' => json_encode(['murder', 'beat you']),
                'category' => 'threat',
                'is_active' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'word' => 'whatsapp',
                'normalized_word' => 'whatsapp',
                'language' => 'english',
                'severity' => 'medium',
                'action' => 'hold',
                'is_regex' => false,
                'variations' => json_encode(['telegram', 't.me', 'dm me']),
                'category' => 'spam',
                'is_active' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'word' => '/(m[\W_]*a[\W_]*d[\W_]*a[\W_]*r[\W_]*c[\W_]*h[\W_]*o[\W_]*d|b[\W_]*h[\W_]*o[\W_]*s[\W_]*d[\W_]*i)/iu',
                'normalized_word' => 'obfuscated_abuse',
                'language' => 'regex',
                'severity' => 'critical',
                'action' => 'block',
                'is_regex' => true,
                'variations' => json_encode([]),
                'category' => 'abuse',
                'is_active' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ],
        ]);
    }

    public function down(): void
    {
        Schema::dropIfExists('post_edit_histories');
        Schema::dropIfExists('user_moderation_profiles');
        Schema::dropIfExists('moderation_reports');
        Schema::dropIfExists('moderation_logs');
        Schema::dropIfExists('moderation_rules');

        Schema::table('doubt_replies', function (Blueprint $table) {
            $table->dropIndex('replies_moderation_visibility_idx');
            $table->dropIndex('replies_content_fingerprint_idx');
            $table->dropColumn([
                'moderation_status',
                'visibility_status',
                'moderation_score',
                'moderation_reason',
                'moderation_meta',
                'moderated_at',
                'is_edited',
                'content_fingerprint',
            ]);
        });

        Schema::table('doubts', function (Blueprint $table) {
            $table->dropIndex('doubts_moderation_visibility_idx');
            $table->dropIndex('doubts_content_fingerprint_idx');
            $table->dropColumn([
                'moderation_status',
                'visibility_status',
                'moderation_score',
                'moderation_reason',
                'moderation_meta',
                'moderated_at',
                'is_edited',
                'content_fingerprint',
            ]);
        });
    }
};
