<?php

namespace App\Http\Controllers;

use App\Models\AiCoinPack;
use App\Models\PaymentOrder;
use App\Models\PaymentTransaction;
use App\Models\PricingPlan;
use App\Services\Payments\CashfreeService;
use App\Services\Payments\CoinWalletService;
use App\Services\Payments\UpgradeCatalogService;
use App\Services\Payments\UpgradePurchaseService;
use App\Services\PartnerPricingService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

class BillingController extends Controller
{
    public function index(
        Request $request,
        UpgradeCatalogService $catalogService,
        CoinWalletService $coinWalletService,
        PartnerPricingService $partnerPricingService,
    ): View
    {
        $user = $request->user();
        $partnerPricingState = $partnerPricingService->pricingStateForUser($user);
        $plans = $catalogService->subscriptionPlans()->map(
            fn (PricingPlan $plan) => $plan->setAttribute('partner_pricing', $partnerPricingService->websitePriceForPlan($plan, $partnerPricingState))
        );
        $androidSafeMode = $this->isAndroidSafeMode($request);

        return view('payments.plans', [
            'premiumPlans' => $plans,
            'coinPacks' => $catalogService->coinPacks(),
            'selectedPlanId' => (int) $request->integer('plan'),
            'selectedCoinPackId' => (int) $request->integer('coins'),
            'cashfreeEnabled' => app(CashfreeService::class)->configured(),
            'currentUser' => $user->loadMissing('aiCoinBalance'),
            'coinBalance' => $coinWalletService->balanceFor($user),
            'androidSafeMode' => $androidSafeMode,
            'partnerPricingState' => $partnerPricingState,
        ]);
    }

    public function history(Request $request): View
    {
        return view('payments.history', [
            'currentUser' => $request->user(),
            'transactions' => PaymentTransaction::query()
                ->with(['pricingPlan', 'aiCoinPack', 'paymentOrder'])
                ->where('user_id', $request->user()->id)
                ->latest('id')
                ->paginate(12),
        ]);
    }

