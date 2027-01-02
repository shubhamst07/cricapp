@extends('layouts.broadcast')

@section('title', 'OB-Van Director | CricApp Live')

@section('content')
<!-- OB-Van Style Director Control Room -->
<script src="{{ asset('js/live-restream-compositor.js') }}"></script>
<div x-data="directorControlRoom()" data-room-id="{{ $roomId ?? '' }}" data-auth-token="{{ $authToken ?? '' }}" data-cam-key="{{ $camKey ?? '' }}" class="min-h-screen bg-slate-950 text-white font-mono overflow-x-hidden">
  <!-- Top Bar - Compact, responsive -->
  <header class="fixed top-0 left-0 right-0 z-40 bg-slate-950/95 backdrop-blur border-b border-white/10 px-3 py-2 flex items-center justify-between flex-wrap gap-2 pt-safe-top">
    <div class="flex items-center gap-2 min-w-0 flex-1">
      <h1 class="font-black text-base tracking-wider truncate">🎬 OB-Van Director</h1>
      <span class="px-2 py-1 rounded-full text-[10px] font-bold bg-emerald-500/20 text-emerald-400 border border-emerald-500/30 flex items-center gap-1.5 shrink-0">
        <span class="w-1.5 h-1.5 rounded-full bg-emerald-400 animate-ping"></span>
        LIVE
      </span>
      <span class="px-2 py-1 rounded-full text-[10px] font-bold bg-slate-700 text-slate-300 border border-white/10 shrink-0" x-text="roomId"></span>
    </div>

    <div class="flex items-center gap-2 shrink-0 flex-wrap">
      <!-- Connection Status -->
      <div class="flex items-center gap-1.5 px-2 py-1 rounded-xl bg-slate-800 border border-white/10 hidden sm:flex">
        <span class="w-1.5 h-1.5 rounded-full" :class="isConnected ? 'bg-emerald-400' : 'bg-rose-400'"></span>
        <span class="text-xs font-mono" x-text="isConnected ? 'Connected' : 'Disconnected'"></span>
      </div>

      <!-- Viewer Count -->
      <div class="flex items-center gap-1.5 px-2 py-1 rounded-xl bg-slate-800 border border-white/10">
        <svg class="w-3.5 h-3.5 text-slate-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
          <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" />
          <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7z" />
        </svg>
        <span class="text-xs font-bold" x-text="viewerCount"></span>
      </div>

      <!-- Camera Count -->
      <div class="flex items-center gap-1.5 px-2 py-1 rounded-xl bg-slate-800 border border-white/10">
        <svg class="w-3.5 h-3.5 text-slate-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
          <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 9a2 2 0 012-2h.93a2 2 0 001.664-.89l.812-1.22A2 2 0 0110.07 4h3.86a2 2 0 011.664.89l.812 1.22A2 2 0 0018.07 7H19a2 2 0 012 2v9a2 2 0 01-2 2H5a2 2 0 01-2-2V9z" />
          <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 13a3 3 0 11-6 0 3 3 0 016 0z" />
        </svg>
        <span class="text-xs font-bold" x-text="cameras.length"></span>
      </div>

      <!-- Share Camera & Live Links (Admin/Director) -->
      <button type="button"
              @click="const url = `${window.location.origin}/broadcast/camera/${roomId}${camKey ? '?cam_key=' + encodeURIComponent(camKey) : ''}`; if (navigator.share) { navigator.share({ title: 'Join as Camera Broadcaster', url }).catch(() => {}); } else { navigator.clipboard.writeText(url).then(() => showToast('🔗 Camera Broadcaster link copied!')); }"
              class="px-2.5 py-1.5 rounded-xl bg-amber-500 hover:bg-amber-400 text-slate-950 font-black text-xs transition flex items-center gap-1 cursor-pointer"
              title="Share link to make someone a Camera Broadcaster">
        <span>🔗</span>
        <span class="hidden sm:inline">Share Cam Link</span>
      </button>

      <button type="button"
              @click="const url = `${window.location.origin}/live/${roomId}`; if (navigator.share) { navigator.share({ title: 'Watch Live Match', url }).catch(() => {}); } else { navigator.clipboard.writeText(url).then(() => showToast('📺 Public Live link copied!')); }"
              class="px-2.5 py-1.5 rounded-xl bg-emerald-600 hover:bg-emerald-500 text-white font-black text-xs transition flex items-center gap-1 cursor-pointer"
              title="Share public live stream link">
        <span>📺</span>
        <span class="hidden sm:inline">Live Link</span>
      </button>

      <button type="button"
              @click="$dispatch('open-broadcast-tutorial', { tab: 'multi' })"
              class="px-2.5 py-1.5 rounded-xl bg-slate-800 hover:bg-slate-700 border border-white/15 text-amber-300 font-black text-xs transition flex items-center gap-1 cursor-pointer"
              title="How to Start Multi-Camera Broadcast Tutorial">
        <span>📖</span>
        <span class="hidden sm:inline">Tutorial</span>
      </button>

      <!-- Mobile Menu Toggle -->
      <button @click="showMobileMenu = !showMobileMenu" class="p-2 rounded-xl bg-white/10 hover:bg-white/20 text-white lg:hidden" style="min-width: 44px; min-height: 44px;" aria-label="Menu">
        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24" :class="{ 'rotate-90': showMobileMenu }">
          <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16" />
        </svg>
      </button>
    </div>
  </header>

  <!-- Mobile Sidebar Overlay -->
  <div x-show="showMobileMenu" x-transition.opacity class="fixed inset-0 z-45 bg-black/50 lg:hidden" @click="showMobileMenu = false"></div>
  
  <!-- Mobile Sidebar -->
  <aside x-show="showMobileMenu" x-transition class="fixed top-0 right-0 h-full w-full max-w-sm z-50 bg-slate-950 border-l border-white/10 lg:hidden" @click.outside="showMobileMenu = false">
    <div class="h-full flex flex-col">
      <div class="p-4 border-b border-white/10 flex items-center justify-between">
        <h2 class="font-bold text-lg">Controls</h2>
        <button @click="showMobileMenu = false" class="p-2 rounded-xl hover:bg-white/10">
          <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" /></svg>
        </button>
      </div>
      <div class="flex-1 overflow-y-auto p-4 space-y-4">
        <!-- Audio Mixer Mobile -->
        <div class="rounded-2xl bg-slate-900/75 border border-white/10 p-4">
          <h3 class="font-bold text-lg mb-4 flex items-center gap-2">
            <svg class="w-5 h-5 text-emerald-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
              <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 11a7 7 0 01-7 7m0 0a7 7 0 01-7-7m7 7v4m0 0H8m4 0h4m-4-8a3 3 0 01-3-3V5a3 3 0 116 0v6m0 0H8" />
            </svg>
            Audio Mixer
          </h3>
          <div class="space-y-3">
            <div>
              <label class="flex items-center justify-between text-sm mb-1">
                <span class="text-slate-400">Master</span>
                <span class="font-mono" x-text="audioMixer.master + '%'"></span>
              </label>
              <input type="range" min="0" max="100" step="1" 
                     x-model="audioMixer.master"
                     @change="updateAudioMixer()"
                     class="w-full h-2 bg-slate-800 rounded-lg appearance-none accent-emerald-500 cursor-pointer">
            </div>
            <template x-for="cam in cameras" :key="cam.id">
              <div class="rounded-xl bg-slate-900/50 p-3 border border-white/5">
                <div class="flex items-center gap-2 mb-2 flex-wrap">
                  <span class="px-2 py-1 rounded bg-slate-800 text-xs font-medium text-white" x-text="cam.label"></span>
                  <span class="text-xs text-slate-400" x-text="cam.id === activeCameraId ? '● LIVE' : 'STANDBY'"></span>
                  <span class="ml-auto px-2 py-0.5 rounded-full text-xs"
                        :class="cam.audioEnabled ? 'bg-emerald-500/20 text-emerald-400' : 'bg-rose-500/20 text-rose-400'">
                    <span x-text="cam.audioEnabled ? 'ON' : 'MUTED'"></span>
                  </span>
                </div>
                <div class="flex items-center gap-2">
                  <button @click="toggleCameraAudio(cam.id)" 
                          class="px-3 py-1.5 rounded-lg text-sm font-medium transition min-h-[40px]"
                          :class="cam.audioEnabled ? 'bg-rose-600 hover:bg-rose-500 text-white' : 'bg-emerald-600 hover:bg-emerald-500 text-white'">
                    <span x-text="cam.audioEnabled ? 'Mute' : 'Unmute'"></span>
                  </button>
                  <input type="range" min="0" max="100" step="5"
                         x-model="cam.audioLevel"
                         @change="updateAudioMixer()"
                         class="flex-1 h-2 bg-slate-800 rounded-lg appearance-none accent-amber-500 cursor-pointer">
                  <span class="font-mono text-sm w-10" x-text="cam.audioLevel + '%'"></span>
                </div>
              </div>
            </template>
            <div class="rounded-xl bg-amber-500/10 border border-amber-500/20 p-3">
              <div class="flex items-center gap-2 mb-2">
                <span class="px-2 py-1 rounded bg-amber-600 text-xs font-black text-white">COMMENTARY</span>
                <span class="text-xs text-slate-400">Director microphone</span>
              </div>
              <div class="flex items-center gap-2">
                <button @click="toggleCommentaryMic" 
                        class="px-3 py-2 rounded-lg font-medium transition min-h-[40px]"
                        :class="commentaryMicOn ? 'bg-amber-600 text-white' : 'bg-slate-800 border border-white/10 text-white'">
                  <span x-text="commentaryMicOn ? '🔴 LIVE' : 'Start Commentary'"></span>
                </button>
                <input type="range" min="0" max="100" step="5"
                       x-model="commentaryLevel"
                       @change="updateAudioMixer()"
                       class="flex-1 h-2 bg-slate-800 rounded-lg appearance-none accent-amber-500 cursor-pointer">
                <span class="font-mono text-sm w-10" x-text="commentaryLevel + '%'"></span>
              </div>
            </div>
          </div>
        </div>

        <!-- Scoreboard Mobile -->
        <div class="rounded-2xl bg-slate-900/75 border border-white/10 p-4">
          <div class="flex items-center justify-between mb-4">
            <h3 class="font-bold text-lg flex items-center gap-2">
              <svg class="w-5 h-5 text-blue-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-6 9l2 2 4-4" />
              </svg>
              Live Scoreboard
            </h3>
            <button type="button" @click="syncScoreboardDb()" class="px-2.5 py-1 rounded-lg bg-blue-600/30 hover:bg-blue-600/50 border border-blue-400/30 text-blue-200 text-xs font-bold">🔄 Sync DB</button>
          </div>
          <div class="grid grid-cols-2 gap-2 mb-3">
            <div class="rounded-xl bg-slate-900 p-3">
              <p class="text-xs text-slate-400" x-text="scoreboard.team1.name"></p>
              <p class="font-black text-xl" x-text="scoreboard.team1.runs + '/' + scoreboard.team1.wickets"></p>
              <p class="text-xs text-slate-400" x-text="scoreboard.team1.overs + ' ov'"></p>
            </div>
            <div class="rounded-xl bg-slate-900 p-3">
              <p class="text-xs text-slate-400" x-text="scoreboard.team2.name"></p>
              <p class="font-black text-xl" x-text="scoreboard.team2.runs + '/' + scoreboard.team2.wickets"></p>
              <p class="text-xs text-slate-400" x-text="scoreboard.team2.overs + ' ov'"></p>
            </div>
          </div>
          <div class="grid grid-cols-3 gap-2 mb-3">
            <input type="number" x-model.number="scoreboard.team1.runs" @input.debounce.350ms="updateScoreboard()" @change="updateScoreboard()" class="col-span-2 px-3 py-2 rounded-xl bg-slate-800 border border-white/10 text-white text-center" placeholder="Team 1 Runs">
            <input type="number" x-model.number="scoreboard.team1.wickets" @input.debounce.350ms="updateScoreboard()" @change="updateScoreboard()" class="px-3 py-2 rounded-xl bg-slate-800 border border-white/10 text-white text-center" placeholder="Wkts" max="10">
            <input type="number" x-model.number="scoreboard.team2.runs" @input.debounce.350ms="updateScoreboard()" @change="updateScoreboard()" class="col-span-2 px-3 py-2 rounded-xl bg-slate-800 border border-white/10 text-white text-center" placeholder="Team 2 Runs">
            <input type="number" x-model.number="scoreboard.team2.wickets" @input.debounce.350ms="updateScoreboard()" @change="updateScoreboard()" class="px-3 py-2 rounded-xl bg-slate-800 border border-white/10 text-white text-center" placeholder="Wkts" max="10">
          </div>
          <div class="grid grid-cols-2 gap-2 mb-3">
            <input type="text" x-model="scoreboard.team1.overs" @input.debounce.350ms="updateScoreboard()" @change="updateScoreboard()" class="px-3 py-2 rounded-xl bg-slate-800 border border-white/10 text-white text-center" placeholder="Overs (e.g. 12.4)">
            <input type="text" x-model="scoreboard.team2.overs" @input.debounce.350ms="updateScoreboard()" @change="updateScoreboard()" class="px-3 py-2 rounded-xl bg-slate-800 border border-white/10 text-white text-center" placeholder="Overs">
          </div>
          <div class="grid grid-cols-2 gap-2 mb-3">
            <select x-model="scoreboard.activeInning" @change="handleInningChange()" class="px-3 py-2 rounded-xl bg-slate-800 border border-white/10 text-white text-sm">
              <option value="1">1st Innings</option>
              <option value="2">2nd Innings</option>
            </select>
            <select x-model="scoreboard.matchStatus" @change="updateScoreboard()" class="px-3 py-2 rounded-xl bg-slate-800 border border-white/10 text-white text-sm">
              <option value="scheduled">Scheduled</option>
              <option value="live">Live</option>
              <option value="completed">Completed</option>
              <option value="abandoned">Abandoned</option>
            </select>
          </div>

          <!-- Batters & Bowler Controls -->
          <div class="rounded-xl bg-slate-900/90 border border-white/10 p-2.5 mb-3 space-y-2">
            <div class="flex items-center justify-between">
              <span class="text-[11px] font-bold uppercase tracking-wider text-emerald-400">Batters &amp; Bowler</span>
              <button type="button" @click="swapStrike()" class="px-2 py-0.5 rounded bg-slate-800 hover:bg-slate-700 border border-white/10 text-[11px] text-amber-300 font-bold">⇄ Swap Strike</button>
            </div>
            <div class="grid grid-cols-1 gap-1.5">
              <div class="flex items-center gap-1.5">
                <span class="text-[10px] font-black text-emerald-400 w-10 shrink-0">BAT*</span>
                <input type="text" x-model="scoreboard.striker.player_name" @input.debounce.350ms="updateScoreboard()" @change="updateScoreboard()" placeholder="Striker name" class="flex-1 min-w-0 px-2.5 py-1.5 rounded-lg bg-slate-800 border border-white/10 text-white text-xs">
                <span class="text-[11px] font-mono text-emerald-300 shrink-0" x-text="(scoreboard.striker.runs_scored || 0) + '(' + (scoreboard.striker.balls_faced || 0) + ')'"></span>
              </div>
              <template x-if="battingSquadPlayers().length > 0">
                <select @change="pickPlayerFromSquad('striker', $event.target.value); $event.target.value=''" class="w-full px-2 py-1 rounded-lg bg-slate-800/80 border border-white/10 text-[11px] text-slate-300">
                  <option value="">↳ Pick Striker from Match Squad...</option>
                  <template x-for="p in battingSquadPlayers()" :key="'ms1-' + p.id">
                    <option :value="p.id" x-text="p.player_name + ' (' + p.runs_scored + '/' + p.balls_faced + ')'"></option>
                  </template>
                </select>
              </template>
              <div class="flex items-center gap-1.5">
                <span class="text-[10px] font-bold text-slate-400 w-10 shrink-0">BAT 2</span>
                <input type="text" x-model="scoreboard.nonStriker.player_name" @input.debounce.350ms="updateScoreboard()" @change="updateScoreboard()" placeholder="Non-striker name" class="flex-1 min-w-0 px-2.5 py-1.5 rounded-lg bg-slate-800 border border-white/10 text-white text-xs">
                <span class="text-[11px] font-mono text-slate-300 shrink-0" x-text="(scoreboard.nonStriker.runs_scored || 0) + '(' + (scoreboard.nonStriker.balls_faced || 0) + ')'"></span>
              </div>
              <template x-if="battingSquadPlayers().length > 0">
                <select @change="pickPlayerFromSquad('nonStriker', $event.target.value); $event.target.value=''" class="w-full px-2 py-1 rounded-lg bg-slate-800/80 border border-white/10 text-[11px] text-slate-300">
                  <option value="">↳ Pick Non-Striker from Match Squad...</option>
                  <template x-for="p in battingSquadPlayers()" :key="'ms2-' + p.id">
                    <option :value="p.id" x-text="p.player_name + ' (' + p.runs_scored + '/' + p.balls_faced + ')'"></option>
                  </template>
                </select>
              </template>
              <div class="flex items-center gap-1.5">
                <span class="text-[10px] font-black text-rose-400 w-10 shrink-0">BOWL</span>
                <input type="text" x-model="scoreboard.bowler.player_name" @input.debounce.350ms="updateScoreboard()" @change="updateScoreboard()" placeholder="Bowler name" class="flex-1 min-w-0 px-2.5 py-1.5 rounded-lg bg-slate-800 border border-white/10 text-white text-xs">
                <span class="text-[11px] font-mono text-rose-300 shrink-0" x-text="(scoreboard.bowler.overs_bowled || '0.0') + '-' + (scoreboard.bowler.runs_conceded || 0) + '-' + (scoreboard.bowler.wickets_taken || 0)"></span>
              </div>
              <template x-if="bowlingSquadPlayers().length > 0">
                <select @change="pickPlayerFromSquad('bowler', $event.target.value); $event.target.value=''" class="w-full px-2 py-1 rounded-lg bg-slate-800/80 border border-white/10 text-[11px] text-slate-300">
                  <option value="">↳ Pick Bowler from Match Squad...</option>
                  <template x-for="p in bowlingSquadPlayers()" :key="'mbw-' + p.id">
                    <option :value="p.id" x-text="p.player_name + ' (' + p.overs_bowled + '-' + p.wickets_taken + ')'"></option>
                  </template>
                </select>
              </template>
            </div>
          </div>

          <!-- Quick Ball-by-Ball Scorer -->
          <div class="rounded-xl bg-slate-900/90 border border-white/10 p-2.5 space-y-2">
            <div class="flex items-center justify-between gap-2">
              <span class="text-[11px] font-bold uppercase tracking-wider text-amber-400">Ball-by-Ball</span>
              <div class="flex items-center gap-1.5">
                <button type="button" @click="clearThisOver()" class="px-2 py-0.5 rounded bg-slate-800 hover:bg-slate-700 text-[10px] text-slate-300">New Over</button>
                <button type="button" @click="undoLastBall()" :disabled="scoreHistory.length === 0" class="px-2 py-0.5 rounded bg-slate-800 hover:bg-slate-700 disabled:opacity-40 text-[10px] text-amber-300 font-bold">↩ Undo</button>
              </div>
            </div>
            <div class="grid grid-cols-5 gap-1.5">
              <button type="button" @click="scoreBall({ runs: 0, legal: true, label: '0' })" class="py-1.5 rounded-lg bg-slate-800 hover:bg-slate-700 text-xs font-black">0</button>
              <button type="button" @click="scoreBallWithWagon({ runs: 1, legal: true, label: '1' })" class="py-1.5 rounded-lg bg-slate-800 hover:bg-slate-700 text-xs font-black">1</button>
              <button type="button" @click="scoreBallWithWagon({ runs: 2, legal: true, label: '2' })" class="py-1.5 rounded-lg bg-slate-800 hover:bg-slate-700 text-xs font-black">2</button>
              <button type="button" @click="scoreBallWithWagon({ runs: 3, legal: true, label: '3' })" class="py-1.5 rounded-lg bg-slate-800 hover:bg-slate-700 text-xs font-black">3</button>
              <button type="button" @click="scoreBallWithWagon({ runs: 4, legal: true, label: '4', isFour: true })" class="py-1.5 rounded-lg bg-emerald-700 hover:bg-emerald-600 text-xs font-black">4</button>
              <button type="button" @click="scoreBallWithWagon({ runs: 6, legal: true, label: '6', isSix: true })" class="py-1.5 rounded-lg bg-amber-600 hover:bg-amber-500 text-xs font-black">6</button>
              <button type="button" @click="scoreBall({ runs: 0, legal: true, wicket: true, label: 'W' })" class="py-1.5 rounded-lg bg-rose-700 hover:bg-rose-600 text-xs font-black">W</button>
              <button type="button" @click="scoreBall({ runs: 1, legal: false, wide: true, label: 'Wd' })" class="py-1.5 rounded-lg bg-orange-700 hover:bg-orange-600 text-xs font-black">Wd</button>
              <button type="button" @click="scoreBall({ runs: 1, legal: false, noBall: true, label: 'NB' })" class="py-1.5 rounded-lg bg-orange-600 hover:bg-orange-500 text-xs font-black">NB</button>
              <button type="button" @click="scoreBallWithWagon({ runs: 5, batRuns: 4, legal: false, noBall: true, isFour: true, label: 'NB+4' })" class="py-1.5 rounded-lg bg-purple-700 hover:bg-purple-600 text-[10px] font-black">NB+4</button>
            </div>
            <div x-show="scoreboard.thisOver && scoreboard.thisOver.length > 0" class="flex items-center gap-1 flex-wrap pt-1">
              <span class="text-[10px] text-slate-400 mr-1">Over:</span>
              <template x-for="(b, idx) in scoreboard.thisOver.slice(-8)" :key="'mo-' + idx">
                <span class="px-1.5 py-0.5 rounded-full text-[10px] font-black bg-slate-800 border border-white/15" x-text="formatBallLabel(b)"></span>
              </template>
            </div>
          </div>
        </div>

        <!-- Graphics & Events Mobile -->
        <div class="rounded-2xl bg-slate-900/75 border border-white/10 p-4">
          <div class="flex items-center justify-between gap-2 mb-3">
            <h3 class="font-bold text-lg flex items-center gap-2">
              <svg class="w-5 h-5 text-purple-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M7 21a4 4 0 01-4-4V5a2 2 0 012-2h4a2 2 0 012 2v12a4 4 0 01-4 4zm0 0h12a2 2 0 002-2v-4a2 2 0 00-2-2h-2.343M11 7.343l1.657-1.657a2 2 0 012.828 0l2.829 2.829a2 2 0 010 2.828l-8.486 8.485M7 17a.75.75 0 00-.75.75v2a.75.75 0 001.5 0v-2A.75.75 0 007 17z" />
              </svg>
              Graphics &amp; Events
            </h3>
            <label class="flex items-center gap-1 text-[11px] text-emerald-300 cursor-pointer">
              <input type="checkbox" x-model="autoScoreFromEvents" class="rounded text-emerald-500">
              <span>+Auto Score</span>
            </label>
          </div>
          <div class="grid grid-cols-3 gap-2 mb-3">
            <button @click="triggerEvent('four', '🏏 FOUR RUNS!')" class="px-3 py-2 rounded-xl bg-green-600 hover:bg-green-500 text-white font-black text-sm transition min-h-[40px]">4</button>
            <button @click="triggerEvent('six', '💥 MAXIMUM SIX!')" class="px-3 py-2 rounded-xl bg-amber-600 hover:bg-amber-500 text-white font-black text-sm transition min-h-[40px]">6</button>
            <button @click="triggerEvent('wicket', '☝️ WICKET! OUT!')" class="px-3 py-2 rounded-xl bg-rose-600 hover:bg-rose-500 text-white font-black text-sm transition min-h-[40px]">W</button>
            <button @click="triggerEvent('no-ball', '⚪ NO BALL!')" class="px-3 py-2 rounded-xl bg-orange-600 hover:bg-orange-500 text-white font-black text-sm transition min-h-[40px]">NB</button>
            <button @click="triggerEvent('free-hit', '🆓 FREE HIT!')" class="px-3 py-2 rounded-xl bg-purple-600 hover:bg-purple-500 text-white font-black text-sm transition min-h-[40px]">FH</button>
            <button @click="triggerEvent('drinks', '🥤 DRINKS BREAK')" class="px-3 py-2 rounded-xl bg-blue-600 hover:bg-blue-500 text-white font-black text-sm transition min-h-[40px]">🥤</button>
          </div>
          <div class="rounded-xl bg-slate-900 p-3 border border-white/5 mb-3">
            <label class="flex items-center gap-2 mb-2">
              <input type="checkbox" x-model="graphics.sponsorLogo.visible" @change="updateGraphics()" class="rounded text-emerald-500 border-white/20">
              <span class="text-sm font-medium">Sponsor Logo</span>
            </label>
            <input type="url" x-model="graphics.sponsorLogo.url" @input.debounce.400ms="updateGraphics()" @change="updateGraphics()" placeholder="https://example.com/logo.png" class="w-full px-3 py-2 rounded-xl bg-slate-800 border border-white/10 text-white text-sm">
          </div>

          <!-- 1-Click Live TV Broadcast Graphics Overlays -->
          <div class="rounded-xl bg-slate-900 p-3 border border-white/10">
            <div class="flex items-center justify-between mb-2">
              <span class="text-xs font-bold text-purple-300 uppercase">TV Graphics (Live Viewers)</span>
              <button x-show="graphics.overlayPanel" @click="toggleOverlayPanel('')" class="px-2 py-0.5 rounded bg-slate-700 text-[10px] text-white font-bold">✖ Hide</button>
            </div>
            <div class="grid grid-cols-3 gap-1.5">
              <button @click="toggleOverlayPanel('full_scorecard')" :class="graphics.overlayPanel === 'full_scorecard' ? 'bg-purple-600 ring-2 ring-purple-300' : 'bg-slate-800 hover:bg-slate-700'" class="px-2 py-2 rounded-lg text-[11px] font-bold">📊 Scorecard</button>
              <button @click="toggleOverlayPanel('squad')" :class="graphics.overlayPanel === 'squad' ? 'bg-purple-600 ring-2 ring-purple-300' : 'bg-slate-800 hover:bg-slate-700'" class="px-2 py-2 rounded-lg text-[11px] font-bold">📋 Squads</button>
              <button @click="toggleOverlayPanel('remaining_batters')" :class="graphics.overlayPanel === 'remaining_batters' ? 'bg-purple-600 ring-2 ring-purple-300' : 'bg-slate-800 hover:bg-slate-700'" class="px-2 py-2 rounded-lg text-[11px] font-bold">🏃 Rem. Bat</button>
              <button @click="toggleOverlayPanel('bowlers')" :class="graphics.overlayPanel === 'bowlers' ? 'bg-purple-600 ring-2 ring-purple-300' : 'bg-slate-800 hover:bg-slate-700'" class="px-2 py-2 rounded-lg text-[11px] font-bold">🎳 Bowlers</button>
              <button @click="toggleOverlayPanel('match_info')" :class="graphics.overlayPanel === 'match_info' ? 'bg-purple-600 ring-2 ring-purple-300' : 'bg-slate-800 hover:bg-slate-700'" class="px-2 py-2 rounded-lg text-[11px] font-bold">🏏 Match Info</button>
              <button @click="toggleOverlayPanel('wagon_wheel')" :class="graphics.overlayPanel === 'wagon_wheel' ? 'bg-emerald-600 ring-2 ring-emerald-300' : 'bg-slate-800 hover:bg-slate-700'" class="px-2 py-2 rounded-lg text-[11px] font-bold">🎯 Wagon</button>
              <button @click="toggleOverlayPanel('')" class="px-2 py-2 rounded-lg bg-slate-800 hover:bg-slate-700 text-slate-300 text-[11px] font-bold col-span-3">✖ Clear Overlay</button>
            </div>
          </div>
        </div>

        <!-- Replay & DRS Mobile -->
        <div class="rounded-2xl bg-slate-900/75 border border-white/10 p-4" x-show="cameras.length > 0">
          <h3 class="font-bold text-lg mb-3 flex items-center gap-2">
            <svg class="w-5 h-5 text-rose-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
              <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z" />
            </svg>
            Replay &amp; DRS (Easy)
          </h3>
          <div x-show="!graphics.replayMode" class="space-y-3">
            <div class="grid grid-cols-2 gap-2">
              <select x-model="replayCameraId" class="px-3 py-2 rounded-xl bg-slate-800 border border-white/10 text-white text-xs">
                <option value="">Select Camera</option>
                <template x-for="cam in cameras" :key="cam.id">
                  <option :value="cam.id" x-text="cam.label"></option>
                </template>
              </select>
              <select x-model="replaySpeed" class="px-3 py-2 rounded-xl bg-slate-800 border border-white/10 text-white text-xs">
                <option value="1.0">1.0x (Live)</option>
                <option value="0.5">0.5x (Slow)</option>
                <option value="0.25">0.25x (Ultra Slow)</option>
                <option value="0.1">0.1x (Frame-by-frame)</option>
              </select>
            </div>
            <div class="grid grid-cols-1 gap-2">
              <input type="number" x-model.number="replayDuration" min="5000" max="60000" step="1000" placeholder="Duration (ms)" class="px-3 py-2 rounded-xl bg-slate-800 border border-white/10 text-white text-center text-sm">
              <div class="grid grid-cols-2 gap-2">
                <button @click="saveReplayClip" class="px-3 py-2 rounded-xl bg-amber-500 hover:bg-amber-400 text-slate-950 font-black text-xs transition min-h-[42px]" :disabled="!replayCameraId">
                  📸 Save Clip (Standby)
                </button>
                <button @click="triggerReplay" class="px-3 py-2 rounded-xl bg-rose-600 hover:bg-rose-500 text-white font-black text-xs transition min-h-[42px]" :disabled="!replayCameraId">
                  🔴 Play Live Replay
                </button>
              </div>
              <button @click="playDualCamReplay" x-show="cameras.length >= 2 || savedClips.length >= 2" class="w-full px-3 py-2 rounded-xl bg-indigo-600 hover:bg-indigo-500 text-white font-black text-xs transition min-h-[38px]">
                🎬 Play 2 Angles Split ON AIR
              </button>
            </div>
            <p class="text-[11px] text-slate-400 text-center">Save Clip adds a new Standby Card (old clips stay saved!)</p>

            <!-- Standby Preview DRS Controls (Local to Director only!) -->
            <div x-show="replayPreviewMode" class="space-y-2 border-t border-amber-500/30 pt-3">
              <div class="flex items-center justify-between px-2.5 py-1.5 rounded-lg bg-amber-500/20 border border-amber-400/30 text-amber-200 text-xs font-bold">
                <span>🎞 STANDBY PREVIEW</span>
                <button @click="publishReplayOnAir(true)" class="px-2 py-0.5 rounded bg-rose-600 hover:bg-rose-500 text-white text-[11px] font-black">Send This ON AIR</button>
              </div>
              <div x-show="activeAngleClips.length >= 2" class="flex items-center gap-1 flex-wrap">
                <button @click="switchReplayAngle('split')" :class="replayDualMode ? 'bg-indigo-600 text-white' : 'bg-slate-800 text-slate-300'" class="px-2 py-1 rounded text-[10px] font-black">🔀 Split Both</button>
                <template x-for="(ac, aIdx) in activeAngleClips" :key="'ms-ang-' + ac.id">
                  <button @click="switchReplayAngle(aIdx)" :class="!replayDualMode && activeAngleIdx === aIdx ? 'bg-amber-500 text-slate-950' : 'bg-slate-800 text-slate-300'" class="px-2 py-1 rounded text-[10px] font-black" x-text="'📹 ' + ac.camLabel"></button>
                </template>
              </div>
              <div class="grid grid-cols-3 gap-1.5">
                <button @click="drsPause" class="px-2 py-1.5 rounded-lg bg-slate-800 hover:bg-slate-700 text-white text-xs" x-text="replayPaused ? '▶ Play' : '⏸ Pause'"></button>
                <button @click="drsStep('prev')" class="px-2 py-1.5 rounded-lg bg-slate-800 hover:bg-slate-700 text-white text-xs">⏮ Prev</button>
                <button @click="drsStep('next')" class="px-2 py-1.5 rounded-lg bg-slate-800 hover:bg-slate-700 text-white text-xs">⏭ Next</button>
              </div>
              <div class="flex items-center gap-2 text-xs">
                <span class="text-slate-400">Zoom</span>
                <input type="range" min="1" max="4" step="0.1" x-model="drsZoom" @input="updateDRSZoom()" @change="updateDRSZoom()" class="flex-1 h-2 bg-slate-800 rounded-lg accent-amber-500">
                <span class="font-mono w-8" x-text="drsZoom + 'x'"></span>
                <button @click="clearReplayPreview()" class="px-2 py-1 rounded bg-slate-700 text-slate-200 text-[11px]">Clear</button>
              </div>
            </div>
          </div>

          <div x-show="graphics.replayMode" class="space-y-3 border-t border-white/10 pt-3">
            <div class="flex items-center gap-2 p-3 rounded-xl bg-rose-600/20 border border-rose-500/30">
              <div class="px-3 py-1.5 rounded-full bg-rose-600 text-white font-black text-sm animate-pulse">REPLAY ACTIVE</div>
              <div class="ml-auto font-mono text-sm" x-text="replayTimeRemaining + 's remaining'"></div>
            </div>
            <div class="rounded-xl bg-slate-900/50 p-3 border border-white/5">
              <h4 class="font-bold text-sm mb-2 text-amber-400">DRS &amp; Angle Switcher</h4>
              <div x-show="activeAngleClips.length >= 2" class="flex items-center gap-1 flex-wrap mb-2">
                <button @click="switchReplayAngle('split')" :class="replayDualMode ? 'bg-indigo-600 text-white' : 'bg-slate-800 text-slate-300'" class="px-2 py-1 rounded text-[11px] font-black">🔀 Split Both</button>
                <template x-for="(ac, aIdx) in activeAngleClips" :key="'mo-ang-' + ac.id">
                  <button @click="switchReplayAngle(aIdx)" :class="!replayDualMode && activeAngleIdx === aIdx ? 'bg-rose-600 text-white' : 'bg-slate-800 text-slate-300'" class="px-2 py-1 rounded text-[11px] font-black" x-text="'📹 ' + ac.camLabel"></button>
                </template>
              </div>
              <div class="grid grid-cols-2 gap-2">
                <button @click="drsPause" class="px-3 py-2 rounded-lg bg-slate-800 hover:bg-slate-700 text-white text-sm font-medium min-h-[40px]" x-text="replayPaused ? '▶ Resume' : '⏸ Pause'"></button>
                <button @click="drsExit" class="px-3 py-2 rounded-lg bg-rose-600 hover:bg-rose-500 text-white text-sm font-medium min-h-[40px]">Exit</button>
              </div>
              <div class="grid grid-cols-2 gap-2 mt-2">
                <button @click="drsStep('prev')" class="px-3 py-2 rounded-lg bg-slate-800 hover:bg-slate-700 text-white text-sm font-medium min-h-[40px]">⏮ Prev</button>
                <button @click="drsStep('next')" class="px-3 py-2 rounded-lg bg-slate-800 hover:bg-slate-700 text-white text-sm font-medium min-h-[40px]">⏭ Next</button>
              </div>
              <div class="mt-2">
                <label class="flex items-center gap-2 text-sm">
                  <span class="text-slate-400">Zoom</span>
                  <input type="range" min="1" max="4" step="0.1" x-model="drsZoom" @input="updateDRSZoom()" @change="updateDRSZoom()" class="flex-1 h-2 bg-slate-800 rounded-lg appearance-none accent-amber-500 cursor-pointer">
                  <span class="font-mono w-8" x-text="drsZoom + 'x'"></span>
                </label>
              </div>
              <div class="mt-2">
                <button @click="saveReplayHighlight" class="w-full px-3 py-2 rounded-lg bg-amber-600 hover:bg-amber-500 text-white font-black text-sm transition min-h-[40px]">
                  💾 Save Highlight
                </button>
              </div>
            </div>
          </div>
        </div>
      </div>
    </aside>

  <main class="pt-14 pb-6 px-3 grid grid-cols-1 lg:grid-cols-[1fr_400px] gap-4">
    <!-- Left Column: Multiview + Program Monitor -->
    <div class="space-y-3 lg:space-y-4 min-w-0">
      <!-- Program Monitor (Large Preview) -->
      <div class="relative aspect-video rounded-2xl overflow-hidden bg-slate-900 border border-white/10">
        <video x-ref="programVideo" 
               x-show="!graphics.replayMode"
               class="w-full h-full object-cover" 
               autoplay
               playsinline 
               muted></video>
        <canvas x-ref="replayCanvas"
                x-show="graphics.replayMode"
                width="960"
                height="540"
                class="w-full h-full object-contain bg-black"></canvas>

        <!-- Simultaneous Live Camera PIP when Replay is ON AIR -->
        <div x-show="graphics.replayMode"
             @click="drsExit()"
             title="Live Camera Feed (Click to return Live)"
             class="absolute top-2 right-2 z-30 w-36 sm:w-48 aspect-video rounded-xl overflow-hidden bg-black ring-2 ring-emerald-400 shadow-2xl cursor-pointer group">
          <video x-ref="programLivePip" class="w-full h-full object-cover" autoplay playsinline muted></video>
          <div class="absolute bottom-1 left-1 right-1 flex items-center justify-between px-1.5 py-0.5 rounded bg-black/75 text-[10px]">
            <span class="font-black text-emerald-400">● LIVE PIP</span>
            <span class="text-white group-hover:text-emerald-300 font-bold">Cut Live</span>
          </div>
        </div>

        <!-- Replay Badge -->
        <div x-show="graphics.replayMode" class="absolute top-2 left-1/2 -translate-x-1/2 z-20">
          <div class="px-3 py-1.5 rounded-full bg-rose-600 text-white font-black text-xs tracking-wider flex items-center gap-1.5 animate-pulse">
            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
              <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z" />
            </svg>
            <span>REPLAY</span>
            <span class="px-1.5 py-0.5 rounded bg-white/20 text-[10px]" x-text="graphics.replaySpeed + 'x'"></span>
            <span class="px-1.5 py-0.5 rounded bg-white/20 text-[10px]" x-text="graphics.replayCameraLabel"></span>
          </div>
        </div>

        <!-- Live Badge -->
        <div x-show="!graphics.replayMode" class="absolute top-2 left-2 z-20">
          <span class="px-2.5 py-1 rounded-full bg-red-600 text-white font-black text-xs tracking-wider animate-pulse flex items-center gap-1.5">
            <span class="w-1.5 h-1.5 rounded-full bg-white"></span>
            LIVE
          </span>
        </div>

        <!-- Replay Angle Switcher Overlay on Program Monitor -->
        <div x-show="graphics.replayMode && activeAngleClips.length >= 2" class="absolute bottom-11 left-1/2 -translate-x-1/2 z-30 flex items-center gap-1.5 px-2.5 py-1.5 rounded-full bg-black/80 backdrop-blur border border-white/15">
          <button type="button" @click="switchReplayAngle('split')" :class="replayDualMode ? 'bg-indigo-600 text-white' : 'bg-slate-800 text-slate-300 hover:bg-slate-700'" class="px-2.5 py-1 rounded-full text-[11px] font-black cursor-pointer">🔀 Split Both</button>
          <template x-for="(ac, aIdx) in activeAngleClips" :key="'pm-ang-' + ac.id">
            <button type="button" @click="switchReplayAngle(aIdx)" :class="!replayDualMode && activeAngleIdx === aIdx ? 'bg-rose-600 text-white' : 'bg-slate-800 text-slate-300 hover:bg-slate-700'" class="px-2.5 py-1 rounded-full text-[11px] font-black cursor-pointer" x-text="ac.camLabel"></button>
          </template>
        </div>

        <!-- Camera Label -->
        <div class="absolute bottom-2 left-1/2 -translate-x-1/2 z-20">
          <span class="px-3 py-1.5 rounded-full bg-black/70 backdrop-blur text-xs font-medium text-white">
            <span x-text="activeCameraLabel"></span>
          </span>
        </div>

        <!-- Event Banner Overlay -->
        <div x-show="graphics.eventBanner.visible" class="absolute bottom-16 left-1/2 -translate-x-1/2 w-full max-w-md px-4">
          <div class="rounded-xl bg-gradient-to-r from-rose-600 via-amber-500 to-emerald-500 p-3 text-center animate-slide-down" x-transition:enter>
            <p class="font-black text-base tracking-wider" x-text="graphics.eventBanner.text"></p>
          </div>
        </div>
      </div>

      <!-- Multiview Grid - Responsive: 2-col mobile, horizontal scroll on very small -->
      <div class="rounded-2xl bg-slate-900/75 border border-white/10 p-3">
        <div class="flex items-center justify-between mb-3">
          <h2 class="font-bold text-base">Multiview — All Cameras</h2>
          <span class="text-xs text-slate-400" x-text="cameras.length + ' sources'"></span>
        </div>

        <div class="overflow-x-auto pb-2 -mx-3 px-3" x-show="cameras.length > 0">
          <!-- 2-col grid on mobile, 3 on tablet, 4 on desktop -->
          <div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-4 gap-2 min-w-max" style="min-width: 600px;">
            <template x-for="cam in cameras" :key="cam.id">
              <div class="relative aspect-video rounded-xl overflow-hidden bg-slate-900 border border-white/10 flex-shrink-0 w-full sm:w-auto"
                   :class="{ 'ring-2 ring-emerald-400': activeCameraId === cam.id, 'opacity-50': !cam.isActive }"
                   @click="switchCamera(cam.id)"
                   style="min-width: 280px;">
                <video class="w-full h-full object-cover" autoplay playsinline muted :id="'preview-' + cam.id"></video>
                <div x-show="!remoteStreams[cam.id]" class="absolute inset-0 flex flex-col items-center justify-center bg-slate-950/75 text-center px-2 pointer-events-none">
                  <span class="text-[11px] font-bold text-slate-300" x-text="cam.isBroadcasting ? (cam.statusDetail || 'Connecting video...') : 'Standby (Not Live)'"></span>
                </div>

                <!-- Status Indicators -->
                <div class="absolute top-1.5 left-1.5 right-1.5 flex justify-between">
                  <span class="px-2 py-1 rounded-full text-xs font-bold"
                        :class="cam.id === activeCameraId ? 'bg-emerald-600 text-white' : 'bg-slate-600 text-slate-300'">
                    <span x-text="cam.id === activeCameraId ? 'ON AIR' : 'STANDBY'"></span>
                  </span>
                  <span class="px-2 py-1 rounded-full bg-black/70 text-xs font-medium text-white" x-text="cam.label"></span>
                </div>

                <!-- Connection Quality -->
                <div class="absolute bottom-1.5 left-1.5 right-1.5 flex justify-between">
                  <div class="flex items-center gap-1">
                    <span class="w-1.5 h-1.5 rounded-full" :class="cam.quality === 'Excellent' ? 'bg-emerald-400' : cam.quality === 'Good' ? 'bg-amber-400' : 'bg-rose-400'"></span>
                    <span class="text-xs text-slate-300 font-mono" x-text="cam.latency + 'ms'"></span>
                  </div>
                  <button @click.stop="showCameraSettings(cam)" class="p-1.5 rounded bg-white/10 hover:bg-white/20 text-slate-400 hover:text-white" style="min-width: 32px; min-height: 32px;">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                      <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10.325 4.317c.426-1.756 2.924-1.756 3.35 0a1.724 1.724 0 002.573 1.066c1.543-.94 3.31.826 2.37 2.37a1.724 1.724 0 001.065 2.572c1.756.426 1.756 2.924 0 3.35a1.724 1.724 0 00-1.066 2.573c.94 1.543-.826 3.31-2.37 2.37a1.724 1.724 0 00-2.572 1.065c-.426 1.756-2.924 1.756-3.35 0a1.724 1.724 0 00-2.573-1.066c-1.543.94-3.31-.826-2.37-2.37a1.724 1.724 0 00-1.065-2.572c-1.756-.426-1.756-2.924 0-3.35a1.724 1.724 0 001.066-2.573c-.94-1.543.826-3.31 2.37-2.37.996.608 2.296.07 2.572-1.065z" />
                      <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" />
                    </svg>
                  </button>
                </div>
              </div>
            </template>

            <!-- Replay Deck Tile inside Multiview (Standby Preview / Instant Switch On Air) -->
            <div class="relative aspect-video rounded-xl overflow-hidden bg-slate-950 border border-white/15 flex-shrink-0 w-full sm:w-auto"
                 :class="graphics.replayMode ? 'ring-2 ring-rose-500' : (replayPreviewMode ? 'ring-2 ring-amber-400' : 'border-dashed border-white/25')"
                 style="min-width: 280px;">
              <canvas x-ref="standbyReplayCanvas" width="480" height="270" class="w-full h-full object-contain bg-black"></canvas>

              <div class="absolute top-1.5 left-1.5 right-1.5 flex justify-between pointer-events-none">
                <span class="px-2 py-0.5 rounded-full text-[11px] font-black"
                      :class="graphics.replayMode ? 'bg-rose-600 text-white animate-pulse' : (replayPreviewMode ? 'bg-amber-500 text-slate-950' : 'bg-slate-700 text-slate-200')"
                      x-text="graphics.replayMode ? 'REPLAY ON AIR' : (replayPreviewMode ? 'STANDBY PREVIEW' : 'REPLAY DECK (STANDBY)')"></span>
                <span class="px-2 py-0.5 rounded-full bg-black/75 text-[11px] font-mono text-amber-300"
                      x-text="Math.round(((replayBuffers[replayCameraId || activeCameraId]?.length || 0) / 10) * 10) / 10 + 's • ' + replaySpeed + 'x'"></span>
              </div>

              <div class="absolute bottom-1.5 left-1.5 right-1.5 flex items-center justify-between gap-1.5">
                <template x-if="!graphics.replayMode">
                  <div class="flex items-center gap-1.5 w-full">
                    <button type="button" @click.stop="saveReplayClip()"
                            class="flex-1 px-2 py-1 rounded-lg bg-amber-500 hover:bg-amber-400 text-slate-950 font-black text-[11px] cursor-pointer">
                      📸 Save Clip
                    </button>
                    <button type="button" @click.stop="publishReplayOnAir(true)"
                            class="flex-1 px-2 py-1 rounded-lg bg-rose-600 hover:bg-rose-500 text-white font-black text-[11px] cursor-pointer">
                      🔴 Go ON AIR
                    </button>
                  </div>
                </template>
                <template x-if="graphics.replayMode">
                  <div class="flex items-center gap-1.5 w-full">
                    <button type="button" @click.stop="drsPause()"
                            class="px-2.5 py-1 rounded-lg bg-slate-800 hover:bg-slate-700 text-white font-bold text-[11px] cursor-pointer"
                            x-text="replayPaused ? '▶' : '⏸'"></button>
                    <button type="button" @click.stop="drsExit()"
                            class="flex-1 px-2 py-1 rounded-lg bg-emerald-600 hover:bg-emerald-500 text-white font-black text-[11px] cursor-pointer">
                      🟢 Back to LIVE
                    </button>
                  </div>
                </template>
              </div>
            </div>
          </div>
        </div>

        <!-- Saved Standby Replay Clips Vault (Old + New Clips stay saved!) -->
        <div x-show="cameras.length > 0 || savedClips.length > 0" class="mt-3 pt-3 border-t border-white/10">
          <div class="flex items-center justify-between gap-2 mb-2 flex-wrap">
            <div class="flex items-center gap-2">
              <span class="text-xs font-black text-amber-300 uppercase">🎬 Saved Replay Clips (Standby)</span>
              <span class="px-2 py-0.5 rounded-full bg-slate-800 text-[10px] font-bold text-slate-300" x-text="savedClips.length + ' saved'"></span>
            </div>
            <div class="flex items-center gap-1.5">
              <button type="button" @click="saveReplayClip()" :disabled="!replayCameraId && !activeCameraId"
                      class="px-2.5 py-1 rounded-lg bg-amber-500 hover:bg-amber-400 text-slate-950 font-black text-[11px] cursor-pointer">
                + 📸 Save New Clip
              </button>
              <button type="button" @click="playDualCamReplay()" x-show="savedClips.length >= 2 || cameras.length >= 2"
                      class="px-2.5 py-1 rounded-lg bg-indigo-600 hover:bg-indigo-500 text-white font-black text-[11px] cursor-pointer"
                      x-text="selectedDualClipIds.length === 2 ? '🎬 Play 2 Selected (Split)' : '🎬 Dual-Angle Replay'">
              </button>
            </div>
          </div>

          <div x-show="savedClips.length === 0" class="rounded-xl bg-slate-950/60 border border-dashed border-white/15 py-3 px-4 text-center text-xs text-slate-400">
            Click <strong class="text-amber-300">+ 📸 Save New Clip</strong> to store a replay card here — old clips stay saved even when you record new ones!
          </div>

          <div x-show="savedClips.length > 0" class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-4 gap-2">
            <template x-for="clip in savedClips" :key="clip.id">
              <div class="rounded-xl bg-slate-950 border p-1.5 space-y-1.5 transition"
                   :class="activeStandbyClipId === clip.id ? 'border-amber-400 ring-1 ring-amber-400' : (selectedDualClipIds.includes(clip.id) ? 'border-indigo-400 ring-1 ring-indigo-400' : 'border-white/10')">
                <div class="relative aspect-video rounded-lg overflow-hidden bg-slate-900 cursor-pointer" @click="previewSavedClip(clip.id)">
                  <img x-show="clip.thumbUrl" :src="clip.thumbUrl" class="w-full h-full object-cover" alt="Replay clip">
                  <div class="absolute top-1 left-1 px-1.5 py-0.5 rounded bg-black/80 text-[10px] font-bold text-amber-300" x-text="clip.camLabel"></div>
                  <div class="absolute top-1 right-1 px-1.5 py-0.5 rounded bg-black/80 text-[10px] font-mono text-white" x-text="clip.durationSec + 's'"></div>
                  <div class="absolute bottom-1 left-1 px-1.5 py-0.5 rounded bg-black/75 text-[9px] text-slate-300" x-text="clip.createdAt"></div>
                  <label @click.stop class="absolute bottom-1 right-1 flex items-center gap-1 px-1.5 py-0.5 rounded bg-indigo-900/90 text-[9px] font-bold text-indigo-100 cursor-pointer">
                    <input type="checkbox" :checked="selectedDualClipIds.includes(clip.id)" @change="toggleDualClipSelect(clip.id)" class="rounded text-indigo-500">
                    <span>Dual</span>
                  </label>
                </div>
                <div class="grid grid-cols-4 gap-1">
                  <button type="button" @click="previewSavedClip(clip.id)" class="py-1 rounded bg-slate-800 hover:bg-slate-700 text-[10px] font-bold text-amber-300 cursor-pointer" title="Preview in Standby">👁</button>
                  <button type="button" @click="playClipOnAir(clip.id)" class="col-span-2 py-1 rounded bg-rose-600 hover:bg-rose-500 text-[10px] font-black text-white cursor-pointer">🔴 On Air</button>
                  <button type="button" @click="downloadClipWebm(clip.id)" class="py-1 rounded bg-slate-800 hover:bg-slate-700 text-[10px] text-emerald-300 font-bold cursor-pointer" title="Download Video">💾</button>
                </div>
                <button type="button" @click="deleteSavedClip(clip.id)" class="w-full py-0.5 rounded bg-slate-900 hover:bg-rose-950/60 text-[9px] text-slate-400 hover:text-rose-300 cursor-pointer">Remove</button>
              </div>
            </template>
          </div>
        </div>

        <!-- Desktop Always-Visible Quick Ball-by-Ball Scorer Strip -->
        <div class="hidden lg:flex items-center justify-between gap-3 mt-3 pt-3 border-t border-white/10 flex-wrap">
          <div class="flex items-center gap-1.5">
            <span class="text-[11px] font-black text-amber-400 uppercase mr-1">Quick Ball:</span>
            <button type="button" @click="scoreBall({ runs: 0, legal: true, label: '0' })" class="w-8 h-8 rounded-lg bg-slate-800 hover:bg-slate-700 text-xs font-black cursor-pointer">0</button>
            <button type="button" @click="scoreBallWithWagon({ runs: 1, legal: true, label: '1' })" class="w-8 h-8 rounded-lg bg-slate-800 hover:bg-slate-700 text-xs font-black cursor-pointer">1</button>
            <button type="button" @click="scoreBallWithWagon({ runs: 2, legal: true, label: '2' })" class="w-8 h-8 rounded-lg bg-slate-800 hover:bg-slate-700 text-xs font-black cursor-pointer">2</button>
            <button type="button" @click="scoreBallWithWagon({ runs: 3, legal: true, label: '3' })" class="w-8 h-8 rounded-lg bg-slate-800 hover:bg-slate-700 text-xs font-black cursor-pointer">3</button>
            <button type="button" @click="scoreBallWithWagon({ runs: 4, legal: true, label: '4', isFour: true })" class="w-8 h-8 rounded-lg bg-emerald-700 hover:bg-emerald-600 text-xs font-black cursor-pointer">4</button>
            <button type="button" @click="scoreBallWithWagon({ runs: 6, legal: true, label: '6', isSix: true })" class="w-8 h-8 rounded-lg bg-amber-600 hover:bg-amber-500 text-xs font-black cursor-pointer">6</button>
            <button type="button" @click="scoreBall({ runs: 0, legal: true, wicket: true, label: 'W' })" class="w-8 h-8 rounded-lg bg-rose-700 hover:bg-rose-600 text-xs font-black cursor-pointer">W</button>
            <button type="button" @click="scoreBall({ runs: 1, legal: false, wide: true, label: 'Wd' })" class="px-2 h-8 rounded-lg bg-orange-700 hover:bg-orange-600 text-xs font-black cursor-pointer">Wd</button>
            <button type="button" @click="scoreBall({ runs: 1, legal: false, noBall: true, label: 'NB' })" class="px-2 h-8 rounded-lg bg-orange-600 hover:bg-orange-500 text-xs font-black cursor-pointer">NB</button>
            <button type="button" @click="scoreBallWithWagon({ runs: 5, batRuns: 4, legal: false, noBall: true, isFour: true, label: 'NB+4' })" class="px-2 h-8 rounded-lg bg-purple-700 hover:bg-purple-600 text-[10px] font-black cursor-pointer">NB+4</button>
            <button type="button" @click="undoLastBall()" :disabled="scoreHistory.length === 0" class="px-2 h-8 rounded-lg bg-slate-800 hover:bg-slate-700 disabled:opacity-40 text-xs text-amber-300 font-bold cursor-pointer">↩ Undo</button>
          </div>
          <div class="flex items-center gap-1.5 flex-wrap">
            <span class="text-[11px] font-bold text-slate-300" x-text="'OVER (' + calculateThisOverRuns() + 'r):'"></span>
            <template x-for="(b, idx) in (scoreboard.thisOver || []).slice(-8)" :key="'qb-' + idx">
              <span class="px-2 py-0.5 rounded-full text-xs font-black bg-slate-800 border border-white/15" x-text="formatBallLabel(b)"></span>
            </template>
          </div>
        </div>

        <div x-show="cameras.length === 0" class="aspect-video flex flex-col items-center justify-center text-slate-400 py-8 px-4 text-center">
          <svg class="w-12 h-12 mb-3 text-slate-500" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M3 9a2 2 0 012-2h.93a2 2 0 001.664-.89l.812-1.22A2 2 0 0110.07 4h3.86a2 2 0 011.664.89l.812 1.22A2 2 0 0018.07 7H19a2 2 0 012 2v9a2 2 0 01-2 2H5a2 2 0 01-2-2V9z" />
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M15 13a3 3 0 11-6 0 3 3 0 016 0z" />
          </svg>
          <p class="font-bold text-white text-base">No cameras connected yet</p>
          <p class="text-xs text-slate-400 mt-1 max-w-md">Open <strong class="text-amber-400">Share Cam Link</strong> on a camera operator's phone and tap <strong class="text-emerald-400">START BROADCAST</strong>. (<strong class="text-slate-300">Live Link</strong> is for spectators only)</p>
          <div class="flex flex-wrap items-center justify-center gap-2 mt-4">
            <button type="button"
                    @click="const url = `${window.location.origin}/broadcast/camera/${roomId}${camKey ? '?cam_key=' + encodeURIComponent(camKey) : ''}`; if (navigator.share) { navigator.share({ title: 'Join as Camera Broadcaster', url }).catch(() => {}); } else { navigator.clipboard.writeText(url).then(() => showToast('🔗 Camera Broadcaster link copied!')); }"
                    class="px-3.5 py-2 rounded-xl bg-amber-500 hover:bg-amber-400 text-slate-950 font-black text-xs transition cursor-pointer">
              🔗 Copy Camera Link (Phone)
            </button>
            <a :href="`/broadcast/camera/${roomId}${camKey ? '?cam_key=' + encodeURIComponent(camKey) : ''}`" target="_blank"
               class="px-3.5 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-500 text-white font-black text-xs transition">
              📹 Open Camera Here
            </a>
            <button type="button"
                    @click="$dispatch('open-broadcast-tutorial', { tab: 'multi' })"
                    class="px-3.5 py-2 rounded-xl bg-slate-800 hover:bg-slate-700 border border-white/15 text-amber-300 font-black text-xs transition cursor-pointer">
              📖 How to Broadcast Guide
            </button>
          </div>
        </div>
      </div>
    </div>

    <!-- Right Column: Controls - Stacked on mobile, sidebar on desktop -->
    <div class="space-y-3 lg:sticky lg:top-16 lg:space-y-4 min-w-0">
      <!-- Audio Mixer -->
      <div class="rounded-2xl bg-slate-900/75 border border-white/10 p-3 lg:p-4">
        <h3 class="font-bold text-base mb-3 flex items-center gap-2">
          <svg class="w-5 h-5 text-emerald-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 11a7 7 0 01-7 7m0 0a7 7 0 01-7-7m7 7v4m0 0H8m4 0h4m-4-8a3 3 0 01-3-3V5a3 3 0 116 0v6m0 0H8" />
          </svg>
          Audio Mixer
        </h3>
        <div class="space-y-3">
          <div>
            <label class="flex items-center justify-between text-sm mb-1">
              <span class="text-slate-400">Master</span>
              <span class="font-mono" x-text="audioMixer.master + '%'"></span>
            </label>
            <input type="range" min="0" max="100" step="1" 
                   x-model="audioMixer.master"
                   @change="updateAudioMixer()"
                   class="w-full h-2 bg-slate-800 rounded-lg appearance-none accent-emerald-500 cursor-pointer">
          </div>
          <template x-for="cam in cameras" :key="cam.id">
            <div class="rounded-xl bg-slate-900/50 p-3 border border-white/5">
              <div class="flex items-center gap-2 mb-2 flex-wrap">
                <span class="px-2 py-1 rounded bg-slate-800 text-xs font-medium text-white" x-text="cam.label"></span>
                <span class="text-xs text-slate-400" x-text="cam.id === activeCameraId ? '● LIVE' : 'STANDBY'"></span>
                <span class="ml-auto px-2 py-0.5 rounded-full text-xs"
                      :class="cam.audioEnabled ? 'bg-emerald-500/20 text-emerald-400' : 'bg-rose-500/20 text-rose-400'">
                  <span x-text="cam.audioEnabled ? 'ON' : 'MUTED'"></span>
                </span>
              </div>
              <div class="flex items-center gap-2">
                <button @click="toggleCameraAudio(cam.id)" 
                        class="px-3 py-1.5 rounded-lg text-sm font-medium transition min-h-[40px]"
                        :class="cam.audioEnabled ? 'bg-rose-600 hover:bg-rose-500 text-white' : 'bg-emerald-600 hover:bg-emerald-500 text-white'">
                  <span x-text="cam.audioEnabled ? 'Mute' : 'Unmute'"></span>
                </button>
                <input type="range" min="0" max="100" step="5"
                       x-model="cam.audioLevel"
                       @change="updateAudioMixer()"
                       class="flex-1 h-2 bg-slate-800 rounded-lg appearance-none accent-amber-500 cursor-pointer">
                <span class="font-mono text-sm w-10" x-text="cam.audioLevel + '%'"></span>
              </div>
            </div>
          </template>
          <div class="rounded-xl bg-amber-500/10 border border-amber-500/20 p-3">
            <div class="flex items-center gap-2 mb-2">
              <span class="px-2 py-1 rounded bg-amber-600 text-xs font-black text-white">COMMENTARY</span>
              <span class="text-xs text-slate-400">Director microphone</span>
            </div>
            <div class="flex items-center gap-2">
              <button @click="toggleCommentaryMic" 
                      class="px-3 py-2 rounded-lg font-medium transition min-h-[40px]"
                      :class="commentaryMicOn ? 'bg-amber-600 text-white' : 'bg-slate-800 border border-white/10 text-white'">
                <span x-text="commentaryMicOn ? '🔴 LIVE' : 'Start Commentary'"></span>
              </button>
              <input type="range" min="0" max="100" step="5"
                     x-model="commentaryLevel"
                     @change="updateAudioMixer()"
                     class="flex-1 h-2 bg-slate-800 rounded-lg appearance-none accent-amber-500 cursor-pointer">
              <span class="font-mono text-sm w-10" x-text="commentaryLevel + '%'"></span>
            </div>
          </div>
        </div>
      </div>

      <!-- Scoreboard Controls -->
      <div class="rounded-2xl bg-slate-900/75 border border-white/10 p-3 lg:p-4">
        <div class="flex items-center justify-between mb-3">
          <h3 class="font-bold text-base flex items-center gap-2">
            <svg class="w-5 h-5 text-blue-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
              <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-6 9l2 2 4-4" />
            </svg>
            Live Scoreboard
          </h3>
          <button type="button" @click="syncScoreboardDb()" class="px-2.5 py-1 rounded-lg bg-blue-600/30 hover:bg-blue-600/50 border border-blue-400/30 text-blue-200 text-xs font-bold cursor-pointer">🔄 Sync DB</button>
        </div>
        <div class="grid grid-cols-2 gap-2 mb-3">
          <div class="rounded-xl bg-slate-900 p-3">
            <p class="text-xs text-slate-400" x-text="scoreboard.team1.name"></p>
            <p class="font-black text-xl" x-text="scoreboard.team1.runs + '/' + scoreboard.team1.wickets"></p>
            <p class="text-xs text-slate-400" x-text="scoreboard.team1.overs + ' ov'"></p>
          </div>
          <div class="rounded-xl bg-slate-900 p-3">
            <p class="text-xs text-slate-400" x-text="scoreboard.team2.name"></p>
            <p class="font-black text-xl" x-text="scoreboard.team2.runs + '/' + scoreboard.team2.wickets"></p>
            <p class="text-xs text-slate-400" x-text="scoreboard.team2.overs + ' ov'"></p>
          </div>
        </div>
        <div class="grid grid-cols-3 gap-2 mb-3">
          <input type="number" x-model.number="scoreboard.team1.runs" @input.debounce.350ms="updateScoreboard()" @change="updateScoreboard()" class="col-span-2 px-3 py-2 rounded-xl bg-slate-800 border border-white/10 text-white text-center" placeholder="Team 1 Runs">
          <input type="number" x-model.number="scoreboard.team1.wickets" @input.debounce.350ms="updateScoreboard()" @change="updateScoreboard()" class="px-3 py-2 rounded-xl bg-slate-800 border border-white/10 text-white text-center" placeholder="Wkts" max="10">
          <input type="number" x-model.number="scoreboard.team2.runs" @input.debounce.350ms="updateScoreboard()" @change="updateScoreboard()" class="col-span-2 px-3 py-2 rounded-xl bg-slate-800 border border-white/10 text-white text-center" placeholder="Team 2 Runs">
          <input type="number" x-model.number="scoreboard.team2.wickets" @input.debounce.350ms="updateScoreboard()" @change="updateScoreboard()" class="px-3 py-2 rounded-xl bg-slate-800 border border-white/10 text-white text-center" placeholder="Wkts" max="10">
        </div>
        <div class="grid grid-cols-2 gap-2 mb-3">
          <input type="text" x-model="scoreboard.team1.overs" @input.debounce.350ms="updateScoreboard()" @change="updateScoreboard()" class="px-3 py-2 rounded-xl bg-slate-800 border border-white/10 text-white text-center" placeholder="Overs (e.g. 12.4)">
          <input type="text" x-model="scoreboard.team2.overs" @input.debounce.350ms="updateScoreboard()" @change="updateScoreboard()" class="px-3 py-2 rounded-xl bg-slate-800 border border-white/10 text-white text-center" placeholder="Overs">
        </div>
        <div class="grid grid-cols-2 gap-2 mb-3">
          <select x-model="scoreboard.activeInning" @change="handleInningChange()" class="px-3 py-2 rounded-xl bg-slate-800 border border-white/10 text-white text-sm">
            <option value="1">1st Innings</option>
            <option value="2">2nd Innings</option>
          </select>
          <select x-model="scoreboard.matchStatus" @change="updateScoreboard()" class="px-3 py-2 rounded-xl bg-slate-800 border border-white/10 text-white text-sm">
            <option value="scheduled">Scheduled</option>
            <option value="live">Live</option>
            <option value="completed">Completed</option>
            <option value="abandoned">Abandoned</option>
          </select>
        </div>

        <!-- Batters & Bowler Controls -->
        <div class="rounded-xl bg-slate-900/90 border border-white/10 p-2.5 mb-3 space-y-2">
          <div class="flex items-center justify-between">
            <span class="text-[11px] font-bold uppercase tracking-wider text-emerald-400">Batters &amp; Bowler</span>
            <button type="button" @click="swapStrike()" class="px-2 py-0.5 rounded bg-slate-800 hover:bg-slate-700 border border-white/10 text-[11px] text-amber-300 font-bold cursor-pointer">⇄ Swap Strike</button>
          </div>
          <div class="grid grid-cols-1 gap-1.5">
            <div class="flex items-center gap-1.5">
              <span class="text-[10px] font-black text-emerald-400 w-10 shrink-0">BAT*</span>
              <input type="text" x-model="scoreboard.striker.player_name" @input.debounce.350ms="updateScoreboard()" @change="updateScoreboard()" placeholder="Striker name" class="flex-1 min-w-0 px-2.5 py-1.5 rounded-lg bg-slate-800 border border-white/10 text-white text-xs">
              <span class="text-[11px] font-mono text-emerald-300 shrink-0" x-text="(scoreboard.striker.runs_scored || 0) + '(' + (scoreboard.striker.balls_faced || 0) + ')'"></span>
            </div>
            <template x-if="battingSquadPlayers().length > 0">
              <select @change="pickPlayerFromSquad('striker', $event.target.value); $event.target.value=''" class="w-full px-2 py-1 rounded-lg bg-slate-800/80 border border-white/10 text-[11px] text-slate-300">
                <option value="">↳ Pick Striker from Match Squad...</option>
                <template x-for="p in battingSquadPlayers()" :key="'ds1-' + p.id">
                  <option :value="p.id" x-text="p.player_name + ' (' + p.runs_scored + '/' + p.balls_faced + ')'"></option>
                </template>
              </select>
            </template>
            <div class="flex items-center gap-1.5">
              <span class="text-[10px] font-bold text-slate-400 w-10 shrink-0">BAT 2</span>
              <input type="text" x-model="scoreboard.nonStriker.player_name" @input.debounce.350ms="updateScoreboard()" @change="updateScoreboard()" placeholder="Non-striker name" class="flex-1 min-w-0 px-2.5 py-1.5 rounded-lg bg-slate-800 border border-white/10 text-white text-xs">
              <span class="text-[11px] font-mono text-slate-300 shrink-0" x-text="(scoreboard.nonStriker.runs_scored || 0) + '(' + (scoreboard.nonStriker.balls_faced || 0) + ')'"></span>
            </div>
            <template x-if="battingSquadPlayers().length > 0">
              <select @change="pickPlayerFromSquad('nonStriker', $event.target.value); $event.target.value=''" class="w-full px-2 py-1 rounded-lg bg-slate-800/80 border border-white/10 text-[11px] text-slate-300">
                <option value="">↳ Pick Non-Striker from Match Squad...</option>
                <template x-for="p in battingSquadPlayers()" :key="'ds2-' + p.id">
                  <option :value="p.id" x-text="p.player_name + ' (' + p.runs_scored + '/' + p.balls_faced + ')'"></option>
                </template>
              </select>
            </template>
            <div class="flex items-center gap-1.5">
              <span class="text-[10px] font-black text-rose-400 w-10 shrink-0">BOWL</span>
              <input type="text" x-model="scoreboard.bowler.player_name" @input.debounce.350ms="updateScoreboard()" @change="updateScoreboard()" placeholder="Bowler name" class="flex-1 min-w-0 px-2.5 py-1.5 rounded-lg bg-slate-800 border border-white/10 text-white text-xs">
              <span class="text-[11px] font-mono text-rose-300 shrink-0" x-text="(scoreboard.bowler.overs_bowled || '0.0') + '-' + (scoreboard.bowler.runs_conceded || 0) + '-' + (scoreboard.bowler.wickets_taken || 0)"></span>
            </div>
            <template x-if="bowlingSquadPlayers().length > 0">
              <select @change="pickPlayerFromSquad('bowler', $event.target.value); $event.target.value=''" class="w-full px-2 py-1 rounded-lg bg-slate-800/80 border border-white/10 text-[11px] text-slate-300">
                <option value="">↳ Pick Bowler from Match Squad...</option>
                <template x-for="p in bowlingSquadPlayers()" :key="'dbw-' + p.id">
                  <option :value="p.id" x-text="p.player_name + ' (' + p.overs_bowled + '-' + p.wickets_taken + ')'"></option>
                </template>
              </select>
            </template>
          </div>
        </div>

        <!-- Quick Ball-by-Ball Scorer -->
        <div class="rounded-xl bg-slate-900/90 border border-white/10 p-2.5 space-y-2">
          <div class="flex items-center justify-between gap-2">
            <span class="text-[11px] font-bold uppercase tracking-wider text-amber-400">Ball-by-Ball</span>
            <div class="flex items-center gap-1.5">
              <button type="button" @click="clearThisOver()" class="px-2 py-0.5 rounded bg-slate-800 hover:bg-slate-700 text-[10px] text-slate-300 cursor-pointer">New Over</button>
              <button type="button" @click="undoLastBall()" :disabled="scoreHistory.length === 0" class="px-2 py-0.5 rounded bg-slate-800 hover:bg-slate-700 disabled:opacity-40 text-[10px] text-amber-300 font-bold cursor-pointer">↩ Undo</button>
            </div>
          </div>
          <div class="grid grid-cols-5 gap-1.5">
            <button type="button" @click="scoreBall({ runs: 0, legal: true, label: '0' })" class="py-1.5 rounded-lg bg-slate-800 hover:bg-slate-700 text-xs font-black cursor-pointer">0</button>
            <button type="button" @click="scoreBallWithWagon({ runs: 1, legal: true, label: '1' })" class="py-1.5 rounded-lg bg-slate-800 hover:bg-slate-700 text-xs font-black cursor-pointer">1</button>
            <button type="button" @click="scoreBallWithWagon({ runs: 2, legal: true, label: '2' })" class="py-1.5 rounded-lg bg-slate-800 hover:bg-slate-700 text-xs font-black cursor-pointer">2</button>
            <button type="button" @click="scoreBallWithWagon({ runs: 3, legal: true, label: '3' })" class="py-1.5 rounded-lg bg-slate-800 hover:bg-slate-700 text-xs font-black cursor-pointer">3</button>
            <button type="button" @click="scoreBallWithWagon({ runs: 4, legal: true, label: '4', isFour: true })" class="py-1.5 rounded-lg bg-emerald-700 hover:bg-emerald-600 text-xs font-black cursor-pointer">4</button>
            <button type="button" @click="scoreBallWithWagon({ runs: 6, legal: true, label: '6', isSix: true })" class="py-1.5 rounded-lg bg-amber-600 hover:bg-amber-500 text-xs font-black cursor-pointer">6</button>
            <button type="button" @click="scoreBall({ runs: 0, legal: true, wicket: true, label: 'W' })" class="py-1.5 rounded-lg bg-rose-700 hover:bg-rose-600 text-xs font-black cursor-pointer">W</button>
            <button type="button" @click="scoreBall({ runs: 1, legal: false, wide: true, label: 'Wd' })" class="py-1.5 rounded-lg bg-orange-700 hover:bg-orange-600 text-xs font-black cursor-pointer">Wd</button>
            <button type="button" @click="scoreBall({ runs: 1, legal: false, noBall: true, label: 'NB' })" class="py-1.5 rounded-lg bg-orange-600 hover:bg-orange-500 text-xs font-black cursor-pointer">NB</button>
            <button type="button" @click="scoreBallWithWagon({ runs: 5, batRuns: 4, legal: false, noBall: true, isFour: true, label: 'NB+4' })" class="py-1.5 rounded-lg bg-purple-700 hover:bg-purple-600 text-[10px] font-black cursor-pointer">NB+4</button>
          </div>
          <div x-show="scoreboard.thisOver && scoreboard.thisOver.length > 0" class="flex items-center gap-1 flex-wrap pt-1">
            <span class="text-[10px] text-slate-400 mr-1">Over:</span>
            <template x-for="(b, idx) in scoreboard.thisOver.slice(-8)" :key="'do-' + idx">
              <span class="px-1.5 py-0.5 rounded-full text-[10px] font-black bg-slate-800 border border-white/15" x-text="formatBallLabel(b)"></span>
            </template>
          </div>
        </div>
      </div>

      <!-- Graphics & Event Controls -->
      <div class="rounded-2xl bg-slate-900/75 border border-white/10 p-3 lg:p-4">
        <div class="flex items-center justify-between gap-2 mb-3">
          <h3 class="font-bold text-base flex items-center gap-2">
            <svg class="w-5 h-5 text-purple-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
              <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M7 21a4 4 0 01-4-4V5a2 2 0 012-2h4a2 2 0 012 2v12a4 4 0 01-4 4zm0 0h12a2 2 0 002-2v-4a2 2 0 00-2-2h-2.343M11 7.343l1.657-1.657a2 2 0 012.828 0l2.829 2.829a2 2 0 010 2.828l-8.486 8.485M7 17a.75.75 0 00-.75.75v2a.75.75 0 001.5 0v-2A.75.75 0 007 17z" />
            </svg>
            Graphics &amp; Events
          </h3>
          <label class="flex items-center gap-1 text-[11px] text-emerald-300 cursor-pointer">
            <input type="checkbox" x-model="autoScoreFromEvents" class="rounded text-emerald-500">
            <span>+Auto Score</span>
          </label>
        </div>
        <!-- Event Buttons - Responsive grid -->
        <div class="grid grid-cols-3 gap-2 mb-3">
          <button @click="triggerEvent('four', '🏏 FOUR RUNS!')" class="px-3 py-2 rounded-xl bg-green-600 hover:bg-green-500 text-white font-black text-sm transition min-h-[40px]">4</button>
          <button @click="triggerEvent('six', '💥 MAXIMUM SIX!')" class="px-3 py-2 rounded-xl bg-amber-600 hover:bg-amber-500 text-white font-black text-sm transition min-h-[40px]">6</button>
          <button @click="triggerEvent('wicket', '☝️ WICKET! OUT!')" class="px-3 py-2 rounded-xl bg-rose-600 hover:bg-rose-500 text-white font-black text-sm transition min-h-[40px]">W</button>
          <button @click="triggerEvent('no-ball', '⚪ NO BALL!')" class="px-3 py-2 rounded-xl bg-orange-600 hover:bg-orange-500 text-white font-black text-sm transition min-h-[40px]">NB</button>
          <button @click="triggerEvent('free-hit', '🆓 FREE HIT!')" class="px-3 py-2 rounded-xl bg-purple-600 hover:bg-purple-500 text-white font-black text-sm transition min-h-[40px]">FH</button>
          <button @click="triggerEvent('drinks', '🥤 DRINKS BREAK')" class="px-3 py-2 rounded-xl bg-blue-600 hover:bg-blue-500 text-white font-black text-sm transition min-h-[40px]">🥤</button>
        </div>
        <div class="rounded-xl bg-slate-900 p-3 border border-white/5 mb-3 space-y-2.5">
          <div class="flex items-center justify-between gap-2">
            <label class="flex items-center gap-2 cursor-pointer">
              <input type="checkbox" x-model="graphics.sponsorLogo.visible" @change="updateGraphics()" class="rounded text-emerald-500 border-white/20">
              <span class="text-sm font-medium">Sponsor Logo</span>
            </label>
            <button type="button" x-show="graphics.sponsorLogo.url" @click="clearSponsorLogo()" class="px-2 py-0.5 rounded bg-slate-800 hover:bg-slate-700 text-[10px] text-rose-300 font-bold cursor-pointer">✕ Remove</button>
          </div>

          <div class="flex items-center gap-2">
            <label class="flex-1 px-3 py-2 rounded-xl bg-indigo-600/20 hover:bg-indigo-600/30 border border-indigo-400/30 text-indigo-200 text-xs font-bold text-center cursor-pointer transition">
              <span>📁 Choose Image from Device</span>
              <input type="file" accept="image/*" @change="handleSponsorFileUpload($event)" class="hidden">
            </label>
            <template x-if="graphics.sponsorLogo.url">
              <img :src="graphics.sponsorLogo.url" alt="Sponsor preview" class="h-9 w-auto max-w-[90px] object-contain rounded-lg bg-black/50 p-1 border border-white/10 shrink-0">
            </template>
          </div>

          <input type="url" autocomplete="off" x-model="graphics.sponsorLogo.url" @input.debounce.400ms="updateGraphics()" @change="updateGraphics()" placeholder="Or paste image URL (https://...)" class="w-full px-3 py-2 rounded-xl bg-slate-800 border border-white/10 text-white text-xs">
        </div>

        <!-- 1-Click Live TV Broadcast Graphics Overlays -->
        <div class="rounded-xl bg-slate-900 p-3 border border-white/10">
          <div class="flex items-center justify-between mb-2">
            <span class="text-xs font-bold text-purple-300 uppercase">TV Graphics (Live Viewers)</span>
            <button x-show="graphics.overlayPanel" @click="toggleOverlayPanel('')" class="px-2 py-0.5 rounded bg-slate-700 text-[10px] text-white font-bold cursor-pointer">✖ Hide</button>
          </div>
          <div class="grid grid-cols-3 gap-1.5">
            <button @click="toggleOverlayPanel('full_scorecard')" :class="graphics.overlayPanel === 'full_scorecard' ? 'bg-purple-600 ring-2 ring-purple-300' : 'bg-slate-800 hover:bg-slate-700'" class="px-2 py-2 rounded-lg text-[11px] font-bold cursor-pointer">📊 Scorecard</button>
            <button @click="toggleOverlayPanel('squad')" :class="graphics.overlayPanel === 'squad' ? 'bg-purple-600 ring-2 ring-purple-300' : 'bg-slate-800 hover:bg-slate-700'" class="px-2 py-2 rounded-lg text-[11px] font-bold cursor-pointer">📋 Squads</button>
            <button @click="toggleOverlayPanel('remaining_batters')" :class="graphics.overlayPanel === 'remaining_batters' ? 'bg-purple-600 ring-2 ring-purple-300' : 'bg-slate-800 hover:bg-slate-700'" class="px-2 py-2 rounded-lg text-[11px] font-bold cursor-pointer">🏃 Rem. Bat</button>
            <button @click="toggleOverlayPanel('bowlers')" :class="graphics.overlayPanel === 'bowlers' ? 'bg-purple-600 ring-2 ring-purple-300' : 'bg-slate-800 hover:bg-slate-700'" class="px-2 py-2 rounded-lg text-[11px] font-bold cursor-pointer">🎳 Bowlers</button>
            <button @click="toggleOverlayPanel('match_info')" :class="graphics.overlayPanel === 'match_info' ? 'bg-purple-600 ring-2 ring-purple-300' : 'bg-slate-800 hover:bg-slate-700'" class="px-2 py-2 rounded-lg text-[11px] font-bold cursor-pointer">🏏 Match Info</button>
            <button @click="toggleOverlayPanel('wagon_wheel')" :class="graphics.overlayPanel === 'wagon_wheel' ? 'bg-emerald-600 ring-2 ring-emerald-300' : 'bg-slate-800 hover:bg-slate-700'" class="px-2 py-2 rounded-lg text-[11px] font-bold cursor-pointer">🎯 Wagon</button>
            <button @click="toggleOverlayPanel('')" class="px-2 py-2 rounded-lg bg-slate-800 hover:bg-slate-700 text-slate-300 text-[11px] font-bold col-span-3 cursor-pointer">✖ Clear Overlay</button>
          </div>
        </div>
      </div>

      <!-- YouTube / Facebook Live Broadcast Control Panel -->
      <div class="rounded-2xl bg-slate-900/75 border border-red-500/25 p-3 lg:p-4 space-y-3">
        <div class="flex items-center justify-between gap-2">
          <h3 class="font-bold text-base flex items-center gap-2 text-white">
            <span>📡</span>
            <span>YouTube / Facebook Live</span>
          </h3>
          <span class="px-2 py-0.5 rounded-full text-[10px] font-black uppercase"
                :class="rtmpStatus.status === 'live' ? 'bg-red-600 text-white animate-pulse' : (rtmpStatus.status === 'starting' ? 'bg-amber-500 text-slate-950' : 'bg-slate-800 text-slate-400')"
                x-text="rtmpStatus.status || 'idle'"></span>
        </div>

        <!-- Tab 1: Restream Program Feed TO YouTube / Facebook (RTMP) -->
        <div class="rounded-xl bg-slate-950/80 border border-white/10 p-2.5 space-y-2 text-xs">
          <div class="text-[10px] font-black uppercase tracking-wider text-amber-300">Go Live TO YouTube &amp; Facebook (with TV Scoreboard)</div>

          <div>
            <div class="flex items-center justify-between mb-1">
              <span class="text-[11px] text-slate-300 font-bold">YouTube Stream Key / RTMP</span>
              <button type="button" @click="autoCreateRtmpBroadcast('youtube')" :disabled="rtmpAutoCreating" class="px-2 py-0.5 rounded bg-red-600 hover:bg-red-500 text-[10px] font-black text-white cursor-pointer">✨ Auto-Create</button>
            </div>
            <input type="password" autocomplete="new-password" x-model="rtmpYoutubeKey" placeholder="YouTube Stream Key (xxxx-xxxx-xxxx-xxxx)" class="w-full px-2.5 py-1.5 rounded-lg bg-slate-800 border border-white/10 text-white text-xs">
          </div>

          <div>
            <div class="flex items-center justify-between mb-1">
              <span class="text-[11px] text-slate-300 font-bold">Facebook Stream Key / RTMPS</span>
              <button type="button" @click="autoCreateRtmpBroadcast('facebook')" :disabled="rtmpAutoCreating" class="px-2 py-0.5 rounded bg-blue-600 hover:bg-blue-500 text-[10px] font-black text-white cursor-pointer">✨ Auto-Create</button>
            </div>
            <input type="password" autocomplete="new-password" x-model="rtmpFacebookKey" placeholder="Facebook Stream Key (FB-...)" class="w-full px-2.5 py-1.5 rounded-lg bg-slate-800 border border-white/10 text-white text-xs">
          </div>

          <div class="flex items-center gap-2 pt-1">
            <template x-if="rtmpStatus.status !== 'live' && rtmpStatus.status !== 'starting'">
              <button type="button" @click="startRtmpRestream()" :disabled="rtmpStarting" class="w-full py-2 rounded-xl bg-gradient-to-r from-red-600 to-indigo-600 hover:from-red-500 hover:to-indigo-500 text-white font-black text-xs cursor-pointer">
                <span x-text="rtmpStarting ? 'Starting RTMP...' : '📡 Start YouTube / FB Live'"></span>
              </button>
            </template>
            <template x-if="rtmpStatus.status === 'live' || rtmpStatus.status === 'starting'">
              <button type="button" @click="stopRtmpRestream()" class="w-full py-2 rounded-xl bg-rose-700 hover:bg-rose-600 text-white font-black text-xs cursor-pointer">
                ⏹️ Stop YT/FB Restream (<span x-text="rtmpStatus.chunksSent || 0"></span>s)
              </button>
            </template>
          </div>
          <p x-show="rtmpStatus.error" class="text-[10px] text-rose-400 break-words" x-text="rtmpStatus.error"></p>
        </div>

        <!-- Tab 2: Embed Watch URL on Public /live Viewer -->
        <div class="rounded-xl bg-slate-950/80 border border-white/10 p-2.5 space-y-2 text-xs">
          <div class="flex items-center justify-between">
            <span class="text-[10px] font-black uppercase tracking-wider text-emerald-300">Embed YT/FB Stream on /live</span>
            <label class="flex items-center gap-1 text-[11px] cursor-pointer">
              <input type="checkbox" x-model="externalStream.active" @change="updateExternalStream()" class="rounded text-emerald-500">
              <span>Show on /live</span>
            </label>
          </div>
          <div class="flex items-center gap-1.5">
            <input type="url" x-model="externalStream.url" placeholder="https://youtube.com/watch?v=... or facebook.com/.../videos/..." class="flex-1 min-w-0 px-2.5 py-1.5 rounded-lg bg-slate-800 border border-white/10 text-white text-xs">
            <button type="button" @click="externalStream.active = true; updateExternalStream()" class="px-2.5 py-1.5 rounded-lg bg-emerald-600 hover:bg-emerald-500 text-white font-black text-xs shrink-0 cursor-pointer">Load</button>
          </div>
        </div>
      </div>

      <!-- Live Ball-by-Ball Commentary Feed (For Commentator) -->
      <div class="rounded-2xl bg-slate-900/75 border border-white/10 p-3 lg:p-4 space-y-2">
        <div class="flex items-center justify-between">
          <h3 class="font-bold text-sm flex items-center gap-1.5 text-amber-300">
            <span>🎙️</span>
            <span>Live Commentary &amp; Zones</span>
          </h3>
          <span class="text-[10px] font-mono text-slate-400" x-text="(scoreboard.commentary || []).length + ' balls'"></span>
        </div>
        <div class="max-h-56 overflow-y-auto space-y-1.5 pr-1">
          <template x-if="!scoreboard.commentary || scoreboard.commentary.length === 0">
            <p class="text-[11px] text-slate-400 italic py-2 text-center">Score balls above to generate live zone commentary &amp; Wagon-Wheel rays.</p>
          </template>
          <template x-for="(c, ci) in (scoreboard.commentary || []).slice(0, 15)" :key="'dc-' + (c.id || ci)">
            <div class="p-2 rounded-xl bg-slate-950/90 border border-white/10 text-[11px] space-y-0.5">
              <div class="flex items-center justify-between gap-1.5">
                <span class="font-black text-emerald-300" x-text="(c.ball || '') + ' • ' + (c.heading || '')"></span>
                <span x-show="c.shot" class="px-1.5 py-0.5 rounded bg-amber-500/20 text-amber-300 text-[9px] font-bold" x-text="c.shot"></span>
              </div>
              <p class="text-slate-300 leading-snug" x-text="c.text"></p>
            </div>
          </template>
        </div>
      </div>

      <!-- Replay & DRS Controls -->
      <div class="rounded-2xl bg-slate-900/75 border border-white/10 p-3 lg:p-4" x-show="cameras.length > 0">
        <h3 class="font-bold text-base mb-3 flex items-center gap-2">
          <svg class="w-5 h-5 text-rose-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z" />
          </svg>
          Replay &amp; DRS (Easy)
        </h3>
        <div x-show="!graphics.replayMode" class="space-y-3">
          <div class="grid grid-cols-2 gap-2">
            <select x-model="replayCameraId" class="px-3 py-2 rounded-xl bg-slate-800 border border-white/10 text-white text-xs">
              <option value="">Select Camera</option>
              <template x-for="cam in cameras" :key="cam.id">
                <option :value="cam.id" x-text="cam.label"></option>
              </template>
            </select>
            <select x-model="replaySpeed" class="px-3 py-2 rounded-xl bg-slate-800 border border-white/10 text-white text-xs">
              <option value="1.0">1.0x (Live)</option>
              <option value="0.5">0.5x (Slow)</option>
              <option value="0.25">0.25x (Ultra Slow)</option>
              <option value="0.1">0.1x (Frame-by-frame)</option>
            </select>
          </div>
          <div class="grid grid-cols-1 gap-2">
            <input type="number" x-model.number="replayDuration" min="5000" max="60000" step="1000" placeholder="Duration (ms)" class="px-3 py-2 rounded-xl bg-slate-800 border border-white/10 text-white text-center text-sm">
            <div class="grid grid-cols-2 gap-2">
              <button @click="saveReplayClip" class="px-3 py-2 rounded-xl bg-amber-500 hover:bg-amber-400 text-slate-950 font-black text-xs transition min-h-[42px] cursor-pointer" :disabled="!replayCameraId">
                📸 Save Clip (Standby)
              </button>
              <button @click="triggerReplay" class="px-3 py-2 rounded-xl bg-rose-600 hover:bg-rose-500 text-white font-black text-xs transition min-h-[42px] cursor-pointer" :disabled="!replayCameraId">
                🔴 Play Live Replay
              </button>
            </div>
            <button @click="playDualCamReplay" x-show="cameras.length >= 2 || savedClips.length >= 2" class="w-full px-3 py-2 rounded-xl bg-indigo-600 hover:bg-indigo-500 text-white font-black text-xs transition min-h-[38px] cursor-pointer">
              🎬 Play 2 Angles Split ON AIR
            </button>
          </div>
          <p class="text-[11px] text-slate-400 text-center">Save Clip adds a new Standby Card (old clips stay saved!)</p>

          <!-- Standby Preview DRS Controls (Local to Director only!) -->
          <div x-show="replayPreviewMode" class="space-y-2 border-t border-amber-500/30 pt-3">
            <div class="flex items-center justify-between px-2.5 py-1.5 rounded-lg bg-amber-500/20 border border-amber-400/30 text-amber-200 text-xs font-bold">
              <span>🎞 STANDBY PREVIEW</span>
              <button @click="publishReplayOnAir(true)" class="px-2 py-0.5 rounded bg-rose-600 hover:bg-rose-500 text-white text-[11px] font-black cursor-pointer">Send This ON AIR</button>
            </div>
            <div x-show="activeAngleClips.length >= 2" class="flex items-center gap-1 flex-wrap">
              <button @click="switchReplayAngle('split')" :class="replayDualMode ? 'bg-indigo-600 text-white' : 'bg-slate-800 text-slate-300'" class="px-2 py-1 rounded text-[10px] font-black cursor-pointer">🔀 Split Both</button>
              <template x-for="(ac, aIdx) in activeAngleClips" :key="'ds-ang-' + ac.id">
                <button @click="switchReplayAngle(aIdx)" :class="!replayDualMode && activeAngleIdx === aIdx ? 'bg-amber-500 text-slate-950' : 'bg-slate-800 text-slate-300'" class="px-2 py-1 rounded text-[10px] font-black cursor-pointer" x-text="'📹 ' + ac.camLabel"></button>
              </template>
            </div>
            <div class="grid grid-cols-3 gap-1.5">
              <button @click="drsPause" class="px-2 py-1.5 rounded-lg bg-slate-800 hover:bg-slate-700 text-white text-xs cursor-pointer" x-text="replayPaused ? '▶ Play' : '⏸ Pause'"></button>
              <button @click="drsStep('prev')" class="px-2 py-1.5 rounded-lg bg-slate-800 hover:bg-slate-700 text-white text-xs cursor-pointer">⏮ Prev</button>
              <button @click="drsStep('next')" class="px-2 py-1.5 rounded-lg bg-slate-800 hover:bg-slate-700 text-white text-xs cursor-pointer">⏭ Next</button>
            </div>
            <div class="flex items-center gap-2 text-xs">
              <span class="text-slate-400">Zoom</span>
              <input type="range" min="1" max="4" step="0.1" x-model="drsZoom" @input="updateDRSZoom()" @change="updateDRSZoom()" class="flex-1 h-2 bg-slate-800 rounded-lg accent-amber-500 cursor-pointer">
              <span class="font-mono w-8" x-text="drsZoom + 'x'"></span>
              <button @click="clearReplayPreview()" class="px-2 py-1 rounded bg-slate-700 text-slate-200 text-[11px] cursor-pointer">Clear</button>
            </div>
          </div>
        </div>

        <div x-show="graphics.replayMode" class="space-y-3 border-t border-white/10 pt-3">
          <div class="flex items-center gap-2 p-3 rounded-xl bg-rose-600/20 border border-rose-500/30">
            <div class="px-3 py-1.5 rounded-full bg-rose-600 text-white font-black text-sm animate-pulse">REPLAY ACTIVE</div>
            <div class="ml-auto font-mono text-sm" x-text="replayTimeRemaining + 's remaining'"></div>
          </div>
          <div class="rounded-xl bg-slate-900/50 p-3 border border-white/5">
            <h4 class="font-bold text-sm mb-2 text-amber-400">DRS &amp; Angle Switcher</h4>
            <div x-show="activeAngleClips.length >= 2" class="flex items-center gap-1 flex-wrap mb-2">
              <button @click="switchReplayAngle('split')" :class="replayDualMode ? 'bg-indigo-600 text-white' : 'bg-slate-800 text-slate-300'" class="px-2 py-1 rounded text-[11px] font-black cursor-pointer">🔀 Split Both</button>
              <template x-for="(ac, aIdx) in activeAngleClips" :key="'do-ang-' + ac.id">
                <button @click="switchReplayAngle(aIdx)" :class="!replayDualMode && activeAngleIdx === aIdx ? 'bg-rose-600 text-white' : 'bg-slate-800 text-slate-300'" class="px-2 py-1 rounded text-[11px] font-black cursor-pointer" x-text="'📹 ' + ac.camLabel"></button>
              </template>
            </div>
            <div class="grid grid-cols-2 gap-2">
              <button @click="drsPause" class="px-3 py-2 rounded-lg bg-slate-800 hover:bg-slate-700 text-white text-sm font-medium min-h-[40px]" x-text="replayPaused ? '▶ Resume' : '⏸ Pause'"></button>
              <button @click="drsExit" class="px-3 py-2 rounded-lg bg-rose-600 hover:bg-rose-500 text-white text-sm font-medium min-h-[40px]">Exit</button>
            </div>
            <div class="grid grid-cols-2 gap-2 mt-2">
              <button @click="drsStep('prev')" class="px-3 py-2 rounded-lg bg-slate-800 hover:bg-slate-700 text-white text-sm font-medium min-h-[40px]">⏮ Prev</button>
              <button @click="drsStep('next')" class="px-3 py-2 rounded-lg bg-slate-800 hover:bg-slate-700 text-white text-sm font-medium min-h-[40px]">⏭ Next</button>
            </div>
            <div class="mt-2">
              <label class="flex items-center gap-2 text-sm">
                <span class="text-slate-400">Zoom</span>
                <input type="range" min="1" max="4" step="0.1" x-model="drsZoom" @input="updateDRSZoom()" @change="updateDRSZoom()" class="flex-1 h-2 bg-slate-800 rounded-lg appearance-none accent-amber-500 cursor-pointer">
                <span class="font-mono w-8" x-text="drsZoom + 'x'"></span>
              </label>
            </div>
            <div class="mt-2">
              <button @click="saveReplayHighlight" class="w-full px-3 py-2 rounded-lg bg-amber-600 hover:bg-amber-500 text-white font-black text-sm transition min-h-[40px]">
                💾 Save Highlight
              </button>
            </div>
          </div>
        </div>
      </div>

      <!-- Keyboard Shortcuts - Hidden on mobile -->
      <div class="hidden lg:block rounded-2xl bg-slate-900/50 border border-white/5 p-3 text-xs text-slate-500">
        <p class="font-bold mb-2">Keyboard Shortcuts</p>
        <div class="grid grid-cols-2 gap-1">
          <span>1-5</span><span>Switch Camera</span>
          <span>Space</span><span>Toggle Broadcast</span>
          <span>M</span><span>Mute/Unmute Master</span>
          <span>R</span><span>Trigger Replay</span>
          <span>P</span><span>Pause Replay (DRS)</span>
          <span>←/→</span><span>Frame Step (DRS)</span>
          <span>+/-</span><span>Zoom (DRS)</span>
        </div>
      </div>
    </div>
  </main>

  <!-- Toast Notifications -->
  <div class="fixed bottom-6 right-3 left-3 z-50 flex flex-col gap-1.5 items-end lg:items-end lg:right-6 lg:left-auto" x-show="toastMsg" x-transition>
    <div class="px-3 py-2.5 rounded-xl bg-slate-900/95 backdrop-blur border border-white/10 text-white text-sm max-w-md animate-slide-up">
      <span x-text="toastMsg"></span>
    </div>
  </div>

  <!-- Camera Settings Modal -->
  <template x-if="settingsCamera">
    <div class="fixed inset-0 z-50 flex items-center justify-center bg-black/80 backdrop-blur p-3" @click.self="settingsCamera = null" x-transition>
      <div class="w-full max-w-md bg-slate-900 rounded-2xl border border-white/10 p-4">
        <div class="flex items-center justify-between mb-3">
          <h3 class="font-bold text-base" x-text="(settingsCamera?.label || 'Camera') + ' Settings'"></h3>
          <button @click="settingsCamera = null" class="p-2 rounded-xl hover:bg-white/10 text-slate-400" style="min-width: 40px; min-height: 40px;">
            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" /></svg>
          </button>
        </div>
        <div class="space-y-3">
          <div>
            <label class="block text-xs text-slate-400 mb-1">Camera Label</label>
            <input type="text" x-model="settingsCamera.label" @change="updateCameraLabel()" class="w-full px-3 py-2 rounded-xl bg-slate-800 border border-white/10 text-white">
          </div>
          <div>
            <label class="flex items-center gap-2">
              <input type="checkbox" x-model="settingsCamera.audioEnabled" @change="updateAudioMixer()">
              <span class="text-sm">Audio Enabled</span>
            </label>
          </div>
          <div>
            <label class="block text-xs text-slate-400 mb-1">Audio Level</label>
            <input type="range" min="0" max="100" step="5" x-model="settingsCamera.audioLevel" @change="updateAudioMixer()" class="w-full h-2 bg-slate-800 rounded-lg appearance-none accent-amber-500">
          </div>
        </div>
      </div>
    </div>
  </template>
