<?php

namespace Tests\Feature;

use App\Models\Exam;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class StudentProfileUpdateTest extends TestCase
{
    use RefreshDatabase;

    public function test_student_profile_can_be_updated_with_multipart_method_spoofing(): void
    {
        $exam = Exam::query()->create([
            'name' => 'Profile Update Exam',
            'slug' => 'profile-update-exam',
            'code' => 'PUX',
            'status' => 'active',
        ]);

        $user = User::factory()->create([
            'role' => 'student',
            'status' => 'active',
            'name' => 'Old Name',
            'preferred_language' => 'english',
            'selected_exam_id' => $exam->id,
        ]);

        Sanctum::actingAs($user);

        $response = $this->post('/api/student/profile', [
            '_method' => 'PUT',
            'name' => 'New Name',
            'phone' => '9999999999',
            'state' => 'Uttar Pradesh',
            'district' => 'Lucknow',
            'preferred_language' => 'english',
            'selected_exam_id' => (string) $exam->id,
        ]);

        $response
            ->assertOk()
            ->assertJsonPath('status', 'saved')
            ->assertJsonPath('user.name', 'New Name')
            ->assertJsonPath('user.phone', '9999999999')
            ->assertJsonPath('user.state', 'Uttar Pradesh')
            ->assertJsonPath('user.district', 'Lucknow');

        $this->assertDatabaseHas('users', [
            'id' => $user->id,
            'name' => 'New Name',
            'phone' => '9999999999',
            'state' => 'Uttar Pradesh',
            'district' => 'Lucknow',
            'selected_exam_id' => $exam->id,
        ]);
    }
}
