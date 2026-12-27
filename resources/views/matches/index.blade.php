@extends('layouts.app')

@section('title', ($scope === 'my' && auth()->check()) ? 'My Cricket Matches & Live Scoring Arena | CricApp.in' : 'Local Cricket Matches & Live Scoring Arena | CricApp.in')
@section('meta_description', 'Browse local cricket matches, live grassroots tournament scorecards, ball-by-ball updates, and live streams on CricApp.in.')
@section('canonical', route('matches.index'))

@section('header')
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
        <div class="space-y-1">
            <div class="inline-flex items-center gap-2 px-3 py-1 rounded-full text-[11px] font-black uppercase tracking-wider bg-rose-500/10 text-rose-600 dark:text-rose-400 border border-rose-500/20">
                <span class="w-1.5 h-1.5 rounded-full bg-rose-500 {{ ($stats['live'] ?? 0) > 0 ? 'animate-ping' : '' }}"></span>
                <span>CricApp Match Arena</span>
            </div>
            <h1 class="font-black text-2xl sm:text-3xl text-slate-900 dark:text-white tracking-tight leading-tight">
                @if($scope === 'my' && auth()->check())
                    My Cricket Matches
                @elseif(($isAdmin ?? false) && $scope === 'all')
                    All Match Records
                @else
                    Community Match Center
                @endif
            </h1>
            <p class="text-xs sm:text-sm text-slate-600 dark:text-slate-400">
                Organize local matches, manage squads &amp; score ball-by-ball with live broadcasts.
            </p>
        </div>

        <div class="flex flex-wrap items-center gap-2.5 shrink-0">
            @if(auth()->check())
                <a href="{{ route('tournaments.create') }}"
                   class="inline-flex items-center justify-center gap-1.5 px-4 py-2.5 rounded-xl bg-white hover:bg-slate-100 dark:bg-white/[0.07] dark:hover:bg-white/[0.12] border border-slate-200 dark:border-white/10 text-slate-800 dark:text-slate-200 font-bold text-xs transition shadow-xs">
                    <svg class="w-4 h-4 text-amber-500" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 11H5m14 0a2 2 0 012 2v6a2 2 0 01-2 2H5a2 2 0 01-2-2v-6a2 2 0 012-2m14 0V9a2 2 0 00-2-2M5 11V9a2 2 0 012-2m0 0V5a2 2 0 012-2h6a2 2 0 012 2v2M7 7h10" />
                    </svg>
                    <span>+ Tournament</span>
                </a>
            @else
                <a href="{{ route('tournaments.index') }}"
                   class="inline-flex items-center justify-center gap-1.5 px-4 py-2.5 rounded-xl bg-white hover:bg-slate-100 dark:bg-white/[0.07] dark:hover:bg-white/[0.12] border border-slate-200 dark:border-white/10 text-slate-800 dark:text-slate-200 font-bold text-xs transition">
                    <span>Tournaments</span>
                </a>
            @endif

            <button type="button"
                    id="btn-open-create-match"
                    onclick="window.dispatchEvent(new CustomEvent('open-create-match'))"
                    class="inline-flex items-center justify-center gap-2 px-5 py-2.5 rounded-xl bg-gradient-to-r from-rose-600 to-red-600 hover:from-rose-500 hover:to-red-500 text-white font-black text-xs sm:text-sm shadow-lg shadow-rose-600/25 transition transform active:scale-95 cursor-pointer">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M12 4v16m8-8H4" />
                </svg>
                <span>Start A Match</span>
            </button>
        </div>
    </div>
@endsection

@section('content')
@php
    $makeInitials = static function (?string $name): string {
        $clean = trim((string) $name);
        if ($clean === '') return 'TM';
        $parts = preg_split('/\s+/', $clean);
        if (count($parts) >= 2) {
            return strtoupper(mb_substr($parts[0], 0, 1) . mb_substr($parts[1], 0, 1));
        }
        return strtoupper(mb_substr($clean, 0, 2));
    };
    $activeStreamsLookup = array_flip($activeStreamMatchIds ?? []);
@endphp

