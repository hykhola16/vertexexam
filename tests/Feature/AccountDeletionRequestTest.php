<?php

namespace Tests\Feature;

use App\Models\AccountDeletionRequest;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AccountDeletionRequestTest extends TestCase
{
    use RefreshDatabase;

    public function test_mobile_api_schedules_account_deletion_without_removing_access_immediately(): void
    {
        $user = User::factory()->create([
            'role' => 'student',
            'status' => 'active',
        ]);

        Sanctum::actingAs($user);

        $response = $this->deleteJson('/api/student/profile', [
            'current_password' => 'password',
            'confirmation' => 'DELETE',
        ]);

        $response
            ->assertOk()
            ->assertJsonPath('status', 'scheduled')
            ->assertJsonPath('deletion_request.status', 'pending');

        $this->assertNotNull($user->fresh());
        $this->assertDatabaseHas('account_deletion_requests', [
            'user_id' => $user->id,
            'status' => 'pending',
            'source' => 'android_app',
        ]);
    }

    public function test_mobile_api_can_withdraw_scheduled_account_deletion(): void
    {
        $user = User::factory()->create([
            'role' => 'student',
            'status' => 'active',
        ]);

        AccountDeletionRequest::query()->create([
            'user_id' => $user->id,
            'status' => 'pending',
            'source' => 'android_app',
            'user_name' => $user->name,
            'user_email' => $user->email,
            'user_phone' => $user->phone,
            'requested_at' => now(),
            'scheduled_for' => now()->addDays(7),
        ]);

        Sanctum::actingAs($user);

        $response = $this->postJson('/api/student/profile/delete-request/withdraw');

        $response
            ->assertOk()
            ->assertJsonPath('status', 'withdrawn');

        $this->assertDatabaseHas('account_deletion_requests', [
            'user_id' => $user->id,
            'status' => 'withdrawn',
        ]);
    }

    public function test_scheduled_deletions_are_processed_after_their_window_ends(): void
    {
        Carbon::setTestNow('2026-05-06 10:00:00');

        $user = User::factory()->create([
            'role' => 'student',
            'status' => 'active',
        ]);

        AccountDeletionRequest::query()->create([
            'user_id' => $user->id,
            'status' => 'pending',
            'source' => 'website',
            'user_name' => $user->name,
            'user_email' => $user->email,
            'user_phone' => $user->phone,
            'requested_at' => now()->subDays(8),
            'scheduled_for' => now()->subHour(),
        ]);

        $this->artisan('accounts:process-deletion-requests')
            ->assertSuccessful();

        $this->assertDatabaseMissing('users', [
            'id' => $user->id,
        ]);
        $this->assertDatabaseHas('account_deletion_requests', [
            'user_email' => $user->email,
            'status' => 'processed',
        ]);

        Carbon::setTestNow();
    }

    public function test_admin_can_view_account_deletion_queue(): void
    {
        $admin = User::factory()->create([
            'role' => 'admin',
        ]);

        $student = User::factory()->create([
            'role' => 'student',
        ]);

        AccountDeletionRequest::query()->create([
            'user_id' => $student->id,
            'status' => 'pending',
            'source' => 'student_app',
            'user_name' => $student->name,
            'user_email' => $student->email,
            'user_phone' => $student->phone,
            'requested_at' => now(),
            'scheduled_for' => now()->addDays(7),
        ]);

        $response = $this
            ->actingAs($admin)
            ->get('/admin/account-deletions');

        $response
            ->assertOk()
            ->assertSee('Account deletion requests')
            ->assertSee($student->email);
    }
}
