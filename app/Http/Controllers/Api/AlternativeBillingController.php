<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\Payments\AlternativeBillingService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AlternativeBillingController extends Controller
{
    public function store(Request $request, AlternativeBillingService $service): JsonResponse
    {
        $data = $request->validate([
            'product_id' => ['required', 'string', 'max:190'],
            'package_name' => ['required', 'string', 'max:190'],
            'external_transaction_token' => ['required', 'string', 'max:4096'],
            'base_plan_id' => ['nullable', 'string', 'max:190'],
            'offer_id' => ['nullable', 'string', 'max:190'],
        ]);

        return response()->json([
            'status' => 'success',
            'result' => $service->createIntentAndOrder($request->user(), $data),
        ]);
    }

    public function status(Request $request, string $publicId, AlternativeBillingService $service): JsonResponse
    {
        return response()->json([
            'status' => 'success',
            'result' => $service->orderStatus($request->user(), $publicId),
        ]);
    }
}
