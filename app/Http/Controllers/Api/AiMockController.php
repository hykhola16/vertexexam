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
        $data = $request->validate([
            'mode' => ['nullable', 'string', 'in:full,subject,topic'],
            'subject_id' => ['nullable', 'integer', 'exists:taxonomy_subjects,id'],
            'master_topic_id' => ['nullable', 'integer', 'exists:taxonomy_master_topics,id'],
        ]);

        $mock = $aiMockGenerationService->generate($request->user(), $data);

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