@include('matches.partials.wagon-wheel-modal')
</div>
@include('broadcast.partials.how-to-broadcast-modal', ['defaultTab' => 'multi'])

<script>
function directorControlRoom() {
  return {
    // State
    roomId: null,
    camKey: '',
    isConnected: false,
    cameras: [],
    activeCameraId: null,
    activeCameraLabel: 'No Camera',
    viewerCount: 0,
    showMobileMenu: false,
    
    // Audio Mixer
    audioMixer: {
      master: 80,
      commentaryLevel: 60,
      commentaryMicOn: false
    },
    commentaryMicOn: false,
    commentaryLevel: 60,

    // Scoreboard
    scoreboard: {
      team1: { name: 'Team A', runs: 0, wickets: 0, overs: '0.0' },
      team2: { name: 'Team B', runs: 0, wickets: 0, overs: '0.0' },
      striker: { player_name: '', runs_scored: 0, balls_faced: 0, fours: 0, sixes: 0 },
      nonStriker: { player_name: '', runs_scored: 0, balls_faced: 0, fours: 0, sixes: 0 },
      bowler: { player_name: '', overs_bowled: '0.0', maidens: 0, runs_conceded: 0, wickets_taken: 0 },
      thisOver: [],
      commentary: [],
      wagonWheel: [],
      squad: [],
      totalOvers: 20,
      target: 0,
      activeInning: 1,
      matchStatus: 'live'
    },
    autoScoreFromEvents: true,
    scoreHistory: [],
    wagonModalOpen: false,
    wagonSecondsLeft: 5,
    wagonBattingHand: 'RHB',
    wagonPendingBallOpts: null,
    wagonPendingLabel: '',
    wagonTimerId: null,
    rtmpYoutubeKey: '',
    rtmpFacebookKey: '',
    rtmpYoutubeWatchUrl: '',
    rtmpFacebookWatchUrl: '',
    rtmpStatus: { status: 'idle', platforms: [], chunksSent: 0, error: '' },
    rtmpRestreamer: null,
    rtmpStarting: false,
    rtmpAutoCreating: false,
    externalStream: { url: '', active: false },

    // Graphics
    graphics: {
      eventBanner: { type: '', text: '', visible: false },
      sponsorLogo: { url: '', visible: false },
      overlayPanel: '',
      replayMode: false,
      replayDualMode: false,
      replayCameraId: null,
      replaySpeed: 0.5,
      replayCameraLabel: ''
    },

    // Replay & DRS + Saved Standby Clip Vault
    replayCameraId: '',
    replaySpeed: 0.5,
    replayDuration: 20000,
    replayTimeRemaining: 0,
    replayPaused: false,
    replayPreviewMode: false,
    replayCuedCamId: null,
    drsZoom: 1.0,
    replayBuffers: {},
    replayFrames: [],
    replayFramesDual: [],
    replayDualLabels: ['', ''],
    replayDualMode: false,
    autoCaptureAllCams: true,
    activeAngleClips: [],
    activeAngleIdx: 0,
    replayFrameIdx: 0,
    savedClips: [],
    activeStandbyClipId: null,
    selectedDualClipIds: [],
    replayBufferTimer: null,
    replayPlayTimer: null,
    replayStream: null,
    commentaryMicStream: null,
    commentaryAudioCtx: null,
    commentaryGainNode: null,
    commentaryOutStream: null,
    eventBannerTimer: null,

    // Refs
    programVideo: null,
    webrtcClient: null,
    previewElements: {},
    remoteStreams: {},
    replayCountdownInterval: null,

    // Toast
    toastMsg: '',
    toastTimer: null,

    // Settings Modal
    settingsCamera: null,

    async init() {
      if (this._initialized) return;
      this._initialized = true;
      this.programVideo = this.$refs.programVideo;
      this.camKey = this.$el.dataset.camKey || '';
      this.roomId = this.$el.dataset.roomId || new URLSearchParams(window.location.search).get('room');
      if (!this.roomId) {
        this.roomId = 'match_' + Date.now();
        window.history.replaceState({}, '', `?room=${this.roomId}`);
      }
      this.loadClipsFromIdb();

      this.webrtcClient = new CricWebRTCClient({
        signalingUrl: window.CRIC_SIGNALING_URL || 'http://localhost:3001',
        roomId: this.roomId,
        role: 'director',
        authToken: this.$el.dataset.authToken || '',
        onCamerasUpdate: (cameras, activeId) => {
          const prevMap = new Map(this.cameras.map(c => [c.id, c]));
          this.cameras = cameras.map(c => {
            const old = prevMap.get(c.id);
            return {
              ...c,
              quality: old?.quality || (c.isBroadcasting ? 'Connecting' : 'Standby'),
              latency: old?.latency ?? 0,
              audioEnabled: old?.audioEnabled ?? true,
              audioLevel: old?.audioLevel ?? 80
            };
          });
          const activeSet = new Set(cameras.map(c => c.id));
          Object.keys(this.remoteStreams).forEach(id => {
            if (!activeSet.has(id)) delete this.remoteStreams[id];
          });
          this.activeCameraId = activeId;
          if (!this.replayCameraId || !activeSet.has(this.replayCameraId)) {
            this.replayCameraId = activeId || cameras[0]?.id || '';
          }
          this.updateActiveCameraLabel();
          this.$nextTick(() => this.attachAllStreams());
        },
        onActiveCameraChange: (data) => {
          this.activeCameraId = data.activeCameraId;
          if (!this.replayCameraId || !this.cameras.some(c => c.id === this.replayCameraId)) {
            this.replayCameraId = data.activeCameraId || this.cameras[0]?.id || '';
          }
          this.updateActiveCameraLabel();
          this.attachProgramStream();
        },
        onRemoteTrack: (cameraId, stream) => {
          this.remoteStreams[cameraId] = stream;
          this.$nextTick(() => this.attachAllStreams());
        },
        onCameraStreamRemoved: (cameraId) => {
          delete this.remoteStreams[cameraId];
          this.attachProgramStream();
        },
        onRoomViewersUpdate: (count) => {
          this.viewerCount = count;
        },
        onScoreboardUpdate: (data) => {
          this.scoreboard = this.normalizeScoreboard(data);
        },
        onGraphicsUpdate: (data) => {
          this.graphics = { ...this.graphics, ...data };
        },
        onAudioMixerUpdate: (data) => {
          if (data.master !== undefined) this.audioMixer.master = data.master;
          if (data.commentaryLevel !== undefined) this.commentaryLevel = data.commentaryLevel;
        },
        onDirectorCommentary: (data) => {},
        onProgramRelayRequested: (viewerId) => {
          this.relayProgramToViewer(viewerId);
        },
        onReplayStart: (data) => {
          this.graphics.replayMode = true;
          this.graphics.replayCameraId = data.cameraId || this.replayCameraId;
          this.graphics.replaySpeed = data.speed || this.replaySpeed;
          this.replayTimeRemaining = Math.ceil((data.duration || this.replayDuration) / 1000 / (data.speed || this.replaySpeed));
          this.startReplayCountdown();
        },
        onReplayEnd: () => {
          this.graphics.replayMode = false;
          this.graphics.replayCameraId = null;
          this.stopReplayCountdown();
        },
        onDRSControl: (data) => {
          if (data.action === 'pause') this.stopReplayCountdown();
          if (data.action === 'zoom') this.drsZoom = data.zoom;
        },
        onConnected: () => {
          this.isConnected = true;
          this.showToast('Connected to broadcast server');
        },
        onDisconnected: (reason) => {
          this.isConnected = false;
          this.showToast('Disconnected: ' + reason);
        },
        onError: (err) => this.showToast('Error: ' + err.message)
      });

      try {
        await this.webrtcClient.connect();
        this.startStatsMonitoring();
        this.startReplayBufferCapture();
      } catch (err) {
        this.showToast('Failed to connect: ' + err.message);
      }

      window.addEventListener('keydown', this.handleKeydown.bind(this));
    },

    startStatsMonitoring() {
      if (this.statsTimer) clearInterval(this.statsTimer);
      this.statsTimer = setInterval(async () => {
        if (!this.webrtcClient) return;
        const statsMap = await this.webrtcClient.getPeerLatencyStats();
        this.cameras.forEach(cam => {
          const st = statsMap[cam.id];
          if (st) {
            if (st.rttMs !== null) cam.latency = st.rttMs;
            if (st.state === 'connected' && st.hasVideo) {
              cam.quality = (st.rttMs !== null && st.rttMs > 250) ? 'Good' : 'Excellent';
              cam.statusDetail = '';
            } else if (st.state === 'failed' || st.iceState === 'failed') {
              cam.quality = 'Poor';
              cam.statusDetail = 'NAT blocked (ICE failed)';
            } else {
              cam.quality = 'Connecting';
              cam.statusDetail = `Connecting (${st.iceState || st.state || 'init'})...`;
            }
          } else {
            cam.quality = cam.isBroadcasting ? 'Connecting' : 'Standby';
            cam.statusDetail = cam.isBroadcasting ? 'Requesting video offer...' : 'Standby (Not Live)';
          }
        });
      }, 2000);
    },

    handleKeydown(e) {
      if (e.target.tagName === 'INPUT' || e.target.tagName === 'TEXTAREA' || e.target.tagName === 'SELECT') return;

      switch (e.key) {
        case '1': case '2': case '3': case '4': case '5':
          const idx = parseInt(e.key) - 1;
          if (this.cameras[idx]) this.switchCamera(this.cameras[idx].id);
          break;
        case ' ':
          e.preventDefault();
          this.toggleBroadcast();
          break;
        case 'm':
        case 'M':
          this.audioMixer.master = this.audioMixer.master > 0 ? 0 : 80;
          this.updateAudioMixer();
          break;
        case 'r':
        case 'R':
          if (this.replayCameraId) this.triggerReplay();
          break;
        case 'p':
        case 'P':
          if (this.graphics.replayMode) this.drsPause();
          break;
        case 'ArrowLeft':
          if (this.graphics.replayMode) this.drsStep('prev');
          break;
        case 'ArrowRight':
          if (this.graphics.replayMode) this.drsStep('next');
          break;
        case '=':
        case '+':
          if (this.graphics.replayMode) {
            this.drsZoom = Math.min(4, this.drsZoom + 0.1);
            this.updateDRSZoom();
          }
          break;
        case '-':
          if (this.graphics.replayMode) {
            this.drsZoom = Math.max(1, this.drsZoom - 0.1);
            this.updateDRSZoom();
          }
          break;
      }
    },

    attachAllStreams() {
      Object.entries(this.remoteStreams).forEach(([camId, stream]) => {
        const previewEl = document.getElementById('preview-' + camId);
        if (previewEl) {
          previewEl.muted = true;
          previewEl.playsInline = true;
          if (previewEl.srcObject !== stream) {
            previewEl.srcObject = stream;
          }
          if (previewEl.paused) {
            previewEl.play().catch(() => {});
          }
        }
      });
      this.attachProgramStream();
    },

    attachProgramStream() {
      const activeStream = this.activeCameraId ? this.remoteStreams[this.activeCameraId] : null;
      [this.programVideo, this.$refs.programLivePip].forEach(el => {
        if (!el) return;
        if (activeStream) {
          el.muted = true;
          el.playsInline = true;
          if (el.srcObject !== activeStream) el.srcObject = activeStream;
          if (el.paused) el.play().catch(() => {});
        } else if (el.srcObject) {
          el.srcObject = null;
        }
      });
      if (this.relayViewerIds && this.relayViewerIds.size > 0 && activeStream) {
        for (const vId of Array.from(this.relayViewerIds)) {
          if (this.webrtcClient?.viewerIds?.includes(vId)) {
            this.relayProgramToViewer(vId);
          } else {
            this.relayViewerIds.delete(vId);
          }
        }
      }
    },

    async relayProgramToViewer(viewerId) {
      if (!viewerId || !this.webrtcClient || this.graphics.replayMode) return;
      if (!this.relayViewerIds) this.relayViewerIds = new Set();
      this.relayViewerIds.add(viewerId);
      const activeStream = this.activeCameraId ? this.remoteStreams[this.activeCameraId] : null;
      if (!activeStream || activeStream.getVideoTracks().length === 0) return;
      const relayTracks = [...activeStream.getVideoTracks(), ...activeStream.getAudioTracks()];
      if (this.commentaryMicOn && this.commentaryOutStream) {
        this.commentaryOutStream.getAudioTracks().forEach(t => relayTracks.push(t));
      }
      await this.webrtcClient.sendStreamToPeer(viewerId, new MediaStream(relayTracks)).catch(() => {});
    },

    updateActiveCameraLabel() {
      const cam = this.cameras.find(c => c.id === this.activeCameraId);
      this.activeCameraLabel = cam ? cam.label : 'No Camera';
    },

    async switchCamera(cameraId) {
      if (cameraId === this.activeCameraId) return;
      this.webrtcClient.switchCamera(cameraId);
      this.showToast(`Switched to ${this.cameras.find(c => c.id === cameraId)?.label || cameraId}`);
    },

    toggleBroadcast() {},

    updateAudioMixer() {
      if (this.commentaryGainNode) {
        this.commentaryGainNode.gain.value = (Number(this.commentaryLevel) || 0) / 100;
      }
      const data = { master: this.audioMixer.master, commentaryLevel: this.commentaryLevel };
      this.cameras.forEach(cam => {
        data[`cam_${cam.id}_audio`] = { enabled: cam.audioEnabled, level: cam.audioLevel };
      });
      this.webrtcClient.updateAudioMixer(data);
    },

    toggleCameraAudio(cameraId) {
      const cam = this.cameras.find(c => c.id === cameraId);
      if (cam) { cam.audioEnabled = !cam.audioEnabled; this.updateAudioMixer(); }
    },

    async updateDirectorOutgoingStream() {
      if (!this.webrtcClient) return;
      const tracks = [];
      if (this.graphics.replayMode && this.replayStream) {
        this.replayStream.getVideoTracks().forEach(t => tracks.push(t));
      }
      if (this.commentaryMicOn && this.commentaryOutStream) {
        this.commentaryOutStream.getAudioTracks().forEach(t => tracks.push(t));
      }
      const combined = tracks.length > 0 ? new MediaStream(tracks) : null;
      await this.webrtcClient.setDirectorMediaStream(combined);
    },

    async toggleCommentaryMic() {
      if (this.commentaryMicOn) {
        this.commentaryMicOn = false;
        if (this.commentaryMicStream) {
          this.commentaryMicStream.getTracks().forEach(t => { try { t.stop(); } catch (e) {} });
          this.commentaryMicStream = null;
        }
        if (this.commentaryAudioCtx) {
          try { await this.commentaryAudioCtx.close(); } catch (e) {}
          this.commentaryAudioCtx = null;
        }
        this.commentaryGainNode = null;
        this.commentaryOutStream = null;
        await this.updateDirectorOutgoingStream();
        this.showToast('🎙️ Commentary muted');
        return;
      }

      try {
        const micStream = await navigator.mediaDevices.getUserMedia({
          audio: { echoCancellation: true, noiseSuppression: true, autoGainControl: true }
        });
        const AudioCtx = window.AudioContext || window.webkitAudioContext;
        if (AudioCtx) {
          this.commentaryAudioCtx = new AudioCtx();
          const src = this.commentaryAudioCtx.createMediaStreamSource(micStream);
          this.commentaryGainNode = this.commentaryAudioCtx.createGain();
          this.commentaryGainNode.gain.value = (Number(this.commentaryLevel) || 60) / 100;
          const dest = this.commentaryAudioCtx.createMediaStreamDestination();
          src.connect(this.commentaryGainNode);
          this.commentaryGainNode.connect(dest);
          this.commentaryOutStream = dest.stream;
        } else {
          this.commentaryOutStream = micStream;
        }
        this.commentaryMicStream = micStream;
        this.commentaryMicOn = true;
        await this.updateDirectorOutgoingStream();
        this.showToast('🎙️ Commentary LIVE to Viewers!');
      } catch (err) {
        this.commentaryMicOn = false;
        this.showToast('Mic permission error: ' + (err?.message || 'Allow mic'));
      }
    },

    normalizeScoreboard(data) {
      const d = data || {};
      const emptyBat = { id: null, player_name: '', runs_scored: 0, balls_faced: 0, fours: 0, sixes: 0 };
      const emptyBowl = { id: null, player_name: '', overs_bowled: '0.0', maidens: 0, runs_conceded: 0, wickets_taken: 0 };
      return {
        ...this.scoreboard,
        ...d,
        team1: { ...(this.scoreboard.team1 || {}), ...(d.team1 || {}) },
        team2: { ...(this.scoreboard.team2 || {}), ...(d.team2 || {}) },
        striker: { ...emptyBat, ...(d.striker && typeof d.striker === 'object' ? d.striker : {}) },
        nonStriker: { ...emptyBat, ...(d.nonStriker && typeof d.nonStriker === 'object' ? d.nonStriker : {}) },
        bowler: { ...emptyBowl, ...(d.bowler && typeof d.bowler === 'object' ? d.bowler : {}) },
        thisOver: Array.isArray(d.thisOver) ? d.thisOver : (this.scoreboard.thisOver || []),
        commentary: Array.isArray(d.commentary) ? d.commentary : (this.scoreboard.commentary || []),
        wagonWheel: Array.isArray(d.wagonWheel) ? d.wagonWheel : (this.scoreboard.wagonWheel || []),
        squad: Array.isArray(d.squad) ? d.squad : (this.scoreboard.squad || [])
      };
    },

    calculateThisOverRuns() {
      const arr = Array.isArray(this.scoreboard?.thisOver) ? this.scoreboard.thisOver.slice(-8) : [];
      return arr.reduce((sum, item) => {
        if (item && typeof item === 'object' && item.runs !== undefined) return sum + (Number(item.runs) || 0);
        const lbl = this.formatBallLabel(item).trim().toUpperCase();
        if (!lbl || lbl === '•' || lbl === 'W') return sum;
        if (lbl === 'WD' || lbl === 'NB') return sum + 1;
        const m = lbl.match(/(\d+)/);
        return sum + (m ? (parseInt(m[1], 10) || 0) : 0);
      }, 0);
    },

    formatBallLabel(b) {
      if (b === null || b === undefined) return '';
      if (typeof b === 'string' || typeof b === 'number') return String(b);
      if (b.label) return String(b.label);
      if (b.wicket) return 'W';
      if (b.wide) return 'Wd';
      if (b.noBall) return 'NB';
      return String(b.runs ?? 0);
    },

    incrementOversString(oversStr) {
      const parts = String(oversStr || '0.0').split('.');
      let whole = parseInt(parts[0] || '0', 10) || 0;
      let balls = parseInt(parts[1] || '0', 10) || 0;
      balls += 1;
      let completedOver = false;
      if (balls >= 6) {
        whole += 1;
        balls = 0;
        completedOver = true;
      }
      return { overs: `${whole}.${balls}`, completedOver, ballsAfter: balls };
    },

    linkedMatchId() {
      const m = String(this.roomId || '').match(/^match[-_](\d+)$/i);
      return m ? m[1] : null;
    },

    battingSquadPlayers() {
      const list = Array.isArray(this.scoreboard.squad) ? this.scoreboard.squad : [];
      const activeInn = Number(this.scoreboard.activeInning || 1);
      const tagged = list.filter(p => p && p.team_number != null);
      if (tagged.length === 0) return list;
      return tagged.filter(p => Number(p.team_number) === activeInn);
    },

    bowlingSquadPlayers() {
      const list = Array.isArray(this.scoreboard.squad) ? this.scoreboard.squad : [];
      const activeInn = Number(this.scoreboard.activeInning || 1);
      const tagged = list.filter(p => p && p.team_number != null);
      if (tagged.length === 0) return list;
      return tagged.filter(p => Number(p.team_number) !== activeInn);
    },

    async postMatchBallAction(payload) {
      const matchId = this.linkedMatchId();
      if (!matchId) return null;
      try {
        const res = await fetch(`/matches/${matchId}/ball-by-ball`, {
          method: 'POST',
          headers: {
            'Content-Type': 'application/json',
            'Accept': 'application/json',
            'X-CSRF-TOKEN': '{{ csrf_token() }}'
          },
          credentials: 'same-origin',
          body: JSON.stringify(payload)
        });
        if (!res.ok) return null;
        return await res.json();
      } catch (e) {
        return null;
      }
    },

    async handleInningChange() {
      this.updateScoreboard();
      const matchId = this.linkedMatchId();
      if (!matchId) return;
      const targetInn = Number(this.scoreboard.activeInning || 1);
      const data = await this.postMatchBallAction({
        action: 'switch_innings',
        target_inning: targetInn
      });
      if (data && data.status === 'success') {
        await this.syncScoreboardDb();
        this.showToast(`🏏 Switched to ${targetInn === 2 ? '2nd' : '1st'} Innings`);
      }
    },

    async swapStrike() {
      const tmp = { ...this.scoreboard.striker };
      this.scoreboard.striker = { ...this.scoreboard.nonStriker };
      this.scoreboard.nonStriker = tmp;
      this.updateScoreboard();
      if (this.linkedMatchId()) {
        await this.postMatchBallAction({ action: 'swap_strike' });
      }
      this.showToast('⇄ Strike swapped');
    },

    async pickPlayerFromSquad(roleKey, playerId) {
      const idNum = parseInt(playerId, 10);
      const found = (this.scoreboard.squad || []).find(p => Number(p.id) === idNum);
      if (!found) return;
      this.scoreboard[roleKey] = { ...found };
      this.updateScoreboard();
      if (this.linkedMatchId()) {
        const payload = roleKey === 'bowler'
          ? { action: 'select_bowler', bowler_id: idNum }
          : (roleKey === 'striker'
              ? { action: 'change_striker', striker_id: idNum }
              : { action: 'change_non_striker', non_striker_id: idNum });
        const res = await this.postMatchBallAction(payload);
        if (res && res.status === 'success') {
          await this.syncScoreboardDb();
        }
      }
      this.showToast(`Selected ${found.player_name}`);
    },

    clearThisOver() {
      this.scoreboard.thisOver = [];
      this.updateScoreboard();
    },

    undoLastBall() {
      const prev = this.scoreHistory.pop();
      if (!prev) return;
      this.scoreboard = this.normalizeScoreboard(JSON.parse(prev));
      this.updateScoreboard();
      this.showToast('↩ Last ball undone');
    },

    scoreBallWithWagon(ballOpts) {
      if (this.wagonModalOpen && this.wagonPendingBallOpts) {
        this.skipWagonWheel();
      }
      this.wagonPendingBallOpts = { ...ballOpts };
      const r = Number(ballOpts.batRuns ?? ballOpts.runs ?? 0);
      this.wagonPendingLabel = ballOpts.noBall ? `No Ball + ${r} Runs` : (r === 4 ? '4 Runs (FOUR 🏏)' : (r === 6 ? '6 Runs (SIX 💥)' : `${r} Run(s)`));
      this.wagonSecondsLeft = 5;
      this.wagonModalOpen = true;
      if (this.wagonTimerId) clearInterval(this.wagonTimerId);
      this.wagonTimerId = setInterval(() => {
        if (this.wagonSecondsLeft <= 1) this.skipWagonWheel();
        else this.wagonSecondsLeft--;
      }, 1000);
    },

    pickWagonZone(zoneKey, ev = null) {
      if (!this.wagonPendingBallOpts) return;
      const opts = { ...this.wagonPendingBallOpts };
      const coords = window.CricWagonWheel
        ? window.CricWagonWheel.extractClickCoords(ev, zoneKey, this.wagonBattingHand)
        : { shot: zoneKey, batting_hand: this.wagonBattingHand };
      this.clearWagonState();
      this.scoreBall(Object.assign(opts, coords));
    },

    skipWagonWheel() {
      if (!this.wagonPendingBallOpts) { this.clearWagonState(); return; }
      const opts = { ...this.wagonPendingBallOpts };
      this.clearWagonState();
      this.scoreBall(opts);
    },

    clearWagonState() {
      if (this.wagonTimerId) { clearInterval(this.wagonTimerId); this.wagonTimerId = null; }
      this.wagonModalOpen = false;
      this.wagonPendingBallOpts = null;
      this.wagonSecondsLeft = 5;
    },

    buildLocalZoneCommentary({ runs = 0, batRuns = 0, wicket = false, wide = false, noBall = false, label = '0', shot = '', shot_angle = null, shot_distance = null, batting_hand = 'RHB' }, ballNum, scoreStr) {
      const zoneLabels = {
        scoop: 'Scoop / Behind', fine_leg: 'Fine Leg', deep_square: 'Square Leg',
        midwicket: 'Mid-Wicket', long_on: 'Long-On', straight: 'Straight',
        long_off: 'Long-Off', cover: 'Covers', point: 'Point', third_man: 'Third Man'
      };
      const zonePhrases = {
        scoop: 'over the wicketkeeper', fine_leg: 'down to fine leg', deep_square: 'towards deep square leg',
        midwicket: 'through deep mid-wicket', long_on: 'towards long-on', straight: 'straight down the ground',
        long_off: 'down towards long-off', cover: 'through extra cover', point: 'past backward point', third_man: 'down towards third man'
      };
      const batter = this.scoreboard.striker?.player_name || 'Batter';
      const bowler = this.scoreboard.bowler?.player_name || 'Bowler';
      const zLabel = zoneLabels[shot] || '';
      const zPhrase = zonePhrases[shot] || '';
      const effRuns = noBall ? batRuns : runs;
      const bType = wicket ? 'wicket' : (effRuns === 6 ? 'six' : (effRuns === 4 ? 'four' : (wide || noBall ? 'extra' : (effRuns === 0 ? 'dot' : 'run'))));
      let heading = `${bowler} to ${batter}`;
      let text = '';
      if (wicket) {
        heading += ', OUT!';
        text = zPhrase ? `In the air ${zPhrase}... TAKEN! ${batter} is out off ${bowler}!` : `OUT! Big breakthrough for ${bowler} as ${batter} departs!`;
      } else if (noBall) {
        heading += effRuns >= 6 ? ', NO BALL & SIX!' : (effRuns === 4 ? ', NO BALL & FOUR!' : ', NO BALL');
        text = effRuns > 0 ? `Overstepped by ${bowler}! ${batter} cashes in ${zPhrase} for ${effRuns} run(s). Free Hit next!` : `No Ball called against ${bowler}, Free Hit coming up!`;
      } else if (wide) {
        heading += ', WIDE';
        text = `Wide down the leg side from ${bowler}, extra run.`;
      } else if (effRuns === 6) {
        heading += ', SIX!';
        text = zPhrase ? `MAXIMUM! ${batter} launches ${bowler} ${zPhrase} into the stands for SIX!` : `SIX! Massive hit by ${batter} off ${bowler}!`;
      } else if (effRuns === 4) {
        heading += ', FOUR!';
        text = zPhrase ? `FOUR! Glorious shot by ${batter} ${zPhrase} off ${bowler} to the fence!` : `FOUR! Crisp boundary by ${batter} off ${bowler}!`;
      } else if (effRuns > 0) {
        heading += `, ${effRuns} run(s)`;
        text = zPhrase ? `${batter} works ${bowler} ${zPhrase} for ${effRuns} run(s).` : `${batter} takes ${effRuns} run(s) off ${bowler}.`;
      } else {
        heading += ', no run';
        text = zPhrase ? `Played ${zPhrase} by ${batter}, straight to the fielder — no run.` : `Solid defense by ${batter} off ${bowler}, no run.`;
      }
      return {
        id: 'dir_' + Date.now() + '_' + Math.random().toString(36).slice(2, 6),
        ball: ballNum,
        inning: Number(this.scoreboard.activeInning || 1),
        badge: String(label),
        badge_type: bType,
        striker: batter,
        bowler: bowler,
        runs: effRuns,
        shot: zLabel || null,
        shot_zone: shot || null,
        shot_angle: shot_angle,
        shot_distance: shot_distance,
        batting_hand: batting_hand || 'RHB',
        heading,
        text,
        team_score: scoreStr,
        time: new Date().toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' })
      };
    },

    async syncBallToMatchDb(opts) {
      const matchId = this.linkedMatchId();
      if (!matchId) return false;

      // Resolve striker/bowler IDs from squad by name if organizer typed/rotated without ID
      if (!this.scoreboard.striker?.id && this.scoreboard.striker?.player_name) {
        const sMatch = this.battingSquadPlayers().find(p => String(p.player_name).toLowerCase() === String(this.scoreboard.striker.player_name).trim().toLowerCase());
        if (sMatch) this.scoreboard.striker = { ...sMatch };
      }
      if (!this.scoreboard.bowler?.id && this.scoreboard.bowler?.player_name) {
        const bMatch = this.bowlingSquadPlayers().find(p => String(p.player_name).toLowerCase() === String(this.scoreboard.bowler.player_name).trim().toLowerCase());
        if (bMatch) this.scoreboard.bowler = { ...bMatch };
      }

      if (!this.scoreboard.striker?.id || !this.scoreboard.bowler?.id) {
        this.showToast('⚠️ Select Striker & Bowler from Squad dropdown to save to Match Scorecard!');
        return false;
      }

      let action = 'run';
      const payload = {
        runs: Number(opts.runs) || 0,
        shot: opts.shot || undefined,
        shot_angle: opts.shot_angle ?? undefined,
        shot_distance: opts.shot_distance ?? undefined,
        batting_hand: opts.batting_hand || this.wagonBattingHand || 'RHB',
      };
      if (opts.wicket) { action = 'wicket'; payload.how_out = 'bowled'; }
      else if (opts.wide) { action = 'wide'; }
      else if (opts.noBall) { action = 'no_ball'; payload.bat_runs = Number(opts.batRuns || 0); }

      const data = await this.postMatchBallAction(Object.assign({ action }, payload));
      if (data && data.status === 'success') {
        await this.syncScoreboardDb();
        return true;
      }
      return false;
    },

    async scoreBall({ runs = 0, batRuns = 0, legal = true, wicket = false, wide = false, noBall = false, isFour = false, isSix = false, label = '0', shot = '', shot_angle = null, shot_distance = null, batting_hand = 'RHB' } = {}) {
      this.scoreHistory.push(JSON.stringify(this.scoreboard));
      if (this.scoreHistory.length > 30) this.scoreHistory.shift();

      const syncedDb = await this.syncBallToMatchDb({ runs, batRuns, legal, wicket, wide, noBall, shot, shot_angle, shot_distance, batting_hand });
      if (syncedDb) {
        return;
      }

      const inn = Number(this.scoreboard.activeInning || 1);
      const teamKey = inn === 2 ? 'team2' : 'team1';
      const team = this.scoreboard[teamKey];
      const addRuns = Number(runs) || 0;

      // Reset over chips when starting the 1st legal/extra ball after an already-complete over
      const curParts = String(team.overs || '0.0').split('.');
      const ballsInCurOver = parseInt(curParts[1] || '0', 10) || 0;
      const legalCountInChips = (this.scoreboard.thisOver || []).filter(item => {
        const txt = this.formatBallLabel(item).toUpperCase();
        return !txt.startsWith('WD') && !txt.startsWith('NB');
      }).length;
      if (ballsInCurOver === 0 && legalCountInChips >= 6) {
        this.scoreboard.thisOver = [];
      }

      team.runs = (Number(team.runs) || 0) + addRuns;
      if (wicket) {
        team.wickets = Math.min(10, (Number(team.wickets) || 0) + 1);
      }

      let overEnded = false;
      if (legal) {
        const inc = this.incrementOversString(team.overs);
        team.overs = inc.overs;
        overEnded = inc.completedOver;
        if (this.scoreboard.bowler) {
          this.scoreboard.bowler.overs_bowled = this.incrementOversString(this.scoreboard.bowler.overs_bowled).overs;
        }
      }

      // Batter stats (wide doesn't count as ball faced or batter run)
      if (!wide && this.scoreboard.striker) {
        const batRuns = noBall ? Math.max(0, addRuns - 1) : addRuns;
        this.scoreboard.striker.runs_scored = (Number(this.scoreboard.striker.runs_scored) || 0) + batRuns;
        if (legal) {
          this.scoreboard.striker.balls_faced = (Number(this.scoreboard.striker.balls_faced) || 0) + 1;
        }
        if (isFour || batRuns === 4) {
          this.scoreboard.striker.fours = (Number(this.scoreboard.striker.fours) || 0) + 1;
        }
        if (isSix || batRuns === 6) {
          this.scoreboard.striker.sixes = (Number(this.scoreboard.striker.sixes) || 0) + 1;
        }
      }

      // Bowler stats
      if (this.scoreboard.bowler) {
        this.scoreboard.bowler.runs_conceded = (Number(this.scoreboard.bowler.runs_conceded) || 0) + addRuns;
        if (wicket) {
          this.scoreboard.bowler.wickets_taken = (Number(this.scoreboard.bowler.wickets_taken) || 0) + 1;
        }
      }

      // Keep Target synced if 2nd Innings
      if (inn === 2) {
        this.scoreboard.target = (Number(this.scoreboard.team1?.runs) || 0) + 1;
      }

      // Record ball in This Over
      this.scoreboard.thisOver = [...(this.scoreboard.thisOver || []), label];

      // Auto-swap strike on odd runs (except wicket) or end of over
      const oddRuns = (!wicket && (addRuns % 2 === 1) && !wide && !noBall);
      if (oddRuns !== overEnded) {
        const tmp = { ...this.scoreboard.striker };
        this.scoreboard.striker = { ...this.scoreboard.nonStriker };
        this.scoreboard.nonStriker = tmp;
      }

      // Sync updated batter/bowler stats into squad list + recentBalls so Full Scorecard & Rem Batters update live
      if (Array.isArray(this.scoreboard.squad)) {
        const syncPlayer = (pl) => {
          if (!pl || !pl.id) return;
          const idx = this.scoreboard.squad.findIndex(s => Number(s.id) === Number(pl.id));
          if (idx >= 0) this.scoreboard.squad[idx] = { ...this.scoreboard.squad[idx], ...pl };
        };
        syncPlayer(this.scoreboard.striker);
        syncPlayer(this.scoreboard.nonStriker);
        syncPlayer(this.scoreboard.bowler);
      }
      const bType = wicket ? 'wicket' : (wide || noBall ? 'extra' : (addRuns === 6 ? 'six' : (addRuns === 4 ? 'four' : 'run')));
      const commEntry = this.buildLocalZoneCommentary(
        { runs: addRuns, batRuns: noBall ? Math.max(0, batRuns || (addRuns - 1)) : addRuns, wicket, wide, noBall, label, shot, shot_angle, shot_distance, batting_hand },
        String(team.overs || '0.0'),
        `${team.runs}/${team.wickets}`
      );
      this.scoreboard.commentary = [commEntry, ...(Array.isArray(this.scoreboard.commentary) ? this.scoreboard.commentary : [])].slice(0, 30);
      if (shot) {
        this.scoreboard.wagonWheel = [commEntry, ...(Array.isArray(this.scoreboard.wagonWheel) ? this.scoreboard.wagonWheel : [])].slice(0, 250);
      }
      this.scoreboard.recentBalls = [
        { ball: String(team.overs || '0.0'), badge: String(label), badge_type: bType, striker: this.scoreboard.striker?.player_name || '', bowler: this.scoreboard.bowler?.player_name || '', shot: commEntry.shot || '', text: commEntry.text },
        ...(Array.isArray(this.scoreboard.recentBalls) ? this.scoreboard.recentBalls : [])
      ].slice(0, 24);

      this.updateScoreboard();
    },

    async autoCreateRtmpBroadcast(platform) {
      if (!this.webrtcClient || this.rtmpAutoCreating) return;
      this.rtmpAutoCreating = true;
      try {
        const title = `${this.scoreboard.team1?.name || 'Team A'} vs ${this.scoreboard.team2?.name || 'Team B'} — LIVE Cricket`;
        const res = await fetch(`${this.webrtcClient.apiBase}/${encodeURIComponent(this.roomId)}/rtmp/auto-create`, {
          method: 'POST',
          headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-Broadcast-Token': this.$el.dataset.authToken || '' },
          body: JSON.stringify({ platform, title, description: 'Live multi-camera cricket broadcast on CricApp.in' })
        });
        const data = await res.json();
        if (!res.ok || !data.success) {
          this.showToast('⚠️ ' + (data.error || 'Could not auto-create broadcast'));
          return;
        }
        const d = data.data || {};
        if (platform === 'youtube') {
          this.rtmpYoutubeKey = d.full_rtmp_url || d.stream_key || '';
          this.rtmpYoutubeWatchUrl = d.watch_url || '';
          if (d.watch_url && !this.externalStream.url) this.externalStream.url = d.watch_url;
          this.showToast('✅ YouTube Live created! Ready to stream.');
        } else {
          this.rtmpFacebookKey = d.full_rtmp_url || d.stream_key || '';
          this.rtmpFacebookWatchUrl = d.watch_url || '';
          if (d.watch_url && !this.externalStream.url) this.externalStream.url = d.watch_url;
          this.showToast('✅ Facebook Live created! Ready to stream.');
        }
      } catch (e) {
        this.showToast('Network error creating broadcast');
      } finally {
        this.rtmpAutoCreating = false;
      }
    },

    async startRtmpRestream() {
      if (this.rtmpStarting) return;
      if (!this.rtmpYoutubeKey.trim() && !this.rtmpFacebookKey.trim()) {
        this.showToast('⚠️ Enter YouTube or Facebook Stream Key first!');
        return;
      }
      this.rtmpStarting = true;
      try {
        if (!this.rtmpRestreamer && window.CricLiveRestreamer) {
          this.rtmpRestreamer = new window.CricLiveRestreamer({
            roomId: this.roomId,
            authToken: this.$el.dataset.authToken || '',
            getVideoElement: () => (this.graphics.replayMode ? this.$refs.replayCanvas : this.$refs.programVideo),
            getAudioStreams: () => {
              const list = [];
              const camStream = this.activeCameraId ? this.remoteStreams[this.activeCameraId] : null;
              if (camStream) list.push(camStream);
              if (this.commentaryMicOn && this.commentaryOutStream) list.push(this.commentaryOutStream);
              return list;
            },
            getOverlayState: () => ({ scoreboard: this.scoreboard, graphics: this.graphics }),
            onStatus: (st) => { this.rtmpStatus = st; }
          });
        }
        await this.rtmpRestreamer.start({
          youtube_stream_key: this.rtmpYoutubeKey.trim(),
          facebook_stream_key: this.rtmpFacebookKey.trim(),
          youtube_watch_url: this.rtmpYoutubeWatchUrl.trim(),
          facebook_watch_url: this.rtmpFacebookWatchUrl.trim()
        });
        this.showToast('📡 Broadcasting Live to YouTube / Facebook!');
      } catch (err) {
        this.showToast('⚠️ ' + (err?.message || 'RTMP failed'));
      } finally {
        this.rtmpStarting = false;
      }
    },

    async stopRtmpRestream() {
      if (this.rtmpRestreamer) await this.rtmpRestreamer.stop();
      this.rtmpStatus = { status: 'stopped', platforms: [], chunksSent: 0, error: '' };
      this.showToast('⏹️ YouTube / Facebook restream stopped');
    },

    updateExternalStream() {
      if (!this.webrtcClient) return;
      this.webrtcClient.updateGraphics({
        externalStream: {
          url: (this.externalStream.url || '').trim(),
          active: !!this.externalStream.active
        }
      });
      this.showToast(this.externalStream.active ? '📺 External YT/FB Live active for /live viewers' : 'Switched /live viewers back to WebRTC');
    },

    toggleOverlayPanel(panelName) {
      const next = (this.graphics.overlayPanel === panelName && panelName !== '') ? '' : panelName;
      this.graphics.overlayPanel = next;
      if (this.webrtcClient) {
        this.webrtcClient.updateGraphics({ overlayPanel: next });
      }
      this.showToast(next ? `📺 TV Graphic ON: ${next.replace('_', ' ')}` : '✖ TV Graphic cleared');
    },

    updateScoreboard() {
      if (this.webrtcClient) this.webrtcClient.updateScoreboard(this.scoreboard);
    },
    async syncScoreboardDb() {
      if (!this.webrtcClient) return;
      const fresh = await this.webrtcClient.syncScoreboardFromDb();
      if (fresh) {
        this.scoreboard = this.normalizeScoreboard(fresh);
        this.scoreHistory = [];
        this.showToast('🔄 Scoreboard synced from match DB');
      } else {
        this.showToast('No linked DB match found for this room');
      }
    },
    updateGraphics() {
      if (this.webrtcClient) {
        this.webrtcClient.setSponsorLogo(this.graphics.sponsorLogo?.url || '', !!this.graphics.sponsorLogo?.visible);
      }
    },

    handleSponsorFileUpload(event) {
      const file = event?.target?.files?.[0];
      if (!file) return;
      const reader = new FileReader();
      reader.onload = (ev) => {
        const img = new Image();
        img.onload = () => {
          const maxW = 280;
          const maxH = 100;
          const scale = Math.min(maxW / img.width, maxH / img.height, 1);
          const w = Math.max(1, Math.round(img.width * scale));
          const h = Math.max(1, Math.round(img.height * scale));
          const canvas = document.createElement('canvas');
          canvas.width = w;
          canvas.height = h;
          const ctx = canvas.getContext('2d');
          ctx.clearRect(0, 0, w, h);
          ctx.drawImage(img, 0, 0, w, h);
          const mime = (file.type === 'image/png' || file.type === 'image/webp' || file.type === 'image/svg+xml') ? 'image/png' : 'image/jpeg';
          const dataUrl = mime === 'image/png' ? canvas.toDataURL('image/png') : canvas.toDataURL('image/jpeg', 0.85);
          this.graphics.sponsorLogo = { url: dataUrl, visible: true };
          this.updateGraphics();
          this.showToast('✅ Sponsor logo uploaded to live stream!');
        };
        img.onerror = () => this.showToast('❌ Could not load image file');
        img.src = ev.target.result;
      };
      reader.readAsDataURL(file);
      event.target.value = '';
    },

    clearSponsorLogo() {
      this.graphics.sponsorLogo = { url: '', visible: false };
      this.updateGraphics();
      this.showToast('Sponsor logo removed');
    },

    triggerEvent(type, text) {
      this.graphics.eventBanner = { type, text, visible: true };
      if (this.eventBannerTimer) clearTimeout(this.eventBannerTimer);
      this.eventBannerTimer = setTimeout(() => {
        this.graphics.eventBanner.visible = false;
      }, 3000);
      this.webrtcClient.triggerEventBanner(type, text, 3000);

      if (this.autoScoreFromEvents) {
        if (type === 'four') this.scoreBall({ runs: 4, legal: true, isFour: true, label: '4' });
        else if (type === 'six') this.scoreBall({ runs: 6, legal: true, isSix: true, label: '6' });
        else if (type === 'wicket') this.scoreBall({ runs: 0, legal: true, wicket: true, label: 'W' });
        else if (type === 'no-ball') this.scoreBall({ runs: 1, legal: false, noBall: true, label: 'NB' });
      }
      this.showToast(`Event: ${text}`);
    },

    createWorkerTimer(fn, ms) {
      if (typeof Worker === 'undefined' || typeof Blob === 'undefined') {
        const id = setInterval(fn, ms);
        return () => clearInterval(id);
      }
      try {
        const src = `const t=setInterval(()=>postMessage(1),${ms});onmessage=()=>clearInterval(t);`;
        const blobUrl = URL.createObjectURL(new Blob([src], { type: 'application/javascript' }));
        const w = new Worker(blobUrl);
        w.onmessage = () => fn();
        return () => {
          try { w.postMessage('stop'); w.terminate(); URL.revokeObjectURL(blobUrl); } catch (e) {}
        };
      } catch (e) {
        const id = setInterval(fn, ms);
        return () => clearInterval(id);
      }
    },

    startReplayBufferCapture() {
      if (this.replayBufferTimer) { this.replayBufferTimer(); this.replayBufferTimer = null; }
      // Use dedicated offscreen canvas per camera so async toBlob() never mixes pixels across 2+ cameras
      const camCanvases = {};
      let busy = false;

      this.replayBufferTimer = this.createWorkerTimer(() => {
        if (busy) return;
        const targets = Object.keys(this.remoteStreams);
        if (targets.length === 0) return;
        busy = true;

        const jobs = targets.map(camId => new Promise(resolve => {
          const el = document.getElementById('preview-' + camId) || (camId === this.activeCameraId ? this.programVideo : null);
          if (!el || el.readyState < 2 || el.videoWidth <= 0) return resolve();
          try {
            if (!camCanvases[camId]) {
              const oc = document.createElement('canvas');
              oc.width = 640;
              oc.height = 360;
              camCanvases[camId] = oc;
            }
            const offCanvas = camCanvases[camId];
            const ctx = offCanvas.getContext('2d');
            if (!ctx) return resolve();
            ctx.drawImage(el, 0, 0, offCanvas.width, offCanvas.height);
            offCanvas.toBlob(blob => {
              if (blob) {
                if (!this.replayBuffers[camId]) this.replayBuffers[camId] = [];
                this.replayBuffers[camId].push(blob);
                // 200 frames @ 100ms = up to 20 seconds of rolling instant replay
                if (this.replayBuffers[camId].length > 200) {
                  this.replayBuffers[camId].shift();
                }
              }
              resolve();
            }, 'image/jpeg', 0.72);
          } catch (e) {
            resolve();
          }
        }));

        Promise.all(jobs).finally(() => { busy = false; });
      }, 100);
    },

    drawReplayFrame() {
      const frame = this.replayFrames[this.replayFrameIdx];
      const dualFrame = (this.replayDualMode && this.replayFramesDual.length > 0)
        ? this.replayFramesDual[this.replayFrameIdx % this.replayFramesDual.length]
        : null;

      const paintTarget = (canvas) => {
        if (!canvas) return;
        const ctx = canvas.getContext('2d');
        if (!ctx) return;

        ctx.fillStyle = '#0f172a';
        ctx.fillRect(0, 0, canvas.width, canvas.height);

        if (frame && dualFrame) {
          // Split-screen Dual-Angle Replay (Angle 1 Left | Angle 2 Right)
          const halfW = Math.floor(canvas.width / 2);
          const zoom = Math.max(1, Math.min(4, Number(this.drsZoom) || 1));
          const drawHalf = (img, destX, lbl, color) => {
            const sw = img.width / zoom;
            const sh = img.height / zoom;
            ctx.drawImage(img, (img.width - sw) / 2, (img.height - sh) / 2, sw, sh, destX, 0, halfW, canvas.height);
            ctx.fillStyle = color;
            ctx.fillRect(destX + 10, canvas.height - 34, 96, 24);
            ctx.fillStyle = '#ffffff';
            ctx.font = 'bold 13px monospace';
            ctx.textAlign = 'left';
            ctx.fillText(lbl, destX + 18, canvas.height - 17);
          };
          drawHalf(frame, 0, 'ANGLE 1', 'rgba(225, 29, 72, 0.9)');
          drawHalf(dualFrame, halfW, 'ANGLE 2', 'rgba(37, 99, 235, 0.9)');
          ctx.fillStyle = '#ffffff';
          ctx.fillRect(halfW - 1, 0, 2, canvas.height);
        } else if (frame) {
          const zoom = Math.max(1, Math.min(4, Number(this.drsZoom) || 1));
          const sw = frame.width / zoom;
          const sh = frame.height / zoom;
          const sx = (frame.width - sw) / 2;
          const sy = (frame.height - sh) / 2;
          ctx.drawImage(frame, sx, sy, sw, sh, 0, 0, canvas.width, canvas.height);
        } else {
          const targetCam = this.replayCameraId || this.activeCameraId || this.cameras[0]?.id;
          const liveEl = targetCam ? (document.getElementById('preview-' + targetCam) || this.programVideo) : this.programVideo;
          if (liveEl && liveEl.readyState >= 2 && liveEl.videoWidth > 0) {
            ctx.globalAlpha = 0.55;
            ctx.drawImage(liveEl, 0, 0, canvas.width, canvas.height);
            ctx.globalAlpha = 1.0;
          }
          ctx.fillStyle = '#e2e8f0';
          ctx.font = 'bold 20px sans-serif';
          ctx.textAlign = 'center';
          ctx.fillText('Replay Standby Ready', canvas.width / 2, canvas.height / 2);
        }

        if (frame && !this.graphics.replayMode) {
          ctx.fillStyle = 'rgba(245, 158, 11, 0.9)';
          ctx.fillRect(14, 12, dualFrame ? 275 : 225, 30);
          ctx.fillStyle = '#0f172a';
          ctx.font = 'bold 14px monospace';
          ctx.textAlign = 'left';
          const statusTag = this.replayPaused ? 'PAUSED' : `${this.replaySpeed}x`;
          ctx.fillText(`STANDBY • ${statusTag} • ${Number(this.drsZoom).toFixed(1)}x`, 22, 32);
        }
      };

      if (this.graphics.replayMode) {
        paintTarget(this.$refs.replayCanvas);
      }
      paintTarget(this.$refs.standbyReplayCanvas);
    },

    startReplayPlaybackLoop() {
      if (this.replayPlayTimer) { this.replayPlayTimer(); this.replayPlayTimer = null; }
      const speed = Math.max(0.1, Number(this.replaySpeed) || 0.5);
      // 10fps buffer -> 2 ticks=100ms (1.0x), 4 ticks=200ms (0.5x), 8 ticks=400ms (0.25x), 12 ticks=600ms (0.1x frame-by-frame)
      const ticksPerFrame = speed <= 0.15 ? 12 : Math.max(1, Math.round(2 / speed));
      let tick = 0;
      this.replayPlayTimer = this.createWorkerTimer(() => {
        if (!this.graphics.replayMode && !this.replayPreviewMode) return;
        tick++;
        if (!this.replayPaused && this.replayFrames.length > 0 && (tick % ticksPerFrame === 0)) {
          this.replayFrameIdx = (this.replayFrameIdx + 1) % this.replayFrames.length;
        }
        this.drawReplayFrame();
      }, 50);
    },

    openClipDb() {
      return new Promise((resolve, reject) => {
        if (typeof indexedDB === 'undefined') return resolve(null);
        const req = indexedDB.open('cricapp_replay_vault', 1);
        req.onupgradeneeded = (e) => {
          const db = e.target.result;
          if (!db.objectStoreNames.contains('clips')) db.createObjectStore('clips', { keyPath: 'id' });
        };
        req.onsuccess = (e) => resolve(e.target.result);
        req.onerror = () => resolve(null);
      });
    },

    async persistClipToIdb(clip) {
      const db = await this.openClipDb();
      if (!db) return;
      try {
        const tx = db.transaction('clips', 'readwrite');
        tx.objectStore('clips').put({
          id: clip.id, roomId: this.roomId, camId: clip.camId, camLabel: clip.camLabel,
          createdAt: clip.createdAt, durationSec: clip.durationSec, thumbUrl: clip.thumbUrl,
          blobs: clip.blobs, savedAt: clip.savedAt
        });
      } catch (e) {}
    },

    async deleteClipFromIdb(clipId) {
      const db = await this.openClipDb();
      if (!db) return;
      try {
        const tx = db.transaction('clips', 'readwrite');
        tx.objectStore('clips').delete(clipId);
      } catch (e) {}
    },

    async loadClipsFromIdb() {
      const db = await this.openClipDb();
      if (!db) return;
      try {
        const tx = db.transaction('clips', 'readonly');
        const req = tx.objectStore('clips').getAll();
        req.onsuccess = async () => {
          const rows = (req.result || []).filter(r => r.roomId === this.roomId).sort((a, b) => (b.savedAt || 0) - (a.savedAt || 0)).slice(0, 8);
          for (const row of rows) {
            if (!this.savedClips.some(c => c.id === row.id)) {
              const bitmaps = await Promise.all((row.blobs || []).map(b => createImageBitmap(b)));
              this.savedClips.push({ ...row, bitmaps });
            }
          }
        };
      } catch (e) {}
    },

    async grabBlobsForCamera(camIdOverride = null) {
      let targetCam = camIdOverride || this.replayCameraId || this.activeCameraId || this.cameras[0]?.id;
      let camObj = this.cameras.find(c => c.id === targetCam);
      if (!camObj) {
        targetCam = this.activeCameraId || this.cameras[0]?.id;
        camObj = this.cameras.find(c => c.id === targetCam);
      }
      if (!camIdOverride && targetCam && (!(this.replayBuffers[targetCam]?.length) && this.activeCameraId && (this.replayBuffers[this.activeCameraId]?.length > 0))) {
        targetCam = this.activeCameraId;
        camObj = this.cameras.find(c => c.id === targetCam);
      }
      if (!targetCam) return null;
      const camLabel = camObj ? camObj.label : 'Main Cam';
      let blobs = [...(this.replayBuffers[targetCam] || [])];
      if (blobs.length === 0) {
        const el = document.getElementById('preview-' + targetCam) || (targetCam === this.activeCameraId ? this.programVideo : null);
        if (el && el.readyState >= 2 && el.videoWidth > 0) {
          const tmp = document.createElement('canvas');
          tmp.width = 640; tmp.height = 360;
          tmp.getContext('2d').drawImage(el, 0, 0, 640, 360);
          const snap = await new Promise(r => tmp.toBlob(r, 'image/jpeg', 0.8));
          if (snap) blobs = [snap];
        }
      }
      if (blobs.length === 0) return null;
      return { targetCam, camLabel, blobs };
    },

    blobToDataUrl(blob) {
      return new Promise(resolve => {
        const reader = new FileReader();
        reader.onloadend = () => resolve(reader.result || '');
        reader.onerror = () => resolve('');
        reader.readAsDataURL(blob);
      });
    },

    getLiveCaptureTargets() {
      return this.cameras.filter(c => {
        const el = document.getElementById('preview-' + c.id) || (c.id === this.activeCameraId ? this.programVideo : null);
        const hasLiveEl = !!(el && el.readyState >= 2 && el.videoWidth > 0);
        return (this.replayBuffers[c.id]?.length > 0) || hasLiveEl || (!!this.remoteStreams[c.id] && c.isBroadcasting);
      });
    },

    async saveSingleCameraClip(camIdOverride = null) {
      const cap = await this.grabBlobsForCamera(camIdOverride);
      if (!cap) return null;
      const bitmaps = await Promise.all(cap.blobs.map(b => createImageBitmap(b)));
      const thumbBlob = cap.blobs[Math.floor(cap.blobs.length / 2)] || cap.blobs[0];
      const thumbUrl = await this.blobToDataUrl(thumbBlob);
      const clip = {
        id: 'clip_' + Date.now() + '_' + Math.random().toString(36).slice(2, 5),
        camId: cap.targetCam,
        camLabel: cap.camLabel,
        createdAt: new Date().toLocaleTimeString([], { hour: '2-digit', minute: '2-digit', second: '2-digit' }),
        savedAt: Date.now(),
        durationSec: Math.max(1, Math.round(cap.blobs.length / 10)),
        thumbUrl,
        blobs: cap.blobs,
        bitmaps
      };
      this.savedClips.unshift(clip);
      if (this.savedClips.length > 10) {
        const dropped = this.savedClips.pop();
        if (dropped) {
          dropped.bitmaps?.forEach(bm => { try { bm.close?.(); } catch (e) {} });
          this.deleteClipFromIdb(dropped.id);
        }
      }
      await this.persistClipToIdb(clip);
      return clip;
    },

    async saveReplayClip(camIdOverride = null, autoPreview = true) {
      // When 2+ live cameras are streaming and no single override was requested, capture ALL angles simultaneously
      const liveCams = this.getLiveCaptureTargets();
      if (!camIdOverride && this.autoCaptureAllCams && liveCams.length >= 2) {
        const captured = (await Promise.all(liveCams.map(c => this.saveSingleCameraClip(c.id)))).filter(Boolean);
        if (captured.length === 0) {
          this.showToast('Wait 2s for cameras to buffer first');
          return null;
        }
        this.activeAngleClips = captured;
        this.activeAngleIdx = 0;
        if (autoPreview && !this.graphics.replayMode) {
          if (captured.length >= 2) {
            this.cueDualStandbyClips(captured[0], captured[1]);
          } else {
            await this.previewSavedClip(captured[0].id);
          }
        }
        this.showToast(`📸 Saved ${captured.length} Camera Angles (${captured.map(c => c.camLabel).join(' + ')})`);
        return captured[0];
      }

      const clip = await this.saveSingleCameraClip(camIdOverride);
      if (!clip) {
        this.showToast('Wait 2s for camera video to buffer first');
        return null;
      }
      this.replayCameraId = clip.camId;
      if (!camIdOverride) {
        this.activeAngleClips = [clip];
        this.activeAngleIdx = 0;
      }
      if (autoPreview && !this.graphics.replayMode) {
        await this.previewSavedClip(clip.id);
      }
      this.showToast(`📸 Saved ${clip.camLabel} (${clip.durationSec}s) — Old clips kept!`);
      return clip;
    },

    cueDualStandbyClips(clipA, clipB) {
      this.activeStandbyClipId = clipA.id;
      this.replayDualMode = true;
      this.replayFrames = clipA.bitmaps;
      this.replayFramesDual = clipB.bitmaps;
      this.replayDualLabels = [clipA.camLabel, clipB.camLabel];
      this.replayFrameIdx = 0;
      this.replayPaused = false;
      this.drsZoom = 1.0;
      this.replayCuedCamId = clipA.camId;
      this.replayPreviewMode = true;
      this.$nextTick(() => {
        this.drawReplayFrame();
        this.startReplayPlaybackLoop();
      });
    },

    switchReplayAngle(mode) {
      if (!this.activeAngleClips || this.activeAngleClips.length < 2) return;
      const keepIdx = this.replayFrameIdx || 0;
      if (mode === 'split') {
        const cA = this.activeAngleClips[0];
        const cB = this.activeAngleClips[1];
        this.replayDualMode = true;
        this.replayFrames = cA.bitmaps;
        this.replayFramesDual = cB.bitmaps;
        this.replayDualLabels = [cA.camLabel, cB.camLabel];
        this.replayFrameIdx = keepIdx % Math.max(1, this.replayFrames.length);
      } else {
        const idx = Math.max(0, Math.min(this.activeAngleClips.length - 1, Number(mode) || 0));
        const chosen = this.activeAngleClips[idx];
        this.activeAngleIdx = idx;
        this.replayDualMode = false;
        this.replayFramesDual = [];
        this.replayFrames = chosen.bitmaps;
        this.replayCuedCamId = chosen.camId;
        this.replayFrameIdx = keepIdx % Math.max(1, this.replayFrames.length);
      }
      if (this.graphics.replayMode && this.webrtcClient) {
        this.graphics.replayDualMode = this.replayDualMode;
        this.webrtcClient.apiPost('/graphics', { replayDualMode: this.replayDualMode }).catch(() => {});
      }
      this.drawReplayFrame();
    },

    async previewSavedClip(clipId) {
      const clip = this.savedClips.find(c => c.id === clipId);
      if (!clip) return;
      this.activeStandbyClipId = clip.id;
      this.replayDualMode = false;
      this.replayFramesDual = [];
      // Note: saved clip owns its bitmaps; borrow without closing on future switch
      this.replayFrames = clip.bitmaps;
      this.replayFrameIdx = 0;
      this.replayPaused = false;
      this.drsZoom = 1.0;
      this.replayCuedCamId = clip.camId;
      this.replayPreviewMode = true;
      this.$nextTick(() => {
        this.drawReplayFrame();
        this.startReplayPlaybackLoop();
      });
    },

    toggleDualClipSelect(clipId) {
      const idx = this.selectedDualClipIds.indexOf(clipId);
      if (idx >= 0) {
        this.selectedDualClipIds.splice(idx, 1);
      } else {
        if (this.selectedDualClipIds.length >= 2) this.selectedDualClipIds.shift();
        this.selectedDualClipIds.push(clipId);
      }
    },

    async deleteSavedClip(clipId) {
      const idx = this.savedClips.findIndex(c => c.id === clipId);
      if (idx < 0) return;
      const [removed] = this.savedClips.splice(idx, 1);
      this.selectedDualClipIds = this.selectedDualClipIds.filter(id => id !== clipId);
      if (this.activeStandbyClipId === clipId) {
        this.activeStandbyClipId = null;
        if (!this.graphics.replayMode) this.clearReplayPreview();
      }
      removed?.bitmaps?.forEach(bm => { try { bm.close?.(); } catch (e) {} });
      await this.deleteClipFromIdb(clipId);
    },

    async playClipOnAir(clipId) {
      const clip = this.savedClips.find(c => c.id === clipId);
      if (!clip) return;
      await this.previewSavedClip(clipId);
      return this.publishReplayOnAir(true);
    },

    async playDualCamReplay() {
      let clipA = this.savedClips.find(c => c.id === this.selectedDualClipIds[0]);
      let clipB = this.savedClips.find(c => c.id === this.selectedDualClipIds[1]);
      if (!clipA || !clipB) {
        const liveCams = this.cameras.filter(c => this.remoteStreams[c.id] || c.isBroadcasting);
        if (liveCams.length >= 2) {
          clipA = await this.saveReplayClip(liveCams[0].id, false);
          clipB = await this.saveReplayClip(liveCams[1].id, false);
        } else if (this.savedClips.length >= 2) {
          clipA = this.savedClips[0];
          clipB = this.savedClips[1];
        }
      }
      if (!clipA || !clipB) {
        this.showToast('Need 2 camera clips (or 2 active cameras) for Dual-Angle Replay');
        return;
      }

      this.replayPreviewMode = false;
      this.replayDualMode = true;
      this.replayFrames = clipA.bitmaps;
      this.replayFramesDual = clipB.bitmaps;
      this.replayDualLabels = [clipA.camLabel, clipB.camLabel];
      this.replayFrameIdx = 0;
      this.replayPaused = false;
      this.drsZoom = 1.0;

      const speed = Math.max(0.1, Number(this.replaySpeed) || 0.5);
      const durSec = Math.max(3, Math.ceil((Number(this.replayDuration) || 20000) / 1000));
      this.replayTimeRemaining = durSec;
      this.graphics.replayMode = true;
      this.graphics.replayDualMode = true;
      this.graphics.replayCameraId = clipA.camId;
      this.graphics.replayCameraLabel = `${clipA.camLabel} + ${clipB.camLabel}`;
      this.graphics.replaySpeed = speed;

      this.$nextTick(async () => {
        this.attachProgramStream();
        this.drawReplayFrame();
        this.startReplayPlaybackLoop();
        this.startReplayCountdown();
        if (this.$refs.replayCanvas && typeof this.$refs.replayCanvas.captureStream === 'function') {
          this.replayStream = this.$refs.replayCanvas.captureStream(20);
          await this.updateDirectorOutgoingStream();
        }
      });

      this.webrtcClient.apiPost('/graphics', {
        replayMode: true,
        replayDualMode: true,
        replayCameraId: clipA.camId,
        replayCameraLabel: '',
        replayPaused: false,
        replayZoom: 1.0,
        replaySpeed: speed
      }).catch(() => {});
      this.showToast(`🎬 Dual-Angle Replay ON AIR (${clipA.camLabel} | ${clipB.camLabel})`);
    },

    async downloadClipWebm(clipId) {
      const clip = this.savedClips.find(c => c.id === clipId);
      if (!clip) return;
      await this.previewSavedClip(clipId);
      await this.saveReplayHighlight();
    },

    async loadReplayFramesForCam() {
      const cap = await this.grabBlobsForCamera();
      if (!cap) {
        this.showToast('Wait 2s for camera video to buffer first');
        return null;
      }
      this.replayCameraId = cap.targetCam;
      this.replayDualMode = false;
      this.replayFramesDual = [];
      this.replayFrames = await Promise.all(cap.blobs.map(b => createImageBitmap(b)));
      this.replayFrameIdx = 0;
      this.replayPaused = false;
      this.drsZoom = 1.0;
      this.replayCuedCamId = cap.targetCam;
      return { targetCam: cap.targetCam, camLabel: cap.camLabel };
    },

    async cueReplayPreview() {
      return this.saveReplayClip();
    },

    clearReplayPreview() {
      this.replayPreviewMode = false;
      this.activeStandbyClipId = null;
      if (!this.graphics.replayMode) {
        if (this.replayPlayTimer) { this.replayPlayTimer(); this.replayPlayTimer = null; }
        this.replayFrames = [];
        this.replayFramesDual = [];
        this.activeAngleClips = [];
        this.replayDualMode = false;
        this.replayCuedCamId = null;
        this.$nextTick(() => this.drawReplayFrame());
      }
    },

    async publishReplayOnAir(useCued = false) {
      let targetCam = this.replayCameraId || this.activeCameraId || this.cameras[0]?.id;
      let camObj = this.cameras.find(c => c.id === targetCam);
      let camLabel = camObj ? camObj.label : 'Main Cam';

      const canReuseCued = useCued && this.replayPreviewMode && this.replayFrames.length > 0 && (this.replayDualMode || !this.replayCuedCamId || this.replayCuedCamId === targetCam);
      if (!canReuseCued) {
        const liveCams = this.getLiveCaptureTargets();
        if (this.autoCaptureAllCams && liveCams.length >= 2) {
          const captured = (await Promise.all(liveCams.map(c => this.saveSingleCameraClip(c.id)))).filter(Boolean);
          if (captured.length >= 2) {
            this.activeAngleClips = captured;
            this.activeAngleIdx = 0;
            this.replayDualMode = true;
            this.replayFrames = captured[0].bitmaps;
            this.replayFramesDual = captured[1].bitmaps;
            this.replayDualLabels = [captured[0].camLabel, captured[1].camLabel];
            this.replayFrameIdx = 0;
            this.replayPaused = false;
            this.drsZoom = 1.0;
            targetCam = captured[0].camId;
            camLabel = `${captured[0].camLabel} + ${captured[1].camLabel}`;
          }
        }
        if (this.replayFrames.length === 0 || (!this.replayDualMode && liveCams.length < 2)) {
          const saved = await this.saveSingleCameraClip(null);
          if (!saved) { this.showToast('Wait 2s for camera video to buffer first'); return; }
          this.activeAngleClips = [saved];
          this.activeAngleIdx = 0;
          this.replayDualMode = false;
          this.replayFramesDual = [];
          this.replayFrames = saved.bitmaps;
          this.replayFrameIdx = 0;
          this.replayPaused = false;
          this.drsZoom = 1.0;
          targetCam = saved.camId;
          camLabel = saved.camLabel;
        }
      }

      this.replayPreviewMode = false;
      const isDual = !!this.replayDualMode && this.replayFramesDual.length > 0;
      const speed = Math.max(0.1, Number(this.replaySpeed) || 0.5);
      const durSec = Math.max(3, Math.ceil((Number(this.replayDuration) || 20000) / 1000));
      this.replayTimeRemaining = durSec;
      this.graphics.replayMode = true;
      this.graphics.replayDualMode = isDual;
      this.graphics.replayCameraId = targetCam;
      this.graphics.replayCameraLabel = camLabel;
      this.graphics.replaySpeed = speed;

      this.$nextTick(async () => {
        this.attachProgramStream();
        this.drawReplayFrame();
        this.startReplayPlaybackLoop();
        this.startReplayCountdown();
        if (this.$refs.replayCanvas && typeof this.$refs.replayCanvas.captureStream === 'function') {
          this.replayStream = this.$refs.replayCanvas.captureStream(20);
          await this.updateDirectorOutgoingStream();
        }
      });

      this.webrtcClient.apiPost('/graphics', {
        replayMode: true,
        replayDualMode: isDual,
        replayCameraId: targetCam,
        replayCameraLabel: '',
        replayPaused: false,
        replayZoom: 1.0,
        replaySpeed: speed
      }).catch(() => {});
      this.showToast(`🔴 Replay ON AIR (${isDual ? 'Both Angles Split' : camLabel} • ${this.replayFrames.length} frames)`);
    },

    async triggerReplay() {
      return this.publishReplayOnAir(false);
    },

    drsPause() {
      this.replayPaused = !this.replayPaused;
      this.drawReplayFrame();
      if (this.graphics.replayMode && this.webrtcClient) this.webrtcClient.drsPause(this.replayPaused);
      this.showToast(this.replayPaused ? '⏸ Replay paused (DRS)' : '▶ Replay resumed');
    },

    drsStep(direction) {
      if (this.replayFrames.length === 0) return;
      this.replayPaused = true;
      if (direction === 'prev') {
        this.replayFrameIdx = (this.replayFrameIdx - 1 + this.replayFrames.length) % this.replayFrames.length;
      } else {
        this.replayFrameIdx = (this.replayFrameIdx + 1) % this.replayFrames.length;
      }
      this.drawReplayFrame();
      if (this.graphics.replayMode && this.webrtcClient) this.webrtcClient.drsPause(true);
      this.showToast(`Frame ${this.replayFrameIdx + 1}/${this.replayFrames.length}`);
    },

    async drsExit() {
      if (this.replayPlayTimer) { this.replayPlayTimer(); this.replayPlayTimer = null; }
      this.stopReplayCountdown();
      this.replayPreviewMode = false;
      this.replayDualMode = false;
      this.replayFramesDual = [];
      this.activeAngleClips = [];
      this.replayCuedCamId = null;
      this.graphics.replayMode = false;
      this.graphics.replayDualMode = false;
      this.graphics.replayCameraId = null;
      this.replayPaused = false;
      this.drsZoom = 1.0;
      if (this.replayStream) {
        this.replayStream.getTracks().forEach(t => { try { t.stop(); } catch (e) {} });
        this.replayStream = null;
      }
      this.replayFrames = [];
      this.webrtcClient.apiPost('/graphics', {
        replayMode: false,
        replayDualMode: false,
        replayCameraId: null,
        replayPaused: false,
        replayZoom: 1.0
      }).catch(() => {});
      await this.updateDirectorOutgoingStream();
      this.$nextTick(() => { this.attachProgramStream(); this.drawReplayFrame(); });
      this.showToast('Exited replay mode');
    },

    updateDRSZoom() {
      this.drawReplayFrame();
      if (this.graphics.replayMode && this.webrtcClient) this.webrtcClient.drsZoom(this.drsZoom);
    },

    async saveReplayHighlight() {
      if (this.replayFrames.length === 0 || typeof MediaRecorder === 'undefined') {
        this.showToast('No replay frames to save');
        return;
      }
      this.showToast('💾 Rendering highlight clip...');
      const recCanvas = document.createElement('canvas');
      recCanvas.width = 640; recCanvas.height = 360;
      const ctx = recCanvas.getContext('2d');
      const stream = recCanvas.captureStream(15);
      const chunks = [];
      const recorder = new MediaRecorder(stream, { mimeType: MediaRecorder.isTypeSupported('video/webm;codecs=vp8') ? 'video/webm;codecs=vp8' : 'video/webm' });
      recorder.ondataavailable = e => { if (e.data.size > 0) chunks.push(e.data); };
      recorder.onstop = () => {
        const blob = new Blob(chunks, { type: 'video/webm' });
        const url = URL.createObjectURL(blob);
        const a = document.createElement('a');
        a.href = url;
        a.download = `highlight_${(this.graphics.replayCameraLabel || 'cam').replace(/\s+/g, '_')}_${Date.now()}.webm`;
        document.body.appendChild(a);
        a.click();
        a.remove();
        setTimeout(() => URL.revokeObjectURL(url), 5000);
        this.showToast('💾 Highlight clip downloaded!');
      };

      recorder.start();
      const speed = Math.max(0.25, Number(this.replaySpeed) || 0.5);
      const stepMs = Math.max(40, Math.round(100 / speed));
      for (const frame of this.replayFrames) {
        const zoom = Math.max(1, Math.min(4, Number(this.drsZoom) || 1));
        const sw = frame.width / zoom;
        const sh = frame.height / zoom;
        ctx.drawImage(frame, (frame.width - sw) / 2, (frame.height - sh) / 2, sw, sh, 0, 0, 640, 360);
        await new Promise(r => setTimeout(r, stepMs));
      }
      recorder.stop();
    },

    startReplayCountdown() {
      if (this.replayCountdownInterval) clearInterval(this.replayCountdownInterval);
      this.replayCountdownInterval = setInterval(() => {
        if (this.replayPaused) return;
        this.replayTimeRemaining = Math.max(0, this.replayTimeRemaining - 1);
        if (this.replayTimeRemaining <= 0) {
          this.drsExit();
        }
      }, 1000);
    },

    stopReplayCountdown() {
      if (this.replayCountdownInterval) { clearInterval(this.replayCountdownInterval); this.replayCountdownInterval = null; }
    },

    showCameraSettings(cam) { this.settingsCamera = { ...cam }; },
    updateCameraLabel() {
      if (this.settingsCamera) {
        const cam = this.cameras.find(c => c.id === this.settingsCamera.id);
        if (cam) cam.label = this.settingsCamera.label;
        if (this.webrtcClient) {
          this.webrtcClient.updateCameraLabel(this.settingsCamera.id, this.settingsCamera.label);
        }
        this.settingsCamera = null;
      }
    },

    toggleFullscreen(cam) { const video = document.getElementById('preview-' + cam.id); if (video) video.requestFullscreen().catch(() => {}); },

    showToast(msg) {
      this.toastMsg = msg;
      if (this.toastTimer) clearTimeout(this.toastTimer);
      this.toastTimer = setTimeout(() => { this.toastMsg = ''; }, 3000);
    },

    destroy() {
      window.removeEventListener('keydown', this.handleKeydown.bind(this));
      if (this.statsTimer) clearInterval(this.statsTimer);
      if (this.replayBufferTimer) { this.replayBufferTimer(); this.replayBufferTimer = null; }
      if (this.replayPlayTimer) { this.replayPlayTimer(); this.replayPlayTimer = null; }
      if (this.eventBannerTimer) clearTimeout(this.eventBannerTimer);
      if (this.replayCountdownInterval) clearInterval(this.replayCountdownInterval);
      if (this.toastTimer) clearTimeout(this.toastTimer);
      if (this.commentaryMicStream) this.commentaryMicStream.getTracks().forEach(t => { try { t.stop(); } catch (e) {} });
      if (this.commentaryAudioCtx) { try { this.commentaryAudioCtx.close(); } catch (e) {} }
      if (this.webrtcClient) this.webrtcClient.disconnect();
    }
  }
}
</script>

