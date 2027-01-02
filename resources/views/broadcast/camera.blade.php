@extends('layouts.broadcast')

@section('title', 'Camera Source | CricApp Live')

@section('content')
<!-- Mobile Camera Source Page Component -->
<div x-data="mobileCameraPage()" data-room-id="{{ $roomId ?? '' }}" data-auth-token="{{ $authToken ?? '' }}" class="min-h-screen bg-black text-white overflow-hidden">
  <!-- Status Bar - Compact, safe-area-aware -->
  <header class="fixed top-0 left-0 right-0 z-50 bg-black/95 backdrop-blur border-b border-white/10 px-3 py-2 flex items-center justify-between pt-safe-top">
    <div class="flex items-center gap-2 min-w-0">
      <button @click="goBack" class="p-2.5 rounded-xl bg-white/10 text-white shrink-0" aria-label="Back" style="min-width: 44px; min-height: 44px;">
        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
          <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M15 19l-7-7 7-7" />
        </svg>
      </button>
      <div class="min-w-0">
        <h1 class="font-black text-base truncate">Camera Source</h1>
        <p class="text-[11px] text-slate-400 truncate" x-text="roomInfo"></p>
      </div>
    </div>
    <div class="flex items-center gap-1.5 shrink-0">
      <button type="button"
              @click="$dispatch('open-broadcast-tutorial', { tab: 'multi' })"
              class="px-2.5 py-1 rounded-full bg-white/10 hover:bg-white/20 border border-white/15 text-amber-300 text-[11px] font-black cursor-pointer">
        📖 Help
      </button>
      <span class="px-2 py-1 rounded-full text-[10px] font-bold" 
            :class="isConnected ? 'bg-emerald-500/20 text-emerald-400' : 'bg-rose-500/20 text-rose-400'">
        <span class="flex items-center gap-1">
          <span class="w-1.5 h-1.5 rounded-full" :class="isConnected ? 'bg-emerald-400' : 'bg-rose-400'"></span>
          <span x-text="isConnected ? 'Connected' : 'Connecting...'"></span>
        </span>
      </span>
    </div>
  </header>

  <!-- Camera Preview - Full viewport, no scroll -->
  <main class="fixed inset-0 z-10 pt-safe-top pb-safe-bottom flex flex-col">
    <!-- Video Container - Full viewport minus header/footer -->
    <div class="flex-1 relative w-full min-h-0 flex items-center justify-center">
      <video x-ref="previewVideo" 
             class="w-full h-full object-cover" 
             autoplay
             playsinline 
             muted 
             :class="{ 'opacity-50': !isBroadcasting }"
             style="touch-action: none;"></video>

      <!-- ON AIR / STANDBY Badge - Top center, compact -->
      <div class="absolute top-2 left-1/2 -translate-x-1/2 z-20">
        <span class="px-3 py-1.5 rounded-full text-xs font-black tracking-wider animate-pulse flex items-center gap-1.5"
              :class="isOnAir ? 'bg-red-600 text-white' : 'bg-slate-600/90 text-slate-300'">
          <span class="w-1.5 h-1.5 rounded-full" :class="isOnAir ? 'bg-white' : 'bg-slate-400'"></span>
          <span x-text="isOnAir ? 'ON AIR' : 'STANDBY'"></span>
        </span>
      </div>

      <!-- Camera Label - Bottom center -->
      <div class="absolute bottom-2 left-1/2 -translate-x-1/2 z-20">
        <span class="px-2.5 py-1 rounded-full bg-black/70 backdrop-blur text-[11px] font-medium text-white">
          <span x-text="cameraLabel"></span>
        </span>
      </div>

      <!-- Connection Quality - Top right, compact -->
      <div class="absolute top-2 right-2 z-20 flex items-center gap-1">
        <span class="text-[9px] font-mono text-slate-300" x-text="connectionQuality"></span>
        <div class="w-12 h-1.5 bg-slate-800 rounded-full overflow-hidden">
          <div class="h-full rounded-full transition-all duration-300" 
               :class="connectionQuality === 'Excellent' ? 'bg-emerald-400' : connectionQuality === 'Good' ? 'bg-amber-400' : 'bg-rose-400'"
               :style="{ width: connectionQualityWidth }"></div>
        </div>
      </div>
    </div>

    <!-- Camera Info Card - Slide-up panel on mobile -->
    <div class="absolute bottom-0 left-0 right-0 z-20 pb-safe-bottom px-3 pb-3">
      <div class="rounded-2xl bg-slate-900/85 border border-white/10 p-3 backdrop-blur">
        <div class="grid grid-cols-3 gap-2 text-center">
          <div>
            <p class="text-[10px] text-slate-400">Room ID</p>
            <p class="font-mono text-xs text-white break-all" x-text="roomId"></p>
          </div>
          <div>
            <p class="text-[10px] text-slate-400">Camera ID</p>
            <p class="font-mono text-xs text-white break-all" x-text="cameraId"></p>
          </div>
          <div>
            <p class="text-[10px] text-slate-400">Viewers</p>
            <p class="font-bold text-base text-white" x-text="viewerCount"></p>
          </div>
        </div>
      </div>
    </div>
  </main>

  <!-- Controls - Thumb-friendly bottom bar -->
  <footer class="fixed bottom-0 left-0 right-0 z-50 bg-black/95 backdrop-blur border-t border-white/10 px-3 pb-safe-bottom z-30">
    <div class="max-w-2xl mx-auto space-y-3 pb-2">
      <!-- Main Broadcast Toggle - Large 56px height -->
      <button @click="toggleBroadcast" 
              :disabled="isStarting || !isConnected"
              class="w-full py-4 rounded-2xl font-black text-base transition-all duration-200 flex items-center justify-center gap-3 shadow-lg disabled:opacity-60"
              :class="isBroadcasting 
                ? 'bg-rose-600 hover:bg-rose-500 text-white shadow-rose-600/30' 
                : 'bg-emerald-600 hover:bg-emerald-500 text-white shadow-emerald-600/30'"
              style="min-height: 56px;">
        <svg class="w-6 h-6 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
          <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" 
                :d="isBroadcasting ? 'M21 12a9 9 0 01-9 9m9-9a9 9 0 00-9-9m9 9H3m9 9a9 9 0 01-9-9m9 9c1.657 0 3-4.03 3-9s-1.343-9-3-9m0 18c0 1.657 1.343 3 3 3m-3-9a9 9 0 019-9 9 9 0 019 9' : 'M14.752 11.168l-3.197-2.132A1 1 0 0010 9.87v4.263a1 1 0 001.555.832l3.197-2.132a1 1 0 000-1.664z'"></path>
        </svg>
        <span x-text="isBroadcasting ? 'STOP BROADCAST' : 'START BROADCAST'"></span>
        <span x-show="isStarting" class="w-5 h-5 border-2 border-white/30 border-t-white rounded-full animate-spin"></span>
      </button>

      <!-- Secondary Controls - 3 columns, 44px minimum -->
      <div class="grid grid-cols-3 gap-2">
        <button @click="flipCamera" 
                :disabled="!isBroadcasting"
                class="py-3 rounded-xl bg-white/10 hover:bg-white/20 text-white transition disabled:opacity-50 flex flex-col items-center gap-1"
                style="min-height: 56px;">
          <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" />
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7z" />
          </svg>
          <span class="text-[10px]">Flip</span>
        </button>

        <button @click="toggleMic" 
                :disabled="!isBroadcasting"
                class="py-3 rounded-xl bg-white/10 hover:bg-white/20 text-white transition disabled:opacity-50 flex flex-col items-center gap-1"
                :class="micMuted ? 'bg-rose-600/50' : ''"
                style="min-height: 56px;">
          <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" 
                  :d="micMuted ? 'M5.586 15H4a1 1 0 01-1-1v-4a1 1 0 011-1h15a1 1 0 011 1v4a1 1 0 01-1 1h-1.586l4.707 4.707a1 1 0 01-1.414 1.414l-3.293-3.293a1 1 0 00-1.414 0L7 16.414V17a1 1 0 01-1 1h-1a1 1 0 01-1-1v-2.586l-3.293 3.293a1 1 0 01-1.414-1.414L4.172 13H3a1 1 0 01-1-1v-4a1 1 0 011-1h1.586l3.293-3.293a1 1 0 011.414 0l3.293 3.293a1 1 0 001.414 0l3.293 3.293' : 'M19 11a7 7 0 01-7 7m0 0a7 7 0 01-7-7m7 7v4m0 0H8m4 0h4m-4-8a3 3 0 01-3-3V5a3 3 0 116 0v6m0 0H8'"></path>
          </svg>
          <span class="text-[10px]" x-text="micMuted ? 'Unmute' : 'Mute'"></span>
        </button>

        <button @click="reconnect" 
                class="py-3 rounded-xl bg-white/10 hover:bg-white/20 text-white transition flex flex-col items-center gap-1"
                style="min-height: 56px;">
          <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15" />
          </svg>
          <span class="text-[10px]">Reconnect</span>
        </button>
      </div>

      <!-- Quality Selector - Compact -->
      <div class="pt-1">
        <label class="flex items-center justify-between text-sm">
          <span class="text-slate-400">Quality</span>
          <select @change="changeQuality" 
                  x-model="videoQuality"
                  class="px-3 py-1.5 rounded-xl bg-slate-800 border border-white/10 text-white text-sm font-medium min-w-[120px]">
            <option value="720p">720p HD</option>
            <option value="480p">480p</option>
            <option value="360p">360p (Data Saver)</option>
          </select>
        </label>
      </div>
    </div>
  </footer>

  <!-- Toast Notifications - Above footer -->
  <div class="fixed bottom-32 left-3 right-3 z-50 flex flex-col gap-1.5 items-center" x-show="toastMsg" x-transition>
    <div class="px-3 py-2.5 rounded-xl bg-slate-900/95 backdrop-blur border border-white/10 text-white text-sm max-w-md animate-slide-up text-center">
      <span x-text="toastMsg"></span>
    </div>
  </div>
