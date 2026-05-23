<?php

namespace App\Services;

use App\Models\MarketingAsset;
use App\Models\TaxonomyExam;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

class HomeBannerService
{
    public const ASSET_TYPE = 'home_banner';

    public const USER_STATE_OPTIONS = [
        'mentor_locked' => 'Mentor Locked',
        'free_mode' => 'Free Mode',
        'trial' => 'Trial Plan',
        'premium' => 'Premium Plan',
        'has_ongoing_mock' => 'Has Ongoing Mock',
        'has_submitted_mock' => 'Has Submitted Mock',
        'has_ongoing_practice' => 'Has Ongoing Practice',
        'has_notifications' => 'Has Notifications',
        'low_readiness' => 'Low Readiness',
        'medium_readiness' => 'Medium Readiness',
        'high_readiness' => 'High Readiness',
        'no_subjects' => 'No Subjects Mapped',
    ];

    public function __construct(
        protected PlatformSettingsService $platformSettings,
    ) {
    }

    public function settings(): array
    {
        return $this->platformSettings->section('home_banners');
    }

    public function saveSettings(array $payload): array
    {
        return $this->platformSettings->save('home_banners', [
            'limit' => max(1, min(8, (int) ($payload['limit'] ?? 4))),
        ]);
    }

    public function adminOptions(): array
    {
        return [
            'platforms' => [
                'web' => 'Web',
                'app' => 'App',
            ],
            'plan_types' => [
                'trial' => 'Trial',
                'free' => 'Free',
                'premium' => 'Premium',
            ],
            'user_states' => self::USER_STATE_OPTIONS,
            'exams' => TaxonomyExam::query()->orderBy('name')->get(['id', 'name']),
        ];
    }

    public function adminAssets(): Collection
    {
        return MarketingAsset::query()
            ->where('asset_type', self::ASSET_TYPE)
            ->latest('id')
            ->get()
            ->map(fn (MarketingAsset $asset) => $this->serializeForAdmin($asset));
    }

    public function create(array $data, ?UploadedFile $image = null): MarketingAsset
    {
        $asset = new MarketingAsset([
            'asset_type' => self::ASSET_TYPE,
        ]);

        return $this->persist($asset, $data, $image);
    }

    public function update(MarketingAsset $asset, array $data, ?UploadedFile $image = null): MarketingAsset
    {
        if ($asset->asset_type !== self::ASSET_TYPE) {
            throw new InvalidArgumentException('Only home banner assets can be updated here.');
        }

        return $this->persist($asset, $data, $image);
    }

    public function delete(MarketingAsset $asset): void
    {
        if ($asset->asset_type !== self::ASSET_TYPE) {
            return;
        }

        $imagePath = (string) data_get($asset->payload, 'image_path', '');
        if ($imagePath) {
            Storage::disk('public')->delete($imagePath);
        }

        $asset->delete();
    }

    public function resolveForUser(
        User $user,
        array $context = [],
        string $platform = 'web'
    ): array {
        $userStates = $this->resolveUserStates($user, $context);
        $selectedExamId = (int) ($context['selected_exam_id'] ?? ($user->selected_exam_id ?? 0));
        $planType = strtolower(trim((string) ($user->plan_type ?? '')));
        $limit = max(1, min(8, (int) ($this->settings()['limit'] ?? 4)));

        return MarketingAsset::query()
            ->where('asset_type', self::ASSET_TYPE)
            ->where('is_active', true)
            ->get()
            ->filter(function (MarketingAsset $asset) use ($platform, $planType, $selectedExamId, $userStates) {
                $payload = is_array($asset->payload) ? $asset->payload : [];
                $platforms = collect((array) ($payload['platforms'] ?? []))->map(fn ($value) => strtolower((string) $value))->filter();
                $planTypes = collect((array) ($payload['plan_types'] ?? []))->map(fn ($value) => strtolower((string) $value))->filter();
                $examIds = collect((array) ($payload['exam_ids'] ?? []))->map(fn ($value) => (int) $value)->filter();
                $requiredStates = collect((array) ($payload['required_states'] ?? []))->map(fn ($value) => strtolower((string) $value))->filter();
                $excludedStates = collect((array) ($payload['excluded_states'] ?? []))->map(fn ($value) => strtolower((string) $value))->filter();
                $startsAt = data_get($payload, 'starts_at');
                $endsAt = data_get($payload, 'ends_at');

                if ($platforms->isNotEmpty() && ! $platforms->contains(strtolower($platform))) {
                    return false;
                }

                if ($planTypes->isNotEmpty() && ! $planTypes->contains($planType)) {
                    return false;
                }

                if ($examIds->isNotEmpty() && ! $examIds->contains($selectedExamId)) {
                    return false;
                }

                if ($requiredStates->isNotEmpty() && $requiredStates->diff($userStates)->isNotEmpty()) {
                    return false;
                }

                if ($excludedStates->isNotEmpty() && $excludedStates->intersect($userStates)->isNotEmpty()) {
                    return false;
                }

                if ($startsAt && now()->lt($startsAt)) {
                    return false;
                }

                if ($endsAt && now()->gt($endsAt)) {
                    return false;
                }

                return true;
            })
            ->sortBy([
                fn (MarketingAsset $asset) => -1 * ((int) data_get($asset->payload, 'priority', 0)),
                fn (MarketingAsset $asset) => (int) data_get($asset->payload, 'display_order', PHP_INT_MAX),
                fn (MarketingAsset $asset) => -1 * $asset->id,
            ])
            ->take($limit)
            ->map(fn (MarketingAsset $asset) => $this->serializeForUi($asset))
            ->values()
            ->all();
    }

