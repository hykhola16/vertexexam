<?php

namespace App\Services\DynamicApp;

use App\Services\AuditWriter;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Transactional publish/rollback, separate from HOME and from individual builder drafts. */
final class PresentationBundleReleases
{
    public function __construct(private readonly AuditWriter $audit) {}

    public function active(): ?object
    {
        return DB::table('app_presentation_bundle_releases as releases')
            ->join('app_presentation_bundle_state as s', 's.active_release_id', '=', 'releases.id')
            ->where('s.id', 1)->select('releases.*')->first();
    }

    public function status(string $screen): array
    {
        if (!PresentationBundleSchema::publishable($screen)) abort(404);
        $active = $this->active();
        $doc = $active ? json_decode($active->document_json, true, 512, JSON_THROW_ON_ERROR) : null;
        return ['screenId' => $screen, 'activeReleaseVersion' => (int)($active?->version ?? 0),
            'published' => (($doc['schemaVersion']??null)===PresentationBundleSchema::SCHEMA && array_key_exists($screen, $doc['screens'] ?? [])),
            'publishedRevision' => $doc['screens'][$screen]['sourceDraftRevision'] ?? null,
            'presentationOnly' => true];
    }

    public function history(): array
    {
        return DB::table('app_presentation_bundle_releases')->orderByDesc('version')->limit(40)
            ->get(['version','changed_screen','source_draft_revision','sha256','published_by','reason','published_at'])->all();
    }

    private function create(int $next, array $screens, string $screen, int $draftRev,
                            int $actor, string $reason, ?string $requestId, string $auditKind): array
    {
        $json = PresentationBundleSchema::encode($next, $screens);
        $sha = hash('sha256', $json);
        $now = now();
        $id = DB::table('app_presentation_bundle_releases')->insertGetId([
            'version' => $next, 'document_json' => $json, 'sha256' => $sha,
            'bytes' => strlen($json), 'changed_screen' => $screen,
            'source_draft_revision' => $draftRev, 'published_by' => $actor,
            'reason' => $reason, 'published_at' => $now,
        ]);
        DB::table('app_presentation_bundle_state')->where('id', 1)->update([
            'active_release_id' => $id, 'release_sequence' => $next, 'updated_at' => $now,
        ]);
        $this->audit->record($actor, $auditKind, 'app_presentation_bundle_releases', (string)$id,
            ['screen' => $screen, 'version' => $next, 'sha256' => $sha,
             'presentation_only' => true], $requestId);
        return ['activeReleaseVersion' => $next, 'screenId' => $screen, 'sha256' => $sha,
            'presentationOnly' => true];
    }

    public function publish(string $screen, int $draftRev, int $liveVersion, int $actor,
                            string $reason, ?string $requestId): array
    {
        if (!PresentationBundleSchema::publishable($screen)) abort(404);
        if (preg_match_all('/./us', trim($reason)) < 8) throw ValidationException::withMessages(['reason'=>'Provide a release reason.']);
        return DB::transaction(function () use ($screen,$draftRev,$liveVersion,$actor,$reason,$requestId): array {
            $state = DB::table('app_presentation_bundle_state')->where('id',1)->lockForUpdate()->first();
            if (!$state || (int)$state->release_sequence !== $liveVersion)
                throw ValidationException::withMessages(['expected_active_version'=>'Published design changed. Refresh.']);
            $draft = DB::table('app_builder_drafts')->where('screen_key',$screen)->lockForUpdate()->first();
            if (!$draft || !$draft->document_json || (int)$draft->revision !== $draftRev)
                throw ValidationException::withMessages(['expected_revision'=>'Saved draft changed. Refresh.']);
            $document = json_decode($draft->document_json,true,512,JSON_THROW_ON_ERROR);
            try { $projection = PresentationBundleSchema::project($screen,$document,
                static function(int $asset): array {
                    $row=DB::table('app_builder_media')->where('id',$asset)->whereNull('archived_at')->first();
                    if(!$row)throw new \InvalidArgumentException('Missing/archived image asset.');
                    return ['id'=>(int)$row->id,'sha256'=>$row->sha256,'bytes'=>(int)$row->byte_count,
                        'width'=>(int)$row->pixel_width,'height'=>(int)$row->pixel_height,'mime'=>$row->mime_type];
                }); }
            catch (\InvalidArgumentException $e) {throw ValidationException::withMessages(['document'=>$e->getMessage()]);}
            $current = $state->active_release_id ? DB::table('app_presentation_bundle_releases')
                ->where('id',$state->active_release_id)->first() : null;
            $screens = $current ? PresentationBundleSchema::migrateScreens(json_decode($current->document_json,true,512,JSON_THROW_ON_ERROR)) : [];
            $screens[$screen] = $projection + ['sourceDraftRevision'=>$draftRev];
            // Reject schema/size failures as actionable admin validation errors, never HTTP 500.
            try {
                return $this->create($liveVersion+1,$screens,$screen,$draftRev,$actor,$reason,$requestId,
                    'dynamic_app.presentation_published');
            } catch (\InvalidArgumentException $e) {
                throw ValidationException::withMessages(['document'=>$e->getMessage()]);
            }
        },3);
    }

    public function rollback(int $target, int $liveVersion, int $actor, string $reason, ?string $requestId): array
    {
        if (preg_match_all('/./us', trim($reason)) < 8) throw ValidationException::withMessages(['reason'=>'Provide a release reason.']);
        return DB::transaction(function() use ($target,$liveVersion,$actor,$reason,$requestId):array {
            $state=DB::table('app_presentation_bundle_state')->where('id',1)->lockForUpdate()->first();
            if (!$state || (int)$state->release_sequence !== $liveVersion)
                throw ValidationException::withMessages(['expected_active_version'=>'Version changed. Refresh.']);
            $previous=DB::table('app_presentation_bundle_releases')->where('version',$target)->first();
            if (!$previous || $target >= $liveVersion)
                throw ValidationException::withMessages(['source_version'=>'Choose a prior presentation release.']);
            $screens=PresentationBundleSchema::migrateScreens(json_decode($previous->document_json,true,512,JSON_THROW_ON_ERROR));
            try {
                return $this->create($liveVersion+1,$screens,'ROLLBACK',0,$actor,$reason,$requestId,
                    'dynamic_app.presentation_rollback');
            } catch (\InvalidArgumentException $e) {
                throw ValidationException::withMessages(['source_version'=>$e->getMessage()]);
            }
        },3);
    }
}
