<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Services\DynamicApp\ScreenSchema;
use App\Services\DynamicApp\BuilderCatalog;
use App\Services\DynamicApp\PresentationBundleSchema;
use App\Services\AuditWriter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** A preview code may be issued only by an authorized admin with a saved HOME draft. */
final class DynamicAppPreviewIssueController
{
    public function issue(Request $request, ScreenSchema $schema, AuditWriter $audit): JsonResponse
    {
        $request->validate(['screenId' => 'required|string|max:32']);
        $screen=(string)$request->input('screenId');
        if($screen!=='HOME' && !PresentationBundleSchema::publishable($screen))abort(404);
        if ($screen==='HOME') {
            $row=DB::table('app_screens')->where('screen_id','HOME')->first();
            if(!$row || !$row->draft_json)return response()->json(['ok'=>false,'error'=>'save_home_draft_first'],422)
                ->header('Cache-Control','no-store');
            $doc=$schema->validate(json_decode($row->draft_json,true,512,JSON_THROW_ON_ERROR));
            $encoded=ScreenSchema::canonicalJson($doc);
            $revision=(int)$row->draft_revision;
        } else {
            $row=DB::table('app_builder_drafts')->where('screen_key',$screen)->first();
            if(!$row || !$row->document_json || $row->revision<1)
                return response()->json(['ok'=>false,'error'=>'save_screen_draft_first'],422)
                    ->header('Cache-Control','no-store');
            $draft=json_decode($row->document_json,true,512,JSON_THROW_ON_ERROR);
            try {
                $projected=PresentationBundleSchema::project($screen,$draft,static function(int $asset):array {
                $m=DB::table('app_builder_media')->where('id',$asset)->whereNull('archived_at')->first();
                if(!$m)throw new \InvalidArgumentException('Preview image was archived.');
                return ['id'=>(int)$m->id,'sha256'=>$m->sha256,'bytes'=>(int)$m->byte_count,
                    'width'=>(int)$m->pixel_width,'height'=>(int)$m->pixel_height,'mime'=>$m->mime_type];
            });
            // The one-time preview can inspect the draft but is never added to a public release.
                $encoded=PresentationBundleSchema::encode(1,[$screen=>$projected+['sourceDraftRevision'=>(int)$row->revision]]);
            } catch (\InvalidArgumentException $e) {
                throw ValidationException::withMessages(['document'=>$e->getMessage()]);
            }
            $revision=(int)$row->revision;
        }
        $code = 'VDAE-'.bin2hex(random_bytes(16)); // 128-bit single-use bearer secret
        $expiry = now()->addMinutes(10);
        // Bounded cleanup; expired codes need not remain in the operational ticket table.
        DB::table('app_preview_tickets')->where('expires_at', '<', now()->subDays(7))->delete();
        $id = DB::table('app_preview_tickets')->insertGetId([
            'screen_key' => $screen, 'code_hash' => hash('sha256', $code),
            'document_json' => $encoded,
            'issued_by' => $request->user()->id, 'expires_at' => $expiry,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $audit->record((int)$request->user()->id, 'dynamic_app.preview_issued',
            'app_preview_tickets', (string)$id, ['screen' => $screen, 'draft_revision' => $revision],
            $request->attributes->get('request_id'));
        return response()->json(['ok' => true, 'data' => [
            'code' => $code, 'expiresAt' => $expiry->toIso8601String(),
            'screenId' => $screen, 'draftRevision' => $revision,
            'instructions' => 'Enter once in a DEBUG Android test build. Do not share publicly.',
        ]])->header('Cache-Control', 'private, no-store')->header('X-Content-Type-Options', 'nosniff');
    }
}
