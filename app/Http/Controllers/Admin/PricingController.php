<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\PricingPlan;
use App\Services\ExamCatalogBridgeService;
use App\Services\PartnerPricingCatalogSyncService;
use App\Services\StudentDashboardCacheService;
use App\Services\Payments\UpgradeCatalogService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class PricingController extends Controller
{
    public function index(
        Request $request,
        ExamCatalogBridgeService $examCatalogBridge,
        UpgradeCatalogService $upgradeCatalogService,
    ): View
    {
        $plans = PricingPlan::query()->with('exam')->latest()->get();
        $plans->transform(function (PricingPlan $plan) use ($examCatalogBridge) {
            $plan->resolved_exam_name = $examCatalogBridge->resolveDisplayName($plan->exam_id);
            $plan->has_history = $plan->subscriptions()->exists()
                || $plan->paymentOrders()->exists()
                || $plan->paymentTransactions()->exists();

            return $plan;
        });

        $editingPlan = null;
        if ($request->filled('edit')) {
            $editingPlan = PricingPlan::query()->find($request->integer('edit'));
        }

        $activePremiumPlans = $upgradeCatalogService->subscriptionPlans()->values();
        $inactivePremiumPlans = $plans
            ->filter(fn (PricingPlan $plan) => $plan->plan_type === 'premium' && ! $plan->is_active)
            ->sortBy([
                ['duration_days', 'asc'],
                ['id', 'asc'],
            ])
            ->values();

        return view('admin.pricing.index', [
            'plans' => $plans,
            'activePremiumPlans' => $activePremiumPlans,
            'inactivePremiumPlans' => $inactivePremiumPlans,
            'exams' => $examCatalogBridge->allExams(),
            'editingPlan' => $editingPlan,
        ]);
    }

    public function store(
        Request $request,
        StudentDashboardCacheService $dashboardCache,
        PartnerPricingCatalogSyncService $partnerPricingCatalogSync,
    ): RedirectResponse
    {
        PricingPlan::create($this->validatedPayload($request));
        $partnerPricingCatalogSync->syncActiveCatalog();
        $dashboardCache->flushPricing();

        return back()->with('status', 'Pricing plan saved.');
    }

    public function update(
        Request $request,
        PricingPlan $pricingPlan,
        StudentDashboardCacheService $dashboardCache,
        PartnerPricingCatalogSyncService $partnerPricingCatalogSync,
    ): RedirectResponse
    {
        $pricingPlan->update($this->validatedPayload($request, $pricingPlan));
        $partnerPricingCatalogSync->syncActiveCatalog();
        $dashboardCache->flushPricing();

        return redirect()
            ->route('admin.pricing.index')
            ->with('status', 'Pricing plan updated.');
    }

    public function destroy(
        PricingPlan $pricingPlan,
        StudentDashboardCacheService $dashboardCache,
        PartnerPricingCatalogSyncService $partnerPricingCatalogSync,
    ): RedirectResponse
    {
        $hasHistory = $pricingPlan->subscriptions()->exists()
            || $pricingPlan->paymentOrders()->exists()
            || $pricingPlan->paymentTransactions()->exists();

        if ($hasHistory) {
            return back()->withErrors([
                'pricing_delete' => 'Is plan ke saath subscription/order/payment history judi hui hai. Delete ke bajay isse inactive karo.',
            ]);
        }

        $pricingPlan->delete();
        $partnerPricingCatalogSync->syncActiveCatalog();
        $dashboardCache->flushPricing();

        return back()->with('status', 'Pricing plan deleted.');
    }

    protected function validatedPayload(Request $request, ?PricingPlan $pricingPlan = null): array
    {
        $data = $request->validate([
            'exam_id' => ['nullable', 'exists:taxonomy_exams,id'],
            'name' => ['required', 'string'],
            'slug' => [
                'required',
                'string',
                Rule::unique('pricing_plans', 'slug')->ignore($pricingPlan?->id),
            ],
            'plan_type' => ['required', 'string'],
            'billing_cycle' => ['required', 'in:monthly,yearly,custom'],
            'price' => ['required', 'integer', 'min:0'],
            'discount_price' => ['nullable', 'integer', 'min:0'],
            'duration_days' => ['nullable', 'integer', 'min:1'],
            'features' => ['nullable', 'string'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $durationDays = match ($data['billing_cycle']) {
            'monthly' => 30,
            'yearly' => 365,
            default => isset($data['duration_days']) ? (int) $data['duration_days'] : null,
        };

        if (! $durationDays) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'duration_days' => 'Custom plan ke liye valid duration days dena zaroori hai.',
            ]);
        }

        return array_merge($data, [
            'duration_days' => $durationDays,
            'features' => collect(explode("\n", trim((string) ($data['features'] ?? ''))))->filter()->values()->all(),
            'is_active' => $request->boolean('is_active'),
        ]);
    }
}
