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
<div class="py-6 max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 space-y-6"
     x-data="{ activeTab: 'fixtures', poolFilter: 'all', editingFixtureId: null }">

    @if(session('status'))
        <div class="p-4 rounded-xl bg-emerald-500/10 border border-emerald-500/20 text-emerald-700 dark:text-emerald-300 text-sm font-bold">
            {{ session('status') }}
        </div>
    @endif

    @include('tournaments.partials.sponsor-strip', ['tournament' => $tournament])

    <!-- Navigation Tabs -->
    <div class="flex items-center gap-2 overflow-x-auto pb-1">
        <button type="button" @click="activeTab = 'fixtures'"
                :class="activeTab === 'fixtures' ? 'bg-indigo-600 text-white shadow' : 'bg-white dark:bg-white/5 text-slate-700 dark:text-slate-300 border border-slate-200 dark:border-white/10'"
                class="px-4 py-2 rounded-xl text-xs font-black shrink-0 transition cursor-pointer">
            📅 Schedule & Fixtures ({{ $tournament->fixtures->count() }})
        </button>
        <button type="button" @click="activeTab = 'table'"
                :class="activeTab === 'table' ? 'bg-indigo-600 text-white shadow' : 'bg-white dark:bg-white/5 text-slate-700 dark:text-slate-300 border border-slate-200 dark:border-white/10'"
                class="px-4 py-2 rounded-xl text-xs font-black shrink-0 transition cursor-pointer">
            📊 Points Table
        </button>
        <button type="button" @click="activeTab = 'teams'"
                :class="activeTab === 'teams' ? 'bg-indigo-600 text-white shadow' : 'bg-white dark:bg-white/5 text-slate-700 dark:text-slate-300 border border-slate-200 dark:border-white/10'"
                class="px-4 py-2 rounded-xl text-xs font-black shrink-0 transition cursor-pointer">
            👥 Teams & Pools ({{ count($tournament->teams ?? []) }})
        </button>
        <button type="button" @click="activeTab = 'awards'"
                :class="activeTab === 'awards' ? 'bg-indigo-600 text-white shadow' : 'bg-white dark:bg-white/5 text-slate-700 dark:text-slate-300 border border-slate-200 dark:border-white/10'"
                class="px-4 py-2 rounded-xl text-xs font-black shrink-0 transition cursor-pointer">
            🏆 Prizes & MOTM ({{ count($tournament->awards ?? []) }})
        </button>
    </div>

    <!-- TAB 1: SCHEDULE & FIXTURES -->
    <div x-show="activeTab === 'fixtures'" class="space-y-4">
        @php
            $pools = $tournament->fixtures->pluck('pool_name')->filter()->unique()->values();
        @endphp
        @if($pools->count() > 1)
            <div class="flex flex-wrap items-center gap-2 text-xs">
                <button type="button" @click="poolFilter = 'all'"
                        :class="poolFilter === 'all' ? 'bg-amber-500 text-slate-950 font-black' : 'bg-white dark:bg-white/5 text-slate-600 dark:text-slate-300'"
                        class="px-3 py-1.5 rounded-lg border border-slate-200 dark:border-white/10 cursor-pointer">All Matches</button>
                @foreach($pools as $p)
                    <button type="button" @click="poolFilter = @js($p)"
                            :class="poolFilter === @js($p) ? 'bg-amber-500 text-slate-950 font-black' : 'bg-white dark:bg-white/5 text-slate-600 dark:text-slate-300'"
                            class="px-3 py-1.5 rounded-lg border border-slate-200 dark:border-white/10 cursor-pointer">{{ $p }}</button>
                @endforeach
            </div>
        @endif

        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
            @foreach($tournament->fixtures as $fx)
                <div x-show="poolFilter === 'all' || poolFilter === @js($fx->pool_name)"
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

    <!-- TAB 3: TEAMS & POOLS -->
    <div x-show="activeTab === 'teams'" class="grid grid-cols-2 sm:grid-cols-3 md:grid-cols-5 gap-3">
        @foreach(($tournament->teams ?? []) as $t)
            <div class="p-4 rounded-2xl bg-white dark:bg-[#131b2e] border border-slate-200 dark:border-white/10 text-center space-y-1.5">
                <div class="w-11 h-11 rounded-2xl bg-indigo-600/20 text-indigo-400 font-black text-sm flex items-center justify-center mx-auto">
                    {{ $t['short'] ?? 'TM' }}
                </div>
                <div class="font-black text-xs sm:text-sm text-slate-900 dark:text-white">{{ $t['name'] }}</div>
                <div class="text-[10px] font-bold text-amber-500 uppercase">{{ $t['pool'] ?? 'League' }}</div>
            </div>
        @endforeach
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
                                   class="rounded-xl bg-slate-50 dark:bg-slate-950 border border-slate-200 dark:border-white/10 px-3 py-2 text-emerald-400 font-bold">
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
                                    class="sm:col-span-1 py-2 rounded-xl bg-white/5 hover:bg-rose-500/20 text-slate-400 hover:text-rose-400 font-bold cursor-pointer">✕</button>
                        </div>
                    </template>
                </div>
                <button type="submit" class="px-4 py-2 rounded-xl bg-amber-500 text-slate-950 font-black text-xs cursor-pointer">Save Sponsors</button>
            </form>
        @endif
    </div>
</div>
@endsection
