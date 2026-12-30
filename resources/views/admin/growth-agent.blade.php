@extends('layouts.app')

@section('title', 'CricApp Auto-Growth Agent | Admin')
@section('robots', 'noindex, nofollow')

@section('content')
<div class="py-6 sm:py-8 bg-slate-50 dark:bg-[#080d1a] min-h-screen text-slate-900 dark:text-slate-100 font-sans transition-colors">
    <div class="max-w-6xl mx-auto px-4 sm:px-6 space-y-6">

        <div class="flex flex-wrap items-center justify-between gap-4 border-b border-slate-200 dark:border-white/10 pb-5">
            <div>
                <div class="inline-flex items-center gap-2 px-3 py-1 rounded-full bg-emerald-50 dark:bg-emerald-500/15 border border-emerald-200 dark:border-emerald-500/30 text-emerald-700 dark:text-emerald-300 text-xs font-black uppercase tracking-wider mb-2">
                    🤖 CricApp Auto-Growth Agent (Develop)
                </div>
                <h1 class="text-2xl sm:text-3xl font-black text-slate-900 dark:text-white">Match-Triggered Auto Content &amp; Promotion Hub</h1>
                <p class="text-xs sm:text-sm text-slate-600 dark:text-slate-400 mt-1">
                    Scan live &amp; upcoming matches to generate SEO articles, broadcast across official channels, and get ready-to-share copy packs for Quora/Reddit.
                </p>
            </div>

            <div class="flex flex-wrap items-center gap-2.5">
                <a href="{{ route('admin.database-backup') }}" download class="px-3.5 py-2 rounded-xl bg-violet-600 hover:bg-violet-500 text-white text-xs font-bold shadow-xs transition">
                    🗄️ Download DB Backup (.sql)
                </a>
                <a href="{{ route('reels.index') }}" class="px-3.5 py-2 rounded-xl bg-white hover:bg-slate-100 dark:bg-slate-800 dark:hover:bg-slate-700 border border-slate-200 dark:border-white/10 text-xs font-bold text-slate-800 dark:text-slate-200 shadow-xs transition">
                    🎬 Reel Studio
                </a>
                <form method="POST" action="{{ route('growth.run') }}" class="flex items-center gap-2">
                    @csrf
                    <input type="hidden" name="limit" value="1">
                    <label class="inline-flex items-center gap-1.5 text-xs font-bold text-slate-700 dark:text-slate-300 px-2.5 py-2 rounded-xl bg-white dark:bg-slate-900 border border-slate-200 dark:border-white/10 shadow-xs cursor-pointer">
                        <input type="checkbox" name="broadcast" value="1" class="rounded text-emerald-500 bg-white dark:bg-slate-950 border-slate-300 dark:border-white/20">
                        <span>Auto-Broadcast</span>
                    </label>
                    <label class="inline-flex items-center gap-1.5 text-xs font-bold text-slate-700 dark:text-slate-300 px-2.5 py-2 rounded-xl bg-white dark:bg-slate-900 border border-slate-200 dark:border-white/10 shadow-xs cursor-pointer">
                        <input type="checkbox" name="auto_reel" value="1" class="rounded text-amber-500 bg-white dark:bg-slate-950 border-slate-300 dark:border-white/20">
                        <span>Auto-Reel (YT/IG)</span>
                    </label>
                    <button type="submit" class="px-4 py-2 rounded-xl bg-gradient-to-r from-emerald-500 to-teal-500 hover:from-emerald-400 hover:to-teal-400 text-slate-950 text-xs font-black uppercase tracking-wider shadow-lg transition cursor-pointer">
                        ⚡ Scan &amp; Generate Now
                    </button>
                </form>
            </div>
        </div>

        @if(session('agent_status'))
            <div class="p-4 rounded-2xl bg-emerald-50 dark:bg-emerald-500/15 border border-emerald-200 dark:border-emerald-500/30 text-emerald-800 dark:text-emerald-200 text-xs sm:text-sm font-bold">
                {{ session('agent_status') }}
            </div>
        @endif

        <!-- Channel Status Grid -->
        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-3">
            <div class="p-4 rounded-2xl bg-white dark:bg-slate-900/90 border border-slate-200 dark:border-white/10 shadow-xs">
                <div class="text-[11px] font-bold uppercase text-slate-500 dark:text-slate-400">IndexNow (Bing/AI)</div>
                <div class="text-sm font-black text-emerald-600 dark:text-emerald-400 mt-1">✅ Active</div>
            </div>
            <div class="p-4 rounded-2xl bg-white dark:bg-slate-900/90 border border-slate-200 dark:border-white/10 shadow-xs">
                <div class="text-[11px] font-bold uppercase text-slate-500 dark:text-slate-400">Facebook Page</div>
                @if($channels['facebook']['connected'])
                    <div class="text-sm font-black text-emerald-600 dark:text-emerald-400 mt-1">✅ {{ $channels['facebook']['page_name'] }}</div>
                @else
                    <div class="text-sm font-bold text-amber-600 dark:text-amber-400 mt-1">⚠️ Connect in Reel Studio</div>
                @endif
            </div>
            <div class="p-4 rounded-2xl bg-white dark:bg-slate-900/90 border border-slate-200 dark:border-white/10 shadow-xs">
                <div class="text-[11px] font-bold uppercase text-slate-500 dark:text-slate-400">Telegram Channel</div>
                @if($channels['telegram']['connected'])
                    <div class="text-sm font-black text-emerald-600 dark:text-emerald-400 mt-1">✅ {{ $channels['telegram']['target'] }}</div>
                @else
                    <div class="text-xs font-bold text-amber-600 dark:text-amber-400 mt-1">Set TELEGRAM_BOT_TOKEN &amp; TELEGRAM_CHANNEL_ID</div>
                @endif
            </div>
            <div class="p-4 rounded-2xl bg-white dark:bg-slate-900/90 border border-slate-200 dark:border-white/10 shadow-xs">
                <div class="text-[11px] font-bold uppercase text-slate-500 dark:text-slate-400">YouTube Channel</div>
                <div class="text-sm font-black {{ $channels['youtube']['connected'] ? 'text-emerald-600 dark:text-emerald-400' : 'text-amber-600 dark:text-amber-400' }} mt-1">
                    {{ $channels['youtube']['connected'] ? '✅ ' . ($channels['youtube']['account_name'] ?? 'Connected') : '⚠️ Not Connected' }}
                </div>
            </div>
            <div class="p-4 rounded-2xl bg-white dark:bg-slate-900/90 border border-slate-200 dark:border-white/10 shadow-xs">
                <div class="text-[11px] font-bold uppercase text-slate-500 dark:text-slate-400">Cron &amp; Auto-Reel</div>
                <div class="text-sm font-black {{ $autoEnabled ? 'text-emerald-600 dark:text-emerald-400' : 'text-slate-600 dark:text-slate-400' }} mt-1">
                    {{ $autoEnabled ? '🟢 Cron Active' : '⏸️ Manual Mode' }} {{ !empty($autoReelEnabled) ? '• 🎬 Auto-Reel ON' : '' }}
                </div>
            </div>
        </div>

        <!-- Live & Upcoming Matches Detected -->
        <div class="rounded-3xl bg-white dark:bg-slate-900/80 border border-slate-200 dark:border-white/10 p-5 space-y-3 shadow-sm">
            <h2 class="text-base font-black text-slate-900 dark:text-white">📡 Live &amp; Upcoming Target Matches ({{ count($matches) }})</h2>
            @if(empty($matches))
                <p class="text-xs text-slate-600 dark:text-slate-400">No live or upcoming matches found in the feed right now.</p>
            @else
                <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
                    @foreach($matches as $m)
                        @php($mId = (string) ($m['id'] ?? $m['match_id'] ?? ''))
                        @php($mMode = $m['agent_schedule']['mode'] ?? 'auto')
                        <div class="p-3.5 rounded-2xl bg-slate-50 dark:bg-slate-950/80 border border-slate-200 dark:border-white/10 space-y-2.5">
                            <div class="flex items-center justify-between gap-3">
                                <div class="min-w-0">
                                    <div class="text-xs font-black text-slate-900 dark:text-white truncate">{{ $m['name'] ?? 'Cricket Match' }}</div>
                                    <div class="text-[11px] text-slate-500 dark:text-slate-400 truncate">{{ $m['series'] ?? '' }} • {{ $m['venue'] ?? '' }}</div>
                                    <div class="text-[11px] font-semibold text-amber-600 dark:text-amber-300 mt-0.5 truncate">{{ $m['status'] ?? '' }}</div>
                                    @if(!empty($m['agent_schedule']['badge']))
                                        <div class="text-[10px] font-bold text-emerald-600 dark:text-emerald-300 mt-1 truncate">{{ $m['agent_schedule']['badge'] }}</div>
                                    @endif
                                </div>
                                <span class="shrink-0 px-2.5 py-1 rounded-full text-[10px] font-black uppercase {{ !empty($m['matchStarted']) && empty($m['matchEnded']) ? 'bg-rose-100 dark:bg-rose-500/20 text-rose-700 dark:text-rose-300 border border-rose-200 dark:border-rose-500/40' : 'bg-slate-200 dark:bg-slate-800 text-slate-700 dark:text-slate-300' }}">
                                    {{ !empty($m['matchEnded']) ? 'Result' : (!empty($m['matchStarted']) ? 'LIVE' : 'Upcoming') }}
                                </span>
                            </div>

                            @if($mId !== '')
                                <div class="flex flex-wrap items-center justify-between gap-2 pt-2 border-t border-slate-200 dark:border-white/5">
                                    <form method="POST" action="{{ route('growth.match.mode') }}" class="flex items-center gap-1.5">
                                        @csrf
                                        <input type="hidden" name="match_id" value="{{ $mId }}">
                                        <span class="text-[10px] text-slate-500 dark:text-slate-400 font-bold">Cron:</span>
                                        <select name="mode" onchange="this.form.submit()" class="bg-white dark:bg-slate-900 border border-slate-300 dark:border-white/15 rounded-lg px-2 py-1 text-[10px] font-bold text-slate-800 dark:text-slate-200 cursor-pointer">
                                            <option value="auto" {{ $mMode === 'auto' ? 'selected' : '' }}>Auto (Article+Reel)</option>
                                            <option value="article_only" {{ $mMode === 'article_only' ? 'selected' : '' }}>Article Only</option>
                                            <option value="reel_only" {{ $mMode === 'reel_only' ? 'selected' : '' }}>Reel Only</option>
                                            <option value="skip" {{ $mMode === 'skip' ? 'selected' : '' }}>Skip</option>
                                        </select>
                                    </form>
                                    <div class="flex items-center gap-1.5">
                                        <form method="POST" action="{{ route('growth.match.run') }}">
                                            @csrf
                                            <input type="hidden" name="match_id" value="{{ $mId }}">
                                            <input type="hidden" name="action" value="article_only">
                                            <button type="submit" class="px-2 py-1 rounded-lg bg-emerald-50 hover:bg-emerald-100 dark:bg-emerald-500/15 dark:hover:bg-emerald-500/25 border border-emerald-200 dark:border-emerald-500/30 text-emerald-700 dark:text-emerald-300 text-[10px] font-bold cursor-pointer" title="Generate & Broadcast Article Only">
                                                📝 Article
                                            </button>
                                        </form>
                                        <form method="POST" action="{{ route('growth.match.run') }}">
                                            @csrf
                                            <input type="hidden" name="match_id" value="{{ $mId }}">
                                            <input type="hidden" name="action" value="reel_only">
                                            <button type="submit" class="px-2 py-1 rounded-lg bg-amber-50 hover:bg-amber-100 dark:bg-amber-500/15 dark:hover:bg-amber-500/25 border border-amber-200 dark:border-amber-500/30 text-amber-700 dark:text-amber-300 text-[10px] font-bold cursor-pointer" title="Generate & Upload Reel Only (no article)">
                                                🎬 Reel
                                            </button>
                                        </form>
                                        <form method="POST" action="{{ route('growth.match.run') }}">
                                            @csrf
                                            <input type="hidden" name="match_id" value="{{ $mId }}">
                                            <input type="hidden" name="action" value="both">
                                            <button type="submit" class="px-2 py-1 rounded-lg bg-indigo-50 hover:bg-indigo-100 dark:bg-indigo-500/20 dark:hover:bg-indigo-500/30 border border-indigo-200 dark:border-indigo-500/40 text-indigo-700 dark:text-indigo-300 text-[10px] font-bold cursor-pointer" title="Generate Article + Reel Now">
                                                ⚡ Both
                                            </button>
                                        </form>
                                    </div>
                                </div>
                            @endif
                        </div>
                    @endforeach
                </div>
            @endif
        </div>

        <!-- Ready-to-Copy Promotion Packs (Ban-Free Quora, Reddit, Pinterest, WhatsApp) -->
        <div class="space-y-4">
            <h2 class="text-lg font-black text-slate-900 dark:text-white">📣 Safe Promotion Packs (Quora, Reddit, Pinterest &amp; WhatsApp)</h2>
            @foreach($articles as $art)
                @php($pack = $packs[$art->id] ?? null)
                <div class="rounded-3xl bg-white dark:bg-slate-900/80 border border-slate-200 dark:border-white/10 p-5 space-y-4 shadow-sm">
                    <div class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-200 dark:border-white/10 pb-3">
                        <div class="min-w-0">
                            <a href="{{ route('articles.show', $art) }}" target="_blank" class="text-sm sm:text-base font-black text-amber-600 dark:text-amber-300 hover:underline">
                                {{ $art->title }}
                            </a>
                            <div class="text-[11px] text-slate-500 dark:text-slate-400 mt-0.5">{{ $pack['url'] ?? '' }}</div>
                        </div>
                        <div class="flex items-center gap-2">
                            <a href="{{ route('reels.index', ['article_id' => $art->id]) }}" class="px-3 py-1.5 rounded-xl bg-amber-50 dark:bg-amber-500/15 border border-amber-200 dark:border-amber-500/30 text-amber-700 dark:text-amber-300 text-xs font-bold">
                                🎬 Make Reel
                            </a>
                            <form method="POST" action="{{ route('growth.broadcast', $art) }}">
                                @csrf
                                <button type="submit" class="px-3 py-1.5 rounded-xl bg-indigo-600 hover:bg-indigo-500 text-white text-xs font-bold cursor-pointer">
                                    📢 Broadcast TG/FB
                                </button>
                            </form>
                        </div>
                    </div>

                    @if($pack)
                        <div class="grid grid-cols-1 md:grid-cols-2 gap-3 text-xs">
                            <div class="space-y-1">
                                <label class="font-bold text-slate-700 dark:text-slate-300">Quora Answer (1 Contextual Link)</label>
                                <textarea readonly rows="4" class="w-full p-2.5 rounded-xl bg-slate-50 dark:bg-slate-950 border border-slate-200 dark:border-white/10 text-slate-800 dark:text-slate-200">{{ $pack['quora'] }}</textarea>
                            </div>
                            <div class="space-y-1">
                                <label class="font-bold text-slate-700 dark:text-slate-300">Reddit r/IndiaCricket Safe Post (No Link - Rule #10 Safe)</label>
                                <textarea readonly rows="4" class="w-full p-2.5 rounded-xl bg-slate-50 dark:bg-slate-950 border border-slate-200 dark:border-white/10 text-slate-800 dark:text-slate-200">{{ $pack['reddit_safe'] }}</textarea>
                            </div>
                            <div class="space-y-1">
                                <label class="font-bold text-slate-700 dark:text-slate-300">WhatsApp / Telegram Channel Alert</label>
                                <textarea readonly rows="3" class="w-full p-2.5 rounded-xl bg-slate-50 dark:bg-slate-950 border border-slate-200 dark:border-white/10 text-slate-800 dark:text-slate-200">{{ $pack['whatsapp'] }}</textarea>
                            </div>
                            <div class="space-y-1">
                                <label class="font-bold text-slate-700 dark:text-slate-300">Pinterest Pin (Title + Description)</label>
                                <textarea readonly rows="3" class="w-full p-2.5 rounded-xl bg-slate-50 dark:bg-slate-950 border border-slate-200 dark:border-white/10 text-slate-800 dark:text-slate-200">{{ $pack['pinterest_title'] }}&#10;&#10;{{ $pack['pinterest_desc'] }}</textarea>
                            </div>
                        </div>
                    @endif
                </div>
            @endforeach
        </div>

    </div>
</div>
@endsection
