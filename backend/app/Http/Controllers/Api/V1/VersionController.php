<?php

namespace App\Http\Controllers\Api\V1;

use Illuminate\Http\JsonResponse;

final class VersionController
{
    public function __invoke(): JsonResponse
    {
        return response()->json(['data'=>[
            'api_version'=>'v1', 'app_version'=>config('foundation.version'),
            'android_version_name'=>'2.0.15','android_version_code'=>36,
        ]]);
    }
}
