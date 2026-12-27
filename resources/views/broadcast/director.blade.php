@extends('layouts.broadcast')

@section('title', 'OB-Van Director | CricApp Live')

@section('content')
<!-- OB-Van Style Director Control Room -->
<div x-data="directorControlRoom()" data-room-id="{{ $roomId ?? '' }}" class="min-h-screen bg-slate-950 text-white font-mono overflow-x-hidden">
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
              @click="const url = `${window.location.origin}/broadcast/camera/${roomId}`; if (navigator.share) { navigator.share({ title: 'Join as Camera Broadcaster', url }).catch(() => {}); } else { navigator.clipboard.writeText(url).then(() => showToast('🔗 Camera Broadcaster link copied!')); }"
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
            <select x-model="scoreboard.activeInning" @change="updateScoreboard()" class="px-3 py-2 rounded-xl bg-slate-800 border border-white/10 text-white text-sm">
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
              <template x-if="scoreboard.squad && scoreboard.squad.length > 0">
                <select @change="pickPlayerFromSquad('striker', $event.target.value); $event.target.value=''" class="w-full px-2 py-1 rounded-lg bg-slate-800/80 border border-white/10 text-[11px] text-slate-300">
                  <option value="">↳ Pick Striker from Match Squad...</option>
                  <template x-for="p in scoreboard.squad" :key="'ms1-' + p.id">
                    <option :value="p.id" x-text="p.player_name + ' (' + p.runs_scored + '/' + p.balls_faced + ')'"></option>
                  </template>
                </select>
              </template>
              <div class="flex items-center gap-1.5">
                <span class="text-[10px] font-bold text-slate-400 w-10 shrink-0">BAT 2</span>
                <input type="text" x-model="scoreboard.nonStriker.player_name" @input.debounce.350ms="updateScoreboard()" @change="updateScoreboard()" placeholder="Non-striker name" class="flex-1 min-w-0 px-2.5 py-1.5 rounded-lg bg-slate-800 border border-white/10 text-white text-xs">
                <span class="text-[11px] font-mono text-slate-300 shrink-0" x-text="(scoreboard.nonStriker.runs_scored || 0) + '(' + (scoreboard.nonStriker.balls_faced || 0) + ')'"></span>
              </div>
              <template x-if="scoreboard.squad && scoreboard.squad.length > 0">
                <select @change="pickPlayerFromSquad('nonStriker', $event.target.value); $event.target.value=''" class="w-full px-2 py-1 rounded-lg bg-slate-800/80 border border-white/10 text-[11px] text-slate-300">
                  <option value="">↳ Pick Non-Striker from Match Squad...</option>
                  <template x-for="p in scoreboard.squad" :key="'ms2-' + p.id">
                    <option :value="p.id" x-text="p.player_name + ' (' + p.runs_scored + '/' + p.balls_faced + ')'"></option>
                  </template>
                </select>
              </template>
              <div class="flex items-center gap-1.5">
                <span class="text-[10px] font-black text-rose-400 w-10 shrink-0">BOWL</span>
                <input type="text" x-model="scoreboard.bowler.player_name" @input.debounce.350ms="updateScoreboard()" @change="updateScoreboard()" placeholder="Bowler name" class="flex-1 min-w-0 px-2.5 py-1.5 rounded-lg bg-slate-800 border border-white/10 text-white text-xs">
                <span class="text-[11px] font-mono text-rose-300 shrink-0" x-text="(scoreboard.bowler.overs_bowled || '0.0') + '-' + (scoreboard.bowler.runs_conceded || 0) + '-' + (scoreboard.bowler.wickets_taken || 0)"></span>
              </div>
              <template x-if="scoreboard.squad && scoreboard.squad.length > 0">
                <select @change="pickPlayerFromSquad('bowler', $event.target.value); $event.target.value=''" class="w-full px-2 py-1 rounded-lg bg-slate-800/80 border border-white/10 text-[11px] text-slate-300">
                  <option value="">↳ Pick Bowler from Match Squad...</option>
                  <template x-for="p in scoreboard.squad" :key="'mbw-' + p.id">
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
              <button type="button" @click="scoreBall({ runs: 1, legal: true, label: '1' })" class="py-1.5 rounded-lg bg-slate-800 hover:bg-slate-700 text-xs font-black">1</button>
              <button type="button" @click="scoreBall({ runs: 2, legal: true, label: '2' })" class="py-1.5 rounded-lg bg-slate-800 hover:bg-slate-700 text-xs font-black">2</button>
              <button type="button" @click="scoreBall({ runs: 3, legal: true, label: '3' })" class="py-1.5 rounded-lg bg-slate-800 hover:bg-slate-700 text-xs font-black">3</button>
              <button type="button" @click="scoreBall({ runs: 4, legal: true, label: '4', isFour: true })" class="py-1.5 rounded-lg bg-emerald-700 hover:bg-emerald-600 text-xs font-black">4</button>
              <button type="button" @click="scoreBall({ runs: 6, legal: true, label: '6', isSix: true })" class="py-1.5 rounded-lg bg-amber-600 hover:bg-amber-500 text-xs font-black">6</button>
              <button type="button" @click="scoreBall({ runs: 0, legal: true, wicket: true, label: 'W' })" class="py-1.5 rounded-lg bg-rose-700 hover:bg-rose-600 text-xs font-black">W</button>
              <button type="button" @click="scoreBall({ runs: 1, legal: false, wide: true, label: 'Wd' })" class="py-1.5 rounded-lg bg-orange-700 hover:bg-orange-600 text-xs font-black">Wd</button>
              <button type="button" @click="scoreBall({ runs: 1, legal: false, noBall: true, label: 'NB' })" class="py-1.5 rounded-lg bg-orange-600 hover:bg-orange-500 text-xs font-black">NB</button>
              <button type="button" @click="scoreBall({ runs: 4, legal: false, noBall: true, label: 'NB+4' })" class="py-1.5 rounded-lg bg-purple-700 hover:bg-purple-600 text-[10px] font-black">NB+4</button>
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
          <div class="rounded-xl bg-slate-900 p-3 border border-white/5">
            <label class="flex items-center gap-2 mb-2">
              <input type="checkbox" x-model="graphics.sponsorLogo.visible" @change="updateGraphics()" class="rounded text-emerald-500 border-white/20">
              <span class="text-sm font-medium">Sponsor Logo</span>
            </label>
            <input type="url" x-model="graphics.sponsorLogo.url" @input.debounce.400ms="updateGraphics()" @change="updateGraphics()" placeholder="https://example.com/logo.png" class="w-full px-3 py-2 rounded-xl bg-slate-800 border border-white/10 text-white text-sm">
          </div>
        </div>

        <!-- Replay & DRS Mobile -->
        <div class="rounded-2xl bg-slate-900/75 border border-white/10 p-4" x-show="cameras.length > 0">
          <h3 class="font-bold text-lg mb-4 flex items-center gap-2">
            <svg class="w-5 h-5 text-rose-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
              <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z" />
            </svg>
            Replay & DRS
          </h3>
          <div x-show="!graphics.replayMode" class="space-y-3">
            <div class="grid grid-cols-2 gap-2">
              <select x-model="replayCameraId" class="px-3 py-2 rounded-xl bg-slate-800 border border-white/10 text-white">
                <option value="">Select Camera</option>
                <template x-for="cam in cameras" :key="cam.id">
                  <option :value="cam.id" x-text="cam.label"></option>
                </template>
              </select>
              <select x-model="replaySpeed" class="px-3 py-2 rounded-xl bg-slate-800 border border-white/10 text-white">
                <option value="1.0">1.0x (Live)</option>
                <option value="0.5">0.5x (Slow)</option>
                <option value="0.25">0.25x (Ultra Slow)</option>
                <option value="0.1">0.1x (Frame-by-frame)</option>
              </select>
            </div>
            <div class="grid grid-cols-2 gap-2">
              <input type="number" x-model.number="replayDuration" min="5000" max="60000" step="1000" placeholder="Duration (ms)" class="px-3 py-2 rounded-xl bg-slate-800 border border-white/10 text-white text-center">
              <button @click="triggerReplay" class="px-3 py-2 rounded-xl bg-rose-600 hover:bg-rose-500 text-white font-black text-sm transition min-h-[40px]" :disabled="!replayCameraId">
                🔁 Trigger Replay
              </button>
            </div>
            <p class="text-xs text-slate-400 text-center">Plays last 15-20s frame-by-frame at selected speed</p>
          </div>

          <div x-show="graphics.replayMode" class="space-y-3 border-t border-white/10 pt-3">
            <div class="flex items-center gap-2 p-3 rounded-xl bg-rose-600/20 border border-rose-500/30">
              <div class="px-3 py-1.5 rounded-full bg-rose-600 text-white font-black text-sm animate-pulse">REPLAY ACTIVE</div>
              <div class="ml-auto font-mono text-sm" x-text="replayTimeRemaining + 's remaining'"></div>
            </div>
            <div class="rounded-xl bg-slate-900/50 p-3 border border-white/5">
              <h4 class="font-bold text-sm mb-2 text-amber-400">DRS Controls</h4>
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
          </div>
        </div>

        <div x-show="cameras.length === 0" class="aspect-video flex flex-col items-center justify-center text-slate-400 py-8 px-4 text-center">
          <svg class="w-12 h-12 mb-3 text-slate-500" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M3 9a2 2 0 012-2h.93a2 2 0 001.664-.89l.812-1.22A2 2 0 0110.07 4h3.86a2 2 0 011.664.89l.812 1.22A2 2 0 0018.07 7H19a2 2 0 012 2v9a2 2 0 01-2 2H5a2 2 0 01-2-2V9z" />
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M15 13a3 3 0 11-6 0 3 3 0 016 0z" />
          </svg>
          <p class="font-bold text-white text-base">No cameras connected yet</p>
          <p class="text-xs text-slate-400 mt-1 max-w-md">Cameraman ke phone par <strong class="text-amber-400">Share Cam Link</strong> khol kar <strong class="text-emerald-400">START BROADCAST</strong> dabayein. (<strong class="text-slate-300">Live Link</strong> sirf viewers ke liye hai)</p>
          <div class="flex flex-wrap items-center justify-center gap-2 mt-4">
            <button type="button"
                    @click="const url = `${window.location.origin}/broadcast/camera/${roomId}`; if (navigator.share) { navigator.share({ title: 'Join as Camera Broadcaster', url }).catch(() => {}); } else { navigator.clipboard.writeText(url).then(() => showToast('🔗 Camera Broadcaster link copied!')); }"
                    class="px-3.5 py-2 rounded-xl bg-amber-500 hover:bg-amber-400 text-slate-950 font-black text-xs transition cursor-pointer">
              🔗 Copy Camera Link (Phone)
            </button>
            <a :href="`/broadcast/camera/${roomId}`" target="_blank"
               class="px-3.5 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-500 text-white font-black text-xs transition">
              📹 Open Camera Here
            </a>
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
          <select x-model="scoreboard.activeInning" @change="updateScoreboard()" class="px-3 py-2 rounded-xl bg-slate-800 border border-white/10 text-white text-sm">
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
            <template x-if="scoreboard.squad && scoreboard.squad.length > 0">
              <select @change="pickPlayerFromSquad('striker', $event.target.value); $event.target.value=''" class="w-full px-2 py-1 rounded-lg bg-slate-800/80 border border-white/10 text-[11px] text-slate-300">
                <option value="">↳ Pick Striker from Match Squad...</option>
                <template x-for="p in scoreboard.squad" :key="'ds1-' + p.id">
                  <option :value="p.id" x-text="p.player_name + ' (' + p.runs_scored + '/' + p.balls_faced + ')'"></option>
                </template>
              </select>
            </template>
            <div class="flex items-center gap-1.5">
              <span class="text-[10px] font-bold text-slate-400 w-10 shrink-0">BAT 2</span>
              <input type="text" x-model="scoreboard.nonStriker.player_name" @input.debounce.350ms="updateScoreboard()" @change="updateScoreboard()" placeholder="Non-striker name" class="flex-1 min-w-0 px-2.5 py-1.5 rounded-lg bg-slate-800 border border-white/10 text-white text-xs">
              <span class="text-[11px] font-mono text-slate-300 shrink-0" x-text="(scoreboard.nonStriker.runs_scored || 0) + '(' + (scoreboard.nonStriker.balls_faced || 0) + ')'"></span>
            </div>
            <template x-if="scoreboard.squad && scoreboard.squad.length > 0">
              <select @change="pickPlayerFromSquad('nonStriker', $event.target.value); $event.target.value=''" class="w-full px-2 py-1 rounded-lg bg-slate-800/80 border border-white/10 text-[11px] text-slate-300">
                <option value="">↳ Pick Non-Striker from Match Squad...</option>
                <template x-for="p in scoreboard.squad" :key="'ds2-' + p.id">
                  <option :value="p.id" x-text="p.player_name + ' (' + p.runs_scored + '/' + p.balls_faced + ')'"></option>
                </template>
              </select>
            </template>
            <div class="flex items-center gap-1.5">
              <span class="text-[10px] font-black text-rose-400 w-10 shrink-0">BOWL</span>
              <input type="text" x-model="scoreboard.bowler.player_name" @input.debounce.350ms="updateScoreboard()" @change="updateScoreboard()" placeholder="Bowler name" class="flex-1 min-w-0 px-2.5 py-1.5 rounded-lg bg-slate-800 border border-white/10 text-white text-xs">
              <span class="text-[11px] font-mono text-rose-300 shrink-0" x-text="(scoreboard.bowler.overs_bowled || '0.0') + '-' + (scoreboard.bowler.runs_conceded || 0) + '-' + (scoreboard.bowler.wickets_taken || 0)"></span>
            </div>
            <template x-if="scoreboard.squad && scoreboard.squad.length > 0">
              <select @change="pickPlayerFromSquad('bowler', $event.target.value); $event.target.value=''" class="w-full px-2 py-1 rounded-lg bg-slate-800/80 border border-white/10 text-[11px] text-slate-300">
                <option value="">↳ Pick Bowler from Match Squad...</option>
                <template x-for="p in scoreboard.squad" :key="'dbw-' + p.id">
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
            <button type="button" @click="scoreBall({ runs: 1, legal: true, label: '1' })" class="py-1.5 rounded-lg bg-slate-800 hover:bg-slate-700 text-xs font-black cursor-pointer">1</button>
            <button type="button" @click="scoreBall({ runs: 2, legal: true, label: '2' })" class="py-1.5 rounded-lg bg-slate-800 hover:bg-slate-700 text-xs font-black cursor-pointer">2</button>
            <button type="button" @click="scoreBall({ runs: 3, legal: true, label: '3' })" class="py-1.5 rounded-lg bg-slate-800 hover:bg-slate-700 text-xs font-black cursor-pointer">3</button>
            <button type="button" @click="scoreBall({ runs: 4, legal: true, label: '4', isFour: true })" class="py-1.5 rounded-lg bg-emerald-700 hover:bg-emerald-600 text-xs font-black cursor-pointer">4</button>
            <button type="button" @click="scoreBall({ runs: 6, legal: true, label: '6', isSix: true })" class="py-1.5 rounded-lg bg-amber-600 hover:bg-amber-500 text-xs font-black cursor-pointer">6</button>
            <button type="button" @click="scoreBall({ runs: 0, legal: true, wicket: true, label: 'W' })" class="py-1.5 rounded-lg bg-rose-700 hover:bg-rose-600 text-xs font-black cursor-pointer">W</button>
            <button type="button" @click="scoreBall({ runs: 1, legal: false, wide: true, label: 'Wd' })" class="py-1.5 rounded-lg bg-orange-700 hover:bg-orange-600 text-xs font-black cursor-pointer">Wd</button>
            <button type="button" @click="scoreBall({ runs: 1, legal: false, noBall: true, label: 'NB' })" class="py-1.5 rounded-lg bg-orange-600 hover:bg-orange-500 text-xs font-black cursor-pointer">NB</button>
            <button type="button" @click="scoreBall({ runs: 4, legal: false, noBall: true, label: 'NB+4' })" class="py-1.5 rounded-lg bg-purple-700 hover:bg-purple-600 text-[10px] font-black cursor-pointer">NB+4</button>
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
        <div class="rounded-xl bg-slate-900 p-3 border border-white/5">
          <label class="flex items-center gap-2 mb-2">
            <input type="checkbox" x-model="graphics.sponsorLogo.visible" @change="updateGraphics()" class="rounded text-emerald-500 border-white/20">
            <span class="text-sm font-medium">Sponsor Logo</span>
          </label>
          <input type="url" x-model="graphics.sponsorLogo.url" @input.debounce.400ms="updateGraphics()" @change="updateGraphics()" placeholder="https://example.com/logo.png" class="w-full px-3 py-2 rounded-xl bg-slate-800 border border-white/10 text-white text-sm">
        </div>
      </div>

      <!-- Replay & DRS Controls -->
      <div class="rounded-2xl bg-slate-900/75 border border-white/10 p-3 lg:p-4" x-show="cameras.length > 0">
        <h3 class="font-bold text-base mb-3 flex items-center gap-2">
          <svg class="w-5 h-5 text-rose-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z" />
          </svg>
          Replay & DRS
        </h3>
        <div x-show="!graphics.replayMode" class="space-y-3">
          <div class="grid grid-cols-2 gap-2">
            <select x-model="replayCameraId" class="px-3 py-2 rounded-xl bg-slate-800 border border-white/10 text-white">
              <option value="">Select Camera</option>
              <template x-for="cam in cameras" :key="cam.id">
                <option :value="cam.id" x-text="cam.label"></option>
              </template>
            </select>
            <select x-model="replaySpeed" class="px-3 py-2 rounded-xl bg-slate-800 border border-white/10 text-white">
              <option value="1.0">1.0x (Live)</option>
              <option value="0.5">0.5x (Slow)</option>
              <option value="0.25">0.25x (Ultra Slow)</option>
              <option value="0.1">0.1x (Frame-by-frame)</option>
            </select>
          </div>
          <div class="grid grid-cols-2 gap-2">
            <input type="number" x-model.number="replayDuration" min="5000" max="60000" step="1000" placeholder="Duration (ms)" class="px-3 py-2 rounded-xl bg-slate-800 border border-white/10 text-white text-center">
            <button @click="triggerReplay" class="px-3 py-2 rounded-xl bg-rose-600 hover:bg-rose-500 text-white font-black text-sm transition min-h-[40px]" :disabled="!replayCameraId">
              🔁 Trigger Replay
            </button>
          </div>
          <p class="text-xs text-slate-400 text-center">Plays last 15-20s frame-by-frame at selected speed</p>
        </div>

        <div x-show="graphics.replayMode" class="space-y-3 border-t border-white/10 pt-3">
          <div class="flex items-center gap-2 p-3 rounded-xl bg-rose-600/20 border border-rose-500/30">
            <div class="px-3 py-1.5 rounded-full bg-rose-600 text-white font-black text-sm animate-pulse">REPLAY ACTIVE</div>
            <div class="ml-auto font-mono text-sm" x-text="replayTimeRemaining + 's remaining'"></div>
          </div>
          <div class="rounded-xl bg-slate-900/50 p-3 border border-white/5">
            <h4 class="font-bold text-sm mb-2 text-amber-400">DRS Controls</h4>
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
</div>

