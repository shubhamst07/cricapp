<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="dark">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, maximum-scale=1, user-scalable=no">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="theme-color" content="#0f172a">
    <meta name="mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">

    <title>@yield('title', 'CricApp Live Broadcast')</title>

    <!-- Non-blocking Fonts -->
    <link rel="preconnect" href="https://fonts.bunny.net" crossorigin>
    <link href="https://fonts.bunny.net/css?family=figtree:400,500,600,700,800,900&display=swap" rel="stylesheet" media="print" onload="this.media='all'" />
    <noscript><link href="https://fonts.bunny.net/css?family=figtree:400,500,600,700,800,900&display=swap" rel="stylesheet" /></noscript>

    <!-- Agora RTC SDK v4 for Reliable 5G/Wi-Fi Multi-Camera Streaming -->
    <script src="https://download.agora.io/sdk/release/AgoraRTC_N-4.20.0.js"></script>

    <!-- Vite Assets (includes cric-webrtc-client.js) -->
    @vite(['resources/css/app.css', 'resources/js/app.jsx'])

    <!-- Global Config for WebRTC / Broadcast Client -->
    <script>
        window.CRIC_SIGNALING_URL = '{{ config("services.signaling.url", "") }}';
        window.CRIC_TURN_URLS = '{{ config("services.signaling.turn_urls", "") }}';
        window.CRIC_TURN_USERNAME = '{{ config("services.signaling.turn_username", "") }}';
        window.CRIC_TURN_PASSWORD = '{{ config("services.signaling.turn_password", "") }}';
    </script>

    @stack('head')
</head>
<body class="font-sans antialiased bg-slate-950 text-slate-100 min-h-screen overflow-x-hidden" x-data="{ dark: true }">
    <!-- PWA Service Worker -->
    @if(config('app.env') !== 'local')
        <script>
            if ('serviceWorker' in navigator) {
                window.addEventListener('load', () => {
                    navigator.serviceWorker.register('/sw.js').catch(() => {});
                });
            }
        </script>
    @endif

    @yield('content')

    @stack('scripts')

    <!-- Global Error Handler -->
    <script>
        window.addEventListener('error', (e) => {
            console.error('Global error:', e.error);
        });
        window.addEventListener('unhandledrejection', (e) => {
            console.error('Unhandled rejection:', e.reason);
        });
    </script>
</body>
</html>