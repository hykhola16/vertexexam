<?php

namespace Tests\Feature;

use App\Models\AdminImpersonationLog;
use App\Models\TaxonomyExam;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminStudentSupportWorkspaceTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_student_show_page_displays_structured_support_sections(): void
    {
        $admin = User::factory()->create([
            'role' => 'admin',
            'status' => 'active',
        ]);

        $exam = TaxonomyExam::query()->create([
            'name' => 'HSSC Group D',
            'slug' => 'hssc-group-d-admin-test',
            'is_active' => true,
        ]);

        $student = User::factory()->create([
            'role' => 'student',
            'status' => 'active',
            'selected_exam_id' => $exam->id,
            'plan_type' => 'trial',
        ]);

        $this->actingAs($admin)
            ->get(route('admin.students.show', $student))
            ->assertOk()
            ->assertSee('Subscription section')
            ->assertSee('AI coins section')
            ->assertSee('Mock test analytics')
            ->assertSee('Device and security')
            ->assertSee('Support and admin notes')
            ->assertSee('Login As Student');
    }

    public function test_admin_can_adjust_coins_and_save_support_note(): void
    {
        $admin = User::factory()->create([
            'role' => 'admin',
            'status' => 'active',
        ]);

        $student = User::factory()->create([
            'role' => 'student',
            'status' => 'active',
        ]);

        $this->actingAs($admin)
            ->post(route('admin.students.coins.adjust', $student), [
                'adjustment_type' => 'credit',
                'coins' => 75,
                'reason' => 'Manual support compensation',
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('wallet_transactions', [
            'user_id' => $student->id,
            'type' => 'admin_adjustment',
            'direction' => 'credit',
            'coins' => 75,
        ]);

        $this->assertDatabaseHas('admin_student_action_logs', [
            'admin_id' => $admin->id,
            'student_id' => $student->id,
            'action' => 'coins_added',
        ]);

        $this->actingAs($admin)
            ->post(route('admin.students.notes.store', $student), [
                'category' => 'support',
                'note' => 'Refund given after support review.',
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('admin_student_notes', [
            'admin_id' => $admin->id,
            'student_id' => $student->id,
            'category' => 'support',
        ]);
    }

    public function test_admin_can_start_and_end_student_impersonation_with_audit_log(): void
    {
        $admin = User::factory()->create([
            'role' => 'admin',
            'status' => 'active',
        ]);

        $student = User::factory()->create([
            'role' => 'student',
            'status' => 'active',
        ]);

        $this->actingAs($admin)
            ->post(route('admin.students.impersonate', $student), [
                'reason' => 'Debug website profile issue safely',
            ])
            ->assertRedirect(route('student.app'));

        $this->assertTrue((bool) session('admin_impersonation.active'));

        $log = AdminImpersonationLog::query()->latest('id')->first();

        $this->assertNotNull($log);
        $this->assertSame($admin->id, $log->admin_id);
        $this->assertSame($student->id, $log->student_id);
        $this->assertNull($log->ended_at);

        $this->post(route('admin.impersonation.leave'))
            ->assertRedirect(route('admin.students.show', $student));

        $this->assertFalse((bool) session('admin_impersonation.active'));
        $this->assertNotNull($log->fresh()->ended_at);
    }
}