<script>
function directorControlRoom() {
  return {
    // State
    roomId: null,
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
      squad: [],
      totalOvers: 20,
      target: 0,
      activeInning: 1,
      matchStatus: 'live'
    },
    autoScoreFromEvents: true,
    scoreHistory: [],

    // Graphics
    graphics: {
      eventBanner: { type: '', text: '', visible: false },
      sponsorLogo: { url: '', visible: false },
      replayMode: false,
      replayCameraId: null,
      replaySpeed: 0.5,
      replayCameraLabel: ''
    },

    // Replay & DRS
    replayCameraId: '',
    replaySpeed: 0.5,
    replayDuration: 20000,
    replayTimeRemaining: 0,
    replayPaused: false,
    drsZoom: 1.0,
    replayBuffers: {},
    replayFrames: [],
    replayFrameIdx: 0,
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
      this.roomId = this.$el.dataset.roomId || new URLSearchParams(window.location.search).get('room');
      if (!this.roomId) {
        this.roomId = 'match_' + Date.now();
        window.history.replaceState({}, '', `?room=${this.roomId}`);
      }

      this.webrtcClient = new CricWebRTCClient({
        signalingUrl: window.CRIC_SIGNALING_URL || 'http://localhost:3001',
        roomId: this.roomId,
        role: 'director',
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
      if (!this.programVideo) return;
      const activeStream = this.activeCameraId ? this.remoteStreams[this.activeCameraId] : null;
      if (activeStream) {
        this.programVideo.muted = true;
        this.programVideo.playsInline = true;
        if (this.programVideo.srcObject !== activeStream) {
          this.programVideo.srcObject = activeStream;
        }
        if (this.programVideo.paused) {
          this.programVideo.play().catch(() => {});
        }
      } else if (this.programVideo.srcObject) {
        this.programVideo.srcObject = null;
      }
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
        squad: Array.isArray(d.squad) ? d.squad : (this.scoreboard.squad || [])
      };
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

    swapStrike() {
      const tmp = { ...this.scoreboard.striker };
      this.scoreboard.striker = { ...this.scoreboard.nonStriker };
      this.scoreboard.nonStriker = tmp;
      this.updateScoreboard();
      this.showToast('⇄ Strike swapped');
    },

    pickPlayerFromSquad(roleKey, playerId) {
      const idNum = parseInt(playerId, 10);
      const found = (this.scoreboard.squad || []).find(p => Number(p.id) === idNum);
      if (!found) return;
      this.scoreboard[roleKey] = { ...found };
      this.updateScoreboard();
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

    scoreBall({ runs = 0, legal = true, wicket = false, wide = false, noBall = false, isFour = false, isSix = false, label = '0' } = {}) {
      this.scoreHistory.push(JSON.stringify(this.scoreboard));
      if (this.scoreHistory.length > 30) this.scoreHistory.shift();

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

      this.updateScoreboard();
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
    updateGraphics() { this.webrtcClient.updateGraphics(this.graphics); },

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
      const offCanvas = document.createElement('canvas');
      offCanvas.width = 640;
      offCanvas.height = 360;
      const ctx = offCanvas.getContext('2d');
      let busy = false;

      this.replayBufferTimer = this.createWorkerTimer(() => {
        if (busy || !ctx) return;
        const targets = Object.keys(this.remoteStreams);
        if (targets.length === 0) return;
        busy = true;

        const jobs = targets.map(camId => new Promise(resolve => {
          const el = document.getElementById('preview-' + camId) || (camId === this.activeCameraId ? this.programVideo : null);
          if (!el || el.readyState < 2 || el.videoWidth <= 0) return resolve();
          try {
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
      const canvas = this.$refs.replayCanvas;
      if (!canvas) return;
      const ctx = canvas.getContext('2d');
      if (!ctx) return;

      const frame = this.replayFrames[this.replayFrameIdx];
      ctx.fillStyle = '#000';
      ctx.fillRect(0, 0, canvas.width, canvas.height);

      if (frame) {
        const zoom = Math.max(1, Math.min(4, Number(this.drsZoom) || 1));
        const sw = frame.width / zoom;
        const sh = frame.height / zoom;
        const sx = (frame.width - sw) / 2;
        const sy = (frame.height - sh) / 2;
        ctx.drawImage(frame, sx, sy, sw, sh, 0, 0, canvas.width, canvas.height);
      } else {
        ctx.fillStyle = '#94a3b8';
        ctx.font = 'bold 28px sans-serif';
        ctx.textAlign = 'center';
        ctx.fillText('No buffered frames yet for this camera', canvas.width / 2, canvas.height / 2);
      }

      // Broadcast watermark on canvas so Viewers see speed/DRS status cleanly
      ctx.fillStyle = 'rgba(225, 29, 72, 0.9)';
      ctx.fillRect(18, 16, 220, 34);
      ctx.fillStyle = '#ffffff';
      ctx.font = 'bold 16px monospace';
      ctx.textAlign = 'left';
      const statusTag = this.replayPaused ? 'PAUSED' : `${this.replaySpeed}x`;
      ctx.fillText(`REPLAY • ${statusTag} • ${Number(this.drsZoom).toFixed(1)}x`, 28, 39);
    },

    startReplayPlaybackLoop() {
      if (this.replayPlayTimer) { this.replayPlayTimer(); this.replayPlayTimer = null; }
      const speed = Math.max(0.1, Number(this.replaySpeed) || 0.5);
      // 10fps buffer -> 2 ticks=100ms (1.0x), 4 ticks=200ms (0.5x), 8 ticks=400ms (0.25x), 12 ticks=600ms (0.1x frame-by-frame)
      const ticksPerFrame = speed <= 0.15 ? 12 : Math.max(1, Math.round(2 / speed));
      let tick = 0;
      this.replayPlayTimer = this.createWorkerTimer(() => {
        if (!this.graphics.replayMode) return;
        tick++;
        if (!this.replayPaused && this.replayFrames.length > 0 && (tick % ticksPerFrame === 0)) {
          this.replayFrameIdx = (this.replayFrameIdx + 1) % this.replayFrames.length;
        }
        this.drawReplayFrame();
      }, 50);
    },

    async triggerReplay() {
      let targetCam = this.replayCameraId || this.activeCameraId || this.cameras[0]?.id;
      let camObj = this.cameras.find(c => c.id === targetCam);
      if (!camObj) {
        targetCam = this.activeCameraId || this.cameras[0]?.id;
        camObj = this.cameras.find(c => c.id === targetCam);
      }
      if (targetCam && (!(this.replayBuffers[targetCam]?.length) && this.activeCameraId && (this.replayBuffers[this.activeCameraId]?.length > 0))) {
        targetCam = this.activeCameraId;
        camObj = this.cameras.find(c => c.id === targetCam);
      }
      if (!targetCam) { this.showToast('Select a camera first'); return; }
      this.replayCameraId = targetCam;
      const camLabel = camObj ? camObj.label : 'Main Cam';

      let blobs = [...(this.replayBuffers[targetCam] || [])];
      if (blobs.length === 0) {
        const el = document.getElementById('preview-' + targetCam) || this.programVideo;
        if (el && el.readyState >= 2 && el.videoWidth > 0) {
          const tmp = document.createElement('canvas');
          tmp.width = 640; tmp.height = 360;
          tmp.getContext('2d').drawImage(el, 0, 0, 640, 360);
          const snap = await new Promise(r => tmp.toBlob(r, 'image/jpeg', 0.8));
          if (snap) blobs = [snap];
        }
      }

      if (blobs.length === 0) {
        this.showToast('Wait 2s for camera video to buffer first');
        return;
      }

      this.replayFrames.forEach(b => { try { b.close?.(); } catch (e) {} });
      this.replayFrames = await Promise.all(blobs.map(b => createImageBitmap(b)));
      this.replayFrameIdx = 0;
      this.replayPaused = false;
      this.drsZoom = 1.0;

      const speed = Math.max(0.1, Number(this.replaySpeed) || 0.5);
      const durSec = Math.max(3, Math.ceil((Number(this.replayDuration) || 15000) / 1000));
      this.replayTimeRemaining = durSec;
      this.graphics.replayMode = true;
      this.graphics.replayCameraId = targetCam;
      this.graphics.replayCameraLabel = camLabel;
      this.graphics.replaySpeed = speed;

      this.$nextTick(async () => {
        this.drawReplayFrame();
        this.startReplayPlaybackLoop();
        this.startReplayCountdown();
        if (this.$refs.replayCanvas && typeof this.$refs.replayCanvas.captureStream === 'function') {
          this.replayStream = this.$refs.replayCanvas.captureStream(20);
          await this.updateDirectorOutgoingStream();
        }
      });

      this.webrtcClient.triggerReplay(targetCam, this.replayDuration, speed, camLabel);
      this.showToast(`🔁 Replay started on ${camLabel} (${this.replayFrames.length} frames)`);
    },

    drsPause() {
      this.replayPaused = !this.replayPaused;
      this.drawReplayFrame();
      this.webrtcClient.drsPause(this.replayPaused);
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
      this.webrtcClient.drsPause(true);
      this.showToast(`Frame ${this.replayFrameIdx + 1}/${this.replayFrames.length}`);
    },

    async drsExit() {
      if (this.replayPlayTimer) { this.replayPlayTimer(); this.replayPlayTimer = null; }
      this.stopReplayCountdown();
      this.graphics.replayMode = false;
      this.graphics.replayCameraId = null;
      this.replayPaused = false;
      this.drsZoom = 1.0;
      if (this.replayStream) {
        this.replayStream.getTracks().forEach(t => { try { t.stop(); } catch (e) {} });
        this.replayStream = null;
      }
      this.replayFrames.forEach(b => { try { b.close?.(); } catch (e) {} });
      this.replayFrames = [];
      this.webrtcClient.drsExit();
      await this.updateDirectorOutgoingStream();
      this.$nextTick(() => this.attachProgramStream());
      this.showToast('Exited replay mode');
    },

    updateDRSZoom() {
      this.drawReplayFrame();
      if (this.webrtcClient) this.webrtcClient.drsZoom(this.drsZoom);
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