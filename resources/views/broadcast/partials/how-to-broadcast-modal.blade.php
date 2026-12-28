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
                        <div class="font-black text-slate-900 dark:text-white">Open Director Studio (Laptop / Control Device)</div>
                        <p class="text-xs text-slate-600 dark:text-slate-300 mt-0.5">On your match broadcast page, click <strong class="text-indigo-600 dark:text-indigo-300">🎬 Director Studio</strong> (match organizer login is required). From here you can control all cameras, scoreboards, graphics, and replays.</p>
                    </div>
                </div>

                <div class="p-3.5 rounded-2xl bg-amber-500/10 border border-amber-500/25 flex items-start gap-3">
                    <span class="w-7 h-7 rounded-lg bg-amber-500 text-slate-950 font-black text-xs flex items-center justify-center shrink-0">2</span>
                    <div>
                        <div class="font-black text-slate-900 dark:text-white">Connect Camera Phones (<span class="text-amber-600 dark:text-amber-300">🔗 Share Cam Link</span>)</div>
                        <p class="text-xs text-slate-600 dark:text-slate-300 mt-0.5">In the Director header, click <strong class="text-amber-600 dark:text-amber-300">🔗 Share Cam Link</strong> and send the URL to your camera operators via WhatsApp or message. <strong>No login is needed on the camera link</strong>, and multiple phones can join from different angles.</p>
                    </div>
                </div>

                <div class="p-3.5 rounded-2xl bg-emerald-500/10 border border-emerald-500/25 flex items-start gap-3">
                    <span class="w-7 h-7 rounded-lg bg-emerald-600 text-white font-black text-xs flex items-center justify-center shrink-0">3</span>
                    <div>
                        <div class="font-black text-slate-900 dark:text-white">Start Broadcasting from Each Camera Phone</div>
                        <p class="text-xs text-slate-600 dark:text-slate-300 mt-0.5">Open the shared link on the camera phone, tap <strong class="text-emerald-600 dark:text-emerald-400">START BROADCAST</strong>, and click <strong>Allow</strong> for camera and microphone permissions. Within 2–3 seconds, the live video feed appears in Director Multiview.</p>
                    </div>
                </div>

                <div class="p-3.5 rounded-2xl bg-slate-100 dark:bg-white/5 border border-slate-200 dark:border-white/10 flex items-start gap-3">
                    <span class="w-7 h-7 rounded-lg bg-slate-700 text-white font-black text-xs flex items-center justify-center shrink-0">4</span>
                    <div>
                        <div class="font-black text-slate-900 dark:text-white">Switch Angles, Live Score, Sponsor Logo &amp; Replay</div>
                        <p class="text-xs text-slate-600 dark:text-slate-300 mt-0.5">• <strong>Switch Camera:</strong> Click any camera card in Multiview to put it <strong>ON AIR</strong>.<br>• <strong>Score &amp; Batters:</strong> Use Quick Ball buttons (0, 1, 4, 6, W) or <em>Pick from Match Squad</em>.<br>• <strong>Sponsor Logo:</strong> Select an image from your device using <em>📁 Choose Image from Device</em> to display it live.<br>• <strong>Replay / DRS:</strong> Click <em>Save Clip</em> or <em>Play Live Replay</em> (or <em>Play 2 Angles Split</em> with 2+ cameras).</p>
                    </div>
                </div>

                <div class="p-3.5 rounded-2xl bg-rose-500/10 border border-rose-500/25 flex items-start gap-3">
                    <span class="w-7 h-7 rounded-lg bg-rose-600 text-white font-black text-xs flex items-center justify-center shrink-0">5</span>
                    <div>
                        <div class="font-black text-slate-900 dark:text-white">Share <span class="text-emerald-600 dark:text-emerald-400">📺 Live Link</span> with Spectators</div>
                        <p class="text-xs text-slate-600 dark:text-slate-300 mt-0.5">Click <strong class="text-emerald-600 dark:text-emerald-400">📺 Live Link</strong> (<code class="px-1 py-0.5 rounded bg-black/20 text-[11px]">/live/match-...</code>) in the Director header and share it with fans. Viewers can watch the live video, scoreboard, and replays <strong>without logging in</strong>.</p>
                    </div>
                </div>
            </div>

            <!-- TAB 2: Single Phone / YouTube -->
            <div x-show="tab === 'single'" class="space-y-3">
                <div class="p-3.5 rounded-2xl bg-rose-500/10 border border-rose-500/25 flex items-start gap-3">
                    <span class="w-7 h-7 rounded-lg bg-rose-600 text-white font-black text-xs flex items-center justify-center shrink-0">A</span>
                    <div>
                        <div class="font-black text-slate-900 dark:text-white">Direct Single-Phone Live Studio</div>
                        <p class="text-xs text-slate-600 dark:text-slate-300 mt-0.5">1. Select the <strong>📱 Phone Camera</strong> tab on your match broadcast page.<br>2. Check your Rear Camera &amp; Mic and tap <strong class="text-rose-600 dark:text-rose-400">START LIVE BROADCAST</strong>.<br>3. Share the Broadcast / Stream link with spectators — the TV scoreboard overlay updates automatically below the video.</p>
                    </div>
                </div>

                <div class="p-3.5 rounded-2xl bg-indigo-500/10 border border-indigo-500/25 flex items-start gap-3">
                    <span class="w-7 h-7 rounded-lg bg-indigo-600 text-white font-black text-xs flex items-center justify-center shrink-0">B</span>
                    <div>
                        <div class="font-black text-slate-900 dark:text-white">YouTube / Facebook Live Embed</div>
                        <p class="text-xs text-slate-600 dark:text-slate-300 mt-0.5">If you are streaming via YouTube or Facebook Live, select the <strong>🔴 YouTube / FB</strong> tab and paste your live stream URL. CricApp will keep your live match scoreboard synchronized below the stream.</p>
                    </div>
                </div>

                <div class="p-3.5 rounded-2xl bg-amber-500/10 border border-amber-500/25 text-xs text-slate-700 dark:text-slate-300 space-y-1">
                    <div class="font-black text-amber-700 dark:text-amber-300">💡 Quick Checklist (For Smooth Streaming):</div>
                    <div>• Always open the studio over <strong>HTTPS</strong> (<code class="text-[11px]">https://...</code>), otherwise browsers block camera access.</div>
                    <div>• Mount the camera phone on a <strong>Stand / Tripod</strong> in landscape mode and turn off screen auto-lock.</div>
                    <div>• Share <strong>📺 Live Link</strong> (<code class="text-[11px]">/live/...</code>) with viewers, and send <strong>🔗 Share Cam Link</strong> (<code class="text-[11px]">?cam_key=...</code>) only to camera operators.</div>
                </div>
            </div>
        </div>

        <!-- Modal Footer -->
        <div class="px-5 py-3 bg-slate-50 dark:bg-slate-950/80 border-t border-slate-200 dark:border-white/10 flex items-center justify-between gap-2 shrink-0">
            <span class="text-[11px] text-slate-500 dark:text-slate-400">Tip: Keep the Director tab open for instant multi-camera switching and live replays.</span>
            <button type="button" @click="open = false" class="px-4 py-2 rounded-xl bg-amber-500 hover:bg-amber-400 text-slate-950 font-black text-xs transition cursor-pointer">Got It 👍🏻</button>
        </div>
    </div>
</div>
