<?php

namespace App\Http\Controllers\Api\V2;

use App\Services\DynamicApp\ScreenSchema;
use App\Services\DynamicApp\PresentationBundleSchema;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

/** One-time preview redemption, independent of public manifest and published release. */
final class DynamicAppPreviewRedemptionController
{
    public function redeem(Request $request, ScreenSchema $schema): JsonResponse
    {
        $values = $request->validate([
            'code' => ['required','string','regex:/^VDAE-[a-fA-F0-9]{32}$/D'],
            'app_version_code' => 'required|integer|min:1|max:1000000',
            'capabilities' => 'required|string|max:400',
        ]);
        $screenCapability= $values['capabilities']===PresentationBundleSchema::CAPABILITY;
        $caps = explode(',', $values['capabilities']);
        if (count($caps) > 20 || count($caps) !== count(array_unique($caps)) ||
            (!$screenCapability && count(array_diff($caps, ScreenSchema::capabilities())) > 0)) {
            return response()->json(['ok' => false, 'error' => 'invalid_capabilities'], 422)
                ->header('Cache-Control', 'no-store');
        }
        $ticket = DB::transaction(function () use ($values): ?object {
            $row = DB::table('app_preview_tickets')->where('code_hash', hash('sha256', $values['code']))
                ->lockForUpdate()->first();
            if (!$row || $row->consumed_at !== null || now()->greaterThanOrEqualTo($row->expires_at)) return null;
            // Consume FIRST, even when document/app incompatibility follows; no code reuse.
            DB::table('app_preview_tickets')->where('id', $row->id)->update(['consumed_at' => now(), 'updated_at' => now()]);
            return $row;
        }, 3);
        if (!$ticket) {
            return response()->json(['ok' => false, 'error' => 'preview_code_invalid_or_expired'], 404)
                ->header('Cache-Control', 'no-store');
        }
        if($ticket->screen_key!=='HOME') {
            if (!$screenCapability || (int)$values['app_version_code']<PresentationBundleSchema::MIN_NATIVE_VERSION)
                return response()->json(['ok'=>false,'error'=>'preview_incompatible_renderer'],409)->header('Cache-Control','no-store');
            $bundle=json_decode($ticket->document_json,true,512,JSON_THROW_ON_ERROR);
            if(($bundle['schemaVersion']??null)!==PresentationBundleSchema::SCHEMA
                || !isset($bundle['screens'][$ticket->screen_key])
                || count($bundle['screens'])!==1)
                return response()->json(['ok'=>false,'error'=>'preview_schema_invalid'],422)->header('Cache-Control','no-store');
            // A redeemed code cannot be reused for image fetching. Return small verified
            // thumbnail bytes in this same no-store response (never an open private asset URL).
            $previewImages=[];$remaining=524288; $seen=[];
            foreach(($bundle['screens'][$ticket->screen_key]['widgets']??[]) as $widget){
                $media=$widget['media']??null;
                if(!is_array($media))continue;
                $id=(int)($media['id']??0);
                if($id<1 || isset($seen[$id]))continue;
                $seen[$id]=true;
                $row=DB::table('app_builder_media')->where('id',$id)
                    ->where('sha256',$media['sha256']??'')->whereNull('archived_at')->first();
                if(!$row || (int)$row->byte_count>$remaining || (int)$row->byte_count>262144
                   || !in_array($row->mime_type,['image/jpeg','image/png','image/webp'],true))continue;
                $disk=Storage::disk('local');
                if(!$disk->exists($row->private_path))continue;
                $bytes=$disk->get($row->private_path);
                if(strlen($bytes)!==(int)$row->byte_count || hash('sha256',$bytes)!==$media['sha256'])continue;
                $dimensions=@getimagesizefromstring($bytes);
                if(!$dimensions || (int)$dimensions[0] !== (int)$media['width']
                    || (int)$dimensions[1] !== (int)$media['height'])continue;
                $previewImages[]=['id'=>$id,'sha256'=>$media['sha256'],
                    'mime'=>$row->mime_type,'dataBase64'=>base64_encode($bytes)];
                $remaining-=strlen($bytes);
            }
            Log::info('dynamic_app.preview_redeemed',['ticket_id'=>$ticket->id,'screen'=>$ticket->screen_key]);
            return response()->json(['ok'=>true,'data'=>['screenId'=>$ticket->screen_key,
                'previewBundle'=>$bundle,'previewImages'=>$previewImages]])
                ->header('Cache-Control','private, no-store')->header('X-Content-Type-Options','nosniff');
        }
        $doc = $schema->validate(json_decode($ticket->document_json, true, 512, JSON_THROW_ON_ERROR));
        if ($doc['minAppVersionCode'] > (int)$values['app_version_code'] ||
            count(array_diff($doc['requiredCapabilities'], $caps)) > 0) {
            return response()->json(['ok' => false, 'error' => 'preview_incompatible_renderer'], 409)
                ->header('Cache-Control', 'no-store');
        }
        // No secrets, user answers, entitlement data or code value are logged.
        Log::info('dynamic_app.preview_redeemed', ['ticket_id' => $ticket->id, 'screen' => 'HOME']);
        return response()->json(['ok' => true, 'data' => ['screenId' => 'HOME', 'document' => $doc]])
            ->header('Cache-Control', 'private, no-store')->header('X-Content-Type-Options', 'nosniff');
    }
}