    public function createCashfreeOrder(
        Request $request,
        CashfreeService $cashfreeService,
        UpgradePurchaseService $purchaseService,
        PartnerPricingService $partnerPricingService,
    ): RedirectResponse
    {
        if ($this->isAndroidSafeMode($request)) {
            return back()->withErrors([
                'pricing_plan_id' => 'Android app se digital purchases disabled hain. Plan status, refund, aur support details yahan available rahengi.',
            ]);
        }

        $data = $request->validate([
            'pricing_plan_id' => ['nullable', 'required_without:ai_coin_pack_id', 'exists:pricing_plans,id'],
            'ai_coin_pack_id' => ['nullable', 'required_without:pricing_plan_id', 'exists:ai_coin_packs,id'],
        ]);

        if (filled($data['pricing_plan_id'] ?? null) && filled($data['ai_coin_pack_id'] ?? null)) {
            return back()->withErrors([
                'pricing_plan_id' => 'Ek hi purchase type choose karein.',
            ]);
        }

        $context = [
            'checkout_context' => (string) session('upgrade.source', 'website'),
            'return_url' => session('upgrade.return_url'),
        ];
        $partnerPricingState = $partnerPricingService->pricingStateForUser($request->user());
        if (($partnerPricingState['source'] ?? null) === 'partner_referral') {
            $context['partner_referral_code'] = $partnerPricingState['referral_code'];
            $context['partner_id'] = $partnerPricingState['partner_id'];
            $context['partner_pricing_state'] = $partnerPricingState['state'];
        }

        if (filled($data['ai_coin_pack_id'] ?? null)) {
            $pack = AiCoinPack::query()
                ->whereKey($data['ai_coin_pack_id'])
                ->where('is_active', true)
                ->firstOrFail();

            if ((int) $pack->price <= 0) {
                return back()->withErrors([
                    'ai_coin_pack_id' => 'Selected coin pack ka amount valid nahi hai.',
                ]);
            }

            $paymentOrder = $purchaseService->reusablePendingOrder($request->user()->id, 'coins', $pack->id);
            if (! $paymentOrder || ! filled($paymentOrder->payment_session_id)) {
                $paymentOrder = $purchaseService->createOrderForCoinPack($request->user(), $pack, $context);
            }
        } else {
            $plan = PricingPlan::query()
                ->whereKey($data['pricing_plan_id'])
                ->where('is_active', true)
                ->firstOrFail();

            if ($plan->plan_type !== 'premium') {
                return back()->withErrors([
                    'pricing_plan_id' => 'Sirf premium subscription plans ke liye online payment supported hai.',
                ]);
            }

            $pricing = $partnerPricingService->websitePriceForPlan($plan, $partnerPricingState);
            $amount = (float) ($pricing['final_amount'] ?? ($plan->discount_price ?? $plan->price));
            if ($amount <= 0) {
                return back()->withErrors([
                    'pricing_plan_id' => 'Selected plan ka amount valid nahi hai.',
                ]);
            }

            $paymentOrder = $purchaseService->reusablePendingOrder($request->user()->id, 'subscription', $plan->id);
            if ($paymentOrder && (
                round((float) $paymentOrder->amount, 2) !== round($amount, 2)
                || (string) data_get($paymentOrder->meta, 'pricing_rule') !== (string) ($pricing['rule'] ?? '')
                || (string) data_get($paymentOrder->meta, 'partner_referral_code') !== (string) ($pricing['referral_code'] ?? '')
            )) {
                $paymentOrder = null;
            }
            if (! $paymentOrder || ! filled($paymentOrder->payment_session_id)) {
                $context['effective_amount'] = $amount;
                $context['pricing_rule'] = $pricing['rule'] ?? 'catalog_price';
                $context['pricing_label'] = $pricing['label'] ?? 'Featured plan price';
                $context['pricing_source'] = $pricing['source'] ?? 'default_discount';
                $context['pricing_base_amount'] = $pricing['base_amount'] ?? ($plan->discount_price ?? $plan->price);
                $context['pricing_savings_amount'] = $pricing['savings_amount'] ?? 0;
                $paymentOrder = $purchaseService->createOrderForPlan($request->user(), $plan, $context);
            }
        }

        if ($paymentOrder->status === 'checkout_ready' && filled($paymentOrder->payment_session_id) && $paymentOrder->expires_at?->isFuture()) {
            return redirect()->route('billing.cashfree.checkout', $paymentOrder);
        }

        try {
            $gatewayOrder = $cashfreeService->createOrder(
                $paymentOrder->load(['pricingPlan', 'aiCoinPack']),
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

            $purchaseService->markStatus($paymentOrder, 'checkout_ready');

            return redirect()->route('billing.cashfree.checkout', $paymentOrder);
        } catch (Throwable $exception) {
            Log::error('Cashfree checkout start failed.', [
                'payment_order_id' => $paymentOrder->id,
                'user_id' => $request->user()->id,
                'purchase_type' => $paymentOrder->purchase_type,
                'gateway' => $paymentOrder->gateway,
                'exception' => $exception,
            ]);

            $paymentOrder->forceFill([
                'status' => 'failed',
                'payment_message' => 'Payment could not be started. Please try again.',
            ])->save();

            $purchaseService->markStatus($paymentOrder, 'payment_failed');

            return back()->withErrors([
                'pricing_plan_id' => 'Payment could not be started. Please try again.',
            ]);
        }
    }

    public function checkout(Request $request, PaymentOrder $paymentOrder): View|RedirectResponse
    {
        abort_unless($paymentOrder->user_id === $request->user()->id, 403);

        if ($paymentOrder->status === 'paid') {
            return redirect()
                ->route('billing.history')
                ->with('status', 'Ye order pehle hi successful ho chuka hai.');
        }

        if (! filled($paymentOrder->payment_session_id)) {
            return redirect()
                ->route('billing.plans')
                ->withErrors(['pricing_plan_id' => 'Payment session create nahi ho paya. Dobara try karein.']);
        }

        return view('payments.cashfree-checkout', [
            'paymentOrder' => $paymentOrder->load(['pricingPlan', 'aiCoinPack']),
            'checkoutMode' => app(CashfreeService::class)->checkoutMode(),
        ]);
    }

    public function cashfreeReturn(Request $request, PaymentOrder $paymentOrder, CashfreeService $cashfreeService, UpgradePurchaseService $purchaseService): View
    {
        abort_unless($paymentOrder->user_id === $request->user()->id, 403);

        $error = null;

        try {
            $gatewayOrder = $cashfreeService->fetchOrder($paymentOrder->order_id);
            $paymentOrder = $purchaseService->syncFromOrderFetch($paymentOrder, $gatewayOrder, $request->query())->load(['pricingPlan', 'aiCoinPack', 'user', 'paymentTransaction']);
        } catch (Throwable $exception) {
            Log::warning('Cashfree return sync failed.', [
                'payment_order_id' => $paymentOrder->id,
                'user_id' => $request->user()->id,
                'gateway' => $paymentOrder->gateway,
                'exception' => $exception,
            ]);

            $error = 'Payment status could not be refreshed right now. Please check your order history in a moment.';
            $paymentOrder = $paymentOrder->fresh(['pricingPlan', 'aiCoinPack', 'user', 'paymentTransaction']);
        }

        return view('payments.cashfree-return', [
            'paymentOrder' => $paymentOrder,
            'error' => $error,
            'appReturnUrl' => $this->resolveAppReturnUrl($paymentOrder),
        ]);
    }

    public function cashfreeWebhook(Request $request, CashfreeService $cashfreeService, UpgradePurchaseService $purchaseService): JsonResponse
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
        $default = $this->publicRoute('billing.cashfree.return', $paymentOrder);

        if ($configured === '') {
            return $default;
        }

        $resolved = strtr($configured, [
            '{payment_order_id}' => (string) $paymentOrder->id,
            '{order_id}' => $paymentOrder->order_id,
        ]);

        return $this->isLoopbackUrl($resolved) ? $default : $resolved;
    }

    protected function resolveNotifyUrl(): string
    {
        $configured = trim((string) config('services.cashfree.notify_url'));
        $default = $this->publicRoute('billing.cashfree.webhook');

        if ($configured === '') {
            return $default;
        }

        return $this->isLoopbackUrl($configured) ? $default : $configured;
    }

    protected function resolveAppReturnUrl(PaymentOrder $paymentOrder): ?string
    {
        return data_get($paymentOrder->meta, 'return_url') ?: session('upgrade.return_url');
    }

    protected function publicRoute(string $name, mixed $parameters = []): string
    {
        $route = route($name, $parameters);
        $request = request();
        $root = $request?->getSchemeAndHttpHost();

        if (! $root || $this->isLoopbackHost((string) $request?->getHost())) {
            return $route;
        }

        return Str::replaceFirst(config('app.url'), $root, $route);
    }

    protected function isLoopbackUrl(string $url): bool
    {
        return $this->isLoopbackHost((string) parse_url($url, PHP_URL_HOST));
    }

    protected function isLoopbackHost(string $host): bool
    {
        $normalized = strtolower(trim($host));

        return in_array($normalized, ['127.0.0.1', 'localhost', '::1'], true);
    }

    protected function isAndroidSafeMode(Request $request): bool
    {
        return (string) $request->session()->get('upgrade.source') === 'android'
            || (string) $request->query('source') === 'android';
    }
}
