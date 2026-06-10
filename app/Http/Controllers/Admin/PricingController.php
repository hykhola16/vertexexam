<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\PricingPlan;
use App\Services\ExamCatalogBridgeService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class PricingController extends Controller
{
    public function index(Request $request, ExamCatalogBridgeService $examCatalogBridge): View
    {
        $plans = PricingPlan::query()->with('exam')->latest()->get();
        $plans->transform(function (PricingPlan $plan) use ($examCatalogBridge) {
            $plan->resolved_exam_name = $examCatalogBridge->resolveDisplayName($plan->exam_id);
            $plan->has_history = $plan->subscriptions()->exists()
                || $plan->paymentOrders()->exists()
                || $plan->paymentTransactions()->exists();

            return $plan;
        });

        $featuredSlugs = ['premium-half-yearly-pack', 'premium-1-year-pack'];
        $editingPlan = null;
        if ($request->filled('edit')) {
            $editingPlan = PricingPlan::query()->find($request->integer('edit'));
        }

        return view('admin.pricing.index', [
            'plans' => $plans,
            'featuredPlans' => $plans->filter(fn (PricingPlan $plan) => in_array($plan->slug, $featuredSlugs, true))->values(),
            'legacyPlans' => $plans->filter(fn (PricingPlan $plan) => in_array($plan->slug, ['premium-30-day-pack', 'premium-90-day-pack'], true))->values(),
            'exams' => $examCatalogBridge->allExams(),
            'editingPlan' => $editingPlan,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        PricingPlan::create($this->validatedPayload($request));

        return back()->with('status', 'Pricing plan saved.');
    }

    public function update(Request $request, PricingPlan $pricingPlan): RedirectResponse
    {
        $pricingPlan->update($this->validatedPayload($request, $pricingPlan));

        return redirect()
            ->route('admin.pricing.index')
            ->with('status', 'Pricing plan updated.');
    }

    public function destroy(PricingPlan $pricingPlan): RedirectResponse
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
