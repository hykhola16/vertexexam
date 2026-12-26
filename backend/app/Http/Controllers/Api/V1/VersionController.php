<?php

namespace App\Http\Controllers\Api\V1;

use App\Services\SystemSettings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class VersionController
{
    public function __invoke(Request $request,SystemSettings $settings): JsonResponse
    {
        $minimumCode=(int)($settings->readForServer('app_update','minimum_android_version_code')
            ??config('app_update.minimum_android_version_code',0));
        $minimumName=(string)($settings->readForServer('app_update','minimum_android_version_name')
            ??config('app_update.minimum_android_version_name',''));
        $currentCode=max(0,(int)$request->query('app_version_code',0));
        return response()->json(['ok'=>true,'data'=>[
            'api_version'=>'v1', 'app_version'=>config('foundation.version'),
            'android_version_name'=>$minimumName,'android_version_code'=>$minimumCode,
            'minimum_android_version_code'=>$minimumCode,
            'minimum_android_version_name'=>$minimumName,
            'android_update_required'=>$minimumCode>0&&$currentCode>0&&$currentCode<$minimumCode,
            'play_store_url'=>config('app_update.play_store_url'),
        ]]);
    }
}
