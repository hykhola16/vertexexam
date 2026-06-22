<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('job_recruitments', function (Blueprint $table): void {
            $table->string('legacy_source_type', 120)->nullable()->after('public_id');
            $table->unsignedBigInteger('legacy_source_id')->nullable()->after('legacy_source_type');
            $table->string('legacy_url')->nullable()->after('legacy_source_id');

            $table->index(['publish_status', 'published_at'], 'job_recruitments_publish_status_published_at_idx');
            $table->index(['is_public', 'publish_status', 'published_at'], 'job_recruitments_public_publish_idx');
            $table->index(['organization_name', 'recruitment_year'], 'job_recruitments_org_year_idx');
            $table->index(['state_name', 'category_name'], 'job_recruitments_state_category_idx');
        });

        Schema::table('job_recruitment_updates', function (Blueprint $table): void {
            $table->string('public_id', 40)->nullable()->after('id');

            $table->unique('public_id', 'job_recruitment_updates_public_id_unique');
            $table->index(['recruitment_id', 'publish_status', 'published_at'], 'job_recruitment_updates_pub_idx');
        });

        Schema::table('job_recruitment_dates', function (Blueprint $table): void {
            $table->string('date_status', 40)->default('confirmed')->after('end_at');
            $table->foreignId('created_by')->nullable()->after('sort_order')->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->after('created_by')->constrained('users')->nullOnDelete();

            $table->index(['recruitment_id', 'event_type'], 'job_recruitment_dates_recruitment_event_idx');
        });

        Schema::table('job_recruitment_admit_cards', function (Blueprint $table): void {
            $table->string('public_id', 40)->nullable()->after('id');
            $table->timestamp('published_at')->nullable()->after('is_public');
            $table->foreignId('created_by')->nullable()->after('sort_order')->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->after('created_by')->constrained('users')->nullOnDelete();

            $table->unique('public_id', 'job_recruitment_admit_cards_public_id_unique');
            $table->index(['recruitment_id', 'publish_status', 'published_at'], 'job_recruitment_admit_cards_pub_idx');
            $table->index(['recruitment_id', 'exam_date'], 'job_recruitment_admit_cards_exam_date_idx');
        });

        Schema::table('job_recruitment_answer_key_releases', function (Blueprint $table): void {
            $table->string('public_id', 40)->nullable()->after('id');
            $table->timestamp('published_at')->nullable()->after('is_public');
            $table->foreignId('created_by')->nullable()->after('sort_order')->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->after('created_by')->constrained('users')->nullOnDelete();

            $table->unique('public_id', 'job_recruitment_answer_key_releases_public_id_unique');
            $table->index(['recruitment_id', 'release_type'], 'job_answer_key_releases_recruitment_type_idx');
            $table->index(['recruitment_id', 'publish_status', 'published_at'], 'job_answer_key_releases_pub_idx');
        });

        Schema::table('job_recruitment_answer_key_items', function (Blueprint $table): void {
            $table->char('dedupe_key', 64)->nullable()->after('language');

            $table->index('shift_name', 'job_answer_key_items_shift_idx');
            $table->index('paper_name', 'job_answer_key_items_paper_idx');
            $table->unique(['answer_key_release_id', 'dedupe_key'], 'job_answer_key_items_release_dedupe_unique');
        });

        Schema::table('job_recruitment_results', function (Blueprint $table): void {
            $table->string('public_id', 40)->nullable()->after('id');
            $table->timestamp('published_at')->nullable()->after('is_public');
            $table->foreignId('created_by')->nullable()->after('sort_order')->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->after('created_by')->constrained('users')->nullOnDelete();

            $table->unique('public_id', 'job_recruitment_results_public_id_unique');
            $table->index(['recruitment_id', 'result_type'], 'job_recruitment_results_type_idx');
            $table->index(['recruitment_id', 'publish_status', 'published_at'], 'job_recruitment_results_pub_idx');
        });

        Schema::table('job_recruitment_important_links', function (Blueprint $table): void {
            $table->foreignId('created_by')->nullable()->after('sort_order')->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->after('created_by')->constrained('users')->nullOnDelete();

            $table->index(['recruitment_id', 'type'], 'job_recruitment_links_recruitment_type_idx');
            $table->index(['recruitment_id', 'is_primary', 'sort_order'], 'job_recruitment_links_priority_idx');
        });

        Schema::table('job_recruitment_vacancy_distributions', function (Blueprint $table): void {
            $table->foreignId('created_by')->nullable()->after('sort_order')->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->after('created_by')->constrained('users')->nullOnDelete();

            $table->index(['recruitment_id', 'distribution_type', 'sort_order'], 'job_recruitment_distributions_type_sort_idx');
        });

        Schema::table('job_recruitment_required_documents', function (Blueprint $table): void {
            $table->foreignId('created_by')->nullable()->after('sort_order')->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->after('created_by')->constrained('users')->nullOnDelete();

            $table->index(['recruitment_id', 'sort_order'], 'job_recruitment_required_docs_sort_idx');
        });

        Schema::table('job_recruitment_selection_stages', function (Blueprint $table): void {
            $table->unsignedInteger('stage_order')->default(1)->after('description');
            $table->boolean('is_public')->default(true)->after('stage_order');
            $table->foreignId('created_by')->nullable()->after('sort_order')->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->after('created_by')->constrained('users')->nullOnDelete();

            $table->index(['recruitment_id', 'stage_order'], 'job_recruitment_selection_stage_order_idx');
        });

        Schema::table('job_recruitment_fee_rules', function (Blueprint $table): void {
            $table->foreignId('created_by')->nullable()->after('sort_order')->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->after('created_by')->constrained('users')->nullOnDelete();

            $table->index(['recruitment_id', 'category', 'sort_order'], 'job_recruitment_fee_rules_idx');
        });

        Schema::table('job_recruitment_revisions', function (Blueprint $table): void {
            $table->string('entity_type', 120)->nullable()->after('recruitment_update_id');
            $table->unsignedBigInteger('entity_id')->nullable()->after('entity_type');
            $table->json('old_values')->nullable()->after('action');
            $table->json('new_values')->nullable()->after('old_values');
            $table->foreignId('admin_id')->nullable()->after('new_values')->constrained('users')->nullOnDelete();
            $table->string('ip_address', 64)->nullable()->after('reason');
            $table->text('user_agent')->nullable()->after('ip_address');

            $table->index(['entity_type', 'entity_id'], 'job_recruitment_revisions_entity_idx');
            $table->index(['action', 'created_at'], 'job_recruitment_revisions_action_created_idx');
        });
    }

    public function down(): void
    {
        Schema::table('job_recruitment_revisions', function (Blueprint $table): void {
            $table->dropIndex('job_recruitment_revisions_entity_idx');
            $table->dropIndex('job_recruitment_revisions_action_created_idx');
            $table->dropConstrainedForeignId('admin_id');
            $table->dropColumn(['entity_type', 'entity_id', 'old_values', 'new_values', 'ip_address', 'user_agent']);
        });

        Schema::table('job_recruitment_fee_rules', function (Blueprint $table): void {
            $table->dropIndex('job_recruitment_fee_rules_idx');
            $table->dropConstrainedForeignId('updated_by');
            $table->dropConstrainedForeignId('created_by');
        });

        Schema::table('job_recruitment_selection_stages', function (Blueprint $table): void {
            $table->dropIndex('job_recruitment_selection_stage_order_idx');
            $table->dropConstrainedForeignId('updated_by');
            $table->dropConstrainedForeignId('created_by');
            $table->dropColumn(['stage_order', 'is_public']);
        });

        Schema::table('job_recruitment_required_documents', function (Blueprint $table): void {
            $table->dropIndex('job_recruitment_required_docs_sort_idx');
            $table->dropConstrainedForeignId('updated_by');
            $table->dropConstrainedForeignId('created_by');
        });

        Schema::table('job_recruitment_vacancy_distributions', function (Blueprint $table): void {
            $table->dropIndex('job_recruitment_distributions_type_sort_idx');
            $table->dropConstrainedForeignId('updated_by');
            $table->dropConstrainedForeignId('created_by');
        });

        Schema::table('job_recruitment_important_links', function (Blueprint $table): void {
            $table->dropIndex('job_recruitment_links_recruitment_type_idx');
            $table->dropIndex('job_recruitment_links_priority_idx');
            $table->dropConstrainedForeignId('updated_by');
            $table->dropConstrainedForeignId('created_by');
        });

        Schema::table('job_recruitment_results', function (Blueprint $table): void {
            $table->dropUnique('job_recruitment_results_public_id_unique');
            $table->dropIndex('job_recruitment_results_type_idx');
            $table->dropIndex('job_recruitment_results_pub_idx');
            $table->dropConstrainedForeignId('updated_by');
            $table->dropConstrainedForeignId('created_by');
            $table->dropColumn(['public_id', 'published_at']);
        });

        Schema::table('job_recruitment_answer_key_items', function (Blueprint $table): void {
            $table->dropIndex('job_answer_key_items_shift_idx');
            $table->dropIndex('job_answer_key_items_paper_idx');
            $table->dropUnique('job_answer_key_items_release_dedupe_unique');
            $table->dropColumn('dedupe_key');
        });

        Schema::table('job_recruitment_answer_key_releases', function (Blueprint $table): void {
            $table->dropUnique('job_recruitment_answer_key_releases_public_id_unique');
            $table->dropIndex('job_answer_key_releases_recruitment_type_idx');
            $table->dropIndex('job_answer_key_releases_pub_idx');
            $table->dropConstrainedForeignId('updated_by');
            $table->dropConstrainedForeignId('created_by');
            $table->dropColumn(['public_id', 'published_at']);
        });

        Schema::table('job_recruitment_admit_cards', function (Blueprint $table): void {
            $table->dropUnique('job_recruitment_admit_cards_public_id_unique');
            $table->dropIndex('job_recruitment_admit_cards_pub_idx');
            $table->dropIndex('job_recruitment_admit_cards_exam_date_idx');
            $table->dropConstrainedForeignId('updated_by');
            $table->dropConstrainedForeignId('created_by');
            $table->dropColumn(['public_id', 'published_at']);
        });

        Schema::table('job_recruitment_dates', function (Blueprint $table): void {
            $table->dropIndex('job_recruitment_dates_recruitment_event_idx');
            $table->dropConstrainedForeignId('updated_by');
            $table->dropConstrainedForeignId('created_by');
            $table->dropColumn('date_status');
        });

        Schema::table('job_recruitment_updates', function (Blueprint $table): void {
            $table->dropUnique('job_recruitment_updates_public_id_unique');
            $table->dropIndex('job_recruitment_updates_pub_idx');
            $table->dropColumn('public_id');
        });

        Schema::table('job_recruitments', function (Blueprint $table): void {
            $table->dropIndex('job_recruitments_publish_status_published_at_idx');
            $table->dropIndex('job_recruitments_public_publish_idx');
            $table->dropIndex('job_recruitments_org_year_idx');
            $table->dropIndex('job_recruitments_state_category_idx');
            $table->dropColumn(['legacy_source_type', 'legacy_source_id', 'legacy_url']);
        });
    }
};
