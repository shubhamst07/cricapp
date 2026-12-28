@extends('layouts.app')

@section('title', $tournament->name . ' — Fixtures, Points Table & Awards | CricApp.in')
@section('canonical', route('tournaments.show', $tournament))

@section('header')
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div class="min-w-0">
            <div class="flex items-center gap-2 text-[11px] font-black uppercase tracking-wider text-amber-500">
                <span>🏆 {{ str_replace('_', ' ', $tournament->format) }}</span>
                <span>•</span>
                <span>{{ $tournament->overs }} Overs • {{ $tournament->ball_type }}</span>
            </div>
            <h2 class="text-xl sm:text-2xl font-black text-slate-900 dark:text-white truncate">{{ $tournament->name }}</h2>
            <p class="text-xs text-slate-500 dark:text-slate-400">
                📍 {{ $tournament->venue ?: 'Tournament Ground' }} • 📅 Starts {{ $tournament->start_date->format('d M Y') }} • {{ count($tournament->teams ?? []) }} Teams • {{ $tournament->fixtures->count() }} Matches
            </p>
        </div>

        <div class="flex flex-wrap items-center gap-2" x-data="{ copied: false }">
            <button type="button"
                    @click="navigator.clipboard.writeText('{{ route('tournaments.show', $tournament) }}'); copied = true; setTimeout(() => copied = false, 2000)"
                    class="px-3 py-2 rounded-xl bg-slate-100 hover:bg-slate-200 dark:bg-white/10 dark:hover:bg-white/20 text-slate-800 dark:text-white text-xs font-bold transition cursor-pointer">
                <span x-text="copied ? '✓ Link Copied!' : '🔗 Copy Share Link'"></span>
            </button>

            <a href="https://wa.me/?text={{ urlencode('🏆 ' . $tournament->name . ' — Check full fixture schedule, timings, points table & live scores on CricApp.in: ' . route('tournaments.show', $tournament)) }}"
               target="_blank" rel="noopener noreferrer"
               class="px-3 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-500 text-white text-xs font-bold transition">
                📲 WhatsApp Share
            </a>

            <a href="{{ route('tournaments.pdf', $tournament) }}" target="_blank"
               class="px-3.5 py-2 rounded-xl bg-gradient-to-r from-amber-500 to-orange-600 hover:from-amber-400 hover:to-orange-500 text-slate-950 text-xs font-black shadow transition">
                📄 Fixture PDF / Print
            </a>
        </div>
    </div>
@endsection

@section('content')
@php
    $squadList = $squads ?? [];
    $venueList = $venues ?? [];
    $firstSquadTeam = $squadList[0]['team'] ?? '';
    $resolvedTab = $initialTab ?? request('tab', 'fixtures');
