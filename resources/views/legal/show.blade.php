<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="csrf-token" content="{{ csrf_token() }}">
        <title>{{ $pageTitle }}</title>
        @if (data_get($platformBranding ?? [], 'favicon_url'))
            <link rel="icon" type="image/png" href="{{ data_get($platformBranding, 'favicon_url') }}">
        @endif
        @viteReactRefresh
        @vite(['resources/css/app.css', 'resources/js/public-shell.js'])
    </head>
    <body>
        {!! $footerPage->html_content !!}
    </body>
</html>
