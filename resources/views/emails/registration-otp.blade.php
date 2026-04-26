@php
    $brandName = data_get($branding ?? [], 'website_name', config('app.name', 'Vertex Exam'));
    $tagline = data_get($branding ?? [], 'website_tagline', 'AI Guided Prep');
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>{{ $brandName }} Registration OTP</title>
</head>
<body style="margin:0;padding:24px;background:#f8fafc;font-family:Segoe UI,Arial,sans-serif;color:#0f172a;">
    <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="max-width:640px;margin:0 auto;background:#ffffff;border:1px solid #e2e8f0;border-radius:24px;overflow:hidden;">
        <tr>
            <td style="padding:28px 28px 18px;background:linear-gradient(135deg,#0f172a 0%,#1e293b 100%);">
                <div style="font-size:18px;font-weight:700;color:#ffffff;">{{ $brandName }}</div>
                <div style="margin-top:4px;font-size:11px;letter-spacing:0.24em;text-transform:uppercase;color:#fdba74;">{{ $tagline }}</div>
            </td>
        </tr>
        <tr>
            <td style="padding:28px;">
                <h2 style="margin:0 0 14px;font-size:24px;color:#0f172a;">Registration Verification</h2>
                <p style="margin:0 0 14px;font-size:15px;line-height:1.7;color:#334155;">Hi {{ $recipientName }}, use this OTP to complete your registration.</p>
                <div style="display:inline-block;padding:14px 22px;border-radius:18px;background:#fff7ed;border:1px solid #fdba74;font-size:28px;font-weight:700;letter-spacing:0.28em;color:#9a3412;">{{ $otp }}</div>
                <p style="margin:16px 0 0;font-size:14px;line-height:1.7;color:#64748b;">This OTP expires in 10 minutes. Do not share it with anyone.</p>
            </td>
        </tr>
    </table>
</body>
</html>