<div class="py-6 sm:py-8 bg-slate-50 dark:bg-[#080d1a] min-h-screen text-slate-900 dark:text-slate-100 font-sans transition-colors duration-200"
     @open-create-match.window="createMatchModal = true"
     x-data="{
    createMatchModal: false,
    scoreModal: false,
    activeMatch: null,
    scoreInning: 1,
    scoreBattingTeam: '',
    scoreRuns: 0,
    scoreWickets: 0,
    scoreOvers: '0.0',
    scoreStatus: 'live',
    scoreResult: '',
    isSavingScore: false,
    toastMsg: '',

    // Match Squad Builder state
    matchTeam1Name: 'Royal Strikers',
    matchTeam2Name: 'Thunder Titans',
    activeSquadTab: 1,
    team1Squad: [],
    team2Squad: [],
    playerSearchQuery: '',
    isSearchingPlayer: false,
    searchedPlayer: null,
    searchNotFound: false,
    newPlayerName: '',
    newPlayerPhone: '',
    newPlayerRole: 'All-Rounder',
    isCaptainTag: false,
    isWkTag: false,

    openManualAdd(defaultName = '') {
        this.searchedPlayer = null;
        this.searchNotFound = true;
        this.newPlayerName = defaultName || this.playerSearchQuery.trim();
        this.newPlayerPhone = '';
        this.newPlayerRole = 'All-Rounder';
    },

    showToast(msg) {
        this.toastMsg = msg;
        setTimeout(() => { this.toastMsg = ''; }, 3000);
    },
    openScorer(match) {
        this.activeMatch = match;
        const currentScore = match.scores && match.scores.length > 0
            ? match.scores[match.scores.length - 1]
            : null;

        if (currentScore) {
            this.scoreInning = currentScore.inning_number;
            this.scoreBattingTeam = currentScore.batting_team;
            this.scoreRuns = currentScore.runs;
            this.scoreWickets = currentScore.wickets;
            this.scoreOvers = currentScore.overs || '0.0';
        } else {
            this.scoreInning = 1;
            this.scoreBattingTeam = match.team1_name;
            this.scoreRuns = 0;
            this.scoreWickets = 0;
            this.scoreOvers = '0.0';
        }
        this.scoreStatus = match.status;
        this.scoreResult = match.match_result || '';
        this.scoreModal = true;
    },
    addRuns(r) {
        this.scoreRuns = parseInt(this.scoreRuns || 0) + r;
    },
    addWicket() {
        if (this.scoreWickets < 10) {
            this.scoreWickets = parseInt(this.scoreWickets || 0) + 1;
        }
    },
    async saveQuickScore() {
        if (!this.activeMatch) return;
        this.isSavingScore = true;
        try {
            const res = await fetch('/matches/' + this.activeMatch.id + '/quick-score', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': '{{ csrf_token() }}'
                },
                body: JSON.stringify({
                    inning_number: this.scoreInning,
                    batting_team: this.scoreBattingTeam,
                    runs: parseInt(this.scoreRuns),
                    wickets: parseInt(this.scoreWickets),
                    overs: this.scoreOvers,
                    status: this.scoreStatus,
                    match_result: this.scoreResult
                })
            });

            const data = await res.json();
            if (res.ok && data.status === 'success') {
                this.showToast('Score updated live! ⚡');
                setTimeout(() => { window.location.reload(); }, 600);
            } else {
                this.showToast(data.message || 'Error updating score');
            }
        } catch(e) {
            console.error(e);
            this.showToast('Failed to save score');
        } finally {
            this.isSavingScore = false;
        }
    },

    async searchPlayerWhatsApp() {
        const query = this.playerSearchQuery.trim();
        if (!query) {
            this.showToast('Please enter a WhatsApp number or name');
            return;
        }

        this.isSearchingPlayer = true;
        this.searchedPlayer = null;
        this.searchNotFound = false;

        try {
            const res = await fetch('/api/players/lookup?query=' + encodeURIComponent(query));
            const data = await res.json();

            if (data.status === 'success' && data.found) {
                this.searchedPlayer = data.player;
                this.newPlayerName = data.player.name;
                this.newPlayerRole = data.player.role || 'All-Rounder';
            } else {
                this.searchNotFound = true;
                this.newPlayerName = isNaN(query) ? query : '';
            }
        } catch(e) {
            console.error(e);
            this.showToast('Error searching player');
        } finally {
            this.isSearchingPlayer = false;
        }
    },

    addPlayerToSquad() {
        const name = (this.newPlayerName || (this.searchedPlayer ? this.searchedPlayer.name : '')).trim();
        if (!name) {
            this.showToast('Player name is required');
            return;
        }

        const phone = this.searchedPlayer ? this.searchedPlayer.phone : (this.newPlayerPhone.trim() || (!isNaN(this.playerSearchQuery.trim()) ? this.playerSearchQuery.trim() : null));

        const playerObj = {
            player_name: name,
            player_phone: phone,
            user_id: this.searchedPlayer ? this.searchedPlayer.user_id : null,
            player_role: this.searchedPlayer ? this.searchedPlayer.role : this.newPlayerRole,
            is_captain: this.isCaptainTag,
            is_wicketkeeper: this.isWkTag,
            stats: this.searchedPlayer ? this.searchedPlayer.stats : null,
            avatar: this.searchedPlayer ? this.searchedPlayer.avatar : null,
        };

        if (this.activeSquadTab === 1) {
            this.team1Squad.push(playerObj);
            this.showToast(name + ' added to ' + (this.matchTeam1Name || 'Team 1') + ' squad!');
        } else {
            this.team2Squad.push(playerObj);
            this.showToast(name + ' added to ' + (this.matchTeam2Name || 'Team 2') + ' squad!');
        }

        if (this.searchedPlayer) {
            this.searchNotFound = false;
        }
        this.searchedPlayer = null;
        this.playerSearchQuery = '';
        this.newPlayerName = '';
        this.newPlayerPhone = '';
        this.isCaptainTag = false;
        this.isWkTag = false;
    },

    removePlayerFromSquad(teamNum, index) {
        if (teamNum === 1) {
            this.team1Squad.splice(index, 1);
        } else {
            this.team2Squad.splice(index, 1);
        }
    }
}">
    <style>
        .match-glass-card {
            transition: transform 0.2s cubic-bezier(.22,.61,.36,1), border-color 0.2s ease, box-shadow 0.2s ease;
        }
        .match-glass-card:hover {
            transform: translateY(-2px);
        }
        [x-cloak] { display: none !important; }
    </style>

    <!-- Floating Toast -->
    <div x-cloak x-show="toastMsg" x-transition
         class="fixed bottom-6 right-6 z-50 bg-gradient-to-r from-emerald-600 to-teal-600 text-white px-5 py-3 rounded-2xl shadow-2xl font-bold text-sm flex items-center gap-2 border border-white/20">
        <span class="w-2 h-2 rounded-full bg-white animate-pulse"></span>
        <span x-text="toastMsg"></span>
    </div>

    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 space-y-5">

        @if(session('status'))
            <div class="p-4 rounded-2xl bg-emerald-500/10 border border-emerald-500/25 text-emerald-700 dark:text-emerald-300 text-xs sm:text-sm font-bold flex items-center gap-2.5">
                <span class="w-5 h-5 rounded-full bg-emerald-500/20 flex items-center justify-center text-xs">✓</span>
                <span>{{ session('status') }}</span>
            </div>
        @endif

        <!-- ============================================== -->
        <!-- INTERACTIVE STADIUM KPI CARDS (Compact + Clickable) -->
        <!-- ============================================== -->
        <div class="grid grid-cols-2 lg:grid-cols-4 gap-3">
            <a href="{{ route('matches.index', ['tab' => 'all', 'scope' => $scope, 'search' => $search]) }}"
               class="group p-3.5 sm:p-4 rounded-2xl bg-white dark:bg-[#11192d] border transition flex items-center justify-between gap-3 {{ $tab === 'all' ? 'border-indigo-500/60 ring-2 ring-indigo-500/20 shadow-md' : 'border-slate-200 dark:border-white/10 hover:border-indigo-500/40' }}">
                <div>
                    <div class="text-[10px] font-black uppercase tracking-wider text-slate-500 dark:text-slate-400">Total Matches</div>
                    <div class="text-xl sm:text-2xl font-black text-slate-900 dark:text-white mt-0.5 tabular-nums">{{ $stats['total'] }}</div>
                </div>
                <div class="w-10 h-10 rounded-xl bg-indigo-500/10 text-indigo-600 dark:text-indigo-400 flex items-center justify-center shrink-0 group-hover:scale-105 transition">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 17V7m0 10a2 2 0 01-2 2H5a2 2 0 01-2-2V7a2 2 0 012-2h2a2 2 0 012 2m0 10a2 2 0 002 2h2a2 2 0 002-2M9 7a2 2 0 012-2h2a2 2 0 012 2m0 10V7m0 10a2 2 0 002 2h2a2 2 0 002-2V7a2 2 0 00-2-2h-2a2 2 0 00-2 2" />
                    </svg>
                </div>
            </a>

            <a href="{{ route('matches.index', ['tab' => 'live', 'scope' => $scope, 'search' => $search]) }}"
               class="group p-3.5 sm:p-4 rounded-2xl bg-white dark:bg-[#11192d] border transition flex items-center justify-between gap-3 {{ $tab === 'live' ? 'border-rose-500/70 ring-2 ring-rose-500/20 shadow-md' : 'border-slate-200 dark:border-white/10 hover:border-rose-500/40' }}">
                <div>
                    <div class="text-[10px] font-black uppercase tracking-wider text-rose-600 dark:text-rose-400 flex items-center gap-1.5">
                        @if(($stats['live'] ?? 0) > 0)
                            <span class="w-1.5 h-1.5 rounded-full bg-rose-500 animate-ping"></span>
                        @endif
                        <span>Live Scoring</span>
                    </div>
                    <div class="text-xl sm:text-2xl font-black text-rose-600 dark:text-rose-400 mt-0.5 tabular-nums">{{ $stats['live'] }}</div>
                </div>
                <div class="w-10 h-10 rounded-xl bg-rose-500/10 text-rose-600 dark:text-rose-400 flex items-center justify-center shrink-0 group-hover:scale-105 transition">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5.636 18.364a9 9 0 010-12.728m12.728 0a9 9 0 010 12.728m-9.9-2.829a5 5 0 010-7.07m7.072 0a5 5 0 010 7.07M13 12a1 1 0 11-2 0 1 1 0 012 0z" />
                    </svg>
                </div>
            </a>

            <a href="{{ route('matches.index', ['tab' => 'upcoming', 'scope' => $scope, 'search' => $search]) }}"
               class="group p-3.5 sm:p-4 rounded-2xl bg-white dark:bg-[#11192d] border transition flex items-center justify-between gap-3 {{ $tab === 'upcoming' ? 'border-amber-500/70 ring-2 ring-amber-500/20 shadow-md' : 'border-slate-200 dark:border-white/10 hover:border-amber-500/40' }}">
                <div>
                    <div class="text-[10px] font-black uppercase tracking-wider text-amber-600 dark:text-amber-400">Upcoming</div>
                    <div class="text-xl sm:text-2xl font-black text-amber-600 dark:text-amber-400 mt-0.5 tabular-nums">{{ $stats['upcoming'] }}</div>
                </div>
                <div class="w-10 h-10 rounded-xl bg-amber-500/10 text-amber-600 dark:text-amber-400 flex items-center justify-center shrink-0 group-hover:scale-105 transition">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z" />
                    </svg>
                </div>
            </a>

            <a href="{{ route('matches.index', ['tab' => 'completed', 'scope' => $scope, 'search' => $search]) }}"
               class="group p-3.5 sm:p-4 rounded-2xl bg-white dark:bg-[#11192d] border transition flex items-center justify-between gap-3 {{ $tab === 'completed' ? 'border-emerald-500/70 ring-2 ring-emerald-500/20 shadow-md' : 'border-slate-200 dark:border-white/10 hover:border-emerald-500/40' }}">
                <div>
                    <div class="text-[10px] font-black uppercase tracking-wider text-emerald-600 dark:text-emerald-400">Completed</div>
                    <div class="text-xl sm:text-2xl font-black text-emerald-600 dark:text-emerald-400 mt-0.5 tabular-nums">{{ $stats['completed'] }}</div>
                </div>
                <div class="w-10 h-10 rounded-xl bg-emerald-500/10 text-emerald-600 dark:text-emerald-400 flex items-center justify-center shrink-0 group-hover:scale-105 transition">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z" />
                    </svg>
                </div>
            </a>
        </div>

        <!-- ============================================== -->
        <!-- UNIFIED SEARCH + SCOPE + STATUS CONTROL BAR -->
        <!-- ============================================== -->
        <div class="bg-white dark:bg-[#11192d] border border-slate-200 dark:border-white/10 rounded-2xl p-4 sm:p-5 shadow-xs dark:shadow-xl space-y-4">
            <div class="flex flex-col lg:flex-row lg:items-center justify-between gap-3">
                {{-- Scope Switcher --}}
                @if(auth()->check())
                    <div class="inline-flex p-1 rounded-xl bg-slate-100 dark:bg-slate-950 border border-slate-200 dark:border-white/10 w-full lg:w-auto">
                        <a href="{{ route('matches.index', ['tab' => $tab, 'scope' => 'my', 'search' => $search]) }}"
                           class="flex-1 lg:flex-initial justify-center px-3.5 py-2 rounded-lg text-xs font-bold transition flex items-center gap-2 {{ $scope === 'my' ? 'bg-white dark:bg-rose-600 text-rose-600 dark:text-white shadow-sm' : 'text-slate-600 dark:text-slate-400 hover:text-slate-900 dark:hover:text-white' }}">
                            <span>My Organized</span>
                            <span class="px-1.5 py-0.5 rounded-md text-[10px] font-black {{ $scope === 'my' ? 'bg-rose-500/15 dark:bg-black/25 text-rose-600 dark:text-white' : 'bg-slate-200 dark:bg-white/10' }}">{{ $stats['my_network_count'] ?? 0 }}</span>
                        </a>
                        <a href="{{ route('matches.index', ['tab' => $tab, 'scope' => 'all', 'search' => $search]) }}"
                           class="flex-1 lg:flex-initial justify-center px-3.5 py-2 rounded-lg text-xs font-bold transition flex items-center gap-2 {{ $scope === 'all' ? 'bg-white dark:bg-rose-600 text-rose-600 dark:text-white shadow-sm' : 'text-slate-600 dark:text-slate-400 hover:text-slate-900 dark:hover:text-white' }}">
                            <span>{{ ($isAdmin ?? false) ? 'All Records (Admin)' : 'Community Arena' }}</span>
                            @if(($isAdmin ?? false) && isset($stats['all_total_count']))
                                <span class="px-1.5 py-0.5 rounded-md text-[10px] font-black {{ $scope === 'all' ? 'bg-rose-500/15 dark:bg-black/25 text-rose-600 dark:text-white' : 'bg-slate-200 dark:bg-white/10' }}">{{ $stats['all_total_count'] }}</span>
                            @endif
                        </a>
                    </div>
                @else
                    <div class="text-xs font-semibold text-slate-600 dark:text-slate-300 flex items-center gap-2">
                        <span class="w-2 h-2 rounded-full bg-emerald-500"></span>
                        <span>Public Community Arena — live local scorecards &amp; streams</span>
                    </div>
                @endif

                {{-- Compact Search Form --}}
                <form method="GET" action="{{ route('matches.index') }}" class="flex items-center gap-2 flex-1 lg:max-w-md">
                    <input type="hidden" name="tab" value="{{ $tab }}">
                    <input type="hidden" name="scope" value="{{ $scope }}">

                    <div class="relative flex-1">
                        <span class="absolute inset-y-0 left-0 pl-3.5 flex items-center pointer-events-none text-slate-400">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/>
                            </svg>
                        </span>
                        <input type="text"
                               name="search"
                               value="{{ $search }}"
                               placeholder="Search team, tournament, player or ground..."
                               class="w-full bg-slate-50 dark:bg-slate-950 border border-slate-200 dark:border-white/10 rounded-xl pl-9 pr-8 py-2 text-xs sm:text-sm text-slate-900 dark:text-white placeholder-slate-400 dark:placeholder-slate-500 focus:ring-2 focus:ring-rose-500 focus:outline-none">
                        @if(!empty($search))
                            <a href="{{ route('matches.index', ['tab' => $tab, 'scope' => $scope]) }}"
                               class="absolute inset-y-0 right-0 pr-2.5 flex items-center text-slate-400 hover:text-slate-800 dark:hover:text-white text-xs font-bold"
                               title="Clear search">✕</a>
                        @endif
                    </div>

                    <button type="submit"
                            class="px-4 py-2 rounded-xl bg-slate-900 hover:bg-slate-800 dark:bg-rose-600 dark:hover:bg-rose-500 text-white font-bold text-xs shadow-sm transition shrink-0">
                        Search
                    </button>
                </form>
            </div>

            @if(!empty($search))
                <div class="pt-3 border-t border-slate-200 dark:border-white/5 flex items-center justify-between text-xs text-amber-600 dark:text-amber-300 font-semibold">
                    <span>Showing {{ $matches->total() }} {{ $matches->total() === 1 ? 'match' : 'matches' }} matching "<strong>{{ $search }}</strong>"</span>
                    <a href="{{ route('matches.index', ['tab' => $tab, 'scope' => $scope]) }}" class="underline hover:text-amber-500">Clear Filter</a>
                </div>
            @endif
        </div>

        <!-- ============================================== -->
        <!-- MATCHES GRID (Modern Stadium Score Cards) -->
        <!-- ============================================== -->
        @if($matches->count() > 0)
            <div class="grid grid-cols-1 lg:grid-cols-2 gap-4 sm:gap-5">
                @foreach($matches as $match)
                    @php
                        $score1 = $match->getScoreForTeam($match->team1_name);
                        $score2 = $match->getScoreForTeam($match->team2_name);

                        $team1Initial = $makeInitials($match->team1_name);
                        $team2Initial = $makeInitials($match->team2_name);

                        $isOwner = auth()->check() && (auth()->id() === $match->user_id);
                        $isPlayer = auth()->check() && in_array($match->id, $userPlayingIds ?? []);
                        $isNetwork = auth()->check() && in_array($match->id, $followingMatchIds ?? []);
                        $hasActiveStream = isset($activeStreamsLookup[$match->id]);
                        $isLive = $match->status === 'live';

                        // Determine active/winning highlight cleanly
                        $t1Runs = $score1 ? (int) $score1->runs : null;
                        $t2Runs = $score2 ? (int) $score2->runs : null;
                        $t1Highlight = ($match->status === 'completed' && $t1Runs !== null && $t2Runs !== null && $t1Runs > $t2Runs)
                            || ($isLive && $score1 && !$score2);
                        $t2Highlight = ($match->status === 'completed' && $t1Runs !== null && $t2Runs !== null && $t2Runs > $t1Runs)
                            || ($isLive && $score2);
                    @endphp

                    <div x-data="{ menuOpen: false }"
                         class="match-glass-card rounded-2xl bg-white dark:bg-[#11192d] border {{ $isLive ? 'border-rose-500/40 dark:border-rose-500/35 shadow-lg shadow-rose-500/5' : 'border-slate-200 dark:border-white/[0.08] shadow-xs dark:shadow-xl' }} hover:border-rose-500/45 flex flex-col justify-between overflow-hidden">

                        <!-- 1. Clean Top Header Strip -->
                        <div class="px-5 py-3 border-b border-slate-100 dark:border-white/[0.06] bg-slate-50/80 dark:bg-slate-950/40 flex items-center justify-between gap-2">
                            <div class="min-w-0">
                                <div class="flex items-center gap-2 min-w-0">
                                    <span class="text-[11px] font-black uppercase tracking-wider text-rose-600 dark:text-rose-400 truncate">
                                        {{ $match->tournament_name ?? 'Friendly Match' }}
                                    </span>
                                    @if($isOwner)
                                        <span class="px-2 py-0.5 rounded-full text-[9px] font-black uppercase bg-indigo-500/15 text-indigo-700 dark:text-indigo-300 border border-indigo-500/25 shrink-0">Owner</span>
                                    @elseif($isPlayer)
                                        <span class="px-2 py-0.5 rounded-full text-[9px] font-black uppercase bg-amber-500/15 text-amber-700 dark:text-amber-300 border border-amber-500/25 shrink-0">Squad</span>
                                    @elseif($isNetwork)
                                        <span class="px-2 py-0.5 rounded-full text-[9px] font-black uppercase bg-purple-500/15 text-purple-700 dark:text-purple-300 border border-purple-500/25 shrink-0">Network</span>
                                    @endif
                                </div>
                                <div class="text-[11px] text-slate-500 dark:text-slate-400 flex flex-wrap items-center gap-x-2 gap-y-0.5 mt-0.5">
                                    <span>{{ $match->total_overs }} Ov • {{ $match->ball_type }}</span>
                                    <span>•</span>
                                    <span>{{ optional($match->match_date)->format('d M Y') ?? 'TBA' }}</span>
                                    @if($match->venue)
                                        <span>•</span>
                                        <span class="truncate max-w-[180px]">{{ $match->venue }}</span>
                                    @endif
                                </div>
                            </div>

                            <!-- Live Stream + Match Status Pills -->
                            <div class="flex items-center gap-1.5 shrink-0">
                                @if($hasActiveStream || $isLive)
                                    <a href="{{ route('broadcast.live', ['roomId' => 'match-' . $match->id]) }}"
                                       class="px-2.5 py-1 rounded-full text-[10px] font-black uppercase tracking-wide {{ $hasActiveStream ? 'bg-rose-600 text-white shadow-sm shadow-rose-600/30' : 'bg-rose-500/15 text-rose-600 dark:text-rose-400 border border-rose-500/30' }} flex items-center gap-1.5 transition hover:opacity-90"
                                       title="Watch Public Match Broadcast">
                                        <span class="w-1.5 h-1.5 rounded-full {{ $hasActiveStream ? 'bg-white' : 'bg-rose-500' }} animate-ping"></span>
                                        <span>{{ $hasActiveStream ? 'Live TV' : 'Live' }}</span>
                                    </a>
                                @elseif($match->status === 'completed')
                                    <span class="px-2.5 py-1 rounded-full text-[10px] font-black uppercase bg-emerald-500/15 text-emerald-700 dark:text-emerald-400 border border-emerald-500/25">
                                        Result
                                    </span>
                                @elseif($match->status === 'scheduled')
                                    <span class="px-2.5 py-1 rounded-full text-[10px] font-black uppercase bg-amber-500/15 text-amber-700 dark:text-amber-400 border border-amber-500/25">
                                        Upcoming
                                    </span>
                                @else
                                    <span class="px-2.5 py-1 rounded-full text-[10px] font-bold uppercase bg-slate-200 dark:bg-white/10 text-slate-700 dark:text-slate-300">
                                        {{ ucfirst($match->status) }}
                                    </span>
                                @endif
                            </div>
                        </div>

                        <!-- 2. Scoreboard Body -->
                        <div class="p-5 space-y-3.5 flex-1">
                            {{-- Team 1 --}}
                            <div class="flex items-center justify-between gap-3">
                                <div class="flex items-center gap-3 min-w-0">
                                    <div class="w-10 h-10 rounded-xl bg-gradient-to-br from-blue-600 to-indigo-600 flex items-center justify-center font-black text-xs text-white shadow-sm shrink-0">
                                        {{ $team1Initial }}
                                    </div>
                                    <div class="min-w-0">
                                        <div class="flex items-center gap-1.5">
                                            <span class="font-extrabold text-sm sm:text-base truncate {{ $t1Highlight ? 'text-slate-900 dark:text-white' : 'text-slate-700 dark:text-slate-200' }}">
                                                {{ $match->team1_name }}
                                            </span>
                                            @if($isLive && $score1 && !$score2)
                                                <span class="w-1.5 h-1.5 rounded-full bg-emerald-500 shrink-0" title="Batting"></span>
                                            @endif
                                        </div>
                                    </div>
                                </div>

                                <div class="text-right shrink-0">
                                    @if($score1)
                                        <div class="font-black text-base sm:text-lg tabular-nums {{ $t1Highlight ? 'text-slate-900 dark:text-white' : 'text-slate-700 dark:text-slate-300' }}">
                                            {{ $score1->runs }}/{{ $score1->wickets }}
                                            <span class="text-xs font-mono font-semibold text-slate-500 dark:text-slate-400 ml-1">({{ $score1->overs ?? '0.0' }})</span>
                                        </div>
                                    @else
                                        <span class="px-2 py-0.5 rounded-md bg-slate-100 dark:bg-white/[0.04] text-[11px] font-medium text-slate-500 dark:text-slate-400">
                                            Yet to bat
                                        </span>
                                    @endif
                                </div>
                            </div>

                            {{-- Team 2 --}}
                            <div class="flex items-center justify-between gap-3">
                                <div class="flex items-center gap-3 min-w-0">
                                    <div class="w-10 h-10 rounded-xl bg-gradient-to-br from-rose-600 to-orange-500 flex items-center justify-center font-black text-xs text-white shadow-sm shrink-0">
                                        {{ $team2Initial }}
                                    </div>
                                    <div class="min-w-0">
                                        <div class="flex items-center gap-1.5">
                                            <span class="font-extrabold text-sm sm:text-base truncate {{ $t2Highlight ? 'text-slate-900 dark:text-white' : 'text-slate-700 dark:text-slate-200' }}">
                                                {{ $match->team2_name }}
                                            </span>
                                            @if($isLive && $score2)
                                                <span class="w-1.5 h-1.5 rounded-full bg-emerald-500 shrink-0" title="Batting"></span>
                                            @endif
                                        </div>
                                    </div>
                                </div>

                                <div class="text-right shrink-0">
                                    @if($score2)
                                        <div class="font-black text-base sm:text-lg tabular-nums {{ $t2Highlight ? 'text-slate-900 dark:text-white' : 'text-slate-700 dark:text-slate-300' }}">
                                            {{ $score2->runs }}/{{ $score2->wickets }}
                                            <span class="text-xs font-mono font-semibold text-slate-500 dark:text-slate-400 ml-1">({{ $score2->overs ?? '0.0' }})</span>
                                        </div>
                                    @else
                                        <span class="px-2 py-0.5 rounded-md bg-slate-100 dark:bg-white/[0.04] text-[11px] font-medium text-slate-500 dark:text-slate-400">
                                            Yet to bat
                                        </span>
                                    @endif
                                </div>
                            </div>

                            <!-- Match Note / Result Pill -->
                            <div class="px-3.5 py-2 rounded-xl bg-slate-50 dark:bg-slate-950/60 border border-slate-100 dark:border-white/[0.05] text-xs flex flex-col gap-1">
                                @if(!empty($match->match_result))
                                    <div class="font-bold text-amber-600 dark:text-amber-300 truncate">
                                        {{ $match->match_result }}
                                    </div>
                                @elseif(!empty($match->toss_decision))
                                    <div class="text-slate-600 dark:text-slate-300 font-medium truncate">
                                        Toss: {{ $match->toss_decision }}
                                    </div>
                                @else
                                    <div class="text-slate-500 dark:text-slate-400 truncate">
                                        {{ $match->venue ? 'Venue: ' . $match->venue : 'Match scheduled — ready for toss & scoring' }}
                                    </div>
                                @endif

                                @if(!empty($match->player_of_match))
                                    <div class="text-[11px] font-bold text-emerald-600 dark:text-emerald-400 truncate">
                                        ★ Player of the Match: {{ $match->player_of_match }}
                                    </div>
                                @endif
                            </div>

                            @if($match->user)
                                <div class="flex items-center justify-between text-[11px] text-slate-500 dark:text-slate-400 pt-0.5">
                                    <span class="truncate">
                                        Hosted by
                                        <a href="{{ route('profile.user', $match->user_id) }}" class="text-indigo-600 dark:text-indigo-400 hover:underline font-bold">
                                            {{ $match->user->name }}
                                        </a>
                                    </span>
                                    <span class="font-mono text-[10px] text-slate-400 dark:text-slate-500 shrink-0">#{{ $match->id }}</span>
                                </div>
                            @endif
                        </div>

                        <!-- 3. Clean Uncluttered Action Footer -->
                        <div class="px-5 py-3 border-t border-slate-100 dark:border-white/[0.06] bg-slate-50/70 dark:bg-slate-950/50 flex items-center justify-between gap-2 text-xs font-bold">
                            @if($isOwner)
                                <div class="flex flex-wrap items-center gap-2">
                                    <button type="button"
                                            @click="openScorer({{ json_encode($match) }})"
                                            class="px-3.5 py-2 rounded-xl bg-rose-600 hover:bg-rose-500 text-white transition inline-flex items-center gap-1.5 shadow-sm shadow-rose-600/20">
                                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z" />
                                        </svg>
                                        <span>Score</span>
                                    </button>

                                    <a href="{{ route('matches.show', $match) }}"
                                       class="px-3.5 py-2 rounded-xl bg-white hover:bg-slate-100 dark:bg-white/[0.08] dark:hover:bg-white/[0.15] text-slate-800 dark:text-white border border-slate-200 dark:border-white/10 transition">
                                        Scorecard
                                    </a>

                                    <a href="{{ route('matches.broadcast', $match) }}"
                                       class="px-3.5 py-2 rounded-xl bg-rose-500/12 hover:bg-rose-500/22 border border-rose-500/30 text-rose-600 dark:text-rose-300 transition inline-flex items-center gap-1.5"
                                       title="Open Live Broadcast Studio">
                                        <span class="w-1.5 h-1.5 rounded-full bg-rose-500 animate-pulse"></span>
                                        <span>Go Live</span>
                                    </a>
                                </div>

                                <!-- Compact Owner More Menu (Rematch / Edit / Delete) -->
                                <div class="relative shrink-0" @click.away="menuOpen = false">
                                    <button type="button"
                                            @click="menuOpen = !menuOpen"
                                            class="p-2 rounded-xl bg-white hover:bg-slate-100 dark:bg-white/[0.06] dark:hover:bg-white/[0.14] border border-slate-200 dark:border-white/10 text-slate-500 dark:text-slate-300 transition"
                                            title="More Match Options"
                                            aria-label="More match options">
                                        <svg class="w-4 h-4" fill="currentColor" viewBox="0 0 20 20">
                                            <path d="M6 10a2 2 0 11-4 0 2 2 0 014 0zM12 10a2 2 0 11-4 0 2 2 0 014 0zM16 12a2 2 0 100-4 2 2 0 000 4z" />
                                        </svg>
                                    </button>

                                    <div x-cloak x-show="menuOpen" x-transition
                                         class="absolute right-0 bottom-full mb-2 w-44 rounded-xl bg-white dark:bg-slate-900 border border-slate-200 dark:border-white/15 shadow-2xl py-1.5 z-30 text-xs">
                                        <form action="{{ route('matches.rematch', $match) }}" method="POST" onsubmit="return confirm('Start a fresh Rematch with identical squads?');">
                                            @csrf
                                            <button type="submit" class="w-full text-left px-3.5 py-2 hover:bg-slate-100 dark:hover:bg-white/10 text-emerald-600 dark:text-emerald-400 font-bold flex items-center gap-2">
                                                <span>🔁</span>
                                                <span>Quick Rematch</span>
                                            </button>
                                        </form>
                                        <a href="{{ route('matches.edit', $match) }}" class="w-full px-3.5 py-2 hover:bg-slate-100 dark:hover:bg-white/10 text-slate-700 dark:text-slate-200 font-semibold flex items-center gap-2">
                                            <span>⚙️</span>
                                            <span>Match Settings</span>
                                        </a>
                                        <div class="my-1 border-t border-slate-100 dark:border-white/10"></div>
                                        <form action="{{ route('matches.destroy', $match) }}" method="POST" onsubmit="return confirm('Delete this match permanently?');">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="w-full text-left px-3.5 py-2 hover:bg-rose-50 dark:hover:bg-rose-500/15 text-rose-600 dark:text-rose-400 font-bold flex items-center gap-2">
                                                <span>🗑️</span>
                                                <span>Delete Match</span>
                                            </button>
                                        </form>
                                    </div>
                                </div>
                            @else
                                <div class="flex items-center gap-2 w-full">
                                    <a href="{{ route('matches.show', $match) }}"
                                       class="flex-1 text-center py-2 px-3 rounded-xl bg-emerald-600 hover:bg-emerald-500 text-white font-extrabold text-xs transition inline-flex items-center justify-center gap-1.5 shadow-sm shadow-emerald-600/20">
                                        <span>View Scorecard</span>
                                        <span>→</span>
                                    </a>

                                    <a href="{{ $hasActiveStream || $isLive ? route('broadcast.live', ['roomId' => 'match-' . $match->id]) : route('matches.broadcast', $match) }}"
                                       class="py-2 px-3.5 rounded-xl bg-white hover:bg-slate-100 dark:bg-white/[0.08] dark:hover:bg-white/[0.15] text-slate-800 dark:text-white border border-slate-200 dark:border-white/10 text-xs font-bold transition inline-flex items-center gap-1.5 shrink-0">
                                        <span class="w-1.5 h-1.5 rounded-full bg-rose-500 {{ ($hasActiveStream || $isLive) ? 'animate-pulse' : '' }}"></span>
                                        <span>Watch Stream</span>
                                    </a>
                                </div>
                            @endif
                        </div>

                    </div>
                @endforeach
            </div>

            <div class="pt-4">
                {{ $matches->links() }}
            </div>
        @else
            <!-- Empty State -->
            <div class="bg-white dark:bg-[#11192d] border border-slate-200 dark:border-white/10 rounded-3xl p-10 sm:p-14 text-center max-w-xl mx-auto shadow-xs dark:shadow-2xl space-y-4">
                <div class="w-16 h-16 rounded-2xl bg-rose-500/10 border border-rose-500/25 flex items-center justify-center mx-auto text-rose-500">
                    <svg class="w-8 h-8" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M12 8v4m0 4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
                    </svg>
                </div>

                @if(!empty($search))
                    <div class="space-y-1.5">
                        <h3 class="text-lg sm:text-xl font-black text-slate-900 dark:text-white">No Matches Found</h3>
                        <p class="text-slate-600 dark:text-slate-400 text-xs sm:text-sm leading-relaxed">
                            No matches matched "<strong>{{ $search }}</strong>". Try another team, tournament, player, or venue name.
                        </p>
                    </div>
                    <a href="{{ route('matches.index', ['tab' => $tab, 'scope' => $scope]) }}"
                       class="inline-flex items-center gap-2 px-5 py-2.5 rounded-xl bg-slate-100 hover:bg-slate-200 dark:bg-white/10 dark:hover:bg-white/20 text-slate-800 dark:text-white font-bold text-xs transition">
                        Clear Search Filter ✕
                    </a>
                @else
                    <div class="space-y-1.5">
                        <h3 class="text-lg sm:text-xl font-black text-slate-900 dark:text-white">
                            {{ ($scope === 'my' && auth()->check()) ? 'You Haven\'t Started a Match Here Yet' : 'No Matches in This Filter' }}
                        </h3>
                        <p class="text-slate-600 dark:text-slate-400 text-xs sm:text-sm leading-relaxed">
                            Host your own match in seconds with custom overs, WhatsApp squad lookup, ball-by-ball scoring, and optional live streaming.
                        </p>
                    </div>
                    <div class="flex flex-wrap items-center justify-center gap-2.5 pt-2">
                        @if(auth()->check())
                            <button type="button"
                                    @click="createMatchModal = true"
                                    class="inline-flex items-center gap-2 px-6 py-2.5 rounded-xl bg-gradient-to-r from-rose-600 to-red-600 hover:from-rose-500 hover:to-red-500 text-white font-black text-xs sm:text-sm shadow-lg shadow-rose-600/25 transition">
                                + Start A Match
                            </button>
                            @if($scope === 'my')
                                <a href="{{ route('matches.index', ['scope' => 'all']) }}"
                                   class="inline-flex items-center gap-2 px-4 py-2.5 rounded-xl bg-slate-100 hover:bg-slate-200 dark:bg-white/10 dark:hover:bg-white/15 text-slate-700 dark:text-slate-200 font-bold text-xs transition">
                                    Browse Community Matches →
                                </a>
                            @endif
                        @else
                            <a href="{{ route('login') }}"
                               class="inline-flex items-center gap-2 px-6 py-2.5 rounded-xl bg-gradient-to-r from-rose-600 to-red-600 text-white font-black text-xs sm:text-sm shadow-lg shadow-rose-600/25 transition">
                                Sign In to Host A Match
                            </a>
                        @endif
                    </div>
                @endif
            </div>
        @endif

    </div>

    <!-- ============================================== -->
    <!-- QUICK SCORER MODAL -->
    <!-- ============================================== -->
    <div x-cloak x-show="scoreModal" class="fixed inset-0 z-50 overflow-y-auto flex items-center justify-center p-4 bg-black/80 backdrop-blur-md"
         @keydown.escape.window="scoreModal = false">
        <div class="relative bg-white dark:bg-slate-900 border border-slate-200 dark:border-white/10 rounded-3xl max-w-md w-full p-6 shadow-2xl"
             @click.away="scoreModal = false">

            <div class="flex items-center justify-between pb-4 border-b border-slate-200 dark:border-white/10 mb-4">
                <div>
                    <span class="text-[10px] font-black uppercase tracking-wider text-rose-500 dark:text-rose-400">Live Quick Scorer</span>
                    <h3 class="text-lg font-black text-slate-900 dark:text-white" x-text="activeMatch ? activeMatch.team1_name + ' vs ' + activeMatch.team2_name : 'Score Match'"></h3>
                </div>
                <button @click="scoreModal = false" class="p-1.5 rounded-lg text-slate-400 hover:text-slate-700 dark:hover:text-white">✕</button>
            </div>

            <div class="space-y-4">
                <div class="grid grid-cols-2 gap-2">
                    <button type="button"
                            @click="scoreInning = 1; scoreBattingTeam = activeMatch.team1_name"
                            :class="scoreInning === 1 ? 'bg-rose-600 text-white font-bold border-rose-600' : 'bg-slate-100 dark:bg-white/5 text-slate-700 dark:text-slate-300 border-slate-200 dark:border-white/10'"
                            class="py-2 rounded-xl text-xs transition border truncate px-2">
                        Inn 1 (<span x-text="activeMatch ? activeMatch.team1_name : ''"></span>)
                    </button>
                    <button type="button"
                            @click="scoreInning = 2; scoreBattingTeam = activeMatch.team2_name"
                            :class="scoreInning === 2 ? 'bg-rose-600 text-white font-bold border-rose-600' : 'bg-slate-100 dark:bg-white/5 text-slate-700 dark:text-slate-300 border-slate-200 dark:border-white/10'"
                            class="py-2 rounded-xl text-xs transition border truncate px-2">
                        Inn 2 (<span x-text="activeMatch ? activeMatch.team2_name : ''"></span>)
                    </button>
                </div>

                <div class="p-4 rounded-2xl bg-slate-100 dark:bg-slate-950/80 border border-slate-200 dark:border-white/10 text-center">
                    <div class="text-[11px] font-bold text-slate-500 dark:text-slate-400 uppercase tracking-wider">
                        Batting: <span class="text-slate-900 dark:text-white" x-text="scoreBattingTeam"></span>
                    </div>
                    <div class="text-4xl font-black text-slate-900 dark:text-white my-2 font-mono tabular-nums">
                        <span x-text="scoreRuns">0</span>/<span x-text="scoreWickets">0</span>
                    </div>
                    <div class="text-xs font-mono text-slate-500 dark:text-slate-400">
                        Overs: <span class="text-amber-500 dark:text-amber-400 font-bold" x-text="scoreOvers">0.0</span>
                    </div>
                </div>

                <div>
                    <div class="text-[10px] font-bold text-slate-500 dark:text-slate-400 uppercase tracking-wider mb-2">Fast Run Buttons</div>
                    <div class="grid grid-cols-5 gap-2 text-sm font-extrabold">
                        <button type="button" @click="addRuns(1)" class="py-2.5 rounded-xl bg-slate-100 hover:bg-slate-200 dark:bg-white/10 dark:hover:bg-white/20 text-slate-800 dark:text-white active:scale-95 transition border border-slate-200 dark:border-transparent">+1</button>
                        <button type="button" @click="addRuns(2)" class="py-2.5 rounded-xl bg-slate-100 hover:bg-slate-200 dark:bg-white/10 dark:hover:bg-white/20 text-slate-800 dark:text-white active:scale-95 transition border border-slate-200 dark:border-transparent">+2</button>
                        <button type="button" @click="addRuns(4)" class="py-2.5 rounded-xl bg-blue-600 hover:bg-blue-500 text-white active:scale-95 transition">4</button>
                        <button type="button" @click="addRuns(6)" class="py-2.5 rounded-xl bg-purple-600 hover:bg-purple-500 text-white active:scale-95 transition">6</button>
                        <button type="button" @click="addWicket()" class="py-2.5 rounded-xl bg-rose-600 hover:bg-rose-500 text-white active:scale-95 transition">W</button>
                    </div>
                </div>

                <div class="grid grid-cols-3 gap-3">
                    <div>
                        <label class="block text-[11px] font-bold text-slate-600 dark:text-slate-400 mb-1">Runs</label>
                        <input type="number" x-model="scoreRuns" class="w-full bg-slate-50 dark:bg-slate-950 border border-slate-200 dark:border-white/10 rounded-xl px-3 py-2 text-sm text-slate-900 dark:text-white font-mono font-bold focus:ring-2 focus:ring-rose-500 focus:outline-none">
                    </div>
                    <div>
                        <label class="block text-[11px] font-bold text-slate-600 dark:text-slate-400 mb-1">Wickets</label>
                        <input type="number" x-model="scoreWickets" min="0" max="10" class="w-full bg-slate-50 dark:bg-slate-950 border border-slate-200 dark:border-white/10 rounded-xl px-3 py-2 text-sm text-slate-900 dark:text-white font-mono font-bold focus:ring-2 focus:ring-rose-500 focus:outline-none">
                    </div>
                    <div>
                        <label class="block text-[11px] font-bold text-slate-600 dark:text-slate-400 mb-1">Overs</label>
                        <input type="text" x-model="scoreOvers" class="w-full bg-slate-50 dark:bg-slate-950 border border-slate-200 dark:border-white/10 rounded-xl px-3 py-2 text-sm text-slate-900 dark:text-white font-mono font-bold focus:ring-2 focus:ring-rose-500 focus:outline-none">
                    </div>
                </div>

                <div>
                    <label class="block text-[11px] font-bold text-slate-600 dark:text-slate-400 mb-1">Match Status</label>
                    <select x-model="scoreStatus" class="w-full bg-slate-50 dark:bg-slate-950 border border-slate-200 dark:border-white/10 rounded-xl px-3 py-2 text-xs text-slate-900 dark:text-white focus:ring-2 focus:ring-rose-500 focus:outline-none">
                        <option value="live">Live In-Progress</option>
                        <option value="completed">Completed</option>
                        <option value="scheduled">Scheduled</option>
                    </select>
                </div>

                <div>
                    <label class="block text-[11px] font-bold text-slate-600 dark:text-slate-400 mb-1">Situation / Result</label>
                    <input type="text" x-model="scoreResult" placeholder="e.g. Royal Strikers need 12 off 8 balls"
                           class="w-full bg-slate-50 dark:bg-slate-950 border border-slate-200 dark:border-white/10 rounded-xl px-3 py-2 text-xs text-slate-900 dark:text-white focus:ring-2 focus:ring-rose-500 focus:outline-none">
                </div>

                <div class="flex items-center justify-end gap-3 pt-3 border-t border-slate-200 dark:border-white/10">
                    <button type="button" @click="scoreModal = false" class="px-4 py-2 text-xs font-bold text-slate-500 dark:text-slate-400 hover:text-slate-900 dark:hover:text-white">
                        Cancel
                    </button>
                    <button type="button" @click="saveQuickScore()"
                            class="px-6 py-2.5 rounded-xl bg-rose-600 hover:bg-rose-500 text-white font-black text-xs shadow-lg transition">
                        <span x-show="!isSavingScore">Update Score ⚡</span>
                        <span x-show="isSavingScore">Saving...</span>
                    </button>
                </div>
            </div>
        </div>
    </div>

    <!-- ============================================================== -->
    <!-- START A MATCH MODAL (With WhatsApp Player Search & Squad Builder) -->
    <!-- ============================================================== -->
    <div x-cloak x-show="createMatchModal" class="fixed inset-0 z-50 overflow-y-auto flex items-center justify-center p-3 sm:p-4 bg-black/85 backdrop-blur-md"
         @keydown.escape.window="createMatchModal = false">
        <div class="relative bg-white dark:bg-slate-900 border border-slate-200 dark:border-white/10 rounded-3xl max-w-2xl w-full p-5 sm:p-7 shadow-2xl my-8 max-h-[90vh] overflow-y-auto"
             @click.away="createMatchModal = false">

            <div class="flex items-center justify-between pb-3 border-b border-slate-200 dark:border-white/10 mb-4">
                <div>
                    <span class="text-[10px] font-black uppercase tracking-wider text-rose-500 dark:text-rose-400">Match Setup &amp; Squad Builder</span>
                    <h3 class="text-lg font-black text-slate-900 dark:text-white">Start Match &amp; Add Playing XI</h3>
                </div>
                <button @click="createMatchModal = false" class="p-1.5 rounded-lg text-slate-400 hover:text-slate-700 dark:hover:text-white">✕</button>
            </div>

            <form action="{{ route('matches.store') }}" method="POST" class="space-y-4">
                @csrf

                <input type="hidden" name="team1_players" :value="JSON.stringify(team1Squad)">
                <input type="hidden" name="team2_players" :value="JSON.stringify(team2Squad)">

                <div>
                    <label class="block text-xs font-bold text-slate-700 dark:text-slate-300 uppercase tracking-wider mb-1">Tournament / Trophy Name</label>
                    <input type="text" name="tournament_name" placeholder="e.g. Gully Premier League 2026" required
                           class="w-full bg-slate-50 dark:bg-slate-950 border border-slate-200 dark:border-white/10 rounded-xl px-3.5 py-2 text-sm text-slate-900 dark:text-white focus:ring-2 focus:ring-rose-500 focus:outline-none">
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div>
                        <label class="block text-xs font-bold text-slate-700 dark:text-slate-300 uppercase tracking-wider mb-1">Team 1 Name</label>
                        <input type="text" name="team1_name" x-model="matchTeam1Name" placeholder="e.g. Royal Strikers" required
                               class="w-full bg-slate-50 dark:bg-slate-950 border border-slate-200 dark:border-white/10 rounded-xl px-3.5 py-2 text-sm text-slate-900 dark:text-white focus:ring-2 focus:ring-rose-500 focus:outline-none">
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-slate-700 dark:text-slate-300 uppercase tracking-wider mb-1">Team 2 Name</label>
                        <input type="text" name="team2_name" x-model="matchTeam2Name" placeholder="e.g. Thunder Titans" required
                               class="w-full bg-slate-50 dark:bg-slate-950 border border-slate-200 dark:border-white/10 rounded-xl px-3.5 py-2 text-sm text-slate-900 dark:text-white focus:ring-2 focus:ring-rose-500 focus:outline-none">
                    </div>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                    <div>
                        <label class="block text-xs font-bold text-slate-700 dark:text-slate-300 uppercase tracking-wider mb-1">Overs</label>
                        <select name="total_overs" class="w-full bg-slate-50 dark:bg-slate-950 border border-slate-200 dark:border-white/10 rounded-xl px-3 py-2 text-xs text-slate-900 dark:text-white focus:ring-2 focus:ring-rose-500 focus:outline-none">
                            <option value="6">6 Overs</option>
                            <option value="10">10 Overs</option>
                            <option value="12">12 Overs</option>
                            <option value="15">15 Overs</option>
                            <option value="20" selected>20 Overs (T20)</option>
                            <option value="50">50 Overs (ODI)</option>
                        </select>
                    </div>

                    <div>
                        <label class="block text-xs font-bold text-slate-700 dark:text-slate-300 uppercase tracking-wider mb-1">Ball Type</label>
                        <input type="text" name="ball_type" list="match-ball-types" value="Tennis Ball"
                               placeholder="e.g. Tennis Ball, Leather..."
                               class="w-full bg-slate-50 dark:bg-slate-950 border border-slate-200 dark:border-white/10 rounded-xl px-3 py-2 text-xs text-slate-900 dark:text-white focus:ring-2 focus:ring-rose-500 focus:outline-none">
                        <datalist id="match-ball-types">
                            <option value="Tennis Ball">
                            <option value="Hard Tennis">
                            <option value="Leather Ball">
                            <option value="White Leather">
                            <option value="Pink Leather">
                            <option value="Tape Ball">
                            <option value="Cosco Ball">
                            <option value="Vicky Ball">
                            <option value="Plastic Ball">
                        </datalist>
                    </div>

                    <div>
                        <label class="block text-xs font-bold text-slate-700 dark:text-slate-300 uppercase tracking-wider mb-1">Status</label>
                        <select name="status" class="w-full bg-slate-50 dark:bg-slate-950 border border-slate-200 dark:border-white/10 rounded-xl px-3 py-2 text-xs text-slate-900 dark:text-white focus:ring-2 focus:ring-rose-500 focus:outline-none">
                            <option value="live">Live Now</option>
                            <option value="scheduled" selected>Scheduled</option>
                            <option value="completed">Completed</option>
                        </select>
                    </div>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div>
                        <label class="block text-xs font-bold text-slate-700 dark:text-slate-300 uppercase tracking-wider mb-1">Venue / Ground</label>
                        <input type="text" name="venue" placeholder="e.g. Shivaji Park Ground"
                               class="w-full bg-slate-50 dark:bg-slate-950 border border-slate-200 dark:border-white/10 rounded-xl px-3.5 py-2 text-sm text-slate-900 dark:text-white focus:ring-2 focus:ring-rose-500 focus:outline-none">
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-slate-700 dark:text-slate-300 uppercase tracking-wider mb-1">Match Date</label>
                        <input type="date" name="match_date" value="{{ date('Y-m-d') }}" required
                               class="w-full bg-slate-50 dark:bg-slate-950 border border-slate-200 dark:border-white/10 rounded-xl px-3.5 py-2 text-sm text-slate-900 dark:text-white focus:ring-2 focus:ring-rose-500 focus:outline-none">
                    </div>
                </div>

                <div>
                    <label class="block text-xs font-bold text-slate-700 dark:text-slate-300 uppercase tracking-wider mb-1 flex items-center justify-between">
                        <span class="text-rose-500 dark:text-rose-400">External Live Stream URL (Optional)</span>
                        <span class="text-[10px] text-slate-500 dark:text-slate-400 font-normal">YouTube / Facebook Live</span>
                    </label>
                    <input type="url" name="stream_url" placeholder="https://www.youtube.com/watch?v=... or https://fb.watch/..."
                           class="w-full bg-slate-50 dark:bg-slate-950 border border-slate-200 dark:border-white/10 rounded-xl px-3.5 py-2 text-sm text-slate-900 dark:text-white placeholder-slate-400 dark:placeholder-slate-500 focus:ring-2 focus:ring-rose-500 focus:outline-none">
                </div>

                <!-- SQUAD BUILDER -->
                <div class="pt-4 border-t border-slate-200 dark:border-white/10 space-y-3">
                    <div>
                        <span class="text-xs font-black uppercase text-emerald-600 dark:text-emerald-400">Add Players via WhatsApp / Phone</span>
                        <p class="text-[11px] text-slate-500 dark:text-slate-400">Auto-fetch player records or add new players manually.</p>
                    </div>

                    <div class="flex items-center gap-2 p-1 bg-slate-100 dark:bg-slate-950 rounded-xl border border-slate-200 dark:border-white/10">
                        <button type="button"
                                @click="activeSquadTab = 1"
                                :class="activeSquadTab === 1 ? 'bg-rose-600 text-white font-bold' : 'text-slate-600 dark:text-slate-400 hover:text-slate-900 dark:hover:text-white'"
                                class="flex-1 py-1.5 rounded-lg text-xs transition flex items-center justify-center gap-1.5">
                            <span x-text="matchTeam1Name || 'Team 1'"></span>
                            <span class="px-1.5 py-0.2 rounded-full bg-slate-200 dark:bg-black/30 text-[10px]" x-text="team1Squad.length"></span>
                        </button>
                        <button type="button"
                                @click="activeSquadTab = 2"
                                :class="activeSquadTab === 2 ? 'bg-rose-600 text-white font-bold' : 'text-slate-600 dark:text-slate-400 hover:text-slate-900 dark:hover:text-white'"
                                class="flex-1 py-1.5 rounded-lg text-xs transition flex items-center justify-center gap-1.5">
                            <span x-text="matchTeam2Name || 'Team 2'"></span>
                            <span class="px-1.5 py-0.2 rounded-full bg-slate-200 dark:bg-black/30 text-[10px]" x-text="team2Squad.length"></span>
                        </button>
                    </div>

                    <div class="flex flex-wrap sm:flex-nowrap items-center gap-2">
                        <div class="relative flex-1 min-w-[180px]">
                            <input type="text" x-model="playerSearchQuery"
                                   @keydown.enter.prevent="searchPlayerWhatsApp()"
                                   placeholder="Enter WhatsApp/Phone or Player Name"
                                   class="w-full bg-slate-50 dark:bg-slate-950 border border-slate-200 dark:border-white/10 rounded-xl px-3.5 py-2 text-xs text-slate-900 dark:text-white focus:ring-2 focus:ring-emerald-500 focus:outline-none">
                        </div>
                        <button type="button" @click="searchPlayerWhatsApp()"
                                class="px-3.5 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-500 text-white font-bold text-xs shrink-0 transition shadow-sm">
                            <span x-show="!isSearchingPlayer">Fetch Record</span>
                            <span x-show="isSearchingPlayer">Searching...</span>
                        </button>
                        <button type="button" @click="openManualAdd(playerSearchQuery)"
                                class="px-3 py-2 rounded-xl bg-slate-100 hover:bg-slate-200 dark:bg-white/10 dark:hover:bg-white/20 text-slate-700 dark:text-slate-200 font-bold text-xs shrink-0 transition border border-slate-200 dark:border-white/10">
                            + Manual Add
                        </button>
                    </div>

                    <template x-if="searchedPlayer">
                        <div class="p-3.5 rounded-xl bg-slate-50 dark:bg-slate-950/80 border border-emerald-500/30 space-y-2.5">
                            <div class="flex items-center justify-between">
                                <div class="flex items-center gap-2.5">
                                    <img :src="searchedPlayer.avatar" class="w-10 h-10 rounded-full object-cover border border-emerald-400">
                                    <div>
                                        <div class="font-extrabold text-slate-900 dark:text-white text-xs" x-text="searchedPlayer.name"></div>
                                        <div class="text-[11px] text-emerald-600 dark:text-emerald-400 font-mono" x-text="searchedPlayer.phone"></div>
                                    </div>
                                </div>
                                <span class="px-2 py-0.5 rounded-md text-[10px] font-bold bg-amber-500/15 text-amber-700 dark:text-amber-300 border border-amber-500/30" x-text="searchedPlayer.role"></span>
                            </div>

                            <div class="grid grid-cols-4 gap-1.5 p-2 rounded-lg bg-white dark:bg-black/40 text-[10px] text-center border border-slate-200 dark:border-white/5">
                                <div>
                                    <div class="text-slate-500 dark:text-slate-400 uppercase font-bold text-[9px]">Matches</div>
                                    <div class="font-black text-slate-900 dark:text-white text-xs" x-text="searchedPlayer.stats.matches"></div>
                                </div>
                                <div>
                                    <div class="text-slate-500 dark:text-slate-400 uppercase font-bold text-[9px]">Runs (HS)</div>
                                    <div class="font-black text-amber-600 dark:text-amber-300 text-xs" x-text="searchedPlayer.stats.runs + ' (' + searchedPlayer.stats.highest_score + ')'"></div>
                                </div>
                                <div>
                                    <div class="text-slate-500 dark:text-slate-400 uppercase font-bold text-[9px]">Avg / SR</div>
                                    <div class="font-black text-slate-900 dark:text-white text-xs" x-text="searchedPlayer.stats.batting_avg + ' / ' + searchedPlayer.stats.strike_rate"></div>
                                </div>
                                <div>
                                    <div class="text-slate-500 dark:text-slate-400 uppercase font-bold text-[9px]">Wickets</div>
                                    <div class="font-black text-rose-600 dark:text-rose-400 text-xs" x-text="searchedPlayer.stats.wickets + ' (' + searchedPlayer.stats.best_bowling + ')'"></div>
                                </div>
                            </div>

                            <div class="flex items-center justify-between pt-1">
                                <div class="flex items-center gap-3 text-xs text-slate-700 dark:text-slate-300">
                                    <label class="flex items-center gap-1 cursor-pointer">
                                        <input type="checkbox" x-model="isCaptainTag" class="rounded bg-white dark:bg-slate-900 border-slate-300 dark:border-white/20 text-rose-600 focus:ring-0">
                                        <span>Captain (C)</span>
                                    </label>
                                    <label class="flex items-center gap-1 cursor-pointer">
                                        <input type="checkbox" x-model="isWkTag" class="rounded bg-white dark:bg-slate-900 border-slate-300 dark:border-white/20 text-amber-500 focus:ring-0">
                                        <span>WK</span>
                                    </label>
                                </div>
                                <button type="button" @click="addPlayerToSquad()"
                                        class="px-3.5 py-1.5 rounded-lg bg-rose-600 hover:bg-rose-500 text-white text-xs font-black shadow-sm transition">
                                    + Add Player
                                </button>
                            </div>

                            <div class="pt-2 border-t border-slate-200 dark:border-white/10 flex items-center justify-between text-xs">
                                <span class="text-slate-500 dark:text-slate-400 text-[11px]">Add another player instead?</span>
                                <button type="button" @click="openManualAdd(playerSearchQuery || searchedPlayer.name)"
                                        class="text-amber-600 dark:text-amber-400 hover:underline font-bold text-[11px]">
                                    + Create new player
                                </button>
                            </div>
                        </div>
                    </template>

                    <template x-if="searchNotFound">
                        <div class="p-3.5 rounded-xl bg-slate-50 dark:bg-white/5 border border-amber-500/30 space-y-2 text-xs">
                            <div class="flex items-center justify-between text-amber-700 dark:text-amber-300 font-bold">
                                <span>New Player Details:</span>
                                <button type="button" @click="searchNotFound = false" class="text-slate-400 hover:text-slate-700 dark:hover:text-white text-xs">✕</button>
                            </div>
                            <div class="grid grid-cols-1 sm:grid-cols-3 gap-2">
                                <input type="text" x-model="newPlayerName" placeholder="Player Full Name *"
                                       class="bg-white dark:bg-slate-950 border border-slate-200 dark:border-white/10 rounded-lg px-2.5 py-1.5 text-xs text-slate-900 dark:text-white focus:ring-2 focus:ring-rose-500 focus:outline-none">
                                <input type="text" x-model="newPlayerPhone" placeholder="Phone/WhatsApp (Optional)"
                                       class="bg-white dark:bg-slate-950 border border-slate-200 dark:border-white/10 rounded-lg px-2.5 py-1.5 text-xs text-slate-900 dark:text-white focus:ring-2 focus:ring-rose-500 focus:outline-none">
                                <select x-model="newPlayerRole" class="bg-white dark:bg-slate-950 border border-slate-200 dark:border-white/10 rounded-lg px-2.5 py-1.5 text-xs text-slate-900 dark:text-white">
                                    <option value="Top-Order Batter">Top-Order Batter</option>
                                    <option value="Middle-Order Batter">Middle-Order Batter</option>
                                    <option value="All-Rounder" selected>All-Rounder</option>
                                    <option value="Fast Bowler">Fast Bowler</option>
                                    <option value="Spin Bowler">Spin Bowler</option>
                                    <option value="Wicketkeeper Batter">Wicketkeeper Batter</option>
                                </select>
                            </div>
                            <div class="flex items-center justify-between pt-1">
                                <div class="flex items-center gap-3 text-slate-700 dark:text-slate-300">
                                    <label class="flex items-center gap-1 cursor-pointer">
                                        <input type="checkbox" x-model="isCaptainTag" class="rounded bg-white dark:bg-slate-900 border-slate-300 dark:border-white/20 text-rose-600">
                                        <span>Captain (C)</span>
                                    </label>
                                    <label class="flex items-center gap-1 cursor-pointer">
                                        <input type="checkbox" x-model="isWkTag" class="rounded bg-white dark:bg-slate-900 border-slate-300 dark:border-white/20 text-amber-500">
                                        <span>WK</span>
                                    </label>
                                </div>
                                <button type="button" @click="addPlayerToSquad()"
                                        class="px-3.5 py-1.5 rounded-lg bg-rose-600 hover:bg-rose-500 text-white font-bold text-xs shadow-sm transition">
                                    + Add to Squad
                                </button>
                            </div>
                        </div>
                    </template>

                    <div class="space-y-2">
                        <div class="text-[11px] font-bold text-slate-500 dark:text-slate-400 uppercase tracking-wider flex items-center justify-between">
                            <span>Playing Squad: <span class="text-slate-900 dark:text-white" x-text="activeSquadTab === 1 ? (matchTeam1Name || 'Team 1') : (matchTeam2Name || 'Team 2')"></span></span>
                            <span x-text="(activeSquadTab === 1 ? team1Squad.length : team2Squad.length) + ' players'"></span>
                        </div>

                        <div x-show="activeSquadTab === 1" class="flex flex-wrap gap-2">
                            <template x-if="team1Squad.length === 0">
                                <div class="text-[11px] text-slate-500 italic py-1">No players added yet.</div>
                            </template>
                            <template x-for="(p, index) in team1Squad" :key="index">
                                <div class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg bg-blue-50 dark:bg-blue-600/20 border border-blue-200 dark:border-blue-500/30 text-xs text-blue-900 dark:text-white">
                                    <span class="font-bold" x-text="p.player_name"></span>
                                    <template x-if="p.is_captain"><span class="px-1 rounded bg-rose-600 text-[9px] font-black text-white">C</span></template>
                                    <template x-if="p.is_wicketkeeper"><span class="px-1 rounded bg-amber-600 text-[9px] font-black text-white">WK</span></template>
                                    <button type="button" @click="removePlayerFromSquad(1, index)" class="text-slate-400 hover:text-rose-500 ml-1">✕</button>
                                </div>
                            </template>
                        </div>

                        <div x-show="activeSquadTab === 2" class="flex flex-wrap gap-2">
                            <template x-if="team2Squad.length === 0">
                                <div class="text-[11px] text-slate-500 italic py-1">No players added yet.</div>
                            </template>
                            <template x-for="(p, index) in team2Squad" :key="index">
                                <div class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg bg-rose-50 dark:bg-rose-600/20 border border-rose-200 dark:border-rose-500/30 text-xs text-rose-900 dark:text-white">
                                    <span class="font-bold" x-text="p.player_name"></span>
                                    <template x-if="p.is_captain"><span class="px-1 rounded bg-rose-600 text-[9px] font-black text-white">C</span></template>
                                    <template x-if="p.is_wicketkeeper"><span class="px-1 rounded bg-amber-600 text-[9px] font-black text-white">WK</span></template>
                                    <button type="button" @click="removePlayerFromSquad(2, index)" class="text-slate-400 hover:text-rose-500 ml-1">✕</button>
                                </div>
                            </template>
                        </div>
                    </div>
                </div>

                <div class="flex items-center justify-end gap-3 pt-3 border-t border-slate-200 dark:border-white/10">
                    <button type="button" @click="createMatchModal = false" class="px-4 py-2 text-xs font-bold text-slate-500 dark:text-slate-400 hover:text-slate-900 dark:hover:text-white">
                        Cancel
                    </button>
                    <button type="submit"
                            class="px-6 py-2.5 rounded-xl bg-gradient-to-r from-rose-600 to-red-600 hover:from-rose-500 hover:to-red-500 text-white font-black text-xs shadow-lg shadow-rose-600/25 transition">
                        Create &amp; Start Match
                    </button>
                </div>
            </form>
        </div>
    </div>

</div>
@endsection
