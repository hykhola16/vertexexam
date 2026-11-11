<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Services\SystemReadiness;
use Illuminate\Http\JsonResponse;

final class ReadinessController
{
    public function __invoke(SystemReadiness $service): JsonResponse
    {
        $result = $service->inspect();
        return response()->json(['data'=>$result], $result['ready'] ? 200 : 503);
    }
}
