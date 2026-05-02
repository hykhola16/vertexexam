<?php

namespace App\Http\Controllers;

use App\Services\Vini\ViniCacheService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ViniChatSyncController extends Controller
{
    public function show(Request $request, ViniCacheService $cacheService): JsonResponse
    {
        $data = $request->validate([
            'session_id' => ['required', 'string', 'max:100'],
        ]);

        return response()->json([
            'success' => true,
            'session_id' => $data['session_id'],
            'responses' => $cacheService->getLastResponses($request->user()->id, $data['session_id']),
        ]);
    }
}