<style>
@keyframes slide-down {
  from { opacity: 0; transform: translateY(-20px); }
  to { opacity: 1; transform: translateY(0); }
}
.animate-slide-down { animation: slide-down 0.3s ease-out; }

/* Safe area */
@supports (padding-top: env(safe-area-inset-top)) { .pt-safe-top { padding-top: max(1rem, env(safe-area-inset-top)); } }
@supports (padding-bottom: env(safe-area-inset-bottom)) { .pb-safe-bottom { padding-bottom: max(1.5rem, env(safe-area-inset-bottom)); } }

/* Prevent horizontal scroll */
html, body { overflow-x: hidden; width: 100%; max-width: 100vw; }

/* Input font size fix for iOS zoom */
@media screen and (max-width: 768px) { select, input { font-size: 16px !important; } }

/* Horizontal scroll for multiview on mobile */
.overflow-x-auto { -webkit-overflow-scrolling: touch; scrollbar-width: thin; }
.overflow-x-auto::-webkit-scrollbar { height: 4px; }
.overflow-x-auto::-webkit-scrollbar-track { background: #0f172a; }
.overflow-x-auto::-webkit-scrollbar-thumb { background: #334155; border-radius: 2px; }

/* Touch targets */
@media (max-width: 640px) {
  button, [role="button"] { min-height: 44px; min-width: 44px; }
  select, input { font-size: 16px !important; }
}

/* Scrollbar styling */
::-webkit-scrollbar { width: 6px; height: 6px; }
::-webkit-scrollbar-track { background: #0f172a; }
::-webkit-scrollbar-thumb { background: #334155; border-radius: 3px; }
::-webkit-scrollbar-thumb:hover { background: #475569; }
</style>
@endsection