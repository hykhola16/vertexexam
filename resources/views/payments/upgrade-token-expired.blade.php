<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <title>Secure Sign-In Link | Vertex Exam</title>
        @include('partials.theme-script')
        @viteReactRefresh
        @vite(['resources/css/app.css', 'resources/js/public-shell.js'])
    </head>
    <body class="student-shell student-body">
        <div class="mx-auto flex min-h-screen max-w-3xl items-center px-4 py-8">
            <section class="payment-shell-header w-full rounded-[36px] p-8 backdrop-blur-xl">
                <p class="payment-shell-kicker text-xs">Secure Upgrade Access</p>
                <h1 class="mt-4 text-3xl font-semibold text-white">Link unavailable</h1>
                <p class="payment-shell-copy mt-4 text-sm leading-7">{{ $reason }}</p>
                <div class="mt-8 flex flex-wrap gap-3">
                    <a href="{{ url('/') }}" class="secondary-cta">Back Home</a>
                </div>
            </section>
        </div>
    </body>
</html>
