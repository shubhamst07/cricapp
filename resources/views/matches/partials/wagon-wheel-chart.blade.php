<!-- Live Interactive Wagon-Wheel Chart & Zone Breakdown -->
<div x-data="{
        wwInning: 'all',
        wwBatter: 'all',
        wwFilter: 'all',
        getShots() {
            const raw = (typeof this.getWagonWheelData === 'function')
                ? this.getWagonWheelData()
                : (Array.isArray(window.__cricWagonWheel) ? window.__cricWagonWheel : []);
            return (Array.isArray(raw) ? raw : []).filter(s => s && (s.shot_zone || s.shot_angle !== undefined));
        },
        filteredShots() {
            return this.getShots().filter(s => {
                if (this.wwInning !== 'all' && Number(s.inning || 1) !== Number(this.wwInning)) return false;
                if (this.wwBatter !== 'all' && String(s.striker || '') !== String(this.wwBatter)) return false;
                const r = Number(s.runs || 0);
                if (this.wwFilter === 'boundaries' && r !== 4 && r !== 6) return false;
                if (this.wwFilter === 'running' && (r < 1 || r > 3)) return false;
                return true;
            });
        },
        batterOptions() {
            const set = new Set();
            this.getShots()
                .filter(s => this.wwInning === 'all' || Number(s.inning || 1) === Number(this.wwInning))
                .forEach(s => { if (s.striker) set.add(String(s.striker)); });
            return Array.from(set);
        },
        shotCoords(s) {
            const angleDeg = Number(s.shot_angle ?? 180);
            const dist = Math.max(0.22, Math.min(0.96, Number(s.shot_distance ?? 0.6)));
            const rad = ((angleDeg - 90) * Math.PI) / 180;
            const r = 144;
            return {
                x: Math.round((160 + Math.cos(rad) * r * dist) * 10) / 10,
                y: Math.round((160 + Math.sin(rad) * r * dist) * 10) / 10
            };
        },
        shotColor(s) {
            if (s.badge_type === 'wicket' || s.badge === 'W') return '#f43f5e';
            const r = Number(s.runs || 0);
            if (r >= 6) return '#a855f7';
            if (r === 4) return '#f59e0b';
            if (r === 3) return '#14b8a6';
            if (r === 2) return '#10b981';
            if (r === 1) return '#38bdf8';
            return '#94a3b8';
        },
        zoneSummary() {
            const labels = {
                scoop: 'Scoop / Behind',
                fine_leg: 'Fine Leg',
                deep_square: 'Square Leg',
                midwicket: 'Mid-Wicket',
                long_on: 'Long-On',
                straight: 'Straight',
                long_off: 'Long-Off',
                cover: 'Covers',
                point: 'Point',
                third_man: 'Third Man'
            };
            const map = {};
            let totalRuns = 0;
            this.filteredShots().forEach(s => {
                const k = String(s.shot_zone || 'straight');
                const r = Number(s.runs || 0);
                if (!map[k]) map[k] = { key: k, label: labels[k] || s.shot || k, runs: 0, balls: 0, fours: 0, sixes: 0 };
                map[k].runs += r;
                map[k].balls += 1;
                if (r === 4) map[k].fours += 1;
                if (r >= 6) map[k].sixes += 1;
                totalRuns += r;
            });
            return Object.values(map)
                .map(z => ({ ...z, pct: totalRuns > 0 ? Math.round((z.runs / totalRuns) * 100) : 0 }))
                .sort((a, b) => b.runs - a.runs || b.balls - a.balls);
        },
        totals() {
            const list = this.filteredShots();
            return {
                balls: list.length,
                runs: list.reduce((a, b) => a + (Number(b.runs) || 0), 0),
                fours: list.filter(b => Number(b.runs) === 4).length,
                sixes: list.filter(b => Number(b.runs) >= 6).length
            };
        }
     }"
     class="rounded-3xl bg-white dark:bg-[#131b2e] border border-slate-200 dark:border-white/10 p-4 sm:p-5 shadow-sm dark:shadow-xl space-y-4">

    <div class="flex flex-wrap items-center justify-between gap-2">
        <div>
            <h3 class="font-black text-sm sm:text-base text-slate-900 dark:text-white flex items-center gap-2">
                <span>🎯</span>
                <span>Live Wagon-Wheel Analytics</span>
            </h3>
            <p class="text-[11px] text-slate-500 dark:text-slate-400">Shot direction rays, boundary zones &amp; run distribution</p>
        </div>
        <div class="flex flex-wrap items-center gap-1.5 text-[11px]">
            <select x-model="wwInning" class="px-2.5 py-1 rounded-xl bg-slate-100 dark:bg-slate-900 border border-slate-200 dark:border-white/10 font-bold text-slate-800 dark:text-slate-200">
                <option value="all">All Innings</option>
                <option value="1">1st Innings</option>
                <option value="2">2nd Innings</option>
            </select>
            <select x-model="wwBatter" class="px-2.5 py-1 rounded-xl bg-slate-100 dark:bg-slate-900 border border-slate-200 dark:border-white/10 font-bold text-slate-800 dark:text-slate-200 max-w-[140px]">
                <option value="all">All Batters</option>
                <template x-for="b in batterOptions()" :key="'wwb-' + b">
                    <option :value="b" x-text="b"></option>
                </template>
            </select>
            <select x-model="wwFilter" class="px-2.5 py-1 rounded-xl bg-slate-100 dark:bg-slate-900 border border-slate-200 dark:border-white/10 font-bold text-slate-800 dark:text-slate-200">
                <option value="all">All Shots</option>
                <option value="boundaries">4s &amp; 6s Only</option>
                <option value="running">1s, 2s &amp; 3s</option>
            </select>
        </div>
    </div>

    <div class="grid grid-cols-1 md:grid-cols-12 gap-4 items-center">
        <!-- SVG Ground -->
        <div class="md:col-span-5 flex flex-col items-center">
            <svg viewBox="0 0 320 320" class="w-full max-w-[260px] aspect-square drop-shadow-xl select-none">
                <circle cx="160" cy="160" r="154" fill="#064e3b" stroke="#10b981" stroke-width="2.5" />
                <circle cx="160" cy="160" r="144" fill="#047857" />
                <circle cx="160" cy="160" r="74" fill="none" stroke="rgba(255,255,255,0.28)" stroke-width="1.2" stroke-dasharray="4 4" />
                <rect x="150" y="130" width="20" height="60" rx="4" fill="#fde68a" stroke="#d97706" stroke-width="1" />
                <circle cx="160" cy="136" r="3" fill="#dc2626" />

                <!-- Shot Rays -->
                <template x-for="(s, idx) in filteredShots()" :key="'ray-' + (s.id || idx)">
                    <g>
                        <line x1="160" y1="142"
                              :x2="shotCoords(s).x"
                              :y2="shotCoords(s).y"
                              :stroke="shotColor(s)"
                              :stroke-width="Number(s.runs || 0) >= 4 ? 3 : 2"
                              stroke-linecap="round"
                              stroke-opacity="0.92">
                            <title x-text="(s.striker || 'Batter') + ' • ' + (s.badge || s.runs) + ' (' + (s.shot || s.shot_zone) + ')'"></title>
                        </line>
                        <circle :cx="shotCoords(s).x" :cy="shotCoords(s).y"
                                :r="Number(s.runs || 0) >= 4 ? 4 : 2.8"
                                :fill="shotColor(s)" />
                    </g>
                </template>
            </svg>

            <!-- Legend -->
            <div class="flex flex-wrap items-center justify-center gap-2.5 mt-2 text-[10px] font-bold text-slate-600 dark:text-slate-300">
                <span class="inline-flex items-center gap-1"><span class="w-2.5 h-2.5 rounded-full bg-sky-400"></span>1</span>
                <span class="inline-flex items-center gap-1"><span class="w-2.5 h-2.5 rounded-full bg-emerald-500"></span>2</span>
                <span class="inline-flex items-center gap-1"><span class="w-2.5 h-2.5 rounded-full bg-teal-500"></span>3</span>
                <span class="inline-flex items-center gap-1"><span class="w-2.5 h-2.5 rounded-full bg-amber-500"></span>4</span>
                <span class="inline-flex items-center gap-1"><span class="w-2.5 h-2.5 rounded-full bg-purple-500"></span>6</span>
                <span class="inline-flex items-center gap-1"><span class="w-2.5 h-2.5 rounded-full bg-rose-500"></span>W</span>
            </div>
        </div>

        <!-- Stats & Zone Run Breakdown -->
        <div class="md:col-span-7 space-y-3">
            <div class="grid grid-cols-4 gap-2 text-center">
                <div class="p-2 rounded-xl bg-slate-50 dark:bg-slate-900 border border-slate-200 dark:border-white/10">
                    <div class="text-[10px] font-bold text-slate-500 uppercase">Shots</div>
                    <div class="font-black text-base font-mono text-slate-900 dark:text-white" x-text="totals().balls"></div>
                </div>
                <div class="p-2 rounded-xl bg-slate-50 dark:bg-slate-900 border border-slate-200 dark:border-white/10">
                    <div class="text-[10px] font-bold text-slate-500 uppercase">Runs</div>
                    <div class="font-black text-base font-mono text-emerald-600 dark:text-emerald-400" x-text="totals().runs"></div>
                </div>
                <div class="p-2 rounded-xl bg-slate-50 dark:bg-slate-900 border border-slate-200 dark:border-white/10">
                    <div class="text-[10px] font-bold text-slate-500 uppercase">4s</div>
                    <div class="font-black text-base font-mono text-amber-500" x-text="totals().fours"></div>
                </div>
                <div class="p-2 rounded-xl bg-slate-50 dark:bg-slate-900 border border-slate-200 dark:border-white/10">
                    <div class="text-[10px] font-bold text-slate-500 uppercase">6s</div>
                    <div class="font-black text-base font-mono text-purple-500" x-text="totals().sixes"></div>
                </div>
            </div>

            <div x-show="zoneSummary().length === 0" class="p-4 rounded-2xl bg-slate-50 dark:bg-slate-900/60 border border-dashed border-slate-300 dark:border-white/10 text-center text-xs text-slate-500 dark:text-slate-400">
                No Wagon-Wheel shots recorded yet. Tap runs during scoring and pick a ground zone to plot live shot rays!
            </div>

            <div x-show="zoneSummary().length > 0" class="space-y-2 max-h-56 overflow-y-auto pr-1">
                <template x-for="z in zoneSummary()" :key="'zsum-' + z.key">
                    <div class="space-y-1">
                        <div class="flex items-center justify-between text-xs">
                            <span class="font-bold text-slate-800 dark:text-slate-200" x-text="z.label"></span>
                            <span class="font-mono text-[11px] text-slate-500 dark:text-slate-400" x-text="z.runs + 'r (' + z.pct + '%) • ' + z.balls + 'b' + (z.fours ? ' • ' + z.fours + '×4' : '') + (z.sixes ? ' • ' + z.sixes + '×6' : '')"></span>
                        </div>
                        <div class="w-full h-2 rounded-full bg-slate-100 dark:bg-slate-800 overflow-hidden">
                            <div class="h-full rounded-full bg-gradient-to-r from-emerald-500 to-amber-400 transition-all duration-300"
                                 :style="'width: ' + Math.max(6, z.pct) + '%'"></div>
                        </div>
                    </div>
                </template>
            </div>
        </div>
    </div>
</div>
