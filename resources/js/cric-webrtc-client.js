// CricApp Multi-Camera Broadcast Client
// Built-in Laravel HTTP Signaling (zero external Node server required!)
// Media Transport: Agora RTC v4 (reliable across 5G/4G/Wi-Fi NATs) with WebRTC P2P fallback

export class CricWebRTCClient {
  constructor(options = {}) {
    this.apiBase = options.apiBase || `${window.location.origin}/api/broadcast-rooms`;
    this.roomId = options.roomId;
    this.role = options.role || 'viewer'; // 'camera', 'director', 'viewer'
    this.cameraLabel = options.cameraLabel || '';
    this.cameraMetadata = options.cameraMetadata || {};

    this.peerId = null;
    this.cameraId = null;
    this.uid = null;
    this.activeCameraId = null;
    this.activeCameraUid = null;
    this.cameras = [];
    this.scoreboard = null;
    this.graphics = null;
    this.isConnected = false;
    this.isCameraActive = false;
    this.isBroadcasting = false;

    // Agora RTC state
    this.agoraConfig = null;
    this.agoraClient = null;
    this.agoraJoined = false;
    this.localAudioTrack = null;
    this.localVideoTrack = null;
    this.agoraRemoteUsers = new Map(); // uid -> { videoTrack, audioTrack }
    this.transportMode = 'agora'; // 'agora' or 'p2p'

    // WebRTC P2P fallback state
    this.peerConnections = new Map(); // remotePeerId -> RTCPeerConnection
    this.pendingIceCandidates = new Map();
    this.remoteStreams = new Map(); // cameraId -> MediaStream
    this.localStream = null;
    this.pollTimer = null;
    this.lastActiveCamCheck = null;
    this.lastViewersCount = 0;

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

    // ICE servers for WebRTC P2P fallback
    this.iceServers = [
      { urls: 'stun:stun.l.google.com:19302' },
      { urls: 'stun:stun1.l.google.com:19302' },
      { urls: 'stun:stun2.l.google.com:19302' },
      { urls: 'stun:stun3.l.google.com:19302' }
    ];
    if (window.CRIC_TURN_URLS) {
      window.CRIC_TURN_URLS.split(',').map(u => u.trim()).filter(Boolean).forEach(url => {
        this.iceServers.push({
          urls: url,
          username: window.CRIC_TURN_USERNAME,
          credential: window.CRIC_TURN_PASSWORD
        });
      });
    }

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

  async apiPost(path, body = {}) {
    const res = await fetch(`${this.apiBase}/${encodeURIComponent(this.roomId)}${path}`, {
      method: 'POST',
      headers: {
        'Content-Type': 'application/json',
        'Accept': 'application/json'
      },
      body: JSON.stringify(body)
    });
    if (!res.ok) {
      throw new Error(`Broadcast API error (${res.status})`);
    }
    return res.json();
  }

  async apiGet(path) {
    const res = await fetch(`${this.apiBase}/${encodeURIComponent(this.roomId)}${path}`, {
      headers: { 'Accept': 'application/json' }
    });
    if (!res.ok) {
      throw new Error(`Broadcast API error (${res.status})`);
    }
    return res.json();
  }

  async connect() {
    const data = await this.apiPost('/join', {
      role: this.role,
      cameraLabel: this.cameraLabel,
      cameraMetadata: this.cameraMetadata
    });

    if (!data.success) {
      throw new Error(data.error || 'Failed to join broadcast room');
    }

    this.peerId = data.peerId;
    this.cameraId = data.cameraId || null;
    this.uid = data.uid || null;
    this.activeCameraId = data.activeCameraId || null;
    this.activeCameraUid = data.activeCameraUid || null;
    this.cameras = data.cameras || [];
    this.scoreboard = data.scoreboard || null;
    this.graphics = data.graphics || null;
    this.agoraConfig = data.agora || null;
    this.lastActiveCamCheck = this.activeCameraId;
    this.lastViewersCount = data.viewerCount || 0;

    // Initialize Agora subscriber for Director / Viewer if enabled
    if (this.agoraConfig && this.agoraConfig.enabled && typeof window.AgoraRTC !== 'undefined') {
      this.transportMode = 'agora';
      if (this.role === 'director' || this.role === 'viewer') {
        try {
          await this.initAgoraAudience();
        } catch (err) {
          console.warn('[CricBroadcast] Agora audience fallback to P2P:', err);
          this.transportMode = 'p2p';
        }
      }
    } else {
      this.transportMode = 'p2p';
    }

    this.isConnected = true;

    // Fire initial state callbacks
    this.onCamerasUpdate(this.cameras, this.activeCameraId);
    if (this.role === 'camera' && data.isActive !== undefined) {
      this.isCameraActive = !!data.isActive;
      this.onCameraStatusChange(this.isCameraActive);
    }
    if (this.scoreboard) this.onScoreboardUpdate(this.scoreboard);
    if (this.graphics) this.onGraphicsUpdate(this.graphics);
    this.onRoomViewersUpdate(this.lastViewersCount);

    this.onConnected();
    this.startPolling();

    // Auto-cleanup camera on tab close
    if (this.role === 'camera') {
      window.addEventListener('beforeunload', this._handleUnload = () => {
        if (this.cameraId) {
          fetch(`${this.apiBase}/${encodeURIComponent(this.roomId)}/camera-stop`, {
            method: 'POST',
            keepalive: true,
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ cameraId: this.cameraId, remove: true })
          }).catch(() => {});
        }
      });
    }

