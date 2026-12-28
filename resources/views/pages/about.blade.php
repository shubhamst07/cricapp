@extends('layouts.app')

@section('title', 'About CricApp.in | Founded by Shubham Thakur, Web Developer in Shimla')
@section('meta_description', 'Learn about CricApp.in, founded by Shubham Thakur, a Full-Stack Web Developer based in Shimla, Himachal Pradesh, specializing in Laravel, Vue.js, and real-time cricket web apps.')
@section('canonical', route('about'))

@section('schema')
    <script type="application/ld+json">{!! json_encode([
        '@context' => 'https://schema.org',
        '@type' => 'Person',
        'name' => 'Shubham Thakur',
        'alternateName' => 'Shubham Thakur Shimla',
        'jobTitle' => 'Founder & Full-Stack Web Developer',
        'description' => 'Founder of CricApp.in and Full-Stack Web Developer based in Shimla, Himachal Pradesh, specializing in Laravel, Vue.js, and real-time cricket web applications.',
        'image' => 'https://www.cricapp.in/images/shubham-thakur.jpeg',
        'url' => 'https://www.cricapp.in/about',
        'worksFor' => [
            '@type' => 'Organization',
            'name' => 'CricApp.in',
            'url' => 'https://www.cricapp.in',
        ],
        'address' => [
            '@type' => 'PostalAddress',
            'addressLocality' => 'Shimla',
            'addressRegion' => 'Himachal Pradesh',
            'addressCountry' => 'IN',
        ],
        'sameAs' => [
            'https://www.instagram.com/shubham_thakur_07__/',
            'https://github.com/shubhamst07',
            'https://www.linkedin.com/in/MY_LINKEDIN_USERNAME/',
            'https://smartcalctech.com',
        ],
    ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) !!}</script>
@endsection

@section('header')
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
        <div>
            <div class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-xs font-bold bg-indigo-500/10 text-indigo-600 dark:text-indigo-400 border border-indigo-500/20 mb-1">
                🏏 Grassroots to Global Cricket
            </div>
            <h2 class="font-black text-2xl sm:text-3xl text-slate-900 dark:text-white leading-tight">About CricApp.in</h2>
            <p class="text-xs text-slate-500 dark:text-slate-400 mt-0.5">Empowering every cricket player, team, and tournament with digital live scoring</p>
        </div>

        <div class="flex items-center gap-2">
            <a href="{{ route('contact') }}" class="inline-flex items-center gap-2 px-4 py-2 rounded-xl bg-gradient-to-r from-indigo-600 to-blue-600 text-white font-bold text-xs shadow-md shadow-indigo-600/30 hover:from-indigo-500 transition">
                <span>📬 Contact Founder</span>
            </a>
            <a href="https://wa.me/918219795479?text=Hi%20Shubham,%20I%20visited%20CricApp.in" target="_blank" rel="noopener noreferrer" class="inline-flex items-center gap-2 px-4 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-500 text-white font-bold text-xs shadow-md shadow-emerald-600/30 transition">
                <span>💬 WhatsApp</span>
            </a>
        </div>
    </div>
@endsection

@section('content')
<div class="py-10 max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 space-y-12">
    <!-- Hero Platform Intro -->
    <div class="relative overflow-hidden rounded-3xl bg-gradient-to-br from-indigo-900/40 via-slate-900 to-[#0b1120] border border-white/10 p-8 sm:p-12 shadow-2xl text-white">
        <div class="absolute -top-24 -right-24 w-80 h-80 bg-indigo-600/20 rounded-full blur-3xl pointer-events-none"></div>
        <div class="relative z-10 max-w-3xl space-y-4">
            <span class="inline-flex items-center gap-2 px-3 py-1 rounded-full text-xs font-extrabold uppercase tracking-wider bg-rose-500/20 text-rose-300 border border-rose-500/30">
                <span class="w-2 h-2 rounded-full bg-rose-400 animate-ping"></span>
                The CricApp.in Mission
            </span>
            <h1 class="text-3xl sm:text-4xl lg:text-5xl font-black tracking-tight leading-tight">
                Bringing International-Grade Live Scoring to Grassroots Cricket.
            </h1>
            <p class="text-slate-300 text-sm sm:text-base leading-relaxed">
                CricApp.in was born from a simple belief: every local match deserves an international feel. Whether it's a gully face-off, a corporate trophy, a weekend turf championship, or a Ranji tournament, our platform provides real-time ball-by-ball updates, live scoreboards, certified umpire booking, and premier venue reservations.
            </p>
        </div>
    </div>

    <!-- About the Founder Section -->
    <section aria-labelledby="about-founder-heading" class="bg-white dark:bg-[#111827]/90 border border-slate-200 dark:border-white/10 rounded-3xl p-6 sm:p-10 shadow-xl relative overflow-hidden transition-colors duration-200">
        <div class="flex flex-col lg:flex-row items-center lg:items-start gap-8">
            <!-- Profile Photo & Badge -->
            <div class="shrink-0 text-center lg:text-left">
                <div class="relative inline-block">
                    <div class="w-32 h-32 sm:w-36 sm:h-36 rounded-3xl bg-gradient-to-tr from-indigo-600 via-blue-600 to-teal-400 p-1 shadow-2xl overflow-hidden">
                        <img src="/images/shubham-thakur.jpeg"
                             alt="Shubham Thakur - Founder of CricApp.in and Web Developer in Shimla"
                             width="144"
                             height="144"
                             loading="eager"
                             decoding="async"
                             onerror="this.style.display='none'; this.nextElementSibling.classList.remove('hidden'); this.nextElementSibling.classList.add('flex');"
                             class="w-full h-full object-cover object-top rounded-[22px] bg-slate-900" />
                        <div class="hidden w-full h-full rounded-[22px] bg-slate-900 items-center justify-center text-4xl sm:text-5xl font-black text-white shadow-inner uppercase">
                            ST
                        </div>
                    </div>
                    <span class="absolute -bottom-2 -right-2 px-3 py-1 rounded-full text-[10px] font-black uppercase tracking-wider bg-emerald-500 text-white shadow-lg border-2 border-slate-900">
                        Founder ⚡
                    </span>
                </div>
            </div>

            <!-- Founder Details -->
            <div class="flex-1 space-y-4 text-center lg:text-left">
                <div>
                    <span class="text-xs font-extrabold uppercase tracking-wider text-indigo-600 dark:text-indigo-400">About the Founder</span>
                    <h2 id="about-founder-heading" class="text-2xl sm:text-3xl font-black text-slate-900 dark:text-white mt-1 leading-tight">
                        Shubham Thakur — Founder &amp; Full-Stack Web Developer
                    </h2>
                    <p class="text-xs sm:text-sm text-slate-500 dark:text-slate-400 mt-1">
                        📍 Shimla, Himachal Pradesh, India
                    </p>
                </div>

                <p class="text-sm text-slate-600 dark:text-slate-300 leading-relaxed max-w-2xl">
                    I am <strong>Shubham Thakur</strong>, a Full-Stack Web Developer based in <strong>Shimla, Himachal Pradesh</strong>, and the founder of <strong>CricApp.in</strong>. Specializing in <strong>Laravel</strong>, <strong>Vue.js</strong>, and modern real-time web applications, I built CricApp.in to bring fast, international-grade live scoring, scorecards, turf ground discovery, and certified umpire access to grassroots and club cricket across India.
                </p>

                <!-- Verified Profile Links (rel="me noopener") -->
                <div class="flex flex-wrap items-center justify-center lg:justify-start gap-2.5 pt-1">
                    <a href="https://www.instagram.com/shubham_thakur_07__/" target="_blank" rel="me noopener" class="inline-flex items-center gap-2 px-3.5 py-2 rounded-xl bg-gradient-to-r from-pink-500/10 to-orange-500/10 hover:from-pink-500/20 hover:to-orange-500/20 text-pink-600 dark:text-pink-400 font-bold text-xs transition border border-pink-500/25">
                        <svg class="w-4 h-4" fill="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                            <path d="M12 2.163c3.204 0 3.584.012 4.85.07 3.252.148 4.771 1.691 4.919 4.919.058 1.265.069 1.645.069 4.849 0 3.205-.012 3.584-.069 4.849-.149 3.225-1.664 4.771-4.919 4.919-1.266.058-1.644.07-4.85.07-3.204 0-3.584-.012-4.849-.07-3.26-.149-4.771-1.699-4.919-4.92-.058-1.265-.07-1.644-.07-4.849 0-3.204.013-3.583.07-4.849.149-3.227 1.664-4.771 4.919-4.919 1.266-.057 1.645-.069 4.849-.069zM12 0C8.741 0 8.333.014 7.053.072 2.695.272.273 2.69.073 7.052.014 8.333 0 8.741 0 12c0 3.259.014 3.668.072 4.948.2 4.358 2.618 6.78 6.98 6.98C8.333 23.986 8.741 24 12 24c3.259 0 3.668-.014 4.948-.072 4.354-.2 6.782-2.618 6.979-6.98.059-1.28.073-1.689.073-4.948 0-3.259-.014-3.667-.072-4.947-.196-4.354-2.617-6.78-6.979-6.98C15.668.014 15.259 0 12 0zm0 5.838a6.162 6.162 0 100 12.324 6.162 6.162 0 000-12.324zM12 16a4 4 0 110-8 4 4 0 010 8zm6.406-11.845a1.44 1.44 0 100 2.881 1.44 1.44 0 000-2.881z"/>
                        </svg>
                        <span>Instagram</span>
                    </a>

                    <a href="https://github.com/shubhamst07" target="_blank" rel="me noopener" class="inline-flex items-center gap-2 px-3.5 py-2 rounded-xl bg-slate-100 hover:bg-slate-200 dark:bg-white/10 dark:hover:bg-white/15 text-slate-900 dark:text-white font-bold text-xs transition border border-slate-200 dark:border-white/10">
                        <svg class="w-4 h-4" fill="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                            <path fill-rule="evenodd" d="M12 2C6.477 2 2 6.484 2 12.017c0 4.425 2.865 8.18 6.839 9.504.5.092.682-.217.682-.483 0-.237-.008-.868-.013-1.703-2.782.605-3.369-1.343-3.369-1.343-.454-1.158-1.11-1.466-1.11-1.466-.908-.62.069-.608.069-.608 1.003.07 1.53 1.032 1.53 1.032.892 1.53 2.341 1.088 2.91.832.092-.647.35-1.088.636-1.338-2.22-.253-4.555-1.113-4.555-4.951 0-1.093.39-1.988 1.029-2.688-.103-.253-.446-1.272.098-2.65 0 0 .84-.27 2.75 1.026A9.564 9.564 0 0112 6.844c.85.004 1.705.115 2.504.337 1.909-1.296 2.747-1.027 2.747-1.027.546 1.379.202 2.398.1 2.651.64.7 1.028 1.595 1.028 2.688 0 3.848-2.339 4.695-4.566 4.943.359.309.678.92.678 1.855 0 1.338-.012 2.419-.012 2.747 0 .268.18.58.688.482A10.019 10.019 0 0022 12.017C22 6.484 17.522 2 12 2z" clip-rule="evenodd"/>
                        </svg>
                        <span>GitHub</span>
                    </a>

                    <a href="https://www.linkedin.com/in/MY_LINKEDIN_USERNAME/" target="_blank" rel="me noopener" class="inline-flex items-center gap-2 px-3.5 py-2 rounded-xl bg-blue-500/10 hover:bg-blue-500/20 text-blue-600 dark:text-blue-400 font-bold text-xs transition border border-blue-500/25">
                        <svg class="w-4 h-4" fill="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                            <path d="M19 0h-14c-2.761 0-5 2.239-5 5v14c0 2.761 2.239 5 5 5h14c2.762 0 5-2.239 5-5v-14c0-2.761-2.238-5-5-5zm-11 19h-3v-11h3v11zm-1.5-12.268c-.966 0-1.75-.79-1.75-1.764s.784-1.764 1.75-1.764 1.75.79 1.75 1.764-.783 1.764-1.75 1.764zm13.5 12.268h-3v-5.604c0-3.368-4-3.113-4 0v5.604h-3v-11h3v1.765c1.396-2.586 7-2.777 7 2.476v6.759z"/>
                        </svg>
                        <span>LinkedIn</span>
                    </a>

                    <a href="https://smartcalctech.com" target="_blank" rel="me noopener" class="inline-flex items-center gap-2 px-3.5 py-2 rounded-xl bg-indigo-500/10 hover:bg-indigo-500/20 text-indigo-600 dark:text-indigo-400 font-bold text-xs transition border border-indigo-500/25">
                        <span>🌐 smartcalctech.com</span>
                    </a>
                </div>

                <!-- Founder Contact Info Buttons -->
                <div class="pt-2 flex flex-wrap items-center justify-center lg:justify-start gap-3 border-t border-slate-100 dark:border-white/5">
                    <a href="tel:+918219795479" class="inline-flex items-center gap-2 px-4 py-2.5 rounded-xl bg-slate-100 hover:bg-slate-200 dark:bg-white/10 dark:hover:bg-white/15 text-slate-900 dark:text-white font-bold text-xs transition border border-slate-200 dark:border-white/10">
                        <svg class="w-4 h-4 text-emerald-500" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 5a2 2 0 012-2h3.28a1 1 0 01.948.684l1.498 4.493a1 1 0 01-.502 1.21l-2.257 1.13a11.042 11.042 0 005.516 5.516l1.13-2.257a1 1 0 011.21-.502l4.493 1.498a1 1 0 01.684.949V19a2 2 0 01-2 2h-1C9.716 21 3 14.284 3 6V5z" />
                        </svg>
                        <span>+91 82197 95479</span>
                    </a>

                    <a href="https://wa.me/918219795479?text=Hi%20Shubham,%20I%20have%20an%20enquiry%20regarding%20CricApp.in" target="_blank" rel="noopener noreferrer" class="inline-flex items-center gap-2 px-4 py-2.5 rounded-xl bg-emerald-600 hover:bg-emerald-500 text-white font-bold text-xs transition shadow-md shadow-emerald-600/25">
                        <span>💬 Direct WhatsApp</span>
                    </a>

                    <a href="mailto:shubhamthakurst007@gmail.com" class="inline-flex items-center gap-2 px-4 py-2.5 rounded-xl bg-slate-100 hover:bg-slate-200 dark:bg-white/10 dark:hover:bg-white/15 text-slate-900 dark:text-white font-bold text-xs transition border border-slate-200 dark:border-white/10">
                        <svg class="w-4 h-4 text-indigo-500" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 8l7.89 5.26a2 2 0 002.22 0L21 8M5 19h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z" />
                        </svg>
                        <span>shubhamthakurst007@gmail.com</span>
                    </a>
                </div>
            </div>
        </div>
    </section>

    <!-- Core Platform Pillars -->
    <div class="grid grid-cols-1 md:grid-cols-3 gap-6">
        <div class="bg-white dark:bg-[#111827]/80 border border-slate-200 dark:border-white/10 rounded-3xl p-6 shadow-sm hover:shadow-md transition">
            <div class="w-12 h-12 rounded-2xl bg-indigo-500/10 text-indigo-600 dark:text-indigo-400 flex items-center justify-center text-2xl mb-4">
                🏏
            </div>
            <h3 class="font-black text-lg text-slate-900 dark:text-white mb-2">Live Scores & Broadcast</h3>
            <p class="text-xs text-slate-600 dark:text-slate-400 leading-relaxed">
                Get real-time Cricbuzz integration for international and domestic matches alongside our CricHeroes live scoring engine for local club games.
            </p>
        </div>

        <div class="bg-white dark:bg-[#111827]/80 border border-slate-200 dark:border-white/10 rounded-3xl p-6 shadow-sm hover:shadow-md transition">
            <div class="w-12 h-12 rounded-2xl bg-emerald-500/10 text-emerald-600 dark:text-emerald-400 flex items-center justify-center text-2xl mb-4">
                🏟️
            </div>
            <h3 class="font-black text-lg text-slate-900 dark:text-white mb-2">Turf & Ground Booking</h3>
            <p class="text-xs text-slate-600 dark:text-slate-400 leading-relaxed">
                Browse verified cricket grounds, turf pitches, and floodlit arenas. Compare slot pricing, amenities, and reserve instantly online.
            </p>
        </div>

        <div class="bg-white dark:bg-[#111827]/80 border border-slate-200 dark:border-white/10 rounded-3xl p-6 shadow-sm hover:shadow-md transition">
            <div class="w-12 h-12 rounded-2xl bg-amber-500/10 text-amber-600 dark:text-amber-400 flex items-center justify-center text-2xl mb-4">
                ⚖️
            </div>
            <h3 class="font-black text-lg text-slate-900 dark:text-white mb-2">Certified Umpires Hub</h3>
            <p class="text-xs text-slate-600 dark:text-slate-400 leading-relaxed">
                Empowering cricket officials. Tournament organizers can book state and district certified umpires with direct phone and profile access.
            </p>
        </div>
    </div>
</div>
@endsection
