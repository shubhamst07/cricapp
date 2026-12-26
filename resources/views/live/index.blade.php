@extends('layouts.app')

@section('title', 'CricApp.in - Live Cricket Scores, Ball-by-Ball & Local Match Center')
@section('meta_description', 'Follow live international cricket scores, ball-by-ball commentary, local tournament scorecards, cricket news articles, turf ground bookings, and verified umpires on CricApp.in.')
@section('canonical', ($section ?? 'international') === 'local' ? url('/live-scores?section=local') : url('/'))

@section('content')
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

    {{-- 📰 Featured Cricket News & Articles Showcase on Home Page --}}
    @if(isset($articles) && $articles->count() > 0)
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 pb-12 pt-4">
            <div class="p-6 sm:p-8 rounded-3xl bg-white dark:bg-gradient-to-br dark:from-[#0e1628] dark:via-[#111c33] dark:to-[#0e1628] border border-slate-200 dark:border-white/10 shadow-sm dark:shadow-2xl space-y-6">
                <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4 pb-4 border-b border-slate-200 dark:border-white/10">
                    <div>
                        <div class="flex items-center gap-2">
                            <span class="px-2.5 py-1 rounded-full text-[10px] font-black uppercase tracking-wider bg-amber-500/15 text-amber-600 dark:text-amber-400 border border-amber-500/30">
                                📰 Cricket Magazine
                            </span>
                            <span class="w-2 h-2 rounded-full bg-amber-500 animate-pulse"></span>
                        </div>
                        <h2 class="text-xl sm:text-2xl font-black text-slate-900 dark:text-white mt-1.5 tracking-tight flex items-center gap-2">
                            <span>Latest Cricket News & Tactical Stories</span>
                        </h2>
                        <p class="text-xs sm:text-sm text-slate-600 dark:text-slate-400 mt-1">
                            Catch up on deep tactical breakdowns, coaching secrets, and player perspectives.
                        </p>
                    </div>

                    <div class="flex items-center gap-2.5 shrink-0">
                        <a href="{{ route('articles.index') }}" 
                           class="inline-flex items-center gap-2 px-4 py-2.5 rounded-xl bg-amber-500 hover:bg-amber-400 text-slate-950 font-black text-xs uppercase tracking-wider shadow-lg shadow-amber-500/20 transition transform active:scale-95">
                            <span>Browse All Stories (20+)</span>
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M14 5l7 7m0 0l-7 7m7-7H3" />
                            </svg>
                        </a>
                    </div>
                </div>

                <!-- Articles Grid -->
                <div class="grid grid-cols-1 md:grid-cols-3 gap-6">
                    @foreach($articles as $art)
                        <article class="group rounded-2xl bg-white dark:bg-slate-900/80 border border-slate-200 dark:border-white/10 hover:border-amber-500/40 transition duration-300 overflow-hidden shadow-sm dark:shadow-lg hover:shadow-xl dark:hover:shadow-2xl flex flex-col justify-between">
                            <div>
                                <!-- Image with Category Badge -->
                                <div class="relative aspect-video overflow-hidden bg-slate-950">
                                    <img src="{{ $art->cover_image_url }}" 
                                         alt="{{ $art->title }}" 
                                         width="640"
                                         height="360"
                                         onerror="this.onerror=null; this.src='https://images.unsplash.com/photo-1540747913346-19e32dc3e97e?auto=format&fit=crop&w=1200&q=80';"
                                         class="w-full h-full object-cover group-hover:scale-105 transition duration-500" 
                                         loading="lazy"
                                         decoding="async" />
                                    <div class="absolute inset-0 bg-gradient-to-t from-slate-950 via-slate-950/20 to-transparent"></div>
                                    <span class="absolute top-3 left-3 px-2.5 py-1 rounded-lg text-[10px] font-black uppercase tracking-wider bg-slate-950/80 border border-white/20 text-amber-300 backdrop-blur-md">
                                        {{ $art->category }}
                                    </span>
                                    <span class="absolute bottom-3 right-3 text-[10px] text-slate-300 font-bold bg-slate-950/70 px-2 py-0.5 rounded-md backdrop-blur-sm">
                                        ⏱️ {{ $art->reading_time }} min read
                                    </span>
                                </div>

                                <!-- Text Content -->
                                <div class="p-5 space-y-2.5">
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

                            <!-- Card Footer -->
                            <div class="px-5 pb-5 pt-2 flex items-center justify-between text-xs text-slate-500 dark:text-slate-400 border-t border-slate-100 dark:border-white/5">
                                <span class="font-bold text-slate-700 dark:text-slate-300 truncate max-w-[140px]">
                                    ✍️ {{ $art->author_name }}
                                </span>
                                <a href="{{ route('articles.show', $art->slug) }}" 
                                   class="text-amber-600 dark:text-amber-400 font-black hover:text-amber-500 dark:hover:text-amber-300 inline-flex items-center gap-1 group-hover:translate-x-0.5 transition">
                                    <span>Read Story</span>
                                    <span>→</span>
                                </a>
                            </div>
                        </article>
                    @endforeach
                </div>
            </div>
        </div>
    @endif
@endsection
