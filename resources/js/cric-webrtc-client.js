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
    this.pendingIceCandidates = new Map(); // remoteId -> RTCIceCandidateInit[]
    this.remoteStreams = new Map(); // cameraId -> MediaStream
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
    this.onRemoteTrack = options.onRemoteTrack || (() => {});
    this.onRoomViewersUpdate = options.onRoomViewersUpdate || (() => {});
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

          let settled = false;

          this.socket.on('connect', () => {
            console.log('[CricWebRTC] Connected to signaling server');
            this.isConnected = true;
            this.joinRoom().then(() => {
              this.onConnected();
              if (!settled) {
                settled = true;
                resolve();
              }
            }).catch((err) => {
              this.onError(err);
              if (!settled) {
                settled = true;
                reject(err);
              }
            });
          });

          this.socket.on('disconnect', (reason) => {
            console.log('[CricWebRTC] Disconnected:', reason);
            this.isConnected = false;
            this.onDisconnected(reason);
          });

          this.socket.on('connect_error', (err) => {
            const safeErr = err instanceof Error ? err : new Error(err?.message || 'Signaling server unreachable');
            console.error('[CricWebRTC] Connection error:', safeErr);
            this.onError(safeErr);
            if (!settled) {
              settled = true;
              reject(safeErr);
            }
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

          this.socket.on('room-viewers-update', (data) => {
            this.onRoomViewersUpdate(data?.viewerCount ?? 0);
          });

          // WebRTC signaling
          this.socket.on('request-offer', async (data) => {
            await this.createAndSendOffer(data.targetId);
          });

          this.socket.on('camera-offer', async (data) => {
            await this.handleOffer(data.cameraId, data.offer);
          });

          this.socket.on('camera-answer', async (data) => {
            await this.handleAnswer(data.fromId || data.cameraId, data.answer);
          });

          this.socket.on('camera-ice-candidate', async (data) => {
            const remoteKey = this.role === 'camera' ? (data.fromId || data.cameraId) : (data.cameraId || data.fromId);
            await this.handleIceCandidate(remoteKey, data.candidate);
          });
        }).catch((err) => {
          const safeErr = err instanceof Error ? err : new Error('Failed to load Socket.IO client from ' + this.signalingUrl);
          reject(safeErr);
        });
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
      script.onerror = () => reject(new Error('Cannot reach signaling server at ' + this.signalingUrl));
      document.head.appendChild(script);
    });
  }

  joinRoom() {
    return new Promise((resolve, reject) => {
      this.socket.emit('join-room', {
        roomId: this.roomId,
        role: this.role,
        cameraLabel: this.cameraLabel,
        cameraMetadata: this.cameraMetadata
      }, (response) => {
        if (response && response.success) {
          this.cameraId = response.cameraId || null;
          if (response.activeCameraId !== undefined) {
            this.activeCameraId = response.activeCameraId;
          }
          if (Array.isArray(response.cameras)) {
            this.cameras = response.cameras;
            this.onCamerasUpdate(response.cameras, response.activeCameraId);
          }
          if (response.isActive !== undefined) {
            this.isCameraActive = !!response.isActive;
            this.onCameraStatusChange(this.isCameraActive);
          }
          if (response.scoreboard) {
            this.scoreboard = response.scoreboard;
            this.onScoreboardUpdate(response.scoreboard);
          }
          if (response.graphics) {
            this.graphics = response.graphics;
            this.onGraphicsUpdate(response.graphics);
          }
          if (response.viewerCount !== undefined) {
            this.onRoomViewersUpdate(response.viewerCount);
          }
          console.log('[CricWebRTC] Joined room:', this.roomId, 'as', this.role, 'cameraId:', this.cameraId);
          resolve(response);
        } else {
          const err = new Error(response?.error || 'Failed to join room');
          console.error('[CricWebRTC] Join room failed:', err.message);
          reject(err);
        }
      });
    });
  }

  // ===== CAMERA METHODS =====
  async startCamera() {
    try {
      this.localStream = await navigator.mediaDevices.getUserMedia({
        video: this.videoConstraints,
        audio: this.audioConstraints
      });

      // Notify signaling server that camera media is ready so Director/Viewers receive offers
      if (this.socket && this.socket.connected) {
        this.socket.emit('camera-broadcast-ready');
      }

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
    if (this.socket && this.socket.connected && this.role === 'camera') {
      this.socket.emit('camera-broadcast-stopped');
    }

    if (this.localStream) {
      this.localStream.getTracks().forEach(track => track.stop());
      this.localStream = null;
    }
    this.stopReplayBuffer();

    // Close all peer connections
    this.peerConnections.forEach((pc) => {
      pc.close();
    });
    this.peerConnections.clear();
    this.pendingIceCandidates.clear();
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
  createPeerConnection(remoteId) {
    const existing = this.peerConnections.get(remoteId);
    if (existing) {
      existing.close();
      this.peerConnections.delete(remoteId);
    }

    const pc = new RTCPeerConnection({
      iceServers: this.iceServers,
      bundlePolicy: 'max-bundle'
    });

    pc.onicecandidate = (event) => {
      if (event.candidate && this.socket) {
        if (this.role === 'camera') {
          this.socket.emit('camera-ice-candidate', {
            targetId: remoteId,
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

    pc.ontrack = (event) => {
      const stream = event.streams && event.streams[0] ? event.streams[0] : new MediaStream([event.track]);
      this.remoteStreams.set(remoteId, stream);
      this.onRemoteTrack(remoteId, stream);
    };

    pc.onconnectionstatechange = () => {
      console.log(`[CricWebRTC] Connection ${remoteId} state:`, pc.connectionState);
      if (pc.connectionState === 'failed' || pc.connectionState === 'closed') {
        pc.close();
        this.peerConnections.delete(remoteId);
      }
    };

    if (this.localStream && this.role === 'camera') {
      this.localStream.getTracks().forEach(track => {
        pc.addTrack(track, this.localStream);
      });
    }

    this.peerConnections.set(remoteId, pc);
    return pc;
  }

  async createAndSendOffer(targetId) {
    if (this.role !== 'camera' || !this.localStream || !targetId) return;
    try {
      const pc = this.createPeerConnection(targetId);
      const offer = await pc.createOffer();
      await pc.setLocalDescription(offer);
      this.socket.emit('camera-offer', {
        targetId,
        offer: pc.localDescription
      });
    } catch (err) {
      console.warn('[CricWebRTC] Failed to create offer for', targetId, err);
    }
  }

  async flushIceCandidates(remoteId, pc) {
    const queued = this.pendingIceCandidates.get(remoteId);
    if (!queued || !queued.length) return;
    this.pendingIceCandidates.delete(remoteId);
    for (const candidate of queued) {
      try {
        await pc.addIceCandidate(new RTCIceCandidate(candidate));
      } catch (err) {
        console.warn('[CricWebRTC] Queued ICE candidate error:', err);
      }
    }
  }

  async handleOffer(cameraId, offer) {
    const pc = this.createPeerConnection(cameraId);
    await pc.setRemoteDescription(new RTCSessionDescription(offer));
    await this.flushIceCandidates(cameraId, pc);

    const answer = await pc.createAnswer();
    await pc.setLocalDescription(answer);

    this.socket.emit('camera-answer', {
      cameraId,
      answer: pc.localDescription
    });
  }

  async handleAnswer(remoteId, answer) {
    const pc = this.peerConnections.get(remoteId);
    if (pc) {
      await pc.setRemoteDescription(new RTCSessionDescription(answer));
      await this.flushIceCandidates(remoteId, pc);
    }
  }

  async handleIceCandidate(remoteId, candidate) {
    const pc = this.peerConnections.get(remoteId);
    if (pc && pc.remoteDescription) {
      try {
        await pc.addIceCandidate(new RTCIceCandidate(candidate));
      } catch (err) {
        console.warn('[CricWebRTC] ICE candidate error:', err);
      }
    } else {
      if (!this.pendingIceCandidates.has(remoteId)) {
        this.pendingIceCandidates.set(remoteId, []);
      }
      this.pendingIceCandidates.get(remoteId).push(candidate);
    }
  }

  async renegotiateAll() {
    for (const [targetId] of this.peerConnections) {
      await this.createAndSendOffer(targetId);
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