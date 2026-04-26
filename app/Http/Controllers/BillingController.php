<?php

namespace App\Http\Controllers;

use App\Models\PaymentOrder;
use App\Models\PricingPlan;
use App\Services\Payments\CashfreeService;
use App\Services\Payments\PremiumPurchaseService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Throwable;

class BillingController extends Controller
{
    public function index(Request $request): View
    {
        $plans = PricingPlan::query()
            ->where('is_active', true)
            ->where('plan_type', 'premium')
            ->orderByRaw('COALESCE(discount_price, price) asc')
            ->get();

        return view('payments.plans', [
            'plans' => $plans,
            'selectedPlanId' => (int) $request->integer('plan'),
            'cashfreeEnabled' => app(CashfreeService::class)->configured(),
            'currentUser' => $request->user(),
        ]);
    }

    public function createCashfreeOrder(Request $request, CashfreeService $cashfreeService): RedirectResponse
    {
        $data = $request->validate([
            'pricing_plan_id' => ['required', 'exists:pricing_plans,id'],
        ]);

        $plan = PricingPlan::query()
            ->whereKey($data['pricing_plan_id'])
            ->where('is_active', true)
            ->firstOrFail();

        if ($plan->plan_type !== 'premium') {
            return back()->withErrors([
                'pricing_plan_id' => 'Sirf premium plans ke liye online payment supported hai.',
            ]);
        }

        $amount = (float) ($plan->discount_price ?? $plan->price);
        if ($amount <= 0) {
            return back()->withErrors([
                'pricing_plan_id' => 'Selected plan ka amount valid nahi hai.',
            ]);
        }

        $paymentOrder = PaymentOrder::query()->create([
            'user_id' => $request->user()->id,
            'pricing_plan_id' => $plan->id,
            'gateway' => 'cashfree',
            'order_id' => 'VTXCF_'.$request->user()->id.'_'.Str::upper(Str::random(12)),
            'status' => 'created',
            'currency' => 'INR',
            'amount' => $amount,
            'meta' => [
                'plan_name' => $plan->name,
            ],
        ]);

        try {
            $gatewayOrder = $cashfreeService->createOrder(
                $paymentOrder->load('pricingPlan'),
                $request->user(),
                $this->resolveReturnUrl($paymentOrder),
                $this->resolveNotifyUrl()
            );

            $paymentOrder->forceFill([
                'cf_order_id' => data_get($gatewayOrder, 'cf_order_id'),
                'payment_session_id' => data_get($gatewayOrder, 'payment_session_id'),
                'status' => 'checkout_ready',
                'gateway_response' => $gatewayOrder,
            ])->save();

            return redirect()->route('billing.cashfree.checkout', $paymentOrder);
        } catch (Throwable $exception) {
            $paymentOrder->forceFill([
                'status' => 'failed',
                'payment_message' => $exception->getMessage(),
            ])->save();

            return back()->withErrors([
                'pricing_plan_id' => $exception->getMessage(),
            ]);
        }
    }

    public function checkout(Request $request, PaymentOrder $paymentOrder): View|RedirectResponse
    {
        abort_unless($paymentOrder->user_id === $request->user()->id, 403);

        if ($paymentOrder->status === 'paid') {
            return redirect()
                ->route('billing.plans')
                ->with('status', 'Ye order pehle hi successful ho chuka hai.');
        }

        if (! filled($paymentOrder->payment_session_id)) {
            return redirect()
                ->route('billing.plans')
                ->withErrors(['pricing_plan_id' => 'Payment session create nahi ho paya. Dobara try karein.']);
        }

        return view('payments.cashfree-checkout', [
            'paymentOrder' => $paymentOrder->load('pricingPlan'),
            'checkoutMode' => app(CashfreeService::class)->checkoutMode(),
        ]);
    }

    public function cashfreeReturn(Request $request, PaymentOrder $paymentOrder, CashfreeService $cashfreeService, PremiumPurchaseService $purchaseService): View
    {
        abort_unless($paymentOrder->user_id === $request->user()->id, 403);

        $error = null;

        try {
            $gatewayOrder = $cashfreeService->fetchOrder($paymentOrder->order_id);
            $paymentOrder = $purchaseService->syncFromOrderFetch($paymentOrder, $gatewayOrder, $request->query())->load(['pricingPlan', 'user']);
        } catch (Throwable $exception) {
            $error = $exception->getMessage();
            $paymentOrder = $paymentOrder->fresh(['pricingPlan', 'user']);
        }

        return view('payments.cashfree-return', [
            'paymentOrder' => $paymentOrder,
            'error' => $error,
        ]);
    }

    public function cashfreeWebhook(Request $request, CashfreeService $cashfreeService, PremiumPurchaseService $purchaseService): JsonResponse
    {
        $rawBody = $request->getContent();
        $timestamp = $request->header('x-webhook-timestamp');
        $signature = $request->header('x-webhook-signature');

        if (! $cashfreeService->verifyWebhookSignature($rawBody, $timestamp, $signature)) {
            return response()->json(['status' => 'invalid_signature'], 400);
        }

        $payload = $request->json()->all();
        $orderId = (string) data_get($payload, 'data.order.order_id', '');

        $paymentOrder = PaymentOrder::query()->where('order_id', $orderId)->first();
        if (! $paymentOrder) {
            return response()->json(['status' => 'ignored'], 202);
        }

        $purchaseService->syncFromWebhook($paymentOrder, $payload);

        return response()->json(['status' => 'ok']);
    }

    protected function resolveReturnUrl(PaymentOrder $paymentOrder): string
    {
        $configured = trim((string) config('services.cashfree.return_url'));
        $default = route('billing.cashfree.return', $paymentOrder);

        if ($configured === '') {
            return $default;
        }

        return strtr($configured, [
            '{payment_order_id}' => (string) $paymentOrder->id,
            '{order_id}' => $paymentOrder->order_id,
        ]);
    }

    protected function resolveNotifyUrl(): string
    {
        return trim((string) config('services.cashfree.notify_url')) ?: route('billing.cashfree.webhook');
    }
}
