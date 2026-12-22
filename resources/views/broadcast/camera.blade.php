@extends('layouts.broadcast')

@section('title', 'Camera Source | CricApp Live')

@section('content')
<!-- Mobile Camera Source Page Component -->
<div x-data="mobileCameraPage()" x-init="init()" class="min-h-screen bg-black text-white">
  <!-- Status Bar -->
  <header class="fixed top-0 left-0 right-0 z-50 bg-black/95 backdrop-blur border-b border-white/10 px-4 py-3 flex items-center justify-between">
    <div class="flex items-center gap-3">
      <button @click="goBack" class="p-2 rounded-xl bg-white/10 text-white" aria-label="Back">
        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
          <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 19l-7-7 7-7" />
        </svg>
      </button>
      <div>
        <h1 class="font-black text-lg">Camera Source</h1>
        <p class="text-xs text-slate-400" x-text="roomInfo"></p>
      </div>
    </div>
    <div class="flex items-center gap-2">
      <span class="px-2 py-1 rounded-full text-xs font-bold" 
            :class="isConnected ? 'bg-emerald-500/20 text-emerald-400' : 'bg-rose-500/20 text-rose-400'">
        <span class="flex items-center gap-1">
          <span class="w-1.5 h-1.5 rounded-full" :class="isConnected ? 'bg-emerald-400' : 'bg-rose-400'"></span>
          <span x-text="isConnected ? 'Connected' : 'Connecting...'"></span>
        </span>
      </span>
    </div>
  </header>

  <!-- Camera Preview -->
  <main class="pt-16 pb-24 px-4">
    <div class="relative aspect-video rounded-2xl overflow-hidden bg-slate-900 border border-white/10">
      <video ref="previewVideo" 
             class="w-full h-full object-cover" 
             playsinline 
             muted 
             :class="{ 'opacity-50': !isBroadcasting }"></video>

      <!-- ON AIR / STANDBY Badge -->
      <div class="absolute top-4 left-4 right-4 flex justify-center">
        <span class="px-4 py-2 rounded-full text-sm font-black tracking-wider animate-pulse"
              :class="isOnAir ? 'bg-red-600 text-white' : 'bg-slate-600 text-slate-300'">
          <span class="flex items-center gap-2">
            <span class="w-2 h-2 rounded-full" :class="isOnAir ? 'bg-white' : 'bg-slate-400'"></span>
            <span x-text="isOnAir ? 'ON AIR' : 'STANDBY'"></span>
          </span>
        </span>
      </div>

      <!-- Camera Label -->
      <div class="absolute bottom-4 left-4 right-4 flex justify-center">
        <span class="px-3 py-1 rounded-full bg-black/70 backdrop-blur text-xs font-medium text-white">
          <span x-text="cameraLabel"></span>
        </span>
      </div>

      <!-- Connection Quality Indicator -->
      <div class="absolute top-4 right-4 flex items-center gap-1">
        <span class="text-[10px] font-mono text-slate-300" x-text="connectionQuality"></span>
        <div class="w-16 h-2 bg-slate-800 rounded-full overflow-hidden">
          <div class="h-full rounded-full transition-all duration-300" 
               :class="connectionQuality === 'Excellent' ? 'bg-emerald-400' : connectionQuality === 'Good' ? 'bg-amber-400' : 'bg-rose-400'"
               :style="{ width: connectionQualityWidth }"></div>
        </div>
      </div>
    </div>

    <!-- Camera Info Card -->
    <div class="mt-4 p-4 rounded-2xl bg-slate-900/75 border border-white/10">
      <div class="grid grid-cols-3 gap-4 text-center">
        <div>
          <p class="text-xs text-slate-400">Room ID</p>
          <p class="font-mono text-sm text-white break-all" x-text="roomId"></p>
        </div>
        <div>
          <p class="text-xs text-slate-400">Camera ID</p>
          <p class="font-mono text-sm text-white break-all" x-text="cameraId"></p>
        </div>
        <div>
          <p class="text-xs text-slate-400">Viewers</p>
          <p class="font-bold text-lg text-white" x-text="viewerCount"></p>
        </div>
      </div>
    </div>
  </main>

  <!-- Controls -->
  <footer class="fixed bottom-0 left-0 right-0 z-50 bg-black/95 backdrop-blur border-t border-white/10 px-4 pb-6 safe-area-inset-bottom">
    <div class="max-w-2xl mx-auto space-y-4">
      <!-- Main Broadcast Toggle -->
      <button @click="toggleBroadcast" 
              :disabled="isStarting"
              class="w-full py-4 rounded-2xl font-black text-lg transition-all duration-200 flex items-center justify-center gap-3"
              :class="isBroadcasting 
                ? 'bg-rose-600 hover:bg-rose-500 text-white' 
                : 'bg-emerald-600 hover:bg-emerald-500 text-white'">
        <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
          <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" 
                :d="isBroadcasting ? 'M21 12a9 9 0 01-9 9m9-9a9 9 0 00-9-9m9 9H3m9 9a9 9 0 01-9-9m9 9c1.657 0 3-4.03 3-9s-1.343-9-3-9m0 18c0 1.657 1.343 3 3 3m-3-9a9 9 0 019-9 9 9 0 019 9' : 'M14.752 11.168l-3.197-2.132A1 1 0 0010 9.87v4.263a1 1 0 001.555.832l3.197-2.132a1 1 0 000-1.664z'"></path>
        </svg>
        <span x-text="isBroadcasting ? 'STOP BROADCAST' : 'START BROADCAST'"></span>
        <span v-if="isStarting" class="w-5 h-5 border-2 border-white/30 border-t-white rounded-full animate-spin"></span>
      </button>

      <!-- Secondary Controls -->
      <div class="grid grid-cols-3 gap-3">
        <button @click="flipCamera" 
                :disabled="!isBroadcasting"
                class="py-3 rounded-xl bg-white/10 hover:bg-white/20 text-white transition disabled:opacity-50 flex flex-col items-center gap-1">
          <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" />
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7z" />
          </svg>
          <span class="text-xs">Flip</span>
        </button>

        <button @click="toggleMic" 
                :disabled="!isBroadcasting"
                class="py-3 rounded-xl bg-white/10 hover:bg-white/20 text-white transition disabled:opacity-50 flex flex-col items-center gap-1"
                :class="micMuted ? 'bg-rose-600/50' : ''">
          <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" 
                  :d="micMuted ? 'M5.586 15H4a1 1 0 01-1-1v-4a1 1 0 011-1h15a1 1 0 011 1v4a1 1 0 01-1 1h-1.586l4.707 4.707a1 1 0 01-1.414 1.414l-3.293-3.293a1 1 0 00-1.414 0L7 16.414V17a1 1 0 01-1 1h-1a1 1 0 01-1-1v-2.586l-3.293 3.293a1 1 0 01-1.414-1.414L4.172 13H3a1 1 0 01-1-1v-4a1 1 0 011-1h1.586l3.293-3.293a1 1 0 011.414 0l3.293 3.293a1 1 0 001.414 0l3.293 3.293' : 'M19 11a7 7 0 01-7 7m0 0a7 7 0 01-7-7m7 7v4m0 0H8m4 0h4m-4-8a3 3 0 01-3-3V5a3 3 0 116 0v6m0 0H8'"></path>
          </svg>
          <span class="text-xs" x-text="micMuted ? 'Unmute' : 'Mute'"></span>
        </button>

        <button @click="reconnect" 
                class="py-3 rounded-xl bg-white/10 hover:bg-white/20 text-white transition flex flex-col items-center gap-1">
          <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15" />
          </svg>
          <span class="text-xs">Reconnect</span>
        </button>
      </div>

      <!-- Resolution / Quality Selector -->
      <div class="pt-2">
        <label class="flex items-center justify-between text-sm">
          <span class="text-slate-400">Video Quality</span>
          <select @change="changeQuality" 
                  x-model="videoQuality"
                  class="px-3 py-1.5 rounded-xl bg-slate-800 border border-white/10 text-white text-sm font-medium">
            <option value="720p">720p HD</option>
            <option value="480p">480p</option>
            <option value="360p">360p (Data Saver)</option>
          </select>
        </label>
      </div>
    </div>
  </footer>

  <!-- Toast Notifications -->
  <div class="fixed bottom-28 left-4 right-4 z-50 flex flex-col gap-2 items-center" x-show="toastMsg" x-transition>
    <div class="px-4 py-3 rounded-xl bg-slate-900/95 backdrop-blur border border-white/10 text-white text-sm max-w-md animate-slide-up">
      <span x-text="toastMsg"></span>
    </div>
  </div>
