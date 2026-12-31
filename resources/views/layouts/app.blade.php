@php
    $decodeSeo = static fn (string $val): string => html_entity_decode(trim($val), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    $cleanTitle = static function (string $title): string {
        $stripped = trim((string) preg_replace('/\s*[-–|]\s*Laravel\s*$/i', '', $title));
        return $stripped !== '' ? $stripped : 'CricApp – Live Cricket Scores & News';
    };
    $cleanCanonical = static function (string $url): string {
        $clean = strtok(trim($url), '?#');
        return $clean !== false && $clean !== '' ? $clean : url()->current();
    };
    $seoTitle = $cleanTitle($decodeSeo($__env->yieldContent('title', 'CricApp – Live Cricket Scores & News')));
    $seoDesc = $decodeSeo($__env->yieldContent('meta_description', 'Watch live international and local cricket scores, ball-by-ball commentary, detailed scorecards, cricket news stories, turf ground bookings, and verified umpires on CricApp.in.'));
    $seoCanonical = $cleanCanonical($decodeSeo($__env->yieldContent('canonical', url()->current())));
    $seoRobots = $decodeSeo($__env->yieldContent('robots', 'index, follow, max-image-preview:large'));
    $seoOgType = $decodeSeo($__env->yieldContent('og_type', 'website'));
    $seoImage = $decodeSeo($__env->yieldContent('og_image', url('/icons/icon-512x512.png')));
    $adsenseClientId = config('services.adsense.client_id');
    $googleSiteVerification = config('services.google.site_verification');
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="dark">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="csrf-token" content="{{ csrf_token() }}">

        <title>{{ $seoTitle }}</title>
        <meta name="description" content="{{ $seoDesc }}">
        <meta name="robots" content="{{ $seoRobots }}">
        <link rel="canonical" href="{{ $seoCanonical }}">
        @if($googleSiteVerification)
            <meta name="google-site-verification" content="{{ $googleSiteVerification }}">
        @endif
        <meta name="p:domain_verify" content="d27f1dab4f1097be198ea72c58f63db3"/>

        <!-- Open Graph & Social SEO -->
        <meta property="og:site_name" content="CricApp.in">
        <meta property="og:type" content="{{ $seoOgType }}">
        <meta property="og:title" content="{{ $seoTitle }}">
        <meta property="og:description" content="{{ $seoDesc }}">
        <meta property="og:url" content="{{ $seoCanonical }}">
        <meta property="og:image" content="{{ $seoImage }}">
        <meta name="twitter:card" content="summary_large_image">
        <meta name="twitter:title" content="{{ $seoTitle }}">
        <meta name="twitter:description" content="{{ $seoDesc }}">
        <meta name="twitter:image" content="{{ $seoImage }}">
        @stack('meta')

        <!-- Structured Data (JSON-LD) -->
        @hasSection('schema')
            @yield('schema')
        @else
            <script type="application/ld+json">{!! json_encode([
                '@context' => 'https://schema.org',
                '@type' => 'WebSite',
                'name' => 'CricApp.in',
                'url' => rtrim(config('app.url', 'https://www.cricapp.in'), '/'),
                'description' => $seoDesc,
                'publisher' => [
                    '@type' => 'Organization',
                    'name' => 'CricApp.in',
                    'url' => rtrim(config('app.url', 'https://www.cricapp.in'), '/'),
                    'sameAs' => [
                        'https://www.youtube.com/@cricapp-07',
                        'https://www.instagram.com/cricapp.in/',
                        'https://www.facebook.com/profile.php?id=61596795070557',
                    ],
                    'logo' => [
                        '@type' => 'ImageObject',
                        'url' => url('/icons/icon-512x512.png'),
                    ],
                ],
            ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) !!}</script>
        @endif

        <!-- PWA & Mobile App Meta Tags -->
        <link rel="alternate" type="application/rss+xml" title="CricApp.in - Cricket News &amp; Match Reports" href="{{ url('/rss.xml') }}">
        <link rel="manifest" href="/manifest.json">
        <meta id="meta-theme-color" name="theme-color" content="#0f172a">
        <meta name="mobile-web-app-capable" content="yes">
        <meta name="apple-mobile-web-app-capable" content="yes">
        <meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
        <meta name="apple-mobile-web-app-title" content="CricApp">
        <link rel="apple-touch-icon" href="/apple-touch-icon.png">
        <link rel="icon" type="image/svg+xml" href="/favicon.svg">
        <link rel="icon" type="image/x-icon" href="/favicon.ico">
        <link rel="icon" type="image/png" sizes="192x192" href="/icons/icon-192x192.png">
        <link rel="icon" type="image/png" sizes="512x512" href="/icons/icon-512x512.png">

        <!-- Google AdSense Tag (cached safely via config/services.php) -->
        @if($adsenseClientId)
            <meta name="adsense-client" content="{{ $adsenseClientId }}">
            @if(config('services.adsense.banner_slot'))
                <meta name="adsense-banner-slot" content="{{ config('services.adsense.banner_slot') }}">
            @endif
            <script async src="https://pagead2.googlesyndication.com/pagead/js/adsbygoogle.js?client={{ $adsenseClientId }}" crossorigin="anonymous"></script>
        @endif

        <x-analytics-head />

        <!-- Theme Initialization to prevent FOUC -->
        <script>
            (function () {
                const applyMetaTheme = (isDark) => {
                    const meta = document.getElementById('meta-theme-color') || document.querySelector('meta[name="theme-color"]');
                    if (meta) meta.setAttribute('content', isDark ? '#080d1a' : '#f8fafc');
                };
                if (localStorage.theme === 'light') {
                    document.documentElement.classList.remove('dark');
                    applyMetaTheme(false);
                } else {
                    document.documentElement.classList.add('dark');
                    applyMetaTheme(true);
                }
                window.toggleTheme = function () {
                    const willBeDark = !document.documentElement.classList.contains('dark');
                    if (willBeDark) {
                        document.documentElement.classList.add('dark');
                        localStorage.theme = 'dark';
                    } else {
                        document.documentElement.classList.remove('dark');
                        localStorage.theme = 'light';
                    }
                    applyMetaTheme(willBeDark);
                    window.dispatchEvent(new CustomEvent('theme-changed', { detail: { theme: localStorage.theme } }));
                };
            })();
        </script>

        <!-- Non-blocking Fonts & Preconnects -->
        <link rel="dns-prefetch" href="https://fonts.bunny.net">
        <link rel="preconnect" href="https://fonts.bunny.net" crossorigin>
        <link rel="dns-prefetch" href="https://images.unsplash.com">
        <link rel="preconnect" href="https://images.unsplash.com" crossorigin>
        <link href="https://fonts.bunny.net/css?family=figtree:400,500,600,700,800,900&display=swap" rel="stylesheet" media="print" onload="this.media='all'" />
        <noscript><link href="https://fonts.bunny.net/css?family=figtree:400,500,600,700,800,900&display=swap" rel="stylesheet" /></noscript>

        <!-- Scripts -->
        @viteReactRefresh
        @vite(['resources/css/app.css', 'resources/js/app.jsx'])

        <!-- Hide Google Translate default top bar & highlights cleanly -->
        <style>
            .goog-te-banner-frame.skiptranslate,
            iframe.goog-te-banner-frame,
            iframe.skiptranslate,
            .VIpgJd-ZVi9od-ORHb-OEVmcd,
            .VIpgJd-ZVi9od-aZ2wEe-wOHMyf,
            #goog-gt-tt,
            .goog-te-balloon-frame {
                display: none !important;
                visibility: hidden !important;
                height: 0 !important;
            }
            body {
                top: 0px !important;
                position: static !important;
            }
            .goog-text-highlight {
                background-color: transparent !important;
                box-shadow: none !important;
            }
        </style>
    </head>
    <body class="font-sans antialiased bg-slate-50 text-slate-900 dark:bg-[#080d1a] dark:text-slate-100 min-h-screen selection:bg-indigo-600 selection:text-white relative overflow-x-hidden flex flex-col justify-between transition-colors duration-200">
        <!-- Global Animated Cricket Bat & Ball Loader -->
        <x-cricket-loader label="Loading pitch..." />

        <!-- Lightweight Ambient Stadium Glow (zero heavy blur compositing) -->
        <div class="fixed inset-0 pointer-events-none -z-10 overflow-hidden dark:opacity-100 opacity-20 transition-opacity"
             style="background-image: radial-gradient(circle at 12% 8%, rgba(79,70,229,0.14), transparent 36%), radial-gradient(circle at 88% 35%, rgba(37,99,235,0.11), transparent 38%), radial-gradient(circle at 45% 92%, rgba(16,185,129,0.10), transparent 36%);">
            <div class="absolute inset-0 bg-[radial-gradient(#1e293b_1px,transparent_1px)] [background-size:24px_24px] opacity-25"></div>
        </div>

        <div class="min-h-screen bg-slate-50 text-slate-900 dark:bg-[#080d1a] dark:text-slate-100 flex flex-col justify-between transition-colors duration-200">
            @include('layouts.navigation')

            <!-- Page Heading -->
            @hasSection('header')
                <header class="bg-white/90 dark:bg-[#0b1120]/90 border-b border-slate-200 dark:border-white/10 text-slate-900 dark:text-white backdrop-blur-md shadow-xs">
                    <div class="max-w-7xl mx-auto py-4 px-4 sm:px-6 lg:px-8">
                        @yield('header')
                    </div>
                </header>
            @elseif (isset($header))
                <header class="bg-white/90 dark:bg-[#0b1120]/90 border-b border-slate-200 dark:border-white/10 text-slate-900 dark:text-white backdrop-blur-md shadow-xs">
                    <div class="max-w-7xl mx-auto py-4 px-4 sm:px-6 lg:px-8">
                        {{ $header }}
                    </div>
                </header>
            @endif

            <!-- Page Content -->
            <main class="flex-1">
                @yield('content')
                {{ $slot ?? '' }}
            </main>

            <!-- Modern Global Footer -->
            <footer class="bg-white/80 dark:bg-[#0b1120]/95 border-t border-slate-200 dark:border-white/10 mt-16 text-slate-600 dark:text-slate-400 backdrop-blur-md transition-colors duration-200">
                <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-10">
                    <div class="grid grid-cols-1 md:grid-cols-4 gap-8">
                        <!-- Brand & Founder -->
                        <div class="space-y-3 md:col-span-1">
                            <div class="flex items-center gap-2">
                                <div class="w-8 h-8 rounded-xl bg-gradient-to-tr from-indigo-600 to-blue-500 flex items-center justify-center text-white shadow-md">
                                    <svg class="w-4 h-4 fill-none stroke-current" stroke-width="2" viewBox="0 0 24 24">
                                        <circle cx="12" cy="12" r="10" />
                                        <path d="M12 2a15.3 15.3 0 0 1 4 10 15.3 15.3 0 0 1-4 10 15.3 15.3 0 0 1-4-10z" />
                                        <path d="M2 12h20" />
                                    </svg>
                                </div>
                                <span class="font-black text-lg text-slate-900 dark:text-white tracking-tight">CricApp<span class="text-indigo-600 dark:text-indigo-400">.in</span></span>
                            </div>
                            <p class="text-xs text-slate-500 dark:text-slate-400 leading-relaxed">
                                Real-time cricket scorecards, grassroots tournament management, verified umpire hiring, and venue booking for cricket lovers.
                            </p>
                            <div class="pt-2 text-xs">
                                <span class="font-semibold text-slate-700 dark:text-slate-300">Platform Founder:</span>
                                <div class="font-black text-slate-900 dark:text-white">Shubham Thakur</div>
                                <a href="tel:+918219795479" class="text-indigo-600 dark:text-indigo-400 font-bold hover:underline">📞 +91 82197 95479</a>
                            </div>
                            <div class="pt-2">
                                <span class="block text-[11px] font-bold uppercase tracking-wider text-slate-500 dark:text-slate-400 mb-2">Follow CricApp</span>
                                <div class="flex items-center gap-2.5">
                                    <a href="https://www.youtube.com/@cricapp-07" target="_blank" rel="noopener noreferrer" aria-label="CricApp on YouTube"
                                       class="w-9 h-9 rounded-xl bg-slate-100 dark:bg-white/5 border border-slate-200 dark:border-white/10 flex items-center justify-center text-slate-600 dark:text-slate-300 hover:bg-red-600 hover:text-white hover:border-red-600 dark:hover:bg-red-600 dark:hover:text-white transition" title="YouTube">
                                        <svg class="w-4 h-4 fill-current" viewBox="0 0 24 24" aria-hidden="true">
                                            <path d="M23.498 6.186a3.016 3.016 0 0 0-2.122-2.136C19.505 3.545 12 3.545 12 3.545s-7.505 0-9.377.505A3.017 3.017 0 0 0 .502 6.186C0 8.07 0 12 0 12s0 3.93.502 5.814a3.016 3.016 0 0 0 2.122 2.136c1.871.505 9.376.505 9.376.505s7.505 0 9.377-.505a3.015 3.015 0 0 0 2.122-2.136C24 15.93 24 12 24 12s0-3.93-.502-5.814zM9.545 15.568V8.432L15.818 12l-6.273 3.568z"/>
                                        </svg>
                                    </a>
                                    <a href="https://www.instagram.com/cricapp.in/" target="_blank" rel="noopener noreferrer" aria-label="CricApp on Instagram"
                                       class="w-9 h-9 rounded-xl bg-slate-100 dark:bg-white/5 border border-slate-200 dark:border-white/10 flex items-center justify-center text-slate-600 dark:text-slate-300 hover:bg-gradient-to-tr hover:from-amber-500 hover:via-pink-600 hover:to-purple-600 hover:text-white hover:border-pink-500 transition" title="Instagram">
                                        <svg class="w-4 h-4 fill-current" viewBox="0 0 24 24" aria-hidden="true">
                                            <path d="M12 2.163c3.204 0 3.584.012 4.85.07 3.252.148 4.771 1.691 4.919 4.919.058 1.265.069 1.645.069 4.849 0 3.205-.012 3.584-.069 4.849-.149 3.225-1.664 4.771-4.919 4.919-1.266.058-1.644.07-4.85.07-3.204 0-3.584-.012-4.849-.07-3.26-.149-4.771-1.699-4.919-4.92-.058-1.265-.07-1.644-.07-4.849 0-3.204.013-3.583.07-4.849.149-3.227 1.664-4.771 4.919-4.919 1.266-.057 1.645-.069 4.849-.069zM12 0C8.741 0 8.333.014 7.053.072 2.695.272.273 2.69.073 7.052.014 8.333 0 8.741 0 12c0 3.259.014 3.668.072 4.948.2 4.358 2.618 6.78 6.98 6.98C8.333 23.986 8.741 24 12 24c3.259 0 3.668-.014 4.948-.072 4.354-.2 6.782-2.618 6.979-6.98.059-1.28.073-1.689.073-4.948 0-3.259-.014-3.667-.072-4.947-.196-4.354-2.617-6.78-6.979-6.98C15.668.014 15.259 0 12 0zm0 5.838a6.162 6.162 0 1 0 0 12.324 6.162 6.162 0 0 0 0-12.324zM12 16a4 4 0 1 1 0-8 4 4 0 0 1 0 8zm6.406-11.845a1.44 1.44 0 1 0 0 2.881 1.44 1.44 0 0 0 0-2.881z"/>
                                        </svg>
                                    </a>
                                    <a href="https://www.facebook.com/profile.php?id=61596795070557" target="_blank" rel="noopener noreferrer" aria-label="CricApp on Facebook"
                                       class="w-9 h-9 rounded-xl bg-slate-100 dark:bg-white/5 border border-slate-200 dark:border-white/10 flex items-center justify-center text-slate-600 dark:text-slate-300 hover:bg-blue-600 hover:text-white hover:border-blue-600 dark:hover:bg-blue-600 dark:hover:text-white transition" title="Facebook">
                                        <svg class="w-4 h-4 fill-current" viewBox="0 0 24 24" aria-hidden="true">
                                            <path d="M24 12.073c0-6.627-5.373-12-12-12s-12 5.373-12 12c0 5.99 4.388 10.954 10.125 11.854v-8.385H7.078v-3.47h3.047V9.43c0-3.007 1.792-4.669 4.533-4.669 1.312 0 2.686.235 2.686.235v2.953H15.83c-1.491 0-1.956.925-1.956 1.874v2.25h3.328l-.532 3.47h-2.796v8.385C19.612 23.027 24 18.062 24 12.073z"/>
                                        </svg>
                                    </a>
                                </div>
                            </div>
                        </div>

                        <!-- Quick Links -->
                        <div>
                            <h4 class="text-xs font-black uppercase tracking-wider text-slate-900 dark:text-slate-200 mb-3">Live Cricket</h4>
                            <ul class="space-y-2 text-xs font-medium">
                                <li><a href="{{ route('live-scores.index') }}" class="hover:text-indigo-600 dark:hover:text-white transition">🏏 Live Match Scores</a></li>
                                <li><a href="{{ route('live-scores.index') }}?tab=upcoming" class="hover:text-indigo-600 dark:hover:text-white transition">📅 Upcoming Fixtures</a></li>
                                <li><a href="{{ route('live-scores.index') }}?tab=recent" class="hover:text-indigo-600 dark:hover:text-white transition">🏆 Recent Match Results</a></li>
                                <li><a href="{{ route('feed') }}" class="hover:text-indigo-600 dark:hover:text-white transition">🔥 Cricket Feed & Memes</a></li>
                            </ul>
                        </div>

                        <!-- Community & Venues -->
                        <div>
                            <h4 class="text-xs font-black uppercase tracking-wider text-slate-900 dark:text-slate-200 mb-3">Platform Services</h4>
                            <ul class="space-y-2 text-xs font-medium">
                                <li><a href="{{ route('matches.index') }}" class="hover:text-indigo-600 dark:hover:text-white transition">⚡ Local Matches Arena</a></li>
                                <li><a href="{{ route('articles.index') }}" class="hover:text-amber-400 dark:hover:text-amber-400 text-amber-500 font-bold transition">📰 News & Articles</a></li>
                                <li><a href="{{ route('grounds.index') }}" class="hover:text-indigo-600 dark:hover:text-white transition">🏟️ Cricket Grounds & Turf</a></li>
                                <li><a href="{{ route('umpires.index') }}" class="hover:text-indigo-600 dark:hover:text-white transition">⚖️ Verified Match Umpires</a></li>
                                @auth
                                    <li><a href="{{ route('profile.show') }}" class="hover:text-indigo-600 dark:hover:text-white transition">👤 My Player Passport</a></li>
                                @endauth
                            </ul>
                        </div>

                        <!-- Company & Contact -->
                        <div>
                            <h4 class="text-xs font-black uppercase tracking-wider text-slate-900 dark:text-slate-200 mb-3">Company</h4>
                            <ul class="space-y-2 text-xs font-medium">
                                <li><a href="{{ route('about') }}" class="hover:text-indigo-600 dark:hover:text-white transition font-bold text-indigo-600 dark:text-indigo-400">📖 About Us</a></li>
                                <li><a href="{{ route('contact') }}" class="hover:text-indigo-600 dark:hover:text-white transition font-bold text-indigo-600 dark:text-indigo-400">📬 Contact Us</a></li>
                                <li><a href="{{ route('privacy') }}" class="hover:text-indigo-600 dark:hover:text-white transition">🔒 Privacy Policy</a></li>
                                <li><a href="{{ route('terms') }}" class="hover:text-indigo-600 dark:hover:text-white transition">⚖️ Terms of Service</a></li>
                                <li><a href="https://wa.me/918219795479?text=Hi%20Shubham,%20I%20have%20an%20enquiry%20regarding%20CricApp" target="_blank" rel="noopener noreferrer" class="hover:text-emerald-500 transition text-emerald-600 dark:text-emerald-400 font-bold">💬 WhatsApp Founder</a></li>
                            </ul>
                            <div class="mt-4 pt-3 border-t border-slate-200 dark:border-white/10 flex items-center gap-2">
                                <button type="button" onclick="toggleTheme()" class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg text-xs font-bold bg-slate-100 hover:bg-slate-200 dark:bg-white/5 dark:hover:bg-white/10 text-slate-700 dark:text-slate-300 transition">
                                    <span>🌓 Switch Mode</span>
                                </button>
                            </div>
                        </div>
                    </div>

                    <div class="border-t border-slate-200 dark:border-white/10 mt-8 pt-6 flex flex-col sm:flex-row items-center justify-between gap-4 text-xs text-slate-500">
                        <p>© {{ date('Y') }} CricApp.in. Created by <strong class="text-slate-800 dark:text-slate-200">Shubham Thakur</strong> (+91 82197 95479). All rights reserved.</p>
                        <div class="flex items-center gap-4 flex-wrap">
                            <a href="{{ route('about') }}" class="hover:underline">About</a>
                            <a href="{{ route('contact') }}" class="hover:underline">Contact</a>
                            <a href="{{ route('privacy') }}" class="hover:underline">Privacy Policy</a>
                            <a href="{{ route('terms') }}" class="hover:underline">Terms of Service</a>
                            <a href="tel:+918219795479" class="hover:underline">+91 82197 95479</a>
                        </div>
                    </div>
                </div>
            </footer>
        </div>

        <!-- PWA Mobile Install Banner (Floating Bottom Card) -->
        <div id="pwa-install-banner" 
             style="display: none;" 
             class="fixed bottom-4 left-3 right-3 sm:left-auto sm:right-6 sm:bottom-6 sm:max-w-md z-50 bg-white/95 dark:bg-[#131b2e]/95 backdrop-blur-xl border border-slate-200 dark:border-red-500/30 rounded-2xl p-3.5 sm:p-4 shadow-2xl text-slate-900 dark:text-white transition-colors">
            <div class="flex items-center gap-3">
                <img src="/icons/icon-192x192.png" alt="CricApp" width="48" height="48" loading="lazy" decoding="async" class="w-11 h-11 sm:w-12 sm:h-12 rounded-xl shadow-md border border-slate-200 dark:border-white/10 shrink-0">
                <div class="flex-1 min-w-0">
                    <h4 class="font-black text-xs sm:text-sm text-slate-900 dark:text-white truncate flex items-center gap-1.5">
                        <span>CricApp.in</span>
                        <span class="px-1.5 py-0.2 rounded text-[9px] font-black bg-rose-500/15 dark:bg-red-600/30 text-rose-600 dark:text-red-300">Fast ⚡</span>
                    </h4>
                    <p class="text-[11px] text-slate-600 dark:text-slate-300 line-clamp-1">Fast ball-by-ball scores & full screen experience</p>
                </div>
                <div class="flex items-center gap-2 shrink-0">
                    <button type="button" onclick="triggerPwaInstall()" 
                            class="px-3.5 py-2 rounded-xl bg-gradient-to-r from-red-600 to-rose-600 hover:from-red-500 text-white font-black text-xs shadow-md shadow-red-600/30 active:scale-95 transition cursor-pointer">
                        Install 📲
                    </button>
                    <button id="pwa-close-btn" type="button" 
                            class="p-1.5 text-slate-400 hover:text-slate-700 dark:hover:text-white rounded-lg transition" 
                            title="Dismiss">
                        ✕
                    </button>
                </div>
            </div>
        </div>

        <!-- PWA Manual Install Instructions Modal (For iOS Safari & Supported Browsers) -->
        <div id="pwa-guide-modal" 
             style="display: none;" 
             class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-black/70 dark:bg-black/80 backdrop-blur-md">
            <div class="relative w-full max-w-sm rounded-3xl bg-white dark:bg-[#131b2e] border border-slate-200 dark:border-white/15 p-6 shadow-2xl space-y-5 text-slate-900 dark:text-white">
                <div class="flex items-center justify-between border-b border-slate-200 dark:border-white/10 pb-3">
                    <div class="flex items-center gap-2">
                        <span class="text-xl">📲</span>
                        <h3 class="font-black text-base text-slate-900 dark:text-white">Install CricApp</h3>
                    </div>
                    <button type="button" onclick="closePwaGuideModal()" class="text-slate-400 hover:text-slate-700 dark:hover:text-white font-bold text-sm">
                        ✕
                    </button>
                </div>

                <!-- Instructions Content (Dynamically shown based on OS) -->
                <div id="pwa-ios-instructions" class="space-y-3.5 text-xs text-slate-700 dark:text-slate-200">
                    <p class="text-slate-600 dark:text-slate-300">Follow these 2 simple steps to install on your <strong>iPhone / iPad</strong>:</p>
                    <div class="p-3 rounded-xl bg-slate-50 dark:bg-slate-900 border border-slate-200 dark:border-white/5 space-y-2">
                        <div class="flex items-center gap-2.5 font-bold text-slate-900 dark:text-white">
                            <span class="w-6 h-6 rounded-lg bg-indigo-600 text-white flex items-center justify-center text-xs">1</span>
                            <span>Tap Safari Share button</span>
                            <span class="text-base">⎙</span>
                        </div>
                        <p class="text-[11px] text-slate-500 dark:text-slate-400 pl-8">Located at the bottom of your Safari screen.</p>
                    </div>
                    <div class="p-3 rounded-xl bg-slate-50 dark:bg-slate-900 border border-slate-200 dark:border-white/5 space-y-2">
                        <div class="flex items-center gap-2.5 font-bold text-slate-900 dark:text-white">
                            <span class="w-6 h-6 rounded-lg bg-indigo-600 text-white flex items-center justify-center text-xs">2</span>
                            <span>Scroll & tap "Add to Home Screen"</span>
                            <span class="text-base">➕</span>
                        </div>
                        <p class="text-[11px] text-slate-500 dark:text-slate-400 pl-8">CricApp will appear on your home screen!</p>
                    </div>
                </div>

                <div id="pwa-android-instructions" class="space-y-3.5 text-xs text-slate-700 dark:text-slate-200" style="display: none;">
                    <p class="text-slate-600 dark:text-slate-300">To install on <strong>Android / Chrome / Edge</strong>:</p>
                    <div class="p-3 rounded-xl bg-slate-50 dark:bg-slate-900 border border-slate-200 dark:border-white/5 space-y-2">
                        <div class="flex items-center gap-2.5 font-bold text-slate-900 dark:text-white">
                            <span class="w-6 h-6 rounded-lg bg-red-600 text-white flex items-center justify-center text-xs">1</span>
                            <span>Tap Chrome Menu</span>
                            <span class="text-base">⋮</span>
                        </div>
                        <p class="text-[11px] text-slate-500 dark:text-slate-400 pl-8">At the top-right corner of your browser.</p>
                    </div>
                    <div class="p-3 rounded-xl bg-slate-50 dark:bg-slate-900 border border-slate-200 dark:border-white/5 space-y-2">
                        <div class="flex items-center gap-2.5 font-bold text-slate-900 dark:text-white">
                            <span class="w-6 h-6 rounded-lg bg-red-600 text-white flex items-center justify-center text-xs">2</span>
                            <span>Select "Install app" or "Add to Home screen"</span>
                        </div>
                    </div>
                </div>

                <button type="button" onclick="closePwaGuideModal()" 
                        class="w-full py-2.5 rounded-xl bg-gradient-to-r from-red-600 to-rose-600 text-white font-black text-xs uppercase tracking-wider shadow-md">
                    Got It 👍
                </button>
            </div>
        </div>

        <!-- PWA Service Worker & Universal Install Engine -->
        <script>
            // Register Service Worker
            if ('serviceWorker' in navigator) {
                window.addEventListener('load', () => {
                    navigator.serviceWorker.register('/sw.js')
                        .then(reg => console.log('LiveCricket PWA SW Registered:', reg.scope))
                        .catch(err => console.warn('LiveCricket PWA SW error:', err));
                });
            }

            // Universal PWA Install Trigger Engine
            window.deferredPWAInstallPrompt = null;
            const isRunningStandalone = window.matchMedia('(display-mode: standalone)').matches || window.navigator.standalone === true;

            window.addEventListener('beforeinstallprompt', (e) => {
                e.preventDefault();
                window.deferredPWAInstallPrompt = e;

                // Show install floating banner if not running in standalone & not snoozed
                if (!isRunningStandalone) {
                    const dismissedUntil = localStorage.getItem('pwa_dismissed_until');
                    const now = Date.now();
                    if (!dismissedUntil || now > parseInt(dismissedUntil)) {
                        const banner = document.getElementById('pwa-install-banner');
                        if (banner) banner.style.display = 'block';
                    }
                }
            });

            // Master trigger called by any Install button across the app
            window.triggerPwaInstall = async function() {
                if (isRunningStandalone) {
                    alert('🏏 CricApp is already installed on your device!');
                    return;
                }

                if (window.deferredPWAInstallPrompt) {
                    window.deferredPWAInstallPrompt.prompt();
                    const { outcome } = await window.deferredPWAInstallPrompt.userChoice;
                    console.log('PWA prompt user choice:', outcome);
                    if (outcome === 'accepted') {
                        window.deferredPWAInstallPrompt = null;
                        const banner = document.getElementById('pwa-install-banner');
                        if (banner) banner.style.display = 'none';
                    }
                } else {
                    // Browser didn't provide automatic prompt (e.g. iOS Safari, or Chrome already prompted)
                    openPwaGuideModal();
                }
            };

            function openPwaGuideModal() {
                const modal = document.getElementById('pwa-guide-modal');
                const isIOS = /iPad|iPhone|iPod/.test(navigator.userAgent) && !window.MSStream;
                const iosBox = document.getElementById('pwa-ios-instructions');
                const androidBox = document.getElementById('pwa-android-instructions');

                if (isIOS) {
                    if (iosBox) iosBox.style.display = 'block';
                    if (androidBox) androidBox.style.display = 'none';
                } else {
                    if (iosBox) iosBox.style.display = 'none';
                    if (androidBox) androidBox.style.display = 'block';
                }

                if (modal) modal.style.display = 'flex';
            }

            function closePwaGuideModal() {
                const modal = document.getElementById('pwa-guide-modal');
                if (modal) modal.style.display = 'none';
            }

            // Close button snoozes the banner for 24 hours
            const closeBtn = document.getElementById('pwa-close-btn');
            if (closeBtn) {
                closeBtn.addEventListener('click', () => {
                    const banner = document.getElementById('pwa-install-banner');
                    if (banner) banner.style.display = 'none';
                    // Snooze for 24 hours
                    localStorage.setItem('pwa_dismissed_until', (Date.now() + 86400000).toString());
                });
            }

            window.addEventListener('appinstalled', () => {
                const banner = document.getElementById('pwa-install-banner');
                if (banner) banner.style.display = 'none';
                window.deferredPWAInstallPrompt = null;
                console.log('LiveCricket PWA installed successfully!');
            });
        </script>

        <!-- Hidden Google Translate Mount (offscreen, not display:none so widget combo stays active) -->
        <div id="google_translate_element" class="sr-only" aria-hidden="true"></div>

        <!-- Google Translate English <-> Hindi Engine (Lazy Loaded & React-Safe) -->
        <script>
            (function () {
                // Prevent React DOM NotFoundError when Google Translate wraps text nodes in <font>
                if (typeof Node === 'function' && Node.prototype) {
                    const origRemoveChild = Node.prototype.removeChild;
                    Node.prototype.removeChild = function (child) {
                        if (child && child.parentNode !== this) {
                            return child;
                        }
                        return origRemoveChild.apply(this, arguments);
                    };
                    const origInsertBefore = Node.prototype.insertBefore;
                    Node.prototype.insertBefore = function (newNode, refNode) {
                        if (refNode && refNode.parentNode !== this) {
                            return newNode;
                        }
                        return origInsertBefore.apply(this, arguments);
                    };
                }

                const getCookie = (name) => {
                    const m = document.cookie.match(new RegExp('(?:^|; )' + name + '=([^;]*)'));
                    return m ? decodeURIComponent(m[1]) : '';
                };

                const setGoogTransCookie = (val) => {
                    const host = window.location.hostname;
                    if (!val) {
                        document.cookie = 'googtrans=; Max-Age=0; path=/';
                        document.cookie = 'googtrans=/en/en; Max-Age=0; path=/';
                        if (host && host !== 'localhost' && !/^\d+\.\d+\.\d+\.\d+$/.test(host)) {
                            document.cookie = 'googtrans=; Max-Age=0; path=/; domain=.' + host;
                            document.cookie = 'googtrans=; Max-Age=0; path=/; domain=' + host;
                        }
                        return;
                    }
                    document.cookie = 'googtrans=' + val + '; path=/; max-age=2592000';
                    if (host && host !== 'localhost' && !/^\d+\.\d+\.\d+\.\d+$/.test(host)) {
                        document.cookie = 'googtrans=' + val + '; path=/; domain=' + host + '; max-age=2592000';
                    }
                };

                window.isSiteHindi = function () {
                    const c = getCookie('googtrans');
                    return c.endsWith('/hi') || localStorage.getItem('cricapp_lang') === 'hi';
                };

                const updateLangButtons = () => {
                    const hi = window.isSiteHindi();
                    const dBtn = document.getElementById('lang-toggle-desktop');
                    const mBtn = document.getElementById('lang-toggle-mobile');
                    if (dBtn) {
                        dBtn.innerHTML = hi ? '<span>🌐</span><span>EN</span>' : '<span>🌐</span><span>हिं</span>';
                        dBtn.setAttribute('aria-pressed', hi ? 'true' : 'false');
                        dBtn.title = hi ? 'Switch back to English' : 'Translate page to Hindi (हिंदी)';
                    }
                    if (mBtn) {
                        mBtn.textContent = hi ? 'EN' : 'हिं';
                        mBtn.setAttribute('aria-pressed', hi ? 'true' : 'false');
                    }
                };

                let gtScriptPromise = null;
                let gtInited = false;

                window.googleTranslateElementInit = function () {
                    if (gtInited || !window.google?.translate?.TranslateElement) return;
                    gtInited = true;
                    new window.google.translate.TranslateElement({
                        pageLanguage: 'en',
                        includedLanguages: 'hi,en',
                        autoDisplay: false
                    }, 'google_translate_element');
                };

                const loadGoogleTranslateScript = () => {
                    if (gtScriptPromise) return gtScriptPromise;
                    gtScriptPromise = new Promise((resolve, reject) => {
                        if (window.google?.translate?.TranslateElement) {
                            window.googleTranslateElementInit();
                            return resolve();
                        }
                        const s = document.createElement('script');
                        s.src = 'https://translate.google.com/translate_a/element.js?cb=googleTranslateElementInit';
                        s.async = true;
                        s.onload = () => resolve();
                        s.onerror = () => reject(new Error('Failed to load Google Translate'));
                        document.head.appendChild(s);
                    });
                    return gtScriptPromise;
                };

                const applyComboLanguage = async (langCode) => {
                    await loadGoogleTranslateScript();
                    for (let i = 0; i < 60; i++) {
                        const combo = document.querySelector('select.goog-te-combo');
                        const hasOption = combo && Array.from(combo.options || []).some(o => o.value === langCode);
                        if (combo && hasOption) {
                            combo.value = langCode;
                            combo.dispatchEvent(new Event('change', { bubbles: true }));
                            return true;
                        }
                        await new Promise(r => setTimeout(r, 120));
                    }
                    return false;
                };

                window.toggleSiteLanguage = async function () {
                    const currentlyHindi = window.isSiteHindi();
                    if (!currentlyHindi) {
                        localStorage.setItem('cricapp_lang', 'hi');
                        updateLangButtons();
                        try {
                            // Initialize widget BEFORE setting googtrans cookie so Google sees clean en -> hi transition
                            const ok = await applyComboLanguage('hi');
                            setGoogTransCookie('/en/hi');
                            if (!ok) {
                                window.location.reload();
                                return;
                            }
                            setTimeout(() => {
                                if (!document.documentElement.classList.contains('translated-ltr')) {
                                    const combo = document.querySelector('select.goog-te-combo');
                                    if (combo) {
                                        combo.value = 'hi';
                                        combo.dispatchEvent(new Event('change', { bubbles: true }));
                                    }
                                    setTimeout(() => {
                                        if (!document.documentElement.classList.contains('translated-ltr')) {
                                            window.location.reload();
                                        }
                                    }, 1200);
                                }
                            }, 1200);
                        } catch (e) {
                            setGoogTransCookie('/en/hi');
                            window.location.reload();
                        }
                    } else {
                        localStorage.setItem('cricapp_lang', 'en');
                        setGoogTransCookie('');
                        updateLangButtons();
                        const combo = document.querySelector('select.goog-te-combo');
                        if (combo) {
                            combo.value = 'en';
                            combo.dispatchEvent(new Event('change', { bubbles: true }));
                            setTimeout(() => {
                                if (document.documentElement.classList.contains('translated-ltr') || document.documentElement.classList.contains('translated-rtl')) {
                                    window.location.reload();
                                }
                            }, 350);
                        } else {
                            window.location.reload();
                        }
                    }
                };

                document.addEventListener('DOMContentLoaded', () => {
                    updateLangButtons();
                    if (window.isSiteHindi()) {
                        setGoogTransCookie('/en/hi');
                        loadGoogleTranslateScript().then(() => {
                            setTimeout(() => {
                                if (window.isSiteHindi() && !document.documentElement.classList.contains('translated-ltr')) {
                                    applyComboLanguage('hi').catch(() => {});
                                }
                            }, 1000);
                        }).catch(() => {});
                    }
                });
            })();
        </script>
    </body>
</html>
