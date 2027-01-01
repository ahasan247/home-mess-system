<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="theme-color" content="#0f766e">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'Home Mess') | Home Mess System</title>
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-status-bar-style" content="default">
    <meta name="apple-mobile-web-app-title" content="Home Mess">
    <link rel="manifest" href="{{ asset('manifest.webmanifest') }}?v=20270101-1" crossorigin="use-credentials">
    <link rel="icon" href="{{ asset('assets/icons/icon-192.png') }}" type="image/png" sizes="192x192">
    <link rel="apple-touch-icon" href="{{ asset('assets/icons/apple-touch-icon.png') }}">
    <link rel="stylesheet" href="{{ asset('assets/css/app.css') }}?v=20261230-3">
</head>
<body>
    @yield('content')
    @yield('scripts')
    <script src="{{ asset('assets/js/navigation.js') }}?v=20261230-3" defer></script>
    <script src="{{ asset('assets/js/pwa.js') }}?v=20261230-3"
        data-home-mess-pwa
        data-sw-url="{{ asset('sw.js') }}"
        data-scope-url="{{ rtrim(url('/'), '/') }}/"
        defer></script>
</body>
</html>
