<?php

namespace Tests\Feature\Admin;

use App\Models\HomeExamCategory;
use App\Models\PlanAccessRule;
use App\Models\User;
use App\Services\StudentDashboardService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class HomeExamCategoryLogoUploadTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_upload_home_exam_category_logo_and_student_payload_receives_it(): void
    {
        Storage::fake('public');
        $this->seedPremiumPlanRule();

        $admin = $this->admin();
        $logoUpload = UploadedFile::fake()->image('group-d-logo.jpg', 320, 320);

        $response = $this->actingAs($admin)->post(route('admin.exam-categories.store'), [
            'name' => 'HSSC CET Group D',
            'subtitle' => 'Haryana Staff Selection Commission',
            'state' => 'current',
            'logo_image' => $logoUpload,
        ]);

        $response->assertRedirect(route('admin.exam-categories.index'));

        $categoryRecord = HomeExamCategory::query()->where('name', 'HSSC CET Group D')->firstOrFail();

        $this->assertSame('Haryana Staff Selection Commission', $categoryRecord->subtitle);
        $this->assertSame('current', $categoryRecord->state);
        $this->assertNotNull($categoryRecord->logo_path);
        $this->assertStringEndsWith('.webp', (string) $categoryRecord->logo_path);
        Storage::disk('public')->assertExists($categoryRecord->logo_path);
        $this->assertLessThanOrEqual(10 * 1024, Storage::disk('public')->size($categoryRecord->logo_path));

        $student = User::factory()->create([
            'role' => 'student',
            'status' => 'active',
            'plan_type' => 'premium',
            'preferred_language' => 'english',
        ]);

        $bootstrap = app(StudentDashboardService::class)->bootstrap($student, 'android');
        $category = collect(data_get($bootstrap, 'ui.home.exam_categories', []))
            ->firstWhere('id', $categoryRecord->id);

        $this->assertNotNull($category);
        $this->assertSame('HSSC CET Group D', $category['title']);
        $this->assertSame('Current Exam', $category['status']);
        $this->assertStringContainsString('/storage/exam-category-logos/', (string) ($category['logo_url'] ?? ''));
        $this->assertStringContainsString('.webp', (string) ($category['logo_url'] ?? ''));
        $this->assertArrayNotHasKey('logo_svg', $category);
    }

    public function test_admin_can_replace_and_remove_home_exam_category_logo(): void
    {
        Storage::fake('public');

        $admin = $this->admin();
        $category = HomeExamCategory::query()->create([
            'name' => 'HSSC Haryana Police',
            'subtitle' => 'Haryana Police',
            'state' => 'active',
            'logo_path' => 'exam-category-logos/original-logo.svg',
        ]);

        Storage::disk('public')->put($category->logo_path, '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 40 40"><rect width="40" height="40" fill="#DC2626" /></svg>');

        $replaceResponse = $this->actingAs($admin)->put(route('admin.exam-categories.update', $category), [
            'name' => $category->name,
            'subtitle' => 'Updated Haryana Police',
            'state' => 'active',
            'logo_image' => UploadedFile::fake()->image('updated-logo.png', 60, 60),
        ]);

        $replaceResponse->assertRedirect(route('admin.exam-categories.index'));

        $fresh = $category->fresh();

        $this->assertSame('Updated Haryana Police', $fresh->subtitle);
        $this->assertNotSame('exam-category-logos/original-logo.svg', $fresh->logo_path);
        $this->assertStringEndsWith('.webp', (string) $fresh->logo_path);
        Storage::disk('public')->assertMissing('exam-category-logos/original-logo.svg');
        Storage::disk('public')->assertExists($fresh->logo_path);
        $this->assertLessThanOrEqual(10 * 1024, Storage::disk('public')->size($fresh->logo_path));

        $removeResponse = $this->actingAs($admin)->put(route('admin.exam-categories.update', $fresh), [
            'name' => $fresh->name,
            'subtitle' => $fresh->subtitle,
            'state' => 'active',
            'remove_logo' => '1',
        ]);

        $removeResponse->assertRedirect(route('admin.exam-categories.index'));

        $removed = $fresh->fresh();

        $this->assertNull($removed->logo_path);
        Storage::disk('public')->assertMissing($fresh->logo_path);
    }

    public function test_svg_upload_is_rejected_for_home_exam_category_logo(): void
    {
        Storage::fake('public');

        $admin = $this->admin();
        $svgUpload = UploadedFile::fake()->createWithContent(
            'group-d-logo.svg',
            '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 120 120"><circle cx="60" cy="60" r="48" fill="#16A34A" /></svg>'
        );

        $response = $this->from(route('admin.exam-categories.index'))
            ->actingAs($admin)
            ->post(route('admin.exam-categories.store'), [
                'name' => 'HSSC CET Group D',
                'subtitle' => 'Haryana Staff Selection Commission',
                'state' => 'current',
                'logo_image' => $svgUpload,
            ]);

        $response->assertRedirect(route('admin.exam-categories.index'));
        $response->assertSessionHasErrors('logo_image');
        $this->assertDatabaseCount('home_exam_categories', 0);
    }

    protected function seedPremiumPlanRule(): void
    {
        PlanAccessRule::query()->create([
            'plan_type' => 'premium',
            'daily_mock_limit' => 20,
            'weekly_mock_limit' => 100,
            'daily_random_practice_limit' => 250,
            'daily_subject_practice_limit' => 250,
            'hard_only' => false,
            'ai_enabled' => true,
        ]);
    }

    protected function admin(): User
    {
        return User::factory()->create([
            'role' => 'admin',
            'status' => 'active',
        ]);
    }
}