@endphp
<div class="py-6 max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 space-y-6"
     x-data="{
         activeTab: @js($resolvedTab),
         poolFilter: 'all',
         statusFilter: 'all',
         teamFilter: 'all',
         editingFixtureId: null,
         statsCat: 'most_runs',
         selectedSquadTeam: @js($firstSquadTeam),
         switchTab(tab) {
             this.activeTab = tab;
             try {
                 const url = new URL(window.location.href);
                 url.searchParams.set('tab', tab);
                 window.history.replaceState({}, '', url.toString());
             } catch (e) {}
         }
     }">

    @if(session('status'))
        <div class="p-4 rounded-xl bg-emerald-500/10 border border-emerald-500/20 text-emerald-700 dark:text-emerald-300 text-sm font-bold">
            {{ session('status') }}
        </div>
    @endif

    @include('tournaments.partials.sponsor-strip', ['tournament' => $tournament])

    <!-- Cricbuzz-Style Series Navigation Tabs -->
    <div class="flex items-center gap-1.5 overflow-x-auto pb-1 border-b border-slate-200 dark:border-white/10">
        <button type="button" @click="switchTab('home')"
                :class="activeTab === 'home' ? 'bg-emerald-600 text-white shadow' : 'bg-white dark:bg-white/5 text-slate-700 dark:text-slate-300 border border-slate-200 dark:border-white/10 hover:bg-slate-50 dark:hover:bg-white/10'"
                class="px-3.5 py-2 rounded-xl text-xs font-black shrink-0 transition cursor-pointer">
            🏠 Overview
        </button>
        <button type="button" @click="switchTab('fixtures')"
                :class="activeTab === 'fixtures' ? 'bg-indigo-600 text-white shadow' : 'bg-white dark:bg-white/5 text-slate-700 dark:text-slate-300 border border-slate-200 dark:border-white/10 hover:bg-slate-50 dark:hover:bg-white/10'"
                class="px-3.5 py-2 rounded-xl text-xs font-black shrink-0 transition cursor-pointer">
            📅 Matches ({{ $tournament->fixtures->count() }})
        </button>
        <button type="button" @click="switchTab('table')"
                :class="activeTab === 'table' ? 'bg-amber-500 text-slate-950 shadow' : 'bg-white dark:bg-white/5 text-slate-700 dark:text-slate-300 border border-slate-200 dark:border-white/10 hover:bg-slate-50 dark:hover:bg-white/10'"
                class="px-3.5 py-2 rounded-xl text-xs font-black shrink-0 transition cursor-pointer">
            📊 Points Table
        </button>
        <button type="button" @click="switchTab('stats')"
                :class="activeTab === 'stats' ? 'bg-emerald-600 text-white shadow' : 'bg-white dark:bg-white/5 text-slate-700 dark:text-slate-300 border border-slate-200 dark:border-white/10 hover:bg-slate-50 dark:hover:bg-white/10'"
                class="px-3.5 py-2 rounded-xl text-xs font-black shrink-0 transition cursor-pointer">
            📈 Stats
        </button>
        <button type="button" @click="switchTab('squads')"
                :class="activeTab === 'squads' ? 'bg-sky-600 text-white shadow' : 'bg-white dark:bg-white/5 text-slate-700 dark:text-slate-300 border border-slate-200 dark:border-white/10 hover:bg-slate-50 dark:hover:bg-white/10'"
                class="px-3.5 py-2 rounded-xl text-xs font-black shrink-0 transition cursor-pointer">
            👥 Squads ({{ count($squadList) ?: count($tournament->teams ?? []) }})
        </button>
        <button type="button" @click="switchTab('venues')"
                :class="activeTab === 'venues' ? 'bg-indigo-600 text-white shadow' : 'bg-white dark:bg-white/5 text-slate-700 dark:text-slate-300 border border-slate-200 dark:border-white/10 hover:bg-slate-50 dark:hover:bg-white/10'"
                class="px-3.5 py-2 rounded-xl text-xs font-black shrink-0 transition cursor-pointer">
            🏟️ Venues ({{ count($venueList) }})
        </button>
        <button type="button" @click="switchTab('awards')"
                :class="activeTab === 'awards' ? 'bg-indigo-600 text-white shadow' : 'bg-white dark:bg-white/5 text-slate-700 dark:text-slate-300 border border-slate-200 dark:border-white/10 hover:bg-slate-50 dark:hover:bg-white/10'"
                class="px-3.5 py-2 rounded-xl text-xs font-black shrink-0 transition cursor-pointer">
            🏆 Prizes & Sponsors
        </button>
    </div>

    <!-- TAB 0: HOME / OVERVIEW (Cricbuzz Series Summary) -->
    @php
        $ovStats = $playerStats ?? ['most_runs' => [], 'most_wickets' => []];
        $ovOrange = $ovStats['most_runs'][0] ?? null;
        $ovPurple = $ovStats['most_wickets'][0] ?? null;
        $latestCompleted = $tournament->fixtures->where('status', 'completed')->sortByDesc('match_number')->take(2);
        $nextUpcoming = $tournament->fixtures->where('status', 'scheduled')->take(2);
    @endphp
    <div x-show="activeTab === 'home'" class="space-y-5">
        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
            <div @click="switchTab('stats'); statsCat = 'most_runs'" class="p-5 rounded-2xl bg-gradient-to-br from-orange-500/15 via-amber-500/10 to-transparent border border-orange-500/30 cursor-pointer hover:border-orange-400 transition flex items-center justify-between gap-4">
                <div>
                    <div class="text-[11px] font-black uppercase text-orange-400">🧡 Orange Cap Leader</div>
                    <div class="text-lg font-black text-slate-900 dark:text-white mt-0.5">{{ $ovOrange['player_name'] ?? 'TBA' }}</div>
                    <div class="text-xs text-slate-500 dark:text-slate-400">{{ $ovOrange['team_name'] ?? 'View Batting Leaderboard →' }}</div>
                </div>
                <div class="text-right">
                    <div class="text-2xl font-black font-mono text-orange-400">{{ $ovOrange ? $ovOrange['runs'] : '—' }}</div>
                    <div class="text-[10px] font-bold text-slate-400 uppercase">Runs</div>
                </div>
            </div>
            <div @click="switchTab('stats'); statsCat = 'most_wickets'" class="p-5 rounded-2xl bg-gradient-to-br from-purple-500/15 via-fuchsia-500/10 to-transparent border border-purple-500/30 cursor-pointer hover:border-purple-400 transition flex items-center justify-between gap-4">
                <div>
                    <div class="text-[11px] font-black uppercase text-purple-400">💜 Purple Cap Leader</div>
                    <div class="text-lg font-black text-slate-900 dark:text-white mt-0.5">{{ $ovPurple['player_name'] ?? 'TBA' }}</div>
                    <div class="text-xs text-slate-500 dark:text-slate-400">{{ $ovPurple['team_name'] ?? 'View Bowling Leaderboard →' }}</div>
                </div>
                <div class="text-right">
                    <div class="text-2xl font-black font-mono text-purple-400">{{ $ovPurple ? $ovPurple['wickets'] : '—' }}</div>
                    <div class="text-[10px] font-bold text-slate-400 uppercase">Wickets</div>
                </div>
            </div>
        </div>

        <div class="grid grid-cols-1 lg:grid-cols-2 gap-4">
            <div class="rounded-2xl bg-white dark:bg-[#131b2e] border border-slate-200 dark:border-white/10 p-4 space-y-3">
                <div class="flex items-center justify-between">
                    <span class="text-xs font-black uppercase text-emerald-400">✅ Latest Results</span>
                    <button type="button" @click="switchTab('fixtures'); statusFilter = 'completed'" class="text-[11px] font-bold text-indigo-400 hover:underline cursor-pointer">All Results →</button>
                </div>
                @forelse($latestCompleted as $fx)
                    <div class="p-3 rounded-xl bg-slate-50 dark:bg-black/30 border border-slate-200 dark:border-white/5 text-xs space-y-1">
                        <div class="flex justify-between font-bold text-slate-900 dark:text-white">
                            <span>{{ $fx->team1_name }}</span>
                            <span class="font-mono">{{ $fx->team1_runs }}/{{ $fx->team1_wickets ?? 0 }} ({{ $fx->team1_overs }})</span>
                        </div>
                        <div class="flex justify-between font-bold text-slate-900 dark:text-white">
                            <span>{{ $fx->team2_name }}</span>
                            <span class="font-mono">{{ $fx->team2_runs }}/{{ $fx->team2_wickets ?? 0 }} ({{ $fx->team2_overs }})</span>
                        </div>
                        <div class="text-emerald-400 font-bold pt-1">{{ $fx->result_summary }}</div>
                    </div>
                @empty
                    <p class="text-xs text-slate-400">No completed matches yet.</p>
                @endforelse
            </div>

            <div class="rounded-2xl bg-white dark:bg-[#131b2e] border border-slate-200 dark:border-white/10 p-4 space-y-3">
                <div class="flex items-center justify-between">
                    <span class="text-xs font-black uppercase text-amber-400">⏰ Upcoming Fixtures</span>
                    <button type="button" @click="switchTab('fixtures'); statusFilter = 'scheduled'" class="text-[11px] font-bold text-indigo-400 hover:underline cursor-pointer">Full Schedule →</button>
                </div>
                @forelse($nextUpcoming as $fx)
                    <div class="p-3 rounded-xl bg-slate-50 dark:bg-black/30 border border-slate-200 dark:border-white/5 text-xs flex items-center justify-between gap-2">
                        <div>
                            <div class="font-black text-slate-900 dark:text-white">{{ $fx->team1_name }} vs {{ $fx->team2_name }}</div>
                            <div class="text-[11px] text-slate-400">{{ $fx->round_name }} • 📍 {{ $fx->venue ?: $tournament->venue }}</div>
                        </div>
                        <div class="text-right shrink-0">
                            <div class="font-bold text-amber-400">{{ $fx->scheduled_date->format('d M') }}</div>
                            <div class="text-[10px] text-slate-400">{{ $fx->scheduled_time }}</div>
                        </div>
                    </div>
                @empty
                    <p class="text-xs text-slate-400">All scheduled matches completed.</p>
                @endforelse
            </div>
        </div>
    </div>

    <!-- TAB 1: SCHEDULE & FIXTURES (Cricbuzz-Style Status + Team + Pool Filters) -->
    <div x-show="activeTab === 'fixtures'" class="space-y-4">
        @php
            $pools = $tournament->fixtures->pluck('pool_name')->filter()->unique()->values();
            $teamNames = collect($tournament->teams ?? [])->pluck('name')->filter()->values();
        @endphp
        <div class="flex flex-wrap items-center justify-between gap-3 p-3 rounded-2xl bg-white dark:bg-[#131b2e] border border-slate-200 dark:border-white/10 text-xs">
            <div class="flex flex-wrap items-center gap-1.5">
                <button type="button" @click="statusFilter = 'all'"
                        :class="statusFilter === 'all' ? 'bg-indigo-600 text-white font-black' : 'bg-slate-100 dark:bg-white/5 text-slate-700 dark:text-slate-300'"
                        class="px-3 py-1.5 rounded-lg cursor-pointer transition">All</button>
                <button type="button" @click="statusFilter = 'live'"
                        :class="statusFilter === 'live' ? 'bg-rose-600 text-white font-black' : 'bg-slate-100 dark:bg-white/5 text-slate-700 dark:text-slate-300'"
                        class="px-3 py-1.5 rounded-lg cursor-pointer transition">🔴 Live</button>
                <button type="button" @click="statusFilter = 'scheduled'"
                        :class="statusFilter === 'scheduled' ? 'bg-amber-500 text-slate-950 font-black' : 'bg-slate-100 dark:bg-white/5 text-slate-700 dark:text-slate-300'"
                        class="px-3 py-1.5 rounded-lg cursor-pointer transition">📅 Upcoming</button>
                <button type="button" @click="statusFilter = 'completed'"
                        :class="statusFilter === 'completed' ? 'bg-emerald-600 text-white font-black' : 'bg-slate-100 dark:bg-white/5 text-slate-700 dark:text-slate-300'"
                        class="px-3 py-1.5 rounded-lg cursor-pointer transition">✅ Results</button>
            </div>

            <div class="flex flex-wrap items-center gap-2">
                @if($pools->count() > 1)
                    <select x-model="poolFilter" class="rounded-lg bg-slate-100 dark:bg-slate-950 border border-slate-200 dark:border-white/10 px-3 py-1.5 text-xs font-bold text-slate-800 dark:text-white">
                        <option value="all">All Pools / Rounds</option>
                        @foreach($pools as $p)
                            <option value="{{ $p }}">{{ $p }}</option>
                        @endforeach
                    </select>
                @endif
                @if($teamNames->isNotEmpty())
                    <select x-model="teamFilter" class="rounded-lg bg-slate-100 dark:bg-slate-950 border border-slate-200 dark:border-white/10 px-3 py-1.5 text-xs font-bold text-slate-800 dark:text-white">
                        <option value="all">All Teams</option>
                        @foreach($teamNames as $tn)
                            <option value="{{ $tn }}">{{ $tn }}</option>
                        @endforeach
                    </select>
                @endif
            </div>
        </div>

        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
            @foreach($tournament->fixtures as $fx)
                <div x-show="(poolFilter === 'all' || poolFilter === @js($fx->pool_name)) && (statusFilter === 'all' || statusFilter === @js($fx->status)) && (teamFilter === 'all' || teamFilter === @js($fx->team1_name) || teamFilter === @js($fx->team2_name))"
                     class="rounded-2xl bg-white dark:bg-[#131b2e] border border-slate-200 dark:border-white/10 p-4 space-y-3 shadow-sm">
                    <div class="flex items-center justify-between gap-2 text-[11px]">
                        <div class="flex items-center gap-2 font-black">
                            <span class="px-2 py-0.5 rounded bg-indigo-500/15 text-indigo-400">Match #{{ $fx->match_number }}</span>
                            <span class="text-amber-500">{{ $fx->round_name }}</span>
                        </div>
                        <span class="px-2 py-0.5 rounded text-[10px] font-bold uppercase {{ $fx->status === 'live' ? 'bg-rose-500/20 text-rose-500' : ($fx->status === 'completed' ? 'bg-emerald-500/20 text-emerald-500' : 'bg-slate-100 dark:bg-white/10 text-slate-500 dark:text-slate-300') }}">
                            {{ $fx->status }}
                        </span>
                    </div>

                    <div class="flex items-center justify-between gap-3 py-1">
                        <div class="flex-1 min-w-0">
                            <div class="font-black text-sm text-slate-900 dark:text-white truncate">{{ $fx->team1_name }}</div>
                            @if($fx->team1_runs !== null)
                                <div class="text-xs font-mono text-indigo-400">{{ $fx->team1_runs }}/{{ $fx->team1_wickets ?? 0 }} ({{ $fx->team1_overs ?: $tournament->overs }} ov)</div>
                            @endif
                        </div>
                        <span class="text-[11px] font-black text-slate-400 px-2">VS</span>
                        <div class="flex-1 min-w-0 text-right">
                            <div class="font-black text-sm text-slate-900 dark:text-white truncate">{{ $fx->team2_name }}</div>
                            @if($fx->team2_runs !== null)
                                <div class="text-xs font-mono text-indigo-400">{{ $fx->team2_runs }}/{{ $fx->team2_wickets ?? 0 }} ({{ $fx->team2_overs ?: $tournament->overs }} ov)</div>
                            @endif
                        </div>
                    </div>

                    <div class="flex flex-wrap items-center justify-between gap-2 text-[11px] text-slate-500 dark:text-slate-400 pt-2 border-t border-slate-100 dark:border-white/5">
                        <span>📅 {{ $fx->scheduled_date->format('d M Y') }} • ⏰ <strong class="text-slate-800 dark:text-slate-200">{{ $fx->scheduled_time }}</strong></span>
                        <span>📍 {{ $fx->venue ?: ($tournament->venue ?: 'Main Ground') }}</span>
                    </div>

                    @if($fx->result_summary || $fx->man_of_the_match)
                        <div class="p-2.5 rounded-xl bg-emerald-500/10 border border-emerald-500/20 text-xs space-y-1">
                            @if($fx->result_summary)
                                <div class="font-bold text-emerald-400">🏆 {{ $fx->result_summary }}</div>
                            @endif
                            @if($fx->man_of_the_match)
                                <div class="text-amber-400 font-bold text-[11px]">⭐ Man of the Match: {{ $fx->man_of_the_match }}</div>
                            @endif
                        </div>
                    @endif

                    <div class="flex flex-wrap items-center gap-2 pt-1">
                        @if($fx->cricket_match_id)
                            <a href="{{ route('matches.show', $fx->cricket_match_id) }}"
                               class="px-3 py-1.5 rounded-xl bg-emerald-600 hover:bg-emerald-500 text-white text-xs font-bold transition">
                                🏏 Open Live Scorecard →
                            </a>
                        @elseif($isOrganizer)
                            <form method="POST" action="{{ route('tournaments.fixtures.start-match', [$tournament, $fx]) }}">
                                @csrf
                                <button type="submit" class="px-3 py-1.5 rounded-xl bg-red-600 hover:bg-red-500 text-white text-xs font-bold transition cursor-pointer">
                                    🏏 Start Live Scoring
                                </button>
                            </form>
                        @endif

                        @if($isOrganizer)
                            <button type="button" @click="editingFixtureId = (editingFixtureId === {{ $fx->id }} ? null : {{ $fx->id }})"
                                    class="px-3 py-1.5 rounded-xl bg-slate-100 hover:bg-slate-200 dark:bg-white/10 dark:hover:bg-white/20 text-slate-700 dark:text-slate-200 text-xs font-bold transition cursor-pointer">
                                ✏️ Update Result / MOTM
                            </button>
                        @endif
                    </div>

                    @if($isOrganizer)
                        <form x-show="editingFixtureId === {{ $fx->id }}" x-cloak method="POST" action="{{ route('tournaments.fixtures.result', [$tournament, $fx]) }}"
                              class="p-3 rounded-xl bg-slate-50 dark:bg-slate-950 border border-slate-200 dark:border-white/10 space-y-2.5 text-xs">
                            @csrf
                            <div class="grid grid-cols-2 sm:grid-cols-3 gap-2">
                                <select name="status" class="rounded-lg bg-white dark:bg-slate-900 border border-white/10 px-2 py-1.5">
                                    <option value="scheduled" {{ $fx->status === 'scheduled' ? 'selected' : '' }}>Scheduled</option>
                                    <option value="live" {{ $fx->status === 'live' ? 'selected' : '' }}>Live</option>
                                    <option value="completed" {{ $fx->status === 'completed' ? 'selected' : '' }}>Completed</option>
                                </select>
                                <select name="winner_name" class="rounded-lg bg-white dark:bg-slate-900 border border-white/10 px-2 py-1.5">
                                    <option value="">-- Winner --</option>
                                    <option value="{{ $fx->team1_name }}" {{ $fx->winner_name === $fx->team1_name ? 'selected' : '' }}>{{ $fx->team1_name }}</option>
                                    <option value="{{ $fx->team2_name }}" {{ $fx->winner_name === $fx->team2_name ? 'selected' : '' }}>{{ $fx->team2_name }}</option>
                                    <option value="Tie / No Result" {{ $fx->winner_name === 'Tie / No Result' ? 'selected' : '' }}>Tie / No Result</option>
                                </select>
                                <input type="text" name="man_of_the_match" value="{{ $fx->man_of_the_match }}" placeholder="Man of the Match"
                                       class="col-span-2 sm:col-span-1 rounded-lg bg-white dark:bg-slate-900 border border-white/10 px-2 py-1.5">
                            </div>
                            <div class="grid grid-cols-3 gap-2">
                                <input type="number" name="team1_runs" value="{{ $fx->team1_runs }}" placeholder="{{ $fx->team1_name }} Runs" class="rounded-lg bg-white dark:bg-slate-900 border border-white/10 px-2 py-1.5">
                                <input type="number" name="team1_wickets" value="{{ $fx->team1_wickets }}" placeholder="Wkts" class="rounded-lg bg-white dark:bg-slate-900 border border-white/10 px-2 py-1.5">
                                <input type="text" name="team1_overs" value="{{ $fx->team1_overs }}" placeholder="Overs" class="rounded-lg bg-white dark:bg-slate-900 border border-white/10 px-2 py-1.5">
                                <input type="number" name="team2_runs" value="{{ $fx->team2_runs }}" placeholder="{{ $fx->team2_name }} Runs" class="rounded-lg bg-white dark:bg-slate-900 border border-white/10 px-2 py-1.5">
                                <input type="number" name="team2_wickets" value="{{ $fx->team2_wickets }}" placeholder="Wkts" class="rounded-lg bg-white dark:bg-slate-900 border border-white/10 px-2 py-1.5">
                                <input type="text" name="team2_overs" value="{{ $fx->team2_overs }}" placeholder="Overs" class="rounded-lg bg-white dark:bg-slate-900 border border-white/10 px-2 py-1.5">
                            </div>
                            <input type="text" name="result_summary" value="{{ $fx->result_summary }}" placeholder="Result summary (e.g. Mumbai won by 14 runs)"
                                   class="w-full rounded-lg bg-white dark:bg-slate-900 border border-white/10 px-2 py-1.5">
                            <button type="submit" class="px-4 py-1.5 rounded-lg bg-emerald-600 text-white font-bold cursor-pointer">Save Result</button>
                        </form>
                    @endif
                </div>
            @endforeach
        </div>
    </div>

    <!-- TAB 2: POINTS TABLE -->
    <div x-show="activeTab === 'table'" class="space-y-6">
        @foreach($standings as $poolName => $rows)
            <div class="rounded-2xl bg-white dark:bg-[#131b2e] border border-slate-200 dark:border-white/10 overflow-hidden shadow-sm">
                <div class="px-5 py-3.5 border-b border-slate-200 dark:border-white/10 font-black text-sm text-slate-900 dark:text-white flex items-center justify-between">
                    <span>📊 {{ $poolName }}</span>
                    <span class="text-[11px] font-bold text-slate-400">Win = 2 pts • Tie/NR = 1 pt</span>
                </div>
                <div class="overflow-x-auto">
                    <table class="w-full text-left text-xs">
                        <thead class="bg-slate-50 dark:bg-white/5 text-slate-500 dark:text-slate-400 uppercase text-[10px]">
                            <tr>
                                <th class="px-4 py-3">#</th>
                                <th class="px-4 py-3">Team</th>
                                <th class="px-3 py-3 text-center">P</th>
                                <th class="px-3 py-3 text-center">W</th>
                                <th class="px-3 py-3 text-center">L</th>
                                <th class="px-3 py-3 text-center">T/NR</th>
                                <th class="px-3 py-3 text-center">NRR</th>
                                <th class="px-4 py-3 text-right">Pts</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100 dark:divide-white/5">
                            @foreach($rows as $idx => $r)
                                <tr class="{{ $idx < 2 ? 'bg-emerald-500/[0.04]' : '' }}">
                                    <td class="px-4 py-3 font-bold text-slate-400">{{ $idx + 1 }}</td>
                                    <td class="px-4 py-3 font-black text-slate-900 dark:text-white">{{ $r['team'] }}</td>
                                    <td class="px-3 py-3 text-center">{{ $r['played'] }}</td>
                                    <td class="px-3 py-3 text-center text-emerald-500 font-bold">{{ $r['won'] }}</td>
                                    <td class="px-3 py-3 text-center text-rose-400">{{ $r['lost'] }}</td>
                                    <td class="px-3 py-3 text-center">{{ $r['tied'] }}</td>
                                    <td class="px-3 py-3 text-center font-mono">{{ $r['nrr'] >= 0 ? '+' : '' }}{{ number_format($r['nrr'], 3) }}</td>
                                    <td class="px-4 py-3 text-right font-black text-amber-500">{{ $r['points'] }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        @endforeach
    </div>

    <!-- TAB: CRICBUZZ-STYLE TOURNAMENT STATS & LEADERBOARDS -->
    @php
        $ts = $playerStats ?? ['most_runs' => [], 'most_wickets' => [], 'best_average' => [], 'best_strike_rate' => [], 'best_economy' => [], 'most_sixes' => []];
        $topRunsLeader = $ts['most_runs'][0] ?? null;
        $topWktsLeader = $ts['most_wickets'][0] ?? null;
        $topAvgLeader = $ts['best_average'][0] ?? null;
        $topSrLeader = $ts['best_strike_rate'][0] ?? null;
    @endphp
    <div x-show="activeTab === 'stats'" class="space-y-5">
        <!-- Top 4 Tournament Cap & Leader Cards -->
        <div class="grid grid-cols-2 lg:grid-cols-4 gap-3">
            <div @click="statsCat = 'most_runs'" class="p-4 rounded-2xl bg-gradient-to-br from-orange-500/15 via-amber-500/10 to-transparent border border-orange-500/30 cursor-pointer hover:border-orange-400 transition">
                <div class="text-[10px] font-black uppercase tracking-wider text-orange-400">🧡 Orange Cap • Most Runs</div>
                <div class="font-black text-base text-slate-900 dark:text-white mt-1 truncate">{{ $topRunsLeader['player_name'] ?? 'TBA' }}</div>
                <div class="text-[11px] text-slate-500 dark:text-slate-400 truncate">{{ $topRunsLeader['team_name'] ?? 'Yet to bat' }}</div>
                <div class="text-xl font-black font-mono text-orange-400 mt-1">{{ $topRunsLeader ? $topRunsLeader['runs'] . ' Runs' : '—' }}</div>
            </div>

            <div @click="statsCat = 'most_wickets'" class="p-4 rounded-2xl bg-gradient-to-br from-purple-500/15 via-fuchsia-500/10 to-transparent border border-purple-500/30 cursor-pointer hover:border-purple-400 transition">
                <div class="text-[10px] font-black uppercase tracking-wider text-purple-400">💜 Purple Cap • Most Wickets</div>
                <div class="font-black text-base text-slate-900 dark:text-white mt-1 truncate">{{ $topWktsLeader['player_name'] ?? 'TBA' }}</div>
                <div class="text-[11px] text-slate-500 dark:text-slate-400 truncate">{{ $topWktsLeader['team_name'] ?? 'Yet to bowl' }}</div>
                <div class="text-xl font-black font-mono text-purple-400 mt-1">{{ $topWktsLeader ? $topWktsLeader['wickets'] . ' Wkts' : '—' }}</div>
            </div>

            <div @click="statsCat = 'best_average'" class="p-4 rounded-2xl bg-gradient-to-br from-emerald-500/15 via-teal-500/10 to-transparent border border-emerald-500/30 cursor-pointer hover:border-emerald-400 transition">
                <div class="text-[10px] font-black uppercase tracking-wider text-emerald-400">🎯 Best Batting Avg</div>
                <div class="font-black text-base text-slate-900 dark:text-white mt-1 truncate">{{ $topAvgLeader['player_name'] ?? 'TBA' }}</div>
                <div class="text-[11px] text-slate-500 dark:text-slate-400 truncate">{{ $topAvgLeader['team_name'] ?? '—' }}</div>
                <div class="text-xl font-black font-mono text-emerald-400 mt-1">{{ $topAvgLeader ? number_format($topAvgLeader['batting_avg'], 2) : '—' }}</div>
            </div>

            <div @click="statsCat = 'best_strike_rate'" class="p-4 rounded-2xl bg-gradient-to-br from-sky-500/15 via-indigo-500/10 to-transparent border border-sky-500/30 cursor-pointer hover:border-sky-400 transition">
                <div class="text-[10px] font-black uppercase tracking-wider text-sky-400">⚡ Highest Strike Rate</div>
                <div class="font-black text-base text-slate-900 dark:text-white mt-1 truncate">{{ $topSrLeader['player_name'] ?? 'TBA' }}</div>
                <div class="text-[11px] text-slate-500 dark:text-slate-400 truncate">{{ $topSrLeader['team_name'] ?? '—' }}</div>
                <div class="text-xl font-black font-mono text-sky-400 mt-1">{{ $topSrLeader ? number_format($topSrLeader['strike_rate'], 1) : '—' }}</div>
            </div>
        </div>

        <!-- Cricbuzz Leaderboard Category Switcher -->
        <div class="flex flex-wrap items-center gap-2 text-xs">
            <button type="button" @click="statsCat = 'most_runs'"
                    :class="statsCat === 'most_runs' ? 'bg-orange-500 text-slate-950 font-black' : 'bg-white dark:bg-white/5 text-slate-700 dark:text-slate-300 border border-slate-200 dark:border-white/10'"
                    class="px-3.5 py-1.5 rounded-xl font-bold cursor-pointer transition">🏏 Most Runs</button>
            <button type="button" @click="statsCat = 'most_wickets'"
                    :class="statsCat === 'most_wickets' ? 'bg-purple-500 text-white font-black' : 'bg-white dark:bg-white/5 text-slate-700 dark:text-slate-300 border border-slate-200 dark:border-white/10'"
                    class="px-3.5 py-1.5 rounded-xl font-bold cursor-pointer transition">🎯 Most Wickets</button>
            <button type="button" @click="statsCat = 'best_average'"
                    :class="statsCat === 'best_average' ? 'bg-emerald-500 text-slate-950 font-black' : 'bg-white dark:bg-white/5 text-slate-700 dark:text-slate-300 border border-slate-200 dark:border-white/10'"
                    class="px-3.5 py-1.5 rounded-xl font-bold cursor-pointer transition">📊 Batting Average</button>
            <button type="button" @click="statsCat = 'best_strike_rate'"
                    :class="statsCat === 'best_strike_rate' ? 'bg-sky-500 text-slate-950 font-black' : 'bg-white dark:bg-white/5 text-slate-700 dark:text-slate-300 border border-slate-200 dark:border-white/10'"
                    class="px-3.5 py-1.5 rounded-xl font-bold cursor-pointer transition">⚡ Strike Rate</button>
            <button type="button" @click="statsCat = 'best_economy'"
                    :class="statsCat === 'best_economy' ? 'bg-amber-500 text-slate-950 font-black' : 'bg-white dark:bg-white/5 text-slate-700 dark:text-slate-300 border border-slate-200 dark:border-white/10'"
                    class="px-3.5 py-1.5 rounded-xl font-bold cursor-pointer transition">🛡️ Best Economy</button>
            <button type="button" @click="statsCat = 'most_sixes'"
                    :class="statsCat === 'most_sixes' ? 'bg-rose-500 text-white font-black' : 'bg-white dark:bg-white/5 text-slate-700 dark:text-slate-300 border border-slate-200 dark:border-white/10'"
                    class="px-3.5 py-1.5 rounded-xl font-bold cursor-pointer transition">💥 Most 6s & 4s</button>
        </div>

        <!-- Leaderboard Tables -->
        <!-- 1. Most Runs -->
        <div x-show="statsCat === 'most_runs'" class="rounded-2xl bg-white dark:bg-[#131b2e] border border-slate-200 dark:border-white/10 overflow-hidden shadow-sm">
            <div class="px-5 py-3 bg-slate-50 dark:bg-white/5 border-b border-slate-200 dark:border-white/10 flex items-center justify-between">
                <span class="font-black text-sm text-slate-900 dark:text-white">🧡 Most Runs (Batting Leaderboard)</span>
                <span class="text-[11px] font-bold text-slate-400">Sorted by Runs</span>
            </div>
            <div class="overflow-x-auto">
                <table class="w-full text-xs text-left">
                    <thead class="text-[10px] uppercase text-slate-400 border-b border-slate-200 dark:border-white/10">
                        <tr>
                            <th class="px-4 py-2.5">#</th>
                            <th class="px-3 py-2.5">Batter</th>
                            <th class="px-3 py-2.5 text-center">M</th>
                            <th class="px-3 py-2.5 text-center">Inns</th>
                            <th class="px-3 py-2.5 text-right text-orange-400 font-black">Runs</th>
                            <th class="px-3 py-2.5 text-center">HS</th>
                            <th class="px-3 py-2.5 text-right">Avg</th>
                            <th class="px-3 py-2.5 text-right">SR</th>
                            <th class="px-4 py-2.5 text-right">4s / 6s</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 dark:divide-white/5">
                        @forelse($ts['most_runs'] as $idx => $row)
                            <tr class="hover:bg-slate-50 dark:hover:bg-white/5">
                                <td class="px-4 py-3 font-black {{ $idx === 0 ? 'text-orange-400' : 'text-slate-400' }}">{{ $idx + 1 }}</td>
                                <td class="px-3 py-3">
                                    <div class="font-bold text-slate-900 dark:text-white">{{ $row['player_name'] }}</div>
                                    <div class="text-[10px] text-slate-400">{{ $row['team_name'] }}</div>
                                </td>
                                <td class="px-3 py-3 text-center">{{ $row['matches'] }}</td>
                                <td class="px-3 py-3 text-center">{{ $row['innings'] }}</td>
                                <td class="px-3 py-3 text-right font-black font-mono text-orange-400">{{ $row['runs'] }}</td>
                                <td class="px-3 py-3 text-center font-mono">{{ $row['highest_str'] }}</td>
                                <td class="px-3 py-3 text-right font-mono">{{ number_format($row['batting_avg'], 2) }}</td>
                                <td class="px-3 py-3 text-right font-mono">{{ number_format($row['strike_rate'], 1) }}</td>
                                <td class="px-4 py-3 text-right font-mono">{{ $row['fours'] }} / {{ $row['sixes'] }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="9" class="px-4 py-8 text-center text-slate-400">No batting stats recorded yet. Launch a fixture match in Live Scorer to populate tournament leaderboards!</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        <!-- 2. Most Wickets -->
        <div x-show="statsCat === 'most_wickets'" class="rounded-2xl bg-white dark:bg-[#131b2e] border border-slate-200 dark:border-white/10 overflow-hidden shadow-sm">
            <div class="px-5 py-3 bg-slate-50 dark:bg-white/5 border-b border-slate-200 dark:border-white/10 flex items-center justify-between">
                <span class="font-black text-sm text-slate-900 dark:text-white">💜 Most Wickets (Bowling Leaderboard)</span>
                <span class="text-[11px] font-bold text-slate-400">Sorted by Wickets</span>
            </div>
            <div class="overflow-x-auto">
                <table class="w-full text-xs text-left">
                    <thead class="text-[10px] uppercase text-slate-400 border-b border-slate-200 dark:border-white/10">
                        <tr>
                            <th class="px-4 py-2.5">#</th>
                            <th class="px-3 py-2.5">Bowler</th>
                            <th class="px-3 py-2.5 text-center">M</th>
                            <th class="px-3 py-2.5 text-center">Ov</th>
                            <th class="px-3 py-2.5 text-right text-purple-400 font-black">Wkts</th>
                            <th class="px-3 py-2.5 text-right">Runs</th>
                            <th class="px-3 py-2.5 text-right">Econ</th>
                            <th class="px-3 py-2.5 text-right">Avg</th>
                            <th class="px-4 py-2.5 text-right">Best</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 dark:divide-white/5">
                        @forelse($ts['most_wickets'] as $idx => $row)
                            <tr class="hover:bg-slate-50 dark:hover:bg-white/5">
                                <td class="px-4 py-3 font-black {{ $idx === 0 ? 'text-purple-400' : 'text-slate-400' }}">{{ $idx + 1 }}</td>
                                <td class="px-3 py-3">
                                    <div class="font-bold text-slate-900 dark:text-white">{{ $row['player_name'] }}</div>
                                    <div class="text-[10px] text-slate-400">{{ $row['team_name'] }}</div>
                                </td>
                                <td class="px-3 py-3 text-center">{{ $row['matches'] }}</td>
                                <td class="px-3 py-3 text-center font-mono">{{ $row['overs_bowled'] }}</td>
                                <td class="px-3 py-3 text-right font-black font-mono text-purple-400">{{ $row['wickets'] }}</td>
                                <td class="px-3 py-3 text-right font-mono">{{ $row['runs_conceded'] }}</td>
                                <td class="px-3 py-3 text-right font-mono">{{ number_format($row['economy'], 2) }}</td>
                                <td class="px-3 py-3 text-right font-mono">{{ $row['wickets'] > 0 ? number_format($row['bowling_avg'], 2) : '—' }}</td>
                                <td class="px-4 py-3 text-right font-mono">{{ $row['best_bowling'] }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="9" class="px-4 py-8 text-center text-slate-400">No bowling stats recorded yet.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        <!-- 3. Best Batting Average -->
        <div x-show="statsCat === 'best_average'" class="rounded-2xl bg-white dark:bg-[#131b2e] border border-slate-200 dark:border-white/10 overflow-hidden shadow-sm">
            <div class="px-5 py-3 bg-slate-50 dark:bg-white/5 border-b border-slate-200 dark:border-white/10 flex items-center justify-between">
                <span class="font-black text-sm text-slate-900 dark:text-white">🎯 Highest Batting Average</span>
                <span class="text-[11px] font-bold text-slate-400">Sorted by Average</span>
            </div>
            <div class="overflow-x-auto">
                <table class="w-full text-xs text-left">
                    <thead class="text-[10px] uppercase text-slate-400 border-b border-slate-200 dark:border-white/10">
                        <tr>
                            <th class="px-4 py-2.5">#</th>
                            <th class="px-3 py-2.5">Batter</th>
                            <th class="px-3 py-2.5 text-center">Inns</th>
                            <th class="px-3 py-2.5 text-center">NO</th>
                            <th class="px-3 py-2.5 text-right">Runs</th>
                            <th class="px-3 py-2.5 text-right text-emerald-400 font-black">Avg</th>
                            <th class="px-4 py-2.5 text-right">SR</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 dark:divide-white/5">
                        @forelse($ts['best_average'] as $idx => $row)
                            <tr class="hover:bg-slate-50 dark:hover:bg-white/5">
                                <td class="px-4 py-3 font-black {{ $idx === 0 ? 'text-emerald-400' : 'text-slate-400' }}">{{ $idx + 1 }}</td>
                                <td class="px-3 py-3">
                                    <div class="font-bold text-slate-900 dark:text-white">{{ $row['player_name'] }}</div>
                                    <div class="text-[10px] text-slate-400">{{ $row['team_name'] }}</div>
                                </td>
                                <td class="px-3 py-3 text-center">{{ $row['innings'] }}</td>
                                <td class="px-3 py-3 text-center">{{ $row['not_outs'] }}</td>
                                <td class="px-3 py-3 text-right font-mono">{{ $row['runs'] }}</td>
                                <td class="px-3 py-3 text-right font-black font-mono text-emerald-400">{{ number_format($row['batting_avg'], 2) }}</td>
                                <td class="px-4 py-3 text-right font-mono">{{ number_format($row['strike_rate'], 1) }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="7" class="px-4 py-8 text-center text-slate-400">No batting average stats recorded yet.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        <!-- 4. Best Strike Rate -->
        <div x-show="statsCat === 'best_strike_rate'" class="rounded-2xl bg-white dark:bg-[#131b2e] border border-slate-200 dark:border-white/10 overflow-hidden shadow-sm">
            <div class="px-5 py-3 bg-slate-50 dark:bg-white/5 border-b border-slate-200 dark:border-white/10 flex items-center justify-between">
                <span class="font-black text-sm text-slate-900 dark:text-white">⚡ Highest Strike Rate</span>
                <span class="text-[11px] font-bold text-slate-400">Sorted by Strike Rate</span>
            </div>
            <div class="overflow-x-auto">
                <table class="w-full text-xs text-left">
                    <thead class="text-[10px] uppercase text-slate-400 border-b border-slate-200 dark:border-white/10">
                        <tr>
                            <th class="px-4 py-2.5">#</th>
                            <th class="px-3 py-2.5">Batter</th>
                            <th class="px-3 py-2.5 text-center">Inns</th>
                            <th class="px-3 py-2.5 text-right">Runs</th>
                            <th class="px-3 py-2.5 text-right">Balls</th>
                            <th class="px-3 py-2.5 text-right text-sky-400 font-black">SR</th>
                            <th class="px-4 py-2.5 text-right">4s / 6s</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 dark:divide-white/5">
                        @forelse($ts['best_strike_rate'] as $idx => $row)
                            <tr class="hover:bg-slate-50 dark:hover:bg-white/5">
                                <td class="px-4 py-3 font-black {{ $idx === 0 ? 'text-sky-400' : 'text-slate-400' }}">{{ $idx + 1 }}</td>
                                <td class="px-3 py-3">
                                    <div class="font-bold text-slate-900 dark:text-white">{{ $row['player_name'] }}</div>
                                    <div class="text-[10px] text-slate-400">{{ $row['team_name'] }}</div>
                                </td>
                                <td class="px-3 py-3 text-center">{{ $row['innings'] }}</td>
                                <td class="px-3 py-3 text-right font-mono">{{ $row['runs'] }}</td>
                                <td class="px-3 py-3 text-right font-mono">{{ $row['balls'] }}</td>
                                <td class="px-3 py-3 text-right font-black font-mono text-sky-400">{{ number_format($row['strike_rate'], 2) }}</td>
                                <td class="px-4 py-3 text-right font-mono">{{ $row['fours'] }} / {{ $row['sixes'] }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="7" class="px-4 py-8 text-center text-slate-400">No strike rate stats recorded yet.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        <!-- 5. Best Economy -->
        <div x-show="statsCat === 'best_economy'" class="rounded-2xl bg-white dark:bg-[#131b2e] border border-slate-200 dark:border-white/10 overflow-hidden shadow-sm">
            <div class="px-5 py-3 bg-slate-50 dark:bg-white/5 border-b border-slate-200 dark:border-white/10 flex items-center justify-between">
                <span class="font-black text-sm text-slate-900 dark:text-white">🛡️ Best Bowling Economy</span>
                <span class="text-[11px] font-bold text-slate-400">Sorted by Economy</span>
            </div>
            <div class="overflow-x-auto">
                <table class="w-full text-xs text-left">
                    <thead class="text-[10px] uppercase text-slate-400 border-b border-slate-200 dark:border-white/10">
                        <tr>
                            <th class="px-4 py-2.5">#</th>
                            <th class="px-3 py-2.5">Bowler</th>
                            <th class="px-3 py-2.5 text-center">Ov</th>
                            <th class="px-3 py-2.5 text-center">Mdns</th>
                            <th class="px-3 py-2.5 text-right">Runs</th>
                            <th class="px-3 py-2.5 text-right">Wkts</th>
                            <th class="px-4 py-2.5 text-right text-amber-400 font-black">Econ</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 dark:divide-white/5">
                        @forelse($ts['best_economy'] as $idx => $row)
                            <tr class="hover:bg-slate-50 dark:hover:bg-white/5">
                                <td class="px-4 py-3 font-black {{ $idx === 0 ? 'text-amber-400' : 'text-slate-400' }}">{{ $idx + 1 }}</td>
                                <td class="px-3 py-3">
                                    <div class="font-bold text-slate-900 dark:text-white">{{ $row['player_name'] }}</div>
                                    <div class="text-[10px] text-slate-400">{{ $row['team_name'] }}</div>
                                </td>
                                <td class="px-3 py-3 text-center font-mono">{{ $row['overs_bowled'] }}</td>
                                <td class="px-3 py-3 text-center">{{ $row['maidens'] }}</td>
                                <td class="px-3 py-3 text-right font-mono">{{ $row['runs_conceded'] }}</td>
                                <td class="px-3 py-3 text-right font-mono">{{ $row['wickets'] }}</td>
                                <td class="px-4 py-3 text-right font-black font-mono text-amber-400">{{ number_format($row['economy'], 2) }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="7" class="px-4 py-8 text-center text-slate-400">No bowling economy stats recorded yet.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        <!-- 6. Most Sixes & 4s -->
        <div x-show="statsCat === 'most_sixes'" class="rounded-2xl bg-white dark:bg-[#131b2e] border border-slate-200 dark:border-white/10 overflow-hidden shadow-sm">
            <div class="px-5 py-3 bg-slate-50 dark:bg-white/5 border-b border-slate-200 dark:border-white/10 flex items-center justify-between">
                <span class="font-black text-sm text-slate-900 dark:text-white">💥 Most Sixes & Boundaries</span>
                <span class="text-[11px] font-bold text-slate-400">Sorted by Sixes</span>
            </div>
            <div class="overflow-x-auto">
                <table class="w-full text-xs text-left">
                    <thead class="text-[10px] uppercase text-slate-400 border-b border-slate-200 dark:border-white/10">
                        <tr>
                            <th class="px-4 py-2.5">#</th>
                            <th class="px-3 py-2.5">Batter</th>
                            <th class="px-3 py-2.5 text-center">Inns</th>
                            <th class="px-3 py-2.5 text-right text-rose-400 font-black">6s</th>
                            <th class="px-3 py-2.5 text-right">4s</th>
                            <th class="px-3 py-2.5 text-right">Runs</th>
                            <th class="px-4 py-2.5 text-right">SR</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 dark:divide-white/5">
                        @forelse($ts['most_sixes'] as $idx => $row)
                            <tr class="hover:bg-slate-50 dark:hover:bg-white/5">
                                <td class="px-4 py-3 font-black {{ $idx === 0 ? 'text-rose-400' : 'text-slate-400' }}">{{ $idx + 1 }}</td>
                                <td class="px-3 py-3">
                                    <div class="font-bold text-slate-900 dark:text-white">{{ $row['player_name'] }}</div>
                                    <div class="text-[10px] text-slate-400">{{ $row['team_name'] }}</div>
                                </td>
                                <td class="px-3 py-3 text-center">{{ $row['innings'] }}</td>
                                <td class="px-3 py-3 text-right font-black font-mono text-rose-400">{{ $row['sixes'] }}</td>
                                <td class="px-3 py-3 text-right font-mono">{{ $row['fours'] }}</td>
                                <td class="px-3 py-3 text-right font-mono">{{ $row['runs'] }}</td>
                                <td class="px-4 py-3 text-right font-mono">{{ number_format($row['strike_rate'], 1) }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="7" class="px-4 py-8 text-center text-slate-400">No boundary stats recorded yet.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <!-- TAB 3: CRICBUZZ-STYLE SQUADS & PLAYER ROSTERS -->
    <div x-show="activeTab === 'squads'" class="space-y-4">
        <div class="flex flex-wrap items-center gap-2">
            @foreach($squadList as $sq)
                <button type="button" @click="selectedSquadTeam = @js($sq['team'])"
                        :class="selectedSquadTeam === @js($sq['team']) ? 'bg-sky-600 text-white font-black shadow' : 'bg-white dark:bg-[#131b2e] text-slate-700 dark:text-slate-300 border border-slate-200 dark:border-white/10'"
                        class="px-3.5 py-2 rounded-xl text-xs font-bold flex items-center gap-2 cursor-pointer transition">
                    <span class="px-1.5 py-0.5 rounded bg-black/20 text-[10px] font-mono">{{ $sq['short'] }}</span>
                    <span>{{ $sq['team'] }}</span>
                    <span class="text-[10px] opacity-75">({{ count($sq['players']) }})</span>
                </button>
            @endforeach
        </div>

        @foreach($squadList as $sq)
            <div x-show="selectedSquadTeam === @js($sq['team'])" class="rounded-2xl bg-white dark:bg-[#131b2e] border border-slate-200 dark:border-white/10 p-5 space-y-4 shadow-sm">
                <div class="flex items-center justify-between border-b border-slate-200 dark:border-white/10 pb-3">
                    <div>
                        <h3 class="text-base font-black text-slate-900 dark:text-white">{{ $sq['team'] }} Squad</h3>
                        <span class="text-[11px] font-bold text-amber-500 uppercase">{{ $sq['pool'] }}</span>
                    </div>
                    <span class="px-2.5 py-1 rounded-lg bg-sky-500/15 text-sky-400 text-xs font-black">{{ count($sq['players']) }} Players</span>
                </div>

                @if(!empty($sq['players']))
                    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-3">
                        @foreach($sq['players'] as $pl)
                            <div class="p-3.5 rounded-xl bg-slate-50 dark:bg-black/30 border border-slate-200 dark:border-white/10 flex items-center justify-between gap-3">
                                <div class="min-w-0">
                                    <div class="font-black text-xs sm:text-sm text-slate-900 dark:text-white truncate flex items-center gap-1.5">
                                        @if(!empty($pl['user_id']))
                                            <a href="{{ route('profile.user', $pl['user_id']) }}" class="hover:text-sky-400 transition truncate">{{ $pl['player_name'] }}</a>
                                        @else
                                            <span class="truncate">{{ $pl['player_name'] }}</span>
                                        @endif
                                        @if($pl['is_captain'])<span class="px-1 py-0.2 rounded bg-rose-600 text-white text-[9px]">C</span>@endif
                                        @if($pl['is_wicketkeeper'])<span class="px-1 py-0.2 rounded bg-amber-600 text-white text-[9px]">WK</span>@endif
                                    </div>
                                    <div class="text-[11px] text-slate-400">{{ $pl['player_role'] }} • {{ $pl['matches'] }} M</div>
                                </div>
                                <div class="text-right font-mono text-[11px] shrink-0">
                                    <div class="text-orange-400 font-black">{{ $pl['runs'] }} R</div>
                                    <div class="text-purple-400 font-bold">{{ $pl['wickets'] }} W</div>
                                </div>
                            </div>
                        @endforeach
                    </div>
                @else
                    <div class="py-8 text-center text-xs text-slate-400">
                        No players recorded for {{ $sq['team'] }} yet. Launch a fixture match in Live Scorer and add squad players to populate rosters automatically.
                    </div>
                @endif
            </div>
        @endforeach
    </div>

    <!-- TAB: VENUES -->
    <div x-show="activeTab === 'venues'" class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-4">
        @forelse($venueList as $vn)
            <div class="p-5 rounded-2xl bg-white dark:bg-[#131b2e] border border-slate-200 dark:border-white/10 space-y-2 shadow-sm">
                <div class="text-xs font-black uppercase text-emerald-600 dark:text-emerald-400">🏟️ Tournament Ground</div>
                <h3 class="text-base font-black text-slate-900 dark:text-white">{{ $vn['name'] }}</h3>
                <div class="flex items-center gap-3 text-xs text-slate-600 dark:text-slate-400 pt-1">
                    <span><b class="text-slate-900 dark:text-white">{{ $vn['total_matches'] }}</b> Total Matches</span>
                    <span>•</span>
                    <span><b class="text-emerald-600 dark:text-emerald-400">{{ $vn['completed_matches'] }}</b> Completed</span>
                    <span>•</span>
                    <span><b class="text-amber-600 dark:text-amber-400">{{ $vn['upcoming_matches'] }}</b> Upcoming</span>
                </div>
            </div>
        @empty
            <div class="col-span-full p-8 text-center text-xs text-slate-500 dark:text-slate-400">No venues configured yet.</div>
        @endforelse
    </div>

    <!-- TAB 4: PRIZES, AWARDS & MOTM -->
    <div x-show="activeTab === 'awards'" class="space-y-4">
        @if($isOrganizer)
            <form method="POST" action="{{ route('tournaments.awards.update', $tournament) }}" class="rounded-2xl bg-white dark:bg-[#131b2e] border border-slate-200 dark:border-white/10 p-5 space-y-3">
                @csrf
                <h3 class="text-sm font-black text-slate-900 dark:text-white">🏆 Manage Tournament Awards & Winners</h3>
                <div class="space-y-2">
                    @foreach(($tournament->awards ?? []) as $aw)
                        <div class="grid grid-cols-1 sm:grid-cols-3 gap-2 text-xs">
                            <input type="text" name="awards_title[]" value="{{ $aw['title'] ?? '' }}" placeholder="Award Title"
                                   class="rounded-xl bg-slate-50 dark:bg-slate-950 border border-slate-200 dark:border-white/10 px-3 py-2 text-slate-900 dark:text-white font-bold">
                            <input type="text" name="awards_prize[]" value="{{ $aw['prize'] ?? '' }}" placeholder="Prize / Reward"
                                   class="rounded-xl bg-slate-50 dark:bg-slate-950 border border-slate-200 dark:border-white/10 px-3 py-2 text-slate-900 dark:text-white">
                            <input type="text" name="awards_winner[]" value="{{ $aw['winner'] ?? '' }}" placeholder="Winner Name (optional)"
                                   class="rounded-xl bg-slate-50 dark:bg-slate-950 border border-slate-200 dark:border-white/10 px-3 py-2 text-emerald-600 dark:text-emerald-400 font-bold">
                        </div>
                    @endforeach
                </div>
                <button type="submit" class="px-4 py-2 rounded-xl bg-amber-500 text-slate-950 font-black text-xs cursor-pointer">Save Awards</button>
            </form>
        @else
            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-4">
                @foreach(($tournament->awards ?? []) as $aw)
                    <div class="p-4 rounded-2xl bg-white dark:bg-[#131b2e] border border-slate-200 dark:border-white/10 space-y-1">
                        <div class="text-xs font-black text-amber-500">🏆 {{ $aw['title'] ?? '' }}</div>
                        <div class="text-sm font-bold text-slate-900 dark:text-white">{{ $aw['prize'] ?? 'Trophy' }}</div>
                        @if(!empty($aw['winner']))
                            <div class="text-xs font-bold text-emerald-400 pt-1">Winner: {{ $aw['winner'] }}</div>
                        @endif
                    </div>
                @endforeach
            </div>
        @endif

        @if(!empty($tournament->rules_notes))
            <div class="p-4 rounded-2xl bg-slate-100 dark:bg-white/5 border border-slate-200 dark:border-white/10 text-xs text-slate-700 dark:text-slate-300">
                <div class="font-black text-slate-900 dark:text-white mb-1">📜 Tournament Rules & Notes:</div>
                <div class="whitespace-pre-line">{{ $tournament->rules_notes }}</div>
            </div>
        @endif

        @if($isOrganizer)
            <form method="POST" action="{{ route('tournaments.sponsors.update', $tournament) }}"
                  x-data="{ sponsorsList: @js(!empty($tournament->sponsors) ? $tournament->sponsors : [['name' => '', 'tier' => 'Title Sponsor', 'logo_url' => '', 'link_url' => '']]) }"
                  class="rounded-2xl bg-white dark:bg-[#131b2e] border border-slate-200 dark:border-white/10 p-5 space-y-3">
                @csrf
                <div class="flex items-center justify-between gap-2">
                    <h3 class="text-sm font-black text-slate-900 dark:text-white">🤝 Manage Tournament Sponsors</h3>
                    <button type="button" @click="sponsorsList.push({ name: '', tier: 'Co-Sponsor', logo_url: '', link_url: '' })"
                            class="px-3 py-1 rounded-lg bg-amber-500/15 text-amber-400 text-xs font-bold cursor-pointer">+ Add Sponsor</button>
                </div>
                <div class="space-y-2">
                    <template x-for="(sp, idx) in sponsorsList" :key="idx">
                        <div class="grid grid-cols-1 sm:grid-cols-12 gap-2 text-xs">
                            <input type="text" name="sponsors_name[]" x-model="sp.name" placeholder="Sponsor Name"
                                   class="sm:col-span-3 rounded-xl bg-slate-50 dark:bg-slate-950 border border-slate-200 dark:border-white/10 px-3 py-2 text-slate-900 dark:text-white font-bold">
                            <input type="text" name="sponsors_tier[]" x-model="sp.tier" placeholder="Role (e.g. Title Sponsor)"
                                   class="sm:col-span-3 rounded-xl bg-slate-50 dark:bg-slate-950 border border-slate-200 dark:border-white/10 px-3 py-2 text-slate-900 dark:text-white">
                            <input type="url" name="sponsors_logo[]" x-model="sp.logo_url" placeholder="Logo URL"
                                   class="sm:col-span-3 rounded-xl bg-slate-50 dark:bg-slate-950 border border-slate-200 dark:border-white/10 px-3 py-2 text-slate-900 dark:text-white">
                            <input type="text" name="sponsors_link[]" x-model="sp.link_url" placeholder="Website / Insta Link"
                                   class="sm:col-span-2 rounded-xl bg-slate-50 dark:bg-slate-950 border border-slate-200 dark:border-white/10 px-3 py-2 text-slate-900 dark:text-white">
                            <button type="button" @click="sponsorsList.splice(idx, 1)"
                                    class="sm:col-span-1 py-2 rounded-xl bg-slate-100 dark:bg-white/5 hover:bg-rose-50 dark:hover:bg-rose-500/20 text-slate-500 dark:text-slate-400 hover:text-rose-600 dark:hover:text-rose-400 font-bold cursor-pointer">✕</button>
                        </div>
                    </template>
                </div>
                <button type="submit" class="px-4 py-2 rounded-xl bg-amber-500 text-slate-950 font-black text-xs cursor-pointer">Save Sponsors</button>
            </form>
        @endif
    </div>
</div>
@endsection
