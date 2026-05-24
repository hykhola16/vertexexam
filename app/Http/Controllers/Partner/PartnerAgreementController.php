<?php

namespace App\Http\Controllers\Partner;

use App\Http\Controllers\Controller;
use App\Services\PartnerAgreementTemplateService;
use App\Services\PartnerAgreementService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class PartnerAgreementController extends Controller
{
    public function preview(Request $request, PartnerAgreementService $agreementService, PartnerAgreementTemplateService $templateService): View
    {
        $partner = $request->user('partner');
        $agreement = $agreementService->latestForPartner($partner);

        return view('partner.agreement-preview', [
            'agreementPreviewHtml' => $templateService->renderAgreementHtml(
                $partner,
                $agreement,
                'PREVIEW_CANONICAL_HASH',
                'PREVIEW_PDF_HASH'
            ),
        ]);
    }

    public function sendOtp(Request $request, PartnerAgreementService $agreementService): RedirectResponse
    {
        $agreementService->sendOtp($request->user('partner'));

        return back()->with('status', 'Agreement OTP sent successfully.');
    }

    public function verify(Request $request, PartnerAgreementService $agreementService): RedirectResponse
    {
        $data = $request->validate([
            'otp' => ['required', 'digits:6'],
        ]);

        $agreementService->verifyOtp(
            $request->user('partner'),
            $data['otp'],
            (string) $request->ip(),
            (string) $request->userAgent()
        );

        return back()->with('status', 'Partner agreement signed successfully. Your application is now submitted for admin review.');
    }

    public function download(Request $request, PartnerAgreementService $agreementService): StreamedResponse
    {
        $partner = $request->user('partner');
        $agreement = $agreementService->latestForPartner($partner);

        abort_unless(
            $partner->status === 'approved'
            && $partner->agreement_status === 'signed'
            && filled($agreement->pdf_path),
            403
        );

        return Storage::disk('public')->download(
            $agreement->pdf_path,
            sprintf('vertex-partner-agreement-%s-v%d.pdf', $partner->partner_uid, (int) $agreement->agreement_version)
        );
    }
}
