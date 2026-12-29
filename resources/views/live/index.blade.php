@extends('layouts.app')

@section('title', ($isHomeEditorial ?? true)
    ? 'CricApp.in - Cricket News, Tactical Stories, Live Match Broadcasts & Local Arena'
    : 'CricApp.in - Live Cricket Scores, Ball-by-Ball & Local Match Center')
@section('meta_description', 'Read cricket news, match analysis, and coaching stories on CricApp.in. Organize local matches & tournaments and stream multi-camera live broadcasts with ball-by-ball scorecards.')
@section('canonical', ($section ?? 'international') === 'local' ? url('/live-scores?section=local') : url('/'))

@section('content')
@php
    $isEditorial = (bool) ($isHomeEditorial ?? true);
    $allArticles = $articles ?? collect([]);
    $leadArticle = $allArticles->first();
    $gridArticles = $allArticles->slice(1);
    $articleCountLabel = max((int) ($totalArticlesCount ?? 0), $allArticles->count());
@endphp

<div class="bg-slate-50 dark:bg-[#080d1a] min-h-screen transition-colors">

    {{-- If user specifically opened /live-scores, keep Live Scores first at top --}}
    @if(!$isEditorial)
        <div id="live-scores-root"
             class="min-h-[900px]"
             data-live='@json($live)'
             data-scheduled='@json($scheduled)'
             data-completed='@json($completed)'
             data-cache-ttl='{{ ($cacheTtl["current_matches"] ?? 900) / 60 }}'
             data-initial-tab='{{ $tab ?? "live" }}'
             data-initial-section='{{ $section ?? "international" }}'
             data-needs-fetch='{{ !empty($needsFetch) ? "true" : "false" }}'>
            {{-- Matching-height SSR Header & Skeleton Placeholders while React mounts (prevents CLS & improves FCP/LCP) --}}
            <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-8 space-y-6">
                {{-- Top Header Card Skeleton (renders real H1 for fast FCP/LCP) --}}
                <div class="bg-white/90 dark:bg-[#111827]/90 border border-slate-200 dark:border-white/10 rounded-3xl p-6 sm:p-7 shadow-sm dark:shadow-2xl">
                    <div class="flex flex-col lg:flex-row lg:items-center lg:justify-between gap-5">
                        <div class="flex items-center gap-3">
                            <div class="w-10 h-10 rounded-2xl bg-gradient-to-tr from-indigo-600 to-blue-600 text-white flex items-center justify-center shrink-0">
                                <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M22 12h-4l-3 9L9 3l-3 9H2" />
                                </svg>
                            </div>
                            <div>
                                <h1 class="text-xl sm:text-2xl font-black text-slate-900 dark:text-white tracking-tight flex items-center gap-2">
                                    <span>Live Cricket Center</span>
                                    <span class="w-2 h-2 rounded-full bg-rose-500"></span>
                                </h1>
                                <p class="text-xs text-slate-600 dark:text-slate-400 mt-0.5">
                                    Real-time ball-by-ball international &amp; domestic scores
                                </p>
                            </div>
                        </div>
                        <div class="flex items-center gap-3">
                            <div class="h-9 w-36 rounded-xl bg-slate-200/70 dark:bg-white/10 animate-pulse"></div>
                            <div class="h-9 w-28 rounded-xl bg-indigo-500/30 animate-pulse"></div>
                        </div>
                    </div>
                    <div class="mt-6 pt-5 border-t border-slate-200 dark:border-white/5 flex flex-col md:flex-row md:items-center justify-between gap-4">
                        <div class="h-10 w-full max-w-md rounded-xl bg-slate-200/70 dark:bg-white/5 animate-pulse"></div>
                        <div class="flex items-center gap-2">
                            <div class="h-8 w-20 rounded-xl bg-slate-200/70 dark:bg-white/5 animate-pulse"></div>
                            <div class="h-8 w-14 rounded-xl bg-slate-200/70 dark:bg-white/5 animate-pulse"></div>
                            <div class="h-8 w-14 rounded-xl bg-slate-200/70 dark:bg-white/5 animate-pulse"></div>
                            <div class="h-8 w-14 rounded-xl bg-slate-200/70 dark:bg-white/5 animate-pulse"></div>
                        </div>
                    </div>
                </div>

                {{-- Section Banner Skeleton --}}
                <div class="flex items-center justify-between px-1 py-1 min-h-[44px]">
                    <div class="flex items-center gap-3">
                        <div class="h-9 w-48 rounded-2xl bg-indigo-500/15 animate-pulse"></div>
                        <div class="h-9 w-44 rounded-2xl bg-amber-500/15 animate-pulse hidden sm:block"></div>
                    </div>
                    <div class="h-4 w-56 rounded bg-slate-200/60 dark:bg-white/5 animate-pulse hidden sm:block"></div>
                </div>

                {{-- Sub-Navigation Tabs Skeleton --}}
                <div class="bg-white/90 dark:bg-[#111827]/80 rounded-2xl border border-slate-200 dark:border-white/10 p-1.5">
                    <div class="grid grid-cols-2 sm:grid-cols-3 md:grid-cols-5 gap-2">
                        <div class="h-11 rounded-xl bg-rose-500/15 animate-pulse"></div>
                        <div class="h-11 rounded-xl bg-slate-200/70 dark:bg-white/5 animate-pulse"></div>
                        <div class="h-11 rounded-xl bg-slate-200/70 dark:bg-white/5 animate-pulse"></div>
                        <div class="h-11 rounded-xl bg-slate-200/70 dark:bg-white/5 animate-pulse"></div>
                        <div class="col-span-2 sm:col-span-1 h-11 rounded-xl bg-amber-500/10 border border-dashed border-amber-500/30 animate-pulse"></div>
                    </div>
                </div>

                {{-- Reserved Ad Slot Placeholder --}}
                <div class="min-h-[90px] sm:min-h-[100px] my-3 rounded-xl bg-slate-200/40 dark:bg-white/[0.02] border border-slate-200/50 dark:border-white/5"></div>

                {{-- Match Cards Grid Skeleton (matches real card height to prevent CLS) --}}
                <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-5">
                    @for($i = 0; $i < 6; $i++)
                        <div class="min-h-[216px] rounded-2xl bg-white dark:bg-[#111827]/80 border border-slate-200 dark:border-white/10 p-5 flex flex-col justify-between gap-4 {{ $i >= 3 ? 'hidden md:flex' : '' }}">
                            <div class="flex items-center justify-between gap-2">
                                <div class="h-4 w-24 rounded-full bg-slate-200 dark:bg-white/10 animate-pulse"></div>
                                <div class="h-4 w-16 rounded-full bg-slate-200 dark:bg-white/10 animate-pulse"></div>
                            </div>
                            <div class="space-y-3">
                                <div class="flex items-center justify-between">
                                    <div class="h-5 w-28 rounded bg-slate-200 dark:bg-white/10 animate-pulse"></div>
                                    <div class="h-5 w-16 rounded bg-slate-200 dark:bg-white/10 animate-pulse"></div>
                                </div>
                                <div class="flex items-center justify-between">
                                    <div class="h-5 w-28 rounded bg-slate-200 dark:bg-white/10 animate-pulse"></div>
                                    <div class="h-5 w-16 rounded bg-slate-200 dark:bg-white/10 animate-pulse"></div>
                                </div>
                            </div>
                            <div class="pt-3 border-t border-slate-100 dark:border-white/5 flex items-center justify-between">
                                <div class="h-3.5 w-36 rounded bg-slate-200 dark:bg-white/10 animate-pulse"></div>
                                <div class="h-3.5 w-14 rounded bg-indigo-500/20 animate-pulse"></div>
                            </div>
                        </div>
                    @endfor
                </div>
            </div>
        </div>
    @endif

    @if($isEditorial)
        {{-- ============================================================== --}}
        {{-- 1. HERO + CRICKET NEWS & EDITORIAL STORIES (FRONT & CENTER)   --}}
        {{-- ============================================================== --}}
        <section class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 pt-6 sm:pt-8 pb-6 space-y-6">

            {{-- Top Editorial & Arena Command Strip --}}
            <div class="flex flex-col lg:flex-row lg:items-center lg:justify-between gap-4 p-5 sm:p-6 rounded-3xl bg-white dark:bg-gradient-to-r dark:from-[#0f172a] dark:via-[#131d36] dark:to-[#0f172a] border border-slate-200 dark:border-white/10 shadow-sm dark:shadow-2xl">
                <div class="space-y-1.5">
                    <div class="inline-flex items-center gap-2 px-3 py-1 rounded-full bg-amber-500/10 border border-amber-500/25 text-amber-600 dark:text-amber-400 text-[11px] font-black uppercase tracking-wider">
                        <span class="w-2 h-2 rounded-full bg-amber-500 animate-pulse"></span>
                        <span>CricApp Editorial & Local Cricket Hub</span>
                    </div>
                    <h1 class="text-2xl sm:text-3xl font-black text-slate-900 dark:text-white tracking-tight">
                        Cricket News, Analysis & Grassroots Live Broadcasts
                    </h1>
                    <p class="text-xs sm:text-sm text-slate-600 dark:text-slate-400 max-w-2xl">
                        Daily cricket stories, tactical breakdowns & coaching insights — plus free tools to organize local matches and broadcast live with multi-camera scoreboards.
                    </p>
                </div>

                <div class="flex flex-wrap items-center gap-2.5 shrink-0">
                    <a href="{{ route('matches.create') }}"
                       class="inline-flex items-center gap-2 px-4 py-2.5 rounded-xl bg-gradient-to-r from-emerald-600 to-teal-600 hover:from-emerald-500 hover:to-teal-500 text-white font-black text-xs uppercase tracking-wider shadow-lg shadow-emerald-600/25 transition active:scale-95">
                        <span>🏏</span>
                        <span>Organize Match</span>
                    </a>
                    <a href="{{ route('tournaments.create') }}"
                       class="inline-flex items-center gap-2 px-4 py-2.5 rounded-xl bg-indigo-600 hover:bg-indigo-500 text-white font-black text-xs uppercase tracking-wider shadow-lg shadow-indigo-600/25 transition active:scale-95">
                        <span>🏆</span>
                        <span>Create Tournament</span>
                    </a>
                    <a href="#live-match-center"
                       class="inline-flex items-center gap-2 px-3.5 py-2.5 rounded-xl bg-slate-100 hover:bg-slate-200 dark:bg-white/10 dark:hover:bg-white/15 border border-slate-200 dark:border-white/10 text-slate-700 dark:text-slate-200 font-bold text-xs transition">
                        <span>📊 Live Scoreboards</span>
                    </a>
                </div>
            </div>

            {{-- Category Quick Filters --}}
            <div class="flex items-center gap-2 overflow-x-auto pb-1 no-scrollbar text-xs">
                <a href="{{ route('articles.index') }}"
                   class="px-3.5 py-2 rounded-xl font-black whitespace-nowrap bg-amber-500 text-slate-950 shadow-sm hover:bg-amber-400 transition">
                    📰 All Stories ({{ $articleCountLabel }})
                </a>
                @foreach(['Match Report', 'Tournament News', 'Cricket Tips', 'Local Stories', 'Opinion & Analysis'] as $cat)
                    <a href="{{ route('articles.index', ['category' => $cat]) }}"
                       class="px-3.5 py-2 rounded-xl font-bold whitespace-nowrap bg-white dark:bg-[#131b2e] border border-slate-200 dark:border-white/10 text-slate-700 dark:text-slate-300 hover:border-amber-500/40 hover:text-amber-600 dark:hover:text-amber-400 transition">
                        {{ $cat }}
                    </a>
                @endforeach
            </div>

            {{-- Lead Featured Article --}}
            @if($leadArticle)
                <article class="rounded-3xl bg-white dark:bg-gradient-to-br dark:from-[#182238] dark:via-[#11192c] dark:to-slate-950 border border-slate-200 dark:border-white/10 overflow-hidden shadow-sm dark:shadow-2xl group">
                    <div class="grid grid-cols-1 lg:grid-cols-12 lg:items-center">
                        <div class="lg:col-span-7 bg-slate-100 dark:bg-slate-950 lg:h-full flex items-center">
                            <a href="{{ route('articles.show', $leadArticle->slug) }}" class="relative w-full aspect-video overflow-hidden bg-slate-950 block">
                                <img src="{{ $leadArticle->cover_image_url }}"
                                     alt="{{ $leadArticle->title }}"
                                     width="800"
                                     height="450"
                                     loading="eager"
                                     fetchpriority="high"
                                     decoding="async"
                                     onerror="this.onerror=null; this.src='https://images.unsplash.com/photo-1540747913346-19e32dc3e97e?auto=format&fit=crop&w=1200&q=80';"
                                     class="absolute inset-0 w-full h-full object-cover group-hover:scale-105 transition duration-500" />
                                <div class="absolute inset-0 bg-gradient-to-t from-slate-950/85 via-slate-950/20 to-transparent"></div>
                                <div class="absolute top-4 left-4 flex items-center gap-2">
                                    <span class="px-3 py-1 rounded-full text-[10px] font-black uppercase tracking-wider bg-amber-500 text-slate-950 shadow-lg">
                                        ★ Featured Story
                                    </span>
                                    <span class="px-2.5 py-1 rounded-full text-[10px] font-black uppercase tracking-wider bg-slate-950/80 text-amber-300 border border-white/15 backdrop-blur">
                                        {{ $leadArticle->category }}
                                    </span>
                                </div>
                            </a>
                        </div>

                        <div class="lg:col-span-5 p-6 sm:p-8 flex flex-col justify-between gap-5">
                            <div class="space-y-3">
                                <div class="flex items-center gap-3 text-xs text-slate-500 dark:text-slate-400 font-semibold">
                                    <span>⏱️ {{ $leadArticle->reading_time ?: 4 }} min read</span>
                                    <span>•</span>
                                    <span>{{ optional($leadArticle->published_at)->format('d M Y') ?? 'Latest' }}</span>
                                </div>
                                <h2 class="text-xl sm:text-2xl font-black text-slate-900 dark:text-white leading-tight group-hover:text-amber-600 dark:group-hover:text-amber-400 transition">
                                    <a href="{{ route('articles.show', $leadArticle->slug) }}">
                                        {{ $leadArticle->title }}
                                    </a>
                                </h2>
                                <p class="text-xs sm:text-sm text-slate-600 dark:text-slate-300 line-clamp-3 leading-relaxed">
                                    {{ $leadArticle->excerpt }}
                                </p>
                            </div>

                            <div class="flex items-center justify-between pt-4 border-t border-slate-100 dark:border-white/10">
                                <div class="text-xs font-bold text-slate-700 dark:text-slate-300">
                                    ✍️ {{ $leadArticle->author_name ?: 'CricApp Editorial' }}
                                </div>
                                <a href="{{ route('articles.show', $leadArticle->slug) }}"
                                   class="inline-flex items-center gap-2 px-4 py-2.5 rounded-xl bg-amber-500 hover:bg-amber-400 text-slate-950 font-black text-xs uppercase tracking-wider shadow-md transition">
                                    <span>Read Story</span>
                                    <span>→</span>
                                </a>
                            </div>
                        </div>
                    </div>
                </article>
            @endif
        </section>

        {{-- ============================================================== --}}
        {{-- 2. SCOREBOARDS & MATCH CARDS (RIGHT BELOW TOP STORY ON /)       --}}
        {{-- ============================================================== --}}
        <section id="live-match-center" class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 pt-2 pb-2">
            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2 pb-2">
                <div>
                    <span class="text-[10px] font-black uppercase tracking-wider text-indigo-600 dark:text-indigo-400">Global & Local Ticker</span>
                    <h2 class="text-xl font-black text-slate-900 dark:text-white">Scoreboards & Match Fixtures</h2>
                </div>
                <a href="{{ route('live-scores.index', ['section' => 'local']) }}" class="text-xs font-bold text-indigo-600 dark:text-indigo-400 hover:underline">
                    Open Full Scoreboard View →
                </a>
            </div>
        </section>

        <div id="live-scores-root"
             data-live='@json($live)'
             data-scheduled='@json($scheduled)'
             data-completed='@json($completed)'
             data-cache-ttl='{{ ($cacheTtl["current_matches"] ?? 900) / 60 }}'
             data-initial-tab='{{ $tab ?? "live" }}'
             data-initial-section='{{ $section ?? "international" }}'
             data-needs-fetch='{{ !empty($needsFetch) ? "true" : "false" }}'>
            <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-8">
                <x-cricket-loader inline="true" label="Loading scoreboards..." />
            </div>
        </div>

        {{-- ============================================================== --}}
        {{-- 3. MORE LATEST NEWS & ARTICLE CARDS (BELOW MATCH CARDS)        --}}
        {{-- ============================================================== --}}
        <section class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-6 space-y-6">
            {{-- More Latest News Grid --}}
            @if($gridArticles->isNotEmpty())
                <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-5">
                    @foreach($gridArticles as $art)
                        <article class="group rounded-2xl bg-white dark:bg-[#11192d] border border-slate-200 dark:border-white/10 hover:border-amber-500/40 transition duration-300 overflow-hidden shadow-sm dark:shadow-lg flex flex-col justify-between">
                            <div>
                                <a href="{{ route('articles.show', $art->slug) }}" class="relative w-full aspect-video overflow-hidden bg-slate-950 block">
                                    <img src="{{ $art->cover_image_url }}"
                                         alt="{{ $art->title }}"
                                         onerror="this.onerror=null; this.src='https://images.unsplash.com/photo-1531415074968-036ba1b575da?auto=format&fit=crop&w=1200&q=80';"
                                         class="absolute inset-0 w-full h-full object-cover group-hover:scale-105 transition duration-500"
                                         loading="lazy" />
                                    <div class="absolute inset-0 bg-gradient-to-t from-slate-950/90 via-slate-950/20 to-transparent"></div>
                                    <span class="absolute top-3 left-3 px-2.5 py-1 rounded-lg text-[10px] font-black uppercase tracking-wider bg-slate-950/80 border border-white/15 text-amber-300 backdrop-blur-md">
                                        {{ $art->category }}
                                    </span>
                                    <span class="absolute bottom-2.5 right-3 text-[10px] text-slate-200 font-bold bg-slate-950/75 px-2 py-0.5 rounded-md">
                                        ⏱️ {{ $art->reading_time ?: 4 }} min
                                    </span>
                                </a>

                                <div class="p-4 sm:p-5 space-y-2">
                                    <h3 class="text-sm sm:text-base font-black text-slate-900 dark:text-white group-hover:text-amber-600 dark:group-hover:text-amber-400 transition line-clamp-2 leading-snug">
                                        <a href="{{ route('articles.show', $art->slug) }}">
                                            {{ $art->title }}
                                        </a>
                                    </h3>
                                    <p class="text-xs text-slate-600 dark:text-slate-400 line-clamp-2 leading-relaxed">
                                        {{ $art->excerpt }}
                                    </p>
                                </div>
                            </div>

                            <div class="px-4 sm:px-5 pb-4 pt-2 flex items-center justify-between text-xs text-slate-500 dark:text-slate-400 border-t border-slate-100 dark:border-white/5">
                                <span class="font-semibold text-slate-700 dark:text-slate-300 truncate max-w-[150px]">
                                    {{ optional($art->published_at)->format('d M Y') ?? 'Recent' }}
                                </span>
                                <a href="{{ route('articles.show', $art->slug) }}"
                                   class="text-amber-600 dark:text-amber-400 font-black hover:text-amber-500 dark:hover:text-amber-300 inline-flex items-center gap-1">
                                    <span>Read</span>
                                    <span>→</span>
                                </a>
                            </div>
                        </article>
                    @endforeach
                </div>
            @endif

            @if($allArticles->isEmpty())
                <div class="p-8 rounded-3xl bg-white dark:bg-[#11192d] border border-slate-200 dark:border-white/10 text-center space-y-3">
                    <h2 class="text-lg font-black text-slate-900 dark:text-white">Cricket Newsroom & Tactical Magazine</h2>
                    <p class="text-xs text-slate-600 dark:text-slate-400">Read curated match previews, coaching tips, and local tournament stories.</p>
                    <a href="{{ route('articles.index') }}" class="inline-flex items-center gap-2 px-5 py-2.5 rounded-xl bg-amber-500 text-slate-950 font-black text-xs uppercase">
                        <span>Explore All Articles →</span>
                    </a>
                </div>
            @else
                <div class="flex justify-center pt-1">
                    <a href="{{ route('articles.index') }}"
                       class="inline-flex items-center gap-2 px-6 py-3 rounded-2xl bg-amber-500 hover:bg-amber-400 text-slate-950 font-black text-xs uppercase tracking-wider shadow-lg shadow-amber-500/20 transition">
                        <span>Browse All News & Stories ({{ $articleCountLabel }})</span>
                        <span>→</span>
                    </a>
                </div>
            @endif
        </section>
    @endif

    {{-- ============================================================== --}}
    {{-- 2. MATCH ORGANIZE & LIVE MULTI-CAMERA BROADCAST SHOWCASE      --}}
    {{-- ============================================================== --}}
    <section id="organize-broadcast-showcase" class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-6">
        <div class="p-6 sm:p-8 rounded-3xl bg-white dark:bg-gradient-to-br dark:from-slate-900 dark:via-[#0f1c36] dark:to-slate-950 border border-slate-200 dark:border-indigo-500/25 shadow-sm dark:shadow-2xl text-slate-900 dark:text-white space-y-7">

            {{-- Showcase Banner + Feature Breakdown --}}
            <div class="grid grid-cols-1 lg:grid-cols-12 gap-6 items-center">
                <div class="lg:col-span-7 space-y-4">
                    <div class="flex flex-wrap items-center gap-2">
                        <span class="px-3 py-1 rounded-full text-[10px] font-black uppercase tracking-wider bg-rose-500/15 dark:bg-rose-500/20 text-rose-700 dark:text-rose-300 border border-rose-500/30 flex items-center gap-1.5">
                            <span class="w-2 h-2 rounded-full bg-rose-500 animate-ping"></span>
                            <span>Match Organize & Live Broadcast Arena</span>
                        </span>
                        @if(($liveBroadcastCount ?? 0) > 0)
                            <span class="px-3 py-1 rounded-full text-[10px] font-black uppercase bg-emerald-500/15 dark:bg-emerald-500/20 text-emerald-700 dark:text-emerald-300 border border-emerald-500/30">
                                {{ $liveBroadcastCount }} Active Live {{ $liveBroadcastCount === 1 ? 'Match' : 'Matches' }}
                            </span>
                        @endif
                    </div>

                    <h2 class="text-2xl sm:text-3xl font-black text-slate-900 dark:text-white leading-tight">
                        Host Local Matches, Score Ball-by-Ball &amp; Broadcast Live
                    </h2>
                    <p class="text-xs sm:text-sm text-slate-600 dark:text-slate-300 leading-relaxed max-w-2xl">
                        Bring TV-grade cricket coverage to your own ground. Create a match in 30 seconds, track player career stats, invite mobile cameras for multi-angle streaming, and share a live watch link with spectators — 100% free.
                    </p>

                    <div class="flex flex-wrap items-center gap-3 pt-1">
                        <a href="{{ route('matches.create') }}"
                           class="inline-flex items-center gap-2 px-5 py-3 rounded-xl bg-gradient-to-r from-emerald-500 to-teal-500 hover:from-emerald-400 hover:to-teal-400 text-slate-950 font-black text-xs uppercase tracking-wider shadow-lg shadow-emerald-500/25 transition">
                            <span>🎥 Organize Match & Go Live</span>
                        </a>
                        <a href="{{ route('tournaments.create') }}"
                           class="inline-flex items-center gap-2 px-4 py-3 rounded-xl bg-indigo-600 hover:bg-indigo-500 text-white font-black text-xs uppercase tracking-wider shadow-lg transition">
                            <span>🏆 Start Tournament</span>
                        </a>
                        <a href="{{ route('matches.index') }}"
                           class="inline-flex items-center gap-2 px-4 py-3 rounded-xl bg-slate-100 dark:bg-white/10 hover:bg-slate-200 dark:hover:bg-white/20 text-slate-800 dark:text-white font-bold text-xs border border-slate-200 dark:border-white/15 transition">
                            <span>Explore Match Center →</span>
                        </a>
                    </div>
                </div>

                <div class="lg:col-span-5 grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-1 gap-3">
                    <div class="p-4 rounded-2xl bg-slate-50 dark:bg-white/[0.04] border border-slate-200 dark:border-white/10 flex items-start gap-3">
                        <div class="w-10 h-10 rounded-xl bg-emerald-500/15 border border-emerald-500/30 flex items-center justify-center text-lg shrink-0">📱</div>
                        <div>
                            <h3 class="font-black text-sm text-slate-900 dark:text-white">Multi-Phone Camera Switching</h3>
                            <p class="text-[11px] text-slate-600 dark:text-slate-300 mt-0.5">Match organizers invite cameramen via private camera links to switch live angles like a TV OB-Van.</p>
                        </div>
                    </div>
                    <div class="p-4 rounded-2xl bg-slate-50 dark:bg-white/[0.04] border border-slate-200 dark:border-white/10 flex items-start gap-3">
                        <div class="w-10 h-10 rounded-xl bg-rose-500/15 border border-rose-500/30 flex items-center justify-center text-lg shrink-0">🎬</div>
                        <div>
                            <h3 class="font-black text-sm text-slate-900 dark:text-white">Instant Slow-Mo Replay &amp; TV Graphics</h3>
                            <p class="text-[11px] text-slate-600 dark:text-slate-300 mt-0.5">Trigger dual-angle replays, live score tickers, squads &amp; boundary banners directly on viewer screens.</p>
                        </div>
                    </div>
                    <div class="p-4 rounded-2xl bg-slate-50 dark:bg-white/[0.04] border border-slate-200 dark:border-white/10 flex items-start gap-3 sm:col-span-2 lg:col-span-1">
                        <div class="w-10 h-10 rounded-xl bg-amber-500/15 border border-amber-500/30 flex items-center justify-center text-lg shrink-0">📊</div>
                        <div>
                            <h3 class="font-black text-sm text-slate-900 dark:text-white">Automatic Player Passports &amp; Points Tables</h3>
                            <p class="text-[11px] text-slate-600 dark:text-slate-300 mt-0.5">Every run and wicket updates player profiles, NRR standings &amp; ball-by-ball scorecards automatically.</p>
                        </div>
                    </div>
                </div>
            </div>

            {{-- Live & Recent Community Match Broadcasts Strip --}}
            @if(isset($showcaseMatches) && $showcaseMatches->isNotEmpty())
                <div class="space-y-3 pt-4 border-t border-slate-200 dark:border-white/10">
                    <div class="flex items-center justify-between">
                        <h3 class="text-xs font-black uppercase tracking-wider text-slate-700 dark:text-slate-300 flex items-center gap-2">
                            <span class="w-2 h-2 rounded-full bg-rose-500 animate-pulse"></span>
                            <span>Community &amp; Organized Local Matches</span>
                        </h3>
                        <a href="{{ route('live-scores.index', ['section' => 'local']) }}" class="text-xs font-bold text-amber-600 dark:text-amber-400 hover:text-amber-500 dark:hover:text-amber-300">
                            View Local Live Arena →
                        </a>
                    </div>

                    <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-4">
                        @foreach($showcaseMatches as $lm)
                            <div class="p-4 rounded-2xl bg-slate-50 dark:bg-slate-950/75 border {{ ($lm->is_live_broadcast ?? false) || $lm->status === 'live' ? 'border-rose-500/40' : 'border-slate-200 dark:border-white/10' }} flex flex-col justify-between gap-3 hover:border-indigo-400/50 transition">
                                <div class="space-y-2">
                                    <div class="flex items-center justify-between gap-2">
                                        <span class="text-[10px] font-black uppercase text-indigo-600 dark:text-indigo-300 truncate">
                                            {{ $lm->tournament_name ?: 'Community Match' }}
                                        </span>
                                        @if($lm->is_live_broadcast ?? false)
                                            <span class="px-2 py-0.5 rounded-full bg-rose-600 text-white text-[9px] font-black uppercase animate-pulse shrink-0">
                                                ● LIVE STREAM
                                            </span>
                                        @elseif($lm->status === 'live')
                                            <span class="px-2 py-0.5 rounded-full bg-emerald-500/15 dark:bg-emerald-500/20 text-emerald-700 dark:text-emerald-300 border border-emerald-500/30 text-[9px] font-black uppercase shrink-0">
                                                LIVE SCORE
                                            </span>
                                        @else
                                            <span class="px-2 py-0.5 rounded-full bg-slate-200 dark:bg-white/10 text-slate-700 dark:text-slate-300 text-[9px] font-bold uppercase shrink-0">
                                                {{ $lm->status }}
                                            </span>
                                        @endif
                                    </div>

                                    <div class="space-y-1 text-sm font-black">
                                        <div class="flex items-center justify-between gap-2">
                                            <span class="truncate text-slate-900 dark:text-white">{{ $lm->team1_name }}</span>
                                            <span class="font-mono text-emerald-600 dark:text-emerald-400 shrink-0">{{ $lm->team1_score ?? 0 }}/{{ $lm->team1_wickets ?? 0 }} <span class="text-[10px] text-slate-500 dark:text-slate-400">({{ $lm->team1_overs ?? '0.0' }})</span></span>
                                        </div>
                                        <div class="flex items-center justify-between gap-2">
                                            <span class="truncate text-slate-700 dark:text-slate-200">{{ $lm->team2_name }}</span>
                                            <span class="font-mono text-amber-600 dark:text-amber-300 shrink-0">{{ $lm->team2_score ?? 0 }}/{{ $lm->team2_wickets ?? 0 }} <span class="text-[10px] text-slate-500 dark:text-slate-400">({{ $lm->team2_overs ?? '0.0' }})</span></span>
                                        </div>
                                    </div>

                                    <div class="text-[11px] text-slate-500 dark:text-slate-400 truncate">
                                        📍 {{ $lm->venue ?: 'Local Ground' }} • {{ $lm->overs ?? 20 }} Ov
                                    </div>
                                </div>

                                <div class="flex items-center gap-2 pt-2 border-t border-slate-200 dark:border-white/10">
                                    @if(($lm->is_live_broadcast ?? false) || $lm->status === 'live')
                                        <a href="{{ $lm->public_watch_url }}"
                                           class="flex-1 text-center py-2 rounded-xl bg-rose-600 hover:bg-rose-500 text-white font-black text-xs transition">
                                            📺 Watch Live
                                        </a>
                                    @endif
                                    <a href="{{ $lm->scorecard_url }}"
                                       class="flex-1 text-center py-2 rounded-xl bg-slate-200 dark:bg-white/10 hover:bg-slate-300 dark:hover:bg-white/20 text-slate-900 dark:text-white font-bold text-xs transition">
                                        📋 Scorecard
                                    </a>
                                </div>
                            </div>
                        @endforeach
                    </div>
                </div>
            @endif

            {{-- Featured Tournaments Strip --}}
            @if(isset($showcaseTournaments) && $showcaseTournaments->isNotEmpty())
                <div class="grid grid-cols-1 md:grid-cols-2 gap-3 pt-2">
                    @foreach($showcaseTournaments as $st)
                        <a href="{{ route('tournaments.show', $st) }}"
                           class="p-4 rounded-2xl bg-slate-50 dark:bg-white/[0.04] hover:bg-slate-100 dark:hover:bg-white/[0.08] border border-amber-500/30 dark:border-amber-500/20 flex items-center justify-between gap-3 transition">
                            <div class="min-w-0">
                                <div class="text-[10px] font-black uppercase text-amber-600 dark:text-amber-400">🏆 Featured Tournament</div>
                                <div class="font-black text-sm text-slate-900 dark:text-white truncate">{{ $st->name }}</div>
                                <div class="text-[11px] text-slate-500 dark:text-slate-400 mt-0.5">{{ strtoupper(str_replace('_', ' ', $st->format)) }} • {{ $st->overs }} Ov • {{ $st->fixtures_count ?? 0 }} Matches</div>
                            </div>
                            <span class="px-3 py-1.5 rounded-xl bg-amber-500 text-slate-950 font-black text-xs shrink-0">View →</span>
                        </a>
                    @endforeach
                </div>
            @endif

        </div>
    </section>

    @if(!$isEditorial)
        {{-- Secondary Magazine Showcase when user explicitly opened /live-scores --}}
        @if(isset($articles) && $articles->count() > 0)
            <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 pb-12 pt-4">
                <div class="p-6 sm:p-8 rounded-3xl bg-white dark:bg-[#0e1628] border border-slate-200 dark:border-white/10 shadow-sm dark:shadow-2xl space-y-6">
                    <div class="flex items-center justify-between gap-4 pb-4 border-b border-slate-200 dark:border-white/10">
                        <div>
                            <h2 class="text-xl font-black text-slate-900 dark:text-white">📰 Latest Cricket News & Tactical Stories</h2>
                            <p class="text-xs text-slate-600 dark:text-slate-400 mt-1">Deep tactical breakdowns, coaching tips & grassroots coverage.</p>
                        </div>
                        <a href="{{ route('articles.index') }}" class="px-4 py-2 rounded-xl bg-amber-500 text-slate-950 font-black text-xs uppercase">All Stories →</a>
                    </div>
                    <div class="grid grid-cols-1 md:grid-cols-3 gap-5">
                        @foreach($articles->take(3) as $art)
                            <article class="rounded-2xl bg-slate-50 dark:bg-slate-900/80 border border-slate-200 dark:border-white/10 overflow-hidden flex flex-col justify-between">
                                <a href="{{ route('articles.show', $art->slug) }}" class="relative block w-full aspect-video bg-slate-950 overflow-hidden">
                                    <img src="{{ $art->cover_image_url }}" alt="{{ $art->title }}" class="absolute inset-0 w-full h-full object-cover" loading="lazy" />
                                </a>
                                <div class="p-4 space-y-2">
                                    <span class="text-[10px] font-black uppercase text-amber-500">{{ $art->category }}</span>
                                    <h3 class="text-sm font-black text-slate-900 dark:text-white line-clamp-2">
                                        <a href="{{ route('articles.show', $art->slug) }}">{{ $art->title }}</a>
                                    </h3>
                                </div>
                            </article>
                        @endforeach
                    </div>
                </div>
            </div>
        @endif
    @endif

</div>
@endsection
