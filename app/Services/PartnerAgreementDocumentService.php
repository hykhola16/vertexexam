<?php

namespace App\Services;

use App\Models\Partner;
use App\Models\PartnerAgreement;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Facades\Storage;

class PartnerAgreementDocumentService
{
    protected const CANONICAL_HASH_PLACEHOLDER = '__CANONICAL_HTML_HASH__';
    protected const PDF_HASH_PLACEHOLDER = '__PDF_FILE_HASH__';
    protected const PDF_HASH_VISIBLE_PLACEHOLDER = 'RECORDED_IN_DB_AFTER_RENDER';

    public function __construct(
        protected PartnerAgreementTemplateService $templateService,
    ) {
    }

    public function generateFor(Partner $partner, PartnerAgreement $agreement): array
    {
        $htmlWithPlaceholders = $this->templateService->renderAgreementHtml(
            $partner,
            $agreement,
            self::CANONICAL_HASH_PLACEHOLDER,
            self::PDF_HASH_PLACEHOLDER,
        );

        $canonicalHtmlHash = hash('sha256', $htmlWithPlaceholders);
        $pdfRenderHtml = str_replace(
            [self::CANONICAL_HASH_PLACEHOLDER, self::PDF_HASH_PLACEHOLDER],
            [$canonicalHtmlHash, self::PDF_HASH_VISIBLE_PLACEHOLDER],
            $htmlWithPlaceholders,
        );

        $finalPdfBinary = $this->renderHtmlPdf($pdfRenderHtml);
        $finalPdfHash = hash('sha256', $finalPdfBinary);
        $finalHtml = str_replace(
            [self::CANONICAL_HASH_PLACEHOLDER, self::PDF_HASH_PLACEHOLDER],
            [$canonicalHtmlHash, $finalPdfHash],
            $htmlWithPlaceholders,
        );

        $directory = sprintf('partner-agreements/%s', $partner->partner_uid);
        $pdfPath = sprintf('%s/agreement-v%d-%d.pdf', $directory, (int) $agreement->agreement_version, $agreement->id);
        $htmlPath = sprintf('%s/agreement-v%d-%d.html', $directory, (int) $agreement->agreement_version, $agreement->id);

        Storage::disk('public')->put($pdfPath, $finalPdfBinary);
        Storage::disk('public')->put($htmlPath, $finalHtml);

        return [
            'path' => $pdfPath,
            'html_path' => $htmlPath,
            'hash' => $finalPdfHash,
            'canonical_html_hash' => $canonicalHtmlHash,
        ];
    }

    protected function renderHtmlPdf(string $html): string
    {
        $pdf = Pdf::setOption([
            'isHtml5ParserEnabled' => true,
            'isPhpEnabled' => false,
            'isRemoteEnabled' => false,
            'defaultFont' => 'DejaVu Sans',
            'dpi' => 96,
            'isFontSubsettingEnabled' => true,
        ])->loadHTML($html);

        $pdf->setPaper('a4');

        return $pdf->output();
    }
}
