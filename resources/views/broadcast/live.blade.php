@extends('layouts.broadcast')

@section('title', 'Live Match | CricApp')

@section('content')
<!-- Public Live Viewer Page -->
<div x-data="publicLiveViewer()" data-room-id="{{ $roomId ?? '' }}" data-ui-version="{{ \App\Http\Controllers\Api\BroadcastRoomController::BROADCAST_UI_VERSION }}" class="min-h-screen bg-black text-white overflow-x-hidden">
  <!-- Header Bar - Compact, responsive -->
  <header class="fixed top-0 left-0 right-0 z-40 bg-black/90 backdrop-blur border-b border-white/10 px-3 py-2 flex items-center justify-between pt-safe-top">
    <div class="flex items-center gap-2 min-w-0">
      <a href="/" class="p-2 rounded-xl bg-white/10 text-white shrink-0 flex items-center justify-center" aria-label="Home" style="min-width: 40px; min-height: 40px;">
        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
          <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 19l-7-7m0 0l7-7m-7 7h18" />
        </svg>
      </a>
      <a href="/" class="flex items-center gap-1.5 shrink-0" title="CricApp.in">
        <x-application-logo class="w-8 h-8 shrink-0" />
        <span class="hidden sm:inline font-black text-xs tracking-tight text-white">Cric<span class="text-amber-400">App</span><span class="text-indigo-400 text-[10px]">.in</span></span>
      </a>
      <div class="min-w-0 pl-1 border-l border-white/10">
        <h1 class="font-black text-sm sm:text-base truncate" x-text="matchTitle"></h1>
        <p class="text-[11px] text-slate-400 truncate" x-text="venue"></p>
      </div>
    </div>

    <div class="flex items-center gap-2 shrink-0">
      <!-- Live/Replay Badge & External YT/FB Badges -->
      <div class="flex items-center gap-1.5 shrink-0">
        <span class="px-2.5 py-1 rounded-full text-xs font-black tracking-wider flex items-center gap-1.5"
              :class="graphics.replayMode ? 'bg-amber-500 text-slate-950' : 'bg-red-600 text-white'">
          <span class="w-1.5 h-1.5 rounded-full animate-pulse" :class="graphics.replayMode ? 'bg-slate-950' : 'bg-white'"></span>
          <span x-text="graphics.replayMode ? 'REPLAY' : 'LIVE'"></span>
        </span>
        <span x-show="graphics.replayMode" class="px-1.5 py-0.5 rounded-full bg-white/20 text-[10px] font-mono text-white" x-text="(graphics.replaySpeed || 0.5) + 'x'"></span>
        <a x-show="graphics.rtmpLive && graphics.rtmpLive.youtubeWatchUrl" :href="graphics.rtmpLive?.youtubeWatchUrl" target="_blank" rel="noopener" class="px-2 py-0.5 rounded-full bg-red-600/90 hover:bg-red-500 text-[10px] font-black text-white">YT Live</a>
        <a x-show="graphics.rtmpLive && graphics.rtmpLive.facebookWatchUrl" :href="graphics.rtmpLive?.facebookWatchUrl" target="_blank" rel="noopener" class="px-2 py-0.5 rounded-full bg-blue-600/90 hover:bg-blue-500 text-[10px] font-black text-white">FB Live</a>
      </div>

      <!-- Viewer Count -->
      <div class="hidden sm:flex items-center gap-1.5 px-2 py-1 rounded-full bg-white/10 text-xs">
        <svg class="w-3.5 h-3.5 text-slate-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
          <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" />
          <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7z" />
        </svg>
        <span class="font-bold" x-text="viewerCount"></span>
      </div>

      <!-- Share Button -->
      <button @click="shareMatch" class="p-2 rounded-xl bg-white/10 hover:bg-white/20 text-white shrink-0" style="min-width: 44px; min-height: 44px;" aria-label="Share">
        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
          <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8.684 13.342C8.886 12.938 9 12.482 9 12c0-.482-.114-.938-.316-1.342m0 2.684a3 3 0 110-2.684m0 2.684l6.632 3.316m-6.632-6l6.632-3.316m0 0a3 3 0 105.367-2.684 3 3 0 00-5.367 2.684zm0 9.316a3 3 0 105.368 2.684 3 3 0 00-5.368-2.684z" />
        </svg>
      </button>
    </div>
  </header>

  <!-- Main Video Player - Full viewport, aspect-video -->
  <main class="fixed inset-0 z-10 flex flex-col pt-safe-top">
    <!-- Video Container - Aspect ratio preserved -->
    <div class="flex-1 relative w-full min-h-0 flex items-center justify-center bg-black">
      <!-- External YouTube / Facebook Live Embed (when Director switches /live to YT/FB) -->
      <template x-if="graphics.externalStream && graphics.externalStream.active && graphics.externalStream.embedUrl">
        <iframe :src="graphics.externalStream.embedUrl"
                class="absolute inset-0 w-full h-full border-0 z-10"
                allow="autoplay; encrypted-media; picture-in-picture; fullscreen"
                allowfullscreen></iframe>
      </template>

      <video x-ref="liveVideo"
             x-show="!(graphics.externalStream && graphics.externalStream.active && graphics.externalStream.embedUrl)"
             class="w-full h-full object-contain" 
             playsinline 
             autoplay
             :muted="isMuted"
             x-on:play="onPlay"
             x-on:pause="onPause"
             x-on:error="onVideoError"
             x-on:waiting="onWaiting"
             x-on:canplay="onCanPlay"
             style="touch-action: none;"></video>
      <canvas x-ref="localReplayCanvas"
              x-show="graphics.replayMode && !hasReplayVideoReady && hasLocalReplayReady"
              width="640"
              height="360"
              class="absolute inset-0 w-full h-full object-contain bg-black z-10 pointer-events-none"></canvas>
      <video x-ref="replayVideo"
             x-show="graphics.replayMode && hasReplayVideoReady"
             class="absolute inset-0 w-full h-full object-contain bg-black z-20 pointer-events-none"
             playsinline
             autoplay
             muted></video>
      <audio x-ref="commentaryAudio" autoplay playsinline :muted="isMuted" class="hidden"></audio>

      <!-- Loading Spinner -->
      <div x-show="isLoading && !(graphics.externalStream && graphics.externalStream.active && graphics.externalStream.embedUrl)" class="fixed inset-0 flex items-center justify-center bg-black/90 z-30">
        <div class="flex flex-col items-center gap-4 px-4 text-center">
          <div class="w-12 h-12 border-4 border-white/20 border-t-white rounded-full animate-spin"></div>
          <p class="text-slate-200 font-semibold" x-text="loadingText"></p>
        </div>
      </div>

      <!-- Connection Quality Indicator - Top right, compact -->
      <div class="fixed top-16 right-3 z-30 flex items-center gap-1.5 px-2.5 py-1 rounded-full bg-black/80 backdrop-blur border border-white/10">
        <span class="w-1.5 h-1.5 rounded-full" :class="connectionQuality === 'Excellent' ? 'bg-emerald-400' : connectionQuality === 'Good' ? 'bg-amber-400' : 'bg-rose-400'"></span>
        <span class="text-xs font-mono text-white" x-text="connectionQuality"></span>
      </div>

      <!-- DRS Pause / Zoom Overlay (only shown when Director pauses or zooms Replay) -->
      <div x-show="graphics.replayMode && (graphics.replayPaused || Number(graphics.replayZoom || 1) > 1)" class="fixed top-16 left-1/2 -translate-x-1/2 z-30 flex items-center gap-1.5">
        <span x-show="graphics.replayPaused" class="px-2.5 py-1 rounded-full bg-amber-500 text-slate-950 font-black text-[11px] shadow-lg">⏸ DRS PAUSED</span>
        <span x-show="Number(graphics.replayZoom || 1) > 1" class="px-2.5 py-1 rounded-full bg-slate-900/90 border border-white/20 text-white font-mono text-[11px] shadow-lg" x-text="Number(graphics.replayZoom).toFixed(1) + 'x ZOOM'"></span>
      </div>

      <!-- Broadcast Brand Bug (CricApp.in Logo) + Sponsor Logo (Top Left below header) -->
      <div class="fixed top-16 left-3 z-30 flex items-center gap-2 flex-wrap">
        <div class="flex items-center gap-1.5 px-2 py-1 rounded-xl bg-black/65 backdrop-blur-md border border-white/15 shadow-lg">
          <x-application-logo class="w-5 h-5 shrink-0" />
          <span class="font-black text-[11px] tracking-tight text-white">Cric<span class="text-amber-400">App</span><span class="text-indigo-400 text-[9px]">.in</span></span>
        </div>
        <div x-show="graphics.sponsorLogo && graphics.sponsorLogo.visible && graphics.sponsorLogo.url" class="flex items-center gap-1.5 bg-black/75 backdrop-blur-md rounded-xl px-2 py-1 border border-white/15 shadow-lg">
          <span class="text-[9px] uppercase font-bold text-slate-300 hidden sm:inline">Sponsor</span>
          <img :src="graphics.sponsorLogo?.url" alt="Sponsor" class="h-6 sm:h-8 w-auto max-w-[130px] object-contain rounded">
        </div>
      </div>

      <!-- TV Broadcast Popup Overlays (Full Scorecard / Squads / Remaining Batters / Bowlers / Match Info) -->
      <div x-show="graphics.overlayPanel" x-transition
           class="fixed inset-x-2 sm:inset-x-4 top-16 bottom-[220px] sm:bottom-36 z-40 flex items-center justify-center pointer-events-none">
        <div class="w-full max-w-3xl max-h-full overflow-y-auto rounded-2xl bg-slate-950/95 backdrop-blur-md border border-white/20 shadow-2xl p-3 sm:p-4 pointer-events-auto text-xs text-slate-100"
             style="background: rgba(2, 6, 23, 0.94);">
          <!-- Overlay Header -->
          <div class="flex items-center justify-between gap-2 pb-2 mb-3 border-b border-white/15">
            <div>
              <p class="text-[10px] font-black uppercase tracking-wider text-amber-400"
                 x-text="graphics.overlayPanel === 'full_scorecard' ? '📊 FULL SCORECARD' : (graphics.overlayPanel === 'squad' ? '📋 PLAYING SQUADS' : (graphics.overlayPanel === 'remaining_batters' ? '🏃 REMAINING BATTERS' : (graphics.overlayPanel === 'bowlers' ? '🎳 BOWLERS & BALLS' : (graphics.overlayPanel === 'wagon_wheel' ? '🎯 WAGON-WHEEL ANALYTICS' : '🏏 MATCH SUMMARY'))))"></p>
              <h3 class="font-black text-sm sm:text-base text-white" x-text="scoreboard.team1.name + ' vs ' + scoreboard.team2.name"></h3>
            </div>
            <div class="text-right font-mono">
              <div class="text-emerald-400 font-black" x-text="scoreboard.team1.name + ' ' + scoreboard.team1.runs + '/' + scoreboard.team1.wickets + ' (' + scoreboard.team1.overs + ')'"></div>
              <div class="text-rose-400 font-black" x-text="scoreboard.team2.name + ' ' + scoreboard.team2.runs + '/' + scoreboard.team2.wickets + ' (' + scoreboard.team2.overs + ')'"></div>
            </div>
          </div>

          <!-- 1. FULL SCORECARD -->
          <div x-show="graphics.overlayPanel === 'full_scorecard'" class="space-y-3">
            <div>
              <p class="text-[11px] font-black text-emerald-400 mb-1" x-text="(Number(scoreboard.activeInning || 1) === 2 ? scoreboard.team2.name : scoreboard.team1.name) + ' Batting'"></p>
              <div class="overflow-x-auto">
                <table class="w-full text-left border-collapse">
                  <thead>
                    <tr class="text-[10px] text-slate-400 border-b border-white/10">
                      <th class="py-1 pr-2">Batter</th>
                      <th class="py-1 px-1.5 text-right">R</th>
                      <th class="py-1 px-1.5 text-right">B</th>
                      <th class="py-1 px-1.5 text-right">4s</th>
                      <th class="py-1 px-1.5 text-right">6s</th>
                      <th class="py-1 px-1.5 text-right">SR</th>
                      <th class="py-1 pl-2 text-right">Status</th>
                    </tr>
                  </thead>
                  <tbody>
                    <template x-for="p in getActiveBattingSquad()" :key="'sc-bat-' + (p.id || p.player_name)">
                      <tr class="border-b border-white/5" :class="(scoreboard.striker?.player_name === p.player_name) ? 'bg-emerald-500/15 font-bold' : ''">
                        <td class="py-1 pr-2 text-white" x-text="p.player_name + (scoreboard.striker?.player_name === p.player_name ? '*' : '')"></td>
                        <td class="py-1 px-1.5 text-right font-mono text-emerald-300 font-bold" x-text="p.runs_scored ?? 0"></td>
                        <td class="py-1 px-1.5 text-right font-mono text-slate-300" x-text="p.balls_faced ?? 0"></td>
                        <td class="py-1 px-1.5 text-right font-mono text-slate-300" x-text="p.fours ?? 0"></td>
                        <td class="py-1 px-1.5 text-right font-mono text-slate-300" x-text="p.sixes ?? 0"></td>
                        <td class="py-1 px-1.5 text-right font-mono text-slate-400" x-text="calcStrikeRate(p.runs_scored, p.balls_faced)"></td>
                        <td class="py-1 pl-2 text-right text-[10px] text-slate-400" x-text="p.dismissal || 'not out'"></td>
                      </tr>
                    </template>
                  </tbody>
                </table>
              </div>
            </div>
            <div>
              <p class="text-[11px] font-black text-rose-400 mb-1">Bowling</p>
              <table class="w-full text-left border-collapse">
                <thead>
                  <tr class="text-[10px] text-slate-400 border-b border-white/10">
                    <th class="py-1 pr-2">Bowler</th>
                    <th class="py-1 px-1.5 text-right">O</th>
                    <th class="py-1 px-1.5 text-right">M</th>
                    <th class="py-1 px-1.5 text-right">R</th>
                    <th class="py-1 px-1.5 text-right">W</th>
                    <th class="py-1 pl-2 text-right">Econ</th>
                  </tr>
                </thead>
                <tbody>
                  <template x-for="b in getBowlersList()" :key="'sc-bowl-' + (b.id || b.player_name)">
                    <tr class="border-b border-white/5" :class="(scoreboard.bowler?.player_name === b.player_name) ? 'bg-rose-500/15 font-bold' : ''">
                      <td class="py-1 pr-2 text-white" x-text="b.player_name + (scoreboard.bowler?.player_name === b.player_name ? ' •' : '')"></td>
                      <td class="py-1 px-1.5 text-right font-mono" x-text="b.overs_bowled || '0.0'"></td>
                      <td class="py-1 px-1.5 text-right font-mono text-slate-400" x-text="b.maidens ?? 0"></td>
                      <td class="py-1 px-1.5 text-right font-mono" x-text="b.runs_conceded ?? 0"></td>
                      <td class="py-1 px-1.5 text-right font-mono text-rose-400 font-black" x-text="b.wickets_taken ?? 0"></td>
                      <td class="py-1 pl-2 text-right font-mono text-slate-400" x-text="calcEconomy(b.runs_conceded, b.overs_bowled)"></td>
                    </tr>
                  </template>
                </tbody>
              </table>
            </div>
          </div>

          <!-- 2. PLAYING SQUADS -->
          <div x-show="graphics.overlayPanel === 'squad'" class="grid grid-cols-1 sm:grid-cols-2 gap-3">
            <div class="rounded-xl bg-slate-900/90 p-2.5 border border-emerald-500/20">
              <p class="font-black text-emerald-400 mb-1.5" x-text="scoreboard.team1.name + ' Squad'"></p>
              <div class="space-y-1">
                <template x-for="p in getSquadByTeam(1)" :key="'sq1-' + (p.id || p.player_name)">
                  <div class="flex items-center justify-between py-0.5 border-b border-white/5 text-[11px]">
                    <span class="text-white font-semibold" x-text="p.player_name"></span>
                    <span class="text-slate-400 font-mono" x-text="(p.runs_scored ? p.runs_scored + '(' + p.balls_faced + ')' : '') + (p.wickets_taken ? ' ' + p.wickets_taken + 'w' : '') || (p.player_role || 'Player')"></span>
                  </div>
                </template>
              </div>
            </div>
            <div class="rounded-xl bg-slate-900/90 p-2.5 border border-rose-500/20">
              <p class="font-black text-rose-400 mb-1.5" x-text="scoreboard.team2.name + ' Squad'"></p>
              <div class="space-y-1">
                <template x-for="p in getSquadByTeam(2)" :key="'sq2-' + (p.id || p.player_name)">
                  <div class="flex items-center justify-between py-0.5 border-b border-white/5 text-[11px]">
                    <span class="text-white font-semibold" x-text="p.player_name"></span>
                    <span class="text-slate-400 font-mono" x-text="(p.runs_scored ? p.runs_scored + '(' + p.balls_faced + ')' : '') + (p.wickets_taken ? ' ' + p.wickets_taken + 'w' : '') || (p.player_role || 'Player')"></span>
                  </div>
                </template>
              </div>
            </div>
          </div>

          <!-- 3. REMAINING BATTERS -->
          <div x-show="graphics.overlayPanel === 'remaining_batters'" class="space-y-2.5">
            <div class="grid grid-cols-2 gap-2" x-show="scoreboard.striker?.player_name || scoreboard.nonStriker?.player_name">
              <div class="rounded-xl bg-emerald-500/15 border border-emerald-400/30 p-2">
                <p class="text-[10px] text-emerald-400 font-black">ON CREASE (STRIKER*)</p>
                <p class="font-black text-white text-sm" x-text="scoreboard.striker?.player_name || '—'"></p>
                <p class="font-mono text-emerald-300" x-text="(scoreboard.striker?.runs_scored ?? 0) + ' (' + (scoreboard.striker?.balls_faced ?? 0) + ')'"></p>
              </div>
              <div class="rounded-xl bg-slate-800/90 border border-white/10 p-2">
                <p class="text-[10px] text-slate-400 font-black">NON-STRIKER</p>
                <p class="font-black text-white text-sm" x-text="scoreboard.nonStriker?.player_name || '—'"></p>
                <p class="font-mono text-slate-300" x-text="(scoreboard.nonStriker?.runs_scored ?? 0) + ' (' + (scoreboard.nonStriker?.balls_faced ?? 0) + ')'"></p>
              </div>
            </div>
            <div>
              <p class="text-[11px] font-black text-amber-300 mb-1.5">Yet To Bat / Remaining Batters</p>
              <div class="grid grid-cols-2 sm:grid-cols-3 gap-1.5">
                <template x-for="p in getRemainingBatters()" :key="'rb-' + (p.id || p.player_name)">
                  <div class="px-2.5 py-1.5 rounded-lg bg-slate-900 border border-white/10 flex items-center justify-between">
                    <span class="font-bold text-white truncate" x-text="p.player_name"></span>
                    <span class="text-[10px] text-slate-400 ml-1" x-text="p.player_role || 'Bat'"></span>
                  </div>
                </template>
              </div>
            </div>
          </div>

          <!-- 4. BOWLERS & BALL-BY-BALL -->
          <div x-show="graphics.overlayPanel === 'bowlers'" class="space-y-3">
            <div class="rounded-xl bg-slate-900 p-2.5 border border-white/10">
              <p class="text-[11px] font-black text-amber-400 mb-1.5" x-text="'THIS OVER (' + calculateThisOverRuns() + ' runs)'"></p>
              <div class="flex items-center gap-1.5 flex-wrap">
                <template x-for="(ball, idx) in (scoreboard.thisOver || [])" :key="'ovb-' + idx">
                  <span class="min-w-[28px] h-7 px-2 rounded-full inline-flex items-center justify-center text-xs font-black"
                        :class="ballChipClass(ball)" x-text="formatBallLabel(ball)"></span>
                </template>
                <span x-show="!scoreboard.thisOver || scoreboard.thisOver.length === 0" class="text-slate-400">Waiting next delivery...</span>
              </div>
            </div>
            <div x-show="scoreboard.recentBalls && scoreboard.recentBalls.length > 0" class="rounded-xl bg-slate-900 p-2.5 border border-white/10">
              <p class="text-[11px] font-black text-slate-300 mb-1.5">Recent Balls Log</p>
              <div class="flex items-center gap-1.5 flex-wrap">
                <template x-for="(rb, rIdx) in (scoreboard.recentBalls || []).slice(0, 12)" :key="'rb2-' + rIdx">
                  <span class="px-2 py-0.5 rounded-lg bg-slate-800 border border-white/10 text-[10px] font-mono">
                    <span class="text-slate-400" x-text="rb.ball + ': '"></span>
                    <strong class="text-white" x-text="rb.badge"></strong>
                  </span>
                </template>
              </div>
            </div>
            <table class="w-full text-left border-collapse">
              <thead>
                <tr class="text-[10px] text-slate-400 border-b border-white/10">
                  <th class="py-1">Bowler</th>
                  <th class="py-1 text-right">O</th>
                  <th class="py-1 text-right">R</th>
                  <th class="py-1 text-right">W</th>
                  <th class="py-1 text-right">Econ</th>
                </tr>
              </thead>
              <tbody>
                <template x-for="b in getBowlersList()" :key="'blw-' + (b.id || b.player_name)">
                  <tr class="border-b border-white/5">
                    <td class="py-1 font-bold text-white" x-text="b.player_name + (scoreboard.bowler?.player_name === b.player_name ? ' *' : '')"></td>
                    <td class="py-1 text-right font-mono" x-text="b.overs_bowled || '0.0'"></td>
                    <td class="py-1 text-right font-mono" x-text="b.runs_conceded ?? 0"></td>
                    <td class="py-1 text-right font-mono text-rose-400 font-black" x-text="b.wickets_taken ?? 0"></td>
                    <td class="py-1 text-right font-mono text-slate-400" x-text="calcEconomy(b.runs_conceded, b.overs_bowled)"></td>
                  </tr>
                </template>
              </tbody>
            </table>
          </div>

          <!-- 5. MATCH INFO -->
          <div x-show="graphics.overlayPanel === 'match_info'" class="space-y-3 text-center py-2">
            <p class="text-xs text-slate-400" x-text="'📍 ' + (scoreboard.venue || venue)"></p>
            <div class="grid grid-cols-2 gap-3">
              <div class="rounded-xl bg-slate-900 p-3 border border-emerald-500/20">
                <p class="font-bold text-slate-300" x-text="scoreboard.team1.name"></p>
                <p class="font-black text-2xl text-emerald-400 font-mono" x-text="scoreboard.team1.runs + '/' + scoreboard.team1.wickets"></p>
                <p class="text-slate-400" x-text="scoreboard.team1.overs + ' / ' + (scoreboard.totalOvers || 20) + ' overs'"></p>
              </div>
              <div class="rounded-xl bg-slate-900 p-3 border border-rose-500/20">
                <p class="font-bold text-slate-300" x-text="scoreboard.team2.name"></p>
                <p class="font-black text-2xl text-rose-400 font-mono" x-text="scoreboard.team2.runs + '/' + scoreboard.team2.wickets"></p>
                <p class="text-slate-400" x-text="scoreboard.team2.overs + ' / ' + (scoreboard.totalOvers || 20) + ' overs'"></p>
              </div>
            </div>
            <div class="flex items-center justify-center gap-3 flex-wrap">
              <span class="px-3 py-1 rounded-full bg-slate-800 font-bold text-emerald-400" x-text="'CRR: ' + calculateCRR()"></span>
              <span x-show="Number(scoreboard.activeInning || 1) === 2 && Number(scoreboard.target || 0) > 0"
                    class="px-3 py-1 rounded-full bg-amber-500/20 border border-amber-400/30 font-black text-amber-300"
                    x-text="'TARGET ' + scoreboard.target + ' • ' + formatChaseText() + ' • RRR ' + calculateNeededRRR()"></span>
            </div>
          </div>

          <!-- 6. WAGON WHEEL OVERLAY -->
          <div x-show="graphics.overlayPanel === 'wagon_wheel'" class="flex flex-col sm:flex-row items-center justify-center gap-4 py-2">
            <svg viewBox="0 0 320 320" class="w-48 h-48 sm:w-56 sm:h-56 shrink-0">
              <circle cx="160" cy="160" r="154" fill="#064e3b" stroke="#10b981" stroke-width="2.5" />
              <circle cx="160" cy="160" r="144" fill="#047857" />
              <circle cx="160" cy="160" r="74" fill="none" stroke="rgba(255,255,255,0.28)" stroke-width="1.2" stroke-dasharray="4 4" />
              <rect x="150" y="130" width="20" height="60" rx="4" fill="#fde68a" />
              <template x-for="(ws, wi) in (scoreboard.wagonWheel || []).slice(0, 80)" :key="'lv-ww-' + (ws.id || wi)">
                <g>
                  <line x1="160" y1="142" :x2="wagonPoint(ws).x" :y2="wagonPoint(ws).y" :stroke="wagonColor(ws)" :stroke-width="Number(ws.runs || 0) >= 4 ? 3 : 2" stroke-linecap="round" />
                  <circle :cx="wagonPoint(ws).x" :cy="wagonPoint(ws).y" r="3.5" :fill="wagonColor(ws)" />
                </g>
              </template>
            </svg>
            <div class="text-xs space-y-2 max-w-xs">
              <p class="font-black text-emerald-400">Shot Distribution (<span x-text="(scoreboard.wagonWheel || []).length"></span> shots)</p>
              <div class="flex flex-wrap gap-2 text-[10px] font-bold">
                <span class="px-2 py-0.5 rounded bg-sky-500/20 text-sky-300">1 Run</span>
                <span class="px-2 py-0.5 rounded bg-emerald-500/20 text-emerald-300">2-3 Runs</span>
                <span class="px-2 py-0.5 rounded bg-amber-500/20 text-amber-300">4 Four</span>
                <span class="px-2 py-0.5 rounded bg-purple-500/20 text-purple-300">6 Six</span>
              </div>
              <template x-for="wz in wagonZonesSummary().slice(0, 5)" :key="'lwz-' + wz.label">
                <div class="flex items-center justify-between gap-4 border-b border-white/10 pb-1">
                  <span class="font-bold text-white" x-text="wz.label"></span>
                  <span class="font-mono text-amber-300" x-text="wz.runs + 'r (' + wz.balls + 'b)'"></span>
                </div>
              </template>
            </div>
          </div>
        </div>
      </div>
    </div>

    <!-- Broadcast TV Scorebug & Event Banner - Always visible above controls -->
    <div class="fixed bottom-[140px] sm:bottom-20 left-2 right-2 sm:left-4 sm:right-4 z-30 pointer-events-none" x-show="scoreboardVisible">
      <div class="max-w-3xl mx-auto space-y-2">
        <!-- Event Banner (4 / 6 / W / NB / FH / Drinks) -->
        <div x-show="graphics.eventBanner && graphics.eventBanner.visible" class="rounded-xl px-4 py-2 bg-gradient-to-r from-rose-600 via-amber-500 to-emerald-500 shadow-xl animate-slide-down">
          <p class="font-black text-sm sm:text-base text-center text-white drop-shadow" x-text="graphics.eventBanner?.text"></p>
        </div>

        <!-- Persistent Broadcast Scorebug -->
        <div class="rounded-2xl bg-slate-950/90 backdrop-blur-md border border-white/15 px-3 py-2 shadow-2xl">
          <div class="flex items-center justify-between gap-2 flex-wrap">
            <!-- Team 1 -->
            <div class="flex items-center gap-1.5 min-w-0">
              <span class="w-2 h-2 rounded-full shrink-0" :class="Number(scoreboard.activeInning || 1) === 1 ? 'bg-emerald-400 animate-pulse' : 'bg-slate-600'"></span>
              <span class="font-black text-xs sm:text-sm text-white truncate max-w-[95px] sm:max-w-[160px]" x-text="scoreboard.team1.name"></span>
              <span class="font-black text-sm sm:text-lg text-emerald-400" x-text="scoreboard.team1.runs + '/' + scoreboard.team1.wickets"></span>
              <span class="text-[11px] sm:text-xs text-slate-300" x-text="'(' + scoreboard.team1.overs + ')'"></span>
            </div>

            <!-- Inning, CRR & Target Pill -->
            <div class="flex items-center gap-1.5 shrink-0 flex-wrap justify-center">
              <span class="px-2 py-0.5 rounded-full text-[10px] font-black uppercase tracking-wider bg-red-600/90 text-white"
                    x-text="(Number(scoreboard.activeInning || 1) === 2 ? '2nd Inn' : '1st Inn') + ' • ' + (scoreboard.matchStatus || 'live')"></span>
              <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-slate-800 text-emerald-400"
                    x-text="'CRR ' + calculateCRR()"></span>
              <span x-show="Number(scoreboard.activeInning || 1) === 2 && Number(scoreboard.target || 0) > 0"
                    class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-amber-500/20 border border-amber-400/30 text-amber-300"
                    x-text="formatChaseText()"></span>
            </div>

            <!-- Team 2 -->
            <div class="flex items-center gap-1.5 min-w-0">
              <span class="w-2 h-2 rounded-full shrink-0" :class="Number(scoreboard.activeInning || 1) === 2 ? 'bg-rose-400 animate-pulse' : 'bg-slate-600'"></span>
              <span class="font-black text-xs sm:text-sm text-white truncate max-w-[95px] sm:max-w-[160px]" x-text="scoreboard.team2.name"></span>
              <span class="font-black text-sm sm:text-lg text-rose-400" x-text="scoreboard.team2.runs + '/' + scoreboard.team2.wickets"></span>
              <span class="text-[11px] sm:text-xs text-slate-300" x-text="'(' + scoreboard.team2.overs + ')'"></span>
            </div>
          </div>

          <!-- Full Live Scorecard Row (Batters, Bowler & Colored This Over Pills) -->
          <div class="mt-1.5 pt-1.5 border-t border-white/10 flex flex-wrap items-center justify-between gap-x-3 gap-y-1.5 text-[11px] text-slate-200">
            <!-- Batters & Bowler -->
            <div class="flex flex-wrap items-center gap-x-3 gap-y-1 min-w-0">
              <span class="inline-flex items-center gap-1">
                <span class="text-[10px] font-black text-emerald-400">BAT*</span>
                <span class="font-bold text-white truncate max-w-[90px] sm:max-w-[130px]" x-text="(scoreboard.striker && scoreboard.striker.player_name) ? scoreboard.striker.player_name : 'Batter 1'"></span>
                <span class="font-mono text-emerald-300 font-bold" x-text="(scoreboard.striker?.runs_scored ?? 0) + '(' + (scoreboard.striker?.balls_faced ?? 0) + ')'"></span>
              </span>
              <span x-show="scoreboard.nonStriker && scoreboard.nonStriker.player_name" class="hidden sm:inline-flex items-center gap-1 text-slate-300">
                <span class="font-semibold truncate max-w-[110px]" x-text="scoreboard.nonStriker?.player_name || ''"></span>
                <span class="font-mono text-slate-400" x-text="(scoreboard.nonStriker?.runs_scored ?? 0) + '(' + (scoreboard.nonStriker?.balls_faced ?? 0) + ')'"></span>
              </span>
              <span class="inline-flex items-center gap-1">
                <span class="text-[10px] font-black text-rose-400">BOWL</span>
                <span class="font-bold text-white truncate max-w-[90px] sm:max-w-[130px]" x-text="(scoreboard.bowler && scoreboard.bowler.player_name) ? scoreboard.bowler.player_name : 'Bowler'"></span>
                <span class="font-mono text-rose-300 font-bold" x-text="(scoreboard.bowler?.overs_bowled ?? '0.0') + '-' + (scoreboard.bowler?.runs_conceded ?? 0) + '-' + (scoreboard.bowler?.wickets_taken ?? 0)"></span>
              </span>
            </div>

            <!-- This Over Ball-by-Ball Pills + Total Over Runs -->
            <div class="flex items-center gap-1 flex-wrap">
              <span class="text-[10px] font-bold text-slate-300 uppercase mr-0.5"
                    x-text="'OVER (' + calculateThisOverRuns() + 'r):'"></span>
              <template x-if="!scoreboard.thisOver || scoreboard.thisOver.length === 0">
                <span class="px-2 py-0.5 rounded-full text-[10px] font-mono bg-slate-800 text-slate-400">Waiting ball</span>
              </template>
              <template x-for="(ball, bIdx) in (scoreboard.thisOver || []).slice(-8)" :key="'lv-ball-' + bIdx">
                <span class="min-w-[24px] h-6 px-1.5 rounded-full inline-flex items-center justify-center text-[11px] font-black shadow-sm"
                      :class="ballChipClass(ball)"
                      x-text="formatBallLabel(ball)"></span>
              </template>
            </div>
          </div>
        </div>
      </div>
    </div>

    <!-- Bottom Controls (Mobile only) -->
    <footer class="fixed bottom-0 left-0 right-0 z-40 bg-black/95 backdrop-blur border-t border-white/10 px-3 pb-safe-bottom safe-area-inset-bottom sm:hidden">
      <div class="max-w-xl mx-auto space-y-2 pb-2">
        <button @click="toggleMute" class="w-full py-3 rounded-xl font-medium transition flex items-center justify-center gap-2 min-h-[48px]"
                :class="isMuted ? 'bg-rose-600 hover:bg-rose-500' : 'bg-emerald-600 hover:bg-emerald-500'">
          <svg class="w-5 h-5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" 
                  :d="isMuted ? 'M5.586 15H4a1 1 0 01-1-1v-4a1 1 0 011-1h15a1 1 0 011 1v4a1 1 0 01-1 1h-1.586l4.707 4.707a1 1 0 01-1.414 1.414l-3.293-3.293a1 1 0 00-1.414 0L7 16.414V17a1 1 0 01-1 1h-1a1 1 0 01-1-1v-2.586l-3.293 3.293a1 1 0 01-1.414-1.414L4.172 13H3a1 1 0 01-1-1v-4a1 1 0 011-1h1.586l3.293-3.293a1 1 0 011.414 0l3.293 3.293a1 1 0 001.414 0l3.293 3.293' : 'M19 11a7 7 0 01-7 7m0 0a7 7 0 01-7-7m7 7v4m0 0H8m4 0h4m-4-8a3 3 0 01-3-3V5a3 3 0 116 0v6m0 0H8'"></path>
          </svg>
          <span x-text="isMuted ? 'Unmute' : 'Mute'"></span>
        </button>

        <button @click="toggleFullscreen" class="w-full py-3 rounded-xl bg-white/10 hover:bg-white/20 text-white font-medium flex items-center justify-center gap-2 min-h-[48px]">
          <svg class="w-5 h-5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 8V4m0 0h4M4 4l5 5m11-1V4m0 0h-4m4 0l-5 5M4 16v4m0 0h4m-4 0l5-5m11 5l-5-5m5 5v-4m0 4h-4" />
          </svg>
          <span>Fullscreen</span>
        </button>
      </div>
    </footer>
  </main>

  <!-- Desktop Controls (Hover Overlay) - Hidden on mobile -->
  <div class="fixed bottom-0 left-0 right-0 z-20 h-20 bg-gradient-to-t from-black/80 to-transparent hidden sm:block pointer-events-none">
    <div class="max-w-4xl mx-auto h-full flex items-end justify-center gap-4 pb-8 pointer-events-auto">
      <button @click="toggleMute" class="px-4 py-2 rounded-xl font-medium transition flex items-center gap-2 min-h-[40px]"
              :class="isMuted ? 'bg-rose-600 hover:bg-rose-500' : 'bg-emerald-600 hover:bg-emerald-500'">
        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
          <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" 
                :d="isMuted ? 'M5.586 15H4a1 1 0 01-1-1v-4a1 1 0 011-1h15a1 1 0 011 1v4a1 1 0 01-1 1h-1.586l4.707 4.707a1 1 0 01-1.414 1.414l-3.293-3.293a1 1 0 00-1.414 0L7 16.414V17a1 1 0 01-1 1h-1a1 1 0 01-1-1v-2.586l-3.293 3.293a1 1 0 01-1.414-1.414L4.172 13H3a1 1 0 01-1-1v-4a1 1 0 011-1h1.586l3.293-3.293a1 1 0 011.414 0l3.293 3.293a1 1 0 001.414 0l3.293 3.293' : 'M19 11a7 7 0 01-7 7m0 0a7 7 0 01-7-7m7 7v4m0 0H8m4 0h4m-4-8a3 3 0 01-3-3V5a3 3 0 116 0v6m0 0H8'"></path>
        </svg>
        <span x-text="isMuted ? 'Unmute' : 'Mute'"></span>
      </button>
      <button @click="toggleFullscreen" class="px-4 py-2 rounded-xl bg-white/10 hover:bg-white/20 text-white font-medium flex items-center gap-2 min-h-[40px]">
        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
          <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 8V4m0 0h4M4 4l5 5m11-1V4m0 0h-4m4 0l-5 5M4 16v4m0 0h4m-4 0l5-5m11 5l-5-5m5 5v-4m0 4h-4" />
        </svg>
        <span>Fullscreen</span>
      </button>
    </div>
  </div>

  <!-- Toast Notifications - Above footer on mobile -->
  <div class="fixed bottom-24 left-3 right-3 z-50 flex flex-col gap-1.5 items-center sm:items-end sm:right-6 sm:left-auto" x-show="toastMsg" x-transition>
    <div class="px-3 py-2.5 rounded-xl bg-slate-900/95 backdrop-blur border border-white/10 text-white text-sm max-w-md animate-slide-up text-center sm:text-left">
      <span x-text="toastMsg"></span>
    </div>
  </div>
