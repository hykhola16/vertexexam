<?php

namespace Tests\Feature\Admin;

use App\Models\JobDepartment;
use App\Models\JobOrganization;
use App\Models\JobRecruitment;
use App\Models\User;
use App\Services\Jobs\RecruitmentLifecycleService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class JobsRecruitmentCreateWorkflowTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_create_new_recruitment_from_http_workflow(): void
    {
        $admin = User::factory()->create([
            'role' => 'admin',
            'is_super_admin' => true,
        ]);

        $response = $this->actingAs($admin)->post('/jobs/admin/create', [
            'intent' => 'publish',
            'workflow_mode' => 'new_lifecycle',
            'update_type' => 'job_vacancy',
            'title' => 'HSSC CET Group D Recruitment 2026',
            'slug' => 'hssc-cet-group-d-recruitment-2026',
            'organization' => 'Haryana Staff Selection Commission',
            'short_description' => 'State-wide vacancy recruitment notice.',
            'full_content' => 'Detailed vacancy stage content.',
            'content_language' => 'English',
            'status' => 'Published',
            'verification_status' => 'Verified',
            'official_source_url' => 'https://example.test/jobs/hssc-cet-group-d',
            'verification_last_verified_date' => '2026-06-14',
            'verified_by' => 'Admin User',
            'publish_date' => '2026-06-14',
            'publish_time' => '10:00',
            'scope' => 'State Level',
            'country' => 'India',
            'state' => 'Haryana',
            'qualification' => '10th Pass',
            'total_vacancies' => '13536',
            'application_start_date' => '2026-06-14',
            'application_last_date' => '2026-07-12',
        ]);

        $response->assertRedirect();

        $this->assertDatabaseHas('job_recruitments', [
            'slug' => 'hssc-cet-group-d-recruitment-2026',
            'current_stage' => 'job_vacancy',
            'publish_status' => 'Published',
        ]);
    }

    public function test_create_form_uses_job_master_organization_and_department_tables(): void
    {
        $admin = User::factory()->create([
            'role' => 'admin',
            'is_super_admin' => true,
        ]);

        JobOrganization::create([
            'name' => 'Haryana Staff Selection Commission',
            'scope_type' => 'state',
            'state_name' => 'Haryana',
        ]);

        JobDepartment::create([
            'name' => 'Recruitment Cell',
            'scope_type' => 'central',
            'state_name' => null,
        ]);

        $response = $this->actingAs($admin)->get('/jobs/admin/create');

        $response->assertOk();
        $response->assertSee('Haryana Staff Selection Commission', false);
        $response->assertSee('Recruitment Cell', false);
        $response->assertSee('+ Create new organization', false);
        $response->assertSee('+ Create new department', false);
    }

    public function test_admin_can_inline_create_organization_and_department_from_recruitment_form(): void
    {
        $admin = User::factory()->create([
            'role' => 'admin',
            'is_super_admin' => true,
        ]);

        $response = $this->actingAs($admin)->post('/jobs/admin/create', [
            'intent' => 'publish',
            'workflow_mode' => 'new_lifecycle',
            'update_type' => 'job_vacancy',
            'title' => 'HSSC CET Group D Recruitment 2026',
            'slug' => 'hssc-cet-group-d-recruitment-2026-inline',
            'organization' => '__create__',
            'organization_create_name' => 'Haryana Staff Selection Commission',
            'organization_create_scope_type' => 'state',
            'organization_create_state_name' => 'Haryana',
            'department' => '__create__',
            'department_create_name' => 'Recruitment Cell',
            'department_create_scope_type' => 'central',
            'short_description' => 'State-wide vacancy recruitment notice.',
            'full_content' => 'Detailed vacancy stage content.',
            'content_language' => 'English',
            'status' => 'Published',
            'verification_status' => 'Verified',
            'official_source_url' => 'https://example.test/jobs/hssc-cet-group-d',
            'verification_last_verified_date' => '2026-06-14',
            'verified_by' => 'Admin User',
            'publish_date' => '2026-06-14',
            'publish_time' => '10:00',
            'scope' => 'State Level',
            'country' => 'India',
            'state' => 'Haryana',
            'qualification' => '10th Pass',
            'total_vacancies' => '13536',
            'application_start_date' => '2026-06-14',
            'application_last_date' => '2026-07-12',
        ]);

        $response->assertRedirect();

        $this->assertDatabaseHas('job_organizations', [
            'name' => 'Haryana Staff Selection Commission',
            'scope_type' => 'state',
            'state_name' => 'Haryana',
        ]);
        $this->assertDatabaseHas('job_departments', [
            'name' => 'Recruitment Cell',
            'scope_type' => 'central',
            'state_name' => null,
        ]);
        $this->assertDatabaseHas('job_recruitments', [
            'slug' => 'hssc-cet-group-d-recruitment-2026-inline',
            'organization_name' => 'Haryana Staff Selection Commission',
            'department_name' => 'Recruitment Cell',
        ]);
    }

    public function test_publish_intent_forces_published_status_and_shows_on_public_jobs_listing(): void
    {
        config()->set('jobs_portal.data_source', 'database');
        config()->set('jobs_portal.allow_static_fallback', false);

        $admin = User::factory()->create([
            'role' => 'admin',
            'is_super_admin' => true,
        ]);

        $response = $this->actingAs($admin)->post('/jobs/admin/create', [
            'intent' => 'publish',
            'workflow_mode' => 'new_lifecycle',
            'update_type' => 'job_vacancy',
            'title' => 'Immediate Publish Recruitment 2026',
            'slug' => 'immediate-publish-recruitment-2026',
            'organization' => 'Haryana Staff Selection Commission',
            'short_description' => 'This should appear on the public website immediately.',
            'full_content' => 'Detailed vacancy stage content.',
            'content_language' => 'English',
            'status' => 'Draft',
            'verification_status' => 'Verified',
            'official_source_url' => 'https://example.test/jobs/immediate-publish',
            'verification_last_verified_date' => '2026-06-14',
            'verified_by' => 'Admin User',
            'publish_date' => '2026-06-14',
            'publish_time' => '10:00',
            'scope' => 'State Level',
            'country' => 'India',
            'state' => 'Haryana',
            'qualification' => '10th Pass',
            'total_vacancies' => '13536',
            'application_start_date' => '2026-06-14',
            'application_last_date' => '2026-07-12',
        ]);

        $response->assertRedirect();

        $this->assertDatabaseHas('job_recruitments', [
            'slug' => 'immediate-publish-recruitment-2026',
            'publish_status' => 'Published',
            'is_public' => true,
        ]);

        $this->get(route('jobs.index'))->assertOk()->assertSee('Immediate Publish Recruitment 2026', false);
    }

    public function test_admin_can_create_historical_result_workflow_from_http(): void
    {
        $admin = User::factory()->create([
            'role' => 'admin',
            'is_super_admin' => true,
        ]);

        $response = $this->actingAs($admin)->post('/jobs/admin/create', [
            'intent' => 'publish',
            'workflow_mode' => 'historical_lifecycle',
            'update_type' => 'result',
            'title' => 'SSC CGL Tier 1 Result 2026',
            'slug' => 'ssc-cgl-tier-1-result-2026',
            'organization' => 'Staff Selection Commission',
            'short_description' => 'Historical lifecycle entry starting from result stage.',
            'full_content' => 'Tier 1 result and scorecard details.',
            'content_language' => 'English',
            'status' => 'Published',
            'verification_status' => 'Verified',
            'official_source_url' => 'https://example.test/jobs/ssc-cgl-result',
            'verification_last_verified_date' => '2026-06-14',
            'verified_by' => 'Admin User',
            'publish_date' => '2026-06-14',
            'publish_time' => '10:30',
            'result_exam_name' => 'SSC CGL 2026',
            'result_title' => 'SSC CGL Tier 1 Result 2026',
            'result_date' => '2026-06-14',
            'result_url' => 'https://example.test/files/ssc-cgl-tier-1-result.pdf',
        ]);

        $response->assertRedirect();

        $this->assertDatabaseHas('job_recruitments', [
            'slug' => 'ssc-cgl-tier-1-result-2026',
            'current_stage' => 'result',
            'overall_status' => 'Result Released',
        ]);
    }

    public function test_admin_can_add_existing_lifecycle_update_without_failing_duplicate_parent_slug_validation(): void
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

        $response = $this->actingAs($admin)->post('/jobs/admin/create', [
            'intent' => 'publish',
            'workflow_mode' => 'existing_lifecycle',
            'recruitment_id' => $recruitment->id,
            'update_type' => 'admit_card',
            'title' => $recruitment->title,
            'slug' => $recruitment->slug,
            'organization' => $recruitment->organization_name,
            'short_description' => $recruitment->short_description,
            'full_content' => 'Existing lifecycle admit card content.',
            'content_language' => 'English',
            'status' => 'Published',
            'verification_status' => 'Verified',
            'official_source_url' => 'https://example.test/jobs/police-admit-card',
            'verification_last_verified_date' => '2026-07-10',
            'verified_by' => 'Admin User',
            'publish_date' => '2026-07-10',
            'publish_time' => '10:00',
            'admit_exam_name' => 'Haryana Police 2026',
            'admit_title' => 'Haryana Police Admit Card 2026',
            'admit_exam_date' => '2026-07-20',
            'admit_download_url' => 'https://example.test/files/police-admit-card.pdf',
        ]);

        $response->assertRedirect(route('jobs.admin.edit', $recruitment));

        $this->assertDatabaseHas('job_recruitment_updates', [
            'recruitment_id' => $recruitment->id,
            'type' => 'admit_card',
            'title' => 'Haryana Police Admit Card 2026',
        ]);

        $this->assertDatabaseHas('job_recruitments', [
            'id' => $recruitment->id,
            'slug' => 'haryana-police-constable-vacancy-2026',
            'current_stage' => 'admit_card',
        ]);
    }

    public function test_guest_is_redirected_and_student_is_forbidden_for_jobs_admin_create(): void
    {
        $guestResponse = $this->get('/jobs/admin/create');
        $guestResponse->assertRedirect();

        $student = User::factory()->create([
            'role' => 'student',
        ]);

        $studentResponse = $this->actingAs($student)->get('/jobs/admin/create');
        $studentResponse->assertForbidden();
    }
}
