<?php

namespace App\Services;

use App\Models\Partner;
use App\Models\PartnerAgreement;
use Illuminate\Support\Facades\Blade;

class PartnerAgreementTemplateService
{
    public function __construct(
        protected PlatformSettingsService $platformSettings,
    ) {
    }

    public function defaultTemplateSource(): string
    {
        return (string) file_get_contents(resource_path('views/partner/agreement-template.blade.php'));
    }

    public function currentTemplateSource(): string
    {
        $override = (string) $this->platformSettings->get('partner.agreement_template_html', '');

        return trim($override) !== '' ? $override : $this->defaultTemplateSource();
    }

    public function usingCustomTemplate(): bool
    {
        return trim((string) $this->platformSettings->get('partner.agreement_template_html', '')) !== '';
    }

    public function saveTemplateSource(?string $source): void
    {
        $settings = $this->platformSettings->section('partner');
        $settings['agreement_template_html'] = trim((string) $source);
        $this->platformSettings->save('partner', $settings);
    }

    public function resetTemplateSource(): void
    {
        $settings = $this->platformSettings->section('partner');
        $settings['agreement_template_html'] = '';
        $this->platformSettings->save('partner', $settings);
    }

    public function renderAgreementHtml(
        Partner $partner,
        PartnerAgreement $agreement,
        string $agreementHash,
        ?string $pdfFileHash = null,
    ): string {
        $data = [
            'partner' => $partner,
            'agreement' => $agreement,
            'agreementVersion' => 'v'.(int) $agreement->agreement_version,
            'signedAt' => optional($agreement->signed_at ?: now())->timezone('Asia/Calcutta')->format('d M Y, h:i A'),
            'agreementHash' => $agreementHash,
            'pdfFileHash' => $pdfFileHash ?: 'PENDING_PDF_FILE_HASH',
            'maskedPan' => $partner->maskedPan() ?? 'Pending',
            'maskedMobile' => $this->maskPhone((string) $partner->phone),
            'maskedEmail' => $this->maskEmail((string) $partner->email),
            'ipAddress' => $agreement->ip_address ?: 'NA',
            'userAgent' => $agreement->user_agent ?: 'Unknown Device',
        ];

        if ($this->usingCustomTemplate()) {
            return Blade::render($this->currentTemplateSource(), $data, deleteCachedView: true);
        }

        return view('partner.agreement-template', $data)->render();
    }

    protected function maskEmail(string $email): string
    {
        $value = trim($email);
        if ($value === '' || ! str_contains($value, '@')) {
            return 'Not available';
        }

        [$left, $right] = explode('@', $value, 2);

        return substr($left, 0, min(2, strlen($left))).'****@'.$right;
    }

    protected function maskPhone(string $phone): string
    {
        $digits = preg_replace('/\D+/', '', $phone);
        if (! $digits) {
            return 'Not available';
        }

        return substr($digits, 0, min(3, strlen($digits))).'****'.substr($digits, -3);
    }
}