    public function resolveUserStates(User $user, array $context = []): Collection
    {
        $states = collect();
        $planType = strtolower(trim((string) ($user->plan_type ?? '')));
        $readinessScore = (int) ($context['readiness_score'] ?? 0);
        $subjectCount = (int) ($context['subject_count'] ?? 0);
        $unreadCount = (int) ($context['unread_notification_count'] ?? 0);

        if ($planType !== '') {
            $states->push($planType);
        }

        if (! empty($context['mentor_locked'])) {
            $states->push('mentor_locked');
        }

        if (! empty($context['free_mode'])) {
            $states->push('free_mode');
        }

        if (! empty($context['has_ongoing_mock'])) {
            $states->push('has_ongoing_mock');
        }

        if (! empty($context['has_submitted_mock'])) {
            $states->push('has_submitted_mock');
        }

        if (! empty($context['has_ongoing_practice'])) {
            $states->push('has_ongoing_practice');
        }

        if ($unreadCount > 0) {
            $states->push('has_notifications');
        }

        if ($subjectCount <= 0) {
            $states->push('no_subjects');
        }

        if ($readinessScore >= 70) {
            $states->push('high_readiness');
        } elseif ($readinessScore >= 40) {
            $states->push('medium_readiness');
        } else {
            $states->push('low_readiness');
        }

        return $states
            ->map(fn ($value) => strtolower((string) $value))
            ->filter()
            ->unique()
            ->values();
    }

    protected function persist(MarketingAsset $asset, array $data, ?UploadedFile $image = null): MarketingAsset
    {
        $currentPayload = is_array($asset->payload) ? $asset->payload : [];
        $imagePath = (string) ($currentPayload['image_path'] ?? '');
        $title = trim((string) ($data['title'] ?? ''));
        $slug = trim((string) ($data['slug'] ?? ''));

        if (! empty($data['remove_image']) && $imagePath !== '') {
            Storage::disk('public')->delete($imagePath);
            $imagePath = '';
        }

        if ($image) {
            if ($imagePath !== '') {
                Storage::disk('public')->delete($imagePath);
            }
            $imagePath = $this->storeBannerImage($image);
        }

        $asset->fill([
            'title' => $title !== '' ? $title : 'Image Banner',
            'slug' => $slug !== '' ? $slug : Str::slug((string) ($title !== '' ? $title : 'banner')).'-'.Str::lower(Str::random(6)),
            'subtitle' => trim((string) ($data['subtitle'] ?? '')),
            'is_active' => (bool) ($data['is_active'] ?? false),
            'payload' => [
                'image_only' => (bool) ($data['image_only'] ?? false),
                'eyebrow' => trim((string) ($data['eyebrow'] ?? '')),
                'cta_label' => trim((string) ($data['cta_label'] ?? 'Explore')),
                'action_type' => trim((string) ($data['action_type'] ?? 'mock_center')),
                'action_payload' => $this->normalizeJsonPayload($data['action_payload'] ?? null),
                'focus_value' => trim((string) ($data['focus_value'] ?? '')),
                'trend_value' => trim((string) ($data['trend_value'] ?? '')),
                'display_order' => (int) ($data['display_order'] ?? 999),
                'priority' => (int) ($data['priority'] ?? 0),
                'platforms' => array_values(array_filter(array_map('strtolower', (array) ($data['platforms'] ?? [])))),
                'plan_types' => array_values(array_filter(array_map('strtolower', (array) ($data['plan_types'] ?? [])))),
                'exam_ids' => array_values(array_filter(array_map('intval', (array) ($data['exam_ids'] ?? [])))),
                'required_states' => array_values(array_filter(array_map('strtolower', (array) ($data['required_states'] ?? [])))),
                'excluded_states' => array_values(array_filter(array_map('strtolower', (array) ($data['excluded_states'] ?? [])))),
                'starts_at' => filled($data['starts_at'] ?? null) ? (string) $data['starts_at'] : null,
                'ends_at' => filled($data['ends_at'] ?? null) ? (string) $data['ends_at'] : null,
                'image_path' => $imagePath ?: null,
            ],
        ]);

        $asset->save();

        return $asset->fresh();
    }

