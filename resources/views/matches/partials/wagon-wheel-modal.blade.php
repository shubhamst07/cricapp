@php
    $groundZones = array_values(\App\Support\CricketWagonWheel::zones());
    $cx = 160;
    $cy = 160;
    $r = 148;
@endphp

<!-- 5-Second Interactive Cricket Ground Wagon-Wheel Popup -->
<div x-cloak x-show="wagonModalOpen"
     class="fixed inset-0 z-[70] flex items-center justify-center p-3 sm:p-4 bg-black/80 backdrop-blur-md"
     x-transition:enter="transition ease-out duration-150"
     x-transition:enter-start="opacity-0 scale-95"
     x-transition:enter-end="opacity-100 scale-100">
    <div class="relative w-full max-w-sm rounded-3xl bg-white dark:bg-slate-900 border border-emerald-500/40 shadow-2xl p-4 space-y-3 text-slate-900 dark:text-slate-100"
         @click.away="skipWagonWheel()">

        <!-- Header + 5s Countdown -->
        <div class="flex items-center justify-between gap-2">
            <div class="min-w-0">
                <div class="text-[10px] font-black uppercase tracking-wider text-emerald-600 dark:text-emerald-400">
                    🧭 Tap Shot Direction on Ground
                </div>
                <div class="text-sm font-black text-slate-900 dark:text-white truncate">
                    <span x-text="wagonPendingLabel"></span>
                    <span class="text-xs font-mono text-amber-600 dark:text-amber-300 ml-1" x-text="'(' + wagonSecondsLeft + 's)'"></span>
                </div>
            </div>
            <button type="button" @click="skipWagonWheel()"
                    class="px-3 py-1.5 rounded-xl bg-slate-100 dark:bg-white/10 hover:bg-slate-200 dark:hover:bg-white/20 text-xs font-bold text-slate-700 dark:text-slate-200 cursor-pointer shrink-0">
                Skip ➔
            </button>
        </div>

        <!-- RHB / LHB Batter Orientation Toggle -->
        <div class="flex items-center justify-between gap-2 text-[11px]">
            <span class="text-slate-500 dark:text-slate-400 font-bold">Batter Stance:</span>
            <div class="inline-flex rounded-xl bg-slate-100 dark:bg-slate-800 p-0.5 border border-slate-200 dark:border-white/10">
                <button type="button"
                        @click="wagonBattingHand = 'RHB'"
                        :class="(wagonBattingHand || 'RHB') === 'RHB' ? 'bg-emerald-500 text-slate-950 font-black shadow-sm' : 'text-slate-600 dark:text-slate-300 font-bold'"
                        class="px-2.5 py-1 rounded-lg transition cursor-pointer">
                    Right-Hand (RHB)
                </button>
                <button type="button"
                        @click="wagonBattingHand = 'LHB'"
                        :class="wagonBattingHand === 'LHB' ? 'bg-amber-500 text-slate-950 font-black shadow-sm' : 'text-slate-600 dark:text-slate-300 font-bold'"
                        class="px-2.5 py-1 rounded-lg transition cursor-pointer">
                    Left-Hand (LHB)
                </button>
            </div>
        </div>

        <!-- 5s Visual Progress Bar -->
        <div class="w-full h-1.5 rounded-full bg-slate-200 dark:bg-slate-800 overflow-hidden">
            <div class="h-full bg-gradient-to-r from-emerald-400 to-amber-400 transition-all duration-1000 ease-linear"
                 :style="'width: ' + (wagonSecondsLeft * 20) + '%'"></div>
        </div>

        <!-- 360° Clickable Cricket Ground SVG -->
        <div class="flex flex-col items-center">
            <div class="flex items-center justify-between w-full px-2 text-[10px] font-black uppercase tracking-widest text-slate-500 dark:text-slate-400 mb-1">
                <span :class="wagonBattingHand === 'LHB' ? 'text-rose-600 dark:text-rose-400' : 'text-sky-600 dark:text-sky-400'"
                      x-text="wagonBattingHand === 'LHB' ? '← LEG SIDE' : '← OFF SIDE'"></span>
                <span class="text-slate-500 text-[9px]">KEEPER</span>
                <span :class="wagonBattingHand === 'LHB' ? 'text-sky-600 dark:text-sky-400' : 'text-rose-600 dark:text-rose-400'"
                      x-text="wagonBattingHand === 'LHB' ? 'OFF SIDE →' : 'LEG SIDE →'"></span>
            </div>

            <svg viewBox="0 0 320 320" class="w-full max-w-[290px] aspect-square select-none drop-shadow-xl">
                <!-- Outer Stadium Grass -->
                <circle cx="160" cy="160" r="154" fill="#064e3b" stroke="#10b981" stroke-width="2.5" />
                <circle cx="160" cy="160" r="148" fill="#047857" />

                <!-- 10 Clickable Field Wedges (Symmetrically mirrored for LHB) -->
                @foreach($groundZones as $idx => $z)
                    @php
                        $a1 = deg2rad($z['start'] - 90);
                        $a2 = deg2rad($z['end'] - 90);
                        $x1 = round($cx + $r * cos($a1), 2);
                        $y1 = round($cy + $r * sin($a1), 2);
                        $x2 = round($cx + $r * cos($a2), 2);
                        $y2 = round($cy + $r * sin($a2), 2);
                        $fill = ($idx % 2 === 0) ? '#065f46' : '#047857';
                        $lxFlipped = 320 - $z['lx'];
                    @endphp
                    <g @click="pickWagonZone('{{ $z['key'] }}', $event)" class="cursor-pointer group">
                        <path d="M {{ $cx }} {{ $cy }} L {{ $x1 }} {{ $y1 }} A {{ $r }} {{ $r }} 0 0 1 {{ $x2 }} {{ $y2 }} Z"
                              fill="{{ $fill }}"
                              stroke="rgba(255,255,255,0.22)"
                              stroke-width="1"
                              class="hover:fill-amber-500/80 transition-colors duration-100" />
                        <text :x="wagonBattingHand === 'LHB' ? {{ $lxFlipped }} : {{ $z['lx'] }}"
                              y="{{ $z['ly'] }}"
                              text-anchor="middle" dominant-baseline="middle"
                              fill="#ecfdf5" font-size="10" font-weight="800"
                              class="pointer-events-none">{{ $z['short'] }}</text>
                    </g>
                @endforeach

                <!-- Inner 30-Yard Circle -->
                <circle cx="160" cy="160" r="76" fill="none" stroke="rgba(255,255,255,0.35)" stroke-width="1.2" stroke-dasharray="4 4" class="pointer-events-none" />

                <!-- Center Pitch Strip -->
                <rect x="148" y="128" width="24" height="64" rx="4" fill="#fde68a" stroke="#d97706" stroke-width="1.2" class="pointer-events-none" />
                <line x1="152" y1="136" x2="168" y2="136" stroke="#78350f" stroke-width="1.5" class="pointer-events-none" />
                <line x1="152" y1="184" x2="168" y2="184" stroke="#78350f" stroke-width="1.5" class="pointer-events-none" />
                <circle cx="160" cy="134" r="3" fill="#dc2626" class="pointer-events-none" />
            </svg>

            <div class="text-[10px] font-bold text-slate-400 mt-1 text-center">
                Tap exact ground spot for Wagon-Wheel &amp; accurate commentary.
            </div>
        </div>
    </div>