</div>

<script>
function publicLiveViewer() {
  return {
    // State
    roomId: null,
    matchTitle: 'Live Cricket Match',
    venue: 'Stadium',
    viewerCount: 0,
    isConnected: false,
    isLoading: true,
    loadingText: 'Connecting to live stream...',
    isMuted: true,
    scoreboardVisible: true,
    connectionQuality: 'Connecting...',
    
    // Scoreboard
    scoreboard: {
      team1: { name: 'Team A', runs: 0, wickets: 0, overs: '0.0' },
      team2: { name: 'Team B', runs: 0, wickets: 0, overs: '0.0' },
      striker: null,
      nonStriker: null,
      bowler: null,
      thisOver: [],
      recentBalls: [],
      wagonWheel: [],
      squad: [],
      totalOvers: 20,
      target: 0,
      activeInning: 1,
      matchStatus: 'live'
    },

    // Graphics
    graphics: {
      eventBanner: { type: '', text: '', visible: false },
      sponsorLogo: { url: '', visible: false },
      overlayPanel: '',
      externalStream: { url: '', embedUrl: '', platform: '', active: false },
      rtmpLive: { active: false, platforms: [], youtubeWatchUrl: '', facebookWatchUrl: '' },
      replayMode: false,
      replayDualMode: false,
      replaySpeed: 1.0,
      replayPaused: false,
      replayZoom: 1.0,
      replayCameraLabel: ''
    },

    // Refs
    liveVideo: null,
    replayVideo: null,
    commentaryAudio: null,
    cameraStream: null,
    directorReplayStream: null,
    hasReplayVideoReady: false,
    hasLocalReplayReady: false,
    localLiveBuffer: [],
    localReplayBitmaps: [],
    localReplayIdx: 0,
    localReplayTick: 0,
    localBufferTimer: null,
    localReplayPlayTimer: null,
    webrtcClient: null,
    qualityCheckInterval: null,
    reconnectAttempts: 0,
    maxReconnectAttempts: 10,

    // Toast
    toastMsg: '',
    toastTimer: null,

    async init() {
      if (this._initialized) return;
      this._initialized = true;
      this.liveVideo = this.$refs.liveVideo;
      this.replayVideo = this.$refs.replayVideo;
      this.commentaryAudio = this.$refs.commentaryAudio;
      this.setupReplayVideoEvents();
      this.startLocalReplayCapture();
      this.expectedUiVersion = this.$el.dataset.uiVersion || '20261228_2';
      this.roomId = this.$el.dataset.roomId || new URLSearchParams(window.location.search).get('room');
      if (!this.roomId) {
        this.showToast('No room specified');
        return;
      }

      this.webrtcClient = new CricWebRTCClient({
        signalingUrl: window.CRIC_SIGNALING_URL || 'http://localhost:3001',
        roomId: this.roomId,
        role: 'viewer',
        onCamerasUpdate: (cameras, activeId) => {
          const anyLive = cameras.some(c => c.isBroadcasting);
          if (!anyLive) {
            this.isLoading = true;
            this.loadingText = 'Waiting for cameraman to press Start Broadcast...';
            if (this.liveVideo && this.liveVideo.srcObject) {
              this.liveVideo.srcObject = null;
            }
          }
        },
        onActiveCameraChange: (data) => {
          this.handleCameraSwitch(data.activeCameraId);
        },
        onRemoteTrack: (cameraId, stream) => {
          this.cameraStream = stream;
          if (this.liveVideo) {
            this.liveVideo.muted = this.isMuted;
            this.liveVideo.playsInline = true;
            if (this.liveVideo.srcObject !== stream) {
              this.liveVideo.srcObject = stream;
            }
            const hasVideo = stream.getVideoTracks().some(t => t.readyState === 'live');
            if (hasVideo) {
              this.liveVideo.play().then(() => {
                this.isLoading = false;
                this.connectionQuality = 'Excellent';
              }).catch(() => {
                this.isMuted = true;
                this.liveVideo.muted = true;
                this.liveVideo.play().then(() => {
                  this.isLoading = false;
                  this.connectionQuality = 'Excellent';
                }).catch(() => {});
              });
            }
          }
        },
        onDirectorStream: (dirId, stream) => {
          const audioTracks = stream.getAudioTracks().filter(t => t.readyState === 'live');
          if (this.commentaryAudio && audioTracks.length > 0 && (this.graphics.replayMode || !this.cameraStream)) {
            this.commentaryAudio.muted = this.isMuted;
            this.commentaryAudio.srcObject = new MediaStream(audioTracks);
            this.commentaryAudio.play().catch(() => {});
          }
          const videoTracks = stream.getVideoTracks().filter(t => t.readyState === 'live');
          if (videoTracks.length > 0) {
            if (this.graphics.replayMode) {
              this.directorReplayStream = new MediaStream(videoTracks);
              if (this.replayVideo) {
                this.hasReplayVideoReady = false;
                this.replayVideo.muted = true;
                this.replayVideo.playsInline = true;
                this.replayVideo.srcObject = this.directorReplayStream;
                this.replayVideo.play().catch(() => {});
              }
            } else if (!this.cameraStream || !this.cameraStream.getVideoTracks().some(t => t.readyState === 'live')) {
              // Relay fallback stream from Director when direct Camera->Viewer P2P is blocked by NAT
              const relayMedia = new MediaStream(stream.getTracks());
              if (this.liveVideo) {
                this.liveVideo.muted = this.isMuted;
                this.liveVideo.playsInline = true;
                if (this.liveVideo.srcObject !== relayMedia) {
                  this.liveVideo.srcObject = relayMedia;
                }
                this.liveVideo.play().then(() => {
                  this.isLoading = false;
                  this.connectionQuality = 'Excellent';
                }).catch(() => {
                  this.isMuted = true;
                  this.liveVideo.muted = true;
                  this.liveVideo.play().then(() => {
                    this.isLoading = false;
                    this.connectionQuality = 'Excellent';
                  }).catch(() => {});
                });
              }
            }
          }
        },
        onDirectorStreamRemoved: () => {
          this.directorReplayStream = null;
          this.hasReplayVideoReady = false;
          if (this.replayVideo) {
            this.replayVideo.srcObject = null;
          }
          if (this.commentaryAudio) this.commentaryAudio.srcObject = null;
          if (this.cameraStream && this.liveVideo && this.liveVideo.srcObject !== this.cameraStream) {
            this.liveVideo.srcObject = this.cameraStream;
            this.liveVideo.play().catch(() => {});
          }
        },
        onRoomViewersUpdate: (count) => {
          this.viewerCount = count;
        },
        onUiVersion: (ver) => {
          if (ver && this.expectedUiVersion && ver !== this.expectedUiVersion && !window.__uiReloadScheduled) {
            const guardKey = `cric_ui_reloaded_${ver}`;
            try {
              if (sessionStorage.getItem(guardKey)) return;
              sessionStorage.setItem(guardKey, '1');
            } catch (e) {}
            window.__uiReloadScheduled = true;
            window.location.reload();
          }
        },
        onScoreboardUpdate: (data) => {
          this.scoreboard = { ...this.scoreboard, ...data };
          if (data?.team1?.name && data?.team2?.name) {
            this.matchTitle = `${data.team1.name} vs ${data.team2.name}`;
          }
          if (data?.venue) {
            this.venue = data.venue;
          }
        },
        onGraphicsUpdate: (data) => {
          const wasReplay = !!this.graphics.replayMode;
          this.graphics = { ...this.graphics, ...data };
          if (!wasReplay && this.graphics.replayMode) {
            if (this.directorReplayStream && this.replayVideo) {
              this.replayVideo.srcObject = this.directorReplayStream;
              this.replayVideo.play().catch(() => {});
              if (this.replayVideo.readyState >= 2 && this.replayVideo.videoWidth > 0) {
                this.hasReplayVideoReady = true;
              }
            }
            this.startLocalReplayFallback();
          } else if (wasReplay && !this.graphics.replayMode) {
            this.hasReplayVideoReady = false;
            this.stopLocalReplayFallback();
            if (this.replayVideo) {
              this.replayVideo.pause();
            }
          } else if (this.graphics.replayMode && this.hasLocalReplayReady && !this.hasReplayVideoReady) {
            this.drawLocalReplayFrame();
          }
        },
        onConnected: () => {
          this.isConnected = true;
          this.loadingText = 'Waiting for camera stream...';
          this.showToast('Connected to live stream');
          this.startQualityMonitoring();
        },
        onDisconnected: (reason) => {
          this.isConnected = false;
          this.isLoading = true;
          this.loadingText = 'Reconnecting...';
          if (reason === 'io server disconnect') {
            this.attemptReconnect();
          }
        },
        onError: (err) => {
          console.error('Viewer error:', err);
        }
      });

      try {
        await this.webrtcClient.connect();
      } catch (err) {
        this.showToast('Failed to connect: ' + (err?.message || 'Signaling server unreachable'));
        this.attemptReconnect();
      }

      if (this.liveVideo) {
        this.liveVideo.addEventListener('play', () => this.isLoading = false);
        this.liveVideo.addEventListener('playing', () => this.isLoading = false);
        this.liveVideo.addEventListener('loadeddata', () => this.isLoading = false);
        this.liveVideo.addEventListener('loadedmetadata', () => {
          if (this.liveVideo.videoWidth > 0) this.isLoading = false;
        });
        this.liveVideo.addEventListener('waiting', () => {
          if (!this.liveVideo.srcObject) this.isLoading = true;
        });
      }
    },

    async handleCameraSwitch(cameraId) {
      this.isLoading = true;
      this.loadingText = 'Switching camera...';
    },

    attemptReconnect() {
      if (this.reconnectAttempts >= this.maxReconnectAttempts) {
        this.loadingText = 'Unable to connect. Please refresh the page.';
        return;
      }

      this.reconnectAttempts++;
      const delay = Math.min(1000 * Math.pow(2, this.reconnectAttempts), 30000);
      this.loadingText = `Reconnecting in ${Math.ceil(delay/1000)}s...`;

      setTimeout(() => {
        if (this.webrtcClient) { this.webrtcClient.disconnect(); }
        this.init();
      }, delay);
    },

    startQualityMonitoring() {
      if (this.qualityCheckInterval) clearInterval(this.qualityCheckInterval);
      this.qualityCheckInterval = setInterval(() => this.checkConnectionQuality(), 2000);
    },

    async checkConnectionQuality() {
      if (!this.webrtcClient || !this.webrtcClient.isConnected) {
        this.connectionQuality = 'Disconnected';
        return;
      }

      if (this.liveVideo && this.liveVideo.srcObject && this.liveVideo.readyState >= 2 && !this.liveVideo.paused) {
        this.isLoading = false;
      }

      const statsMap = await this.webrtcClient.getPeerLatencyStats();
      const entries = Object.values(statsMap);
      const connected = entries.find(e => e.state === 'connected');
      if (connected) {
        const rtt = connected.rttMs;
        if (rtt === null || rtt < 120) this.connectionQuality = 'Excellent';
        else if (rtt < 300) this.connectionQuality = 'Good';
        else this.connectionQuality = 'Poor';
        if (connected.hasVideo) this.isLoading = false;
      } else if (entries.length > 0) {
        this.connectionQuality = 'Connecting...';
      } else {
        this.connectionQuality = 'Waiting...';
      }
    },

    toggleMute() {
      this.isMuted = !this.isMuted;
      if (this.liveVideo) {
        this.liveVideo.muted = this.isMuted;
        if (!this.isMuted) this.liveVideo.play().catch(() => {});
      }
      if (this.commentaryAudio) {
        this.commentaryAudio.muted = this.isMuted;
        if (!this.isMuted && this.commentaryAudio.srcObject) this.commentaryAudio.play().catch(() => {});
      }
    },

    toggleFullscreen() {
      const container = document.documentElement;
      if (!document.fullscreenElement) {
        container.requestFullscreen().catch(() => {});
      } else {
        document.exitFullscreen();
      }
    },

    setupReplayVideoEvents() {
      const rv = this.replayVideo;
      if (!rv) return;
      const markReady = () => {
        if (this.graphics.replayMode && rv.videoWidth > 0 && rv.readyState >= 2) {
          this.hasReplayVideoReady = true;
        }
      };
      rv.addEventListener('loadeddata', markReady);
      rv.addEventListener('playing', markReady);
      rv.addEventListener('resize', markReady);
      rv.addEventListener('emptied', () => { this.hasReplayVideoReady = false; });
    },

    startLocalReplayCapture() {
      if (this.localBufferTimer) clearInterval(this.localBufferTimer);
      const off = document.createElement('canvas');
      off.width = 480;
      off.height = 270;
      const ctx = off.getContext('2d');
      let busy = false;
      this.localBufferTimer = setInterval(() => {
        if (busy || !ctx || this.graphics.replayMode) return;
        const lv = this.liveVideo;
        if (!lv || lv.readyState < 2 || lv.videoWidth <= 0) return;
        busy = true;
        try {
          ctx.drawImage(lv, 0, 0, off.width, off.height);
          off.toBlob(blob => {
            if (blob) {
              this.localLiveBuffer.push(blob);
              if (this.localLiveBuffer.length > 160) this.localLiveBuffer.shift();
            }
            busy = false;
          }, 'image/jpeg', 0.65);
        } catch (e) {
          busy = false;
        }
      }, 125);
    },

    drawLocalReplayFrame() {
      const canvas = this.$refs.localReplayCanvas;
      if (!canvas) return;
      const ctx = canvas.getContext('2d');
      if (!ctx) return;
      const frame = this.localReplayBitmaps[this.localReplayIdx];
      if (!frame) return;
      const zoom = Math.max(1, Math.min(4, Number(this.graphics.replayZoom || 1)));
      const sw = frame.width / zoom;
      const sh = frame.height / zoom;
      const sx = (frame.width - sw) / 2;
      const sy = (frame.height - sh) / 2;
      ctx.fillStyle = '#000';
      ctx.fillRect(0, 0, canvas.width, canvas.height);
      ctx.drawImage(frame, sx, sy, sw, sh, 0, 0, canvas.width, canvas.height);
    },

    async startLocalReplayFallback() {
      if (this.localReplayPlayTimer) clearInterval(this.localReplayPlayTimer);
      if (this.localLiveBuffer.length === 0) return;
      const snapshots = [...this.localLiveBuffer];
      this.localReplayBitmaps.forEach(b => { try { b.close?.(); } catch (e) {} });
      this.localReplayBitmaps = await Promise.all(snapshots.map(b => createImageBitmap(b)));
      this.localReplayIdx = 0;
      this.localReplayTick = 0;
      if (!this.graphics.replayMode) {
        this.localReplayBitmaps.forEach(b => { try { b.close?.(); } catch (e) {} });
        this.localReplayBitmaps = [];
        return;
      }
      this.hasLocalReplayReady = this.localReplayBitmaps.length > 0;
      this.$nextTick(() => this.drawLocalReplayFrame());
      this.localReplayPlayTimer = setInterval(() => {
        if (!this.graphics.replayMode || this.hasReplayVideoReady || this.localReplayBitmaps.length === 0) return;
        const speed = Math.max(0.1, Number(this.graphics.replaySpeed) || 0.5);
        const ticksPerFrame = speed <= 0.15 ? 12 : Math.max(1, Math.round(2.5 / speed));
        this.localReplayTick++;
        if (!this.graphics.replayPaused && (this.localReplayTick % ticksPerFrame === 0)) {
          this.localReplayIdx = (this.localReplayIdx + 1) % this.localReplayBitmaps.length;
        }
        this.drawLocalReplayFrame();
      }, 50);
    },

    stopLocalReplayFallback() {
      if (this.localReplayPlayTimer) {
        clearInterval(this.localReplayPlayTimer);
        this.localReplayPlayTimer = null;
      }
      this.hasLocalReplayReady = false;
      this.localReplayBitmaps.forEach(b => { try { b.close?.(); } catch (e) {} });
      this.localReplayBitmaps = [];
    },

    formatBallLabel(ball) {
      if (ball === null || ball === undefined) return '';
      if (typeof ball === 'string' || typeof ball === 'number') return String(ball);
      if (ball.label) return String(ball.label);
      if (ball.wicket) return 'W';
      if (ball.wide) return 'Wd';
      if (ball.noBall) return 'NB';
      return String(ball.runs ?? 0);
    },

    ballRunsValue(ball) {
      if (ball && typeof ball === 'object' && ball.runs !== undefined) return Number(ball.runs) || 0;
      const lbl = this.formatBallLabel(ball).trim().toUpperCase();
      if (!lbl || lbl === '•' || lbl === 'W') return 0;
      if (lbl === 'WD' || lbl === 'NB') return 1;
      const numMatch = lbl.match(/(\d+)/);
      return numMatch ? (parseInt(numMatch[1], 10) || 0) : 0;
    },

    calculateThisOverRuns() {
      const arr = Array.isArray(this.scoreboard?.thisOver) ? this.scoreboard.thisOver.slice(-8) : [];
      return arr.reduce((sum, b) => sum + this.ballRunsValue(b), 0);
    },

    ballChipClass(ball) {
      const lbl = this.formatBallLabel(ball).toUpperCase();
      if (lbl === '6' || lbl.includes('6')) return 'bg-amber-500 text-slate-950';
      if (lbl === '4' || lbl.includes('4')) return 'bg-emerald-500 text-slate-950';
      if (lbl === 'W' || lbl.startsWith('W ')) return 'bg-rose-600 text-white';
      if (lbl.includes('WD') || lbl.includes('NB')) return 'bg-orange-500 text-white';
      if (lbl === '0' || lbl === '•') return 'bg-slate-800 text-slate-400 border border-white/10';
      return 'bg-slate-700 text-white';
    },

    formatChaseText() {
      const target = Number(this.scoreboard.target || 0);
      if (target <= 0) return '';
      const r2 = Number(this.scoreboard.team2?.runs || 0);
      const need = Math.max(0, target - r2);
      const totalOvers = Number(this.scoreboard.totalOvers || 0);
      if (totalOvers > 0) {
        const parts = String(this.scoreboard.team2?.overs || '0.0').split('.');
        const bowledBalls = (parseInt(parts[0] || '0', 10) || 0) * 6 + (parseInt(parts[1] || '0', 10) || 0);
        const remBalls = Math.max(0, (totalOvers * 6) - bowledBalls);
        return `NEED ${need} (${remBalls}b)`;
      }
      return `TARGET ${target}`;
    },

    formatOver(overArray) {
      if (!overArray || !overArray.length) return '—';
      return overArray.slice(-6).map(ball => this.formatBallLabel(ball)).join(' ');
    },

    calculateCRR() {
      const inn = Number(this.scoreboard.activeInning || 1);
      const activeTeam = inn === 2 ? this.scoreboard.team2 : this.scoreboard.team1;
      const ovStr = String(activeTeam?.overs || '0.0');
      const parts = ovStr.split('.');
      const whole = parseInt(parts[0] || '0', 10) || 0;
      const balls = parseInt(parts[1] || '0', 10) || 0;
      const decimalOvers = whole + (balls / 6);
      const runs = Number(activeTeam?.runs || 0);
      if (decimalOvers <= 0) return '0.00';
      return (runs / decimalOvers).toFixed(2);
    },

    calculateRRR() {
      return this.calculateNeededRRR();
    },

    calculateNeededRRR() {
      const target = Number(this.scoreboard.target || 0);
      const r2 = Number(this.scoreboard.team2?.runs || 0);
      const totalOvers = Number(this.scoreboard.totalOvers || 20);
      const parts = String(this.scoreboard.team2?.overs || '0.0').split('.');
      const bowledBalls = (parseInt(parts[0] || '0', 10) || 0) * 6 + (parseInt(parts[1] || '0', 10) || 0);
      const remBalls = Math.max(0, (totalOvers * 6) - bowledBalls);
      if (target <= 0 || remBalls <= 0) return '0.00';
      return ((Math.max(0, target - r2) / remBalls) * 6).toFixed(2);
    },

    getSquadByTeam(teamNum) {
      const sq = Array.isArray(this.scoreboard.squad) ? this.scoreboard.squad : [];
      return sq.filter(p => Number(p.team_number || 1) === Number(teamNum));
    },

    getActiveBattingSquad() {
      const inn = Number(this.scoreboard.activeInning || 1);
      const list = this.getSquadByTeam(inn);
      if (list.length > 0) return list;
      const out = [];
      if (this.scoreboard.striker?.player_name) out.push(this.scoreboard.striker);
      if (this.scoreboard.nonStriker?.player_name) out.push(this.scoreboard.nonStriker);
      return out;
    },

    getRemainingBatters() {
      const sName = this.scoreboard.striker?.player_name;
      const nsName = this.scoreboard.nonStriker?.player_name;
      return this.getActiveBattingSquad().filter(p => {
        if (p.player_name === sName || p.player_name === nsName) return false;
        const d = String(p.dismissal || '').trim().toLowerCase();
        const isOut = d !== '' && d !== 'not out';
        return !isOut && Number(p.balls_faced || 0) === 0;
      });
    },

    getBowlersList() {
      const inn = Number(this.scoreboard.activeInning || 1);
      const bowlTeam = inn === 2 ? 1 : 2;
      const sq = this.getSquadByTeam(bowlTeam);
      const filtered = sq.filter(p => (p.overs_bowled && p.overs_bowled !== '0.0') || Number(p.wickets_taken || 0) > 0 || (this.scoreboard.bowler?.player_name && p.player_name === this.scoreboard.bowler.player_name));
      if (filtered.length > 0) return filtered;
      if (sq.length > 0) return sq.slice(0, 6);
      return this.scoreboard.bowler?.player_name ? [this.scoreboard.bowler] : [];
    },

    calcStrikeRate(runs, balls) {
      const b = Number(balls || 0);
      if (b <= 0) return '0.0';
      return (((Number(runs || 0)) / b) * 100).toFixed(1);
    },

    calcEconomy(runs, oversStr) {
      const parts = String(oversStr || '0.0').split('.');
      const dec = (parseInt(parts[0] || '0', 10) || 0) + ((parseInt(parts[1] || '0', 10) || 0) / 6);
      if (dec <= 0) return '0.00';
      return ((Number(runs || 0)) / dec).toFixed(2);
    },

    wagonPoint(s) {
      const angleDeg = Number(s?.shot_angle ?? 180);
      const dist = Math.max(0.22, Math.min(0.96, Number(s?.shot_distance ?? 0.6)));
      const rad = ((angleDeg - 90) * Math.PI) / 180;
      return {
        x: Math.round((160 + Math.cos(rad) * 144 * dist) * 10) / 10,
        y: Math.round((160 + Math.sin(rad) * 144 * dist) * 10) / 10
      };
    },

    wagonColor(s) {
      if (s?.badge_type === 'wicket' || s?.badge === 'W') return '#f43f5e';
      const r = Number(s?.runs || 0);
      if (r >= 6) return '#a855f7';
      if (r === 4) return '#f59e0b';
      if (r >= 2) return '#10b981';
      return '#38bdf8';
    },

    wagonZonesSummary() {
      const map = {};
      (this.scoreboard?.wagonWheel || []).forEach(s => {
        const lbl = s?.shot || s?.shot_zone || 'Straight';
        if (!map[lbl]) map[lbl] = { label: lbl, runs: 0, balls: 0 };
        map[lbl].runs += Number(s?.runs || 0);
        map[lbl].balls += 1;
      });
      return Object.values(map).sort((a, b) => b.runs - a.runs);
    },

    onPlay() { this.isLoading = false; },
    onPause() {},
    onWaiting() { this.isLoading = true; this.loadingText = 'Buffering...'; },
    onCanPlay() { this.isLoading = false; },

    onVideoError(err) {
      console.error('Video error:', err);
      this.showToast('Video playback error. Reconnecting...');
      this.attemptReconnect();
    },

    shareMatch() {
      const url = window.location.href;
      if (navigator.share) {
        navigator.share({ title: this.matchTitle, text: 'Watch live cricket!', url: url });
      } else {
        navigator.clipboard.writeText(url);
        this.showToast('Link copied to clipboard!');
      }
    },

    showToast(msg) {
      this.toastMsg = msg;
      if (this.toastTimer) clearTimeout(this.toastTimer);
      this.toastTimer = setTimeout(() => { this.toastMsg = ''; }, 3000);
    },

    destroy() {
      if (this.qualityCheckInterval) clearInterval(this.qualityCheckInterval);
      if (this.toastTimer) clearTimeout(this.toastTimer);
      if (this.webrtcClient) this.webrtcClient.disconnect();
    }
  }
}
</script>

