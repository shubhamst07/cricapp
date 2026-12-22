// CricApp WebRTC Client Library
// Self-hosted signaling with Socket.io

export class CricWebRTCClient {
  constructor(options = {}) {
    this.signalingUrl = options.signalingUrl || window.CRIC_SIGNALING_URL || 'http://localhost:3001';
    this.roomId = options.roomId;
    this.role = options.role; // 'camera', 'director', 'viewer'
    this.cameraLabel = options.cameraLabel;
    this.cameraMetadata = options.cameraMetadata || {};

    this.socket = null;
    this.peerConnections = new Map(); // remoteId -> RTCPeerConnection
    this.localStream = null;
    this.isConnected = false;
    this.isCameraActive = false;
    this.cameraId = null;
    this.activeCameraId = null;
    this.cameras = [];
    this.scoreboard = null;
    this.graphics = null;

    // Callbacks
    this.onCamerasUpdate = options.onCamerasUpdate || (() => {});
    this.onActiveCameraChange = options.onActiveCameraChange || (() => {});
    this.onScoreboardUpdate = options.onScoreboardUpdate || (() => {});
    this.onGraphicsUpdate = options.onGraphicsUpdate || (() => {});
    this.onCameraStatusChange = options.onCameraStatusChange || (() => {});
    this.onReplayStart = options.onReplayStart || (() => {});
    this.onReplayEnd = options.onReplayEnd || (() => {});
    this.onDRSControl = options.onDRSControl || (() => {});
    this.onAudioMixerUpdate = options.onAudioMixerUpdate || (() => {});
    this.onDirectorCommentary = options.onDirectorCommentary || (() => {});
    this.onError = options.onError || ((err) => console.error(err));
    this.onConnected = options.onConnected || (() => {});
    this.onDisconnected = options.onDisconnected || (() => {});

    // ICE servers configuration
    this.iceServers = [
      { urls: 'stun:stun.l.google.com:19302' },
      { urls: 'stun:stun1.l.google.com:19302' }
    ];

    // Add TURN servers if configured
    if (window.CRIC_TURN_URLS) {
      const urls = window.CRIC_TURN_URLS.split(',').map(u => u.trim());
      urls.forEach(url => {
        this.iceServers.push({
          urls: url,
          username: window.CRIC_TURN_USERNAME,
          credential: window.CRIC_TURN_PASSWORD
        });
      });
    }

    // Media constraints
    this.videoConstraints = {
      facingMode: { ideal: 'environment' },
      width: { ideal: 1280 },
      height: { ideal: 720 },
      frameRate: { ideal: 30 }
    };
    this.audioConstraints = {
      echoCancellation: true,
      noiseSuppression: true,
      autoGainControl: true
    };
  }

  async connect() {
    return new Promise((resolve, reject) => {
      try {
        // Load Socket.io client dynamically
        this.loadSocketIO().then(() => {
          this.socket = io(this.signalingUrl, {
            transports: ['websocket', 'polling'],
            reconnection: true,
            reconnectionAttempts: 10,
            reconnectionDelay: 1000,
            reconnectionDelayMax: 5000
          });

          this.socket.on('connect', () => {
            console.log('[CricWebRTC] Connected to signaling server');
            this.isConnected = true;
            this.joinRoom();
            this.onConnected();
          });

          this.socket.on('disconnect', (reason) => {
            console.log('[CricWebRTC] Disconnected:', reason);
            this.isConnected = false;
            this.onDisconnected(reason);
          });

          this.socket.on('connect_error', (err) => {
            console.error('[CricWebRTC] Connection error:', err);
            this.onError(err);
            if (!this.isConnected) reject(err);
          });

          // Room events
          this.socket.on('camera-roster-update', (data) => {
            this.cameras = data.cameras;
            this.activeCameraId = data.activeCameraId;
            this.onCamerasUpdate(data.cameras, data.activeCameraId);
          });

          this.socket.on('active-camera-changed', (data) => {
            this.activeCameraId = data.activeCameraId;
            this.onActiveCameraChange(data);
          });

          this.socket.on('camera-status', (data) => {
            this.isCameraActive = data.isActive;
            this.onCameraStatusChange(data.isActive);
          });

          this.socket.on('scoreboard-update', (data) => {
            this.scoreboard = data;
            this.onScoreboardUpdate(data);
          });

          this.socket.on('commentary-update', (data) => {
            if (this.scoreboard) {
              this.scoreboard.commentary = data;
              this.onScoreboardUpdate(this.scoreboard);
            }
          });

          this.socket.on('graphics-update', (data) => {
            this.graphics = data;
            this.onGraphicsUpdate(data);
          });

          this.socket.on('audio-mixer-update', (data) => {
            this.onAudioMixerUpdate(data);
          });

          this.socket.on('director-commentary', (data) => {
            this.onDirectorCommentary(data);
          });

          // Replay & DRS
          this.socket.on('replay-start', (data) => {
            this.onReplayStart(data);
          });

          this.socket.on('replay-end', () => {
            this.onReplayEnd();
          });

          this.socket.on('drs-control', (data) => {
            this.onDRSControl(data);
          });

          // WebRTC signaling
          this.socket.on('camera-offer', async (data) => {
            await this.handleOffer(data.cameraId, data.offer);
          });

          this.socket.on('camera-answer', async (data) => {
            await this.handleAnswer(data.cameraId, data.answer);
          });

          this.socket.on('camera-ice-candidate', async (data) => {
            await this.handleIceCandidate(data.cameraId, data.candidate);
          });

          this.socket.on('viewer-offer', async (data) => {
            await this.handleViewerOffer(data.viewerId, data.offer);
          });

          this.socket.on('viewer-ice-candidate', async (data) => {
            await this.handleViewerIceCandidate(data.viewerId, data.candidate);
          });

          resolve();
        }).catch(reject);
      } catch (err) {
        reject(err);
      }
    });
  }

