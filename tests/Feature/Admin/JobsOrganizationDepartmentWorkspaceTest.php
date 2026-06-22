<?php

namespace Tests\Feature\Admin;

use App\Models\JobDepartment;
use App\Models\JobOrganization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class JobsOrganizationDepartmentWorkspaceTest extends TestCase
{
    use RefreshDatabase;

    public function test_organizations_workspace_shows_create_forms(): void
    {
        $admin = User::factory()->create([
            'role' => 'admin',
            'is_super_admin' => true,
        ]);

        $response = $this->actingAs($admin)->get(route('jobs.admin.organizations.index'));

        $response->assertOk();
        $response->assertSee('Add a new organization', false);
        $response->assertSee('Add a new department', false);
    }

    public function test_admin_can_create_organization_and_department_records(): void
    {
        $admin = User::factory()->create([
            'role' => 'admin',
            'is_super_admin' => true,
        ]);

        $organizationResponse = $this->actingAs($admin)->post(route('jobs.admin.organizations.store'), [
            'organization_name' => 'Haryana Police Department',
            'organization_scope_type' => 'state',
            'organization_state_name' => 'Haryana',
        ]);

        $organizationResponse->assertRedirect(route('jobs.admin.organizations.index'));
        $this->assertDatabaseHas('job_organizations', [
            'name' => 'Haryana Police Department',
            'scope_type' => 'state',
            'state_name' => 'Haryana',
        ]);

        $departmentResponse = $this->actingAs($admin)->post(route('jobs.admin.departments.store'), [
            'department_name' => 'Recruitment Cell',
            'department_scope_type' => 'central',
        ]);

        $departmentResponse->assertRedirect(route('jobs.admin.organizations.index'));
        $this->assertDatabaseHas('job_departments', [
            'name' => 'Recruitment Cell',
            'scope_type' => 'central',
        ]);
    }
}
