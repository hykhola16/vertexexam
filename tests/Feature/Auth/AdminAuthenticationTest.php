<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminAuthenticationTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_login_screen_can_be_rendered(): void
    {
        $response = $this->get('/admin/login');

        $response->assertStatus(200);
    }

    public function test_guests_are_redirected_to_admin_login_when_opening_admin_dashboard(): void
    {
        $response = $this->get('/admin/dashboard');

        $response->assertRedirect(route('admin.login', absolute: false));
    }

    public function test_admin_users_can_authenticate_using_the_admin_login_screen(): void
    {
        $user = User::factory()->create([
            'role' => 'admin',
        ]);

        $response = $this->post('/admin/login', [
            'email' => $user->email,
            'password' => 'password',
        ]);

        $this->assertAuthenticatedAs($user);
        $response->assertRedirect(route('admin.dashboard', absolute: false));
    }

    public function test_non_admin_users_cannot_authenticate_using_the_admin_login_screen(): void
    {
        $user = User::factory()->create([
            'role' => 'student',
        ]);

        $response = $this->from('/admin/login')->post('/admin/login', [
            'email' => $user->email,
            'password' => 'password',
        ]);

        $this->assertGuest();
        $response->assertRedirect('/admin/login');
        $response->assertSessionHasErrors('email');
    }

    public function test_admin_root_redirects_based_on_user_context(): void
    {
        $guestResponse = $this->get('/admin');
        $guestResponse->assertRedirect(route('admin.login', absolute: false));

        $admin = User::factory()->create([
            'role' => 'admin',
        ]);

        $adminResponse = $this->actingAs($admin)->get('/admin');
        $adminResponse->assertRedirect(route('admin.dashboard', absolute: false));

        $student = User::factory()->create([
            'role' => 'student',
        ]);

        $studentResponse = $this->actingAs($student)->get('/admin');
        $studentResponse->assertRedirect(route('student.app', absolute: false));
    }

    public function test_admin_routes_are_not_subject_to_single_student_session_enforcement(): void
    {
        $admin = User::factory()->create([
            'role' => 'admin',
            'student_active_login_uuid' => 'expected-admin-uuid',
        ]);

        $response = $this
            ->actingAs($admin)
            ->withSession([
                'student_active_login_uuid' => 'different-admin-uuid',
            ])
            ->get('/admin/dashboard');

        $response->assertOk();
        $this->assertAuthenticatedAs($admin);
    }
}
