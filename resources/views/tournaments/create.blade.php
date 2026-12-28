@extends('layouts.app')

@section('title', 'Create Cricket Tournament & Fixture Generator | CricApp.in')

@section('header')
    <div class="flex items-center justify-between gap-3">
        <div>
            <h2 class="text-xl sm:text-2xl font-black text-slate-900 dark:text-white">🏆 Create Tournament & Auto-Fixtures</h2>
            <p class="text-xs text-slate-500 dark:text-slate-400 mt-0.5">Set teams, format, overs, match timings & custom prizes — get instant shareable link & PDF</p>
        </div>
        <a href="{{ route('tournaments.index') }}" class="px-3 py-2 rounded-xl bg-slate-100 dark:bg-white/10 text-slate-700 dark:text-slate-200 text-xs font-bold">
            ← All Tournaments
        </a>
    </div>
@endsection

@section('content')
<div class="py-6 sm:py-8 max-w-4xl mx-auto px-4 sm:px-6 lg:px-8"
     x-data="{
        overs: {{ old('overs', 10) }},
        startTime: '{{ old('daily_start_time', '09:00') }}',
        matchesPerDay: {{ old('matches_per_day', 4) }},
        customDuration: '{{ old('match_duration_mins', '') }}',
        breakMins: {{ old('break_mins', 15) }},
        teamsText: @js(old('teams_text', '')),
        awards: [
            { title: 'Man of the Match (Every Match)', prize: 'Trophy + Medal' },
            { title: 'Winner Trophy', prize: 'Championship Cup + Cash Prize' },
            { title: 'Runner-Up Trophy', prize: 'Silver Trophy' },
            { title: 'Man of the Series', prize: 'MVP Trophy' },
            { title: 'Best Batsman', prize: 'Orange Cap + Bat' },
            { title: 'Best Bowler', prize: 'Purple Cap + Trophy' },
            { title: 'Best Fielder', prize: 'Golden Gloves Trophy' }
        ],
        sponsors: [
            { name: '', tier: 'Title Sponsor', logo_url: '', link_url: '' }
        ],
        addSponsor() {
            this.sponsors.push({ name: '', tier: 'Co-Sponsor', logo_url: '', link_url: '' });
        },
        removeSponsor(idx) {
            this.sponsors.splice(idx, 1);
        },
        loadIplPreset() {
            this.teamsText = 'Mumbai Indians\nChennai Super Kings\nRoyal Challengers Bengaluru\nKolkata Knight Riders\nSunrisers Hyderabad\nDelhi Capitals\nRajasthan Royals\nPunjab Kings\nGujarat Titans\nLucknow Super Giants';
        },
        loadLocalPreset() {
            this.teamsText = 'Shimla Strikers\nSolan Titans\nACC Samath\nLove Brothers\nKangra Warriors\nMandi Mavericks\nKullu Royals\nHamirpur Hawks';
        },
        teamCount() {
            return this.teamsText.split(/[\r\n,]+/).map(s => s.trim()).filter(Boolean).length;
        },
        effectiveDuration() {
            const c = parseInt(this.customDuration, 10);
            if (!isNaN(c) && c >= 15) return c;
            const ov = Math.max(1, parseInt(this.overs, 10) || 10);
            return Math.max(45, (ov * 8) + 10);
        },
        previewSlots() {
            const parts = (this.startTime || '09:00').split(':');
            let baseMins = (parseInt(parts[0] || 9, 10) * 60) + parseInt(parts[1] || 0, 10);
            const step = this.effectiveDuration() + (parseInt(this.breakMins, 10) || 0);
            const count = Math.min(4, Math.max(1, parseInt(this.matchesPerDay, 10) || 4));
            const out = [];
            for (let i = 0; i < count; i++) {
                const m = (baseMins + i * step) % 1440;
                const hh = Math.floor(m / 60);
                const mm = m % 60;
                const ampm = hh >= 12 ? 'PM' : 'AM';
                const h12 = (hh % 12) || 12;
                out.push('M' + (i + 1) + ': ' + String(h12).padStart(2, '0') + ':' + String(mm).padStart(2, '0') + ' ' + ampm);
            }
            return out.join('  •  ');
        },
        addAward() {
            this.awards.push({ title: '', prize: '' });
        },
        removeAward(idx) {
            this.awards.splice(idx, 1);
        }
     }">

    @if ($errors->any())
        <div class="mb-6 p-4 rounded-2xl bg-rose-500/10 border border-rose-500/30 text-rose-400 text-xs font-bold space-y-1">
            @foreach ($errors->all() as $error)
                <div>⚠️ {{ $error }}</div>
            @endforeach
        </div>
    @endif

    <form method="POST" action="{{ route('tournaments.store') }}" class="space-y-6">
        @csrf

        <!-- 1. Tournament Basics -->
        <div class="rounded-3xl bg-white dark:bg-[#131b2e] border border-slate-200 dark:border-white/10 p-5 sm:p-6 space-y-4 shadow-sm">
            <h3 class="text-sm font-black uppercase tracking-wider text-amber-500">1. Tournament Details & Format</h3>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <div>
                    <label class="block text-xs font-bold text-slate-600 dark:text-slate-300 mb-1">Tournament Name *</label>
                    <input type="text" name="name" value="{{ old('name') }}" required
                           placeholder="e.g. HPCL Season 4 / City Premier League"
                           class="w-full rounded-xl bg-slate-50 dark:bg-slate-950 border border-slate-200 dark:border-white/10 px-3.5 py-2.5 text-sm text-slate-900 dark:text-white focus:ring-2 focus:ring-amber-500">
                </div>

                <div>
                    <label class="block text-xs font-bold text-slate-600 dark:text-slate-300 mb-1">Format & Pools *</label>
                    <select name="format" class="w-full rounded-xl bg-slate-50 dark:bg-slate-950 border border-slate-200 dark:border-white/10 px-3.5 py-2.5 text-sm text-slate-900 dark:text-white focus:ring-2 focus:ring-amber-500">
                        <option value="groups_knockout" {{ old('format') === 'groups_knockout' ? 'selected' : '' }}>2 Pools (Group A & B) + Semi-Finals + Final</option>
                        <option value="ipl_style" {{ old('format', 'ipl_style') === 'ipl_style' ? 'selected' : '' }}>IPL-Style League + Playoffs (Q1, Eliminator, Q2, Final)</option>
                        <option value="round_robin" {{ old('format') === 'round_robin' ? 'selected' : '' }}>Full Round-Robin League + Final</option>
                        <option value="knockout" {{ old('format') === 'knockout' ? 'selected' : '' }}>Direct Knockout Bracket</option>
                    </select>
                </div>

                <div>
                    <label class="block text-xs font-bold text-slate-600 dark:text-slate-300 mb-1">Ground / Venue</label>
                    <input type="text" name="venue" value="{{ old('venue') }}"
                           placeholder="e.g. Green Park Stadium, Shimla"
                           class="w-full rounded-xl bg-slate-50 dark:bg-slate-950 border border-slate-200 dark:border-white/10 px-3.5 py-2.5 text-sm text-slate-900 dark:text-white focus:ring-2 focus:ring-amber-500">
                </div>

                <div>
                    <label class="block text-xs font-bold text-slate-600 dark:text-slate-300 mb-1">Ball Type * (Select or Type Custom)</label>
                    <input type="text" name="ball_type" list="tournament-ball-types" value="{{ old('ball_type', 'Tennis Ball') }}" required
                           placeholder="e.g. Tennis Ball, Vicky Hard, Red Leather..."
                           class="w-full rounded-xl bg-slate-50 dark:bg-slate-950 border border-slate-200 dark:border-white/10 px-3.5 py-2.5 text-sm text-slate-900 dark:text-white focus:ring-2 focus:ring-amber-500">
                    <datalist id="tournament-ball-types">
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
            </div>
        </div>

        <!-- 2. Teams List -->
        <div class="rounded-3xl bg-white dark:bg-[#131b2e] border border-slate-200 dark:border-white/10 p-5 sm:p-6 space-y-3 shadow-sm">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <div>
                    <h3 class="text-sm font-black uppercase tracking-wider text-indigo-400">2. Participating Teams (<span x-text="teamCount()"></span>)</h3>
                    <p class="text-[11px] text-slate-500 dark:text-slate-400">Ek line me ek team ya comma (,) se alag likhein (2 se 24 teams)</p>
                </div>
                <div class="flex flex-wrap items-center gap-2">
                    <button type="button" @click="loadIplPreset()" class="px-2.5 py-1 rounded-lg bg-indigo-500/15 hover:bg-indigo-500/25 text-indigo-400 text-[11px] font-bold transition cursor-pointer">
                        ⚡ Load 10 IPL Teams
                    </button>
                    <button type="button" @click="loadLocalPreset()" class="px-2.5 py-1 rounded-lg bg-emerald-500/15 hover:bg-emerald-500/25 text-emerald-400 text-[11px] font-bold transition cursor-pointer">
                        🏏 Load 8 Local Teams
                    </button>
                </div>
            </div>

            <textarea name="teams_text" rows="5" x-model="teamsText" required
                      placeholder="Team 1&#10;Team 2&#10;Team 3&#10;Team 4"
                      class="w-full rounded-2xl bg-slate-50 dark:bg-slate-950 border border-slate-200 dark:border-white/10 px-4 py-3 text-sm text-slate-900 dark:text-white focus:ring-2 focus:ring-indigo-500"></textarea>
        </div>

        <!-- 3. Overs & Auto Match Timing Calculator -->
        <div class="rounded-3xl bg-white dark:bg-[#131b2e] border border-slate-200 dark:border-white/10 p-5 sm:p-6 space-y-4 shadow-sm">
            <h3 class="text-sm font-black uppercase tracking-wider text-emerald-400">3. Overs & Auto Match Time-Slot Schedule</h3>

            <div class="grid grid-cols-2 sm:grid-cols-5 gap-3">
                <div>
                    <label class="block text-xs font-bold text-slate-600 dark:text-slate-300 mb-1">Overs / Match *</label>
                    <input type="number" name="overs" min="1" max="50" x-model.number="overs" required
                           class="w-full rounded-xl bg-slate-50 dark:bg-slate-950 border border-slate-200 dark:border-white/10 px-3 py-2 text-sm font-bold text-slate-900 dark:text-white">
                </div>

                <div>
                    <label class="block text-xs font-bold text-slate-600 dark:text-slate-300 mb-1">Start Date *</label>
                    <input type="date" name="start_date" value="{{ old('start_date', now()->toDateString()) }}" required
                           class="w-full rounded-xl bg-slate-50 dark:bg-slate-950 border border-slate-200 dark:border-white/10 px-3 py-2 text-sm text-slate-900 dark:text-white">
                </div>

                <div>
                    <label class="block text-xs font-bold text-slate-600 dark:text-slate-300 mb-1">First Match Time *</label>
                    <input type="time" name="daily_start_time" x-model="startTime" required
                           class="w-full rounded-xl bg-slate-50 dark:bg-slate-950 border border-slate-200 dark:border-white/10 px-3 py-2 text-sm text-slate-900 dark:text-white">
                </div>

                <div>
                    <label class="block text-xs font-bold text-slate-600 dark:text-slate-300 mb-1">Matches / Day *</label>
                    <input type="number" name="matches_per_day" min="1" max="20" x-model.number="matchesPerDay" required
                           class="w-full rounded-xl bg-slate-50 dark:bg-slate-950 border border-slate-200 dark:border-white/10 px-3 py-2 text-sm text-slate-900 dark:text-white">
                </div>

                <div>
                    <label class="block text-xs font-bold text-slate-600 dark:text-slate-300 mb-1">Break (Mins)</label>
                    <input type="number" name="break_mins" min="0" max="180" x-model.number="breakMins"
                           class="w-full rounded-xl bg-slate-50 dark:bg-slate-950 border border-slate-200 dark:border-white/10 px-3 py-2 text-sm text-slate-900 dark:text-white">
                </div>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 items-center">
                <div>
                    <label class="block text-xs font-bold text-slate-600 dark:text-slate-300 mb-1">Match Duration (Mins — Optional Auto)</label>
                    <input type="number" name="match_duration_mins" min="15" max="600" x-model="customDuration"
                           :placeholder="'Auto from ' + overs + ' overs: ' + effectiveDuration() + ' mins'"
                           class="w-full rounded-xl bg-slate-50 dark:bg-slate-950 border border-slate-200 dark:border-white/10 px-3 py-2 text-sm text-slate-900 dark:text-white">
                </div>

                <div class="p-3 rounded-2xl bg-emerald-500/10 border border-emerald-500/20 text-xs">
                    <div class="font-bold text-emerald-400">⏱️ Auto Day-1 Schedule Preview (<span x-text="effectiveDuration()"></span>m match + <span x-text="breakMins"></span>m break):</div>
                    <div class="text-slate-700 dark:text-slate-200 font-mono text-[11px] mt-1" x-text="previewSlots()"></div>
                </div>
            </div>
        </div>

        <!-- 4. Custom Tournament Prizes & Awards -->
        <div class="rounded-3xl bg-white dark:bg-[#131b2e] border border-slate-200 dark:border-white/10 p-5 sm:p-6 space-y-4 shadow-sm">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <div>
                    <h3 class="text-sm font-black uppercase tracking-wider text-rose-400">4. Awards, Man of the Match & Custom Prizes</h3>
                    <p class="text-[11px] text-slate-500 dark:text-slate-400">Best Fielder, Best Bowler, Orange Cap, Cash Prizes ya apni marzi ka koi bhi award add karein</p>
                </div>
                <button type="button" @click="addAward()" class="px-3 py-1.5 rounded-xl bg-rose-500/15 hover:bg-rose-500/25 text-rose-400 text-xs font-black transition cursor-pointer">
                    + Add Custom Prize
                </button>
            </div>

            <div class="space-y-2.5">
                <template x-for="(award, idx) in awards" :key="idx">
                    <div class="grid grid-cols-1 sm:grid-cols-12 gap-2 items-center">
                        <input type="text" name="awards_title[]" x-model="award.title" placeholder="Award Title (e.g. Best Fielder)"
                               class="sm:col-span-5 rounded-xl bg-slate-50 dark:bg-slate-950 border border-slate-200 dark:border-white/10 px-3 py-2 text-xs text-slate-900 dark:text-white">
                        <input type="text" name="awards_prize[]" x-model="award.prize" placeholder="Prize / Reward (e.g. ₹2,100 + Trophy)"
                               class="sm:col-span-6 rounded-xl bg-slate-50 dark:bg-slate-950 border border-slate-200 dark:border-white/10 px-3 py-2 text-xs text-slate-900 dark:text-white">
                        <button type="button" @click="removeAward(idx)" class="sm:col-span-1 py-2 rounded-xl bg-slate-100 dark:bg-white/5 hover:bg-rose-50 dark:hover:bg-rose-500/20 text-slate-500 dark:text-slate-400 hover:text-rose-600 dark:hover:text-rose-400 text-xs font-bold cursor-pointer">
                            ✕
                        </button>
                    </div>
                </template>
            </div>

            <div>
                <label class="block text-xs font-bold text-slate-600 dark:text-slate-300 mb-1">Tournament Rules / Notes (Optional)</label>
                <textarea name="rules_notes" rows="2" placeholder="e.g. Super Over in case of tie. Powerplay first 2 overs. 15 mins reporting time before match."
                          class="w-full rounded-xl bg-slate-50 dark:bg-slate-950 border border-slate-200 dark:border-white/10 px-3 py-2 text-xs text-slate-900 dark:text-white">{{ old('rules_notes') }}</textarea>
            </div>
        </div>

        <!-- 5. Tournament Sponsors (Shown on Fixtures, PDF & Live Scorecard) -->
        <div class="rounded-3xl bg-white dark:bg-[#131b2e] border border-slate-200 dark:border-white/10 p-5 sm:p-6 space-y-4 shadow-sm">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <div>
                    <h3 class="text-sm font-black uppercase tracking-wider text-amber-500">5. Tournament Sponsors & Partners (Optional)</h3>
                    <p class="text-[11px] text-slate-500 dark:text-slate-400">Add Title Sponsor / Powered By — automatically displays on Fixture Sheet, PDF & Match Live Scorecard</p>
                </div>
                <button type="button" @click="addSponsor()" class="px-3 py-1.5 rounded-xl bg-amber-500/15 hover:bg-amber-500/25 text-amber-400 text-xs font-black transition cursor-pointer">
                    + Add Sponsor
                </button>
            </div>

            <div class="space-y-2.5">
                <template x-for="(sp, idx) in sponsors" :key="idx">
                    <div class="grid grid-cols-1 sm:grid-cols-12 gap-2 items-center">
                        <input type="text" name="sponsors_name[]" x-model="sp.name" placeholder="Sponsor Name (e.g. Sharma Sports)"
                               class="sm:col-span-3 rounded-xl bg-slate-50 dark:bg-slate-950 border border-slate-200 dark:border-white/10 px-3 py-2 text-xs text-slate-900 dark:text-white">
                        <input type="text" name="sponsors_tier[]" x-model="sp.tier" placeholder="Role (e.g. Title Sponsor)"
                               class="sm:col-span-3 rounded-xl bg-slate-50 dark:bg-slate-950 border border-slate-200 dark:border-white/10 px-3 py-2 text-xs text-slate-900 dark:text-white">
                        <input type="url" name="sponsors_logo[]" x-model="sp.logo_url" placeholder="Logo URL (optional)"
                               class="sm:col-span-3 rounded-xl bg-slate-50 dark:bg-slate-950 border border-slate-200 dark:border-white/10 px-3 py-2 text-xs text-slate-900 dark:text-white">
                        <input type="text" name="sponsors_link[]" x-model="sp.link_url" placeholder="Website / Insta Link (optional)"
                               class="sm:col-span-2 rounded-xl bg-slate-50 dark:bg-slate-950 border border-slate-200 dark:border-white/10 px-3 py-2 text-xs text-slate-900 dark:text-white">
                        <button type="button" @click="removeSponsor(idx)" class="sm:col-span-1 py-2 rounded-xl bg-slate-100 dark:bg-white/5 hover:bg-rose-50 dark:hover:bg-rose-500/20 text-slate-500 dark:text-slate-400 hover:text-rose-600 dark:hover:text-rose-400 text-xs font-bold cursor-pointer">
                            ✕
                        </button>
                    </div>
                </template>
            </div>
        </div>

        <div class="flex justify-end gap-3">
            <a href="{{ route('tournaments.index') }}" class="px-5 py-3 rounded-xl bg-slate-200 dark:bg-white/10 text-slate-700 dark:text-slate-300 font-bold text-xs">Cancel</a>
            <button type="submit" class="px-6 py-3 rounded-xl bg-gradient-to-r from-amber-500 to-orange-600 hover:from-amber-400 hover:to-orange-500 text-slate-950 font-black text-sm shadow-xl shadow-amber-500/25 transition cursor-pointer">
                🏆 Generate Fixtures & Create Tournament →
            </button>
        </div>
    </form>
</div>
@endsection
