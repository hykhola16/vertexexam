<?php

namespace App\Services\DynamicApp;

use App\Services\AuditWriter;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Transactional draft and immutable release management for the HOME-only V1 native pilot. */
final class ReleaseManager
{
    public function __construct(private readonly ScreenSchema $schema, private readonly AuditWriter $audit) {}

    private static function fail(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }

    private static function decode(?string $json): ?array
    {
        return $json === null ? null : json_decode($json, true, 512, JSON_THROW_ON_ERROR);
    }

    private function default(): array
    {
        $json = file_get_contents(resource_path('vdae/home_default.json'));
        if ($json === false) throw new \RuntimeException('Missing bundled VDAE HOME fallback.');
        return $this->schema->validate(json_decode($json, true, 512, JSON_THROW_ON_ERROR));
    }

    private function state(): object
    {
        return DB::table('app_config_state')->where('id', 1)->first()
            ?? throw new \RuntimeException('Apply the VDAE migrations before publishing.');
    }

    private function activeVersion(): int
    {
        return (int) $this->state()->release_sequence;
    }

    public function screen(string $key): array
    {
        if ($key !== 'HOME') abort(404);
        $row = DB::table('app_screens')->where('screen_id', $key)->first();
        $draft = self::decode($row?->draft_json) ?? $this->default();
        $revisions = $row ? DB::table('app_screen_revisions')->where('screen_id', $row->id)
            ->orderByDesc('revision')->limit(20)
            ->get(['revision','sha256','edited_by','note','created_at'])->all() : [];
        return [
            'screenId' => $key, 'draftRevision' => (int) ($row?->draft_revision ?? 0),
            'currentReleaseVersion' => $this->activeVersion(),
            'document' => $draft, 'revisions' => $revisions,
            'isDraftSaved' => $row?->draft_json !== null,
            'note' => 'Save draft, validate and publish. A published config is never executable Android code.',
        ];
    }

    /** Read a prior HOME draft for visual history comparison, without changing live releases. */
    public function draftRevision(int $revision): array
    {
        $screen = DB::table('app_screens')->where('screen_id','HOME')->first();
        if (!$screen) abort(404);
        $row = DB::table('app_screen_revisions')->where('screen_id',$screen->id)
            ->where('revision',$revision)->first();
        if (!$row) abort(404);
        return ['screenId'=>'HOME', 'revision'=>$revision,
            'document'=>self::decode($row->document_json)];
    }

    public function screens(): array
    {
        $screen = $this->screen('HOME');
        return ['screens' => [[
            'screenId' => 'HOME', 'mode' => 'native_sdui_v1_pilot',
            'draftRevision' => $screen['draftRevision'], 'isDraftSaved' => $screen['isDraftSaved'],
        ]], 'currentReleaseVersion' => $screen['currentReleaseVersion']];
    }

    public function validateDraft(array $document): array
    {
        $document['revision'] = 1; // server owns public revision; admins must not set it.
        $validated = $this->schema->validate($document);
        $raw = ScreenSchema::canonicalJson($validated);
        return [
            'valid' => true, 'screenId' => 'HOME', 'sha256' => hash('sha256', $raw),
            'bytes' => strlen($raw), 'componentTypes' => $validated['requiredCapabilities'],
            'minAppVersionCode' => $validated['minAppVersionCode'],
        ];
    }

    public function saveDraft(array $document, int $expected, int $actorId, ?string $note, ?string $requestId): array
    {
        $document['revision'] = 1; // only publisher assigns immutable release revision
        $this->schema->validate($document);
        $raw = ScreenSchema::canonicalJson($document);
        return DB::transaction(function () use ($raw, $expected, $actorId, $note, $requestId): array {
            $now = now();
            DB::table('app_screens')->insertOrIgnore([
                'screen_id' => 'HOME', 'draft_revision' => 0, 'created_at' => $now, 'updated_at' => $now,
            ]);
            $row = DB::table('app_screens')->where('screen_id', 'HOME')->lockForUpdate()->first();
            if (!$row || (int)$row->draft_revision !== $expected) {
                self::fail('expected_revision', 'Draft changed. Refresh the screen before saving.');
            }
            $revision = $expected + 1;
            DB::table('app_screens')->where('id', $row->id)->update([
                'draft_json' => $raw, 'draft_revision' => $revision,
                'updated_by' => $actorId, 'updated_at' => $now,
            ]);
            DB::table('app_screen_revisions')->insert([
                'screen_id' => $row->id, 'revision' => $revision, 'document_json' => $raw,
                'sha256' => hash('sha256', $raw), 'edited_by' => $actorId,
                'note' => $note, 'created_at' => $now,
            ]);
            $this->audit->record($actorId, 'dynamic_app.draft_saved', 'app_screens', (string)$row->id,
                ['screen' => 'HOME', 'draft_revision' => $revision], $requestId);
            return ['screenId' => 'HOME', 'draftRevision' => $revision,
                'sha256' => hash('sha256', $raw), 'status' => 'draft_only'];
        }, 3);
    }

