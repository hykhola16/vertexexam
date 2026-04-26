@php
    $brandName = data_get($branding ?? [], 'website_name', config('app.name', 'Vertex Exam'));
    $tagline = data_get($branding ?? [], 'website_tagline', 'AI Guided Prep');
    $logoUrl = $inlineLogoSrc ?? data_get($branding ?? [], 'website_logo_url');
    $brandInitial = data_get($branding ?? [], 'brand_initial', strtoupper(substr($brandName, 0, 1)));
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>{{ $brandName }} SMTP Test</title>
</head>
<body style="margin:0;padding:24px;background:#f8fafc;font-family:Segoe UI,Arial,sans-serif;color:#0f172a;">
    <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="max-width:640px;margin:0 auto;background:#ffffff;border:1px solid #e2e8f0;border-radius:24px;overflow:hidden;">
        <tr>
            <td style="padding:28px 28px 18px;background:linear-gradient(135deg,#0f172a 0%,#1e293b 100%);">
                <table role="presentation" cellspacing="0" cellpadding="0">
                    <tr>
                        <td style="vertical-align:middle;">
                            @if ($logoUrl)
                                <img src="{{ $logoUrl }}" alt="{{ $brandName }} logo" width="56" height="56" style="display:block;width:56px;height:56px;border-radius:18px;object-fit:cover;">
                            @else
                                <div style="width:56px;height:56px;border-radius:18px;background:#f97316;color:#ffffff;font-size:24px;font-weight:700;line-height:56px;text-align:center;">{{ $brandInitial }}</div>
                            @endif
                        </td>
                        <td style="padding-left:14px;vertical-align:middle;">
                            <div style="font-size:18px;font-weight:700;color:#ffffff;">{{ $brandName }}</div>
                            <div style="margin-top:4px;font-size:11px;letter-spacing:0.24em;text-transform:uppercase;color:#fdba74;">{{ $tagline }}</div>
                        </td>
                    </tr>
                </table>
            </td>
        </tr>
        <tr>
            <td style="padding:28px;">
                <h2 style="margin:0 0 14px;font-size:24px;line-height:1.3;color:#0f172a;">SMTP Test Mail</h2>
                <p style="margin:0 0 14px;font-size:15px;line-height:1.7;color:#334155;">{{ $messageText }}</p>
                <p style="margin:0;font-size:14px;line-height:1.7;color:#64748b;">If you received this message, the SMTP configuration is working and the brand logo is being used inside the email template.</p>
            </td>
        </tr>
    </table>
</body>
</html>