</div>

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
      this.roomId = this.$el.dataset.roomId || new URLSearchParams(window.location.search).get('room');
      if (!this.roomId) {
        this.roomId = 'match_' + Date.now();
        window.history.replaceState({}, '', `?room=${this.roomId}`);
      }

      this.cameraLabel = this.$el.dataset.cameraLabel || `Cam ${Math.floor(Math.random() * 100)}`;
      this.roomInfo = `Room: ${this.roomId}`;

      // Initialize WebRTC client
      this.webrtcClient = new CricWebRTCClient({
        signalingUrl: window.CRIC_SIGNALING_URL || 'http://localhost:3001',
        roomId: this.roomId,
        role: 'camera',
        cameraLabel: this.cameraLabel,
        cameraMetadata: { device: navigator.userAgent },
        onCamerasUpdate: (cameras, activeId) => {
          this.viewerCount = cameras.length;
        },
        onActiveCameraChange: (data) => {
          this.isOnAir = data.activeCameraId === this.cameraId;
        },
        onCameraStatusChange: (isActive) => {
          this.isOnAir = isActive;
        },
        onConnected: () => {
          this.isConnected = true;
          this.showToast('Connected to broadcast server');
          this.startStatsMonitoring();
        },
        onDisconnected: (reason) => {
          this.isConnected = false;
          this.showToast('Disconnected: ' + reason);
          this.attemptReconnect();
        },
        onError: (err) => this.showToast('Error: ' + err.message)
      });

      try {
        await this.webrtcClient.connect();
      } catch (err) {
        this.showToast('Failed to connect: ' + err.message);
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
        // Get camera stream
        this.localStream = await this.webrtcClient.startCamera();
        
        // Attach to preview
        if (this.previewVideo) {
          this.previewVideo.srcObject = this.localStream;
          await this.previewVideo.play();
        }

        this.isBroadcasting = true;
        this.isStarting = false;
        this.showToast('🔴 Broadcasting live!');
        
        // Start stats monitoring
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
      this.webrtcClient.videoConstraints.facingMode = { ideal: this.facingMode };
      
      if (this.isBroadcasting) {
        await this.webrtcClient.restartCamera();
        if (this.previewVideo && this.localStream) {
          this.previewVideo.srcObject = this.localStream;
          await this.previewVideo.play();
        }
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
        await this.webrtcClient.restartCamera();
        if (this.previewVideo && this.localStream) {
          this.previewVideo.srcObject = this.localStream;
          await this.previewVideo.play();
        }
      }
      
      this.showToast('Quality: ' + this.videoQuality);
    },

    async reconnect() {
      this.showToast('Reconnecting...');
      this.reconnectAttempts = 0;
      
      if (this.webrtcClient) {
        this.webrtcClient.disconnect();
      }
      
      this.webrtcClient = new CricWebRTCClient({
        signalingUrl: window.CRIC_SIGNALING_URL || 'http://localhost:3001',
        roomId: this.roomId,
        role: 'camera',
        cameraLabel: this.cameraLabel,
        onCamerasUpdate: (cameras, activeId) => {
          this.viewerCount = cameras.length;
        },
        onActiveCameraChange: (data) => {
          this.isOnAir = data.activeCameraId === this.cameraId;
        },
        onCameraStatusChange: (isActive) => {
          this.isOnAir = isActive;
        },
        onConnected: () => {
          this.isConnected = true;
          this.showToast('Reconnected!');
          this.startStatsMonitoring();
        },
        onDisconnected: (reason) => {
          this.isConnected = false;
          this.attemptReconnect();
        },
        onError: (err) => this.showToast('Error: ' + err.message)
      });
      
      try {
        await this.webrtcClient.connect();
      } catch (err) {
        this.showToast('Reconnect failed: ' + err.message);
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

    updateConnectionQuality() {
      if (!this.webrtcClient || !this.webrtcClient.peerConnections) {
        this.connectionQuality = 'Disconnected';
        this.connectionQualityWidth = '0%';
        return;
      }

      let totalRtt = 0;
      let count = 0;
      
      for (const [id, pc] of this.webrtcClient.peerConnections) {
        if (pc.connectionState === 'connected') {
          // Get stats
          pc.getStats().then(stats => {
            stats.forEach(report => {
              if (report.type === 'candidate-pair' && report.state === 'succeeded') {
                totalRtt += report.currentRoundTripTime || 0;
                count++;
              }
            });
            
            if (count > 0) {
              const avgRtt = totalRtt / count;
              if (avgRtt < 0.1) {
                this.connectionQuality = 'Excellent';
                this.connectionQualityWidth = '100%';
              } else if (avgRtt < 0.3) {
                this.connectionQuality = 'Good';
                this.connectionQualityWidth = '66%';
              } else {
                this.connectionQuality = 'Poor';
                this.connectionQualityWidth = '33%';
              }
            }
          });
        }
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

    // Cleanup on unmount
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

/* Safe area for mobile notches */
@supports (padding-bottom: env(safe-area-inset-bottom)) {
  footer {
    padding-bottom: env(safe-area-inset-bottom);
  }
}
</style>