</div>
@include('broadcast.partials.how-to-broadcast-modal', ['defaultTab' => 'multi'])

<script>
function mobileCameraPage() {
  return {
    // State
    roomId: null,
    cameraId: null,
    cameraLabel: 'Camera 1',
    isConnected: false,
    isBroadcasting: false,
    isStarting: false,
    isOnAir: false,
    micMuted: false,
    videoQuality: '720p',
    facingMode: 'environment',
    viewerCount: 0,
    connectionQuality: 'Connecting...',
    connectionQualityWidth: '0%',
    roomInfo: '',
    toastMsg: '',
    toastTimer: null,

    // Refs
    previewVideo: null,
    webrtcClient: null,
    localStream: null,
    statsInterval: null,
    reconnectAttempts: 0,
    maxReconnectAttempts: 5,

    async init() {
      if (this._initialized) return;
      this._initialized = true;
      this.previewVideo = this.$refs.previewVideo;
      this.roomId = this.$el.dataset.roomId || new URLSearchParams(window.location.search).get('room');
      if (!this.roomId) {
        this.roomId = 'match_' + Date.now();
        window.history.replaceState({}, '', `?room=${this.roomId}`);
      }

      this.cameraLabel = this.$el.dataset.cameraLabel || `Cam ${Math.floor(Math.random() * 100)}`;
      this.roomInfo = `Room: ${this.roomId}`;
      const authToken = this.$el.dataset.authToken || new URLSearchParams(window.location.search).get('cam_key') || '';

      // Initialize WebRTC client
      this.webrtcClient = new CricWebRTCClient({
        signalingUrl: window.CRIC_SIGNALING_URL || 'http://localhost:3001',
        roomId: this.roomId,
        role: 'camera',
        authToken,
        cameraLabel: this.cameraLabel,
        cameraMetadata: { device: navigator.userAgent },
        onCamerasUpdate: (cameras, activeId) => {
          const myId = this.webrtcClient?.cameraId || this.cameraId;
          if (myId) {
            this.cameraId = myId;
            this.isOnAir = activeId === myId;
          }
        },
        onRoomViewersUpdate: (count) => {
          this.viewerCount = count;
        },
        onActiveCameraChange: (data) => {
          const myId = this.webrtcClient?.cameraId || this.cameraId;
          this.isOnAir = !!myId && data.activeCameraId === myId;
        },
        onCameraStatusChange: (isActive) => {
          this.isOnAir = isActive;
        },
        onConnected: () => {
          this.isConnected = true;
          this.cameraId = this.webrtcClient?.cameraId || this.cameraId;
          this.showToast('Connected to broadcast server');
          this.startStatsMonitoring();
        },
        onDisconnected: (reason) => {
          this.isConnected = false;
          // Let Socket.IO's built-in reconnection handle transient drops without stopping the camera
          if (reason === 'io server disconnect' || reason === 'io client disconnect') {
            this.showToast('Disconnected: ' + (reason || 'connection lost'));
            this.attemptReconnect();
          } else {
            this.showToast('Reconnecting signaling...');
          }
        },
        onError: (err) => this.showToast('Error: ' + (err?.message || 'Connection error'))
      });

      try {
        await this.webrtcClient.connect();
      } catch (err) {
        this.showToast('Failed to connect: ' + (err?.message || 'Check signaling server'));
      }
    },

    async toggleBroadcast() {
      if (this.isBroadcasting) {
        await this.stopBroadcast();
      } else {
        await this.startBroadcast();
      }
    },

    async startBroadcast() {
      this.isStarting = true;
      this.showToast('Starting camera...');

      try {
        this.localStream = await this.webrtcClient.startCamera();
        
        if (this.previewVideo) {
          this.previewVideo.muted = true;
          this.previewVideo.playsInline = true;
          this.previewVideo.srcObject = this.localStream;
          await this.previewVideo.play().catch(() => {});
        }

        this.isBroadcasting = true;
        this.isStarting = false;
        this.showToast('🔴 Broadcasting live!');
        
        this.startStatsMonitoring();
      } catch (err) {
        this.isStarting = false;
        this.showToast('Camera error: ' + err.message);
        console.error('Broadcast start error:', err);
      }
    },

    async stopBroadcast() {
      this.showToast('Stopping broadcast...');
      
      if (this.webrtcClient) {
        await this.webrtcClient.stopCamera();
      }

      if (this.previewVideo) {
        this.previewVideo.srcObject = null;
      }

      this.isBroadcasting = false;
      this.isOnAir = false;
      this.showToast('⏹️ Broadcast stopped');
    },

    async flipCamera() {
      this.facingMode = this.facingMode === 'environment' ? 'user' : 'environment';
      if (this.isBroadcasting) {
        this.localStream = await this.webrtcClient.flipCamera();
        if (this.previewVideo && this.localStream) {
          this.previewVideo.srcObject = this.localStream;
          await this.previewVideo.play().catch(() => {});
        }
      } else {
        this.webrtcClient.videoConstraints.facingMode = { ideal: this.facingMode };
      }

      this.showToast(this.facingMode === 'environment' ? '📷 Rear camera' : '🤳 Front camera');
    },

    toggleMic() {
      this.micMuted = !this.micMuted;
      this.webrtcClient.toggleMic(this.micMuted);
      this.showToast(this.micMuted ? '🔇 Microphone muted' : '🎙️ Microphone on');
    },

    async changeQuality() {
      const qualityMap = {
        '720p': { width: { ideal: 1280 }, height: { ideal: 720 } },
        '480p': { width: { ideal: 854 }, height: { ideal: 480 } },
        '360p': { width: { ideal: 640 }, height: { ideal: 360 } }
      };

      this.webrtcClient.videoConstraints.width = qualityMap[this.videoQuality].width;
      this.webrtcClient.videoConstraints.height = qualityMap[this.videoQuality].height;

      if (this.isBroadcasting) {
        this.localStream = await this.webrtcClient.restartCamera();
        if (this.previewVideo && this.localStream) {
          this.previewVideo.srcObject = this.localStream;
          await this.previewVideo.play().catch(() => {});
        }
      }

      this.showToast('Quality: ' + this.videoQuality);
    },

    async reconnect() {
      this.showToast('Reconnecting...');
      this.reconnectAttempts = 0;

      if (this.webrtcClient) {
        // Keep active camera stream alive across signaling reconnect!
        this.webrtcClient.disconnect(false);
      }

      const authToken = this.$el.dataset.authToken || new URLSearchParams(window.location.search).get('cam_key') || '';
      this.webrtcClient = new CricWebRTCClient({
        signalingUrl: window.CRIC_SIGNALING_URL || 'http://localhost:3001',
        roomId: this.roomId,
        role: 'camera',
        authToken,
        cameraLabel: this.cameraLabel,
        cameraMetadata: { device: navigator.userAgent },
        onCamerasUpdate: (cameras, activeId) => {
          const myId = this.webrtcClient?.cameraId || this.cameraId;
          if (myId) {
            this.cameraId = myId;
            this.isOnAir = activeId === myId;
          }
        },
        onRoomViewersUpdate: (count) => {
          this.viewerCount = count;
        },
        onActiveCameraChange: (data) => {
          const myId = this.webrtcClient?.cameraId || this.cameraId;
          this.isOnAir = !!myId && data.activeCameraId === myId;
        },
        onCameraStatusChange: (isActive) => {
          this.isOnAir = isActive;
        },
        onConnected: () => {
          this.isConnected = true;
          this.cameraId = this.webrtcClient?.cameraId || this.cameraId;
          this.showToast('Reconnected!');
          this.startStatsMonitoring();
        },
        onDisconnected: (reason) => {
          this.isConnected = false;
          if (reason === 'io server disconnect') {
            this.attemptReconnect();
          }
        },
        onError: (err) => this.showToast('Error: ' + (err?.message || 'Connection error'))
      });

      if (this.isBroadcasting && this.localStream) {
        this.webrtcClient.localStream = this.localStream;
        this.webrtcClient.isBroadcasting = true;
      }

      try {
        await this.webrtcClient.connect();
        if (this.isBroadcasting && this.localStream) {
          await this.webrtcClient.apiPost('/camera-ready', {
            cameraId: this.webrtcClient.cameraId,
            label: this.cameraLabel,
            uid: this.webrtcClient.uid,
            deviceId: this.webrtcClient.getTabDeviceId()
          });
          await this.webrtcClient.reconcileConnections();
        }
      } catch (err) {
        this.showToast('Reconnect failed: ' + (err?.message || 'Signaling server unreachable'));
      }
    },

    attemptReconnect() {
      if (this.reconnectAttempts >= this.maxReconnectAttempts) {
        this.showToast('Max reconnection attempts reached');
        return;
      }
      
      this.reconnectAttempts++;
      const delay = Math.min(1000 * Math.pow(2, this.reconnectAttempts), 30000);
      
      this.showToast(`Reconnecting in ${delay/1000}s... (attempt ${this.reconnectAttempts})`);
      
      setTimeout(() => {
        this.reconnect();
      }, delay);
    },

    startStatsMonitoring() {
      if (this.statsInterval) clearInterval(this.statsInterval);
      
      this.statsInterval = setInterval(() => {
        this.updateConnectionQuality();
      }, 2000);
    },

    async updateConnectionQuality() {
      if (!this.webrtcClient || !this.webrtcClient.isConnected) {
        this.connectionQuality = 'Disconnected';
        this.connectionQualityWidth = '0%';
        return;
      }

      if (!this.isBroadcasting) {
        this.connectionQuality = 'Ready';
        this.connectionQualityWidth = '50%';
        return;
      }

      const statsMap = await this.webrtcClient.getPeerLatencyStats();
      const entries = Object.values(statsMap);
      if (entries.length === 0) {
        this.connectionQuality = 'Standby (Live)';
        this.connectionQualityWidth = '75%';
        return;
      }

      const connectedEntries = entries.filter(e => e.state === 'connected');
      if (connectedEntries.length === 0) {
        this.connectionQuality = 'Connecting...';
        this.connectionQualityWidth = '40%';
        return;
      }

      const rtts = connectedEntries.map(e => e.rttMs).filter(v => v !== null);
      const avgRtt = rtts.length > 0 ? (rtts.reduce((a, b) => a + b, 0) / rtts.length) : 50;
      if (avgRtt < 120) {
        this.connectionQuality = 'Excellent';
        this.connectionQualityWidth = '100%';
      } else if (avgRtt < 300) {
        this.connectionQuality = 'Good';
        this.connectionQualityWidth = '66%';
      } else {
        this.connectionQuality = 'Poor';
        this.connectionQualityWidth = '33%';
      }
    },

    showToast(msg) {
      this.toastMsg = msg;
      if (this.toastTimer) clearTimeout(this.toastTimer);
      this.toastTimer = setTimeout(() => {
        this.toastMsg = '';
      }, 3000);
    },

    goBack() {
      window.history.back();
    },

    destroy() {
      if (this.statsInterval) clearInterval(this.statsInterval);
      if (this.toastTimer) clearTimeout(this.toastTimer);
      if (this.webrtcClient) this.webrtcClient.disconnect();
    }
  }
}
</script>

