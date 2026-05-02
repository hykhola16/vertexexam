<?php

namespace App\Http\Controllers;

use App\Models\ViniChatJob;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ViniChatStatusController extends Controller
{
    public function show(Request $request, string $id): JsonResponse
    {
        $job = ViniChatJob::query()
            ->where('id', $id)
            ->where('user_id', $request->user()->id)
            ->firstOrFail();

        return response()->json([
            'status' => $job->status,
            'data' => $job->response ?? [],
            'error' => $job->error,
        ]);
    }
}
