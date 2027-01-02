@extends('layouts.app')

@section('header')
    <div class="flex items-center gap-3">
        <a href="{{ route('matches.index') }}" class="p-2 rounded-xl bg-slate-100 hover:bg-slate-200 dark:bg-white/10 dark:hover:bg-white/15 text-slate-700 dark:text-slate-200 transition">
            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 19l-7-7m0 0l7-7m-7 7h18" />
            </svg>
        </a>
        <div>
            <span class="text-[11px] font-black uppercase text-red-600 dark:text-rose-400 tracking-wider">CRICHEROES SETTINGS</span>
            <h2 class="font-black text-xl sm:text-2xl text-slate-900 dark:text-white leading-tight">Edit Match Details & Playing XI</h2>
        </div>
    </div>
@endsection

@section('content')
<script>
function matchEditData() {
    return {
        matchTeam1Name: {!! json_encode($match->team1_name) !!},
        matchTeam2Name: {!! json_encode($match->team2_name) !!},
        activeSquadTab: 1, // 1 for team 1, 2 for team 2
        team1Squad: {!! json_encode($match->team1Players->map(fn($p) => [
            'id' => $p->id,
            'player_name' => $p->player_name,
            'player_phone' => $p->player_phone,
            'user_id' => $p->user_id,
            'player_role' => $p->player_role,
            'is_captain' => (bool) $p->is_captain,
            'is_wicketkeeper' => (bool) $p->is_wicketkeeper,
        ])) !!},
        team2Squad: {!! json_encode($match->team2Players->map(fn($p) => [
            'id' => $p->id,
            'player_name' => $p->player_name,
            'player_phone' => $p->player_phone,
            'user_id' => $p->user_id,
            'player_role' => $p->player_role,
            'is_captain' => (bool) $p->is_captain,
            'is_wicketkeeper' => (bool) $p->is_wicketkeeper,
        ])) !!},
        playerSearchQuery: '',
        isSearchingPlayer: false,
        searchedPlayer: null,
        searchNotFound: false,
        newPlayerName: '',
        newPlayerPhone: '',
        newPlayerRole: 'All-Rounder',
        isCaptainTag: false,
        isWkTag: false,
        selectedPlayerOfMatch: {!! json_encode(old('player_of_match', $match->player_of_match ?? '')) !!},
        customPlayerOfMatch: false,

        init() {
            this.$nextTick(() => {
                this.syncPlayerOfMatchOptions();
            });
        },

        syncPlayerOfMatchOptions() {
            const select = this.$refs.playerOfMatchSelect;
            if (!select) return;
            const currentVal = (this.selectedPlayerOfMatch || '').trim();
            
            let html = '<option value="">-- Select Player of the Match (Optional) --</option>';
            
            const t1 = this.team1Squad || [];
            if (t1.length > 0) {
                html += `<optgroup label="${this.matchTeam1Name || 'Team 1'} Squad">`;
                t1.forEach(p => {
                    const pName = (p.player_name || '').trim();
                    if (!pName) return;
                    const isSel = (pName.toLowerCase() === currentVal.toLowerCase()) ? 'selected' : '';
                    html += `<option value="${pName}" ${isSel}>${pName} (${this.matchTeam1Name || 'Team 1'} • ${p.player_role || 'Player'})</option>`;
                });
                html += `</optgroup>`;
            }
            
            const t2 = this.team2Squad || [];
            if (t2.length > 0) {
                html += `<optgroup label="${this.matchTeam2Name || 'Team 2'} Squad">`;
                t2.forEach(p => {
                    const pName = (p.player_name || '').trim();
                    if (!pName) return;
                    const isSel = (pName.toLowerCase() === currentVal.toLowerCase()) ? 'selected' : '';
                    html += `<option value="${pName}" ${isSel}>${pName} (${this.matchTeam2Name || 'Team 2'} • ${p.player_role || 'Player'})</option>`;
                });
                html += `</optgroup>`;
            }

            if (currentVal) {
                const inT1 = t1.some(p => (p.player_name || '').trim().toLowerCase() === currentVal.toLowerCase());
                const inT2 = t2.some(p => (p.player_name || '').trim().toLowerCase() === currentVal.toLowerCase());
                if (!inT1 && !inT2) {
                    html += `<optgroup label="Other / Saved Player"><option value="${currentVal}" selected>${currentVal} (Selected)</option></optgroup>`;
                }
            }

            select.innerHTML = html;
            if (currentVal) {
                select.value = currentVal;
            }
        },

        get allSquadPlayers() {
            const list = [];
            const seen = new Set();
            (this.team1Squad || []).forEach(p => {
                const name = (p.player_name || '').trim();
                if (name && !seen.has(name)) {
                    seen.add(name);
                    list.push({
                        name: name,
                        role: p.player_role || 'Batter',
                        team: this.matchTeam1Name || 'Team 1',
                        teamNum: 1
                    });
                }
            });
            (this.team2Squad || []).forEach(p => {
                const name = (p.player_name || '').trim();
                if (name && !seen.has(name)) {
                    seen.add(name);
                    list.push({
                        name: name,
                        role: p.player_role || 'Batter',
                        team: this.matchTeam2Name || 'Team 2',
                        teamNum: 2
                    });
                }
            });
            return list;
        },

        toastMsg: '',
        showToast(msg) {
            this.toastMsg = msg;
            setTimeout(() => { this.toastMsg = ''; }, 3000);
        },

        openManualAdd(defaultName = '') {
            this.searchedPlayer = null;
            this.searchNotFound = true;
            this.newPlayerName = defaultName || this.playerSearchQuery.trim();
            this.newPlayerPhone = '';
            this.newPlayerRole = 'All-Rounder';
        },

        // WhatsApp / Phone Player Lookup
        async searchPlayerWhatsApp() {
            const query = this.playerSearchQuery.trim();
            if (!query) {
                this.showToast('Please enter a WhatsApp number or player name');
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
                    this.newPlayerPhone = data.player.phone || '';
                } else {
                    this.searchNotFound = true;
                    this.newPlayerName = isNaN(query) ? query : '';
                    this.newPlayerPhone = !isNaN(query) ? query : '';
                }
            } catch(e) {
                console.error(e);
                this.showToast('Error looking up player');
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
                this.showToast(name + ' added to ' + (this.matchTeam1Name || 'Team 1') + '! 🏏');
            } else {
                this.team2Squad.push(playerObj);
                this.showToast(name + ' added to ' + (this.matchTeam2Name || 'Team 2') + '! 🏏');
            }

            this.syncPlayerOfMatchOptions();

            // Reset (keep manual add form open when adding manually)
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

        removePlayer(teamNum, index) {
            if (teamNum === 1) {
                this.team1Squad.splice(index, 1);
            } else {
                this.team2Squad.splice(index, 1);
            }
            this.syncPlayerOfMatchOptions();
        }
    };
}
</script>