<style>
@keyframes slide-up {
  from { opacity: 0; transform: translateY(20px); }
  to { opacity: 1; transform: translateY(0); }
}

.animate-slide-up {
  animation: slide-up 0.3s ease-out;
}

/* Safe area utilities */
@supports (padding-top: env(safe-area-inset-top)) {
  .pt-safe-top { padding-top: env(safe-area-inset-top); }
}
@supports (padding-bottom: env(safe-area-inset-bottom)) {
  .pb-safe-bottom { padding-bottom: env(safe-area-inset-bottom); }
}

/* Prevent horizontal scroll */
html, body {
  overflow-x: hidden;
  width: 100%;
  max-width: 100vw;
}

/* Touch action for video */
video {
  touch-action: none;
}

/* Prevent zoom on input focus (iOS) */
@media screen and (max-width: 768px) {
  select, input {
    font-size: 16px !important;
  }
}

/* Safe area fallbacks */
.pt-safe-top { padding-top: 1rem; }
.pb-safe-bottom { padding-bottom: 1.5rem; }
@supports (padding-top: env(safe-area-inset-top)) {
  .pt-safe-top { padding-top: max(1rem, env(safe-area-inset-top)); }
}
@supports (padding-bottom: env(safe-area-inset-bottom)) {
  .pb-safe-bottom { padding-bottom: max(1.5rem, env(safe-area-inset-bottom)); }
}
</style>
@endsection