<!-- Broadcast Tutorial Modal (Reusable across Broadcast Studio, Director & Camera) -->
<div x-data="{ open: false, tab: '{{ $defaultTab ?? 'multi' }}', openedAt: 0 }"
     @open-broadcast-tutorial.window="openedAt = Date.now(); open = true; if ($event.detail && $event.detail.tab) tab = $event.detail.tab;"
     @keydown.escape.window="open = false"
     x-cloak
     x-show="open"
     class="fixed inset-0 z-[70] overflow-y-auto flex items-center justify-center p-3 sm:p-4 bg-black/75 backdrop-blur-md">
    <div class="relative w-full max-w-2xl bg-white dark:bg-slate-900 border border-slate-200 dark:border-white/15 rounded-3xl shadow-2xl overflow-hidden text-slate-900 dark:text-slate-100 my-auto max-h-[92vh] flex flex-col"
         @click.away="if (Date.now() - openedAt > 150) open = false">

        <!-- Modal Header -->
        <div class="px-5 py-4 bg-slate-50 dark:bg-slate-950/80 border-b border-slate-200 dark:border-white/10 flex items-center justify-between gap-3 shrink-0">
            <div class="flex items-center gap-2.5 min-w-0">
                <span class="w-9 h-9 rounded-xl bg-amber-500 text-slate-950 font-black flex items-center justify-center text-lg shrink-0 shadow">📖</span>
                <div class="min-w-0">
                    <h3 class="font-black text-base sm:text-lg text-slate-900 dark:text-white leading-tight truncate">How to Start Live Broadcast</h3>
                    <p class="text-[11px] text-slate-500 dark:text-slate-400 truncate">Step-by-step guide: Camera link, Director Studio, Sponsor &amp; Viewer link</p>
                </div>
            </div>
            <button type="button" @click="open = false" class="p-2 rounded-xl bg-slate-200/70 hover:bg-slate-300 dark:bg-white/10 dark:hover:bg-white/20 text-slate-700 dark:text-white font-bold text-xs shrink-0 cursor-pointer">✕</button>
        </div>

        <!-- Mode Tabs -->
        <div class="px-5 pt-3 pb-2 border-b border-slate-200 dark:border-white/10 flex items-center gap-2 overflow-x-auto shrink-0">
            <button type="button"
                    @click="tab = 'multi'"
                    :class="tab === 'multi' ? 'bg-indigo-600 text-white shadow-md' : 'bg-slate-100 dark:bg-white/5 text-slate-700 dark:text-slate-300 hover:bg-slate-200 dark:hover:bg-white/10'"
                    class="px-3.5 py-2 rounded-xl text-xs font-black whitespace-nowrap transition cursor-pointer">
                🎬 Multi-Camera OB-Van (Recommended)
            </button>
            <button type="button"
                    @click="tab = 'single'"
                    :class="tab === 'single' ? 'bg-rose-600 text-white shadow-md' : 'bg-slate-100 dark:bg-white/5 text-slate-700 dark:text-slate-300 hover:bg-slate-200 dark:hover:bg-white/10'"
                    class="px-3.5 py-2 rounded-xl text-xs font-black whitespace-nowrap transition cursor-pointer">
                📱 Single Phone / YouTube Live
            </button>
        </div>

        <!-- Scrollable Content -->
        <div class="p-5 overflow-y-auto space-y-4 text-xs sm:text-sm leading-relaxed">
            <!-- TAB 1: Multi-Camera OB-Van -->
            <div x-show="tab === 'multi'" class="space-y-3">
                <div class="p-3.5 rounded-2xl bg-indigo-500/10 border border-indigo-500/25 flex items-start gap-3">
                    <span class="w-7 h-7 rounded-lg bg-indigo-600 text-white font-black text-xs flex items-center justify-center shrink-0">1</span>
                    <div>
                        <div class="font-black text-slate-900 dark:text-white">Director Studio kholein (Laptop / Control Phone)</div>
                        <p class="text-xs text-slate-600 dark:text-slate-300 mt-0.5">Apne match ke Broadcast page par <strong class="text-indigo-600 dark:text-indigo-300">🎬 Director Studio</strong> button par click karein (match organizer login zaroori hai). Yahan se aap sab cameras, scoreboard, graphics aur replay control karenge.</p>
                    </div>
                </div>

                <div class="p-3.5 rounded-2xl bg-amber-500/10 border border-amber-500/25 flex items-start gap-3">
                    <span class="w-7 h-7 rounded-lg bg-amber-500 text-slate-950 font-black text-xs flex items-center justify-center shrink-0">2</span>
                    <div>
                        <div class="font-black text-slate-900 dark:text-white">Camera Phones jodein (<span class="text-amber-600 dark:text-amber-300">🔗 Share Cam Link</span>)</div>
                        <p class="text-xs text-slate-600 dark:text-slate-300 mt-0.5">Director header me <strong class="text-amber-600 dark:text-amber-300">🔗 Share Cam Link</strong> dabayein aur link apne cameraman ke phone par WhatsApp/share karein. <strong>Is link par cameraman ko login karne ki zaroorat nahi hoti</strong> (ek ya zyada phones alag-alag angles se jud sakte hain).</p>
                    </div>
                </div>

                <div class="p-3.5 rounded-2xl bg-emerald-500/10 border border-emerald-500/25 flex items-start gap-3">
                    <span class="w-7 h-7 rounded-lg bg-emerald-600 text-white font-black text-xs flex items-center justify-center shrink-0">3</span>
                    <div>
                        <div class="font-black text-slate-900 dark:text-white">Camera Phone par Broadcast Start karein</div>
                        <p class="text-xs text-slate-600 dark:text-slate-300 mt-0.5">Cameraman phone me link khol kar <strong class="text-emerald-600 dark:text-emerald-400">START BROADCAST</strong> dabayein aur Camera/Mic permission <strong>Allow</strong> karein. 2–3 second me video Director ki Multiview screen par live aa jayega.</p>
                    </div>
                </div>

                <div class="p-3.5 rounded-2xl bg-slate-100 dark:bg-white/5 border border-slate-200 dark:border-white/10 flex items-start gap-3">
                    <span class="w-7 h-7 rounded-lg bg-slate-700 text-white font-black text-xs flex items-center justify-center shrink-0">4</span>
                    <div>
                        <div class="font-black text-slate-900 dark:text-white">Angle Switch, Live Score, Sponsor Logo &amp; Replay</div>
                        <p class="text-xs text-slate-600 dark:text-slate-300 mt-0.5">• <strong>Switch Camera:</strong> Multiview me kisi bhi camera card par click karke use <strong>ON AIR</strong> karein.<br>• <strong>Score &amp; Batters:</strong> Quick Ball buttons (0,1,4,6,W) ya <em>Pick from Match Squad</em> use karein.<br>• <strong>Sponsor Logo:</strong> <em>📁 Choose Image from Device</em> se apne phone/laptop ka logo seedha stream par lagayein.<br>• <strong>Replay / DRS:</strong> <em>Save Clip</em> ya <em>Play Live Replay</em> (aur 2 cameras hone par <em>Play 2 Angles Split</em>) chalayein.</p>
                    </div>
                </div>

                <div class="p-3.5 rounded-2xl bg-rose-500/10 border border-rose-500/25 flex items-start gap-3">
                    <span class="w-7 h-7 rounded-lg bg-rose-600 text-white font-black text-xs flex items-center justify-center shrink-0">5</span>
                    <div>
                        <div class="font-black text-slate-900 dark:text-white">Audience ko <span class="text-emerald-600 dark:text-emerald-400">📺 Live Link</span> share karein</div>
                        <p class="text-xs text-slate-600 dark:text-slate-300 mt-0.5">Director header me <strong class="text-emerald-600 dark:text-emerald-400">📺 Live Link</strong> (<code class="px-1 py-0.5 rounded bg-black/20 text-[11px]">/live/match-...</code>) copy karke WhatsApp group / spectators ko bhejein. Viewers <strong>bina login kiye</strong> live video, scoreboard aur replays dekh sakte hain.</p>
                    </div>
                </div>
            </div>

            <!-- TAB 2: Single Phone / YouTube -->
            <div x-show="tab === 'single'" class="space-y-3">
                <div class="p-3.5 rounded-2xl bg-rose-500/10 border border-rose-500/25 flex items-start gap-3">
                    <span class="w-7 h-7 rounded-lg bg-rose-600 text-white font-black text-xs flex items-center justify-center shrink-0">A</span>
                    <div>
                        <div class="font-black text-slate-900 dark:text-white">Direct Single-Phone Live Studio</div>
                        <p class="text-xs text-slate-600 dark:text-slate-300 mt-0.5">1. Match ke Broadcast page par <strong>📱 Phone Camera</strong> tab select karein.<br>2. Rear Camera &amp; Mic check karke <strong class="text-rose-600 dark:text-rose-400">START LIVE BROADCAST</strong> dabayein.<br>3. Viewers ko match ka Broadcast / Stream link bhejein — live video ke saath neeche TV scoreboard automatic chalega.</p>
                    </div>
                </div>

                <div class="p-3.5 rounded-2xl bg-indigo-500/10 border border-indigo-500/25 flex items-start gap-3">
                    <span class="w-7 h-7 rounded-lg bg-indigo-600 text-white font-black text-xs flex items-center justify-center shrink-0">B</span>
                    <div>
                        <div class="font-black text-slate-900 dark:text-white">YouTube / Facebook Live Embed</div>
                        <p class="text-xs text-slate-600 dark:text-slate-300 mt-0.5">Agar aap YouTube/FB Live kar rahe hain, to <strong>🔴 YouTube / FB</strong> tab par click karke apna live stream URL paste karein. CricApp uske neeche aapka live match scoreboard sync rakhega.</p>
                    </div>
                </div>

                <div class="p-3.5 rounded-2xl bg-amber-500/10 border border-amber-500/25 text-xs text-slate-700 dark:text-slate-300 space-y-1">
                    <div class="font-black text-amber-700 dark:text-amber-300">💡 Quick Checklist (Smooth Streaming ke liye):</div>
                    <div>• Always <strong>HTTPS</strong> (<code class="text-[11px]">https://...</code>) par kholein warna browser camera access block karta hai.</div>
                    <div>• Camera phone ko <strong>Stand / Tripod</strong> par landscape (horizontal) rakhein aur screen auto-lock off rakhein.</div>
                    <div>• Viewers ko <strong>📺 Live Link</strong> (<code class="text-[11px]">/live/...</code>) dein, aur sirf cameramen ko <strong>🔗 Share Cam Link</strong> (<code class="text-[11px]">?cam_key=...</code>) dein.</div>
                </div>
            </div>
        </div>

        <!-- Modal Footer -->
        <div class="px-5 py-3 bg-slate-50 dark:bg-slate-950/80 border-t border-slate-200 dark:border-white/10 flex items-center justify-between gap-2 shrink-0">
            <span class="text-[11px] text-slate-500 dark:text-slate-400">Tip: Director tab open rehne par multi-cam switch aur replay instant chalta hai.</span>
            <button type="button" @click="open = false" class="px-4 py-2 rounded-xl bg-amber-500 hover:bg-amber-400 text-slate-950 font-black text-xs transition cursor-pointer">Got It 👍🏻</button>
        </div>
    </div>
</div>
