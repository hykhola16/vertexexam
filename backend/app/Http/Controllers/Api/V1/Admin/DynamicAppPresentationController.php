<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Services\DynamicApp\PresentationBundleReleases;
use App\Services\DynamicApp\PresentationBundleSchema;
use Illuminate\Validation\ValidationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class DynamicAppPresentationController
{
    private static function ok(array $body): JsonResponse
    { return response()->json(['ok'=>true,'data'=>$body])->header('Cache-Control','private, no-store'); }

    public function show(string $screen, PresentationBundleReleases $releases): JsonResponse
    { return self::ok($releases->status($screen)); }

    public function history(PresentationBundleReleases $releases): JsonResponse
    { return self::ok(['releases'=>$releases->history(),
        'activeReleaseVersion'=>(int)($releases->active()?->version??0)]); }

    public function validateDraft(string $screen, Request $request): JsonResponse
    {
        $data=$request->validate(['document'=>'required|array']);
        try { $projection=PresentationBundleSchema::project($screen,$data['document'],
            static function(int $asset):array {
                $row=\Illuminate\Support\Facades\DB::table('app_builder_media')->where('id',$asset)->whereNull('archived_at')->first();
                if(!$row)throw new \InvalidArgumentException('Referenced image missing.');
                return ['id'=>(int)$row->id,'sha256'=>$row->sha256,'bytes'=>(int)$row->byte_count,
                    'width'=>(int)$row->pixel_width,'height'=>(int)$row->pixel_height,'mime'=>$row->mime_type];
            }); }
        catch (\InvalidArgumentException $e) { throw ValidationException::withMessages(['document'=>$e->getMessage()]); }
        $raw=json_encode($projection,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR);
        return self::ok(['valid'=>true,'presentationOnly'=>true,'bytes'=>strlen($raw),
            'sha256'=>hash('sha256',$raw),'ignoredForNative'=>PresentationBundleSchema::protected($screen)?['protected widget content','protected widget reordering','functional controls']:['native functional actions','backend entitlements']]);
    }

    public function publish(string $screen, Request $request, PresentationBundleReleases $releases): JsonResponse
    {
        $data=$request->validate(['expected_revision'=>'required|integer|min:1',
            'expected_active_version'=>'required|integer|min:0', 'reason'=>'required|string|min:8|max:250']);
        return self::ok($releases->publish($screen,(int)$data['expected_revision'],
            (int)$data['expected_active_version'],(int)$request->user()->id,$data['reason'],
            $request->attributes->get('request_id')));
    }

    public function rollback(Request $request, PresentationBundleReleases $releases): JsonResponse
    {
        $data=$request->validate(['source_version'=>'required|integer|min:1',
            'expected_active_version'=>'required|integer|min:1','reason'=>'required|string|min:8|max:250']);
        return self::ok($releases->rollback((int)$data['source_version'],
            (int)$data['expected_active_version'],(int)$request->user()->id,$data['reason'],
            $request->attributes->get('request_id')));
    }
}