  loadSocketIO() {
    return new Promise((resolve, reject) => {
      if (typeof io !== 'undefined') {
        resolve();
        return;
      }
      const script = document.createElement('script');
      script.src = `${this.signalingUrl}/socket.io/socket.io.js`;
      script.onload = resolve;
      script.onerror = reject;
      document.head.appendChild(script);
    });
  }

  joinRoom() {
    this.socket.emit('join-room', {
      roomId: this.roomId,
      role: this.role,
      cameraLabel: this.cameraLabel,
      cameraMetadata: this.cameraMetadata
    }, (response) => {
      if (response.success) {
        this.cameraId = response.cameraId;
        console.log('[CricWebRTC] Joined room:', this.roomId, 'as', this.role, 'cameraId:', this.cameraId);
      } else {
        console.error('[CricWebRTC] Join room failed:', response.error);
        this.onError(new Error(response.error));
      }
    });
  }

  // ===== CAMERA METHODS =====
  async startCamera() {
    try {
      this.localStream = await navigator.mediaDevices.getUserMedia({
        video: this.videoConstraints,
        audio: this.audioConstraints
      });

      // Start sending replay buffer chunks
      this.startReplayBuffer();

      return this.localStream;
    } catch (err) {
      console.error('[CricWebRTC] Camera access error:', err);
      this.onError(err);
      throw err;
    }
  }

  async stopCamera() {
    if (this.localStream) {
      this.localStream.getTracks().forEach(track => track.stop());
      this.localStream = null;
    }
    this.stopReplayBuffer();

    // Close all peer connections
    this.peerConnections.forEach((pc, id) => {
      pc.close();
    });
    this.peerConnections.clear();
  }

  flipCamera() {
    if (this.localStream) {
      const videoTrack = this.localStream.getVideoTracks()[0];
      if (videoTrack) {
        const newFacingMode = this.videoConstraints.facingMode.ideal === 'environment' ? 'user' : 'environment';
        this.videoConstraints.facingMode = { ideal: newFacingMode };
        this.restartCamera();
      }
    }
  }

  async restartCamera() {
    await this.stopCamera();
    await this.startCamera();
    // Re-negotiate all connections
    this.renegotiateAll();
  }

  toggleMic(muted) {
    if (this.localStream) {
      const audioTracks = this.localStream.getAudioTracks();
      audioTracks.forEach(track => track.enabled = !muted);
    }
  }

  // ===== REPLAY BUFFER =====
  startReplayBuffer() {
    if (!this.localStream) return;

    const canvas = document.createElement('canvas');
    canvas.width = 1280;
    canvas.height = 720;
    const ctx = canvas.getContext('2d');

    const video = document.createElement('video');
    video.srcObject = this.localStream;
    video.play();

    this.replayInterval = setInterval(() => {
      if (!this.localStream || this.localStream.active === false) return;

      ctx.drawImage(video, 0, 0, canvas.width, canvas.height);
      canvas.toBlob((blob) => {
        if (blob && this.socket && this.socket.connected) {
          this.socket.emit('camera-replay-chunk', { chunk: blob });
        }
      }, 'image/webm', 0.8);
    }, 2000); // 2-second chunks
  }

  stopReplayBuffer() {
    if (this.replayInterval) {
      clearInterval(this.replayInterval);
      this.replayInterval = null;
    }
  }

  // ===== WEBRTC SIGNALING =====
  createPeerConnection(remoteId, isViewer = false) {
    const pc = new RTCPeerConnection({
      iceServers: this.iceServers,
      bundlePolicy: 'max-bundle'
    });

    pc.onicecandidate = (event) => {
      if (event.candidate) {
        if (isViewer) {
          this.socket.emit('camera-ice-candidate', {
            viewerId: remoteId,
            candidate: event.candidate
          });
        } else {
          this.socket.emit('camera-ice-candidate', {
            cameraId: remoteId,
            candidate: event.candidate
          });
        }
      }
    };

    pc.onconnectionstatechange = () => {
      console.log(`[CricWebRTC] Connection ${remoteId} state:`, pc.connectionState);
      if (pc.connectionState === 'failed' || pc.connectionState === 'disconnected') {
        pc.close();
        this.peerConnections.delete(remoteId);
      }
    };

    if (this.localStream) {
      this.localStream.getTracks().forEach(track => {
        pc.addTrack(track, this.localStream);
      });
    }

    this.peerConnections.set(remoteId, pc);
    return pc;
  }

