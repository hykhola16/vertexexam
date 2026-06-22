<?php

namespace App\Services\Jobs;

use App\Models\JobRecruitment;
use App\Models\JobRecruitmentAdmitCard;
use App\Models\JobRecruitmentAnswerKeyItem;
use App\Models\JobRecruitmentAnswerKeyRelease;
use App\Models\JobRecruitmentDate;
use App\Models\JobRecruitmentFeeRule;
use App\Models\JobRecruitmentImportantLink;
use App\Models\JobRecruitmentRequiredDocument;
use App\Models\JobRecruitmentResult;
use App\Models\JobRecruitmentRevision;
use App\Models\JobRecruitmentSelectionStage;
use App\Models\JobRecruitmentUpdate;
use App\Models\JobRecruitmentVacancyDistribution;
use App\Models\User;
use App\Support\Jobs\JobAlertOptions;
use App\Support\Jobs\RecruitmentLifecycleOptions;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class RecruitmentLifecycleService
{
    /**
     * @return Collection<int, JobRecruitment>
     */
    public function adminRecruitments(): Collection
    {
        if (! $this->tablesReady()) {
            return new Collection();
        }

        return JobRecruitment::query()
            ->with(['latestUpdate', 'updates'])
            ->orderByDesc(DB::raw('COALESCE(latest_public_update_at, published_at, created_at)'))
            ->get();
    }

    public function tablesReady(): bool
    {
        return Schema::hasTable('job_recruitments');
    }

    public function createNewRecruitment(array $data, User $user): JobRecruitment
    {
        $data['workflow_mode'] = 'new_lifecycle';

        return $this->saveFromForm($data, $user);
    }

    public function createHistoricalRecruitment(array $data, User $user): JobRecruitment
    {
        $data['workflow_mode'] = 'historical_lifecycle';

        return $this->saveFromForm($data, $user);
    }

    public function addExistingRecruitmentUpdate(array $data, User $user): JobRecruitment
    {
        $data['workflow_mode'] = 'existing_lifecycle';

        return $this->saveFromForm($data, $user);
    }

    public function buildTimeline(JobRecruitment $recruitment): array
    {
        return $this->timeline($recruitment);
    }

    public function refreshLifecycleState(JobRecruitment $recruitment): JobRecruitment
    {
        $recruitment->loadMissing([
            'updates',
            'dates',
            'admitCards',
            'answerKeyReleases.items',
            'results',
            'importantLinks',
            'selectionStages',
            'feeRules',
            'requiredDocuments',
            'vacancyDistributions',
            'revisions',
        ]);

        $latestUpdate = $recruitment->updates()
            ->orderByDesc(DB::raw('COALESCE(published_at, effective_date, created_at)'))
            ->first();
        $latestPublicUpdate = $this->resolveLatestPublicUpdate($recruitment);
        $currentStage = $this->resolveCurrentStage($recruitment);

        $recruitment->forceFill([
            'latest_update_id' => $latestUpdate?->id,
            'latest_public_update_at' => $latestPublicUpdate?->published_at ?? $latestPublicUpdate?->effective_date,
            'current_stage' => $currentStage,
            'overall_status' => $this->suggestOverallStatus($recruitment, $currentStage),
            'publish_status' => $latestPublicUpdate ? 'Published' : ($latestUpdate?->publish_status ?? $recruitment->publish_status),
            'is_public' => $latestPublicUpdate !== null,
        ])->save();

        app(JobsPublicPortalService::class)->flushPublicCaches($recruitment->slug);

        return $recruitment->fresh([
            'latestUpdate',
            'updates',
            'dates',
            'admitCards',
            'answerKeyReleases.items',
            'results',
            'importantLinks',
            'requiredDocuments',
            'selectionStages',
            'feeRules',
            'vacancyDistributions',
            'relatedRecruitments',
            'revisions',
        ]);
    }

    public function resolveLatestPublicUpdate(JobRecruitment $recruitment): ?JobRecruitmentUpdate
    {
        return $recruitment->updates()
            ->where('publish_status', 'Published')
            ->orderByDesc('published_at')
            ->orderByDesc('effective_date')
            ->first();
    }

    public function resolveCurrentStage(JobRecruitment $recruitment): ?string
    {
        $latestPublicUpdate = $this->resolveLatestPublicUpdate($recruitment);

        if ($latestPublicUpdate) {
            return $latestPublicUpdate->type;
        }

        return $recruitment->updates()
            ->orderByDesc(DB::raw('COALESCE(effective_date, created_at)'))
            ->value('type') ?: $recruitment->current_stage;
    }

    public function suggestOverallStatus(JobRecruitment $recruitment, ?string $stageType = null): string
    {
        $stageType ??= $recruitment->current_stage;

        return match ($stageType) {
            'job_vacancy' => filled($recruitment->dates()->where('event_type', 'Application Last Date')->value('start_at')) ? 'Applications Open' : 'Announced',
            'application_update', 'application_extended' => 'Applications Updated',
            'correction_window' => 'Correction Window Open',
            'exam_date' => 'Exam Date Announced',
            'exam_city' => 'Exam City Details Released',
            'admit_card' => 'Admit Card Released',
            'exam_completed' => 'Exam Completed',
            'answer_key' => 'Answer Key Released',
            'revised_answer_key' => 'Revised Answer Key Released',
            'final_answer_key' => 'Final Answer Key Released',
            'result' => 'Result Released',
            'scorecard' => 'Scorecard Released',
            'cutoff' => 'Cut-off Released',
            'merit_list' => 'Merit List Released',
            'waiting_list' => 'Waiting List Released',
            'document_verification' => 'Document Verification Ongoing',
            'physical_test' => 'Physical Test Stage',
            'skill_test' => 'Skill Test Stage',
            'interview' => 'Interview Stage',
            'final_selection' => 'Final Selection Completed',
            'cancelled' => 'Cancelled',
            default => $recruitment->overall_status ?: 'Draft',
        };
    }

    public function upsertRecruitmentDate(JobRecruitment $recruitment, array $data, User $user, ?JobRecruitmentDate $date = null): JobRecruitmentDate
    {
        return DB::transaction(function () use ($recruitment, $data, $user, $date): JobRecruitmentDate {
            $date ??= new JobRecruitmentDate(['recruitment_id' => $recruitment->id]);
            $oldValues = $date->exists ? $date->toArray() : null;

            $date->fill([
                'recruitment_id' => $recruitment->id,
                'event_type' => $data['event_type'],
                'custom_label' => $data['custom_label'] ?? null,
                'start_at' => $data['start_at'] ?? null,
                'end_at' => $data['end_at'] ?? null,
                'date_status' => $data['date_status'],
                'is_tentative' => (bool) ($data['is_tentative'] ?? false),
                'is_public' => (bool) ($data['is_public'] ?? true),
                'official_link' => $data['official_link'] ?? null,
                'notes' => $data['notes'] ?? null,
                'sort_order' => (int) ($data['sort_order'] ?? (($recruitment->dates()->max('sort_order') ?? 0) + 1)),
                'created_by' => $date->created_by ?: $user->id,
                'updated_by' => $user->id,
            ]);
            $date->save();

            $this->logRevision(
                $recruitment,
                null,
                'recruitment_date',
                $date->id,
                $oldValues ? 'date_updated' : 'date_added',
                $user,
                $oldValues,
                $date->fresh()->toArray(),
                $data['custom_label'] ?? $data['event_type']
            );

            $this->refreshLifecycleState($recruitment);

            return $date->fresh();
        });
    }

    public function deleteRecruitmentDate(JobRecruitment $recruitment, JobRecruitmentDate $date, User $user): void
    {
        DB::transaction(function () use ($recruitment, $date, $user): void {
            $oldValues = $date->toArray();
            $date->delete();
            $this->logRevision($recruitment, null, 'recruitment_date', $oldValues['id'], 'date_deleted', $user, $oldValues, null, $oldValues['event_type'] ?? null);
            $this->refreshLifecycleState($recruitment);
        });
    }

    public function upsertRecruitmentImportantLink(JobRecruitment $recruitment, array $data, User $user, ?JobRecruitmentImportantLink $link = null): JobRecruitmentImportantLink
    {
        return DB::transaction(function () use ($recruitment, $data, $user, $link): JobRecruitmentImportantLink {
            $duplicateExists = $recruitment->importantLinks()
                ->when($link?->id, fn ($query) => $query->whereKeyNot($link->id))
                ->where('url', $data['url'])
                ->exists();

            if ($duplicateExists) {
                throw ValidationException::withMessages([
                    'url' => 'This URL is already attached to the recruitment.',
                ]);
            }

            $link ??= new JobRecruitmentImportantLink(['recruitment_id' => $recruitment->id]);
            $oldValues = $link->exists ? $link->toArray() : null;

            if (($data['is_primary'] ?? false) || ! $recruitment->importantLinks()->exists()) {
                $recruitment->importantLinks()->update(['is_primary' => false]);
            }

            $link->fill([
                'recruitment_id' => $recruitment->id,
                'label' => $data['label'],
                'type' => $data['type'],
                'url' => $data['url'],
                'open_in_new_tab' => (bool) ($data['open_in_new_tab'] ?? true),
                'is_primary' => (bool) ($data['is_primary'] ?? false),
                'is_public' => (bool) ($data['is_public'] ?? true),
                'sort_order' => (int) ($data['sort_order'] ?? (($recruitment->importantLinks()->max('sort_order') ?? 0) + 1)),
                'created_by' => $link->created_by ?: $user->id,
                'updated_by' => $user->id,
            ]);
            $link->save();

            $this->logRevision(
                $recruitment,
                null,
                'important_link',
                $link->id,
                $oldValues ? 'important_link_updated' : 'important_link_added',
                $user,
                $oldValues,
                $link->fresh()->toArray(),
                $data['label']
            );

            return $link->fresh();
        });
    }

    public function deleteRecruitmentImportantLink(JobRecruitment $recruitment, JobRecruitmentImportantLink $link, User $user): void
    {
        DB::transaction(function () use ($recruitment, $link, $user): void {
            $oldValues = $link->toArray();
            $link->delete();
            $this->logRevision($recruitment, null, 'important_link', $oldValues['id'], 'important_link_deleted', $user, $oldValues, null, $oldValues['label'] ?? null);
        });
    }

    public function upsertAdmitCard(
        JobRecruitment $recruitment,
        array $data,
        User $user,
        ?JobRecruitmentAdmitCard $admitCard = null,
        ?JobRecruitmentUpdate $linkedUpdate = null
    ): JobRecruitmentAdmitCard
    {
        return DB::transaction(function () use ($recruitment, $data, $user, $admitCard, $linkedUpdate): JobRecruitmentAdmitCard {
            $admitCard ??= new JobRecruitmentAdmitCard([
                'recruitment_id' => $recruitment->id,
                'public_id' => $this->generateEntityPublicId(JobRecruitmentAdmitCard::class, 'ADM'),
            ]);
            $oldValues = $admitCard->exists ? $admitCard->toArray() : null;

            $updateType = 'admit_card';
            $update = $this->upsertLifecycleUpdateForEntity(
                $recruitment,
                $updateType,
                [
                    'title' => $data['title'],
                    'summary' => $data['title'],
                    'content' => $data['exam_day_instructions'] ?? null,
                    'effective_date' => $data['release_date'] ?? $data['exam_date'] ?? null,
                    'verification_status' => $data['verification_status'],
                    'official_source_url' => $data['official_source_url'] ?? null,
                    'publish_status' => $data['publish_status'],
                    'published_at' => $data['published_at'] ?? null,
                    'stage_status' => 'Admit Card',
                    'payload' => ['entity' => 'admit_card'],
                ],
                $user,
                $linkedUpdate ?? $admitCard->recruitmentUpdate
            );

            $admitCard->fill([
                'recruitment_id' => $recruitment->id,
                'recruitment_update_id' => $update->id,
                'title' => $data['title'],
                'stage_name' => $data['stage_name'] ?? null,
                'release_date' => $data['release_date'] ?? null,
                'exam_date' => $data['exam_date'] ?? null,
                'shift_name' => $data['shift_name'] ?? null,
                'reporting_time' => $data['reporting_time'] ?? null,
                'gate_closing_time' => $data['gate_closing_time'] ?? null,
                'exam_duration' => $data['exam_duration'] ?? null,
                'region' => $data['region'] ?? null,
                'state_name' => $data['state_name'] ?? null,
                'district_name' => $data['district_name'] ?? null,
                'admit_card_url' => $data['admit_card_url'] ?? null,
                'exam_city_url' => $data['exam_city_url'] ?? null,
                'login_requirements' => $data['login_requirements'] ?? null,
                'registration_number_required' => (bool) ($data['registration_number_required'] ?? false),
                'date_of_birth_required' => (bool) ($data['date_of_birth_required'] ?? false),
                'required_documents' => $data['required_documents'] ?? null,
                'exam_day_instructions' => $data['exam_day_instructions'] ?? null,
                'helpline_details' => $data['helpline_details'] ?? null,
                'official_source_url' => $data['official_source_url'] ?? null,
                'verification_status' => $data['verification_status'],
                'publish_status' => $data['publish_status'],
                'is_public' => (bool) (($data['is_public'] ?? true) && $data['publish_status'] === 'Published'),
                'published_at' => $data['publish_status'] === 'Published' ? ($update->published_at ?? now()) : null,
                'sort_order' => (int) ($data['sort_order'] ?? (($recruitment->admitCards()->max('sort_order') ?? 0) + 1)),
                'created_by' => $admitCard->created_by ?: $user->id,
                'updated_by' => $user->id,
            ]);
            $admitCard->save();

            $this->logRevision($recruitment, $update, 'admit_card', $admitCard->id, $oldValues ? 'admit_card_updated' : 'admit_card_added', $user, $oldValues, $admitCard->fresh()->toArray(), $data['title']);
            $this->refreshLifecycleState($recruitment);
            $this->syncNotificationEventForEntity(
                $recruitment,
                JobRecruitmentAdmitCard::class,
                $admitCard->id,
                JobAlertOptions::EVENT_ADMIT_CARD,
                JobAlertOptions::ACTION_PUBLISHED,
                $admitCard->publish_status === 'Published',
                [
                    'title' => $admitCard->title,
                    'summary' => $admitCard->exam_day_instructions ?: $admitCard->title,
                    'occurred_at' => $admitCard->published_at ?: $update->published_at ?: now(),
                    'metadata' => [
                        'verification_status' => $admitCard->verification_status,
                    ],
                ],
                $user
            );

            return $admitCard->fresh();
        });
    }

    public function deleteAdmitCard(JobRecruitment $recruitment, JobRecruitmentAdmitCard $admitCard, User $user): void
    {
        DB::transaction(function () use ($recruitment, $admitCard, $user): void {
            $oldValues = $admitCard->toArray();
            $linkedUpdate = $admitCard->recruitmentUpdate;
            $admitCard->delete();
            $linkedUpdate?->delete();
            $this->logRevision($recruitment, $linkedUpdate, 'admit_card', $oldValues['id'], 'admit_card_deleted', $user, $oldValues, null, $oldValues['title'] ?? null);
            $this->refreshLifecycleState($recruitment);
        });
    }

    public function upsertAnswerKeyRelease(
        JobRecruitment $recruitment,
        array $data,
        User $user,
        ?JobRecruitmentAnswerKeyRelease $release = null,
        ?JobRecruitmentUpdate $linkedUpdate = null
    ): JobRecruitmentAnswerKeyRelease
    {
        return DB::transaction(function () use ($recruitment, $data, $user, $release, $linkedUpdate): JobRecruitmentAnswerKeyRelease {
            $release ??= new JobRecruitmentAnswerKeyRelease([
                'recruitment_id' => $recruitment->id,
                'public_id' => $this->generateEntityPublicId(JobRecruitmentAnswerKeyRelease::class, 'AKR'),
            ]);
            $oldValues = $release->exists ? $release->toArray() : null;
            $updateType = $this->answerKeyUpdateType((string) $data['release_type']);

            $update = $this->upsertLifecycleUpdateForEntity(
                $recruitment,
                $updateType,
                [
                    'title' => $data['release_title'],
                    'summary' => $data['release_title'],
                    'content' => $data['instructions'] ?? null,
                    'effective_date' => $data['release_date'] ?? null,
                    'verification_status' => $data['verification_status'],
                    'official_source_url' => $data['official_notice_url'] ?? null,
                    'publish_status' => $data['publish_status'],
                    'published_at' => $data['published_at'] ?? null,
                    'stage_status' => (string) $data['release_type'],
                    'payload' => ['entity' => 'answer_key_release'],
                ],
                $user,
                $linkedUpdate ?? $release->recruitmentUpdate
            );

            $release->fill([
                'recruitment_id' => $recruitment->id,
                'recruitment_update_id' => $update->id,
                'release_type' => $data['release_type'],
                'release_title' => $data['release_title'],
                'release_date' => $data['release_date'] ?? null,
                'official_notice_url' => $data['official_notice_url'] ?? null,
                'general_answer_key_url' => $data['general_answer_key_url'] ?? null,
                'response_sheet_url' => $data['response_sheet_url'] ?? null,
                'objection_allowed' => (bool) ($data['objection_allowed'] ?? false),
                'objection_start_at' => $data['objection_allowed'] ?? false ? ($data['objection_start_at'] ?? null) : null,
                'objection_end_at' => $data['objection_allowed'] ?? false ? ($data['objection_end_at'] ?? null) : null,
                'objection_fee' => $data['objection_allowed'] ?? false ? ($data['objection_fee'] ?? null) : null,
                'general_objection_url' => $data['objection_allowed'] ?? false ? ($data['general_objection_url'] ?? null) : null,
                'instructions' => $data['instructions'] ?? null,
                'verification_status' => $data['verification_status'],
                'publish_status' => $data['publish_status'],
                'is_public' => (bool) (($data['is_public'] ?? true) && $data['publish_status'] === 'Published'),
                'published_at' => $data['publish_status'] === 'Published' ? ($update->published_at ?? now()) : null,
                'sort_order' => (int) ($data['sort_order'] ?? (($recruitment->answerKeyReleases()->max('sort_order') ?? 0) + 1)),
                'created_by' => $release->created_by ?: $user->id,
                'updated_by' => $user->id,
            ]);
            $release->save();

            if (array_key_exists('items', $data)) {
                $this->syncAnswerKeyItems($recruitment, $release, $data['items'] ?? []);
            }

            $this->logRevision($recruitment, $update, 'answer_key_release', $release->id, $oldValues ? 'answer_key_release_updated' : 'answer_key_release_added', $user, $oldValues, $release->fresh('items')->toArray(), $data['release_title']);
            $this->refreshLifecycleState($recruitment);
            $this->syncNotificationEventForEntity(
                $recruitment,
                JobRecruitmentAnswerKeyRelease::class,
                $release->id,
                $this->jobAlertEventTypeForAnswerKeyRelease((string) $release->release_type),
                $release->release_type === 'Revised' ? JobAlertOptions::ACTION_REVISED : JobAlertOptions::ACTION_PUBLISHED,
                $release->publish_status === 'Published',
                [
                    'title' => $release->release_title,
                    'summary' => $release->instructions ?: $release->release_title,
                    'occurred_at' => $release->published_at ?: $update->published_at ?: now(),
                    'metadata' => [
                        'release_type' => $release->release_type,
                        'verification_status' => $release->verification_status,
                    ],
                ],
                $user
            );

            return $release->fresh('items');
        });
    }

    public function deleteAnswerKeyRelease(JobRecruitment $recruitment, JobRecruitmentAnswerKeyRelease $release, User $user): void
    {
        DB::transaction(function () use ($recruitment, $release, $user): void {
            $oldValues = $release->load('items')->toArray();
            $linkedUpdate = $release->recruitmentUpdate;
            $release->items()->delete();
            $release->delete();
            $linkedUpdate?->delete();
            $this->logRevision($recruitment, $linkedUpdate, 'answer_key_release', $oldValues['id'], 'answer_key_release_deleted', $user, $oldValues, null, $oldValues['release_title'] ?? null);
            $this->refreshLifecycleState($recruitment);
        });
    }

    public function upsertAnswerKeyItem(JobRecruitment $recruitment, JobRecruitmentAnswerKeyRelease $release, array $data, User $user, ?JobRecruitmentAnswerKeyItem $item = null): JobRecruitmentAnswerKeyItem
    {
        return DB::transaction(function () use ($recruitment, $release, $data, $user, $item): JobRecruitmentAnswerKeyItem {
            $dedupeKey = RecruitmentLifecycleOptions::answerKeyDedupeKey($data);

            $duplicateExists = $release->items()
                ->when($item?->id, fn ($query) => $query->whereKeyNot($item->id))
                ->where('dedupe_key', $dedupeKey)
                ->exists();

            if ($duplicateExists) {
                throw ValidationException::withMessages([
                    'shift_name' => 'This exam date, shift, paper, set and language combination already exists in the release.',
                ]);
            }

            $item ??= new JobRecruitmentAnswerKeyItem([
                'recruitment_id' => $recruitment->id,
                'answer_key_release_id' => $release->id,
            ]);
            $oldValues = $item->exists ? $item->toArray() : null;

            $item->fill([
                'recruitment_id' => $recruitment->id,
                'answer_key_release_id' => $release->id,
                'exam_date' => $data['exam_date'] ?? null,
                'shift_name' => $data['shift_name'] ?? null,
                'session_label' => $data['session_label'] ?? null,
                'start_time' => $data['start_time'] ?? null,
                'end_time' => $data['end_time'] ?? null,
                'paper_name' => $data['paper_name'] ?? null,
                'subject_name' => $data['subject_name'] ?? null,
                'post_name' => $data['post_name'] ?? null,
                'set_series' => $data['set_series'] ?? null,
                'language' => $data['language'] ?? null,
                'dedupe_key' => $dedupeKey,
                'answer_key_url' => $data['answer_key_url'] ?? null,
                'response_sheet_url' => $data['response_sheet_url'] ?? null,
                'question_paper_url' => $data['question_paper_url'] ?? null,
                'objection_url' => $data['objection_url'] ?? null,
                'pdf_path' => $data['pdf_path'] ?? null,
                'notes' => $data['notes'] ?? null,
                'is_published' => (bool) ($data['is_published'] ?? true),
                'sort_order' => (int) ($data['sort_order'] ?? (($release->items()->max('sort_order') ?? 0) + 1)),
            ]);
            $item->save();

            $this->logRevision($recruitment, $release->recruitmentUpdate, 'answer_key_item', $item->id, $oldValues ? 'answer_key_item_updated' : 'answer_key_item_added', $user, $oldValues, $item->fresh()->toArray(), $data['paper_name'] ?? $data['shift_name'] ?? null);
            $this->refreshLifecycleState($recruitment);

            return $item->fresh();
        });
    }

    public function deleteAnswerKeyItem(JobRecruitment $recruitment, JobRecruitmentAnswerKeyRelease $release, JobRecruitmentAnswerKeyItem $item, User $user): void
    {
        DB::transaction(function () use ($recruitment, $release, $item, $user): void {
            $oldValues = $item->toArray();
            $item->delete();
            $this->logRevision($recruitment, $release->recruitmentUpdate, 'answer_key_item', $oldValues['id'], 'answer_key_item_deleted', $user, $oldValues, null, $oldValues['paper_name'] ?? $oldValues['shift_name'] ?? null);
            $this->refreshLifecycleState($recruitment);
        });
    }

    public function upsertResult(
        JobRecruitment $recruitment,
        array $data,
        User $user,
        ?JobRecruitmentResult $result = null,
        ?JobRecruitmentUpdate $linkedUpdate = null
    ): JobRecruitmentResult
    {
        return DB::transaction(function () use ($recruitment, $data, $user, $result, $linkedUpdate): JobRecruitmentResult {
            $result ??= new JobRecruitmentResult([
                'recruitment_id' => $recruitment->id,
                'public_id' => $this->generateEntityPublicId(JobRecruitmentResult::class, 'RES'),
            ]);
            $oldValues = $result->exists ? $result->toArray() : null;
            $updateType = $this->resultUpdateType((string) $data['result_type']);

            $update = $this->upsertLifecycleUpdateForEntity(
                $recruitment,
                $updateType,
                [
                    'title' => $data['title'],
                    'summary' => $data['title'],
                    'content' => $data['instructions'] ?? null,
                    'effective_date' => $data['release_date'] ?? null,
                    'verification_status' => $data['verification_status'],
                    'official_source_url' => $data['official_source_url'] ?? null,
                    'publish_status' => $data['publish_status'],
                    'published_at' => $data['published_at'] ?? null,
                    'stage_status' => $data['result_type'],
                    'payload' => ['entity' => 'result'],
                ],
                $user,
                $linkedUpdate ?? $result->recruitmentUpdate
            );

            $result->fill([
                'recruitment_id' => $recruitment->id,
                'recruitment_update_id' => $update->id,
                'result_type' => $data['result_type'],
                'title' => $data['title'],
                'stage_name' => $data['stage_name'] ?? null,
                'release_date' => $data['release_date'] ?? null,
                'result_url' => $data['result_url'] ?? null,
                'scorecard_url' => $data['scorecard_url'] ?? null,
                'cutoff_url' => $data['cutoff_url'] ?? null,
                'merit_list_url' => $data['merit_list_url'] ?? null,
                'waiting_list_url' => $data['waiting_list_url'] ?? null,
                'qualified_candidates_count' => $data['qualified_candidates_count'] ?? null,
                'next_stage' => $data['next_stage'] ?? null,
                'next_stage_date' => $data['next_stage_date'] ?? null,
                'instructions' => $data['instructions'] ?? null,
                'official_source_url' => $data['official_source_url'] ?? null,
                'verification_status' => $data['verification_status'],
                'publish_status' => $data['publish_status'],
                'is_public' => (bool) (($data['is_public'] ?? true) && $data['publish_status'] === 'Published'),
                'published_at' => $data['publish_status'] === 'Published' ? ($update->published_at ?? now()) : null,
                'sort_order' => (int) ($data['sort_order'] ?? (($recruitment->results()->max('sort_order') ?? 0) + 1)),
                'created_by' => $result->created_by ?: $user->id,
                'updated_by' => $user->id,
            ]);
            $result->save();

            $this->logRevision($recruitment, $update, 'result', $result->id, $oldValues ? 'result_updated' : 'result_added', $user, $oldValues, $result->fresh()->toArray(), $data['title']);
            $this->refreshLifecycleState($recruitment);
            $this->syncNotificationEventForEntity(
                $recruitment,
                JobRecruitmentResult::class,
                $result->id,
                $this->jobAlertEventTypeForResult((string) ($result->result_type ?? '')),
                JobAlertOptions::ACTION_PUBLISHED,
                $result->publish_status === 'Published',
                [
                    'title' => $result->title,
                    'summary' => $result->instructions ?: $result->title,
                    'occurred_at' => $result->published_at ?: $update->published_at ?: now(),
                    'metadata' => [
                        'result_type' => $result->result_type,
                        'verification_status' => $result->verification_status,
                    ],
                ],
                $user
            );

            return $result->fresh();
        });
    }

    public function deleteResult(JobRecruitment $recruitment, JobRecruitmentResult $result, User $user): void
    {
        DB::transaction(function () use ($recruitment, $result, $user): void {
            $oldValues = $result->toArray();
            $linkedUpdate = $result->recruitmentUpdate;
            $result->delete();
            $linkedUpdate?->delete();
            $this->logRevision($recruitment, $linkedUpdate, 'result', $oldValues['id'], 'result_deleted', $user, $oldValues, null, $oldValues['title'] ?? null);
            $this->refreshLifecycleState($recruitment);
        });
    }

    public function saveFromForm(array $data, User $user, ?JobRecruitment $editingRecruitment = null): JobRecruitment
    {
        return DB::transaction(function () use ($data, $user, $editingRecruitment): JobRecruitment {
            $workflowMode = (string) ($data['workflow_mode'] ?? 'new_lifecycle');
            $recruitment = $editingRecruitment;

            if (! $recruitment && $workflowMode === 'existing_lifecycle' && ! empty($data['recruitment_id'])) {
                $recruitment = JobRecruitment::query()->findOrFail($data['recruitment_id']);
            }

            if (! $recruitment) {
                $recruitment = new JobRecruitment();
                $recruitment->public_id = $this->generatePublicId();
                $recruitment->created_by = $user->id;
            }

            $publishStatus = (string) ($data['status'] ?? 'Draft');
            $verifiedBy = (string) ($data['verified_by'] ?? '');
            $verifiedAt = $data['verification_last_verified_date'] ?? null;
            $selectedType = (string) ($data['update_type'] ?? 'job_vacancy');
            $stageStatus = $this->resolveStageStatus($selectedType, $data);
            $effectiveDate = $this->resolveEffectiveDate($selectedType, $data);
            $publishMoment = $this->resolvePublishMoment($publishStatus, $data);
            $isPublic = $publishStatus === 'Published';

            $baseAttributes = [
                'title' => $data['title'],
                'slug' => $data['slug'],
                'organization_name' => $data['organization'] ?? null,
                'department_name' => $data['department'] ?? null,
                'exam_name' => $data['exam_name'] ?? $this->resolveExamName($selectedType, $data),
                'recruitment_year' => $this->resolveRecruitmentYear($data),
                'scope' => $data['scope'] ?? null,
                'country_code' => $this->resolveCountryCode($data['country'] ?? 'India'),
                'state_name' => $data['state'] ?? null,
                'district_name' => $data['district'] ?? null,
                'location_text' => $data['city_region'] ?? null,
                'category_name' => $data['job_category'] ?? null,
                'job_type_name' => $data['job_type'] ?? null,
                'employment_type' => $data['employment_type'] ?? null,
                'application_mode' => $data['application_mode'] ?? null,
                'exam_mode' => $data['exam_mode'] ?? null,
                'current_stage' => $selectedType,
                'overall_status' => $this->resolveOverallStatus($selectedType, $stageStatus, $data),
                'short_description' => $data['short_description'] ?? null,
                'content' => $data['full_content'] ?? null,
                'content_language' => $data['content_language'] ?? 'English',
                'tags' => $this->explodeTags($data['tags'] ?? null),
                'total_vacancies' => $data['total_vacancies'] ?? null,
                'qualification_summary' => $data['qualification'] ?? null,
                'minimum_age' => $data['minimum_age'] ?? null,
                'maximum_age' => $data['maximum_age'] ?? null,
                'age_as_on' => $data['age_as_on'] ?? null,
                'age_relaxation_summary' => $data['age_relaxation_rules'] ?? null,
                'application_fee_summary' => $data['application_fee_summary'] ?? null,
                'salary_summary' => $data['salary_pay_scale'] ?? null,
                'pay_level' => $data['pay_level'] ?? null,
                'selection_process_summary' => $data['selection_process_summary'] ?? null,
                'verification_status' => $data['verification_status'] ?? 'Unverified',
                'last_verified_at' => $verifiedAt ? Carbon::parse($verifiedAt) : null,
                'verified_by' => $verifiedBy !== '' ? $verifiedBy : null,
                'is_featured' => (bool) ($data['featured'] ?? false),
                'is_pinned' => (bool) ($data['pin_to_top'] ?? false),
                'is_public' => $isPublic,
                'publish_status' => $publishStatus,
                'published_at' => $publishMoment['published_at'],
                'scheduled_at' => $publishMoment['scheduled_at'],
                'archived_at' => $publishStatus === 'Archived' ? now() : null,
                'updated_by' => $user->id,
            ];

            if ($workflowMode !== 'existing_lifecycle' || $editingRecruitment) {
                $recruitment->fill($baseAttributes);
            } else {
                $recruitment->fill(Arr::where($baseAttributes, static fn ($value) => filled($value)));
            }

            if (($featuredImage = $data['featured_image'] ?? null) && method_exists($featuredImage, 'store')) {
                $recruitment->featured_image_path = $featuredImage->store('jobs/recruitments', 'public');
            }

            $recruitment->save();

            $update = $this->persistLifecycleUpdate($recruitment, $data, $selectedType, $stageStatus, $effectiveDate, $publishMoment, $user, $editingRecruitment !== null);

            $recruitment->forceFill([
                'latest_update_id' => $update->id,
                'latest_public_update_at' => $update->publish_status === 'Published'
                    ? ($update->published_at ?? now())
                    : $recruitment->latest_public_update_at,
                'updated_by' => $user->id,
            ])->save();

            $this->syncSharedCollections(
                $recruitment,
                $update,
                $data,
                $workflowMode === 'existing_lifecycle' && $editingRecruitment === null
            );
            $this->syncTypeSpecificCollections($recruitment, $update, $selectedType, $data);

            JobRecruitmentRevision::query()->create([
                'recruitment_id' => $recruitment->id,
                'recruitment_update_id' => $update->id,
                'entity_type' => 'recruitment_update',
                'entity_id' => $update->id,
                'action' => $editingRecruitment ? 'updated_recruitment' : 'created_recruitment',
                'old_values' => null,
                'new_values' => [
                    'recruitment' => $recruitment->fresh()->toArray(),
                    'update' => $update->fresh()->toArray(),
                ],
                'admin_id' => $user->id,
                'reason' => $workflowMode,
                'ip_address' => request()?->ip(),
                'user_agent' => request()?->userAgent(),
                'snapshot' => [
                    'recruitment' => $recruitment->fresh()->toArray(),
                    'update' => $update->fresh()->toArray(),
                ],
                'created_by' => $user->id,
            ]);

            $this->syncNotificationEventForEntity(
                $recruitment,
                JobRecruitmentUpdate::class,
                $update->id,
                $this->jobAlertEventTypeForUpdate($selectedType),
                $this->jobAlertEventActionForUpdate($selectedType),
                $update->publish_status === 'Published' && ! in_array($selectedType, ['admit_card', 'answer_key', 'result'], true),
                [
                    'title' => $update->title,
                    'summary' => $update->summary ?: $update->title,
                    'occurred_at' => $update->published_at ?: $update->effective_date ?: now(),
                    'metadata' => [
                        'verification_status' => $update->verification_status,
                    ],
                ],
                $user
            );

            return $recruitment->fresh([
                'latestUpdate',
                'updates',
                'dates',
                'admitCards',
                'answerKeyReleases.items',
                'results',
                'importantLinks',
                'requiredDocuments',
                'selectionStages',
                'feeRules',
                'vacancyDistributions',
                'relatedRecruitments',
                'revisions',
            ]);
        });
    }

    public function buildFormState(?JobRecruitment $recruitment = null): array
    {
        if (! $recruitment) {
            return [
                'workflowMode' => old('workflow_mode', 'new_lifecycle'),
                'selectedRecruitmentId' => old('recruitment_id'),
                'selectedType' => old('update_type', ''),
                'title' => old('title', ''),
                'shortDescription' => old('short_description', ''),
                'slug' => old('slug', ''),
                'publishStatus' => old('status', 'Draft'),
                'verificationStatus' => old('verification_status', 'Unverified'),
                'officialSourceChecked' => old('official_source_checked', false),
                'selectionStages' => old('selection_stages', [['title' => '', 'description' => '']]),
                'feeRules' => old('fee_rules', [['category' => '', 'gender' => 'All', 'amount' => '', 'currency' => 'INR', 'notes' => '']]),
                'requiredDocuments' => old('required_documents', [['name' => '', 'required' => true, 'notes' => '']]),
                'importantLinks' => old('important_links', [['label' => '', 'type' => 'Official Notification', 'url' => '', 'new_tab' => true, 'primary' => true, 'sort' => 1]]),
                'relatedUpdateIds' => old('related_update_ids', []),
                'distributions' => [
                    'state' => old('distribution_state', [['state' => '', 'vacancy_count' => '', 'notes' => '']]),
                    'district' => old('distribution_district', [['state' => '', 'district' => '', 'vacancy_count' => '', 'notes' => '']]),
                    'department' => old('distribution_department', [['department' => '', 'vacancy_count' => '', 'notes' => '']]),
                    'post' => old('distribution_post', [['post_name' => '', 'post_code' => '', 'total' => '', 'ur' => '', 'obc' => '', 'ews' => '', 'sc' => '', 'st' => '', 'pwd' => '', 'female' => '', 'ex_servicemen' => '', 'other' => '', 'notes' => '']]),
                    'category' => old('distribution_category', [['category' => '', 'vacancy_count' => '', 'notes' => '']]),
                    'gender' => old('distribution_gender', [['gender' => '', 'vacancy_count' => '', 'notes' => '']]),
                    'zone' => old('distribution_zone', [['zone' => '', 'vacancy_count' => '', 'notes' => '']]),
                ],
                'dirty' => false,
                'saved' => session('jobs_admin_update_saved', false),
            ];
        }

        $latestUpdate = $recruitment->latestUpdate;

        return [
            'workflowMode' => old('workflow_mode', 'existing_lifecycle'),
            'selectedRecruitmentId' => old('recruitment_id', $recruitment->id),
            'selectedType' => old('update_type', $latestUpdate?->type ?? $recruitment->current_stage ?? ''),
            'title' => old('title', $recruitment->title),
            'shortDescription' => old('short_description', $recruitment->short_description ?? $latestUpdate?->summary ?? ''),
            'slug' => old('slug', $recruitment->slug),
            'publishStatus' => old('status', $recruitment->publish_status ?? 'Draft'),
            'verificationStatus' => old('verification_status', $recruitment->verification_status ?? 'Unverified'),
            'officialSourceChecked' => old('official_source_checked', filled($latestUpdate?->official_source_url)),
            'selectionStages' => old('selection_stages', $recruitment->selectionStages->map(fn (JobRecruitmentSelectionStage $stage) => [
                'title' => $stage->title,
                'description' => $stage->description,
            ])->values()->all() ?: [['title' => '', 'description' => '']]),
            'feeRules' => old('fee_rules', $recruitment->feeRules->map(fn (JobRecruitmentFeeRule $rule) => [
                'category' => $rule->category,
                'gender' => $rule->gender,
                'amount' => $rule->amount,
                'currency' => $rule->currency,
                'notes' => $rule->notes,
            ])->values()->all() ?: [['category' => '', 'gender' => 'All', 'amount' => '', 'currency' => 'INR', 'notes' => '']]),
            'requiredDocuments' => old('required_documents', $recruitment->requiredDocuments->map(fn (JobRecruitmentRequiredDocument $document) => [
                'name' => $document->name,
                'required' => $document->is_required,
                'notes' => $document->notes,
            ])->values()->all() ?: [['name' => '', 'required' => true, 'notes' => '']]),
            'importantLinks' => old('important_links', $recruitment->importantLinks->map(fn (JobRecruitmentImportantLink $link) => [
                'label' => $link->label,
                'type' => $link->type,
                'url' => $link->url,
                'new_tab' => $link->open_in_new_tab,
                'primary' => $link->is_primary,
                'sort' => $link->sort_order,
            ])->values()->all() ?: [['label' => '', 'type' => 'Official Notification', 'url' => '', 'new_tab' => true, 'primary' => true, 'sort' => 1]]),
            'relatedUpdateIds' => old('related_update_ids', $recruitment->relatedRecruitments->pluck('id')->all()),
            'distributions' => [
                'state' => old('distribution_state', $this->distributionRows($recruitment, 'state')),
                'district' => old('distribution_district', $this->distributionRows($recruitment, 'district')),
                'department' => old('distribution_department', $this->distributionRows($recruitment, 'department')),
                'post' => old('distribution_post', $this->distributionRows($recruitment, 'post')),
                'category' => old('distribution_category', $this->distributionRows($recruitment, 'category')),
                'gender' => old('distribution_gender', $this->distributionRows($recruitment, 'gender')),
                'zone' => old('distribution_zone', $this->distributionRows($recruitment, 'zone')),
            ],
            'dirty' => false,
            'saved' => session('jobs_admin_update_saved', false),
        ];
    }

    public function timeline(JobRecruitment $recruitment): array
    {
        $stageMap = [
            'job_vacancy' => 'Vacancy',
            'application_update' => 'Applications',
            'application_extended' => 'Applications',
            'correction_window' => 'Correction',
            'exam_date' => 'Exam Date',
            'exam_completed' => 'Exam Completed',
            'admit_card' => 'Admit Card',
            'answer_key' => 'Answer Key',
            'revised_answer_key' => 'Answer Key',
            'final_answer_key' => 'Answer Key',
            'result' => 'Result',
            'cutoff' => 'Cut-off / Merit List',
            'merit_list' => 'Cut-off / Merit List',
            'final_selection' => 'Final Selection',
        ];

        $orderedStages = ['Vacancy', 'Applications', 'Correction', 'Exam Date', 'Admit Card', 'Exam Completed', 'Answer Key', 'Result', 'Cut-off / Merit List', 'Final Selection'];
        $completed = collect($recruitment->updates)->map(fn (JobRecruitmentUpdate $update) => $stageMap[$update->type] ?? null)->filter()->unique()->values();
        $current = $stageMap[$recruitment->current_stage] ?? null;

        return collect($orderedStages)->map(function (string $label) use ($completed, $current, $recruitment): array {
            $matchedUpdate = $recruitment->updates
                ->first(fn (JobRecruitmentUpdate $update) => $this->timelineLabelForType($update->type) === $label);

            $status = $completed->contains($label) ? 'Completed' : 'Not Added';
            if ($current === $label) {
                $status = 'Current';
            }

            return [
                'label' => $label,
                'status' => $status,
                'date' => optional($matchedUpdate?->effective_date)->format('d M Y'),
                'publish_status' => $matchedUpdate?->publish_status,
                'verification_status' => $matchedUpdate?->verification_status,
                'edit_url' => route('jobs.admin.edit', $recruitment),
            ];
        })->all();
    }

    public function fieldDefaults(?JobRecruitment $recruitment = null): array
    {
        if (! $recruitment) {
            return [];
        }

        $latestUpdate = $recruitment->latestUpdate;
        $payload = $latestUpdate?->payload ?? [];
        $latestResult = $recruitment->results->sortByDesc('release_date')->first();
        $latestAdmit = $recruitment->admitCards->sortByDesc('release_date')->first();
        $latestAnswerRelease = $recruitment->answerKeyReleases->sortByDesc('release_date')->first();
        $latestAnswerItem = $latestAnswerRelease?->items?->sortByDesc('exam_date')?->first();
        $dateMap = $recruitment->dates->keyBy('event_type');

        return [
            'title' => $recruitment->title,
            'slug' => $recruitment->slug,
            'organization' => $recruitment->organization_name,
            'department' => $recruitment->department_name,
            'exam_name' => $recruitment->exam_name,
            'recruitment_year' => $recruitment->recruitment_year,
            'internal_reference_id' => data_get($payload, 'internal_reference_id'),
            'short_description' => $recruitment->short_description,
            'content_language' => $recruitment->content_language,
            'tags' => implode(', ', $recruitment->tags ?? []),
            'full_content' => $recruitment->content,
            'scope' => $recruitment->scope,
            'country' => $this->countryLabel($recruitment->country_code),
            'state' => $recruitment->state_name,
            'district' => $recruitment->district_name,
            'city_region' => $recruitment->location_text,
            'job_category' => $recruitment->category_name,
            'job_type' => $recruitment->job_type_name,
            'employment_type' => $recruitment->employment_type,
            'application_mode' => $recruitment->application_mode,
            'exam_mode' => $recruitment->exam_mode,
            'total_vacancies' => $recruitment->total_vacancies,
            'qualification' => $recruitment->qualification_summary,
            'minimum_age' => $recruitment->minimum_age,
            'maximum_age' => $recruitment->maximum_age,
            'age_as_on' => $recruitment->age_as_on,
            'application_start_date' => optional(data_get($dateMap, 'Application Start.start_at'))->toDateString(),
            'application_last_date' => optional(data_get($dateMap, 'Application Last Date.start_at'))->toDateString(),
            'fee_last_date' => optional(data_get($dateMap, 'Fee Last Date.start_at'))->toDateString(),
            'primary_important_date' => optional($latestUpdate?->effective_date)->toDateString(),
            'correction_start_date' => optional(data_get($dateMap, 'Correction Start.start_at'))->toDateString(),
            'correction_last_date' => optional(data_get($dateMap, 'Correction End.start_at'))->toDateString(),
            'tentative_exam_date' => optional(data_get($dateMap, 'Exam Date.start_at'))->toDateString(),
            'admit_card_date' => optional(data_get($dateMap, 'Admit Card Release.start_at'))->toDateString(),
            'salary_pay_scale' => $recruitment->salary_summary,
            'pay_level' => $recruitment->pay_level,
            'application_fee_summary' => $recruitment->application_fee_summary,
            'age_relaxation_rules' => $recruitment->age_relaxation_summary,
            'selection_process_summary' => $recruitment->selection_process_summary,
            'status' => $recruitment->publish_status,
            'publish_date' => optional($recruitment->published_at ?? $recruitment->scheduled_at)->toDateString(),
            'publish_time' => optional($recruitment->published_at ?? $recruitment->scheduled_at)->format('H:i'),
            'archive_date' => optional($recruitment->archived_at)->toDateString(),
            'featured' => $recruitment->is_featured,
            'pin_to_top' => $recruitment->is_pinned,
            'send_notification' => data_get($payload, 'send_notification', true),
            'include_in_sitemap' => data_get($payload, 'include_in_sitemap', true),
            'verification_status' => $recruitment->verification_status,
            'official_source_checked' => filled($latestUpdate?->official_source_url),
            'official_source_url' => $latestUpdate?->official_source_url,
            'verification_last_verified_date' => optional($recruitment->last_verified_at)->toDateString(),
            'verified_by' => $recruitment->verified_by,
            'source_notes' => data_get($payload, 'source_notes'),
            'result_exam_name' => $latestResult?->stage_name,
            'result_title' => $latestResult?->title,
            'result_date' => optional($latestResult?->release_date)->toDateString(),
            'result_status' => $latestResult?->next_stage,
            'result_type' => $latestResult?->result_type,
            'qualified_candidates_count' => $latestResult?->qualified_candidates_count,
            'result_url' => $latestResult?->result_url,
            'scorecard_url' => $latestResult?->scorecard_url,
            'cutoff_url' => $latestResult?->cutoff_url,
            'merit_list_url' => $latestResult?->merit_list_url,
            'waiting_list_url' => $latestResult?->waiting_list_url,
            'result_next_stage_date' => optional($latestResult?->next_stage_date)->toDateString(),
            'result_instructions' => $latestResult?->instructions,
            'admit_exam_name' => $latestAdmit?->stage_name,
            'admit_title' => $latestAdmit?->title,
            'admit_status' => $latestAdmit?->publish_status,
            'admit_release_date' => optional($latestAdmit?->release_date)->toDateString(),
            'admit_exam_date' => optional($latestAdmit?->exam_date)->toDateString(),
            'admit_reporting_time' => optional($latestAdmit?->reporting_time)->format('H:i'),
            'admit_gate_closing_time' => optional($latestAdmit?->gate_closing_time)->format('H:i'),
            'admit_exam_duration' => $latestAdmit?->exam_duration,
            'admit_exam_city_link' => $latestAdmit?->exam_city_url,
            'admit_download_url' => $latestAdmit?->admit_card_url,
            'admit_login_requirements' => $latestAdmit?->login_requirements,
            'admit_helpline_details' => $latestAdmit?->helpline_details,
            'admit_required_documents' => $latestAdmit?->required_documents,
            'admit_exam_day_instructions' => $latestAdmit?->exam_day_instructions,
            'answer_exam_name' => $recruitment->exam_name,
            'answer_title' => $latestAnswerRelease?->release_title,
            'answer_key_type' => $latestAnswerRelease?->release_type,
            'answer_release_date' => optional($latestAnswerRelease?->release_date)->toDateString(),
            'answer_key_url' => $latestAnswerRelease?->general_answer_key_url,
            'response_sheet_url' => $latestAnswerRelease?->response_sheet_url,
            'objection_allowed' => $latestAnswerRelease?->objection_allowed,
            'objection_start_date' => optional($latestAnswerRelease?->objection_start_at)->toDateString(),
            'objection_last_date' => optional($latestAnswerRelease?->objection_end_at)->toDateString(),
            'objection_fee' => $latestAnswerRelease?->objection_fee,
            'objection_url' => $latestAnswerRelease?->general_objection_url,
            'final_answer_key_date' => optional(data_get($dateMap, 'Final Answer Key.start_at'))->toDateString(),
            'final_answer_key_url' => $latestAnswerItem?->answer_key_url,
            'question_paper_url' => $latestAnswerItem?->question_paper_url,
            'version_shift_details' => $latestAnswerItem?->notes,
            'answer_key_instructions' => $latestAnswerRelease?->instructions,
            'meta_title' => data_get($payload, 'meta_title'),
            'canonical_url' => data_get($payload, 'canonical_url'),
            'meta_description' => data_get($payload, 'meta_description'),
            'focus_keyword' => data_get($payload, 'focus_keyword'),
            'secondary_keywords' => data_get($payload, 'secondary_keywords'),
            'robots_index' => data_get($payload, 'robots_index', 'index'),
            'robots_follow' => data_get($payload, 'robots_follow', 'follow'),
            'og_title' => data_get($payload, 'og_title'),
            'og_description' => data_get($payload, 'og_description'),
        ];
    }

    private function persistLifecycleUpdate(
        JobRecruitment $recruitment,
        array $data,
        string $selectedType,
        ?string $stageStatus,
        ?Carbon $effectiveDate,
        array $publishMoment,
        User $user,
        bool $isEdit
    ): JobRecruitmentUpdate {
        $update = $isEdit && $recruitment->latestUpdate
            ? $recruitment->latestUpdate
            : new JobRecruitmentUpdate([
                'recruitment_id' => $recruitment->id,
                'public_id' => $this->generateEntityPublicId(JobRecruitmentUpdate::class, 'UPD'),
                'created_by' => $user->id,
            ]);

        if (! $update->public_id) {
            $update->public_id = $this->generateEntityPublicId(JobRecruitmentUpdate::class, 'UPD');
        }

        $update->fill([
            'type' => $selectedType,
            'title' => $this->resolveUpdateTitle($selectedType, $data),
            'summary' => $data['short_description'] ?? null,
            'content' => $data['full_content'] ?? null,
            'effective_date' => $effectiveDate,
            'effective_end_date' => null,
            'stage_status' => $stageStatus,
            'verification_status' => $data['verification_status'] ?? 'Unverified',
            'official_source_url' => $data['official_source_url'] ?? null,
            'is_public' => $publishMoment['publish_status'] === 'Published',
            'publish_status' => $publishMoment['publish_status'],
            'published_at' => $publishMoment['published_at'],
            'scheduled_at' => $publishMoment['scheduled_at'],
            'sort_order' => $isEdit ? ($update->sort_order ?: 1) : ((int) $recruitment->updates()->withTrashed()->count() + 1),
            'payload' => [
                'workflow_mode' => $data['workflow_mode'] ?? 'new_lifecycle',
                'internal_reference_id' => $data['internal_reference_id'] ?? null,
                'source_notes' => $data['source_notes'] ?? null,
                'meta_title' => $data['meta_title'] ?? null,
                'meta_description' => $data['meta_description'] ?? null,
                'canonical_url' => $data['canonical_url'] ?? null,
                'focus_keyword' => $data['focus_keyword'] ?? null,
                'secondary_keywords' => $data['secondary_keywords'] ?? null,
                'og_title' => $data['og_title'] ?? null,
                'og_description' => $data['og_description'] ?? null,
                'send_notification' => (bool) ($data['send_notification'] ?? false),
                'include_in_sitemap' => (bool) ($data['include_in_sitemap'] ?? false),
            ],
            'updated_by' => $user->id,
        ]);

        $update->save();

        return $update;
    }

    private function syncSharedCollections(JobRecruitment $recruitment, JobRecruitmentUpdate $update, array $data, bool $preserveParentCollections = false): void
    {
        $this->syncImportantDates($recruitment, $update, $data, $preserveParentCollections);

        if ($preserveParentCollections) {
            $recruitment->importantLinks()->where('recruitment_update_id', $update->id)->delete();
            collect($data['important_links'] ?? [])
                ->filter(fn (array $row) => filled($row['label'] ?? null) || filled($row['url'] ?? null))
                ->unique(fn (array $row) => trim((string) ($row['url'] ?? '')))
                ->values()
                ->each(fn (array $row, int $index) => JobRecruitmentImportantLink::query()->create([
                    'recruitment_id' => $recruitment->id,
                    'recruitment_update_id' => $update->id,
                    'label' => $row['label'] ?? 'Link '.($index + 1),
                    'type' => $row['type'] ?? 'Official Notification',
                    'url' => $row['url'] ?? '#',
                    'open_in_new_tab' => filter_var($row['new_tab'] ?? true, FILTER_VALIDATE_BOOL, FILTER_NULL_ON_FAILURE) ?? true,
                    'is_primary' => filter_var($row['primary'] ?? false, FILTER_VALIDATE_BOOL, FILTER_NULL_ON_FAILURE) ?? false,
                    'is_public' => true,
                    'sort_order' => (int) ($row['sort'] ?? ($index + 1)),
                    'created_by' => $update->created_by,
                    'updated_by' => $update->updated_by,
                ]));

            return;
        }

        $recruitment->selectionStages()->delete();
        collect($data['selection_stages'] ?? [])
            ->filter(fn (array $row) => filled($row['title'] ?? null) || filled($row['description'] ?? null))
            ->values()
            ->each(fn (array $row, int $index) => JobRecruitmentSelectionStage::query()->create([
                'recruitment_id' => $recruitment->id,
                'title' => $row['title'] ?? 'Stage '.($index + 1),
                'description' => $row['description'] ?? null,
                'stage_order' => $index + 1,
                'is_public' => true,
                'sort_order' => $index + 1,
                'created_by' => $update->created_by,
                'updated_by' => $update->updated_by,
            ]));

        $recruitment->feeRules()->delete();
        collect($data['fee_rules'] ?? [])
            ->filter(fn (array $row) => filled($row['category'] ?? null) || filled($row['amount'] ?? null) || filled($row['notes'] ?? null))
            ->values()
            ->each(fn (array $row, int $index) => JobRecruitmentFeeRule::query()->create([
                'recruitment_id' => $recruitment->id,
                'category' => $row['category'] ?? null,
                'gender' => $row['gender'] ?? 'All',
                'amount' => $row['amount'] ?? null,
                'currency' => $row['currency'] ?? 'INR',
                'is_exempted' => (bool) ($row['exempted'] ?? false),
                'notes' => $row['notes'] ?? null,
                'sort_order' => $index + 1,
                'created_by' => $update->created_by,
                'updated_by' => $update->updated_by,
            ]));

        $recruitment->requiredDocuments()->delete();
        collect($data['required_documents'] ?? [])
            ->filter(fn (array $row) => filled($row['name'] ?? null) || filled($row['notes'] ?? null))
            ->values()
            ->each(fn (array $row, int $index) => JobRecruitmentRequiredDocument::query()->create([
                'recruitment_id' => $recruitment->id,
                'recruitment_update_id' => $update->id,
                'name' => $row['name'] ?? 'Document '.($index + 1),
                'is_required' => (bool) ($row['required'] ?? true),
                'notes' => $row['notes'] ?? null,
                'sort_order' => $index + 1,
                'created_by' => $update->created_by,
                'updated_by' => $update->updated_by,
            ]));

        $recruitment->importantLinks()->delete();
        collect($data['important_links'] ?? [])
            ->filter(fn (array $row) => filled($row['label'] ?? null) || filled($row['url'] ?? null))
            ->unique(fn (array $row) => trim((string) ($row['url'] ?? '')))
            ->values()
            ->each(fn (array $row, int $index) => JobRecruitmentImportantLink::query()->create([
                'recruitment_id' => $recruitment->id,
                'recruitment_update_id' => $update->id,
                'label' => $row['label'] ?? 'Link '.($index + 1),
                'type' => $row['type'] ?? 'Official Notification',
                'url' => $row['url'] ?? '#',
                'open_in_new_tab' => filter_var($row['new_tab'] ?? true, FILTER_VALIDATE_BOOL, FILTER_NULL_ON_FAILURE) ?? true,
                'is_primary' => filter_var($row['primary'] ?? false, FILTER_VALIDATE_BOOL, FILTER_NULL_ON_FAILURE) ?? false,
                'is_public' => true,
                'sort_order' => (int) ($row['sort'] ?? ($index + 1)),
                'created_by' => $update->created_by,
                'updated_by' => $update->updated_by,
            ]));

        $recruitment->vacancyDistributions()->delete();
        foreach (['state', 'district', 'department', 'post', 'category', 'gender', 'zone'] as $distributionType) {
            collect($data['distribution_'.$distributionType] ?? [])
                ->filter(fn (array $row) => collect($row)->filter(fn ($value) => filled($value))->isNotEmpty())
                ->values()
                ->each(function (array $row, int $index) use ($distributionType, $recruitment): void {
                    JobRecruitmentVacancyDistribution::query()->create([
                        'recruitment_id' => $recruitment->id,
                        'distribution_type' => $distributionType,
                        'state_name' => $row['state'] ?? null,
                        'district_name' => $row['district'] ?? null,
                        'department_name' => $row['department'] ?? null,
                        'post_name' => $row['post_name'] ?? null,
                        'post_code' => $row['post_code'] ?? null,
                        'category_name' => $row['category'] ?? null,
                        'gender' => $row['gender'] ?? null,
                        'zone_name' => $row['zone'] ?? null,
                        'region_name' => $row['region'] ?? ($row['state'] ?? null),
                        'vacancy_count' => $this->toInt($row['vacancy_count'] ?? null),
                        'total' => $this->toInt($row['total'] ?? null),
                        'ur' => $this->toInt($row['ur'] ?? null),
                        'obc' => $this->toInt($row['obc'] ?? null),
                        'ews' => $this->toInt($row['ews'] ?? null),
                        'sc' => $this->toInt($row['sc'] ?? null),
                        'st' => $this->toInt($row['st'] ?? null),
                        'pwd' => $this->toInt($row['pwd'] ?? null),
                        'female' => $this->toInt($row['female'] ?? null),
                        'ex_servicemen' => $this->toInt($row['ex_servicemen'] ?? null),
                        'other' => $this->toInt($row['other'] ?? null),
                        'notes' => $row['notes'] ?? null,
                        'sort_order' => $index + 1,
                        'created_by' => $update->created_by,
                        'updated_by' => $update->updated_by,
                    ]);
                });
        }

        $recruitment->relatedRecruitments()->sync(
            collect($data['related_update_ids'] ?? [])
                ->filter(fn ($id) => (int) $id !== (int) $recruitment->id)
                ->mapWithKeys(fn ($id, int $index) => [(int) $id => ['sort_order' => $index + 1]])
                ->all()
        );
    }

    private function syncTypeSpecificCollections(JobRecruitment $recruitment, JobRecruitmentUpdate $update, string $selectedType, array $data): void
    {
        if ($selectedType === 'admit_card') {
            $existingAdmitCard = $recruitment->admitCards()->where('recruitment_update_id', $update->id)->first();

            $this->upsertAdmitCard($recruitment, [
                'title' => $data['admit_title'] ?? $update->title,
                'stage_name' => $data['admit_exam_name'] ?? $recruitment->exam_name,
                'release_date' => $data['admit_release_date'] ?? null,
                'exam_date' => $data['admit_exam_date'] ?? null,
                'shift_name' => $data['admit_shift_name'] ?? null,
                'reporting_time' => $data['admit_reporting_time'] ?? null,
                'gate_closing_time' => $data['admit_gate_closing_time'] ?? null,
                'exam_duration' => $data['admit_exam_duration'] ?? null,
                'region' => $data['city_region'] ?? null,
                'state_name' => $data['state'] ?? null,
                'district_name' => $data['district'] ?? null,
                'admit_card_url' => $data['admit_download_url'] ?? null,
                'exam_city_url' => $data['admit_exam_city_link'] ?? null,
                'login_requirements' => $data['admit_login_requirements'] ?? null,
                'required_documents' => $data['admit_required_documents'] ?? null,
                'exam_day_instructions' => $data['admit_exam_day_instructions'] ?? null,
                'helpline_details' => $data['admit_helpline_details'] ?? null,
                'official_source_url' => $data['official_source_url'] ?? null,
                'verification_status' => $data['verification_status'] ?? 'Unverified',
                'publish_status' => $data['status'] ?? 'Draft',
                'is_public' => ($data['status'] ?? 'Draft') === 'Published',
                'published_at' => $update->published_at?->toDateString(),
                'sort_order' => 1,
            ], $this->resolveLifecycleUser($update->created_by, $update->updated_by), $existingAdmitCard, $update);
        }

        if ($selectedType === 'answer_key') {
            $existingRelease = $recruitment->answerKeyReleases()->where('recruitment_update_id', $update->id)->first();
            $itemLanguage = $recruitment->content_language ?? 'English';
            $shiftDetails = filled($data['version_shift_details'] ?? null)
                ? Str::limit((string) $data['version_shift_details'], 110, '')
                : null;

            $this->upsertAnswerKeyRelease($recruitment, [
                'release_type' => $data['answer_key_type'] ?? 'Provisional',
                'release_title' => $data['answer_title'] ?? $update->title,
                'release_date' => $data['answer_release_date'] ?? null,
                'official_notice_url' => $data['official_source_url'] ?? null,
                'general_answer_key_url' => $data['answer_key_url'] ?? null,
                'response_sheet_url' => $data['response_sheet_url'] ?? null,
                'objection_allowed' => (bool) ($data['objection_allowed'] ?? false),
                'objection_start_at' => $data['objection_start_date'] ?? null,
                'objection_end_at' => $data['objection_last_date'] ?? null,
                'objection_fee' => $data['objection_fee'] ?? null,
                'general_objection_url' => $data['objection_url'] ?? null,
                'instructions' => $data['answer_key_instructions'] ?? null,
                'verification_status' => $data['verification_status'] ?? 'Unverified',
                'publish_status' => $data['status'] ?? 'Draft',
                'is_public' => ($data['status'] ?? 'Draft') === 'Published',
                'published_at' => $update->published_at?->toDateString(),
                'sort_order' => 1,
                'items' => [[
                    'exam_date' => $data['final_answer_key_date'] ?? $data['answer_release_date'] ?? null,
                    'shift_name' => $shiftDetails,
                    'paper_name' => $recruitment->exam_name,
                    'language' => $itemLanguage,
                    'answer_key_url' => $data['answer_key_url'] ?? null,
                    'response_sheet_url' => $data['response_sheet_url'] ?? null,
                    'question_paper_url' => $data['question_paper_url'] ?? null,
                    'objection_url' => $data['objection_url'] ?? null,
                    'notes' => $data['version_shift_details'] ?? null,
                    'is_published' => ($data['status'] ?? 'Draft') === 'Published',
                    'sort_order' => 1,
                ]],
            ], $this->resolveLifecycleUser($update->created_by, $update->updated_by), $existingRelease, $update);
        }

        if ($selectedType === 'result') {
            $existingResult = $recruitment->results()->where('recruitment_update_id', $update->id)->first();

            $this->upsertResult($recruitment, [
                'result_type' => $data['result_type'] ?? 'Written Result',
                'title' => $data['result_title'] ?? $update->title,
                'stage_name' => $data['result_exam_name'] ?? $recruitment->exam_name,
                'release_date' => $data['result_date'] ?? null,
                'result_url' => $data['result_url'] ?? null,
                'scorecard_url' => $data['scorecard_url'] ?? null,
                'cutoff_url' => $data['cutoff_url'] ?? null,
                'merit_list_url' => $data['merit_list_url'] ?? null,
                'waiting_list_url' => $data['waiting_list_url'] ?? null,
                'qualified_candidates_count' => $data['qualified_candidates_count'] ?? null,
                'next_stage' => $data['result_status'] ?? null,
                'next_stage_date' => $data['result_next_stage_date'] ?? null,
                'instructions' => $data['result_instructions'] ?? null,
                'official_source_url' => $data['official_source_url'] ?? null,
                'verification_status' => $data['verification_status'] ?? 'Unverified',
                'publish_status' => $data['status'] ?? 'Draft',
                'is_public' => ($data['status'] ?? 'Draft') === 'Published',
                'published_at' => $update->published_at?->toDateString(),
                'sort_order' => 1,
            ], $this->resolveLifecycleUser($update->created_by, $update->updated_by), $existingResult, $update);
        }
    }

    private function syncImportantDates(JobRecruitment $recruitment, JobRecruitmentUpdate $update, array $data, bool $preserveParentCollections = false): void
    {
        if ($preserveParentCollections) {
            $recruitment->dates()->where('recruitment_update_id', $update->id)->delete();
        } else {
            $recruitment->dates()->delete();
        }

        collect([
            ['event_type' => 'Notification Date', 'date' => $data['publish_date'] ?? null],
            ['event_type' => 'Application Start', 'date' => $data['application_start_date'] ?? null],
            ['event_type' => 'Application Last Date', 'date' => $data['application_last_date'] ?? null],
            ['event_type' => 'Fee Last Date', 'date' => $data['fee_last_date'] ?? null],
            ['event_type' => 'Correction Start', 'date' => $data['correction_start_date'] ?? null],
            ['event_type' => 'Correction End', 'date' => $data['correction_last_date'] ?? null],
            ['event_type' => 'Admit Card Release', 'date' => $data['admit_release_date'] ?? $data['admit_card_date'] ?? null],
            ['event_type' => 'Exam Date', 'date' => $data['tentative_exam_date'] ?? $data['admit_exam_date'] ?? null],
            ['event_type' => 'Answer Key Release', 'date' => $data['answer_release_date'] ?? null],
            ['event_type' => 'Objection Start', 'date' => $data['objection_start_date'] ?? null],
            ['event_type' => 'Objection End', 'date' => $data['objection_last_date'] ?? null],
            ['event_type' => 'Final Answer Key', 'date' => $data['final_answer_key_date'] ?? null],
            ['event_type' => 'Result Date', 'date' => $data['result_date'] ?? null],
        ])->filter(fn (array $row) => filled($row['date']))
            ->values()
            ->each(fn (array $row, int $index) => JobRecruitmentDate::query()->create([
                'recruitment_id' => $recruitment->id,
                'recruitment_update_id' => $update->id,
                'event_type' => $row['event_type'],
                'custom_label' => null,
                'start_at' => Carbon::parse($row['date']),
                'end_at' => null,
                'date_status' => 'confirmed',
                'is_tentative' => false,
                'is_public' => true,
                'official_link' => $data['official_source_url'] ?? null,
                'notes' => null,
                'sort_order' => $index + 1,
                'created_by' => $update->created_by,
                'updated_by' => $update->updated_by,
            ]));
    }

    private function distributionRows(JobRecruitment $recruitment, string $distributionType): array
    {
        $rows = $recruitment->vacancyDistributions
            ->where('distribution_type', $distributionType)
            ->values()
            ->map(fn (JobRecruitmentVacancyDistribution $row) => [
                'state' => $row->state_name,
                'district' => $row->district_name,
                'department' => $row->department_name,
                'post_name' => $row->post_name,
                'post_code' => $row->post_code,
                'category' => $row->category_name,
                'gender' => $row->gender,
                'zone' => $row->zone_name,
                'vacancy_count' => $row->vacancy_count,
                'total' => $row->total,
                'ur' => $row->ur,
                'obc' => $row->obc,
                'ews' => $row->ews,
                'sc' => $row->sc,
                'st' => $row->st,
                'pwd' => $row->pwd,
                'female' => $row->female,
                'ex_servicemen' => $row->ex_servicemen,
                'other' => $row->other,
                'notes' => $row->notes,
            ])
            ->all();

        if ($rows !== []) {
            return $rows;
        }

        return $distributionType === 'post'
            ? [['post_name' => '', 'post_code' => '', 'total' => '', 'ur' => '', 'obc' => '', 'ews' => '', 'sc' => '', 'st' => '', 'pwd' => '', 'female' => '', 'ex_servicemen' => '', 'other' => '', 'notes' => '']]
            : [[$distributionType === 'state' ? 'state' : ($distributionType === 'district' ? 'district' : ($distributionType === 'department' ? 'department' : ($distributionType === 'category' ? 'category' : ($distributionType === 'gender' ? 'gender' : 'zone')))) => '', 'vacancy_count' => '', 'notes' => '']];
    }

    private function resolveUpdateTitle(string $selectedType, array $data): string
    {
        return match ($selectedType) {
            'result' => $data['result_title'] ?? $data['title'],
            'admit_card' => $data['admit_title'] ?? $data['title'],
            'answer_key' => $data['answer_title'] ?? $data['title'],
            default => $data['title'],
        };
    }

    private function resolveExamName(string $selectedType, array $data): ?string
    {
        return match ($selectedType) {
            'result' => $data['result_exam_name'] ?? null,
            'admit_card' => $data['admit_exam_name'] ?? null,
            'answer_key' => $data['answer_exam_name'] ?? null,
            default => $data['exam_name'] ?? null,
        };
    }

    private function resolveStageStatus(string $selectedType, array $data): ?string
    {
        return match ($selectedType) {
            'result' => $data['result_status'] ?? 'Released',
            'admit_card' => $data['admit_status'] ?? 'Upcoming',
            'answer_key' => $data['answer_key_type'] ?? 'Provisional',
            default => $data['status'] ?? null,
        };
    }

    private function resolveEffectiveDate(string $selectedType, array $data): ?Carbon
    {
        $date = match ($selectedType) {
            'result' => $data['result_date'] ?? null,
            'admit_card' => $data['admit_release_date'] ?? $data['admit_exam_date'] ?? null,
            'answer_key' => $data['answer_release_date'] ?? null,
            default => $data['primary_important_date'] ?? $data['application_start_date'] ?? $data['publish_date'] ?? null,
        };

        return $date ? Carbon::parse($date) : null;
    }

    private function resolveOverallStatus(string $selectedType, ?string $stageStatus, array $data): string
    {
        return match ($selectedType) {
            'job_vacancy' => filled($data['application_last_date'] ?? null) ? 'Applications Open' : 'Announced',
            'admit_card' => 'Admit Card Released',
            'answer_key' => 'Answer Key Released',
            'result' => 'Result Released',
            'final_selection' => 'Final Selection Completed',
            'cancelled' => 'Cancelled',
            default => Str::headline(str_replace('_', ' ', (string) ($stageStatus ?: $selectedType))),
        };
    }

    private function resolveRecruitmentYear(array $data): ?int
    {
        if (filled($data['recruitment_year'] ?? null)) {
            return (int) $data['recruitment_year'];
        }

        if (filled($data['title'] ?? null) && preg_match('/(20\d{2})/', (string) $data['title'], $matches) === 1) {
            return (int) $matches[1];
        }

        return null;
    }

    private function resolveCountryCode(string $country): string
    {
        return strtoupper(match (strtolower(trim($country))) {
            'india' => 'IN',
            default => Str::upper(Str::substr($country, 0, 3)),
        });
    }

    private function resolvePublishMoment(string $publishStatus, array $data): array
    {
        $publishDate = $data['publish_date'] ?? null;
        $publishTime = $data['publish_time'] ?? '12:00';

        if ($publishStatus === 'Published') {
            return [
                'publish_status' => $publishStatus,
                'published_at' => $publishDate ? Carbon::parse(trim($publishDate.' '.$publishTime)) : now(),
                'scheduled_at' => null,
            ];
        }

        if ($publishStatus === 'Scheduled' && $publishDate) {
            return [
                'publish_status' => $publishStatus,
                'published_at' => null,
                'scheduled_at' => Carbon::parse(trim($publishDate.' '.$publishTime)),
            ];
        }

        return [
            'publish_status' => $publishStatus,
            'published_at' => null,
            'scheduled_at' => null,
        ];
    }

    private function explodeTags(null|string|array $value): array
    {
        if (is_array($value)) {
            return array_values(array_filter(array_map('trim', $value)));
        }

        return collect(explode(',', (string) $value))
            ->map(fn (string $tag) => trim($tag))
            ->filter()
            ->values()
            ->all();
    }

    private function toInt(mixed $value): ?int
    {
        if ($value === null || $value === '') {
            return null;
        }

        return (int) preg_replace('/[^\d]/', '', (string) $value);
    }

    private function generatePublicId(): string
    {
        do {
            $publicId = 'REC-'.Str::upper(Str::random(8));
        } while (JobRecruitment::query()->where('public_id', $publicId)->exists());

        return $publicId;
    }

    private function generateEntityPublicId(string $modelClass, string $prefix): string
    {
        do {
            $publicId = $prefix.'-'.Str::upper(Str::random(8));
        } while ($modelClass::query()->where('public_id', $publicId)->exists());

        return $publicId;
    }

    private function timelineLabelForType(string $type): string
    {
        return match ($type) {
            'job_vacancy' => 'Vacancy',
            'application_update', 'application_extended' => 'Applications',
            'correction_window' => 'Correction',
            'exam_date' => 'Exam Date',
            'admit_card' => 'Admit Card',
            'exam_completed' => 'Exam Completed',
            'answer_key', 'revised_answer_key', 'final_answer_key' => 'Answer Key',
            'result' => 'Result',
            'cutoff', 'merit_list' => 'Cut-off / Merit List',
            'final_selection' => 'Final Selection',
            default => Str::headline(str_replace('_', ' ', $type)),
        };
    }

    private function countryLabel(?string $countryCode): string
    {
        return match (strtoupper((string) $countryCode)) {
            'IN' => 'India',
            default => (string) $countryCode,
        };
    }

    private function upsertLifecycleUpdateForEntity(
        JobRecruitment $recruitment,
        string $type,
        array $attributes,
        User $user,
        ?JobRecruitmentUpdate $existingUpdate = null
    ): JobRecruitmentUpdate {
        $update = $existingUpdate ?? new JobRecruitmentUpdate([
            'recruitment_id' => $recruitment->id,
            'public_id' => $this->generateEntityPublicId(JobRecruitmentUpdate::class, 'UPD'),
            'created_by' => $user->id,
        ]);

        if (! $update->public_id) {
            $update->public_id = $this->generateEntityPublicId(JobRecruitmentUpdate::class, 'UPD');
        }

        $publishedAt = filled($attributes['published_at'] ?? null)
            ? Carbon::parse((string) $attributes['published_at'])
            : (($attributes['publish_status'] ?? 'Draft') === 'Published' ? now() : null);

        $update->fill([
            'recruitment_id' => $recruitment->id,
            'type' => $type,
            'title' => $attributes['title'],
            'summary' => $attributes['summary'] ?? null,
            'content' => $attributes['content'] ?? null,
            'effective_date' => filled($attributes['effective_date'] ?? null) ? Carbon::parse((string) $attributes['effective_date']) : null,
            'effective_end_date' => filled($attributes['effective_end_date'] ?? null) ? Carbon::parse((string) $attributes['effective_end_date']) : null,
            'stage_status' => $attributes['stage_status'] ?? null,
            'verification_status' => $attributes['verification_status'] ?? 'Unverified',
            'official_source_url' => $attributes['official_source_url'] ?? null,
            'is_public' => ($attributes['publish_status'] ?? 'Draft') === 'Published',
            'publish_status' => $attributes['publish_status'] ?? 'Draft',
            'published_at' => $publishedAt,
            'scheduled_at' => null,
            'sort_order' => $update->exists ? ($update->sort_order ?: 1) : (($recruitment->updates()->withTrashed()->max('sort_order') ?? 0) + 1),
            'payload' => array_merge($update->payload ?? [], $attributes['payload'] ?? []),
            'updated_by' => $user->id,
        ]);
        $update->save();

        return $update;
    }

    private function syncAnswerKeyItems(JobRecruitment $recruitment, JobRecruitmentAnswerKeyRelease $release, array $rows): void
    {
        $release->items()->delete();

        collect($rows)
            ->filter(fn (array $row) => collect($row)->filter(fn ($value) => filled($value))->isNotEmpty())
            ->values()
            ->each(function (array $row, int $index) use ($recruitment, $release): void {
                $dedupeKey = RecruitmentLifecycleOptions::answerKeyDedupeKey($row);

                if ($release->items()->where('dedupe_key', $dedupeKey)->exists()) {
                    throw ValidationException::withMessages([
                        "items.$index.shift_name" => 'Duplicate shift / paper row found in this release.',
                    ]);
                }

                JobRecruitmentAnswerKeyItem::query()->create([
                    'recruitment_id' => $recruitment->id,
                    'answer_key_release_id' => $release->id,
                    'exam_date' => $row['exam_date'] ?? null,
                    'shift_name' => $row['shift_name'] ?? null,
                    'session_label' => $row['session_label'] ?? null,
                    'start_time' => $row['start_time'] ?? null,
                    'end_time' => $row['end_time'] ?? null,
                    'paper_name' => $row['paper_name'] ?? null,
                    'subject_name' => $row['subject_name'] ?? null,
                    'post_name' => $row['post_name'] ?? null,
                    'set_series' => $row['set_series'] ?? null,
                    'language' => $row['language'] ?? null,
                    'dedupe_key' => $dedupeKey,
                    'answer_key_url' => $row['answer_key_url'] ?? null,
                    'response_sheet_url' => $row['response_sheet_url'] ?? null,
                    'question_paper_url' => $row['question_paper_url'] ?? null,
                    'objection_url' => $row['objection_url'] ?? null,
                    'pdf_path' => $row['pdf_path'] ?? null,
                    'notes' => $row['notes'] ?? null,
                    'is_published' => (bool) ($row['is_published'] ?? true),
                    'sort_order' => (int) ($row['sort_order'] ?? ($index + 1)),
                ]);
            });
    }

    private function answerKeyUpdateType(string $releaseType): string
    {
        return match (mb_strtolower(trim($releaseType), 'UTF-8')) {
            'revised' => 'revised_answer_key',
            'final' => 'final_answer_key',
            default => 'answer_key',
        };
    }

    private function resultUpdateType(string $resultType): string
    {
        return match (mb_strtolower(trim($resultType), 'UTF-8')) {
            'scorecard' => 'scorecard',
            'cut-off', 'cutoff' => 'cutoff',
            'merit list' => 'merit_list',
            'waiting list' => 'waiting_list',
            'final selection' => 'final_selection',
            default => 'result',
        };
    }

    private function logRevision(
        JobRecruitment $recruitment,
        ?JobRecruitmentUpdate $update,
        string $entityType,
        int $entityId,
        string $action,
        User $user,
        ?array $oldValues,
        ?array $newValues,
        ?string $reason = null
    ): void {
        JobRecruitmentRevision::query()->create([
            'recruitment_id' => $recruitment->id,
            'recruitment_update_id' => $update?->id,
            'entity_type' => $entityType,
            'entity_id' => $entityId,
            'action' => $action,
            'old_values' => $oldValues,
            'new_values' => $newValues,
            'admin_id' => $user->id,
            'reason' => $reason,
            'ip_address' => request()?->ip(),
            'user_agent' => request()?->userAgent(),
            'snapshot' => [
                'old' => $oldValues,
                'new' => $newValues,
            ],
            'created_by' => $user->id,
        ]);
    }

    private function syncNotificationEventForEntity(
        JobRecruitment $recruitment,
        string $entityType,
        int $entityId,
        ?string $eventType,
        string $eventAction,
        bool $shouldCreate,
        array $context,
        User $user
    ): void {
        if (! $shouldCreate || ! $eventType) {
            return;
        }

        app(JobNotificationEventService::class)->ensureForLifecycleEntity(
            $recruitment,
            $entityType,
            $entityId,
            $eventType,
            $eventAction,
            $context,
            $user
        );
    }

    private function jobAlertEventTypeForUpdate(string $selectedType): ?string
    {
        return in_array($selectedType, JobAlertOptions::eventTypes(), true) ? $selectedType : null;
    }

    private function jobAlertEventActionForUpdate(string $selectedType): string
    {
        return match ($selectedType) {
            'application_extended' => JobAlertOptions::ACTION_EXTENDED,
            'cancelled' => JobAlertOptions::ACTION_CANCELLED,
            default => JobAlertOptions::ACTION_PUBLISHED,
        };
    }

    private function jobAlertEventTypeForAnswerKeyRelease(string $releaseType): string
    {
        return match ($releaseType) {
            'Final' => JobAlertOptions::EVENT_FINAL_ANSWER_KEY,
            'Revised' => JobAlertOptions::EVENT_REVISED_ANSWER_KEY,
            default => JobAlertOptions::EVENT_ANSWER_KEY,
        };
    }

    private function jobAlertEventTypeForResult(string $resultType): string
    {
        return match ($resultType) {
            'Scorecard' => JobAlertOptions::EVENT_SCORECARD,
            'Cut-off', 'Cutoff' => JobAlertOptions::EVENT_CUTOFF,
            'Merit List' => JobAlertOptions::EVENT_MERIT_LIST,
            'Final Selection' => JobAlertOptions::EVENT_FINAL_SELECTION,
            default => JobAlertOptions::EVENT_RESULT,
        };
    }

    private function resolveLifecycleUser(mixed $createdBy, mixed $updatedBy): User
    {
        $user = User::query()->find($updatedBy ?: $createdBy);

        if (! $user) {
            throw ValidationException::withMessages([
                'jobs_lifecycle' => 'Unable to resolve the admin user for lifecycle persistence.',
            ]);
        }

        return $user;
    }
}