    return data;
  }

  async initAgoraAudience() {
    if (this.agoraJoined || !this.agoraConfig?.enabled || typeof window.AgoraRTC === 'undefined') return;
    const AgoraRTC = window.AgoraRTC;
    AgoraRTC.setLogLevel(3); // errors only

    this.agoraClient = AgoraRTC.createClient({ mode: 'live', codec: 'vp8' });
    await this.agoraClient.setClientRole('audience');

    this.agoraClient.on('user-published', async (user, mediaType) => {
      try {
        await this.agoraClient.subscribe(user, mediaType);
        const existing = this.agoraRemoteUsers.get(user.uid) || {};
        if (mediaType === 'video') existing.videoTrack = user.videoTrack;
        if (mediaType === 'audio') existing.audioTrack = user.audioTrack;
        this.agoraRemoteUsers.set(user.uid, existing);
        this.emitAgoraStreamForUid(user.uid);
      } catch (e) {
        console.warn('[CricBroadcast] Subscribe error for uid', user.uid, e);
      }
    });

    this.agoraClient.on('user-unpublished', (user, mediaType) => {
      const existing = this.agoraRemoteUsers.get(user.uid);
      if (!existing) return;
      if (mediaType === 'video') existing.videoTrack = null;
      if (mediaType === 'audio') existing.audioTrack = null;
      if (!existing.videoTrack && !existing.audioTrack) {
        this.agoraRemoteUsers.delete(user.uid);
      }
    });

    await this.agoraClient.join(
      this.agoraConfig.appId,
      this.agoraConfig.channel,
      this.agoraConfig.token || null,
      null
    );
    this.agoraJoined = true;

    // Subscribe to any remote hosts already in the channel
    for (const user of (this.agoraClient.remoteUsers || [])) {
      if (user.hasVideo) {
        await this.agoraClient.subscribe(user, 'video');
        const existing = this.agoraRemoteUsers.get(user.uid) || {};
        existing.videoTrack = user.videoTrack;
        this.agoraRemoteUsers.set(user.uid, existing);
      }
      if (user.hasAudio) {
        await this.agoraClient.subscribe(user, 'audio');
        const existing = this.agoraRemoteUsers.get(user.uid) || {};
        existing.audioTrack = user.audioTrack;
        this.agoraRemoteUsers.set(user.uid, existing);
      }
      this.emitAgoraStreamForUid(user.uid);
    }
  }

  emitAgoraStreamForUid(uid) {
    const entry = this.agoraRemoteUsers.get(uid);
    if (!entry) return;
    const tracks = [];
    if (entry.videoTrack && typeof entry.videoTrack.getMediaStreamTrack === 'function') {
      tracks.push(entry.videoTrack.getMediaStreamTrack());
    }
    if (entry.audioTrack && typeof entry.audioTrack.getMediaStreamTrack === 'function') {
      tracks.push(entry.audioTrack.getMediaStreamTrack());
    }
    if (tracks.length === 0) return;

    const camId = `cam_${uid}`;
    const stream = new MediaStream(tracks);
    this.remoteStreams.set(camId, stream);

    if (this.role === 'director') {
      this.onRemoteTrack(camId, stream);
    } else if (this.role === 'viewer') {
      if (!this.activeCameraId || this.activeCameraId === camId || Number(this.activeCameraUid) === Number(uid)) {
        this.onRemoteTrack(camId, stream);
      }
    }
  }

  startPolling() {
    this.stopPolling();
    const intervalMs = this.role === 'viewer' ? 2000 : 1500;
    this.pollTimer = setInterval(() => this.pollRoomState(), intervalMs);
  }

  stopPolling() {
    if (this.pollTimer) {
      clearInterval(this.pollTimer);
      this.pollTimer = null;
    }
  }

  async pollRoomState() {
    if (!this.isConnected || !this.peerId) return;
    try {
      const qs = `?peerId=${encodeURIComponent(this.peerId)}&role=${encodeURIComponent(this.role)}`;
      const data = await this.apiGet(`/state${qs}`);
      if (!data.success) return;

      const prevCamerasJson = JSON.stringify(this.cameras);
      this.cameras = data.cameras || [];
      const prevActiveId = this.activeCameraId;
      this.activeCameraId = data.activeCameraId || null;
      this.activeCameraUid = data.activeCameraUid || null;

      if (JSON.stringify(this.cameras) !== prevCamerasJson || prevActiveId !== this.activeCameraId) {
        this.onCamerasUpdate(this.cameras, this.activeCameraId);
      }

      if (prevActiveId !== this.activeCameraId) {
        const activeCam = this.cameras.find(c => c.id === this.activeCameraId);
        this.onActiveCameraChange({
          activeCameraId: this.activeCameraId,
          activeCameraUid: this.activeCameraUid,
          cameraLabel: activeCam ? activeCam.label : null
        });

        if (this.role === 'camera') {
          this.isCameraActive = this.activeCameraId === this.cameraId;
          this.onCameraStatusChange(this.isCameraActive);
        } else if (this.role === 'viewer' && this.activeCameraId) {
          const stream = this.remoteStreams.get(this.activeCameraId);
          if (stream) {
            this.onRemoteTrack(this.activeCameraId, stream);
          }
        }
      }

      if (data.viewerCount !== undefined && data.viewerCount !== this.lastViewersCount) {
        this.lastViewersCount = data.viewerCount;
        this.onRoomViewersUpdate(data.viewerCount);
      }

      if (data.scoreboard && this.role !== 'director') {
        this.scoreboard = data.scoreboard;
        this.onScoreboardUpdate(data.scoreboard);
      }

      if (data.graphics && this.role !== 'director') {
        this.graphics = data.graphics;
        this.onGraphicsUpdate(data.graphics);
      }

      // Process any P2P fallback signals addressed to this peer
      if (this.transportMode === 'p2p') {
        if (this.role === 'camera' && this.isBroadcasting && this.localStream && data.directorId && !this.peerConnections.has(data.directorId)) {
          await this.createAndSendOffer(data.directorId);
        }
        if (this.role === 'viewer' && this.activeCameraId && !this.peerConnections.has(this.activeCameraId)) {
          this.apiPost('/signal', {
            targetId: this.activeCameraId,
            fromId: this.peerId,
            type: 'request-offer',
            payload: {}
          }).catch(() => {});
        }
      }

      if (Array.isArray(data.signals) && data.signals.length > 0) {
        for (const sig of data.signals) {
          await this.handleIncomingSignal(sig);
        }
      }
    } catch (err) {
      // Transient polling errors do not kill broadcast
      console.warn('[CricBroadcast] Poll warning:', err?.message || err);
    }
  }

  // ===== CAMERA METHODS =====
  async startCamera() {
    let usedAgora = false;

    if (this.agoraConfig && this.agoraConfig.enabled && typeof window.AgoraRTC !== 'undefined') {
      try {
        const AgoraRTC = window.AgoraRTC;
        AgoraRTC.setLogLevel(3);

        if (this.agoraClient && this.agoraJoined) {
          try { await this.agoraClient.leave(); } catch (e) {}
          this.agoraJoined = false;
        }

        this.agoraClient = AgoraRTC.createClient({ mode: 'live', codec: 'vp8' });
        await this.agoraClient.setClientRole('host');
        await this.agoraClient.join(
          this.agoraConfig.appId,
          this.agoraConfig.channel,
          this.agoraConfig.token || null,
          Number(this.uid)
        );
        this.agoraJoined = true;

        const encoderConfig = this.getAgoraEncoderConfig();
        const [audioTrack, videoTrack] = await AgoraRTC.createMicrophoneAndCameraTracks(
          { AEC: true, ANS: true },
          { facingMode: this.videoConstraints.facingMode?.ideal || 'environment', encoderConfig }
        );

        this.localAudioTrack = audioTrack;
        this.localVideoTrack = videoTrack;
        await this.agoraClient.publish([audioTrack, videoTrack]);

        this.localStream = new MediaStream([
          videoTrack.getMediaStreamTrack(),
          audioTrack.getMediaStreamTrack()
        ]);
        usedAgora = true;
        this.transportMode = 'agora';
      } catch (agoraErr) {
        console.warn('[CricBroadcast] Agora camera start failed, falling back to WebRTC P2P:', agoraErr);
        usedAgora = false;
      }
    }

    if (!usedAgora) {
      this.transportMode = 'p2p';
      this.localStream = await navigator.mediaDevices.getUserMedia({
        video: this.videoConstraints,
        audio: this.audioConstraints
      });
    }

    this.isBroadcasting = true;

    const readyRes = await this.apiPost('/camera-ready', {
      cameraId: this.cameraId,
      label: this.cameraLabel
    });

    if (readyRes && readyRes.success) {
      this.activeCameraId = readyRes.activeCameraId || null;
      this.isCameraActive = !!readyRes.isActive;
      this.onCameraStatusChange(this.isCameraActive);
    }

    return this.localStream;
  }

  getAgoraEncoderConfig() {
    const h = this.videoConstraints?.height?.ideal || 720;
    if (h >= 720) return '720p_1';
    if (h >= 480) return '480p_1';
    return '360p_1';
  }

  async stopCamera() {
    this.isBroadcasting = false;

    if (this.cameraId) {
      this.apiPost('/camera-stop', { cameraId: this.cameraId }).catch(() => {});
    }

    if (this.localAudioTrack) {
      try { this.localAudioTrack.stop(); this.localAudioTrack.close(); } catch (e) {}
      this.localAudioTrack = null;
    }
    if (this.localVideoTrack) {
      try { this.localVideoTrack.stop(); this.localVideoTrack.close(); } catch (e) {}
      this.localVideoTrack = null;
    }

    if (this.agoraClient && this.agoraJoined) {
      try { await this.agoraClient.leave(); } catch (e) {}
      this.agoraJoined = false;
      this.agoraClient = null;
    }

    if (this.localStream) {
      this.localStream.getTracks().forEach(track => {
        try { track.stop(); } catch (e) {}
      });
      this.localStream = null;
    }

    this.peerConnections.forEach((pc) => pc.close());
    this.peerConnections.clear();
    this.pendingIceCandidates.clear();
  }

  async flipCamera() {
    const current = this.videoConstraints.facingMode?.ideal || 'environment';
    const next = current === 'environment' ? 'user' : 'environment';
    this.videoConstraints.facingMode = { ideal: next };
    if (this.isBroadcasting) {
      return this.restartCamera();
    }
  }

  async restartCamera() {
    const savedLabel = this.cameraLabel;
    await this.stopCamera();
    this.cameraLabel = savedLabel;
    return this.startCamera();
  }

  toggleMic(muted) {
    if (this.localAudioTrack && typeof this.localAudioTrack.setEnabled === 'function') {
      this.localAudioTrack.setEnabled(!muted).catch(() => {});
    }
    if (this.localStream) {
      this.localStream.getAudioTracks().forEach(track => { track.enabled = !muted; });
    }
  }

  // ===== WEBRTC P2P FALLBACK SIGNALING =====
  async handleIncomingSignal(sig) {
    if (!sig || !sig.type) return;
    if (sig.type === 'request-offer' && this.role === 'camera' && this.localStream) {
      await this.createAndSendOffer(sig.fromId);
    } else if (sig.type === 'offer') {
      await this.handleOffer(sig.fromId, sig.payload);
    } else if (sig.type === 'answer') {
      await this.handleAnswer(sig.fromId, sig.payload);
    } else if (sig.type === 'ice') {
      await this.handleIceCandidate(sig.fromId, sig.payload);
    }
  }

  createPeerConnection(remoteId) {
    const existing = this.peerConnections.get(remoteId);
    if (existing) {
      existing.close();
      this.peerConnections.delete(remoteId);
    }
    const pc = new RTCPeerConnection({ iceServers: this.iceServers, bundlePolicy: 'max-bundle' });

    pc.onicecandidate = (event) => {
      if (event.candidate) {
        this.apiPost('/signal', {
          targetId: remoteId,
          fromId: this.peerId,
          type: 'ice',
          payload: event.candidate
        }).catch(() => {});
      }
    };

    pc.ontrack = (event) => {
      const stream = event.streams && event.streams[0] ? event.streams[0] : new MediaStream([event.track]);
      this.remoteStreams.set(remoteId, stream);
      this.onRemoteTrack(remoteId, stream);
    };

    if (this.localStream && this.role === 'camera') {
      this.localStream.getTracks().forEach(track => pc.addTrack(track, this.localStream));
    }

    this.peerConnections.set(remoteId, pc);
    return pc;
  }

  async createAndSendOffer(targetId) {
    if (this.role !== 'camera' || !this.localStream || !targetId) return;
    const pc = this.createPeerConnection(targetId);
    const offer = await pc.createOffer();
    await pc.setLocalDescription(offer);
    await this.apiPost('/signal', {
      targetId,
      fromId: this.peerId,
      type: 'offer',
      payload: pc.localDescription
    });
  }

  async flushIceCandidates(remoteId, pc) {
    const queued = this.pendingIceCandidates.get(remoteId);
    if (!queued || !queued.length) return;
    this.pendingIceCandidates.delete(remoteId);
    for (const candidate of queued) {
      try { await pc.addIceCandidate(new RTCIceCandidate(candidate)); } catch (e) {}
    }
  }

  async handleOffer(remoteId, offer) {
    const pc = this.createPeerConnection(remoteId);
    await pc.setRemoteDescription(new RTCSessionDescription(offer));
    await this.flushIceCandidates(remoteId, pc);
    const answer = await pc.createAnswer();
    await pc.setLocalDescription(answer);
    await this.apiPost('/signal', {
      targetId: remoteId,
      fromId: this.peerId,
      type: 'answer',
      payload: pc.localDescription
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
      try { await pc.addIceCandidate(new RTCIceCandidate(candidate)); } catch (e) {}
    } else {
      if (!this.pendingIceCandidates.has(remoteId)) this.pendingIceCandidates.set(remoteId, []);
      this.pendingIceCandidates.get(remoteId).push(candidate);
    }
  }

  // ===== DIRECTOR CONTROLS =====
  switchCamera(cameraId) {
    if (this.role !== 'director') return;
    this.apiPost('/switch', { cameraId }).then((res) => {
      if (res.success) {
        this.activeCameraId = res.activeCameraId;
        this.activeCameraUid = res.activeCameraUid;
        this.cameras = res.cameras || this.cameras;
        this.onCamerasUpdate(this.cameras, this.activeCameraId);
        this.onActiveCameraChange({ activeCameraId: res.activeCameraId, activeCameraUid: res.activeCameraUid });
      }
    }).catch((err) => this.onError(err));
  }

  updateCameraLabel(cameraId, label) {
    if (this.role !== 'director') return;
    this.apiPost('/camera-label', { cameraId, label }).catch(() => {});
  }

  updateAudioMixer(settings) {
    this.onAudioMixerUpdate(settings);
  }

  sendCommentary() {}

  updateScoreboard(data) {
    if (this.role !== 'director') return;
    this.scoreboard = data;
    this.apiPost('/scoreboard', data).catch(() => {});
  }

  addCommentary(data) {
    if (this.role !== 'director') return;
    const list = Array.isArray(this.scoreboard?.commentary) ? [...this.scoreboard.commentary] : [];
    list.unshift({ ...data, timestamp: Date.now() });
    this.updateScoreboard({ commentary: list.slice(0, 50) });
  }

  updateGraphics(graphics) {
    if (this.role !== 'director') return;
    this.graphics = graphics;
    this.apiPost('/graphics', graphics).catch(() => {});
  }

  triggerEventBanner(type, text, duration = 3000) {
    if (this.role !== 'director') return;
    this.apiPost('/graphics', {
      eventBanner: { type, text, visible: true, duration }
    }).catch(() => {});
  }

  setSponsorLogo(url, visible = true) {
    if (this.role !== 'director') return;
    this.apiPost('/graphics', {
      sponsorLogo: { url, visible }
    }).catch(() => {});
  }

  triggerReplay(cameraId, duration = 15000, speed = 0.5) {
    if (this.role !== 'director') return;
    this.apiPost('/graphics', {
      replayMode: true,
      replayCameraId: cameraId,
      replaySpeed: speed
    }).catch(() => {});
  }

  drsPause() {}
  drsStep() {}
  drsZoom() {}
  saveReplayHighlight() {}

  async disconnect(stopMedia = true) {
    this.stopPolling();
    if (this._handleUnload) {
      window.removeEventListener('beforeunload', this._handleUnload);
    }
    if (stopMedia) {
      await this.stopCamera();
    } else {
      this.peerConnections.forEach((pc) => pc.close());
      this.peerConnections.clear();
      this.pendingIceCandidates.clear();
    }
    this.isConnected = false;
  }
}

if (typeof window !== 'undefined') {
  window.CricWebRTCClient = CricWebRTCClient;
}
