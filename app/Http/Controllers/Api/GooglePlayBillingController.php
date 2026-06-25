<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\GooglePlayBillingException;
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
        $data = validator($this->normalizePurchasePayload($request->all()), [
            'product_id' => ['required', 'string', 'max:190'],
            'purchase_token' => ['required', 'string', 'max:255'],
            'purchase_type' => ['nullable', 'string', 'max:40'],
            'transaction_id' => ['nullable', 'string', 'max:255'],
            'order_id' => ['nullable', 'string', 'max:255'],
            'package_name' => ['nullable', 'string', 'max:190'],
        ])->validate();

        try {
            return response()->json([
                'status' => 'success',
                'result' => $billingService->verifyPurchase($request->user(), $data),
            ]);
        } catch (GooglePlayBillingException $exception) {
            return $this->googlePlayErrorResponse($exception);
        }
    }

    public function finalize(Request $request, GooglePlayBillingService $billingService): JsonResponse
    {
        $data = validator($this->normalizePurchasePayload($request->all()), [
            'product_id' => ['required', 'string', 'max:190'],
            'purchase_token' => ['required', 'string', 'max:255'],
            'purchase_type' => ['nullable', 'string', 'max:40'],
            'package_name' => ['nullable', 'string', 'max:190'],
            'acknowledged' => ['nullable', 'boolean'],
            'consumed' => ['nullable', 'boolean'],
        ])->validate();

        try {
            return response()->json([
                'status' => 'success',
                'result' => $billingService->markClientFinalize($request->user(), $data),
            ]);
        } catch (GooglePlayBillingException $exception) {
            return $this->googlePlayErrorResponse($exception);
        }
    }

    public function sync(Request $request, GooglePlayBillingService $billingService): JsonResponse
    {
        $data = validator($this->normalizeSyncPayload($request->all()), [
            'purchases' => ['required', 'array', 'min:1'],
            'purchases.*.product_id' => ['required', 'string', 'max:190'],
            'purchases.*.purchase_token' => ['required', 'string', 'max:255'],
            'purchases.*.purchase_type' => ['nullable', 'string', 'max:40'],
            'purchases.*.transaction_id' => ['nullable', 'string', 'max:255'],
            'purchases.*.order_id' => ['nullable', 'string', 'max:255'],
            'purchases.*.package_name' => ['nullable', 'string', 'max:190'],
        ])->validate();

        try {
            return response()->json([
                'status' => 'success',
                'results' => $billingService->syncPurchases($request->user(), $data['purchases']),
            ]);
        } catch (GooglePlayBillingException $exception) {
            return $this->googlePlayErrorResponse($exception);
        }
    }

    protected function normalizeSyncPayload(array $payload): array
    {
        $purchases = $payload['purchases'] ?? [];

        return [
            'purchases' => collect(is_array($purchases) ? $purchases : [])
                ->map(fn ($purchase) => $this->normalizePurchasePayload(is_array($purchase) ? $purchase : []))
                ->values()
                ->all(),
        ];
    }

    protected function normalizePurchasePayload(array $payload): array
    {
        return [
            'product_id' => $this->payloadValue($payload, ['product_id', 'productId', 'subscription_id', 'subscriptionId']),
            'purchase_token' => $this->payloadValue($payload, ['purchase_token', 'purchaseToken', 'purchaseTokenAndroid']),
            'purchase_type' => $this->payloadValue($payload, ['purchase_type', 'purchaseType']),
            'transaction_id' => $this->payloadValue($payload, ['transaction_id', 'transactionId']),
            'order_id' => $this->payloadValue($payload, ['order_id', 'orderId']),
            'package_name' => $this->payloadValue($payload, ['package_name', 'packageName', 'packageNameAndroid']),
            'acknowledged' => $payload['acknowledged'] ?? null,
            'consumed' => $payload['consumed'] ?? null,
        ];
    }

    protected function payloadValue(array $payload, array $keys): mixed
    {
        foreach ($keys as $key) {
            if (array_key_exists($key, $payload)) {
                return $payload[$key];
            }
        }

        return null;
    }

    protected function googlePlayErrorResponse(GooglePlayBillingException $exception): JsonResponse
    {
        return response()->json([
            'message' => $exception->getMessage(),
            'category' => $exception->category,
            'errors' => $exception->errors,
        ], $exception->status);
    }
}