  async handleOffer(cameraId, offer) {
    let pc = this.peerConnections.get(cameraId);
    if (!pc) {
      pc = this.createPeerConnection(cameraId, false);
    }

    await pc.setRemoteDescription(new RTCSessionDescription(offer));
    const answer = await pc.createAnswer();
    await pc.setLocalDescription(answer);

    this.socket.emit('camera-answer', {
      cameraId,
      answer: pc.localDescription
    });
  }

  async handleAnswer(cameraId, answer) {
    const pc = this.peerConnections.get(cameraId);
    if (pc) {
      await pc.setRemoteDescription(new RTCSessionDescription(answer));
    }
  }

  async handleIceCandidate(cameraId, candidate) {
    const pc = this.peerConnections.get(cameraId);
    if (pc && pc.remoteDescription) {
      try {
        await pc.addIceCandidate(new RTCIceCandidate(candidate));
      } catch (err) {
        console.warn('[CricWebRTC] ICE candidate error:', err);
      }
    }
  }

  async handleViewerOffer(viewerId, offer) {
    const pc = this.createPeerConnection(viewerId, true);
    await pc.setRemoteDescription(new RTCSessionDescription(offer));
    const answer = await pc.createAnswer();
    await pc.setLocalDescription(answer);

    this.socket.emit('viewer-answer', {
      viewerId,
      answer: pc.localDescription
    });
  }

  async handleViewerIceCandidate(viewerId, candidate) {
    const pc = this.peerConnections.get(viewerId);
    if (pc && pc.remoteDescription) {
      try {
        await pc.addIceCandidate(new RTCIceCandidate(candidate));
      } catch (err) {
        console.warn('[CricWebRTC] Viewer ICE candidate error:', err);
      }
    }
  }

  async renegotiateAll() {
    for (const [id, pc] of this.peerConnections) {
      if (pc.connectionState === 'connected') {
        try {
          const offer = await pc.createOffer();
          await pc.setLocalDescription(offer);
          if (id.startsWith('viewer_')) {
            this.socket.emit('viewer-offer', { viewerId: id, offer: pc.localDescription });
          } else {
            this.socket.emit('camera-offer', { cameraId: id, offer: pc.localDescription });
          }
        } catch (err) {
          console.warn('[CricWebRTC] Renegotiation failed for', id, err);
        }
      }
    }
  }

  // ===== DIRECTOR METHODS =====
  switchCamera(cameraId) {
    if (this.role !== 'director') return;
    this.socket.emit('director-switch-camera', { cameraId });
  }

  updateAudioMixer(settings) {
    if (this.role !== 'director') return;
    this.socket.emit('director-audio-mixer', settings);
  }

  sendCommentary(audioData) {
    if (this.role !== 'director') return;
    this.socket.emit('director-commentary', { audio: audioData });
  }

  updateScoreboard(data) {
    if (this.role !== 'director') return;
    this.socket.emit('scoreboard-update', data);
  }

  addCommentary(data) {
    if (this.role !== 'director') return;
    this.socket.emit('commentary-add', data);
  }

  triggerEventBanner(type, text, duration = 3000) {
    if (this.role !== 'director') return;
    this.socket.emit('graphics-event-banner', { type, text, duration });
  }

  setSponsorLogo(url, visible = true) {
    if (this.role !== 'director') return;
    this.socket.emit('graphics-sponsor-logo', { url, visible });
  }

  triggerReplay(cameraId, duration = 15000, speed = 0.5) {
    if (this.role !== 'director') return;
    this.socket.emit('replay-trigger', { cameraId, duration, speed });
  }

  drsPause() {
    if (this.role !== 'director') return;
    this.socket.emit('drs-pause');
  }

  drsStep(direction) {
    if (this.role !== 'director') return;
    this.socket.emit('drs-step', { direction });
  }

  drsZoom(zoom) {
    if (this.role !== 'director') return;
    this.socket.emit('drs-zoom', { zoom });
  }

  saveReplayHighlight(cameraId, filename) {
    if (this.role !== 'director') return;
    this.socket.emit('replay-save-highlight', { cameraId, filename });
  }

  // ===== CLEANUP =====
  disconnect() {
    this.stopCamera();
    if (this.socket) {
      this.socket.disconnect();
      this.socket = null;
    }
    this.isConnected = false;
  }
}

// Auto-initialize global config from meta tags
if (typeof window !== 'undefined') {
  window.CricWebRTCClient = CricWebRTCClient;
}