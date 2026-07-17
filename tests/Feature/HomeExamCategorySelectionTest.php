<?php

namespace Tests\Feature;

use App\Models\Exam;
use App\Models\HomeExamCategory;
use App\Models\PlanAccessRule;
use App\Models\TaxonomyExam;
use App\Models\User;
use App\Services\StudentDashboardService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class HomeExamCategorySelectionTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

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

    public function test_bootstrap_reads_home_exam_categories_from_the_separate_table_in_state_order(): void
    {
        TaxonomyExam::query()->create([
            'name' => 'Context Exam',
            'slug' => 'context-exam',
            'is_active' => true,
        ]);

        $coming = HomeExamCategory::query()->create([
            'name' => 'HSSC Forest Guard',
            'subtitle' => 'Haryana Forest Department',
            'state' => 'coming',
        ]);

        $active = HomeExamCategory::query()->create([
            'name' => 'HSSC Haryana Police',
            'subtitle' => 'Haryana Police',
            'state' => 'active',
        ]);

        $current = HomeExamCategory::query()->create([
            'name' => 'HSSC CET Group D',
            'subtitle' => 'Haryana Staff Selection Commission',
            'state' => 'current',
        ]);

        $user = User::factory()->create([
            'role' => 'student',
            'status' => 'active',
            'plan_type' => 'premium',
            'preferred_language' => 'english',
        ]);

        $bootstrap = app(StudentDashboardService::class)->bootstrap($user, 'android');
        $categories = data_get($bootstrap, 'ui.home.exam_categories', []);

        $this->assertCount(3, $categories);
        $this->assertSame($current->id, data_get($bootstrap, 'ui.home.exam_categories.0.id'));
        $this->assertSame($active->id, data_get($bootstrap, 'ui.home.exam_categories.1.id'));
        $this->assertSame($coming->id, data_get($bootstrap, 'ui.home.exam_categories.2.id'));
        $this->assertSame('HSSC CET Group D', data_get($bootstrap, 'ui.home.exam_categories.0.title'));
        $this->assertSame('Haryana Staff Selection Commission', data_get($bootstrap, 'ui.home.exam_categories.0.subtitle'));
        $this->assertSame('Current Exam', data_get($bootstrap, 'ui.home.exam_categories.0.status'));
        $this->assertTrue((bool) data_get($bootstrap, 'ui.home.exam_categories.0.is_current'));
        $this->assertSame('Active Exam', data_get($bootstrap, 'ui.home.exam_categories.1.status'));
        $this->assertTrue((bool) data_get($bootstrap, 'ui.home.exam_categories.1.active'));
        $this->assertSame('Coming Soon', data_get($bootstrap, 'ui.home.exam_categories.2.status'));
        $this->assertFalse((bool) data_get($bootstrap, 'ui.home.exam_categories.2.active'));
    }

    public function test_selected_exam_category_is_promoted_to_current_and_first_position(): void
    {
        $legacyAlpha = Exam::query()->create([
            'name' => 'Alpha Context',
            'slug' => 'alpha-context',
            'code' => 'ALC',
            'status' => 'active',
        ]);

        $legacyBeta = Exam::query()->create([
            'name' => 'Beta Context',
            'slug' => 'beta-context',
            'code' => 'BEC',
            'status' => 'active',
        ]);

        $alpha = TaxonomyExam::query()->create([
            'name' => 'Alpha Context',
            'slug' => 'alpha-context',
            'is_active' => true,
        ]);

        $beta = TaxonomyExam::query()->create([
            'name' => 'Beta Context',
            'slug' => 'beta-context',
            'is_active' => true,
        ]);

        HomeExamCategory::query()->create([
            'name' => 'HSSC CET Group D',
            'subtitle' => 'Haryana Staff Selection Commission',
            'state' => 'current',
            'taxonomy_exam_id' => $alpha->id,
        ]);

        HomeExamCategory::query()->create([
            'name' => 'HSSC Haryana Police',
            'subtitle' => 'Haryana Police',
            'state' => 'active',
            'taxonomy_exam_id' => $beta->id,
        ]);

        $user = User::factory()->create([
            'role' => 'student',
            'status' => 'active',
            'plan_type' => 'premium',
            'selected_exam_id' => $legacyBeta->id,
            'preferred_language' => 'english',
        ]);

        $bootstrap = app(StudentDashboardService::class)->bootstrap($user, 'web');
        $categories = collect(data_get($bootstrap, 'ui.home.exam_categories', []));

        $this->assertSame($beta->id, data_get($bootstrap, 'catalog.exam_id'));
        $this->assertSame('Beta Context', data_get($bootstrap, 'user.selected_exam'));
        $this->assertSame([
            'HSSC Haryana Police',
            'HSSC CET Group D',
        ], $categories->pluck('title')->all());
        $this->assertSame([
            'Current Exam',
            'Active Exam',
        ], $categories->pluck('status')->all());
        $this->assertSame('none', data_get($bootstrap, 'ui.home.exam_categories.0.action_type'));
        $this->assertNull(data_get($bootstrap, 'ui.home.exam_categories.0.payload'));
        $this->assertSame('switch_exam', data_get($bootstrap, 'ui.home.exam_categories.1.action_type'));
        $this->assertSame($alpha->id, data_get($bootstrap, 'ui.home.exam_categories.1.payload.selected_exam_id'));
    }
}
