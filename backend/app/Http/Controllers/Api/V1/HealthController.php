<?php

namespace App\Http\Controllers\Api\V1;

use Illuminate\Http\JsonResponse;

final class HealthController
{
    public function __invoke(): JsonResponse
    {
        return response()->json([
            'data' => ['service'=>'vertexexam-api', 'status'=>'ok'],
            'meta' => ['api_version'=>'v1'],
        ]);
    }
}