<style>
@keyframes marquee {
  0% { transform: translateX(100%); }
  100% { transform: translateX(-100%); }
}
.animate-marquee {
  display: inline-flex;
  animation: marquee 20s linear infinite;
}
.animate-marquee:hover { animation-play-state: paused; }

@keyframes slide-down {
  from { opacity: 0; transform: translateY(-20px); }
  to { opacity: 1; transform: translateY(0); }
}
.animate-slide-down { animation: slide-down 0.3s ease-out; }

@keyframes slide-up {
  from { opacity: 0; transform: translateY(20px); }
  to { opacity: 1; transform: translateY(0); }
}
.animate-slide-up { animation: slide-up 0.3s ease-out; }

/* Safe area */
@supports (padding-top: env(safe-area-inset-top)) { .pt-safe-top { padding-top: max(1rem, env(safe-area-inset-top)); } }
@supports (padding-bottom: env(safe-area-inset-bottom)) { .pb-safe-bottom { padding-bottom: max(1.5rem, env(safe-area-inset-bottom)); } }

/* Prevent horizontal scroll */
html, body { overflow-x: hidden; width: 100%; max-width: 100vw; }

/* Video touch action */
video { touch-action: none; }

/* Input font size fix for iOS zoom */
@media screen and (max-width: 768px) { select, input { font-size: 16px !important; } }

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