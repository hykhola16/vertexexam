<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\Payments\GooglePlayBillingService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class GooglePlayBillingController extends Controller
{
    public function catalog(GooglePlayBillingService $billingService): JsonResponse
    {
        return response()->json($billingService->catalog());
    }

    public function verify(Request $request, GooglePlayBillingService $billingService): JsonResponse
    {
        $data = $request->validate([
            'product_id' => ['required', 'string', 'max:190'],
            'purchase_token' => ['required', 'string', 'max:255'],
            'purchase_type' => ['nullable', 'string', 'max:40'],
            'transaction_id' => ['nullable', 'string', 'max:255'],
            'order_id' => ['nullable', 'string', 'max:255'],
            'package_name' => ['nullable', 'string', 'max:190'],
        ]);

        return response()->json([
            'status' => 'success',
            'result' => $billingService->verifyPurchase($request->user(), $data),
        ]);
    }

    public function finalize(Request $request, GooglePlayBillingService $billingService): JsonResponse
    {
        $data = $request->validate([
            'product_id' => ['required', 'string', 'max:190'],
            'purchase_token' => ['required', 'string', 'max:255'],
            'purchase_type' => ['nullable', 'string', 'max:40'],
            'package_name' => ['nullable', 'string', 'max:190'],
            'acknowledged' => ['nullable', 'boolean'],
            'consumed' => ['nullable', 'boolean'],
        ]);

        return response()->json([
            'status' => 'success',
            'result' => $billingService->markClientFinalize($request->user(), $data),
        ]);
    }

    public function sync(Request $request, GooglePlayBillingService $billingService): JsonResponse
    {
        $data = $request->validate([
            'purchases' => ['required', 'array', 'min:1'],
            'purchases.*.product_id' => ['required', 'string', 'max:190'],
            'purchases.*.purchase_token' => ['required', 'string', 'max:255'],
            'purchases.*.purchase_type' => ['nullable', 'string', 'max:40'],
            'purchases.*.transaction_id' => ['nullable', 'string', 'max:255'],
            'purchases.*.order_id' => ['nullable', 'string', 'max:255'],
            'purchases.*.package_name' => ['nullable', 'string', 'max:190'],
        ]);

        return response()->json([
            'status' => 'success',
            'results' => $billingService->syncPurchases($request->user(), $data['purchases']),
        ]);
    }
}