<div class="py-6 sm:py-8 bg-slate-50 dark:bg-transparent min-h-screen text-slate-900 dark:text-slate-100 font-sans transition-colors duration-200" x-data="matchEditData()">
    <!-- Floating Toast -->
    <div x-cloak x-show="toastMsg" x-transition 
         class="fixed bottom-6 right-6 z-50 bg-gradient-to-r from-emerald-600 to-teal-600 text-white px-5 py-3 rounded-2xl shadow-2xl font-bold text-sm flex items-center gap-2 border border-white/20">
        <span class="w-2 h-2 rounded-full bg-white animate-pulse"></span>
        <span x-text="toastMsg"></span>
    </div>

    <div class="max-w-3xl mx-auto px-4 sm:px-6 lg:px-8">
        <div class="bg-white dark:bg-[#131b2e] border border-slate-200 dark:border-white/10 rounded-3xl p-6 sm:p-8 shadow-sm dark:shadow-2xl">
            <form method="POST" action="{{ route('matches.update', $match) }}" class="space-y-5">
                @csrf
                @method('PUT')

                <!-- Hidden inputs for Squad Players -->
                <input type="hidden" name="team1_players" :value="JSON.stringify(team1Squad)">
                <input type="hidden" name="team2_players" :value="JSON.stringify(team2Squad)">

                <!-- Tournament Name -->
                <div>
                    <label class="block text-xs font-bold text-slate-700 dark:text-slate-300 uppercase tracking-wider mb-1">Tournament / Series Name</label>
                    <input type="text" name="tournament_name" value="{{ old('tournament_name', $match->tournament_name) }}" required
                           class="w-full bg-slate-50 dark:bg-slate-950 border border-slate-200 dark:border-white/10 rounded-xl px-3.5 py-2.5 text-sm text-slate-900 dark:text-white focus:ring-2 focus:ring-red-500 focus:outline-none">
                </div>

                <!-- Teams Row -->
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div>
                        <label class="block text-xs font-bold text-slate-700 dark:text-slate-300 uppercase tracking-wider mb-1">Team 1 Name</label>
                        <input type="text" name="team1_name" x-model="matchTeam1Name" value="{{ old('team1_name', $match->team1_name) }}" required
                               class="w-full bg-slate-50 dark:bg-slate-950 border border-slate-200 dark:border-white/10 rounded-xl px-3.5 py-2.5 text-sm text-slate-900 dark:text-white focus:ring-2 focus:ring-red-500 focus:outline-none">
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-slate-700 dark:text-slate-300 uppercase tracking-wider mb-1">Team 2 Name</label>
                        <input type="text" name="team2_name" x-model="matchTeam2Name" value="{{ old('team2_name', $match->team2_name) }}" required
                               class="w-full bg-slate-50 dark:bg-slate-950 border border-slate-200 dark:border-white/10 rounded-xl px-3.5 py-2.5 text-sm text-slate-900 dark:text-white focus:ring-2 focus:ring-red-500 focus:outline-none">
                    </div>
                </div>

                <!-- Overs, Ball Type, Status -->
                <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                    <div>
                        <label class="block text-xs font-bold text-slate-700 dark:text-slate-300 uppercase tracking-wider mb-1">Total Overs</label>
                        <input type="number" name="total_overs" value="{{ old('total_overs', $match->total_overs) }}" min="1" max="100" required
                               class="w-full bg-slate-50 dark:bg-slate-950 border border-slate-200 dark:border-white/10 rounded-xl px-3.5 py-2.5 text-sm text-slate-900 dark:text-white focus:ring-2 focus:ring-red-500 focus:outline-none">
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-slate-700 dark:text-slate-300 uppercase tracking-wider mb-1">Ball Type (or Custom)</label>
                        <input type="text" name="ball_type" list="edit-match-ball-types" value="{{ old('ball_type', $match->ball_type ?? 'Tennis Ball') }}"
                               placeholder="e.g. Tennis Ball, Hard Tennis, Leather..."
                               class="w-full bg-slate-50 dark:bg-slate-950 border border-slate-200 dark:border-white/10 rounded-xl px-3 py-2.5 text-xs text-slate-900 dark:text-white">
                        <datalist id="edit-match-ball-types">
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
                        <label class="block text-xs font-bold text-slate-700 dark:text-slate-300 uppercase tracking-wider mb-1">Match Status</label>
                        <select id="edit-match-status" name="status" class="w-full bg-slate-50 dark:bg-slate-950 border border-slate-200 dark:border-white/10 rounded-xl px-3 py-2.5 text-xs text-slate-900 dark:text-white">
                            <option value="live" {{ $match->status === 'live' ? 'selected' : '' }}>🔴 Live</option>
                            <option value="scheduled" {{ $match->status === 'scheduled' ? 'selected' : '' }}>⏳ Scheduled</option>
                            <option value="completed" {{ $match->status === 'completed' ? 'selected' : '' }}>🏆 Completed</option>
                            <option value="abandoned" {{ $match->status === 'abandoned' ? 'selected' : '' }}>🚫 Abandoned</option>
                        </select>
                    </div>
                </div>

                @if($match->status === 'abandoned' || str_contains(strtolower((string) $match->match_result), 'dismiss'))
                    <div class="p-3 rounded-2xl bg-amber-50 dark:bg-amber-950/30 border border-amber-300 dark:border-amber-500/40 text-xs text-amber-900 dark:text-amber-200 flex items-start gap-2">
                        <span>⚠️</span>
                        <span>This match was marked <strong>{{ $match->match_result ?: 'Abandoned / Dismissed' }}</strong> because the earlier match date was older than 1 day. Setting the date to today automatically revives it to <strong>Live</strong> in Local Live.</span>
                    </div>
                @endif

                <!-- Match Date & Venue -->
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div>
                        <label class="block text-xs font-bold text-slate-700 dark:text-slate-300 uppercase tracking-wider mb-1">Match Date</label>
                        <input id="edit-match-date" type="date" name="match_date" value="{{ old('match_date', $match->match_date->format('Y-m-d')) }}" required
                               onchange="const st = document.getElementById('edit-match-status'); if (st && st.value === 'abandoned' && this.value >= new Date().toISOString().slice(0, 10)) { st.value = 'live'; }"
                               class="w-full bg-slate-50 dark:bg-slate-950 border border-slate-200 dark:border-white/10 rounded-xl px-3.5 py-2.5 text-sm text-slate-900 dark:text-white focus:ring-2 focus:ring-red-500 focus:outline-none">
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-slate-700 dark:text-slate-300 uppercase tracking-wider mb-1">🏟️ Ground / Venue</label>
                        @if(isset($grounds) && $grounds->isNotEmpty())
                            <div class="space-y-1.5" x-data="{ customVenue: {{ empty($match->ground_id) && !empty($match->venue) ? 'true' : 'false' }} }">
                                <div x-show="!customVenue">
                                    <select name="ground_id" class="w-full bg-slate-50 dark:bg-slate-950 border border-slate-200 dark:border-white/10 rounded-xl px-3.5 py-2.5 text-xs text-slate-900 dark:text-white focus:ring-2 focus:ring-emerald-500 focus:outline-none"
                                            @change="if($event.target.value === 'custom') { customVenue = true; $event.target.value = ''; }">
                                        <option value="">-- Choose Registered Ground (Optional) --</option>
                                        @foreach($grounds as $g)
                                            <option value="{{ $g->id }}" {{ (old('ground_id', $match->ground_id) == $g->id) ? 'selected' : '' }}>
                                                {{ $g->name }} ({{ $g->city }}) • {{ $g->pitch_type }}
                                            </option>
                                        @endforeach
                                        <option value="custom">✍️ Type Custom Ground / Venue</option>
                                    </select>
                                </div>
                                <div x-show="customVenue" class="flex gap-2">
                                    <input type="text" name="venue" value="{{ old('venue', $match->venue) }}" placeholder="e.g. Shivaji Park Ground, Dadar"
                                           class="w-full bg-slate-50 dark:bg-slate-950 border border-slate-200 dark:border-white/10 rounded-xl px-3.5 py-2.5 text-sm text-slate-900 dark:text-white focus:ring-2 focus:ring-emerald-500 focus:outline-none">
                                    <button type="button" @click="customVenue = false" class="px-3 py-1 rounded-xl bg-slate-100 dark:bg-white/10 text-xs text-slate-700 dark:text-slate-300 hover:text-slate-900 dark:hover:text-white shrink-0">▾ List</button>
                                </div>
                            </div>
                        @else
                            <input type="text" name="venue" value="{{ old('venue', $match->venue) }}" placeholder="e.g. Shivaji Park Ground"
                                   class="w-full bg-slate-50 dark:bg-slate-950 border border-slate-200 dark:border-white/10 rounded-xl px-3.5 py-2.5 text-sm text-slate-900 dark:text-white focus:ring-2 focus:ring-red-500 focus:outline-none">
                        @endif
                    </div>
                </div>

                <!-- Match Official / Umpire -->
                <div>
                    <label class="block text-xs font-bold text-slate-700 dark:text-slate-300 uppercase tracking-wider mb-1">⚖️ Official Match Umpire</label>
                    @if(isset($umpires) && $umpires->isNotEmpty())
                        <div class="space-y-1.5" x-data="{ customUmpire: {{ empty($match->umpire_id) && !empty($match->umpire_name) ? 'true' : 'false' }} }">
                            <div x-show="!customUmpire">
                                <select name="umpire_id" class="w-full bg-slate-50 dark:bg-slate-950 border border-slate-200 dark:border-white/10 rounded-xl px-3.5 py-2.5 text-xs text-slate-900 dark:text-white focus:ring-2 focus:ring-indigo-500 focus:outline-none"
                                        @change="if($event.target.value === 'custom') { customUmpire = true; $event.target.value = ''; }">
                                    <option value="">-- Select Certified Umpire (Optional) --</option>
                                    @foreach($umpires as $u)
                                        <option value="{{ $u->id }}" {{ (old('umpire_id', $match->umpire_id) == $u->id) ? 'selected' : '' }}>
                                            {{ $u->name }} ({{ $u->city }}) • ⭐ {{ number_format($u->rating, 1) }} • {{ $u->matches_umpired }}+ matches
                                        </option>
                                    @endforeach
                                    <option value="custom">✍️ Type Custom Umpire Name</option>
                                </select>
                            </div>
                            <div x-show="customUmpire" class="flex gap-2">
                                <input type="text" name="umpire_name" value="{{ old('umpire_name', $match->umpire_name) }}" placeholder="Enter umpire name (e.g. Anil Chaudhary)"
                                       class="w-full bg-slate-50 dark:bg-slate-950 border border-slate-200 dark:border-white/10 rounded-xl px-3.5 py-2.5 text-sm text-slate-900 dark:text-white focus:ring-2 focus:ring-indigo-500 focus:outline-none">
                                <button type="button" @click="customUmpire = false" class="px-3 py-1 rounded-xl bg-slate-100 dark:bg-white/10 text-xs text-slate-700 dark:text-slate-300 hover:text-slate-900 dark:hover:text-white shrink-0">▾ List</button>
                            </div>
                        </div>
                    @else
                        <input type="text" name="umpire_name" value="{{ old('umpire_name', $match->umpire_name) }}" placeholder="Enter umpire name (Optional)"
                               class="w-full bg-slate-50 dark:bg-slate-950 border border-slate-200 dark:border-white/10 rounded-xl px-3.5 py-2.5 text-sm text-slate-900 dark:text-white focus:ring-2 focus:ring-indigo-500 focus:outline-none">
                    @endif
                </div>

                <!-- Toss & Result -->
                <div>
                    <label class="block text-xs font-bold text-slate-700 dark:text-slate-300 uppercase tracking-wider mb-1">Toss Details</label>
                    <input type="text" name="toss_decision" value="{{ old('toss_decision', $match->toss_decision) }}"
                           class="w-full bg-slate-50 dark:bg-slate-950 border border-slate-200 dark:border-white/10 rounded-xl px-3.5 py-2.5 text-sm text-slate-900 dark:text-white focus:ring-2 focus:ring-red-500 focus:outline-none">
                </div>

                <div>
                    <label class="block text-xs font-bold text-slate-700 dark:text-slate-300 uppercase tracking-wider mb-1">Match Result / Current Situation</label>
                    <input type="text" name="match_result" value="{{ old('match_result', $match->match_result) }}"
                           class="w-full bg-slate-50 dark:bg-slate-950 border border-slate-200 dark:border-white/10 rounded-xl px-3.5 py-2.5 text-sm text-slate-900 dark:text-white focus:ring-2 focus:ring-red-500 focus:outline-none">
                </div>

                <!-- Player of the Match Dropdown (Populated Dynamically from Both Teams) -->
                <div>
                    <div class="flex items-center justify-between mb-1">
                        <label class="block text-xs font-bold text-slate-700 dark:text-slate-300 uppercase tracking-wider">
                            🏆 Player of the Match (Optional)
                        </label>
                        <button type="button" 
                                @click="customPlayerOfMatch = !customPlayerOfMatch"
                                class="text-[11px] text-amber-600 dark:text-amber-400 hover:text-amber-500 dark:hover:text-amber-300 font-semibold underline">
                            <span x-text="customPlayerOfMatch ? '▾ Choose from Squads Dropdown' : '✍️ Type custom name'"></span>
                        </button>
                    </div>

                    <!-- Dropdown Mode -->
                    <div x-show="!customPlayerOfMatch">
                        <div class="relative">
                            <select name="player_of_match" 
                                    x-ref="playerOfMatchSelect"
                                    x-model="selectedPlayerOfMatch"
                                    @change="selectedPlayerOfMatch = $event.target.value"
                                    class="w-full bg-slate-50 dark:bg-slate-950 border border-slate-200 dark:border-white/10 rounded-xl px-3.5 py-2.5 text-sm text-slate-900 dark:text-white focus:ring-2 focus:ring-red-500 focus:outline-none appearance-none pr-10">
                                <option value="">-- Select Player of the Match (Optional) --</option>

                                @if($match->player_of_match && !$match->players->contains(fn($p) => strtolower($p->player_name) === strtolower($match->player_of_match)))
                                    <optgroup label="Saved / Custom">
                                        <option value="{{ $match->player_of_match }}" selected>{{ $match->player_of_match }} (Selected)</option>
                                    </optgroup>
                                @endif

                                @if($match->team1Players->isNotEmpty())
                                    <optgroup label="{{ $match->team1_name }} Squad">
                                        @foreach($match->team1Players as $p)
                                            <option value="{{ $p->player_name }}" {{ old('player_of_match', $match->player_of_match) === $p->player_name ? 'selected' : '' }}>
                                                {{ $p->player_name }} ({{ $match->team1_name }} • {{ $p->player_role ?: 'Player' }})
                                            </option>
                                        @endforeach
                                    </optgroup>
                                @endif

                                @if($match->team2Players->isNotEmpty())
                                    <optgroup label="{{ $match->team2_name }} Squad">
                                        @foreach($match->team2Players as $p)
                                            <option value="{{ $p->player_name }}" {{ old('player_of_match', $match->player_of_match) === $p->player_name ? 'selected' : '' }}>
                                                {{ $p->player_name }} ({{ $match->team2_name }} • {{ $p->player_role ?: 'Player' }})
                                            </option>
                                        @endforeach
                                    </optgroup>
                                @endif
                            </select>
                            <div class="pointer-events-none absolute inset-y-0 right-0 flex items-center px-3.5 text-slate-400 text-xs">
                                ▼
                            </div>
                        </div>
                        <p class="text-[11px] text-slate-500 dark:text-slate-400 mt-1 flex items-center justify-between">
                            <span>Players from both squads are available in the dropdown.</span>
                            <span class="text-emerald-600 dark:text-emerald-400 font-mono font-bold" x-text="((team1Squad.length + team2Squad.length)) + ' players in squads'"></span>
                        </p>
                    </div>

                    <!-- Custom Text Input Mode -->
                    <div x-show="customPlayerOfMatch" style="display: none;">
                        <input type="text" 
                               :name="customPlayerOfMatch ? 'player_of_match' : ''"
                               x-model="selectedPlayerOfMatch" 
                               placeholder="Enter custom Player of the Match name"
                               class="w-full bg-slate-50 dark:bg-slate-950 border border-slate-200 dark:border-white/10 rounded-xl px-3.5 py-2.5 text-sm text-slate-900 dark:text-white focus:ring-2 focus:ring-red-500 focus:outline-none">
                    </div>
                </div>

                <!-- Live Stream Link (YouTube / Facebook / Twitch) -->
                <div>
                    <label class="block text-xs font-bold text-slate-700 dark:text-slate-300 uppercase tracking-wider mb-1 flex items-center justify-between">
                        <span class="flex items-center gap-1.5">
                            <span class="text-red-500">🔴</span>
                            <span>Live Stream Link (YouTube Live / Facebook Live / Twitch)</span>
                        </span>
                        <span class="text-[10px] text-slate-500 dark:text-slate-400 lowercase font-normal">optional</span>
                    </label>
                    <div class="relative">
                        <input type="url" name="stream_url" value="{{ old('stream_url', $match->stream_url) }}"
                               placeholder="e.g. https://www.youtube.com/watch?v=... or https://facebook.com/.../videos/..."
                               class="w-full bg-slate-50 dark:bg-slate-950 border border-slate-200 dark:border-white/10 rounded-xl px-3.5 py-2.5 text-sm text-slate-900 dark:text-white focus:ring-2 focus:ring-red-500 focus:outline-none pl-9">
                        <span class="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none text-red-500 text-sm">
                            🎥
                        </span>
                    </div>
                    <p class="text-[11px] text-slate-500 dark:text-slate-400 mt-1">
                        Paste YouTube Live or Facebook Live stream URL here. Viewers can watch the live stream with real-time scoreboard graphics.
                    </p>
                </div>

                <!-- ============================================================== -->
                <!-- CRICHEROES SQUAD BUILDER & WHATSAPP LOOKUP SECTION -->
                <!-- ============================================================== -->
                <div class="pt-5 border-t border-slate-200 dark:border-white/10 space-y-4">
                    <div>
                        <span class="text-xs font-black uppercase text-emerald-600 dark:text-emerald-400 flex items-center gap-1.5">
                            <span>📱 ADD PLAYERS VIA WHATSAPP / PHONE</span>
                        </span>
                        <p class="text-[11px] text-slate-500 dark:text-slate-400 mt-0.5">
                            Enter player's WhatsApp number to auto-fetch past cricket career stats & add to playing squad.
                        </p>
                    </div>

                    <!-- Team Selector Tabs -->
                    <div class="flex items-center gap-2 p-1 bg-slate-100 dark:bg-black/40 rounded-xl border border-slate-200 dark:border-white/5">
                        <button type="button" 
                                @click="activeSquadTab = 1"
                                :class="activeSquadTab === 1 ? 'bg-red-600 text-white font-bold' : 'text-slate-600 dark:text-slate-400 hover:text-slate-900 dark:hover:text-white'"
                                class="flex-1 py-2 rounded-lg text-xs transition flex items-center justify-center gap-1.5">
                            <span x-text="matchTeam1Name || 'Team 1'"></span>
                            <span class="px-1.5 py-0.2 rounded-full bg-black/15 dark:bg-black/30 text-[10px]" x-text="team1Squad.length"></span>
                        </button>
                        <button type="button" 
                                @click="activeSquadTab = 2"
                                :class="activeSquadTab === 2 ? 'bg-red-600 text-white font-bold' : 'text-slate-600 dark:text-slate-400 hover:text-slate-900 dark:hover:text-white'"
                                class="flex-1 py-2 rounded-lg text-xs transition flex items-center justify-center gap-1.5">
                            <span x-text="matchTeam2Name || 'Team 2'"></span>
                            <span class="px-1.5 py-0.2 rounded-full bg-black/15 dark:bg-black/30 text-[10px]" x-text="team2Squad.length"></span>
                        </button>
                    </div>

                    <!-- WhatsApp / Phone Search Input -->
                    <div class="flex items-center gap-2">
                        <div class="relative flex-1">
                            <span class="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none text-emerald-600 dark:text-emerald-400 text-sm">
                                💬
                            </span>
                            <input type="text" x-model="playerSearchQuery" 
                                   @keydown.enter.prevent="searchPlayerWhatsApp()"
                                   placeholder="Enter WhatsApp/Phone (e.g. 9876543210, 9812345678) or Player Name"
                                   class="w-full bg-slate-50 dark:bg-slate-950 border border-slate-200 dark:border-white/10 rounded-xl pl-9 pr-3 py-2 text-xs text-slate-900 dark:text-white focus:ring-2 focus:ring-emerald-500 focus:outline-none">
                        </div>
                        <button type="button" @click="searchPlayerWhatsApp()" 
                                class="px-3.5 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-500 text-white font-bold text-xs shrink-0 transition flex items-center gap-1.5 shadow-md">
                            <span x-show="!isSearchingPlayer">Fetch Record 🔍</span>
                            <span x-show="isSearchingPlayer" class="animate-spin text-xs">⏳</span>
                        </button>
                        <button type="button" @click="openManualAdd(playerSearchQuery)"
                                title="Directly add a new player without searching directory"
                                class="px-3 py-2 rounded-xl bg-slate-100 dark:bg-white/10 hover:bg-slate-200 dark:hover:bg-white/20 text-slate-700 dark:text-slate-300 hover:text-slate-900 dark:hover:text-white font-bold text-xs shrink-0 transition flex items-center gap-1 border border-slate-200 dark:border-white/10">
                            <span>+ Manual Add</span>
                        </button>
                    </div>

                    <!-- 1. Player Found Card with Past Stats -->
                    <template x-if="searchedPlayer">
                        <div class="p-3.5 rounded-xl bg-gradient-to-r from-emerald-50 to-indigo-50 dark:from-slate-950 dark:to-indigo-950/70 border border-emerald-500/30 animate-in fade-in space-y-2.5">
                            <div class="flex items-center justify-between">
                                <div class="flex items-center gap-2.5">
                                    <img :src="searchedPlayer.avatar" class="w-10 h-10 rounded-full object-cover border border-emerald-400">
                                    <div>
                                        <div class="font-extrabold text-slate-900 dark:text-white text-xs flex items-center gap-1">
                                            <span x-text="searchedPlayer.name"></span>
                                            <span class="text-blue-500 dark:text-blue-400 text-[10px]">✓</span>
                                        </div>
                                        <div class="text-[11px] text-emerald-600 dark:text-emerald-400 font-mono" x-text="searchedPlayer.phone"></div>
                                    </div>
                                </div>
                                <span class="px-2 py-0.5 rounded-md text-[10px] font-bold bg-amber-500/20 text-amber-700 dark:text-amber-300 border border-amber-500/30" x-text="searchedPlayer.role"></span>
                            </div>

                            <!-- Past Cricket Career Stats (CricHeroes Record) -->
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
                                    <div class="text-slate-500 dark:text-slate-400 uppercase font-bold text-[9px]">Wickets (BBI)</div>
                                    <div class="font-black text-rose-600 dark:text-rose-400 text-xs" x-text="searchedPlayer.stats.wickets + ' (' + searchedPlayer.stats.best_bowling + ')'"></div>
                                </div>
                            </div>

                            <!-- Captain / WK checkbox and Add button -->
                            <div class="flex items-center justify-between pt-1">
                                <div class="flex items-center gap-3 text-xs text-slate-700 dark:text-slate-300">
                                    <label class="flex items-center gap-1 cursor-pointer">
                                        <input type="checkbox" x-model="isCaptainTag" class="rounded bg-white dark:bg-slate-900 border-slate-300 dark:border-white/20 text-red-600 focus:ring-0">
                                        <span>Captain (C)</span>
                                    </label>
                                    <label class="flex items-center gap-1 cursor-pointer">
                                        <input type="checkbox" x-model="isWkTag" class="rounded bg-white dark:bg-slate-900 border-slate-300 dark:border-white/20 text-amber-500 focus:ring-0">
                                        <span>Wicketkeeper (WK)</span>
                                    </label>
                                </div>
                                <button type="button" @click="addPlayerToSquad()"
                                        class="px-3.5 py-1.5 rounded-lg bg-gradient-to-r from-red-600 to-rose-600 hover:from-red-500 text-white text-xs font-black shadow-md transition">
                                    + Add to Playing XI
                                </button>
                            </div>

                            <!-- Option to add a fresh player instead of matched profile -->
                            <div class="pt-2 border-t border-slate-200 dark:border-white/10 flex items-center justify-between text-xs">
                                <span class="text-slate-500 dark:text-slate-400 text-[11px]">
                                    Want to add a different "<span class="text-slate-900 dark:text-white font-bold" x-text="playerSearchQuery || searchedPlayer.name"></span>"?
                                </span>
                                <button type="button" 
                                        @click="openManualAdd(playerSearchQuery || searchedPlayer.name)"
                                        class="text-amber-600 dark:text-amber-400 hover:text-amber-500 dark:hover:text-amber-300 font-bold underline text-[11px] flex items-center gap-1 transition">
                                    <span>➕ Create new player instead</span>
                                </button>
                            </div>
                        </div>
                    </template>

                    <!-- 2. Player Not Found in DB / Quick Manual Add Card -->
                    <template x-if="searchNotFound">
                        <div class="p-3.5 rounded-xl bg-slate-50 dark:bg-white/5 border border-amber-500/30 animate-in fade-in space-y-2 text-xs">
                            <div class="flex items-center justify-between text-amber-700 dark:text-amber-300 font-bold">
                                <div class="flex items-center gap-1.5">
                                    <span>⚡</span>
                                    <span>New Player: Enter details to add to this squad:</span>
                                </div>
                                <button type="button" @click="searchNotFound = false" class="text-slate-500 dark:text-slate-400 hover:text-slate-900 dark:hover:text-white text-xs">✕ Cancel</button>
                            </div>
                            <div class="grid grid-cols-1 sm:grid-cols-3 gap-2">
                                <input type="text" x-model="newPlayerName" placeholder="Player Full Name *" 
                                       class="bg-white dark:bg-slate-950 border border-slate-200 dark:border-white/10 rounded-lg px-2.5 py-1.5 text-xs text-slate-900 dark:text-white focus:ring-2 focus:ring-red-500 focus:outline-none">
                                <input type="text" x-model="newPlayerPhone" placeholder="Phone/WhatsApp (Optional)" 
                                       class="bg-white dark:bg-slate-950 border border-slate-200 dark:border-white/10 rounded-lg px-2.5 py-1.5 text-xs text-slate-900 dark:text-white focus:ring-2 focus:ring-red-500 focus:outline-none">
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
                                        <input type="checkbox" x-model="isCaptainTag" class="rounded bg-white dark:bg-slate-900 border-slate-300 dark:border-white/20 text-red-600">
                                        <span>Captain (C)</span>
                                    </label>
                                    <label class="flex items-center gap-1 cursor-pointer">
                                        <input type="checkbox" x-model="isWkTag" class="rounded bg-white dark:bg-slate-900 border-slate-300 dark:border-white/20 text-amber-500">
                                        <span>WK</span>
                                    </label>
                                </div>
                                <button type="button" @click="addPlayerToSquad()"
                                        class="px-3.5 py-1.5 rounded-lg bg-red-600 hover:bg-red-500 text-white font-bold text-xs shadow-md transition">
                                    + Add to Playing XI
                                </button>
                            </div>
                        </div>
                                <div class="flex items-center gap-3 text-slate-700 dark:text-slate-300">
                                    <label class="flex items-center gap-1 cursor-pointer">
                                        <input type="checkbox" x-model="isCaptainTag" class="rounded bg-white dark:bg-slate-900 border-slate-300 dark:border-white/20 text-red-600">
                                        <span>Captain (C)</span>
                                    </label>
                                    <label class="flex items-center gap-1 cursor-pointer">
                                        <input type="checkbox" x-model="isWkTag" class="rounded bg-white dark:bg-slate-900 border-slate-300 dark:border-white/20 text-amber-500">
                                        <span>WK</span>
                                    </label>
                                </div>
                                <button type="button" @click="addPlayerToSquad()"
                                        class="px-3 py-1 rounded-lg bg-red-600 hover:bg-red-500 text-white font-bold text-xs">
                                    + Add Player
                                </button>
                            </div>
                        </div>
                    </template>

                    <!-- 3. Current Squad List Display -->
                    <div class="space-y-2">
                        <div class="text-[11px] font-bold text-slate-500 dark:text-slate-400 uppercase tracking-wider flex items-center justify-between">
                            <span>Playing Squad: <span class="text-slate-900 dark:text-white" x-text="activeSquadTab === 1 ? (matchTeam1Name || 'Team 1') : (matchTeam2Name || 'Team 2')"></span></span>
                            <span class="text-slate-500 dark:text-slate-400" x-text="(activeSquadTab === 1 ? team1Squad.length : team2Squad.length) + ' players'"></span>
                        </div>

                        <!-- Team 1 Squad Chips -->
                        <div x-show="activeSquadTab === 1" class="flex flex-wrap gap-2">
                            <template x-if="team1Squad.length === 0">
                                <div class="text-[11px] text-slate-500 italic py-1">No players added to this team yet. Search WhatsApp above to add.</div>
                            </template>
                            <template x-for="(p, index) in team1Squad" :key="index">
                                <div class="inline-flex items-center gap-1.5 px-2.5 py-1.5 rounded-lg bg-blue-500/15 dark:bg-blue-600/20 border border-blue-500/30 text-xs text-slate-900 dark:text-white">
                                    <span class="font-bold" x-text="p.player_name"></span>
                                    <template x-if="p.is_captain"><span class="px-1 rounded bg-red-600 text-white text-[9px] font-black">C</span></template>
                                    <template x-if="p.is_wicketkeeper"><span class="px-1 rounded bg-amber-600 text-white text-[9px] font-black">WK</span></template>
                                    <button type="button" @click="removePlayer(1, index)" class="text-slate-500 dark:text-slate-400 hover:text-red-500 dark:hover:text-red-400 ml-1 font-bold">✕</button>
                                </div>
                            </template>
                        </div>

                        <!-- Team 2 Squad Chips -->
                        <div x-show="activeSquadTab === 2" class="flex flex-wrap gap-2">
                            <template x-if="team2Squad.length === 0">
                                <div class="text-[11px] text-slate-500 italic py-1">No players added to this team yet. Search WhatsApp above to add.</div>
                            </template>
                            <template x-for="(p, index) in team2Squad" :key="index">
                                <div class="inline-flex items-center gap-1.5 px-2.5 py-1.5 rounded-lg bg-rose-500/15 dark:bg-rose-600/20 border border-rose-500/30 text-xs text-slate-900 dark:text-white">
                                    <span class="font-bold" x-text="p.player_name"></span>
                                    <template x-if="p.is_captain"><span class="px-1 rounded bg-red-600 text-white text-[9px] font-black">C</span></template>
                                    <template x-if="p.is_wicketkeeper"><span class="px-1 rounded bg-amber-600 text-white text-[9px] font-black">WK</span></template>
                                    <button type="button" @click="removePlayer(2, index)" class="text-slate-500 dark:text-slate-400 hover:text-red-500 dark:hover:text-red-400 ml-1 font-bold">✕</button>
                                </div>
                            </template>
                        </div>
                    </div>
                </div>

                <div class="flex items-center justify-end gap-3 pt-5 border-t border-slate-200 dark:border-white/10">
                    <a href="{{ route('matches.index') }}" class="px-4 py-2 text-xs font-bold text-slate-500 dark:text-slate-400 hover:text-slate-900 dark:hover:text-white">Cancel</a>
                    <button type="submit" 
                            class="px-8 py-3 rounded-xl bg-gradient-to-r from-red-600 to-rose-600 hover:from-red-500 hover:to-rose-500 text-white font-extrabold text-xs shadow-lg shadow-red-600/30 transition transform active:scale-95">
                        Update Match & Squads 🏏
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>
@endsection