    protected function serializeForAdmin(MarketingAsset $asset): array
    {
        $payload = is_array($asset->payload) ? $asset->payload : [];

        return [
            'id' => $asset->id,
            'title' => $asset->title,
            'slug' => $asset->slug,
            'subtitle' => $asset->subtitle,
            'is_active' => (bool) $asset->is_active,
            'image_only' => (bool) ($payload['image_only'] ?? false),
            'eyebrow' => (string) ($payload['eyebrow'] ?? ''),
            'cta_label' => (string) ($payload['cta_label'] ?? 'Explore'),
            'action_type' => (string) ($payload['action_type'] ?? 'mock_center'),
            'action_payload' => ! empty($payload['action_payload']) ? json_encode($payload['action_payload'], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) : '',
            'focus_value' => (string) ($payload['focus_value'] ?? ''),
            'trend_value' => (string) ($payload['trend_value'] ?? ''),
            'display_order' => (int) ($payload['display_order'] ?? 999),
            'priority' => (int) ($payload['priority'] ?? 0),
            'platforms' => array_values((array) ($payload['platforms'] ?? [])),
            'plan_types' => array_values((array) ($payload['plan_types'] ?? [])),
            'exam_ids' => array_values((array) ($payload['exam_ids'] ?? [])),
            'required_states' => array_values((array) ($payload['required_states'] ?? [])),
            'excluded_states' => array_values((array) ($payload['excluded_states'] ?? [])),
            'starts_at' => (string) ($payload['starts_at'] ?? ''),
            'ends_at' => (string) ($payload['ends_at'] ?? ''),
            'image_url' => $this->publicAssetUrl($payload['image_path'] ?? null),
        ];
    }

    protected function serializeForUi(MarketingAsset $asset): array
    {
        $payload = is_array($asset->payload) ? $asset->payload : [];

        return [
            'id' => $asset->slug ?: 'banner-'.$asset->id,
            'image_only' => (bool) ($payload['image_only'] ?? false),
            'eyebrow' => trim((string) ($payload['eyebrow'] ?? '')) ?: 'Featured',
            'title' => $asset->title,
            'subtitle' => $asset->subtitle,
            'cta' => trim((string) ($payload['cta_label'] ?? '')) ?: 'Explore',
            'image_url' => $this->publicAssetUrl($payload['image_path'] ?? null),
            'action_type' => trim((string) ($payload['action_type'] ?? '')) ?: 'mock_center',
            'payload' => is_array($payload['action_payload'] ?? null) ? $payload['action_payload'] : [],
            'focus_value' => trim((string) ($payload['focus_value'] ?? '')),
            'trend_value' => trim((string) ($payload['trend_value'] ?? '')),
        ];
    }

    protected function normalizeJsonPayload(mixed $rawPayload): array
    {
        if (is_array($rawPayload)) {
            return $rawPayload;
        }

        $normalized = trim((string) $rawPayload);
        if ($normalized === '') {
            return [];
        }

        $decoded = json_decode($normalized, true);

        return is_array($decoded) ? $decoded : [];
    }

    protected function publicAssetUrl(?string $path): ?string
    {
        if (! $path) {
            return null;
        }

        return Storage::disk('public')->url($path);
    }

    protected function storeBannerImage(UploadedFile $file): string
    {
        if (! function_exists('imagecreatefromstring') || ! function_exists('imagepng')) {
            return $this->platformSettings->storeImage($file, 'home-banner');
        }

        $realPath = $file->getRealPath();
        if (! $realPath) {
            throw ValidationException::withMessages([
                'image' => 'Banner image could not be read. Please upload it again.',
            ]);
        }

        $binary = @file_get_contents($realPath);
        if ($binary === false || $binary === '') {
            throw ValidationException::withMessages([
                'image' => 'Banner image could not be read. Please upload it again.',
            ]);
        }

        $image = @imagecreatefromstring($binary);
        if (! $image) {
            throw ValidationException::withMessages([
                'image' => 'Banner image file is invalid or corrupted. Please re-export or upload it again.',
            ]);
        }

        imagepalettetotruecolor($image);
        imagealphablending($image, false);
        imagesavealpha($image, true);

        ob_start();
        imagepng($image, null, 6);
        $encoded = ob_get_clean();
        imagedestroy($image);

        if (! is_string($encoded) || $encoded === '') {
            throw ValidationException::withMessages([
                'image' => 'Banner image could not be processed. Please upload it again.',
            ]);
        }

        $relativePath = 'platform-settings/home-banner-'.time().'-'.Str::lower(Str::random(6)).'.png';
        Storage::disk('public')->put($relativePath, $encoded);

        return $relativePath;
    }
}
