<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\StudentPlanHistoryService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class StudentPlanHistoryController extends Controller
{
    public function index(Request $request, StudentPlanHistoryService $planHistoryService): JsonResponse
    {
        $data = $request->validate([
            'months' => ['nullable', 'integer', 'min:1', 'max:24'],
            'page' => ['nullable', 'integer', 'min:1', 'max:1000'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        return response()->json(
            $planHistoryService->forUser(
                $request->user(),
                (int) ($data['months'] ?? 12),
                (int) ($data['page'] ?? 1),
                (int) ($data['per_page'] ?? 50),
            )
        );
    }
}
