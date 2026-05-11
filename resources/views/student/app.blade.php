<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
        <meta name="csrf-token" content="{{ csrf_token() }}">
        <meta name="student-api-base" content="{{ url('/student-api') }}">
        <meta name="theme-color" content="#EA580C">
        <meta name="msapplication-navbutton-color" content="#EA580C">
        <meta name="mobile-web-app-capable" content="yes">
        <meta name="apple-mobile-web-app-capable" content="yes">
        <meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
        <title>{{ data_get($platformBranding ?? [], 'website_title', 'Vertex Exam') }}</title>
        @if (data_get($platformBranding ?? [], 'favicon_url'))
            <link rel="icon" type="image/png" href="{{ data_get($platformBranding, 'favicon_url') }}">
        @endif
        <link rel="manifest" href="{{ asset('manifest.webmanifest') }}">
        @php
            $studentBrandingPayload = [
                'website_name' => data_get($platformBranding ?? [], 'website_name', 'Vertex Exam'),
                'app_name' => data_get($platformBranding ?? [], 'app_name', 'Vertex Exam'),
                'website_logo_url' => data_get($platformBranding ?? [], 'website_logo_url'),
                'app_logo_url' => data_get($platformBranding ?? [], 'app_logo_url'),
                'favicon_url' => data_get($platformBranding ?? [], 'favicon_url'),
            ];
        @endphp
        <script>
            (() => {
                const savedTheme = localStorage.getItem('theme') || 'light';
                document.documentElement.setAttribute('data-theme', savedTheme);
            })();
            window.__VERTEX_STUDENT_BRANDING__ = {{ \Illuminate\Support\Js::from($studentBrandingPayload) }};
        </script>
        @viteReactRefresh
        @vite(['resources/css/app.css', 'resources/js/student-app.jsx'])
    </head>
    <body class="student-body">
        @include('partials.admin-impersonation-banner')
        <div id="student-app" @if (session('admin_impersonation.active')) class="pt-20" @endif></div>
    </body>
</html>
