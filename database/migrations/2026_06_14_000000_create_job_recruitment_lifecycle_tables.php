<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('job_recruitments')) {
            Schema::create('job_recruitments', function (Blueprint $table): void {
            $table->id();
            $table->string('public_id', 40)->unique();
            $table->string('title', 220);
            $table->string('slug', 220)->unique();
            $table->string('organization_name', 180)->nullable()->index();
            $table->string('department_name', 180)->nullable()->index();
            $table->string('exam_name', 180)->nullable()->index();
            $table->unsignedSmallInteger('recruitment_year')->nullable()->index();
            $table->string('scope', 80)->nullable();
            $table->string('country_code', 8)->default('IN');
            $table->string('state_name', 120)->nullable()->index();
            $table->string('district_name', 120)->nullable();
            $table->string('location_text', 180)->nullable();
            $table->string('category_name', 120)->nullable()->index();
            $table->string('job_type_name', 120)->nullable();
            $table->string('employment_type', 120)->nullable();
            $table->string('application_mode', 120)->nullable();
            $table->string('exam_mode', 120)->nullable();
            $table->string('current_stage', 120)->nullable()->index();
            $table->string('overall_status', 120)->nullable()->index();
            $table->text('short_description')->nullable();
            $table->longText('content')->nullable();
            $table->string('featured_image_path')->nullable();
            $table->string('content_language', 40)->nullable();
            $table->json('tags')->nullable();
            $table->string('total_vacancies', 60)->nullable();
            $table->string('qualification_summary', 255)->nullable();
            $table->string('minimum_age', 40)->nullable();
            $table->string('maximum_age', 40)->nullable();
            $table->string('age_as_on', 80)->nullable();
            $table->text('age_relaxation_summary')->nullable();
            $table->text('application_fee_summary')->nullable();
            $table->text('salary_summary')->nullable();
            $table->string('pay_level', 120)->nullable();
            $table->text('selection_process_summary')->nullable();
            $table->string('verification_status', 40)->default('Unverified')->index();
            $table->timestamp('last_verified_at')->nullable();
            $table->string('verified_by', 120)->nullable();
            $table->boolean('is_featured')->default(false)->index();
            $table->boolean('is_pinned')->default(false)->index();
            $table->boolean('is_public')->default(false);
            $table->string('publish_status', 40)->default('Draft')->index();
            $table->timestamp('published_at')->nullable()->index();
            $table->timestamp('scheduled_at')->nullable();
            $table->timestamp('archived_at')->nullable();
            $table->unsignedBigInteger('latest_update_id')->nullable()->index();
            $table->timestamp('latest_public_update_at')->nullable()->index();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();
            });
        }

        if (! Schema::hasTable('job_recruitment_updates')) {
            Schema::create('job_recruitment_updates', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('recruitment_id')->constrained('job_recruitments')->cascadeOnDelete();
            $table->string('type', 80)->index();
            $table->string('title', 220);
            $table->text('summary')->nullable();
            $table->longText('content')->nullable();
            $table->timestamp('effective_date')->nullable()->index();
            $table->timestamp('effective_end_date')->nullable();
            $table->string('stage_status', 80)->nullable();
            $table->string('verification_status', 40)->default('Unverified');
            $table->string('official_source_url')->nullable();
            $table->boolean('is_public')->default(false);
            $table->string('publish_status', 40)->default('Draft')->index();
            $table->timestamp('published_at')->nullable()->index();
            $table->timestamp('scheduled_at')->nullable();
            $table->unsignedInteger('sort_order')->default(1);
            $table->json('payload')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();
            });
        }

        if (! Schema::hasTable('job_recruitment_dates')) {
            Schema::create('job_recruitment_dates', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('recruitment_id')->constrained('job_recruitments')->cascadeOnDelete();
            $table->foreignId('recruitment_update_id')->nullable()->constrained('job_recruitment_updates')->nullOnDelete();
            $table->string('event_type', 80)->index();
            $table->string('custom_label', 160)->nullable();
            $table->timestamp('start_at')->nullable();
            $table->timestamp('end_at')->nullable();
            $table->boolean('is_tentative')->default(false);
            $table->boolean('is_public')->default(true);
            $table->string('official_link')->nullable();
            $table->text('notes')->nullable();
            $table->unsignedInteger('sort_order')->default(1);
            $table->timestamps();
            $table->softDeletes();
            });
        }

        if (! Schema::hasTable('job_recruitment_admit_cards')) {
            Schema::create('job_recruitment_admit_cards', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('recruitment_id')->constrained('job_recruitments')->cascadeOnDelete();
            $table->foreignId('recruitment_update_id')->nullable()->constrained('job_recruitment_updates')->nullOnDelete();
            $table->string('title', 220);
            $table->string('stage_name', 180)->nullable();
            $table->date('release_date')->nullable();
            $table->date('exam_date')->nullable();
            $table->string('shift_name', 120)->nullable();
            $table->time('reporting_time')->nullable();
            $table->time('gate_closing_time')->nullable();
            $table->string('exam_duration', 80)->nullable();
            $table->string('region', 120)->nullable();
            $table->string('state_name', 120)->nullable();
            $table->string('district_name', 120)->nullable();
            $table->string('admit_card_url')->nullable();
            $table->string('exam_city_url')->nullable();
            $table->string('login_requirements', 255)->nullable();
            $table->boolean('registration_number_required')->default(false);
            $table->boolean('date_of_birth_required')->default(false);
            $table->text('required_documents')->nullable();
            $table->text('exam_day_instructions')->nullable();
            $table->text('helpline_details')->nullable();
            $table->string('official_source_url')->nullable();
            $table->string('verification_status', 40)->default('Unverified');
            $table->string('publish_status', 40)->default('Draft');
            $table->boolean('is_public')->default(false);
            $table->unsignedInteger('sort_order')->default(1);
            $table->timestamps();
            $table->softDeletes();
            });
        }

        if (! Schema::hasTable('job_recruitment_answer_key_releases')) {
            Schema::create('job_recruitment_answer_key_releases', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('recruitment_id')->constrained('job_recruitments')->cascadeOnDelete();
            $table->foreignId('recruitment_update_id')->nullable();
            $table->foreign('recruitment_update_id', 'jk_answer_key_release_update_fk')
                ->references('id')
                ->on('job_recruitment_updates')
                ->nullOnDelete();
            $table->string('release_type', 80);
            $table->string('release_title', 220);
            $table->date('release_date')->nullable();
            $table->string('official_notice_url')->nullable();
            $table->string('general_answer_key_url')->nullable();
            $table->string('response_sheet_url')->nullable();
            $table->boolean('objection_allowed')->default(false);
            $table->timestamp('objection_start_at')->nullable();
            $table->timestamp('objection_end_at')->nullable();
            $table->string('objection_fee', 120)->nullable();
            $table->string('general_objection_url')->nullable();
            $table->text('instructions')->nullable();
            $table->string('verification_status', 40)->default('Unverified');
            $table->string('publish_status', 40)->default('Draft');
            $table->boolean('is_public')->default(false);
            $table->unsignedInteger('sort_order')->default(1);
            $table->timestamps();
            $table->softDeletes();
            });
        }

        if (! Schema::hasTable('job_recruitment_answer_key_items')) {
            Schema::create('job_recruitment_answer_key_items', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('recruitment_id')->constrained('job_recruitments')->cascadeOnDelete();
            $table->foreignId('answer_key_release_id')->constrained('job_recruitment_answer_key_releases')->cascadeOnDelete();
            $table->date('exam_date')->nullable();
            $table->string('shift_name', 120)->nullable();
            $table->string('session_label', 120)->nullable();
            $table->time('start_time')->nullable();
            $table->time('end_time')->nullable();
            $table->string('paper_name', 180)->nullable();
            $table->string('subject_name', 180)->nullable();
            $table->string('post_name', 180)->nullable();
            $table->string('set_series', 120)->nullable();
            $table->string('language', 80)->nullable();
            $table->string('answer_key_url')->nullable();
            $table->string('response_sheet_url')->nullable();
            $table->string('question_paper_url')->nullable();
            $table->string('objection_url')->nullable();
            $table->string('pdf_path')->nullable();
            $table->text('notes')->nullable();
            $table->boolean('is_published')->default(false);
            $table->unsignedInteger('sort_order')->default(1);
            $table->timestamps();
            $table->softDeletes();

            $table->unique(
                ['answer_key_release_id', 'exam_date', 'shift_name', 'paper_name', 'set_series', 'language'],
                'job_answer_key_items_unique_release_slot'
            );
            });
        }

        if (! Schema::hasTable('job_recruitment_results')) {
            Schema::create('job_recruitment_results', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('recruitment_id')->constrained('job_recruitments')->cascadeOnDelete();
            $table->foreignId('recruitment_update_id')->nullable()->constrained('job_recruitment_updates')->nullOnDelete();
            $table->string('result_type', 80)->nullable();
            $table->string('title', 220);
            $table->string('stage_name', 180)->nullable();
            $table->date('release_date')->nullable();
            $table->string('result_url')->nullable();
            $table->string('scorecard_url')->nullable();
            $table->string('cutoff_url')->nullable();
            $table->string('merit_list_url')->nullable();
            $table->string('waiting_list_url')->nullable();
            $table->string('qualified_candidates_count', 60)->nullable();
            $table->string('next_stage', 180)->nullable();
            $table->date('next_stage_date')->nullable();
            $table->text('instructions')->nullable();
            $table->string('official_source_url')->nullable();
            $table->string('verification_status', 40)->default('Unverified');
            $table->string('publish_status', 40)->default('Draft');
            $table->boolean('is_public')->default(false);
            $table->unsignedInteger('sort_order')->default(1);
            $table->timestamps();
            $table->softDeletes();
            });
        }

        if (! Schema::hasTable('job_recruitment_important_links')) {
            Schema::create('job_recruitment_important_links', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('recruitment_id')->constrained('job_recruitments')->cascadeOnDelete();
            $table->foreignId('recruitment_update_id')->nullable()->constrained('job_recruitment_updates')->nullOnDelete();
            $table->string('label', 180);
            $table->string('type', 80)->nullable();
            $table->string('url');
            $table->boolean('open_in_new_tab')->default(true);
            $table->boolean('is_primary')->default(false);
            $table->boolean('is_public')->default(true);
            $table->unsignedInteger('sort_order')->default(1);
            $table->timestamps();
            $table->softDeletes();
            });
        }

        if (! Schema::hasTable('job_recruitment_vacancy_distributions')) {
            Schema::create('job_recruitment_vacancy_distributions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('recruitment_id')->constrained('job_recruitments')->cascadeOnDelete();
            $table->string('distribution_type', 40)->index();
            $table->string('state_name', 120)->nullable();
            $table->string('district_name', 120)->nullable();
            $table->string('department_name', 180)->nullable();
            $table->string('post_name', 180)->nullable();
            $table->string('post_code', 80)->nullable();
            $table->string('category_name', 120)->nullable();
            $table->string('gender', 40)->nullable();
            $table->string('zone_name', 120)->nullable();
            $table->string('region_name', 120)->nullable();
            $table->unsignedInteger('vacancy_count')->nullable();
            $table->unsignedInteger('total')->nullable();
            $table->unsignedInteger('ur')->nullable();
            $table->unsignedInteger('obc')->nullable();
            $table->unsignedInteger('ews')->nullable();
            $table->unsignedInteger('sc')->nullable();
            $table->unsignedInteger('st')->nullable();
            $table->unsignedInteger('pwd')->nullable();
            $table->unsignedInteger('female')->nullable();
            $table->unsignedInteger('ex_servicemen')->nullable();
            $table->unsignedInteger('other')->nullable();
            $table->text('notes')->nullable();
            $table->unsignedInteger('sort_order')->default(1);
            $table->timestamps();
            $table->softDeletes();
            });
        }

        if (! Schema::hasTable('job_recruitment_required_documents')) {
            Schema::create('job_recruitment_required_documents', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('recruitment_id')->constrained('job_recruitments')->cascadeOnDelete();
            $table->foreignId('recruitment_update_id')->nullable()->constrained('job_recruitment_updates')->nullOnDelete();
            $table->string('name', 180);
            $table->boolean('is_required')->default(true);
            $table->text('notes')->nullable();
            $table->unsignedInteger('sort_order')->default(1);
            $table->timestamps();
            $table->softDeletes();
            });
        }

        if (! Schema::hasTable('job_recruitment_selection_stages')) {
            Schema::create('job_recruitment_selection_stages', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('recruitment_id')->constrained('job_recruitments')->cascadeOnDelete();
            $table->string('title', 180);
            $table->text('description')->nullable();
            $table->unsignedInteger('sort_order')->default(1);
            $table->timestamps();
            $table->softDeletes();
            });
        }

        if (! Schema::hasTable('job_recruitment_fee_rules')) {
            Schema::create('job_recruitment_fee_rules', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('recruitment_id')->constrained('job_recruitments')->cascadeOnDelete();
            $table->string('category', 120)->nullable();
            $table->string('gender', 40)->nullable();
            $table->string('amount', 120)->nullable();
            $table->string('currency', 16)->default('INR');
            $table->boolean('is_exempted')->default(false);
            $table->text('notes')->nullable();
            $table->unsignedInteger('sort_order')->default(1);
            $table->timestamps();
            $table->softDeletes();
            });
        }

        if (! Schema::hasTable('job_recruitment_related_recruitments')) {
            Schema::create('job_recruitment_related_recruitments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('recruitment_id')->constrained('job_recruitments')->cascadeOnDelete();
            $table->foreignId('related_recruitment_id');
            $table->foreign('related_recruitment_id', 'jk_related_recruits_related_fk')
                ->references('id')
                ->on('job_recruitments')
                ->cascadeOnDelete();
            $table->unsignedInteger('sort_order')->default(1);
            $table->timestamps();

            $table->unique(['recruitment_id', 'related_recruitment_id'], 'job_related_recruitments_unique_pair');
            });
        }

        if (! Schema::hasTable('job_recruitment_revisions')) {
            Schema::create('job_recruitment_revisions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('recruitment_id')->constrained('job_recruitments')->cascadeOnDelete();
            $table->foreignId('recruitment_update_id')->nullable()->constrained('job_recruitment_updates')->nullOnDelete();
            $table->string('action', 120);
            $table->text('reason')->nullable();
            $table->json('snapshot')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('job_recruitment_revisions');
        Schema::dropIfExists('job_recruitment_related_recruitments');
        Schema::dropIfExists('job_recruitment_fee_rules');
        Schema::dropIfExists('job_recruitment_selection_stages');
        Schema::dropIfExists('job_recruitment_required_documents');
        Schema::dropIfExists('job_recruitment_vacancy_distributions');
        Schema::dropIfExists('job_recruitment_important_links');
        Schema::dropIfExists('job_recruitment_results');
        Schema::dropIfExists('job_recruitment_answer_key_items');
        Schema::dropIfExists('job_recruitment_answer_key_releases');
        Schema::dropIfExists('job_recruitment_admit_cards');
        Schema::dropIfExists('job_recruitment_dates');
        Schema::dropIfExists('job_recruitment_updates');
        Schema::dropIfExists('job_recruitments');
    }
};
