<?php

namespace App\Http\Controllers\Partner;

use App\Http\Controllers\Controller;
use App\Models\Partner;
use App\Models\PartnerAgreement;
use App\Models\PartnerPayout;
use App\Services\PartnerAgreementService;
use App\Services\PartnerAttributionService;
use App\Services\PartnerPricingService;
use App\Services\PartnerPayoutService;
use App\Services\Payments\UpgradeCatalogService;
use App\Services\PlatformSettingsService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class PartnerPortalController extends Controller
{
    public function landing(
        PlatformSettingsService $platformSettings,
        UpgradeCatalogService $upgradeCatalogService,
        PartnerPricingService $partnerPricingService,
    ): View
    {
        $partnerPricingSummaries = $upgradeCatalogService->subscriptionPlans()
            ->values()
            ->map(function ($plan) use ($partnerPricingService) {
                $partnerReferralPricing = $partnerPricingService->websitePriceForPlan($plan, [
                    'source' => 'partner_referral',
                    'state' => 'partner_referral',
                    'referral_code' => null,
                    'partner_id' => null,
                ]);

                return [
                    'slug' => $plan->slug,
                    'name' => $plan->name,
                    'billing_cycle_label' => $plan->billingCycleLabel(),
                    'mrp_amount' => (float) ($plan->price ?? 0),
                    'standard_amount' => (float) ($plan->discount_price ?? $plan->price ?? 0),
                    'referral_amount' => (float) ($partnerReferralPricing['final_amount'] ?? ($plan->discount_price ?? $plan->price ?? 0)),
                ];
            })
            ->values();

        return view('partner.landing', [
            'partnerSettings' => $platformSettings->section('partner'),
            'approvedPartnersCount' => Partner::query()->where('status', 'approved')->count(),
            'partnerPricingSummaries' => $partnerPricingSummaries,
        ]);
    }

    public function captureReferral(Request $request, string $referralCode, PartnerAttributionService $partnerAttributionService): RedirectResponse
    {
        $partner = Partner::query()
            ->where('referral_code', strtoupper(trim($referralCode)))
            ->whereIn('status', ['agreement_pending', 'pending_admin_review', 'approved'])
            ->firstOrFail();

        $partnerAttributionService->captureReferral($request, $partner);

        return redirect()
            ->route('register')
            ->with('status', 'Partner referral applied. Complete registration within 30 days to keep partner benefits active.')
            ->cookie(
                PartnerAttributionService::COOKIE_NAME,
                $partner->referral_code,
                PartnerAttributionService::COOKIE_MINUTES,
                '/',
                null,
                false,
                false,
                false,
                'lax'
            );
    }

    public function dashboard(
        Request $request,
        PlatformSettingsService $platformSettings,
        PartnerAgreementService $partnerAgreementService,
    ): View
    {
        /** @var Partner $partner */
        $partner = $request->user('partner');

        $referredUsersQuery = $partner->referredUsers()->with('user')->latest();
        $referredUsers = $referredUsersQuery->paginate(15);
        $commissions = $partner->commissions()->latest()->take(10)->get();
        $recentPayouts = $partner->payouts()->latest()->take(6)->get();
        $latestAgreement = $partner->agreements()->latest('agreement_version')->first();
        $openPayout = $partner->payouts()->whereIn('status', ['requested', 'processing'])->latest()->first();
        $needsAgreementSignature = $partnerAgreementService->needsSignature($partner);

        return view('partner.dashboard', [
            'partner' => $partner,
            'partnerSettings' => $platformSettings->section('partner'),
            'latestAgreement' => $latestAgreement,
            'needsAgreementSignature' => $needsAgreementSignature,
            'agreementPreviewUrl' => route('partner.agreement.preview'),
            'agreementDownloadUrl' => $partner->status === 'approved' && $partner->agreement_status === 'signed' && $latestAgreement?->pdf_path
                ? route('partner.agreement.download')
                : null,
            'openPayout' => $openPayout,
            'stats' => [
                'total_referrals' => $partner->referredUsers()->count(),
                'premium_users' => $partner->referredUsers()->where('status', 'premium')->count(),
                'trial_users' => $partner->referredUsers()->whereIn('status', ['trial_pending', 'trial'])->count(),
                'expired_referrals' => $partner->referredUsers()->where('status', 'expired_no_purchase')->count(),
                'total_earnings' => (float) $partner->commissions()->sum('commission_amount'),
                'pending_commissions' => (float) $partner->commissions()->where('status', 'pending')->sum('commission_amount'),
                'paid_amount' => (float) $partner->payouts()->where('status', 'paid')->sum('net_amount'),
            ],
            'referredUsers' => $referredUsers,
            'recentCommissions' => $commissions,
            'recentPayouts' => $recentPayouts,
            'maskedRows' => $referredUsers->through(function ($row) {
                $user = $row->user;
                $email = (string) ($user?->email ?? data_get($row->meta, 'masked_email', ''));
                $phone = (string) ($user?->phone ?? data_get($row->meta, 'masked_mobile', ''));

                return [
                    'name' => $user?->name ?? data_get($row->meta, 'display_name', 'Pending referral'),
                    'masked_email' => $this->maskEmail($email),
                    'masked_mobile' => $this->maskPhone($phone),
                    'status' => $row->status,
                    'plan' => strtoupper((string) ($user?->plan_type ?? 'trial')),
                    'registered_at' => optional($row->created_at)->toDateString(),
                    'last_active' => optional($user?->last_seen_at)->diffForHumans() ?? 'Never',
                ];
            }),
        ]);
    }

    public function requestWithdrawal(Request $request, PartnerPayoutService $partnerPayoutService): RedirectResponse
    {
        $data = $request->validate([
            'amount' => ['required', 'numeric', 'min:1'],
            'note' => ['nullable', 'string', 'max:1000'],
        ]);

        $partnerPayoutService->requestWithdrawal(
            $request->user('partner'),
            (float) $data['amount'],
            $data['note'] ?? null,
        );

        return back()->with('status', 'Withdrawal request submitted successfully.');
    }

    protected function maskEmail(string $email): string
    {
        $value = trim($email);
        if ($value === '' || ! str_contains($value, '@')) {
            return 'Not available';
        }

        [$left, $right] = explode('@', $value, 2);
        $visible = Str::substr($left, 0, min(3, strlen($left)));

        return $visible.'***@'.$right;
    }

    protected function maskPhone(string $phone): string
    {
        $digits = preg_replace('/\D+/', '', $phone);
        if (! $digits) {
            return 'Not available';
        }

        return substr($digits, 0, min(3, strlen($digits))).'***'.substr($digits, -3);
    }
}
