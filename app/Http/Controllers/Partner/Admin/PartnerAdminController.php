<?php

namespace App\Http\Controllers\Partner\Admin;

use App\Http\Controllers\Controller;
use App\Models\Partner;
use App\Models\PartnerAgreement;
use App\Models\PartnerAuditLog;
use App\Models\PartnerCommission;
use App\Models\PartnerPayout;
use App\Models\PartnerRegistrationVerification;
use App\Services\PartnerAgreementService;
use App\Services\PartnerAgreementTemplateService;
use App\Services\PartnerClawbackService;
use App\Services\PartnerPayoutService;
use App\Services\PlatformSettingsService;
use App\Services\StudentDashboardCacheService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class PartnerAdminController extends Controller
{
    protected const APPLICATION_STATUSES = ['pending_admin_review', 'hold'];

    public function dashboard(): View
    {
        return view('partner.admin.dashboard', [
            'stats' => [
                'pending_applications' => Partner::query()->whereIn('status', self::APPLICATION_STATUSES)->count(),
                'approved_partners' => Partner::query()->where('status', 'approved')->count(),
                'held_partners' => Partner::query()->where('status', 'hold')->count(),
                'suspicious_partners' => Partner::query()->where('fraud_status', '!=', 'clean')->count(),
                'pending_commissions' => PartnerCommission::query()->where('status', 'pending')->sum('commission_amount'),
                'requested_payouts' => PartnerPayout::query()->where('status', 'requested')->sum('net_amount'),
            ],
            'recentApplications' => Partner::query()->whereIn('status', self::APPLICATION_STATUSES)->latest()->take(8)->get(),
            'recentAuditLogs' => PartnerAuditLog::query()->with(['partner', 'admin'])->latest()->take(12)->get(),
        ]);
    }

    public function applications(Request $request): View
    {
        $applications = Partner::query()
            ->whereIn('status', self::APPLICATION_STATUSES)
            ->when($request->filled('status'), fn ($query) => $query->where('status', $request->string('status')))
            ->latest()
            ->paginate(15)
            ->withQueryString();

        return view('partner.admin.applications', [
            'applications' => $applications,
        ]);
    }

    public function partners(Request $request): View
    {
        $partners = Partner::query()
            ->when($request->filled('status'), fn ($query) => $query->where('status', $request->string('status')))
            ->when($request->filled('search'), function ($query) use ($request) {
                $term = trim((string) $request->string('search'));
                $query->where(function ($builder) use ($term) {
                    $builder->where('name', 'like', "%{$term}%")
                        ->orWhere('email', 'like', "%{$term}%")
                        ->orWhere('referral_code', 'like', "%{$term}%")
                        ->orWhere('partner_uid', 'like', "%{$term}%");
                });
            })
            ->latest()
            ->paginate(15)
            ->withQueryString();

        return view('partner.admin.partners', [
            'partners' => $partners,
        ]);
    }

    public function showPartner(Partner $partner): View
    {
        return view('partner.admin.partner-show', [
            'partner' => $partner->load(['agreements', 'payouts', 'commissions', 'referredUsers.user']),
            'latestVerification' => PartnerRegistrationVerification::query()->where('email', $partner->email)->latest()->first(),
        ]);
    }

    public function commissions(Request $request): View
    {
        $commissions = PartnerCommission::query()
            ->with(['partner', 'user'])
            ->when($request->filled('status'), fn ($query) => $query->where('status', $request->string('status')))
            ->latest()
            ->paginate(15)
            ->withQueryString();

        return view('partner.admin.commissions', compact('commissions'));
    }

    public function payouts(Request $request): View
    {
        $payouts = PartnerPayout::query()
            ->with('partner')
            ->when($request->filled('status'), fn ($query) => $query->where('status', $request->string('status')))
            ->latest()
            ->paginate(15)
            ->withQueryString();

        return view('partner.admin.payouts', compact('payouts'));
    }

    public function updateCommissionStatus(Request $request, PartnerCommission $partnerCommission, PartnerPayoutService $partnerPayoutService): RedirectResponse
    {
        $data = $request->validate([
            'status' => ['required', 'in:approved,rejected,suspicious_hold'],
            'admin_note' => ['nullable', 'string', 'max:2000'],
        ]);

        $partnerPayoutService->updateCommissionStatus(
            $partnerCommission,
            $data['status'],
            $request->user(),
            $data['admin_note'] ?? null,
            $request->ip(),
            (string) $request->userAgent(),
        );

        return back()->with('status', 'Commission status updated.');
    }

    public function reverseCommission(Request $request, PartnerCommission $partnerCommission, PartnerClawbackService $partnerClawbackService): RedirectResponse
    {
        $data = $request->validate([
            'reason' => ['required', 'string', 'max:255'],
        ]);

        $partnerClawbackService->reverseCommission($partnerCommission, $data['reason'], [
            'source' => 'partner_admin_manual',
            'admin_id' => $request->user()?->id,
        ]);

        return back()->with('status', 'Commission reversed successfully.');
    }

    public function processPayout(Request $request, PartnerPayout $partnerPayout, PartnerPayoutService $partnerPayoutService): RedirectResponse
    {
        $data = $request->validate([
            'status' => ['required', 'in:paid,rejected'],
            'tds_percentage' => ['required', 'numeric', 'min:0', 'max:100'],
            'transaction_reference' => ['nullable', 'string', 'max:255'],
            'admin_note' => ['nullable', 'string', 'max:2000'],
        ]);

        $partnerPayoutService->processPayout(
            $partnerPayout,
            $data['status'],
            (float) $data['tds_percentage'],
            $data['transaction_reference'] ?? null,
            $data['admin_note'] ?? null,
            $request->user(),
            $request->ip(),
            (string) $request->userAgent(),
        );

        return back()->with('status', 'Payout processed successfully.');
    }

    public function settings(PlatformSettingsService $platformSettings): View
    {
        return view('partner.admin.settings', [
            'settings' => $platformSettings->section('partner'),
        ]);
    }

    public function updateSettings(
        Request $request,
        PlatformSettingsService $platformSettings,
        PartnerAgreementService $partnerAgreementService,
        StudentDashboardCacheService $dashboardCache,
    ): RedirectResponse
    {
        $currentSettings = $platformSettings->section('partner');
        $data = $request->validate([
            'half_yearly_mrp' => ['required', 'integer', 'min:0'],
            'yearly_mrp' => ['required', 'integer', 'min:0'],
            'half_yearly_standard_price' => ['required', 'integer', 'min:0'],
            'yearly_standard_price' => ['required', 'integer', 'min:0'],
            'half_yearly_referral_price' => ['required', 'integer', 'min:0'],
            'yearly_referral_price' => ['required', 'integer', 'min:0'],
            'half_yearly_commission_amount' => ['required', 'numeric', 'min:0'],
            'yearly_commission_amount' => ['required', 'numeric', 'min:0'],
            'default_commission_percentage' => ['required', 'numeric', 'min:0', 'max:100'],
            'default_tds_percentage' => ['required', 'numeric', 'min:0', 'max:100'],
            'minimum_withdrawal' => ['required', 'integer', 'min:0'],
            'current_agreement_version' => ['required', 'integer', 'min:1'],
        ]);

        if (
            (int) $data['half_yearly_standard_price'] > (int) $data['half_yearly_mrp']
            || (int) $data['half_yearly_referral_price'] > (int) $data['half_yearly_standard_price']
            || (int) $data['yearly_standard_price'] > (int) $data['yearly_mrp']
            || (int) $data['yearly_referral_price'] > (int) $data['yearly_standard_price']
        ) {
            return back()
                ->withErrors(['half_yearly_standard_price' => 'Referral price <= standard price <= MRP hona chahiye for both plans.'])
                ->withInput();
        }

        $platformSettings->save('partner', $data);
        $dashboardCache->flushPricing();

        if ((int) ($currentSettings['current_agreement_version'] ?? 1) !== (int) $data['current_agreement_version']) {
            $partnerAgreementService->syncAllPartnersToCurrentVersion((int) $data['current_agreement_version']);
        }

        return back()->with('status', 'Partner settings updated.');
    }

    public function agreements(Request $request, PartnerAgreementTemplateService $partnerAgreementTemplateService): View
    {
        $agreements = PartnerAgreement::query()
            ->with('partner')
            ->latest()
            ->paginate(15)
            ->withQueryString();

        return view('partner.admin.agreements', [
            'agreements' => $agreements,
            'templateSource' => $partnerAgreementTemplateService->currentTemplateSource(),
            'usingCustomTemplate' => $partnerAgreementTemplateService->usingCustomTemplate(),
        ]);
    }

    public function updateAgreementTemplate(Request $request, PartnerAgreementTemplateService $partnerAgreementTemplateService): RedirectResponse
    {
        $data = $request->validate([
            'agreement_template_html' => ['nullable', 'string'],
            'reset_template' => ['nullable', 'boolean'],
        ]);

        if ((bool) ($data['reset_template'] ?? false)) {
            $partnerAgreementTemplateService->resetTemplateSource();

            return back()->with('status', 'Partner agreement template reset to default.');
        }

        $partnerAgreementTemplateService->saveTemplateSource($data['agreement_template_html'] ?? '');

        return back()->with('status', 'Partner agreement template updated.');
    }

    public function fraud(Request $request): View
    {
        $partners = Partner::query()
            ->where('fraud_status', '!=', 'clean')
            ->orWhere('status', 'hold')
            ->latest()
            ->paginate(15)
            ->withQueryString();

        return view('partner.admin.fraud', compact('partners'));
    }

    public function updateStatus(Request $request, Partner $partner): RedirectResponse
    {
        $data = $request->validate([
            'status' => ['required', 'in:agreement_pending,pending_admin_review,approved,hold,rejected,suspended'],
            'fraud_status' => ['nullable', 'in:clean,suspicious_hold,blocked,admin_review'],
            'admin_note' => ['nullable', 'string', 'max:2000'],
        ]);

        if ($data['status'] === 'approved' && $partner->agreement_status !== 'signed') {
            return back()->withErrors([
                'status' => 'Partner agreement must be signed before approval.',
            ]);
        }

        $partner->fill([
            'status' => $data['status'],
            'fraud_status' => $data['fraud_status'] ?? $partner->fraud_status,
            'approved_at' => $data['status'] === 'approved' ? now() : $partner->approved_at,
            'rejected_at' => $data['status'] === 'rejected' ? now() : $partner->rejected_at,
            'suspended_at' => $data['status'] === 'suspended' ? now() : $partner->suspended_at,
        ])->save();

        PartnerAuditLog::create([
            'partner_id' => $partner->id,
            'admin_id' => $request->user()?->id,
            'actor_type' => 'admin',
            'action' => 'status_updated',
            'ip_address' => $request->ip(),
            'user_agent' => (string) $request->userAgent(),
            'payload' => [
                'status' => $data['status'],
                'fraud_status' => $data['fraud_status'] ?? $partner->fraud_status,
                'admin_note' => $data['admin_note'] ?? null,
            ],
        ]);

        return back()->with('status', 'Partner application updated.');
    }

    public function updateKycStatus(Request $request, Partner $partner): RedirectResponse
    {
        $data = $request->validate([
            'kyc_status' => ['required', 'in:pending,verified,hold,rejected'],
            'admin_note' => ['nullable', 'string', 'max:2000'],
        ]);

        $partner->forceFill([
            'kyc_status' => $data['kyc_status'],
            'kyc_verified_at' => $data['kyc_status'] === 'verified' ? now() : null,
        ])->save();

        PartnerAuditLog::query()->create([
            'partner_id' => $partner->id,
            'admin_id' => $request->user()?->id,
            'actor_type' => 'admin',
            'action' => 'kyc_status_updated',
            'ip_address' => $request->ip(),
            'user_agent' => (string) $request->userAgent(),
            'payload' => [
                'kyc_status' => $data['kyc_status'],
                'admin_note' => $data['admin_note'] ?? null,
            ],
        ]);

        return back()->with('status', 'Partner KYC status updated.');
    }
}
