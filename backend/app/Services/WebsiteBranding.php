<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

final class WebsiteBranding
{
    public function __construct(private readonly AuditWriter $audit) {}

    public function defaults(): array
    {
        return (array) config('website_branding', []);
    }

    private function decode(?string $json): ?array
    {
        if (!$json) return null;
        $value = json_decode($json, true);
        return is_array($value) ? $value : null;
    }

    public function live(): array
    {
        $row = DB::table('website_branding_state')->where('id', 1)->first();
        return [
            'version' => (int) ($row->published_version ?? 0),
            'settings' => array_replace($this->defaults(), $this->decode($row?->published_json) ?? []),
        ];
    }

    public function overview(): array
    {
        $row = DB::table('website_branding_state')->where('id', 1)->first();
        $defaults = $this->defaults();
        $versions = DB::table('website_branding_versions')->orderByDesc('version')->limit(20)->get();
        return [
            'revision' => (int) ($row->revision ?? 0),
            'published_version' => (int) ($row->published_version ?? 0),
            'draft' => array_replace($defaults, $this->decode($row?->draft_json) ?? $this->decode($row?->published_json) ?? []),
            'published' => array_replace($defaults, $this->decode($row?->published_json) ?? []),
            'defaults' => $defaults,
            'history' => $versions->map(fn ($version) => [
                'version' => (int) $version->version,
                'published_at' => $version->published_at,
                'published_by' => (int) $version->published_by,
                'reason' => $version->reason,
            ])->all(),
        ];
    }

    public function saveDraft(array $settings, int $expectedRevision, int $actorId, ?string $requestId): array
    {
        $this->assertAssetPaths($settings);
        DB::transaction(function () use ($settings, $expectedRevision, $actorId, $requestId): void {
            $this->seedRow();
            $row = DB::table('website_branding_state')->where('id', 1)->lockForUpdate()->first();
            $this->assertRevision($row, $expectedRevision);
            DB::table('website_branding_state')->where('id', 1)->update([
                'draft_json' => json_encode($settings, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
                'revision' => $expectedRevision + 1, 'updated_at' => now(),
            ]);
            $this->audit->record($actorId, 'website.branding.draft_saved', 'website_branding', '1',
                ['revision' => $expectedRevision + 1], $requestId);
        }, 3);
        return $this->overview();
    }

    public function publish(int $expectedRevision, int $actorId, string $reason, ?string $requestId): array
    {
        DB::transaction(function () use ($expectedRevision, $actorId, $reason, $requestId): void {
            $this->seedRow();
            $row = DB::table('website_branding_state')->where('id', 1)->lockForUpdate()->first();
            $this->assertRevision($row, $expectedRevision);
            if (!$row->draft_json) throw ValidationException::withMessages(['draft' => 'Save a draft before publishing.']);
            $data = $this->decode($row->draft_json);
            if (!$data) throw ValidationException::withMessages(['draft' => 'Invalid draft data.']);
            $this->assertAssetPaths($data);
            $version = (int) $row->published_version + 1;
            $this->insertHistory($version, $data, $actorId, $reason);
            DB::table('website_branding_state')->where('id', 1)->update([
                'published_json' => $row->draft_json,
                'published_version' => $version,
                'revision' => $expectedRevision + 1, 'updated_at' => now(),
            ]);
            $this->audit->record($actorId, 'website.branding.published', 'website_branding', '1',
                ['version' => $version], $requestId);
        }, 3);
        return $this->overview();
    }

    public function restore(int $targetVersion, int $expectedRevision, int $actorId, string $reason, ?string $requestId): array
    {
        DB::transaction(function () use ($targetVersion, $expectedRevision, $actorId, $reason, $requestId): void {
            $this->seedRow();
            $row = DB::table('website_branding_state')->where('id', 1)->lockForUpdate()->first();
            $this->assertRevision($row, $expectedRevision);
            $old = DB::table('website_branding_versions')->where('version', $targetVersion)->first();
            if (!$old) throw ValidationException::withMessages(['version' => 'Selected published version does not exist.']);
            $data = $this->decode($old->snapshot_json);
            if (!$data) throw ValidationException::withMessages(['version' => 'Invalid historical snapshot.']);
            $this->assertAssetPaths($data);
            $version = (int) $row->published_version + 1;
            $this->insertHistory($version, $data, $actorId, $reason);
            DB::table('website_branding_state')->where('id', 1)->update([
                'draft_json' => $old->snapshot_json,
                'published_json' => $old->snapshot_json,
                'published_version' => $version,
                'revision' => $expectedRevision + 1, 'updated_at' => now(),
            ]);
            $this->audit->record($actorId, 'website.branding.restored', 'website_branding', '1',
                ['source_version' => $targetVersion, 'new_version' => $version], $requestId);
        }, 3);
        return $this->overview();
    }

    private function seedRow(): void
    {
        DB::table('website_branding_state')->insertOrIgnore([
            'id' => 1, 'revision' => 0, 'published_version' => 0,
            'draft_json' => null, 'published_json' => null,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function assertRevision(object $row, int $expected): void
    {
        if ((int) $row->revision !== $expected) {
            throw ValidationException::withMessages(['expected_revision' => 'Another admin changed branding. Refresh before saving.']);
        }
    }

    private function insertHistory(int $version, array $data, int $actorId, string $reason): void
    {
        DB::table('website_branding_versions')->insert([
            'version' => $version,
            'snapshot_json' => json_encode($data, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
            'published_by' => $actorId, 'reason' => $reason, 'published_at' => now(),
        ]);
    }

    private function assertAssetPaths(array $data): void
    {
        foreach (['logo_url', 'favicon_url', 'social_image_url'] as $field) {
            $value = $data[$field] ?? null;
            $default = $this->defaults()[$field] ?? null;
            if ($value === $default) continue;
            if (!is_string($value) || !preg_match('~^/storage/website-branding/[A-Za-z0-9_-]+\.(png|jpg|jpeg|webp)$~', $value)) {
                throw ValidationException::withMessages([$field => 'Use an uploaded image or reset to the official asset.']);
            }
            $diskPath = substr($value, strlen('/storage/'));
            if (!Storage::disk('public')->exists($diskPath)) {
                throw ValidationException::withMessages([$field => 'This uploaded image is missing. Upload again or reset to official.']);
            }
        }
    }
}
