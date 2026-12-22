@extends('layouts.broadcast')

@section('title', 'Live Match | CricApp')

@section('content')
<!-- Public Live Viewer Page -->
<div x-data="publicLiveViewer()" x-init="init()" class="min-h-screen bg-black text-white">
  <!-- Header Bar (minimal) -->
  <header class="fixed top-0 left-0 right-0 z-40 bg-black/90 backdrop-blur border-b border-white/10 px-4 py-2 flex items-center justify-between">
    <div class="flex items-center gap-3">
      <a href="/" class="p-2 rounded-xl bg-white/10 text-white" aria-label="Home">
        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
          <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 19l-7-7m0 0l7-7m-7 7h18" />
        </svg>
      </a>
      <div>
        <h1 class="font-black text-lg" x-text="matchTitle"></h1>
        <p class="text-xs text-slate-400" x-text="venue"></p>
      </div>
    </div>

    <div class="flex items-center gap-3">
      <!-- Live/Replay Badge -->
      <div class="flex items-center gap-2">
        <span class="px-2 py-1 rounded-full text-xs font-black tracking-wider flex items-center gap-1.5"
              :class="graphics.replayMode ? 'bg-rose-600' : 'bg-red-600'">
          <span class="w-1.5 h-1.5 rounded-full bg-white animate-pulse"></span>
          <span x-text="graphics.replayMode ? 'REPLAY' : 'LIVE'"></span>
        </span>
        <span v-if="graphics.replayMode" class="px-2 py-1 rounded-full bg-white/20 text-xs font-mono" x-text="graphics.replaySpeed + 'x'"></span>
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
      <button @click="shareMatch" class="p-2 rounded-xl bg-white/10 hover:bg-white/20 text-white">
        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
          <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8.684 13.342C8.886 12.938 9 12.482 9 12c0-.482-.114-.938-.316-1.342m0 2.684a3 3 0 110-2.684m0 2.684l6.632 3.316m-6.632-6l6.632-3.316m0 0a3 3 0 105.367-2.684 3 3 0 00-5.367 2.684zm0 9.316a3 3 0 105.368 2.684 3 3 0 00-5.368-2.684z" />
        </svg>
      </button>
    </div>
  </header>

  <!-- Main Video Player -->
  <main class="relative w-full h-screen">
    <video ref="liveVideo" 
           class="w-full h-full object-contain bg-black" 
           playsinline 
           controls
           :muted="isMuted"
           @play="onPlay"
           @pause="onPause"
           @error="onVideoError"
           @waiting="onWaiting"
           @canplay="onCanPlay"></video>

    <!-- Loading Spinner -->
    <div v-if="isLoading" class="fixed inset-0 flex items-center justify-center bg-black/90 z-30">
      <div class="flex flex-col items-center gap-4">
        <div class="w-12 h-12 border-4 border-white/20 border-t-white rounded-full animate-spin"></div>
        <p class="text-slate-300" x-text="loadingText"></p>
      </div>
    </div>

    <!-- Connection Quality Indicator -->
    <div class="fixed top-16 right-4 z-30 flex items-center gap-2 px-3 py-1.5 rounded-full bg-black/80 backdrop-blur border border-white/10">
      <span class="w-2 h-2 rounded-full" :class="connectionQuality === 'Excellent' ? 'bg-emerald-400' : connectionQuality === 'Good' ? 'bg-amber-400' : 'bg-rose-400'"></span>
      <span class="text-xs font-mono text-white" x-text="connectionQuality"></span>
    </div>

    <!-- Scoreboard Overlay (Bottom Ticker) -->
    <div class="fixed bottom-0 left-0 right-0 z-20" x-show="scoreboardVisible">
      <div class="bg-gradient-to-t from-black via-black/90 to-transparent py-4">
        <!-- Top Ticker Line -->
        <div class="px-4 py-2 border-t border-white/10 overflow-hidden">
          <div class="flex items-center gap-4 whitespace-nowrap animate-marquee" style="animation-duration: 20s;">
            <!-- Team Scores -->
            <div class="flex items-center gap-4 shrink-0">
              <span class="font-black text-lg" x-text="scoreboard.team1.name"></span>
              <span class="font-bold text-xl text-emerald-400" x-text="scoreboard.team1.runs + '/' + scoreboard.team1.wickets"></span>
              <span class="text-sm text-slate-300" x-text="scoreboard.team1.overs + ' ov'"></span>
              <span class="w-px h-6 bg-white/20 mx-2"></span>
              <span class="font-black text-lg" x-text="scoreboard.team2.name"></span>
              <span class="font-bold text-xl text-rose-400" x-text="scoreboard.team2.runs + '/' + scoreboard.team2.wickets"></span>
              <span class="text-sm text-slate-300" x-text="scoreboard.team2.overs + ' ov'"></span>
            </div>

            <!-- Match Status -->
            <span class="px-3 py-1 rounded-full text-xs font-bold bg-slate-800 text-white shrink-0" x-text="scoreboard.matchStatus"></span>

            <!-- Current Batsmen -->
            <div class="flex items-center gap-3 shrink-0">
              <span class="text-xs text-slate-400">Striker:</span>
              <span class="font-medium" x-text="scoreboard.striker?.player_name || '—'"></span>
              <span class="w-px h-4 bg-white/20 mx-2"></span>
              <span class="text-xs text-slate-400">Non-Striker:</span>
              <span class="font-medium" x-text="scoreboard.nonStriker?.player_name || '—'"></span>
            </div>

            <!-- Bowler -->
            <div class="flex items-center gap-3 shrink-0">
              <span class="text-xs text-slate-400">Bowler:</span>
              <span class="font-medium" x-text="scoreboard.bowler?.player_name || '—'"></span>
            </div>

            <!-- Current Over -->
            <div class="flex items-center gap-3 shrink-0">
              <span class="text-xs text-slate-400">This Over:</span>
              <span class="font-mono text-sm" x-text="formatOver(scoreboard.thisOver)"></span>
            </div>

            <!-- RRR / CRR -->
            <div class="flex items-center gap-3 shrink-0">
              <span class="text-xs text-slate-400">CRR:</span>
              <span class="font-bold text-emerald-400" x-text="calculateCRR()"></span>
              <span class="w-px h-4 bg-white/20 mx-2"></span>
              <span class="text-xs text-slate-400">RRR:</span>
              <span class="font-bold text-rose-400" x-text="calculateRRR()"></span>
            </div>
          </div>
        </div>

        <!-- Event Banner (if active) -->
        <div v-if="graphics.eventBanner.visible" class="px-4 py-3 bg-gradient-to-r from-rose-600 via-amber-500 to-emerald-500 animate-slide-down">
          <p class="font-black text-lg text-center" x-text="graphics.eventBanner.text"></p>
        </div>

        <!-- Sponsor Logo (Bottom Right) -->
        <div v-if="graphics.sponsorLogo.visible && graphics.sponsorLogo.url" class="absolute bottom-4 right-4 w-24 h-12 opacity-80">
          <img :src="graphics.sponsorLogo.url" alt="Sponsor" class="w-full h-full object-contain">
        </div>
      </div>
    </div>

    <!-- Replay Badge Overlay -->
    <div v-if="graphics.replayMode" class="fixed top-16 left-1/2 -translate-x-1/2 z-30">
      <div class="px-6 py-2 rounded-full bg-rose-600 text-white font-black text-sm tracking-wider flex items-center gap-3 animate-pulse">
        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
          <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z" />
        </svg>
        <span>REPLAY</span>
        <span class="px-2 py-0.5 rounded bg-white/20 text-xs" x-text="graphics.replaySpeed + 'x'"></span>
        <span class="px-2 py-0.5 rounded bg-white/20 text-xs" x-text="graphics.replayCameraLabel"></span>
      </div>
    </div>

    <!-- Bottom Controls (Mobile) -->
    <footer class="fixed bottom-0 left-0 right-0 z-40 bg-black/95 backdrop-blur border-t border-white/10 px-4 pb-6 safe-area-inset-bottom sm:hidden">
      <div class="max-w-xl mx-auto space-y-3">
        <button @click="toggleMute" class="w-full py-3 rounded-xl font-medium transition flex items-center justify-center gap-2"
                :class="isMuted ? 'bg-rose-600 hover:bg-rose-500' : 'bg-emerald-600 hover:bg-emerald-500'">
          <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" 
                  :d="isMuted ? 'M5.586 15H4a1 1 0 01-1-1v-4a1 1 0 011-1h15a1 1 0 011 1v4a1 1 0 01-1 1h-1.586l4.707 4.707a1 1 0 01-1.414 1.414l-3.293-3.293a1 1 0 00-1.414 0L7 16.414V17a1 1 0 01-1 1h-1a1 1 0 01-1-1v-2.586l-3.293 3.293a1 1 0 01-1.414-1.414L4.172 13H3a1 1 0 01-1-1v-4a1 1 0 011-1h1.586l3.293-3.293a1 1 0 011.414 0l3.293 3.293a1 1 0 001.414 0l3.293 3.293' : 'M19 11a7 7 0 01-7 7m0 0a7 7 0 01-7-7m7 7v4m0 0H8m4 0h4m-4-8a3 3 0 01-3-3V5a3 3 0 116 0v6m0 0H8'"></path>
          </svg>
          <span x-text="isMuted ? 'Unmute' : 'Mute'"></span>
        </button>

        <button @click="toggleFullscreen" class="w-full py-3 rounded-xl bg-white/10 hover:bg-white/20 text-white font-medium flex items-center justify-center gap-2">
          <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 8V4m0 0h4M4 4l5 5m11-1V4m0 0h-4m4 0l-5 5M4 16v4m0 0h4m-4 0l5-5m11 5l-5-5m5 5v-4m0 4h-4" />
          </svg>
          <span>Fullscreen</span>
        </button>
      </div>
    </footer>
  </main>

  <!-- Desktop Controls (Hover Overlay) -->
  <div class="fixed bottom-0 left-0 right-0 z-20 h-20 bg-gradient-to-t from-black/80 to-transparent hidden sm:block pointer-events-none">
    <div class="max-w-4xl mx-auto h-full flex items-end justify-center gap-4 pb-8 pointer-events-auto">
      <button @click="toggleMute" class="px-4 py-2 rounded-xl font-medium transition flex items-center gap-2"
              :class="isMuted ? 'bg-rose-600 hover:bg-rose-500' : 'bg-emerald-600 hover:bg-emerald-500'">
        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
          <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" 
                :d="isMuted ? 'M5.586 15H4a1 1 0 01-1-1v-4a1 1 0 011-1h15a1 1 0 011 1v4a1 1 0 01-1 1h-1.586l4.707 4.707a1 1 0 01-1.414 1.414l-3.293-3.293a1 1 0 00-1.414 0L7 16.414V17a1 1 0 01-1 1h-1a1 1 0 01-1-1v-2.586l-3.293 3.293a1 1 0 01-1.414-1.414L4.172 13H3a1 1 0 01-1-1v-4a1 1 0 011-1h1.586l3.293-3.293a1 1 0 011.414 0l3.293 3.293a1 1 0 001.414 0l3.293 3.293' : 'M19 11a7 7 0 01-7 7m0 0a7 7 0 01-7-7m7 7v4m0 0H8m4 0h4m-4-8a3 3 0 01-3-3V5a3 3 0 116 0v6m0 0H8'"></path>
        </svg>
        <span x-text="isMuted ? 'Unmute' : 'Mute'"></span>
      </button>
      <button @click="toggleFullscreen" class="px-4 py-2 rounded-xl bg-white/10 hover:bg-white/20 text-white font-medium flex items-center gap-2">
        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
          <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 8V4m0 0h4M4 4l5 5m11-1V4m0 0h-4m4 0l-5 5M4 16v4m0 0h4m-4 0l5-5m11 5l-5-5m5 5v-4m0 4h-4" />
        </svg>
        <span>Fullscreen</span>
      </button>
    </div>
  </div>

  <!-- Toast Notifications -->
  <div class="fixed bottom-6 right-4 z-50 flex flex-col gap-2 items-end" x-show="toastMsg" x-transition>
    <div class="px-4 py-3 rounded-xl bg-slate-900/95 backdrop-blur border border-white/10 text-white text-sm max-w-md animate-slide-up">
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
      matchStatus: 'live'
    },

    // Graphics
    graphics: {
      eventBanner: { type: '', text: '', visible: false },
      sponsorLogo: { url: '', visible: false },
      replayMode: false,
      replaySpeed: 1.0,
      replayCameraLabel: ''
    },

    // Refs
    liveVideo: null,
    webrtcClient: null,
    qualityCheckInterval: null,
    reconnectAttempts: 0,
    maxReconnectAttempts: 10,

    // Toast
    toastMsg: '',
    toastTimer: null,

    async init() {
      this.roomId = this.$el.dataset.roomId || new URLSearchParams(window.location.search).get('room');
      if (!this.roomId) {
        this.showToast('No room specified');
        return;
      }

      // Initialize WebRTC client as viewer
      this.webrtcClient = new CricWebRTCClient({
        signalingUrl: window.CRIC_SIGNALING_URL || 'http://localhost:3001',
        roomId: this.roomId,
        role: 'viewer',
        onCamerasUpdate: (cameras, activeId) => {
          // Viewer doesn't need camera list
        },
        onActiveCameraChange: (data) => {
          this.handleCameraSwitch(data.activeCameraId);
        },
        onScoreboardUpdate: (data) => {
          this.scoreboard = { ...this.scoreboard, ...data };
        },
        onGraphicsUpdate: (data) => {
          this.graphics = { ...this.graphics, ...data };
        },
        onConnected: () => {
          this.isConnected = true;
          this.isLoading = false;
          this.showToast('Connected to live stream');
          this.startQualityMonitoring();
        },
        onDisconnected: (reason) => {
          this.isConnected = false;
          this.isLoading = true;
          this.loadingText = 'Reconnecting...';
          this.attemptReconnect();
        },
        onError: (err) => {
          console.error('Viewer error:', err);
        }
      });

      try {
        await this.webrtcClient.connect();
      } catch (err) {
        this.showToast('Failed to connect: ' + err.message);
        this.attemptReconnect();
      }

      // Listen for video events
      this.liveVideo.addEventListener('play', () => this.isLoading = false);
      this.liveVideo.addEventListener('waiting', () => this.isLoading = true);
    },

    async handleCameraSwitch(cameraId) {
      // The signaling server will send a new offer for the active camera
      // We just need to wait for the new stream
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
        if (this.webrtcClient) {
          this.webrtcClient.disconnect();
        }
        this.init();
      }, delay);
    },

    startQualityMonitoring() {
      if (this.qualityCheckInterval) clearInterval(this.qualityCheckInterval);
      
      this.qualityCheckInterval = setInterval(() => {
        this.checkConnectionQuality();
      }, 5000);
    },

    checkConnectionQuality() {
      if (!this.webrtcClient || !this.webrtcClient.peerConnections) {
        this.connectionQuality = 'Disconnected';
        return;
      }

      let hasActiveConnection = false;
      for (const [id, pc] of this.webrtcClient.peerConnections) {
        if (pc.connectionState === 'connected') {
          hasActiveConnection = true;
          pc.getStats().then(stats => {
            stats.forEach(report => {
              if (report.type === 'candidate-pair' && report.state === 'succeeded') {
                const rtt = report.currentRoundTripTime || 0;
                if (rtt < 0.1) {
                  this.connectionQuality = 'Excellent';
                } else if (rtt < 0.3) {
                  this.connectionQuality = 'Good';
                } else {
                  this.connectionQuality = 'Poor';
                }
              }
            });
          });
          break;
        }
      }

      if (!hasActiveConnection) {
        this.connectionQuality = 'Connecting...';
      }
    },

    toggleMute() {
      this.isMuted = !this.isMuted;
      if (this.liveVideo) {
        this.liveVideo.muted = this.isMuted;
      }
    },

    toggleFullscreen() {
      const container = document.documentElement;
      if (!document.fullscreenElement) {
        container.requestFullscreen().catch(err => console.log('Fullscreen error:', err));
      } else {
        document.exitFullscreen();
      }
    },

    formatOver(overArray) {
      if (!overArray || !overArray.length) return '—';
      return overArray.slice(-6).map(ball => {
        if (ball.wicket) return 'W';
        if (ball.wide) return 'Wd';
        if (ball.noBall) return 'Nb';
        return ball.runs;
      }).join(' ');
    },

    calculateCRR() {
      const overs = parseFloat(this.scoreboard.team1.overs) || parseFloat(this.scoreboard.team2.overs) || 0;
      const runs = this.scoreboard.team1.runs || this.scoreboard.team2.runs || 0;
      if (overs === 0) return '0.00';
      return (runs / overs).toFixed(2);
    },

    calculateRRR() {
      // Simplified - would need target score for 2nd innings
      const overs = parseFloat(this.scoreboard.team1.overs) || parseFloat(this.scoreboard.team2.overs) || 0;
      const runs = this.scoreboard.team1.runs || this.scoreboard.team2.runs || 0;
      const remainingOvers = 20 - overs;
      if (remainingOvers <= 0) return '0.00';
      const target = runs + 50; // Simplified
      return ((target - runs) / remainingOvers).toFixed(2);
    },

    onPlay() {
      this.isLoading = false;
    },

    onPause() {
      // Video paused
    },

    onWaiting() {
      this.isLoading = true;
      this.loadingText = 'Buffering...';
    },

    onCanPlay() {
      this.isLoading = false;
    },

    onVideoError(err) {
      console.error('Video error:', err);
      this.showToast('Video playback error. Reconnecting...');
      this.attemptReconnect();
    },

    shareMatch() {
      const url = window.location.href;
      if (navigator.share) {
        navigator.share({
          title: this.matchTitle,
          text: 'Watch live cricket!',
          url: url
        });
      } else {
        navigator.clipboard.writeText(url);
        this.showToast('Link copied to clipboard!');
      }
    },

    showToast(msg) {
      this.toastMsg = msg;
      if (this.toastTimer) clearTimeout(this.toastTimer);
      this.toastTimer = setTimeout(() => {
        this.toastMsg = '';
      }, 3000);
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

.animate-marquee:hover {
  animation-play-state: paused;
}

@keyframes slide-down {
  from { opacity: 0; transform: translateY(-20px); }
  to { opacity: 1; transform: translateY(0); }
}

.animate-slide-down {
  animation: slide-down 0.3s ease-out;
}

.animate-slide-up {
  animation: slide-up 0.3s ease-out;
}

@keyframes slide-up {
  from { opacity: 0; transform: translateY(20px); }
  to { opacity: 1; transform: translateY(0); }
}

/* Video controls styling */
video::-webkit-media-controls-panel {
  background: linear-gradient(transparent, #0f172a);
}

video::-webkit-media-controls-play-button,
video::-webkit-media-controls-mute-button,
video::-webkit-media-controls-fullscreen-button {
  filter: invert(1);
}

/* Hide default controls on mobile, show custom */
@media (max-width: 640px) {
  video::-webkit-media-controls {
    display: none !important;
  }
}

/* Safe area */
@supports (padding-bottom: env(safe-area-inset-bottom)) {
  footer {
    padding-bottom: env(safe-area-inset-bottom);
  }
}
</style>