</div>

<script>
window.CricWagonWheel = window.CricWagonWheel || {
    extractClickCoords(ev, zoneKey, battingHand) {
        const hand = (battingHand === 'LHB') ? 'LHB' : 'RHB';
        const fallbackAngles = {
            scoop: 0, fine_leg: 36, deep_square: 72, midwicket: 108, long_on: 144,
            straight: 180, long_off: 216, cover: 252, point: 288, third_man: 324
        };
        let angle = fallbackAngles[zoneKey] ?? 180;
        if (hand === 'LHB' && angle !== 0 && angle !== 180) angle = 360 - angle;
        let distance = 0.65;
        try {
            const svg = ev?.currentTarget?.ownerSVGElement || ev?.target?.closest('svg');
            if (svg && typeof ev.clientX === 'number') {
                const rect = svg.getBoundingClientRect();
                if (rect.width > 0 && rect.height > 0) {
                    const vx = ((ev.clientX - rect.left) / rect.width) * 320;
                    const vy = ((ev.clientY - rect.top) / rect.height) * 320;
                    const dx = vx - 160;
                    const dy = vy - 160;
                    let deg = (Math.atan2(dy, dx) * 180) / Math.PI + 90;
                    deg = ((deg % 360) + 360) % 360;
                    angle = Math.round(deg * 10) / 10;
                    distance = Math.max(0.24, Math.min(0.96, Math.round((Math.hypot(dx, dy) / 148) * 100) / 100));
                }
            }
        } catch (e) {}
        return { shot: zoneKey, shot_angle: angle, shot_distance: distance, batting_hand: hand };
    }
};
</script>
