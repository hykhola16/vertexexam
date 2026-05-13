<?php

namespace Tests\Feature\Auth;

use App\Services\Auth\StudentSingleSessionService;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AuthenticationTest extends TestCase
{
    use RefreshDatabase;

    public function test_login_screen_can_be_rendered(): void
    {
        $response = $this->get('/login');

        $response->assertStatus(200);
    }

    public function test_users_can_authenticate_using_the_login_screen(): void
    {
        $user = User::factory()->create();

        $response = $this->post('/login', [
            'email' => $user->email,
            'password' => 'password',
        ]);

        $this->assertAuthenticated();
        $response->assertRedirect(route('dashboard', absolute: false));
    }

    public function test_users_can_authenticate_using_their_phone_number_on_the_login_screen(): void
    {
        $user = User::factory()->create([
            'phone' => '9876543210',
        ]);

        $response = $this->post('/login', [
            'email' => '9876543210',
            'password' => 'password',
        ]);

        $this->assertAuthenticatedAs($user);
        $response->assertRedirect(route('dashboard', absolute: false));
    }

    public function test_users_can_not_authenticate_with_invalid_password(): void
    {
        $user = User::factory()->create();

        $response = $this->from('/login')->post('/login', [
            'email' => $user->email,
            'password' => 'wrong-password',
        ]);

        $this->assertGuest();
        $response->assertRedirect('/login');
        $response->assertSessionHasErrors([
            'password' => 'The password you entered is incorrect.',
        ]);
    }

    public function test_users_see_login_id_or_password_error_when_the_identifier_does_not_exist(): void
    {
        $response = $this->from('/login')->post('/login', [
            'email' => 'missing-user@example.com',
            'password' => 'password',
        ]);

        $this->assertGuest();
        $response->assertRedirect('/login');
        $response->assertSessionHasErrors([
            'email' => 'Your login ID or password is incorrect.',
        ]);
    }

    public function test_users_can_logout(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->post('/logout');

        $this->assertGuest();
        $response->assertRedirect('/');
    }

    public function test_students_are_logged_out_when_their_web_session_uuid_is_stale(): void
    {
        $user = User::factory()->create([
            'student_active_login_uuid' => 'expected-login-uuid',
        ]);

        $response = $this
            ->actingAs($user)
            ->withSession([
                StudentSingleSessionService::WEB_SESSION_KEY => 'stale-login-uuid',
            ])
            ->get('/app');

        $response->assertRedirect(route('login', absolute: false));
        $response->assertSessionHasErrors([
            'email' => 'Your account was signed in on another device. Please log in again.',
        ]);
        $this->assertGuest();
    }
}
