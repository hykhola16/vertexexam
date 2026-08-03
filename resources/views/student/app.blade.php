<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        @php
            /*
             * AWS Load Balancer HTTPS terminate karne ke baad Laravel ko
             * internal HTTP request mil sakti hai. Production mein branding
             * URLs ko HTTPS par normalize karna Mixed Content ko rokta hai.
             */
            $normalizeStudentAssetUrl = static function ($value) {
                if (! is_string($value) || trim($value) === '') {
                    return $value;
                }

                $value = trim($value);

                if (app()->environment('production')) {
                    return preg_replace('#^http://#i', 'https://', $value);
                }

                return $value;
            };

            $studentWebsiteLogoUrl = $normalizeStudentAssetUrl(
                data_get($platformBranding ?? [], 'website_logo_url')
            );

            $studentAppLogoUrl = $normalizeStudentAssetUrl(
                data_get($platformBranding ?? [], 'app_logo_url')
            );

            $studentFaviconUrl = $normalizeStudentAssetUrl(
                data_get($platformBranding ?? [], 'favicon_url')
            );

            /*
             * Favicon configured na ho to current request scheme wala
             * default logo use hoga, taki local HTTP dev break na ho.
             */
            if (! $studentFaviconUrl) {
                $studentFaviconUrl = asset('favicon-32x32.png');
            }

            $studentAppleTouchIconUrl = $normalizeStudentAssetUrl(asset('apple-touch-icon-180x180.png'));

            $studentBrandingPayload = [
                'website_name' => data_get(
                    $platformBranding ?? [],
                    'website_name',
                    'Vertex Exam'
                ),
                'app_name' => data_get(
                    $platformBranding ?? [],
                    'app_name',
                    'Vertex Exam'
                ),
                'website_logo_url' => $studentWebsiteLogoUrl,
                'app_logo_url' => $studentAppLogoUrl,
                'favicon_url' => $studentFaviconUrl,
            ];
        @endphp

        <meta charset="utf-8">
        <meta
            name="viewport"
            content="width=device-width, initial-scale=1, viewport-fit=cover"
        >
        <meta name="csrf-token" content="{{ csrf_token() }}">
        <meta name="student-api-base" content="{{ url('/student-api') }}">
        <meta name="theme-color" content="#EA580C">
        <meta name="msapplication-navbutton-color" content="#EA580C">
        <meta name="mobile-web-app-capable" content="yes">
        <meta name="apple-mobile-web-app-capable" content="yes">
        <meta
            name="apple-mobile-web-app-status-bar-style"
            content="black-translucent"
        >

        <title>
            {{ data_get($platformBranding ?? [], 'website_title', 'Vertex Exam') }}
        </title>

        <link
            rel="icon"
            type="image/png"
            sizes="32x32"
            href="{{ $studentFaviconUrl }}"
        >

        <link
            rel="apple-touch-icon"
            sizes="180x180"
            href="{{ $studentAppleTouchIconUrl }}"
        >

        <link
            rel="manifest"
            href="{{ asset('manifest.webmanifest') }}"
        >

        <script>
            (() => {
                const savedTheme = localStorage.getItem('theme') || 'light';
                document.documentElement.setAttribute(
                    'data-theme',
                    savedTheme
                );
            })();

            window.__VERTEX_STUDENT_BRANDING__ =
                {{ \Illuminate\Support\Js::from($studentBrandingPayload) }};
        </script>

        @viteReactRefresh
        @vite([
            'resources/css/app.css',
            'resources/js/student-app.jsx',
        ])
    </head>

    <body class="student-body">
        @include('partials.admin-impersonation-banner')

        <div
            id="student-app"
            @if (session('admin_impersonation.active'))
                class="pt-20"
            @endif
        ></div>
    </body>
</html>
