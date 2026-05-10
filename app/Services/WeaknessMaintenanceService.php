<?php

namespace App\Services;

use App\Models\TaxonomyMasterTopic;
use App\Models\TaxonomyMockAttempt;
use App\Models\User;
use Illuminate\Support\Collection;

class WeaknessMaintenanceService
{
    public function rebuildForUser(User $user): array
    {
        $attemptCount = TaxonomyMockAttempt::query()
            ->where('user_id', $user->id)
            ->where('status', 'submitted')
            ->count();
        $global = app(TaxonomyGlobalWeaknessService::class)->computeForUser($user->fresh());

        return [
            'attempts_processed' => $attemptCount,
            'global_rows' => $global->count(),
        ];
    }

    public function allTopicsListForUser(User $user): Collection
    {
        $taxonomyExamId = app(ExamCatalogBridgeService::class)->resolveTaxonomyExamId($user->selected_exam_id);

        return TaxonomyMasterTopic::query()
            ->with('subject')
            ->when(
                $taxonomyExamId,
                fn ($builder) => $builder->whereHas('subject', fn ($query) => $query->where('taxonomy_exam_id', $taxonomyExamId))
            )
            ->orderBy('taxonomy_subject_id')
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get()
            ->map(function (TaxonomyMasterTopic $master) {
                return (object) [
                    'id' => $master->id,
                    'subject_id' => $master->taxonomy_subject_id,
                    'name' => $master->name,
                    'display_order' => $master->sort_order,
                    'subject' => $master->subject,
                ];
            })
            ->values();
    }
}
