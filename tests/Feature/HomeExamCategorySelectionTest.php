<?php

namespace Tests\Feature;

use App\Models\Exam;
use App\Models\PlanAccessRule;
use App\Models\TaxonomyExam;
use App\Models\TaxonomySubject;
use App\Models\User;
use App\Services\StudentDashboardService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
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

    public function test_bootstrap_places_selected_exam_first_in_home_exam_categories(): void
    {
        $examNames = ['Alpha Exam', 'Beta Exam', 'Delta Exam', 'Gamma Exam', 'Zeta Exam'];
        $selectedTaxonomyExam = null;
        $selectedLegacyExamId = null;

        foreach ($examNames as $name) {
            $slug = Str::slug($name);

            $legacyExam = Exam::query()->create([
                'name' => $name,
                'slug' => $slug,
                'code' => strtoupper(Str::substr(Str::slug($name, ''), 0, 3)),
                'status' => 'active',
            ]);

            $taxonomyExam = TaxonomyExam::query()->create([
                'name' => $name,
                'slug' => $slug,
                'is_active' => true,
            ]);

            TaxonomySubject::query()->create([
                'taxonomy_exam_id' => $taxonomyExam->id,
                'name' => "{$name} Subject",
                'slug' => "{$slug}-subject",
                'is_active' => true,
            ]);

            if ($name === 'Zeta Exam') {
                $selectedTaxonomyExam = $taxonomyExam;
                $selectedLegacyExamId = $legacyExam->id;
            }
        }

        $user = User::factory()->create([
            'role' => 'student',
            'status' => 'active',
            'plan_type' => 'premium',
            'selected_exam_id' => $selectedLegacyExamId,
            'preferred_language' => 'english',
        ]);

        $bootstrap = app(StudentDashboardService::class)->bootstrap($user, 'android');

        $this->assertSame($selectedTaxonomyExam?->id, data_get($bootstrap, 'catalog.exam_id'));
        $this->assertSame($selectedTaxonomyExam?->id, data_get($bootstrap, 'ui.home.exam_categories.0.id'));
        $this->assertSame('Current Exam', data_get($bootstrap, 'ui.home.exam_categories.0.status'));
        $this->assertTrue((bool) data_get($bootstrap, 'ui.home.exam_categories.0.is_current'));
    }
}
