// CricApp Multi-Camera Pure WebRTC Broadcast Client
// 100% Self-Hosted via Laravel HTTP Signaling (Zero Agora / Zero External Node Server)

export class CricWebRTCClient {
  constructor(options = {}) {
    this.apiBase = options.apiBase || `${window.location.origin}/api/broadcast-rooms`;
    this.roomId = options.roomId;
    this.role = options.role || 'viewer'; // 'camera', 'director', 'viewer'
    this.authToken = options.authToken || '';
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
    this.directorOnline = false;
    this.directorId = null;
    this.directorIds = [];
    this.viewerIds = [];
    this.directorStream = null;
    this.transportMode = 'p2p';

    // WebRTC peer state
    this.peerConnections = new Map(); // remotePeerId -> RTCPeerConnection
    this.peerMeta = new Map(); // remotePeerId -> { lastOfferAt, lastRequestAt, state, iceState, disconnectedSince }
    this.relayPeerIds = new Set(); // viewerIds receiving program relay fallback from director
    this.camFirstSeenAt = new Map(); // cameraId -> timestamp
    this.pendingIceCandidates = new Map(); // remotePeerId -> RTCIceCandidateInit[]
    this.remoteStreams = new Map(); // remotePeerId -> MediaStream
    this.localStream = null;
    this.pollTimer = null;
    this.isPolling = false;
    this.lastActiveCamCheck = null;
    this.lastViewersCount = 0;

    // Callbacks
    this.onCamerasUpdate = options.onCamerasUpdate || (() => {});
    this.onActiveCameraChange = options.onActiveCameraChange || (() => {});
    this.onRemoteTrack = options.onRemoteTrack || (() => {});
    this.onDirectorStream = options.onDirectorStream || (() => {});
    this.onDirectorStreamRemoved = options.onDirectorStreamRemoved || (() => {});
    this.onCameraStreamRemoved = options.onCameraStreamRemoved || (() => {});
    this.onRoomViewersUpdate = options.onRoomViewersUpdate || (() => {});
    this.onScoreboardUpdate = options.onScoreboardUpdate || (() => {});
    this.onGraphicsUpdate = options.onGraphicsUpdate || (() => {});
    this.onCameraStatusChange = options.onCameraStatusChange || (() => {});
    this.onPeerStatsChange = options.onPeerStatsChange || (() => {});
    this.onReplayStart = options.onReplayStart || (() => {});
    this.onReplayEnd = options.onReplayEnd || (() => {});
    this.onDRSControl = options.onDRSControl || (() => {});
    this.onAudioMixerUpdate = options.onAudioMixerUpdate || (() => {});
    this.onDirectorCommentary = options.onDirectorCommentary || (() => {});
    this.onProgramRelayRequested = options.onProgramRelayRequested || (() => {});
    this.onUiVersion = options.onUiVersion || (() => {});
    this.onError = options.onError || ((err) => console.error(err));
    this.onConnected = options.onConnected || (() => {});
    this.onDisconnected = options.onDisconnected || (() => {});

    // Default STUN/TURN servers (overridden/augmented by backend /join response)
    this.iceServers = [
      { urls: 'stun:stun.l.google.com:19302' },
      { urls: 'stun:stun1.l.google.com:19302' },
      { urls: 'stun:stun2.l.google.com:19302' },
      { urls: 'stun:stun.cloudflare.com:3478' }
    ];
    if (window.CRIC_TURN_URLS) {
      window.CRIC_TURN_URLS.split(',').map(u => u.trim()).filter(Boolean).forEach(url => {
        const entry = { urls: url };
        if (window.CRIC_TURN_USERNAME) entry.username = window.CRIC_TURN_USERNAME;
        if (window.CRIC_TURN_PASSWORD) entry.credential = window.CRIC_TURN_PASSWORD;
        this.iceServers.push(entry);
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

  getTabDeviceId() {
    if (this.role !== 'camera') return '';
    try {
      const storageKey = `cric_cam_tab_${this.roomId}`;
      let id = sessionStorage.getItem(storageKey);
      if (!id) {
        id = 'tab_' + Math.random().toString(36).slice(2, 12);
        sessionStorage.setItem(storageKey, id);
      }
      return id;
    } catch (e) {
      return '';
    }
  }

  async apiPost(path, body = {}) {
    const headers = {
      'Content-Type': 'application/json',
      'Accept': 'application/json'
    };
    if (this.authToken) {
      headers['X-Broadcast-Token'] = this.authToken;
    }
    const res = await fetch(`${this.apiBase}/${encodeURIComponent(this.roomId)}${path}`, {
      method: 'POST',
      headers,
      body: JSON.stringify(body)
    });
    if (!res.ok) {
      let detail = `Broadcast API error (${res.status})`;
      try {
        const errJson = await res.json();
        if (errJson?.error) detail = `${errJson.error} (${res.status})`;
      } catch (e) {}
      throw new Error(detail);
    }
    return res.json();
  }

  async apiGet(path) {
    const headers = { 'Accept': 'application/json' };
    if (this.authToken) {
      headers['X-Broadcast-Token'] = this.authToken;
    }
    const res = await fetch(`${this.apiBase}/${encodeURIComponent(this.roomId)}${path}`, {
      headers
    });
    if (!res.ok) {
      let detail = `Broadcast API error (${res.status})`;
      try {
        const errJson = await res.json();
        if (errJson?.error) detail = `${errJson.error} (${res.status})`;
      } catch (e) {}
      throw new Error(detail);
    }
    return res.json();
  }

  async connect() {
    if (this._connectPromise) return this._connectPromise;
    this._connectPromise = (async () => {
      const data = await this.apiPost('/join', {
        role: this.role,
        cameraLabel: this.cameraLabel,
        cameraMetadata: this.cameraMetadata,
        deviceId: this.getTabDeviceId()
      });

      if (!data.success) {
        throw new Error(data.error || 'Failed to join broadcast room');
      }

      this.peerId = data.peerId;
      this.cameraId = data.cameraId || null;
      this.uid = data.uid || null;
      this.directorOnline = !!data.directorOnline;
      this.directorId = data.directorId || null;
      this.directorIds = Array.isArray(data.directorIds) ? data.directorIds : (data.directorId ? [data.directorId] : []);
      if (Array.isArray(data.viewerIds)) {
        this.viewerIds = data.viewerIds;
      }
      this.activeCameraId = data.activeCameraId || null;
      this.activeCameraUid = data.activeCameraUid || null;
      this.cameras = data.cameras || [];
      this.scoreboard = data.scoreboard || null;
      this.graphics = data.graphics || null;
      if (Array.isArray(data.iceServers) && data.iceServers.length > 0) {
        this.iceServers = data.iceServers;
      }
      this.lastActiveCamCheck = this.activeCameraId;
      this.lastViewersCount = data.viewerCount || 0;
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
      this.reconcileConnections();
      this.startPolling();

      // Auto-cleanup peer on tab close
      this._handleUnload = () => {
        if (!this.peerId) return;
        const payloadObj = { peerId: this.peerId, role: this.role };
        if (this.authToken) payloadObj.token = this.authToken;
        const payload = JSON.stringify(payloadObj);
        const url = `${this.apiBase}/${encodeURIComponent(this.roomId)}/leave`;
        if (navigator.sendBeacon) {
          navigator.sendBeacon(url, new Blob([payload], { type: 'application/json' }));
        } else {
          fetch(url, {
            method: 'POST',
            keepalive: true,
            headers: { 'Content-Type': 'application/json' },
            body: payload
          }).catch(() => {});
        }
      };
      window.addEventListener('beforeunload', this._handleUnload);
      window.addEventListener('pagehide', this._handleUnload);

      return data;
    })();
    return this._connectPromise;
  }

  getPollIntervalMs() {
    // Fast poll while actively negotiating WebRTC peers or waiting for video
    if (this.role === 'camera' && this.isBroadcasting && this.directorOnline && this.directorId) {
      const pc = this.peerConnections.get(this.directorId);
      if (!pc || pc.connectionState !== 'connected') return 600;
    }
    if (this.role === 'director') {
      const waitingForVideo = this.cameras.some(c => {
        if (!c.isBroadcasting) return false;
        const stream = this.remoteStreams.get(c.id);
        return !stream || stream.getVideoTracks().length === 0;
      });
      if (waitingForVideo) return 600;
    }
    if (this.role === 'viewer') {
      const activeCam = this.cameras.find(c => c.id === this.activeCameraId);
      if (activeCam && activeCam.isBroadcasting) {
        const stream = this.remoteStreams.get(this.activeCameraId);
        if (!stream || stream.getVideoTracks().length === 0) return 600;
      }
    }
    return this.role === 'viewer' ? 1800 : 1200;
  }

  startPolling() {
    this.stopPolling();
    const tick = async () => {
      if (!this.isConnected) return;
      await this.pollRoomState();
      if (this.isConnected) {
        this.pollTimer = setTimeout(tick, this.getPollIntervalMs());
      }
    };
    this.pollTimer = setTimeout(tick, 350);
  }

  stopPolling() {
    if (this.pollTimer) {
      clearTimeout(this.pollTimer);
      this.pollTimer = null;
    }
  }

  async pollRoomState() {
    if (!this.isConnected || !this.peerId || this.isPolling) return;
    this.isPolling = true;
    try {
      const bcastParam = this.role === 'camera' ? `&broadcasting=${this.isBroadcasting ? 1 : 0}` : '';
      const qs = `?peerId=${encodeURIComponent(this.peerId)}&role=${encodeURIComponent(this.role)}${bcastParam}`;
      const data = await this.apiGet(`/state${qs}`);
      if (!data.success) return;

      this.directorOnline = !!data.directorOnline;
      this.directorId = data.directorId || null;
      this.directorIds = Array.isArray(data.directorIds) ? data.directorIds : (data.directorId ? [data.directorId] : []);
      if (Array.isArray(data.viewerIds)) {
        this.viewerIds = data.viewerIds;
      }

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

      if (data.uiVersion) {
        this.onUiVersion(data.uiVersion);
      }

      if (Array.isArray(data.signals) && data.signals.length > 0) {
        for (const sig of data.signals) {
          try {
            await this.handleIncomingSignal(sig);
          } catch (sigErr) {
            console.warn('[CricWebRTC] Signal handling error:', sig?.type, sigErr);
          }
        }
      }

      if (this.role === 'camera' && this.cameraId && !this.cameras.some(c => c.id === this.cameraId)) {
        if (this.isBroadcasting) {
          this.apiPost('/camera-ready', {
            cameraId: this.cameraId,
            label: this.cameraLabel,
            uid: this.uid,
            deviceId: this.getTabDeviceId()
          }).catch(() => {});
        } else {
          this.apiPost('/join', {
            role: 'camera',
            cameraLabel: this.cameraLabel,
            cameraMetadata: this.cameraMetadata,
            deviceId: this.getTabDeviceId()
          }).then((joinData) => {
            if (joinData?.success) {
              this.peerId = joinData.peerId;
              this.cameraId = joinData.cameraId;
              this.uid = joinData.uid;
            }
          }).catch(() => {});
        }
      }

      await this.reconcileConnections();
    } catch (err) {
      console.warn('[CricWebRTC] Poll warning:', err?.message || err);
    } finally {
      this.isPolling = false;
    }
  }

  hasLiveVideoTrack(peerId) {
    const stream = this.remoteStreams.get(peerId);
    if (!stream) return false;
    return stream.getVideoTracks().some(t => t.readyState === 'live');
  }

  closePeer(remoteId) {
    const meta = this.peerMeta.get(remoteId);
    if (meta?.iceFlushTimer) {
      clearTimeout(meta.iceFlushTimer);
    }
    const pc = this.peerConnections.get(remoteId);
    if (pc) {
      try { pc.close(); } catch (e) {}
      this.peerConnections.delete(remoteId);
    }
    this.peerMeta.delete(remoteId);
    this.pendingIceCandidates.delete(remoteId);
    if (this.remoteStreams.has(remoteId)) {
      this.remoteStreams.delete(remoteId);
      this.onCameraStreamRemoved(remoteId);
    }
  }

  async sendOfferRequest(targetCameraId) {
    const now = Date.now();
    const meta = this.peerMeta.get(targetCameraId) || {};
    if (meta.lastRequestAt && (now - meta.lastRequestAt) < 10000) {
      return;
    }
    meta.lastRequestAt = now;
    this.peerMeta.set(targetCameraId, meta);
    await this.apiPost('/signal', {
      targetId: targetCameraId,
      fromId: this.peerId,
      type: 'request-offer',
      payload: {}
    }).catch(() => {});
  }

  async reconcileConnections() {
    const now = Date.now();

    if (this.role === 'camera') {
      if (!this.isBroadcasting || !this.localStream) return;

      const activeDirectors = new Set(this.directorIds || []);
      if (this.directorId) activeDirectors.add(this.directorId);

      // Clean up director peer connections only when that director tab actually left/expired
      for (const [remoteId] of this.peerConnections) {
        if (remoteId.startsWith('dir_') && !activeDirectors.has(remoteId)) {
          this.closePeer(remoteId);
        }
      }

      for (const dirId of activeDirectors) {
        const pc = this.peerConnections.get(dirId);
        const meta = this.peerMeta.get(dirId) || {};
        const needsOffer = !pc ||
          pc.connectionState === 'failed' ||
          pc.connectionState === 'closed' ||
          (pc.connectionState !== 'connected' && meta.lastOfferAt && (now - meta.lastOfferAt) > 20000);

        if (needsOffer && (!meta.lastOfferAt || (now - meta.lastOfferAt) > 10000)) {
          await this.createAndSendOffer(dirId);
        }
      }
      return;
    }

    if (this.role === 'director') {
      const validCamIds = new Set(this.cameras.filter(c => c.isBroadcasting).map(c => c.id));
      const activeViewerSet = new Set(this.viewerIds || []);
      const validViewerIds = new Set();
      if (this.directorStream) {
        for (const id of activeViewerSet) validViewerIds.add(id);
      }
      for (const id of this.relayPeerIds) {
        if (activeViewerSet.has(id)) {
          validViewerIds.add(id);
        } else {
          this.relayPeerIds.delete(id);
        }
      }
      for (const [remoteId] of this.peerConnections) {
        if (remoteId.startsWith('viewer_')) {
          if (!validViewerIds.has(remoteId)) {
            this.closePeer(remoteId);
          }
        } else if (!validCamIds.has(remoteId)) {
          this.closePeer(remoteId);
        }
      }

      for (const cam of this.cameras) {
        if (!cam.isBroadcasting) {
          this.camFirstSeenAt.delete(cam.id);
          continue;
        }
        if (!this.camFirstSeenAt.has(cam.id)) {
          this.camFirstSeenAt.set(cam.id, now);
        }
        // Give camera 1.2s to deliver its automatic initial offer before director requests one
        if ((now - this.camFirstSeenAt.get(cam.id)) < 1200 && !this.peerConnections.has(cam.id)) {
          continue;
        }
        const pc = this.peerConnections.get(cam.id);
        const hasVideo = this.hasLiveVideoTrack(cam.id);
        const meta = this.peerMeta.get(cam.id) || {};
        const broken = !pc || pc.connectionState === 'failed' || pc.connectionState === 'closed';
        const staleConnecting = pc && pc.connectionState !== 'connected' && !hasVideo && meta.createdAt && (now - meta.createdAt) > 15000;

        if (broken || staleConnecting) {
          await this.sendOfferRequest(cam.id);
        }
      }

      // Stream Director replay/commentary media to active viewers when active
      if (this.directorStream && this.directorStream.getTracks().length > 0) {
        for (const viewerId of validViewerIds) {
          const pc = this.peerConnections.get(viewerId);
          const meta = this.peerMeta.get(viewerId) || {};
          const needsOffer = !pc ||
            pc.connectionState === 'failed' ||
            pc.connectionState === 'closed' ||
            (pc.connectionState !== 'connected' && meta.lastOfferAt && (now - meta.lastOfferAt) > 18000);
          if (needsOffer && (!meta.lastOfferAt || (now - meta.lastOfferAt) > 8000)) {
            await this.createAndSendOffer(viewerId);
          }
        }
      }
      return;
    }

    if (this.role === 'viewer') {
      const activeDirSet = new Set(this.directorIds || []);
      if (this.directorId) activeDirSet.add(this.directorId);

      // Keep active camera and active director peer connections
      for (const [remoteId] of this.peerConnections) {
        if (remoteId.startsWith('dir_')) {
          if (!activeDirSet.has(remoteId)) {
            this.closePeer(remoteId);
            this.onDirectorStreamRemoved(remoteId);
          }
        } else if (remoteId !== this.activeCameraId) {
          this.closePeer(remoteId);
        }
      }

      if (!this.activeCameraId) {
        this._waitingVideoSince = 0;
        return;
      }
      const activeCam = this.cameras.find(c => c.id === this.activeCameraId);
      if (!activeCam || !activeCam.isBroadcasting) {
        this._waitingVideoSince = 0;
        return;
      }

      const pc = this.peerConnections.get(this.activeCameraId);
      const hasVideo = this.hasLiveVideoTrack(this.activeCameraId);
      const hasDirVideo = !!(this.directorId && this.hasLiveVideoTrack(this.directorId));
      if (hasVideo || hasDirVideo) {
        this._waitingVideoSince = 0;
      } else if (!this._waitingVideoSince) {
        this._waitingVideoSince = now;
      }

      const meta = this.peerMeta.get(this.activeCameraId) || {};
      const broken = !pc || pc.connectionState === 'failed' || pc.connectionState === 'closed';
      const staleConnecting = pc && pc.connectionState !== 'connected' && !hasVideo && meta.createdAt && (now - meta.createdAt) > 14000;

      if (broken || staleConnecting) {
        await this.sendOfferRequest(this.activeCameraId);
      }

      // If direct Camera -> Viewer P2P hasn't delivered video within 4.5s (e.g. symmetric NAT), request Director relay fallback
      if (!hasVideo && !hasDirVideo && this.directorId && this._waitingVideoSince && (now - this._waitingVideoSince) > 4500) {
        const dirMeta = this.peerMeta.get(this.directorId) || {};
        if (!dirMeta.lastRelayRequestAt || (now - dirMeta.lastRelayRequestAt) > 8000) {
          dirMeta.lastRelayRequestAt = now;
          this.peerMeta.set(this.directorId, dirMeta);
          this.apiPost('/signal', {
            targetId: this.directorId,
            fromId: this.peerId,
            type: 'request-program-relay',
            payload: { cameraId: this.activeCameraId }
          }).catch(() => {});
        }
      }
    }
  }

  // ===== CAMERA METHODS =====
  async startCamera() {
    if (!this.cameraId && this._connectPromise) {
      await this._connectPromise;
    }

    try {
      this.localStream = await navigator.mediaDevices.getUserMedia({
        video: this.videoConstraints,
        audio: this.audioConstraints
      });
    } catch (err) {
      try {
        this.localStream = await navigator.mediaDevices.getUserMedia({
          video: { facingMode: { ideal: this.videoConstraints?.facingMode?.ideal || 'environment' } },
          audio: false
        });
      } catch (err2) {
        this.localStream = await navigator.mediaDevices.getUserMedia({ video: true, audio: false });
      }
    }

    this.isBroadcasting = true;

    const readyRes = await this.apiPost('/camera-ready', {
      cameraId: this.cameraId,
      label: this.cameraLabel,
      uid: this.uid,
      deviceId: this.getTabDeviceId()
    });

    if (readyRes && readyRes.success) {
      this.activeCameraId = readyRes.activeCameraId || null;
      this.isCameraActive = !!readyRes.isActive;
      this.onCameraStatusChange(this.isCameraActive);
    }

    // Immediately initiate offer to Director if online
    await this.reconcileConnections();

    return this.localStream;
  }

  async stopCamera() {
    this.isBroadcasting = false;

    if (this.cameraId) {
      this.apiPost('/camera-stop', { cameraId: this.cameraId }).catch(() => {});
    }

    if (this.localStream) {
      this.localStream.getTracks().forEach(track => {
        try { track.stop(); } catch (e) {}
      });
      this.localStream = null;
    }

    for (const [remoteId] of this.peerConnections) {
      this.closePeer(remoteId);
    }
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
    if (this.localStream) {
      this.localStream.getAudioTracks().forEach(track => { track.enabled = !muted; });
    }
  }

  // ===== WEBRTC P2P SIGNALING =====
  async handleIncomingSignal(sig) {
    if (!sig || !sig.type) return;
    if (sig.type === 'request-offer' && ((this.role === 'camera' && this.localStream && this.isBroadcasting) || (this.role === 'director' && this.directorStream))) {
      const existingPc = this.peerConnections.get(sig.fromId);
      const meta = this.peerMeta.get(sig.fromId) || {};
      if (existingPc && existingPc.connectionState !== 'failed' && existingPc.connectionState !== 'closed' && meta.lastOfferAt && (Date.now() - meta.lastOfferAt) < 10000) {
        return;
      }
      await this.createAndSendOffer(sig.fromId);
    } else if (sig.type === 'request-program-relay' && this.role === 'director') {
      this.onProgramRelayRequested(sig.fromId, sig.payload || {});
    } else if (sig.type === 'offer') {
      await this.handleOffer(sig.fromId, sig.payload);
    } else if (sig.type === 'answer') {
      await this.handleAnswer(sig.fromId, sig.payload);
    } else if (sig.type === 'ice') {
      await this.handleIceCandidate(sig.fromId, sig.payload);
    } else if (sig.type === 'ice-batch' && Array.isArray(sig.payload)) {
      for (const c of sig.payload) {
        await this.handleIceCandidate(sig.fromId, c);
      }
    } else if (sig.type === 'switch-camera' && this.role === 'viewer' && sig.payload?.activeCameraId) {
      const nextCam = sig.payload.activeCameraId;
      if (nextCam !== this.activeCameraId) {
        this.activeCameraId = nextCam;
        this.activeCameraUid = sig.payload.activeCameraUid || null;
        this.onActiveCameraChange({
          activeCameraId: this.activeCameraId,
          activeCameraUid: this.activeCameraUid
        });
        await this.reconcileConnections();
      }
    }
  }

  createPeerConnection(remoteId, explicitStream = null) {
    const existing = this.peerConnections.get(remoteId);
    if (existing) {
      try { existing.close(); } catch (e) {}
      this.peerConnections.delete(remoteId);
    }

    const pc = new RTCPeerConnection({
      iceServers: this.iceServers,
      bundlePolicy: 'max-bundle',
      iceCandidatePoolSize: 4
    });

    const meta = this.peerMeta.get(remoteId) || {};
    meta.createdAt = Date.now();
    meta.state = 'new';
    meta.iceState = 'new';
    meta.sdpSent = false;
    meta.localIceQueue = [];
    this.peerMeta.set(remoteId, meta);

    pc.onicecandidate = (event) => {
      const m = this.peerMeta.get(remoteId);
      if (!m) return;
      if (!event.candidate) {
        if (m.sdpSent && m.localIceQueue.length > 0) {
          this.flushLocalIceQueue(remoteId);
        }
        return;
      }
      m.localIceQueue.push(event.candidate);
      if (m.sdpSent) {
        this.scheduleIceFlush(remoteId);
      }
    };

    pc.onconnectionstatechange = () => {
      const m = this.peerMeta.get(remoteId) || {};
      m.state = pc.connectionState;
      this.peerMeta.set(remoteId, m);
      this.onPeerStatsChange(remoteId, {
        connectionState: pc.connectionState,
        iceConnectionState: pc.iceConnectionState
      });
    };

    pc.oniceconnectionstatechange = () => {
      const m = this.peerMeta.get(remoteId) || {};
      m.iceState = pc.iceConnectionState;
      this.peerMeta.set(remoteId, m);
      this.onPeerStatsChange(remoteId, {
        connectionState: pc.connectionState,
        iceConnectionState: pc.iceConnectionState
      });
    };

    pc.ontrack = (event) => {
      let stream = this.remoteStreams.get(remoteId);
      if (!stream) {
        stream = new MediaStream();
        this.remoteStreams.set(remoteId, stream);
      }

      // Replace any older track of same kind cleanly
      stream.getTracks().forEach((existingTrack) => {
        if (existingTrack.kind === event.track.kind && existingTrack.id !== event.track.id) {
          stream.removeTrack(existingTrack);
        }
      });

      if (!stream.getTracks().some(t => t.id === event.track.id)) {
        stream.addTrack(event.track);
      }

      const emitStream = () => {
        if (this.role === 'viewer' && remoteId.startsWith('dir_')) {
          this.onDirectorStream(remoteId, stream);
        } else {
          this.onRemoteTrack(remoteId, stream);
        }
      };

      event.track.onunmute = emitStream;
      emitStream();
    };

    const outgoing = explicitStream || (this.localStream && this.role === 'camera' ? this.localStream : (this.role === 'director' && remoteId.startsWith('viewer_') ? this.directorStream : null));
    if (outgoing) {
      outgoing.getTracks().forEach(track => pc.addTrack(track, outgoing));
    }

    this.peerConnections.set(remoteId, pc);
    return pc;
  }

  scheduleIceFlush(remoteId) {
    const meta = this.peerMeta.get(remoteId);
    if (!meta || meta.iceFlushTimer) return;
    meta.iceFlushTimer = setTimeout(() => {
      meta.iceFlushTimer = null;
      this.flushLocalIceQueue(remoteId);
    }, 150);
  }

  flushLocalIceQueue(remoteId) {
    const meta = this.peerMeta.get(remoteId);
    if (!meta) return;
    meta.sdpSent = true;
    if (meta.iceFlushTimer) {
      clearTimeout(meta.iceFlushTimer);
      meta.iceFlushTimer = null;
    }
    const buffered = meta.localIceQueue.splice(0, meta.localIceQueue.length);
    if (buffered.length === 0) return;
    this.apiPost('/signal', {
      targetId: remoteId,
      fromId: this.peerId,
      type: 'ice-batch',
      payload: buffered
    }).catch(() => {});
  }

  async createAndSendOffer(targetId, explicitStream = null) {
    const outgoingStream = explicitStream || (this.role === 'camera' ? this.localStream : (this.role === 'director' && targetId?.startsWith('viewer_') ? this.directorStream : null));
    if (!outgoingStream || !targetId) return;
    this.pendingIceCandidates.delete(targetId);
    const pc = this.createPeerConnection(targetId, outgoingStream);
    const meta = this.peerMeta.get(targetId) || {};
    meta.lastOfferAt = Date.now();
    this.peerMeta.set(targetId, meta);

    const offer = await pc.createOffer();
    await pc.setLocalDescription(offer);
    await this.apiPost('/signal', {
      targetId,
      fromId: this.peerId,
      type: 'offer',
      payload: pc.localDescription
    });
    this.flushLocalIceQueue(targetId);
  }

  async sendStreamToPeer(targetId, stream) {
    if (!targetId || !stream || stream.getTracks().length === 0) return;
    this.relayPeerIds.add(targetId);
    await this.createAndSendOffer(targetId, stream);
  }

  async flushIceCandidates(remoteId, pc) {
    const queued = this.pendingIceCandidates.get(remoteId);
    if (!queued || !queued.length) return;
    this.pendingIceCandidates.delete(remoteId);
    for (const candidate of queued) {
      try { await pc.addIceCandidate(new RTCIceCandidate(candidate)); } catch (e) {}
    }
  }

  normalizeSdp(desc) {
    if (!desc || !desc.sdp) return desc;
    let sdp = String(desc.sdp).replace(/\r?\n/g, '\r\n');
    if (!sdp.endsWith('\r\n')) sdp += '\r\n';
    return { type: desc.type, sdp };
  }

  async handleOffer(remoteId, offer) {
    if (!offer || !offer.sdp) return;
    const normalized = this.normalizeSdp(offer);
    const pc = this.createPeerConnection(remoteId);
    await pc.setRemoteDescription(new RTCSessionDescription(normalized));
    await this.flushIceCandidates(remoteId, pc);
    const answer = await pc.createAnswer();
    await pc.setLocalDescription(answer);
    await this.apiPost('/signal', {
      targetId: remoteId,
      fromId: this.peerId,
      type: 'answer',
      payload: pc.localDescription
    });
    this.flushLocalIceQueue(remoteId);
  }

  async handleAnswer(remoteId, answer) {
    if (!answer || !answer.sdp) return;
    const normalized = this.normalizeSdp(answer);
    const pc = this.peerConnections.get(remoteId);
    if (pc && pc.signalingState === 'have-local-offer') {
      await pc.setRemoteDescription(new RTCSessionDescription(normalized));
      await this.flushIceCandidates(remoteId, pc);
    }
  }

  async handleIceCandidate(remoteId, candidate) {
    if (!candidate) return;
    const pc = this.peerConnections.get(remoteId);
    if (pc && pc.remoteDescription) {
      try { await pc.addIceCandidate(new RTCIceCandidate(candidate)); } catch (e) {}
    } else {
      if (!this.pendingIceCandidates.has(remoteId)) this.pendingIceCandidates.set(remoteId, []);
      this.pendingIceCandidates.get(remoteId).push(candidate);
    }
  }

  async getPeerLatencyStats() {
    const result = {};
    for (const [peerId, pc] of this.peerConnections) {
      let rttMs = null;
      if (pc.connectionState === 'connected') {
        try {
          const stats = await pc.getStats();
          stats.forEach(report => {
            if (report.type === 'candidate-pair' && report.state === 'succeeded' && report.currentRoundTripTime !== undefined) {
              rttMs = Math.round(report.currentRoundTripTime * 1000);
            }
          });
        } catch (e) {}
      }
      result[peerId] = {
        state: pc.connectionState,
        iceState: pc.iceConnectionState,
        rttMs,
        hasVideo: this.hasLiveVideoTrack(peerId)
      };
    }
    return result;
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
    }).catch((err) => {
      if (err?.message?.includes('404')) {
        this.pollRoomState();
        this.onError(new Error('Camera disconnected — refreshing list'));
        return;
      }
      this.onError(err);
    });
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

  async setDirectorMediaStream(stream) {
    if (this.role !== 'director') return;
    this.directorStream = (stream && stream.getTracks().length > 0) ? stream : null;

    if (!this.directorStream) {
      for (const [remoteId] of this.peerConnections) {
        if (remoteId.startsWith('viewer_')) {
          this.closePeer(remoteId);
        }
      }
      return;
    }

    // Renegotiate with all active viewers in parallel so they receive new replay/commentary tracks immediately
    await Promise.allSettled((this.viewerIds || []).map(viewerId => this.createAndSendOffer(viewerId)));
  }

  async syncScoreboardFromDb() {
    if (this.role !== 'director') return null;
    const res = await this.apiPost('/scoreboard', { syncDb: true });
    if (res?.success && res.scoreboard) {
      this.scoreboard = res.scoreboard;
      return res.scoreboard;
    }
    return null;
  }

  triggerReplay(cameraId, duration = 15000, speed = 0.5, cameraLabel = '') {
    if (this.role !== 'director') return;
    this.apiPost('/graphics', {
      replayMode: true,
      replayCameraId: cameraId,
      replayCameraLabel: cameraLabel,
      replayPaused: false,
      replayZoom: 1.0,
      replaySpeed: Number(speed) || 0.5
    }).catch(() => {});
  }

  drsPause(paused = true) {
    if (this.role !== 'director') return;
    this.apiPost('/graphics', { replayPaused: !!paused }).catch(() => {});
  }

  drsStep() {}

  drsZoom(zoom = 1.0) {
    if (this.role !== 'director') return;
    this.apiPost('/graphics', { replayZoom: Number(zoom) || 1.0 }).catch(() => {});
  }

  drsExit() {
    if (this.role !== 'director') return;
    this.apiPost('/graphics', {
      replayMode: false,
      replayCameraId: null,
      replayCameraLabel: '',
      replayPaused: false,
      replayZoom: 1.0
    }).catch(() => {});
  }

  saveReplayHighlight() {}

  async disconnect(stopMedia = true) {
    this.stopPolling();
    if (this._handleUnload) {
      window.removeEventListener('beforeunload', this._handleUnload);
      window.removeEventListener('pagehide', this._handleUnload);
    }
    if (this.peerId) {
      this.apiPost('/leave', { peerId: this.peerId, role: this.role }).catch(() => {});
    }
    if (stopMedia) {
      await this.stopCamera();
    } else {
      for (const [remoteId] of this.peerConnections) {
        this.closePeer(remoteId);
      }
    }
    this.isConnected = false;
  }
}

if (typeof window !== 'undefined') {
  window.CricWebRTCClient = CricWebRTCClient;
}
