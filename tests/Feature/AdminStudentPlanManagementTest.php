<?php

namespace Tests\Feature;

use App\Models\Exam;
use App\Models\Subscription;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminStudentPlanManagementTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    public function test_admin_can_upgrade_student_to_premium_for_given_days(): void
    {
        Carbon::setTestNow('2026-04-22 10:00:00');

        $admin = User::factory()->create([
            'role' => 'admin',
            'status' => 'active',
        ]);

        $exam = Exam::query()->create([
            'name' => 'Group D',
            'slug' => 'group-d',
            'code' => 'GD',
            'status' => 'active',
        ]);

        $student = User::factory()->create([
            'role' => 'student',
            'status' => 'active',
            'plan_type' => 'free',
            'premium_ends_at' => null,
        ]);

        $response = $this
            ->actingAs($admin)
            ->from(route('admin.students.show', $student))
            ->put(route('admin.students.update', $student), [
                'status' => 'active',
                'plan_type' => 'premium',
                'selected_exam_id' => $exam->id,
                'premium_duration_days' => 30,
            ]);

        $response
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('admin.students.show', $student));

        $student->refresh();

        $this->assertSame('premium', $student->plan_type);
        $this->assertSame($exam->id, $student->selected_exam_id);
        $this->assertSame('2026-05-22', optional($student->premium_ends_at)->toDateString());

        $this->assertDatabaseHas('subscriptions', [
            'user_id' => $student->id,
            'plan_type' => 'premium',
            'status' => 'active',
        ]);

        $subscription = Subscription::query()->where('user_id', $student->id)->latest('id')->first();
        $this->assertSame('2026-04-22', optional($subscription?->starts_at)->toDateString());
        $this->assertSame('2026-05-22', optional($subscription?->ends_at)->toDateString());
    }

    public function test_admin_can_move_student_to_free_and_clear_premium_expiry(): void
    {
        Carbon::setTestNow('2026-04-22 10:00:00');

        $admin = User::factory()->create([
            'role' => 'admin',
            'status' => 'active',
        ]);

        $student = User::factory()->create([
            'role' => 'student',
            'status' => 'active',
            'plan_type' => 'premium',
            'premium_ends_at' => now()->addDays(20),
        ]);

        $response = $this
            ->actingAs($admin)
            ->from(route('admin.students.show', $student))
            ->put(route('admin.students.update', $student), [
                'status' => 'active',
                'plan_type' => 'free',
                'selected_exam_id' => '',
                'premium_duration_days' => '',
            ]);

        $response
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('admin.students.show', $student));

        $student->refresh();

        $this->assertSame('free', $student->plan_type);
        $this->assertNull($student->premium_ends_at);
    }
}
