<?php

namespace Tests\Feature\Admin;

use App\Models\User;
use App\Services\Jobs\RecruitmentLifecycleService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class JobsRecruitmentEditLifecycleTest extends TestCase
{
    use RefreshDatabase;

    public function test_edit_console_loads_with_lifecycle_tabs(): void
    {
        $admin = User::factory()->create([
            'role' => 'admin',
            'is_super_admin' => true,
        ]);

        $recruitment = app(RecruitmentLifecycleService::class)->createNewRecruitment([
            'intent' => 'publish',
            'workflow_mode' => 'new_lifecycle',
            'update_type' => 'job_vacancy',
            'title' => 'Haryana Police Constable Vacancy 2026',
            'slug' => 'haryana-police-constable-vacancy-2026',
            'organization' => 'Haryana Police Department',
            'short_description' => 'Initial vacancy stage.',
            'full_content' => 'Detailed vacancy stage.',
            'content_language' => 'English',
            'status' => 'Published',
            'verification_status' => 'Verified',
            'official_source_url' => 'https://example.test/jobs/police-vacancy',
            'publish_date' => '2026-06-14',
            'publish_time' => '11:00',
            'verification_last_verified_date' => '2026-06-14',
            'verified_by' => 'Admin User',
            'application_start_date' => '2026-06-14',
            'application_last_date' => '2026-07-05',
        ], $admin);

        $response = $this->actingAs($admin)->get('/jobs/admin/'.$recruitment->id.'/edit?tab=answer-keys');

        $response->assertOk();
        $response->assertSeeText('Recruitment Lifecycle Console');
        $response->assertSeeText('Important Dates');
        $response->assertSeeText('Admit Cards');
        $response->assertSeeText('Answer Keys');
        $response->assertSeeText('Results & Cut-off');
    }

    public function test_admin_can_store_dates_links_admit_cards_and_results_from_edit_console_routes(): void
    {
        $admin = User::factory()->create([
            'role' => 'admin',
            'is_super_admin' => true,
        ]);

        $recruitment = app(RecruitmentLifecycleService::class)->createNewRecruitment([
            'intent' => 'publish',
            'workflow_mode' => 'new_lifecycle',
            'update_type' => 'job_vacancy',
            'title' => 'IBPS PO Recruitment 2026',
            'slug' => 'ibps-po-recruitment-2026',
            'organization' => 'Institute of Banking Personnel Selection',
            'short_description' => 'Banking vacancy stage.',
            'full_content' => 'Detailed vacancy stage.',
            'content_language' => 'English',
            'status' => 'Published',
            'verification_status' => 'Verified',
            'official_source_url' => 'https://example.test/jobs/ibps-po',
            'publish_date' => '2026-06-14',
            'publish_time' => '12:00',
            'verification_last_verified_date' => '2026-06-14',
            'verified_by' => 'Admin User',
        ], $admin);

        $this->actingAs($admin)->post('/jobs/admin/'.$recruitment->id.'/dates', [
            'event_type' => 'Exam Date',
            'start_at' => '2026-08-20',
            'date_status' => 'confirmed',
            'is_public' => '1',
        ])->assertRedirect();

        $this->actingAs($admin)->post('/jobs/admin/'.$recruitment->id.'/links', [
            'label' => 'Apply Online',
            'type' => 'Apply Online',
            'url' => 'https://example.test/jobs/ibps-po/apply',
            'open_in_new_tab' => '1',
            'is_primary' => '1',
            'is_public' => '1',
            'sort_order' => '1',
        ])->assertRedirect();

        $this->actingAs($admin)->post('/jobs/admin/'.$recruitment->id.'/admit-cards', [
            'title' => 'IBPS PO Admit Card 2026',
            'stage_name' => 'IBPS PO 2026',
            'release_date' => '2026-08-10',
            'exam_date' => '2026-08-20',
            'admit_card_url' => 'https://example.test/files/ibps-po-admit-card.pdf',
            'official_source_url' => 'https://example.test/jobs/ibps-po/admit-card',
            'verification_status' => 'Verified',
            'publish_status' => 'Published',
            'is_public' => '1',
        ])->assertRedirect();

        $this->actingAs($admin)->post('/jobs/admin/'.$recruitment->id.'/results', [
            'result_type' => 'Final Result',
            'title' => 'IBPS PO Final Result 2026',
            'stage_name' => 'IBPS PO 2026',
            'release_date' => '2026-10-01',
            'result_url' => 'https://example.test/files/ibps-po-final-result.pdf',
            'official_source_url' => 'https://example.test/jobs/ibps-po/result',
            'verification_status' => 'Verified',
            'publish_status' => 'Published',
            'is_public' => '1',
        ])->assertRedirect();

        $this->assertDatabaseHas('job_recruitment_dates', [
            'recruitment_id' => $recruitment->id,
            'event_type' => 'Exam Date',
        ]);
        $this->assertDatabaseHas('job_recruitment_important_links', [
            'recruitment_id' => $recruitment->id,
            'label' => 'Apply Online',
        ]);
        $this->assertDatabaseHas('job_recruitment_admit_cards', [
            'recruitment_id' => $recruitment->id,
            'title' => 'IBPS PO Admit Card 2026',
        ]);
        $this->assertDatabaseHas('job_recruitment_results', [
            'recruitment_id' => $recruitment->id,
            'title' => 'IBPS PO Final Result 2026',
        ]);
    }
}
