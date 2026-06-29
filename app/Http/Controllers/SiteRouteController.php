<?php

namespace App\Http\Controllers;

use App\Services\FooterPageService;
use App\Services\PartnerPricingService;
use App\Services\Payments\UpgradeCatalogService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class SiteRouteController extends Controller
{
    public function home(
        Request $request,
        FooterPageService $footerPageService,
        UpgradeCatalogService $upgradeCatalogService,
        PartnerPricingService $partnerPricingService,
    ): View
    {
        $user = $request->user();
        $partnerPricingState = $partnerPricingService->pricingStateForUser($user);
        $landingPlans = $upgradeCatalogService->subscriptionPlans()
            ->map(fn ($plan) => [
                'id' => $plan->id,
                'slug' => $plan->slug,
                'name' => $plan->name,
                'billing_cycle' => $plan->billing_cycle,
                'billing_cycle_label' => $plan->billingCycleLabel(),
                'duration_days' => $plan->duration_days,
                'duration_label' => $plan->durationLabel(),
                'price' => (float) $plan->price,
                'discount_price' => (float) ($plan->discount_price ?? $plan->price),
                'features' => array_values(array_filter((array) ($plan->features ?? []))),
                'partner_pricing' => $partnerPricingService->websitePriceForPlan($plan, $partnerPricingState),
            ])
            ->values();

        return view('welcome', [
            'supportFooterPages' => $footerPageService->footerPagesForSection('support'),
            'legalFooterPages' => $footerPageService->footerPagesForSection('legal'),
            'footerPageUrlResolver' => fn ($page) => $footerPageService->resolvePublicUrl($page),
            'landingPlans' => $landingPlans,
            'askViniEnabled' => (bool) config('vini.enabled', true),
            'partnerPricingState' => $partnerPricingState,
        ]);
    }

    public function health(): JsonResponse
    {
        return response()->json([
            'status' => 'ok',
            'service' => 'vertexexam',
        ]);
    }

    public function jobsAdminHome(): RedirectResponse
    {
        return redirect()->route('jobs.admin.dashboard');
    }

    public function partnerAdminHome(Request $request): RedirectResponse
    {
        $user = $request->user();

        if (! $user) {
            return redirect()->route('partner.admin.login');
        }

        return $user->isAdmin()
            ? redirect()->route('partner.admin.dashboard')
            : redirect()->route('student.app');
    }

    public function adminHome(Request $request): RedirectResponse
    {
        $user = $request->user();

        if (! $user) {
            return redirect()->route('admin.login');
        }

        return $user->isAdmin()
            ? redirect()->route('admin.dashboard')
            : redirect()->route('student.app');
    }

    public function dashboard(Request $request): RedirectResponse
    {
        return $request->user()?->isAdmin()
            ? redirect()->route('admin.dashboard')
            : redirect()->route('student.app');
    }

    public function taxonomyV2(Request $request, ?string $path = null): RedirectResponse
    {
        $target = '/admin/taxonomy'.($path ? '/'.$path : '');

        if ($request->getQueryString()) {
            $target .= '?'.$request->getQueryString();
        }

        return redirect($target);
    }

    public function legacyAdminRedirect(Request $request): RedirectResponse
    {
        $target = (string) $request->route('target');
        $status = $request->route('status');

        $redirect = redirect()->route($target);

        if (filled($status)) {
            $redirect->with('status', $status);
        }

        return $redirect;
    }
}
