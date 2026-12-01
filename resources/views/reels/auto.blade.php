@extends('layouts.app')

@section('title', 'Auto Reel Generator | CricApp')
@section('robots', 'noindex, nofollow')

@section('header')
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div class="flex items-center gap-3">
            <a href="{{ route('reels.index') }}" class="p-2 rounded-xl bg-slate-100 dark:bg-white/10 text-slate-700 dark:text-slate-300 hover:bg-slate-200 dark:hover:bg-white/20 transition">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M15 19l-7-7 7-7" />
                </svg>
            </a>
            <div>
                <h2 class="font-black text-xl text-slate-900 dark:text-white flex items-center gap-2">
                    <span>🤖 Auto Reel Generator</span>
                    <span class="px-2 py-0.5 rounded-full text-[10px] font-black uppercase tracking-wider bg-amber-500/15 text-amber-500 border border-amber-500/30">
                        AI Powered
                    </span>
                </h2>
                <p class="text-xs text-slate-500 dark:text-slate-400">
                    Generate cricket reels automatically from articles, matches, or topics. Content → Script → 3D Animation → Voiceover → Video → Publish.
                </p>
            </div>
        </div>
    </div>
@endsection

@section('content')
<div id="auto-reel-root" class="py-6 sm:py-8 bg-slate-950 min-h-screen text-slate-100 font-sans">
    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
        
        @if(session('success'))
            <div class="mb-5 px-4 py-3 rounded-2xl bg-emerald-500/15 border border-emerald-500/30 text-emerald-200 text-xs sm:text-sm font-bold flex items-center justify-between gap-3">
                <span>✅ {{ session('success') }}</span>
            </div>
        @endif
        @if(session('error'))
            <div class="mb-5 px-4 py-3 rounded-2xl bg-rose-500/15 border border-rose-500/30 text-rose-200 text-xs sm:text-sm font-bold">
                ⚠️ {{ session('error') }}
            </div>
        @endif

        <!-- Quick Actions -->
        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4 mb-6">
            <a href="{{ route('articles.index') }}" class="group rounded-2xl bg-slate-900/75 border border-white/10 p-5 space-y-3 hover:border-emerald-500/50 transition">
                <div class="flex items-center gap-3">
                    <div class="p-3 rounded-xl bg-emerald-500/15 text-emerald-400">
                        <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 20H5a2 2 0 01-2-2V6a2 2 0 012-2h10a2 2 0 012 2v1m2 13a2 2 0 01-2-2V7m2 13a2 2 0 002-2V9a2 2 0 00-2-2h-2m-4-3H9M7 16h6M7 8h6v4H7V8z" /></svg>
                    </div>
                    <div>
                        <h4 class="font-bold text-white group-hover:text-emerald-400 transition">From Article</h4>
                        <p class="text-xs text-slate-400">Pick any published article</p>
                    </div>
                </div>
            </a>

            <a href="{{ route('matches.index') }}" class="group rounded-2xl bg-slate-900/75 border border-white/10 p-5 space-y-3 hover:border-blue-500/50 transition">
                <div class="flex items-center gap-3">
                    <div class="p-3 rounded-xl bg-blue-500/15 text-blue-400">
                        <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-6 9l2 2 4-4" /></svg>
                    </div>
                    <div>
                        <h4 class="font-bold text-white group-hover:text-blue-400 transition">From Match</h4>
                        <p class="text-xs text-slate-400">Live or completed match</p>
                    </div>
                </div>
            </a>

            <button onclick="openModal('topic')" class="group rounded-2xl bg-slate-900/75 border border-white/10 p-5 space-y-3 hover:border-amber-500/50 transition text-left w-full">
                <div class="flex items-center gap-3">
                    <div class="p-3 rounded-xl bg-amber-500/15 text-amber-400">
                        <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9.663 17h4.673M12 3v1m6.364 1.636l-.707.707M21 12h-1M4 12H3m3.343-5.657l-.707-.707m2.828 9.9a5 5 0 117.072 0l-.548.547A3.374 3.374 0 0014 18.469V19a2 2 0 11-4 0v-.531c0-.895-.356-1.754-.988-2.386l-.548-.547z" /></svg>
                    </div>
                    <div>
                        <h4 class="font-bold text-white group-hover:text-amber-400 transition">From Topic</h4>
                        <p class="text-xs text-slate-400">e.g. 'Cover drive technique'</p>
                    </div>
                </div>
            </button>

            <button onclick="openModal('custom')" class="group rounded-2xl bg-slate-900/75 border border-white/10 p-5 space-y-3 hover:border-violet-500/50 transition text-left w-full">
                <div class="flex items-center gap-3">
                    <div class="p-3 rounded-xl bg-violet-500/15 text-violet-400">
                        <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 4a2 2 0 114 0v1a1 1 0 001 1h3a1 1 0 011 1v3a1 1 0 01-1 1h-1a2 2 0 100 4h1a1 1 0 011 1v3a1 1 0 01-1 1h-3a1 1 0 01-1-1v-1a2 2 0 10-4 0v1a1 1 0 01-1 1H7a1 1 0 01-1-1v-3a1 1 0 00-1-1H4a2 2 0 110-4h1a1 1 0 001-1V7a1 1 0 011-1h3a1 1 0 001-1V4z" /></svg>
                    </div>
                    <div>
                        <h4 class="font-bold text-white group-hover:text-violet-400 transition">Custom Content</h4>
                        <p class="text-xs text-slate-400">Write your own script</p>
                    </div>
                </div>
            </button>
        </div>

        <!-- Generation Form Modal -->
        <div id="generateModal" class="fixed inset-0 z-50 hidden items-center justify-center p-4 bg-black/60 backdrop-blur-sm">
            <div class="w-full max-w-2xl bg-slate-900 rounded-3xl border border-white/10 shadow-2xl overflow-hidden">
                <div class="flex items-center justify-between p-5 border-b border-white/10">
                    <h3 id="modalTitle" class="font-black text-lg text-white">Generate Reel</h3>
                    <button onclick="closeModal()" class="p-2 rounded-xl hover:bg-white/10 transition text-slate-400 hover:text-white">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" /></svg>
                    </button>
                </div>
                
                <form id="generateForm" class="p-5 space-y-4 max-h-[70vh] overflow-y-auto">
                    <input type="hidden" name="source_type" id="sourceType">
                    
                    <!-- Article Selector -->
                    <div id="articleSection" class="hidden">
                        <label class="block text-xs font-bold uppercase tracking-wider text-slate-400 mb-2">Select Article</label>
                        <select name="source_id" id="articleSelect" class="w-full px-3 py-2 rounded-xl bg-slate-950 border border-white/10 text-sm font-bold text-white" required>
                            <option value="">Choose an article...</option>
                            @foreach($recentArticles as $article)
                                <option value="{{ $article->id }}" data-shot="{{ $articleSuggestions[$article->id]['shot_type'] ?? 'auto' }}" data-reason="{{ $articleSuggestions[$article->id]['reason'] ?? '' }}" data-confidence="{{ $articleSuggestions[$article->id]['confidence'] ?? 50 }}">
                                    {{ Str::limit($article->title, 60) }}
                                </option>
                            @endforeach
                        </select>
                        <div id="articleShotHint" class="mt-2 hidden p-3 rounded-xl bg-emerald-500/10 border border-emerald-500/30">
                            <div class="flex items-center gap-2 text-xs">
                                <span class="px-2 py-1 rounded bg-emerald-500/20 text-emerald-400 font-bold">🤖 Auto-Detected</span>
                                <span class="text-slate-300" id="articleShotText"></span>
                            </div>
                            <p class="text-xs text-slate-400 mt-1" id="articleShotReason"></p>
                        </div>
                    </div>

                    <!-- Match Selector -->
                    <div id="matchSection" class="hidden">
                        <label class="block text-xs font-bold uppercase tracking-wider text-slate-400 mb-2">Select Match</label>
                        <select name="source_id" id="matchSelect" class="w-full px-3 py-2 rounded-xl bg-slate-950 border border-white/10 text-sm font-bold text-white" required>
                            <option value="">Choose a match...</option>
                            @foreach($recentMatches as $match)
                                <option value="{{ $match->id }}" data-shot="{{ $matchSuggestions[$match->id]['shot_type'] ?? 'auto' }}" data-reason="{{ $matchSuggestions[$match->id]['reason'] ?? '' }}" data-confidence="{{ $matchSuggestions[$match->id]['confidence'] ?? 50 }}">
                                    {{ $match->teamA->name }} vs {{ $match->teamB->name }} - {{ $match->match_date?->format('d M Y') }}
                                </option>
                            @endforeach
                        </select>
                        <div id="matchShotHint" class="mt-2 hidden p-3 rounded-xl bg-blue-500/10 border border-blue-500/30">
                            <div class="flex items-center gap-2 text-xs">
                                <span class="px-2 py-1 rounded bg-blue-500/20 text-blue-400 font-bold">🤖 Auto-Detected</span>
                                <span class="text-slate-300" id="matchShotText"></span>
                            </div>
                            <p class="text-xs text-slate-400 mt-1" id="matchShotReason"></p>
                        </div>
                    </div>

                    <!-- Topic Input -->
                    <div id="topicSection" class="hidden">
                        <label class="block text-xs font-bold uppercase tracking-wider text-slate-400 mb-2">Cricket Topic</label>
                        <input type="text" name="topic" id="topicInput" placeholder="e.g. Cover drive technique, Fast bowling tips, Spin variations, Run chase strategy" class="w-full px-3 py-2 rounded-xl bg-slate-950 border border-white/10 text-sm font-bold text-white" required>
                        <p class="text-xs text-emerald-400/90 mt-1">Try: cover drive technique, fast bowling tips, spin variations, run chase strategy</p>
                        <div id="topicShotHint" class="mt-2 hidden p-3 rounded-xl bg-amber-500/10 border border-amber-500/30">
                            <div class="flex items-center gap-2 text-xs">
                                <span class="px-2 py-1 rounded bg-amber-500/20 text-amber-400 font-bold">🤖 Suggested</span>
                                <span class="text-slate-300" id="topicShotText"></span>
                            </div>
                        </div>
                    </div>

                    <!-- Custom Content -->
                    <div id="customSection" class="hidden">
                        <div class="space-y-3">
                            <div>
                                <label class="block text-xs font-bold uppercase tracking-wider text-slate-400 mb-2">Title</label>
                                <input type="text" name="custom_title" placeholder="My Cricket Reel" class="w-full px-3 py-2 rounded-xl bg-slate-950 border border-white/10 text-sm font-bold text-white">
                            </div>
                            <div>
                                <label class="block text-xs font-bold uppercase tracking-wider text-slate-400 mb-2">Content / Script</label>
                                <textarea name="custom_content" rows="4" placeholder="Write your cricket content here..." class="w-full px-3 py-2 rounded-xl bg-slate-950 border border-white/10 text-sm text-slate-200"></textarea>
                            </div>
                        </div>
                    </div>

                    <!-- Common Options -->
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4 pt-2 border-t border-white/10">
                        <div>
                            <label class="block text-xs font-bold uppercase tracking-wider text-slate-400 mb-2">Style</label>
                            <select name="style" id="styleSelect" class="w-full px-3 py-2 rounded-xl bg-slate-950 border border-white/10 text-sm font-bold text-white">
                                @foreach($styles as $key => $label)
                                    <option value="{{ $key }}">{{ $label }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div>
                            <label class="block text-xs font-bold uppercase tracking-wider text-slate-400 mb-2">Shot Type</label>
                            <div class="relative">
                                <select name="shot_type" id="shotTypeSelect" class="w-full px-3 py-2 rounded-xl bg-slate-950 border border-white/10 text-sm font-bold text-white pr-10 appearance-none">
                                    @foreach($shotTypes as $key => $label)
                                        <option value="{{ $key }}">{{ $label }}</option>
                                    @endforeach
                                </select>
                                <div id="shotTypeBadge" class="absolute right-3 top-1/2 -translate-y-1/2 hidden px-2 py-0.5 rounded-full text-[10px] font-bold bg-emerald-500/20 text-emerald-400 border border-emerald-500/30">
                                    Auto-selected
                                </div>
                            </div>
                            <p class="text-xs text-slate-400 mt-1" id="shotTypeReason"></p>
                        </div>
                        <div>
                            <label class="block text-xs font-bold uppercase tracking-wider text-slate-400 mb-2">Duration (seconds)</label>
                            <select name="duration" class="w-full px-3 py-2 rounded-xl bg-slate-950 border border-white/10 text-sm font-bold text-white">
                                <option value="15">15s (Quick)</option>
                                <option value="30" selected>30s (Standard)</option>
                                <option value="45">45s (Detail)</option>
                                <option value="60">60s (Deep)</option>
                            </select>
                        </div>
                        <div>
                            <label class="block text-xs font-bold uppercase tracking-wider text-slate-400 mb-2">Language</label>
                            <select name="language" class="w-full px-3 py-2 rounded-xl bg-slate-950 border border-white/10 text-sm font-bold text-white">
                                <option value="hinglish">Hinglish (Hindi + English)</option>
                                <option value="hi">Hindi</option>
                                <option value="en">English</option>
                            </select>
                        </div>
                        <div>
                            <label class="block text-xs font-bold uppercase tracking-wider text-slate-400 mb-2">AI Voice</label>
                            <select name="voice" class="w-full px-3 py-2 rounded-xl bg-slate-950 border border-white/10 text-sm font-bold text-white">
                                @foreach($voices as $voice)
                                    <option value="{{ $voice['id'] }}">{{ $voice['label'] }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="sm:col-span-2">
                            <label class="block text-xs font-bold uppercase tracking-wider text-slate-400 mb-2">Platforms (for auto-publish)</label>
                            <div class="flex flex-wrap gap-3">
                                <label class="inline-flex items-center gap-2 cursor-pointer">
                                    <input type="checkbox" name="platforms[]" value="instagram" class="rounded text-pink-500 bg-slate-950 border-white/20">
                                    <span class="text-sm text-white">Instagram Reels</span>
                                </label>
                                <label class="inline-flex items-center gap-2 cursor-pointer">
                                    <input type="checkbox" name="platforms[]" value="youtube" class="rounded text-rose-500 bg-slate-950 border-white/20">
                                    <span class="text-sm text-white">YouTube Shorts</span>
                                </label>
                            </div>
                        </div>
                    </div>

                    <div class="flex items-center justify-between pt-2 border-t border-white/10">
                        <label class="inline-flex items-center gap-2 cursor-pointer text-sm text-slate-300">
                            <input type="checkbox" name="auto_publish" value="1" class="rounded text-emerald-500 bg-slate-950 border-white/20">
                            Auto-publish after generation
                        </label>
                        <button type="submit" class="px-6 py-2.5 rounded-xl bg-gradient-to-r from-emerald-500 to-teal-500 hover:from-emerald-400 hover:to-teal-400 text-slate-950 text-sm font-black uppercase tracking-wider shadow-lg shadow-emerald-500/20 transition">
                            🚀 Generate Reel
                        </button>
                    </div>
                </form>
            </div>
        </div>

        <!-- Recent Jobs -->
        <div class="rounded-3xl bg-slate-900/75 border border-white/10 p-5">
            <div class="flex items-center justify-between mb-5">
                <h3 class="text-sm font-black uppercase tracking-wider text-white">Recent Generations</h3>
                <button onclick="loadJobs()" class="px-3 py-1.5 rounded-xl bg-slate-800 hover:bg-slate-700 border border-white/10 text-xs font-bold text-white transition">Refresh</button>
            </div>

            <div id="jobsList" class="space-y-3">
                @if($recentJobs->isEmpty())
                    <div class="text-center py-12 text-slate-500">
                        <svg class="w-12 h-12 mx-auto mb-3 text-slate-700 dark:text-slate-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M9.663 17h4.673M12 3v1m6.364 1.636l-.707.707M21 12h-1M4 12H3m3.343-5.657l-.707-.707m2.828 9.9a5 5 0 117.072 0l-.548.547A3.374 3.374 0 0014 18.469V19a2 2 0 11-4 0v-.531c0-.895-.356-1.754-.988-2.386l-.548-.547z" />
                        </svg>
                        <p class="font-semibold">No reels generated yet</p>
                        <p class="text-xs mt-1">Click a quick action above to start</p>
                    </div>
                @else
                    @foreach($recentJobs as $job)
                        <div class="job-card flex items-center gap-4 p-4 rounded-2xl bg-slate-950 border border-white/5 hover:border-white/10 transition" data-job-id="{{ $job->job_id }}">
                            <div class="w-20 h-20 rounded-xl bg-slate-900/50 flex items-center justify-center flex-shrink-0 relative overflow-hidden">
                                @if($job->video_url)
                                    <video class="w-full h-full object-cover" muted loop playsinline>
                                        <source src="{{ $job->video_url }}" type="video/mp4">
                                    </video>
                                @else
                                    <div class="flex flex-col items-center justify-center text-slate-500">
                                        <svg class="w-8 h-8 mb-1" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M15 10l4.553-2.276A1 1 0 0121 8.618v6.764a1 1 0 01-1.447.894L15 14M5 18h8a2 2 0 002-2V8a2 2 0 00-2-2H5a2 2 0 002 2v8a2 2 0 002 2z" /></svg>
                                        <span class="text-xs">{{ $job->status_label }}</span>
                                    </div>
                                @endif
                                
                                @if($job->isPending())
                                    <div class="absolute inset-0 bg-black/50 flex items-center justify-center">
                                        <div class="text-center">
                                            <div class="w-6 h-6 border-2 border-emerald-500 border-t-transparent rounded-full animate-spin mx-auto mb-1"></div>
                                            <span class="text-xs text-emerald-300">{{ $job->progress }}%</span>
                                        </div>
                                    </div>
                                @endif
                            </div>
                            
                            <div class="flex-1 min-w-0">
                                <div class="flex items-center gap-2 mb-1">
                                    <span class="font-bold text-white truncate">{{ Str::limit($job->input['custom_title'] ?? $job->script['title'] ?? 'Untitled', 50) }}</span>
                                    <span class="px-2 py-0.5 rounded-full text-[10px] font-bold uppercase tracking-wider 
                                        @if($job->status === 'completed') bg-emerald-500/15 text-emerald-400 border border-emerald-500/30
                                        @elseif($job->status === 'failed') bg-rose-500/15 text-rose-400 border border-rose-500/30
                                        @elseif($job->status === 'rendering') bg-amber-500/15 text-amber-400 border border-amber-500/30
                                        @else bg-indigo-500/15 text-indigo-400 border border-indigo-500/30 @endif">
                                        {{ $job->status_label }}
                                    </span>
                                </div>
                                <div class="flex flex-wrap items-center gap-2 text-xs text-slate-400">
                                    <span class="px-2 py-0.5 rounded bg-slate-800">{{ ucfirst($job->input['style'] ?? 'highlight') }}</span>
                                    <span class="px-2 py-0.5 rounded bg-slate-800">{{ $job->input['shot_type'] ?? 'auto' }}</span>
                                    <span class="px-2 py-0.5 rounded bg-slate-800">{{ $job->input['duration'] ?? 30 }}s</span>
                                    <span class="px-2 py-0.5 rounded bg-slate-800">{{ $job->input['language'] ?? 'hinglish' }}</span>
                                </div>
                                <div class="mt-1 text-[11px] text-slate-500">
                                    {{ $job->created_at->diffForHumans() }} • 
                                    @if($job->render_job_id) Render: {{ $job->render_job_id }} @endif
                                </div>
                            </div>
                            
                            <div class="flex flex-col gap-2">
                                @if($job->status === 'completed' && $job->video_url)
                                    <a href="{{ $job->video_url }}" target="_blank" class="px-3 py-2 rounded-xl bg-emerald-500 hover:bg-emerald-400 text-slate-950 text-xs font-black uppercase tracking-wider transition text-center">
                                        ▶ View Video
                                    </a>
                                    <button onclick="openPublishModal('{{ $job->job_id }}')" class="px-3 py-2 rounded-xl bg-gradient-to-r from-pink-500 via-rose-500 to-amber-500 hover:from-pink-400 hover:to-amber-400 text-white text-xs font-black uppercase tracking-wider transition text-center">
                                        🚀 Publish
                                    </button>
                                @elseif($job->status === 'failed')
                                    <button onclick="retryJob('{{ $job->job_id }}')" class="px-3 py-2 rounded-xl bg-amber-500 hover:bg-amber-400 text-slate-950 text-xs font-black uppercase tracking-wider transition text-center">
                                        🔄 Retry
                                    </button>
                                @else
                                    <span class="px-3 py-2 rounded-xl bg-slate-800 text-slate-400 text-xs font-bold uppercase tracking-wider text-center">
                                        Processing...
                                    </span>
                                @endif
                                
                                <button onclick="viewJobDetails('{{ $job->job_id }}')" class="px-3 py-1.5 rounded-xl bg-slate-800 hover:bg-slate-700 border border-white/10 text-xs font-bold text-slate-300 transition">
                                    Details
                                </button>
                            </div>
                        </div>
                    @endforeach
                @endif
            </div>
        </div>

    </div>
</div>

<!-- Publish Modal -->
<div id="publishModal" class="fixed inset-0 z-50 hidden items-center justify-center p-4 bg-black/60 backdrop-blur-sm">
    <div class="w-full max-w-md bg-slate-900 rounded-3xl border border-white/10 shadow-2xl overflow-hidden">
        <div class="flex items-center justify-between p-5 border-b border-white/10">
            <h3 class="font-black text-lg text-white">🚀 Publish Reel</h3>
            <button onclick="closePublishModal()" class="p-2 rounded-xl hover:bg-white/10 transition text-slate-400 hover:text-white">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" /></svg>
            </button>
        </div>
        <form id="publishForm" class="p-5 space-y-4">
            <input type="hidden" name="job_id" id="publishJobId">
            <div>
                <label class="block text-xs font-bold uppercase tracking-wider text-slate-400 mb-2">Platforms</label>
                <div class="flex flex-wrap gap-3">
                    <label class="inline-flex items-center gap-2 cursor-pointer">
                        <input type="checkbox" name="platforms[]" value="instagram" checked class="rounded text-pink-500 bg-slate-950 border-white/20">
                        <span class="text-sm text-white">Instagram Reels</span>
                    </label>
                    <label class="inline-flex items-center gap-2 cursor-pointer">
                        <input type="checkbox" name="platforms[]" value="youtube" checked class="rounded text-rose-500 bg-slate-950 border-white/20">
                        <span class="text-sm text-white">YouTube Shorts</span>
                    </label>
                </div>
            </div>
            <div>
                <label class="block text-xs font-bold uppercase tracking-wider text-slate-400 mb-2">Caption (optional)</label>
                <textarea name="caption" rows="3" placeholder="Custom caption..." class="w-full px-3 py-2 rounded-xl bg-slate-950 border border-white/10 text-sm text-slate-200"></textarea>
            </div>
            <div>
                <label class="block text-xs font-bold uppercase tracking-wider text-slate-400 mb-2">YouTube Privacy</label>
                <select name="privacy" class="w-full px-3 py-2 rounded-xl bg-slate-950 border border-white/10 text-sm font-bold text-white">
                    <option value="public">Public</option>
                    <option value="unlisted">Unlisted</option>
                    <option value="private">Private</option>
                </select>
            </div>
            <div class="flex gap-3 pt-2 border-t border-white/10">
                <button type="button" onclick="closePublishModal()" class="flex-1 px-4 py-2.5 rounded-xl bg-slate-800 hover:bg-slate-700 border border-white/10 text-white text-sm font-black uppercase tracking-wider transition">Cancel</button>
                <button type="submit" class="flex-1 px-4 py-2.5 rounded-xl bg-gradient-to-r from-pink-500 via-rose-500 to-amber-500 hover:from-pink-400 hover:to-amber-400 text-white text-sm font-black uppercase tracking-wider shadow-lg shadow-rose-500/20 transition">🚀 Publish Now</button>
            </div>
        </form>
    </div>
</div>

<script>
    // Shot type labels for display
    const shotLabels = {
        'auto': 'Auto (Best Match)',
        'cover_drive': 'Cover Drive 🏏',
        'pull_shot': 'Pull Shot 🏏',
        'straight_drive': 'Straight Drive 🏏',
        'cut_shot': 'Cut Shot 🏏',
        'slog_sweep': 'Slog Sweep 🏏',
        'bowling': 'Bowling Action 🎯',
        'fielding': 'Fielding/Catch 🧤',
        'celebration': 'Celebration 🎉',
    };

    // Topic-based shot suggestions
    const topicShots = {
        'cover drive': 'cover_drive',
        'off drive': 'cover_drive',
        'elegant': 'cover_drive',
        'front foot': 'cover_drive',
        'pull shot': 'pull_shot',
        'hook': 'pull_shot',
        'short ball': 'pull_shot',
        'bouncer': 'pull_shot',
        'back foot': 'pull_shot',
        'straight drive': 'straight_drive',
        'past bowler': 'straight_drive',
        'full toss': 'straight_drive',
        'down the ground': 'straight_drive',
        'cut shot': 'cut_shot',
        'late cut': 'cut_shot',
        'square cut': 'cut_shot',
        'outside off': 'cut_shot',
        'slog sweep': 'slog_sweep',
        'sweep': 'slog_sweep',
        'spinner': 'slog_sweep',
        'six': 'slog_sweep',
        'maximum': 'slog_sweep',
        'bowling': 'bowling',
        'bowler': 'bowling',
        'wicket': 'bowling',
        'yorker': 'bowling',
        'swing': 'bowling',
        'seam': 'bowling',
        'catch': 'fielding',
        'fielding': 'fielding',
        'run out': 'fielding',
        'diving': 'fielding',
        'celebration': 'celebration',
        'victory': 'celebration',
        'win': 'celebration',
        'century': 'celebration',
        'milestone': 'celebration',
    };

    // Style-based default shots
    const styleDefaults = {
        'highlight': 'cover_drive',
        'cinematic': 'cover_drive',
        'educational': 'cover_drive',
        'analysis': 'bowling',
    };

    // Modal functions
    function openModal(type) {
        document.getElementById('sourceType').value = type;
        document.querySelectorAll('[id$="Section"]').forEach(el => el.classList.add('hidden'));
        document.getElementById(type + 'Section')?.classList.remove('hidden');
        
        const titles = {
            article: 'Generate from Article',
            match: 'Generate from Match',
            topic: 'Generate from Topic',
            custom: 'Custom Content'
        };
        document.getElementById('modalTitle').textContent = titles[type] || 'Generate Reel';
        
        // Reset shot type to auto when opening modal
        document.getElementById('shotTypeSelect').value = 'auto';
        updateShotTypeUI('auto', '');
        
        document.getElementById('generateModal').classList.remove('hidden');
        document.getElementById('generateModal').classList.add('flex');
    }

    function closeModal() {
        document.getElementById('generateModal').classList.add('hidden');
        document.getElementById('generateModal').classList.remove('flex');
    }

    function openPublishModal(jobId) {
        document.getElementById('publishJobId').value = jobId;
        document.getElementById('publishModal').classList.remove('hidden');
        document.getElementById('publishModal').classList.add('flex');
    }

    function closePublishModal() {
        document.getElementById('publishModal').classList.add('hidden');
        document.getElementById('publishModal').classList.remove('flex');
    }

    // Update shot type selector UI
    function updateShotTypeUI(shotType, reason) {
        const select = document.getElementById('shotTypeSelect');
        const badge = document.getElementById('shotTypeBadge');
        const reasonEl = document.getElementById('shotTypeReason');
        
        if (shotType && shotType !== 'auto') {
            select.value = shotType;
            badge.textContent = '✨ ' + shotLabels[shotType];
            badge.classList.remove('hidden');
            if (reason) {
                reasonEl.textContent = '💡 ' + reason;
                reasonEl.classList.remove('hidden');
            }
        } else {
            badge.classList.add('hidden');
            reasonEl.classList.add('hidden');
        }
    }

    // Detect shot type from topic text
    function detectShotFromTopic(text) {
        const lower = text.toLowerCase();
        for (const [keyword, shot] of Object.entries(topicShots)) {
            if (lower.includes(keyword)) {
                return shot;
            }
        }
        return null;
    }

    // Event listeners for auto-detection
    document.addEventListener('DOMContentLoaded', () => {
        // Article selector change
        const articleSelect = document.getElementById('articleSelect');
        if (articleSelect) {
            articleSelect.addEventListener('change', (e) => {
                const option = e.target.selectedOptions[0];
                const hint = document.getElementById('articleShotHint');
                const shotText = document.getElementById('articleShotText');
                const shotReason = document.getElementById('articleShotReason');
                
                if (option.value) {
                    const shot = option.dataset.shot;
                    const reason = option.dataset.reason;
                    const confidence = option.dataset.confidence;
                    
                    shotText.textContent = shotLabels[shot] + (confidence ? ` (${confidence}% confidence)` : '');
                    shotReason.textContent = reason;
                    hint.classList.remove('hidden');
                    
                    // Auto-select in shot type dropdown
                    updateShotTypeUI(shot, reason);
                } else {
                    hint.classList.add('hidden');
                    updateShotTypeUI('auto', '');
                }
            });
        }

        // Match selector change
        const matchSelect = document.getElementById('matchSelect');
        if (matchSelect) {
            matchSelect.addEventListener('change', (e) => {
                const option = e.target.selectedOptions[0];
                const hint = document.getElementById('matchShotHint');
                const shotText = document.getElementById('matchShotText');
                const shotReason = document.getElementById('matchShotReason');
                
                if (option.value) {
                    const shot = option.dataset.shot;
                    const reason = option.dataset.reason;
                    const confidence = option.dataset.confidence;
                    
                    shotText.textContent = shotLabels[shot] + (confidence ? ` (${confidence}% confidence)` : '');
                    shotReason.textContent = reason;
                    hint.classList.remove('hidden');
                    
                    updateShotTypeUI(shot, reason);
                } else {
                    hint.classList.add('hidden');
                    updateShotTypeUI('auto', '');
                }
            });
        }

        // Topic input - live detection
        const topicInput = document.getElementById('topicInput');
        if (topicInput) {
            topicInput.addEventListener('input', (e) => {
                const hint = document.getElementById('topicShotHint');
                const shotText = document.getElementById('topicShotText');
                const detected = detectShotFromTopic(e.target.value);
                
                if (detected) {
                    shotText.textContent = shotLabels[detected];
                    hint.classList.remove('hidden');
                    updateShotTypeUI(detected, 'Detected from topic keywords');
                } else {
                    hint.classList.add('hidden');
                    // Fall back to style default
                    const style = document.getElementById('styleSelect').value;
                    updateShotTypeUI(styleDefaults[style] || 'auto', '');
                }
            });
        }

        // Style change - update default shot type
        const styleSelect = document.getElementById('styleSelect');
        if (styleSelect) {
            styleSelect.addEventListener('change', (e) => {
                const currentShot = document.getElementById('shotTypeSelect').value;
                // Only auto-update if currently on auto or style default
                if (currentShot === 'auto' || Object.values(styleDefaults).includes(currentShot)) {
                    const defaultShot = styleDefaults[e.target.value] || 'cover_drive';
                    updateShotTypeUI(defaultShot, 'Default for ' + e.target.value + ' style');
                }
            });
        }

        // Manual shot type change - clear auto badge
        const shotTypeSelect = document.getElementById('shotTypeSelect');
        if (shotTypeSelect) {
            shotTypeSelect.addEventListener('change', (e) => {
                const badge = document.getElementById('shotTypeBadge');
                const reasonEl = document.getElementById('shotTypeReason');
                
                if (e.target.value === 'auto') {
                    badge.classList.add('hidden');
                    reasonEl.classList.add('hidden');
                } else {
                    badge.textContent = '🎯 Manual: ' + shotLabels[e.target.value];
                    badge.classList.remove('hidden');
                    badge.style.background = 'rgba(168, 85, 247, 0.2)';
                    badge.style.borderColor = 'rgba(168, 85, 247, 0.3)';
                    badge.style.color = '#d8b4fe';
                    reasonEl.textContent = 'Manually selected';
                    reasonEl.classList.remove('hidden');
                }
            });
        }
    });

    // Form submission
    document.getElementById('generateForm').addEventListener('submit', async (e) => {
        e.preventDefault();
        const formData = new FormData(e.target);
        const btn = e.target.querySelector('button[type="submit"]');
        btn.disabled = true;
        btn.innerHTML = '⏳ Generating...';
        
        try {
            const response = await fetch('{{ route('reels.auto.generate') }}', {
                method: 'POST',
                headers: {
                    'X-CSRF-TOKEN': '{{ csrf_token() }}',
                    'Accept': 'application/json',
                },
                body: formData
            });
            
            const result = await response.json();
            
            if (result.status === 'success') {
                closeModal();
                loadJobs(); // Refresh list
                // Poll for completion
                pollJob(result.job.job_id);
            } else {
                alert('Error: ' + (result.message || 'Unknown error'));
            }
        } catch (err) {
            alert('Request failed: ' + err.message);
        } finally {
            btn.disabled = false;
            btn.innerHTML = '🚀 Generate Reel';
        }
    });

    // Publish form
    document.getElementById('publishForm').addEventListener('submit', async (e) => {
        e.preventDefault();
        const jobId = document.getElementById('publishJobId').value;
        const formData = new FormData(e.target);
        const btn = e.target.querySelector('button[type="submit"]');
        btn.disabled = true;
        btn.innerHTML = '⏳ Publishing...';
        
        try {
            const response = await fetch(`{{ route('reels.auto.publish', ':jobId') }}`.replace(':jobId', jobId), {
                method: 'POST',
                headers: {
                    'X-CSRF-TOKEN': '{{ csrf_token() }}',
                    'Accept': 'application/json',
                },
                body: formData
            });
            
            const result = await response.json();
            
            if (result.status === 'success') {
                closePublishModal();
                alert('Publish queued successfully!');
            } else {
                alert('Error: ' + (result.message || 'Unknown error'));
            }
        } catch (err) {
            alert('Request failed: ' + err.message);
        } finally {
            btn.disabled = false;
            btn.innerHTML = '🚀 Publish Now';
        }
    });

    // Poll job status
    function pollJob(jobId) {
        const interval = setInterval(async () => {
            try {
                const response = await fetch(`{{ route('reels.auto.status', ':jobId') }}`.replace(':jobId', jobId));
                const data = await response.json();
                
                updateJobCard(jobId, data);
                
                if (data.status === 'completed' || data.status === 'failed') {
                    clearInterval(interval);
                    loadJobs();
                }
            } catch (err) {
                console.error('Poll error:', err);
            }
        }, 3000);
    }

    function updateJobCard(jobId, data) {
        const card = document.querySelector(`[data-job-id="${jobId}"]`);
        if (!card) return;
        
        const statusBadge = card.querySelector('span[class*="rounded-full"]');
        if (statusBadge) {
            statusBadge.textContent = data.status === 'completed' ? '✅ Ready' : 
                data.status === 'failed' ? '❌ Failed' : 
                data.status === 'rendering' ? '🎬 Rendering ' + data.progress + '%' : '⚙️ Processing';
            statusBadge.className = 'px-2 py-0.5 rounded-full text-[10px] font-bold uppercase tracking-wider ' +
                (data.status === 'completed' ? 'bg-emerald-500/15 text-emerald-400 border border-emerald-500/30' :
                data.status === 'failed' ? 'bg-rose-500/15 text-rose-400 border border-rose-500/30' :
                data.status === 'rendering' ? 'bg-amber-500/15 text-amber-400 border border-amber-500/30' :
                'bg-indigo-500/15 text-indigo-400 border border-indigo-500/30');
        }
        
        const preview = card.querySelector('.w-20.h-20');
        if (preview && data.video_url) {
            preview.innerHTML = `<video class="w-full h-full object-cover" muted loop playsinline><source src="${data.video_url}" type="video/mp4"></video>`;
        }
    }

    function retryJob(jobId) {
        fetch(`{{ route('reels.auto.retry', ':jobId') }}`.replace(':jobId', jobId), {
            method: 'POST',
            headers: { 'X-CSRF-TOKEN': '{{ csrf_token() }}', 'Accept': 'application/json' }
        }).then(() => loadJobs());
    }

    function loadJobs() {
        // Reload page or fetch via AJAX
        window.location.reload();
    }

    function viewJobDetails(jobId) {
        window.location.href = `{{ route('reels.auto.show', ':jobId') }}`.replace(':jobId', jobId);
    }

    // Close modals on backdrop click
    document.getElementById('generateModal').addEventListener('click', (e) => {
        if (e.target === e.currentTarget) closeModal();
    });
    document.getElementById('publishModal').addEventListener('click', (e) => {
        if (e.target === e.currentTarget) closePublishModal();
    });

    // Keyboard shortcuts
    document.addEventListener('keydown', (e) => {
        if (e.key === 'Escape') {
            closeModal();
            closePublishModal();
        }
    });
</script>
@endsection