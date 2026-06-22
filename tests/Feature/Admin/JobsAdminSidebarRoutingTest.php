<?php

namespace Tests\Feature\Admin;

use App\Models\User;
use App\Support\Jobs\JobsAdminSidebar;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class JobsAdminSidebarRoutingTest extends TestCase
{
    use RefreshDatabase;

    public function test_jobs_admin_sidebar_destinations_are_accessible_for_admin(): void
    {
        $admin = User::factory()->create([
            'role' => 'admin',
            'is_super_admin' => true,
        ]);

        foreach (JobsAdminSidebar::items() as $item) {
            $response = $this->actingAs($admin)->get($item['href']);

            $response->assertOk();
        }
    }
}
