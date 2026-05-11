<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\AiMockGenerationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AiMockController extends Controller
{
    public function store(Request $request, AiMockGenerationService $aiMockGenerationService): JsonResponse
    {
        $mock = $aiMockGenerationService->generate($request->user());

        return response()->json([
            'status' => 'created',
            'message' => 'AI mock generated successfully.',
            'mock' => [
                'id' => $mock->id,
                'title' => $mock->name,
            ],
        ], 201);
    }
}