    public function publish(int $expectedDraftRevision, int $expectedLiveVersion, int $actorId,
        string $reason, ?string $requestId): array
    {
        return DB::transaction(function () use ($expectedDraftRevision, $expectedLiveVersion, $actorId, $reason, $requestId): array {
            // Global state first, screen second, consistent lock ordering for publish and rollback.
            $state = DB::table('app_config_state')->where('id', 1)->lockForUpdate()->first();
            if (!$state || (int)$state->release_sequence !== $expectedLiveVersion) {
                self::fail('expected_active_version', 'Another admin published a release. Refresh before publishing.');
            }
            $screen = DB::table('app_screens')->where('screen_id', 'HOME')->lockForUpdate()->first();
            if (!$screen || !$screen->draft_json || (int)$screen->draft_revision !== $expectedDraftRevision) {
                self::fail('expected_revision', 'Save the HOME draft and refresh its revision first.');
            }
            $document = self::decode($screen->draft_json);
            $version = $expectedLiveVersion + 1;
            $document['revision'] = $version;
            $this->schema->validate($document);
            $raw = ScreenSchema::canonicalJson($document);
            $source = DB::table('app_screen_revisions')->where('screen_id', $screen->id)
                ->where('revision', $expectedDraftRevision)->first();
            if (!$source) self::fail('expected_revision', 'Draft snapshot could not be found.');
            return $this->createRelease($state, $version, $raw, $document, (int)$source->id,
                null, $actorId, $reason, $requestId, 'dynamic_app.published');
        }, 3);
    }

    public function rollback(int $targetVersion, int $expectedLiveVersion, int $actorId,
        string $reason, ?string $requestId): array
    {
        return DB::transaction(function () use ($targetVersion, $expectedLiveVersion, $actorId, $reason, $requestId): array {
            $state = DB::table('app_config_state')->where('id', 1)->lockForUpdate()->first();
            if (!$state || (int)$state->release_sequence !== $expectedLiveVersion) {
                self::fail('expected_active_version', 'Live release changed. Refresh before rolling back.');
            }
            $source = DB::table('app_releases')->where('version', $targetVersion)->first();
            if (!$source || $source->screen_key !== 'HOME' || $targetVersion >= $expectedLiveVersion) {
                self::fail('source_version', 'Choose a prior published HOME release for rollback.');
            }
            $document = self::decode($source->document_json);
            $version = $expectedLiveVersion + 1; // rollback is a NEW immutable release
            $document['revision'] = $version;
            $this->schema->validate($document);
            $raw = ScreenSchema::canonicalJson($document);
            return $this->createRelease($state, $version, $raw, $document, null,
                (int)$source->id, $actorId, $reason, $requestId, 'dynamic_app.rolled_back');
        }, 3);
    }

    private function createRelease(object $state, int $version, string $raw, array $doc,
        ?int $draftSnapshot, ?int $restoreSource, int $actorId, string $reason,
        ?string $requestId, string $event): array
    {
        $now = now();
        $hash = hash('sha256', $raw);
        $id = DB::table('app_releases')->insertGetId([
            'version' => $version, 'screen_key' => 'HOME', 'draft_snapshot_id' => $draftSnapshot,
            'restored_from_release_id' => $restoreSource, 'document_json' => $raw, 'sha256' => $hash,
            'bytes' => strlen($raw), 'min_app_version_code' => $doc['minAppVersionCode'],
            'capabilities_json' => json_encode($doc['requiredCapabilities'], JSON_THROW_ON_ERROR),
            'published_by' => $actorId, 'reason' => $reason, 'published_at' => $now,
        ]);
        DB::table('app_config_state')->where('id', 1)->update([
            'active_release_id' => $id, 'release_sequence' => $version, 'updated_at' => $now,
        ]);
        $this->audit->record($actorId, $event, 'app_releases', (string)$id,
            ['screen' => 'HOME', 'release_version' => $version, 'sha256' => $hash,
                'restored_from_id' => $restoreSource], $requestId);
        return ['activeReleaseVersion' => $version, 'screenId' => 'HOME',
            'sha256' => $hash, 'bytes' => strlen($raw),
            'minAppVersionCode' => $doc['minAppVersionCode'],
            'status' => 'published', 'sourceReleaseId' => $restoreSource];
    }

    public function releases(): array
    {
        $state = $this->state();
        $rows = DB::table('app_releases')->orderByDesc('version')->limit(30)
            ->get(['id','version','screen_key','sha256','bytes','min_app_version_code',
                'published_by','reason','published_at','restored_from_release_id']);
        return ['activeReleaseVersion' => (int)$state->release_sequence,
            'releases' => $rows->all()];
    }

    /** Returns only the active published snapshot; NO drafts, roles or user information. */
    public function active(): ?object
    {
        $state = $this->state();
        if (!$state->active_release_id) return null;
        return DB::table('app_releases')->where('id', $state->active_release_id)->first();
    }
}
