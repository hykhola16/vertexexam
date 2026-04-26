@php
    $brandName = data_get($branding, 'website_name', config('app.name', 'Vertex Exam'));
    $brandTagline = data_get($branding, 'website_tagline', 'AI Guided Prep');
    $brandInitial = data_get($branding, 'brand_initial', strtoupper(substr($brandName, 0, 1)));
    $logoUrl = data_get($branding, 'website_logo_url');
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>{{ $subjectLine }}</title>
</head>
<body style="margin:0;background:#f4f7fb;padding:28px 12px;font-family:Arial,Helvetica,sans-serif;color:#132133;">
    <div style="margin:0 auto;max-width:680px;border-radius:24px;background:#ffffff;border:1px solid #e2e8f0;overflow:hidden;">
        <div style="padding:24px 28px;background:#0f172a;color:#ffffff;">
            <div style="display:flex;align-items:center;gap:12px;">
                @if ($logoUrl)
                    <img src="{{ $logoUrl }}" alt="{{ $brandName }} logo" style="width:48px;height:48px;border-radius:16px;object-fit:cover;">
                @else
                    <div style="width:48px;height:48px;border-radius:16px;background:#f97316;color:#ffffff;display:flex;align-items:center;justify-content:center;font-size:20px;font-weight:700;">{{ $brandInitial }}</div>
                @endif
                <div>
                    <div style="font-size:18px;font-weight:700;">{{ $brandName }}</div>
                    <div style="margin-top:4px;font-size:11px;letter-spacing:0.22em;text-transform:uppercase;color:#fdba74;">{{ $brandTagline }}</div>
                </div>
            </div>
        </div>
        <div style="padding:28px;">
            <h1 style="margin:0 0 16px;font-size:26px;line-height:1.2;color:#0f172a;">{{ $subjectLine }}</h1>
            <div style="font-size:15px;line-height:1.8;color:#334155;white-space:pre-line;">{{ $bodyText }}</div>
        </div>
    </div>
</body>
</html>
