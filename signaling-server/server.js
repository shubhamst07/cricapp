import express from 'express';
import { createServer } from 'http';
import { Server } from 'socket.io';
import cors from 'cors';
import { config } from 'dotenv';
import { v4 as uuidv4 } from 'uuid';

config();

const app = express();
const httpServer = createServer(app);

const corsOrigin = process.env.CORS_ORIGIN || '*';
const io = new Server(httpServer, {
  cors: {
    origin: corsOrigin,
    methods: ['GET', 'POST'],
    credentials: corsOrigin !== '*'
  },
  maxHttpBufferSize: 5e6,
  pingTimeout: 60000,
  pingInterval: 25000
});

app.use(cors());
app.use(express.json());

// Health check endpoint
app.get('/health', (req, res) => {
  res.json({ status: 'ok', uptime: process.uptime(), rooms: rooms.size });
});

// Room state management
const rooms = new Map();

function getOrCreateRoom(roomId) {
  if (!rooms.has(roomId)) {
    rooms.set(roomId, {
      id: roomId,
      cameras: new Map(), // cameraId -> { id, label, socketId, isActive, lastSeen, metadata }
      activeCameraId: null,
      directorSocketId: null,
      viewers: new Set(), // viewer socketIds
      scoreboard: {
        team1: { name: 'Team A', runs: 0, wickets: 0, overs: '0.0' },
        team2: { name: 'Team B', runs: 0, wickets: 0, overs: '0.0' },
        activeInning: 1,
        striker: null,
        nonStriker: null,
        bowler: null,
        thisOver: [],
        commentary: [],
        matchStatus: 'scheduled',
        matchResult: ''
      },
      graphics: {
        eventBanner: { type: '', text: '', visible: false },
        sponsorLogo: { url: '', visible: false },
        replayMode: false,
        replayCameraId: null,
        replaySpeed: 1.0
      },
      replayBuffers: new Map(), // cameraId -> { chunks: [], startTime: 0 }
      createdAt: Date.now()
    });
  }
  return rooms.get(roomId);
}

function cleanupRoom(roomId) {
  const room = rooms.get(roomId);
  if (room) {
    // Clean up empty rooms after 1 hour of inactivity
    const camerasActive = Array.from(room.cameras.values()).some(c => Date.now() - c.lastSeen < 3600000);
    if (!camerasActive && !room.directorSocketId && room.viewers.size === 0) {
      rooms.delete(roomId);
      console.log(`Room ${roomId} cleaned up (inactive)`);
    }
  }
}

// Periodic cleanup
setInterval(() => {
  for (const roomId of rooms.keys()) {
    cleanupRoom(roomId);
  }
}, 300000); // Every 5 minutes

io.on('connection', (socket) => {
  console.log(`Socket connected: ${socket.id}`);

  // ===== ROOM MANAGEMENT =====
  socket.on('join-room', (data, callback) => {
    const { roomId, role, cameraLabel, cameraMetadata } = data;
    if (!roomId) {
      return callback?.({ success: false, error: 'roomId required' });
    }

    const room = getOrCreateRoom(roomId);
    socket.join(roomId);

    // Store socket-room mapping
    socket.data.roomId = roomId;
    socket.data.role = role;

    if (role === 'camera') {
      const cameraId = `cam_${socket.id}`;
      const isFirstCamera = room.cameras.size === 0 && !room.activeCameraId;
      room.cameras.set(cameraId, {
        id: cameraId,
        label: cameraLabel || `Camera ${room.cameras.size + 1}`,
        socketId: socket.id,
        isActive: isFirstCamera,
        isBroadcasting: false,
        lastSeen: Date.now(),
        metadata: cameraMetadata || {}
      });
      if (isFirstCamera) {
        room.activeCameraId = cameraId;
      }
      socket.data.cameraId = cameraId;

      // Notify everyone of camera roster update
      io.to(roomId).emit('camera-roster-update', {
        cameras: Array.from(room.cameras.values()).map(c => ({
          id: c.id,
          label: c.label,
          isActive: c.isActive,
          isBroadcasting: c.isBroadcasting,
          metadata: c.metadata
        })),
        activeCameraId: room.activeCameraId
      });

      callback?.({
        success: true,
        cameraId,
        roomId,
        isActive: isFirstCamera,
        activeCameraId: room.activeCameraId,
        viewerCount: room.viewers.size
      });
      console.log(`Camera joined: ${cameraId} (${cameraLabel}) in room ${roomId}`);

    } else if (role === 'director') {
      room.directorSocketId = socket.id;
      socket.data.isDirector = true;

      // Request WebRTC offers from any camera that is already broadcasting
      room.cameras.forEach((cam) => {
        if (cam.isBroadcasting) {
          io.to(cam.socketId).emit('request-offer', {
            targetId: socket.id,
            targetRole: 'director'
          });
        }
      });

      // Send full room state to director
      callback?.({
        success: true,
        roomId,
        cameras: Array.from(room.cameras.values()).map(c => ({
          id: c.id,
          label: c.label,
          isActive: c.isActive,
          isBroadcasting: c.isBroadcasting,
          metadata: c.metadata
        })),
        activeCameraId: room.activeCameraId,
        scoreboard: room.scoreboard,
        graphics: room.graphics,
        viewerCount: room.viewers.size
      });
      console.log(`Director joined room ${roomId}`);

    } else if (role === 'viewer') {
      room.viewers.add(socket.id);
      io.to(roomId).emit('room-viewers-update', { viewerCount: room.viewers.size });

      // Ask active camera (if broadcasting) to send an offer to this viewer
      if (room.activeCameraId) {
        const activeCam = room.cameras.get(room.activeCameraId);
        if (activeCam && activeCam.isBroadcasting) {
          io.to(activeCam.socketId).emit('request-offer', {
            targetId: socket.id,
            targetRole: 'viewer'
          });
        }
      }

      callback?.({
        success: true,
        roomId,
        activeCameraId: room.activeCameraId,
        scoreboard: room.scoreboard,
        graphics: room.graphics,
        viewerCount: room.viewers.size
      });
      console.log(`Viewer joined room ${roomId} (total: ${room.viewers.size})`);
    }
  });

  // ===== CAMERA SIGNALING =====
  socket.on('camera-broadcast-ready', () => {
    const roomId = socket.data.roomId;
    const cameraId = socket.data.cameraId;
    if (!roomId || !cameraId) return;

    const room = rooms.get(roomId);
    if (!room) return;

    const camera = room.cameras.get(cameraId);
    if (!camera) return;

    camera.isBroadcasting = true;
    camera.lastSeen = Date.now();

    if (!room.activeCameraId) {
      room.activeCameraId = cameraId;
      camera.isActive = true;
      io.to(camera.socketId).emit('camera-status', { isActive: true });
      io.to(roomId).emit('active-camera-changed', {
        activeCameraId: cameraId,
        cameraLabel: camera.label
      });
    }

    io.to(roomId).emit('camera-roster-update', {
      cameras: Array.from(room.cameras.values()).map(c => ({
        id: c.id,
        label: c.label,
        isActive: c.isActive,
        isBroadcasting: c.isBroadcasting,
        metadata: c.metadata
      })),
      activeCameraId: room.activeCameraId
    });

    if (room.directorSocketId) {
      io.to(camera.socketId).emit('request-offer', {
        targetId: room.directorSocketId,
        targetRole: 'director'
      });
    }

    if (room.activeCameraId === cameraId) {
      room.viewers.forEach((viewerSocketId) => {
        io.to(camera.socketId).emit('request-offer', {
          targetId: viewerSocketId,
          targetRole: 'viewer'
        });
      });
    }
  });

  socket.on('camera-broadcast-stopped', () => {
    const roomId = socket.data.roomId;
    const cameraId = socket.data.cameraId;
    if (!roomId || !cameraId) return;

    const room = rooms.get(roomId);
    if (!room) return;

    const camera = room.cameras.get(cameraId);
    if (camera) {
      camera.isBroadcasting = false;
      io.to(roomId).emit('camera-roster-update', {
        cameras: Array.from(room.cameras.values()).map(c => ({
          id: c.id,
          label: c.label,
          isActive: c.isActive,
          isBroadcasting: c.isBroadcasting,
          metadata: c.metadata
        })),
        activeCameraId: room.activeCameraId
      });
    }
  });

  socket.on('camera-offer', (data) => {
    const roomId = socket.data.roomId;
    const cameraId = socket.data.cameraId;
    if (!roomId || !cameraId) return;

    const room = rooms.get(roomId);
    if (!room) return;

    const camera = room.cameras.get(cameraId);
    if (camera) camera.lastSeen = Date.now();

    if (data.targetId) {
      io.to(data.targetId).emit('camera-offer', {
        cameraId,
        offer: data.offer,
        label: camera?.label || cameraId
      });
      return;
    }

    if (room.directorSocketId) {
      io.to(room.directorSocketId).emit('camera-offer', {
        cameraId,
        offer: data.offer,
        label: camera?.label || cameraId
      });
    }
  });

  socket.on('camera-answer', (data) => {
    const roomId = socket.data.roomId;
    if (!roomId) return;

    const room = rooms.get(roomId);
    if (!room) return;

    const camera = room.cameras.get(data.cameraId);
    if (camera) {
      io.to(camera.socketId).emit('camera-answer', {
        cameraId: data.cameraId,
        fromId: socket.id,
        answer: data.answer
      });
    }
  });

  socket.on('camera-ice-candidate', (data) => {
    const roomId = socket.data.roomId;
    if (!roomId) return;

    const room = rooms.get(roomId);
    if (!room) return;

    // Camera -> Director/Viewer
    if (socket.data.role === 'camera') {
      const cameraId = socket.data.cameraId;
      if (data.targetId) {
        io.to(data.targetId).emit('camera-ice-candidate', {
          cameraId,
          fromId: cameraId,
          candidate: data.candidate
        });
      } else if (room.directorSocketId) {
        io.to(room.directorSocketId).emit('camera-ice-candidate', {
          cameraId,
          fromId: cameraId,
          candidate: data.candidate
        });
      }
      return;
    }

    // Director/Viewer -> Camera
    if (data.cameraId) {
      const camera = room.cameras.get(data.cameraId);
      if (camera) {
        io.to(camera.socketId).emit('camera-ice-candidate', {
          cameraId: data.cameraId,
          fromId: socket.id,
          candidate: data.candidate
        });
      }
    }
  });

  socket.on('camera-heartbeat', (data) => {
    const roomId = socket.data.roomId;
    const cameraId = socket.data.cameraId;
    if (!roomId || !cameraId) return;

    const room = rooms.get(roomId);
    if (!room) return;

    const camera = room.cameras.get(cameraId);
    if (camera) {
      camera.lastSeen = Date.now();
    }
  });

  // ===== DIRECTOR CONTROLS =====
  socket.on('director-switch-camera', (data, callback) => {
    const roomId = socket.data.roomId;
    if (!roomId || !socket.data.isDirector) {
      return callback?.({ success: false, error: 'Not authorized as director' });
    }

    const { cameraId } = data;
    const room = rooms.get(roomId);
    if (!room) return callback?.({ success: false, error: 'Room not found' });

    const camera = room.cameras.get(cameraId);
    if (!camera) return callback?.({ success: false, error: 'Camera not found' });

    // Update active camera
    const prevActiveId = room.activeCameraId;
    if (prevActiveId) {
      const prevCam = room.cameras.get(prevActiveId);
      if (prevCam) prevCam.isActive = false;
    }
    camera.isActive = true;
    room.activeCameraId = cameraId;

    // Notify camera it's now ON AIR
    io.to(camera.socketId).emit('camera-status', { isActive: true });

    // Notify previous camera it's STANDBY
    if (prevActiveId && prevActiveId !== cameraId) {
      const prevCam = room.cameras.get(prevActiveId);
      if (prevCam) {
        io.to(prevCam.socketId).emit('camera-status', { isActive: false });
      }
    }

    // Broadcast switch to all viewers and director
    io.to(roomId).emit('active-camera-changed', {
      activeCameraId: cameraId,
      cameraLabel: camera.label
    });

    // Ask newly active camera to send WebRTC offers to all connected viewers
    if (camera.isBroadcasting) {
      room.viewers.forEach((viewerSocketId) => {
        io.to(camera.socketId).emit('request-offer', {
          targetId: viewerSocketId,
          targetRole: 'viewer'
        });
      });
    }

    callback?.({ success: true, activeCameraId: cameraId });
    console.log(`Director switched to camera: ${cameraId} in room ${roomId}`);
  });

  socket.on('director-audio-mixer', (data) => {
    const roomId = socket.data.roomId;
    if (!roomId || !socket.data.isDirector) return;

    const room = rooms.get(roomId);
    if (!room) return;

    // Forward audio mixer settings to all cameras and viewers
    io.to(roomId).emit('audio-mixer-update', data);
  });

  socket.on('director-commentary', (data) => {
    const roomId = socket.data.roomId;
    if (!roomId || !socket.data.isDirector) return;

    const room = rooms.get(roomId);
    if (!room) return;

    // Director microphone commentary - forward to active camera for mixing
    if (room.activeCameraId) {
      const activeCam = room.cameras.get(room.activeCameraId);
      if (activeCam) {
        io.to(activeCam.socketId).emit('director-commentary', data);
      }
    }
  });

  // ===== SCOREBOARD SYNC =====
  socket.on('scoreboard-update', (data) => {
    const roomId = socket.data.roomId;
    if (!roomId || !socket.data.isDirector) return;

    const room = rooms.get(roomId);
    if (!room) return;

    room.scoreboard = { ...room.scoreboard, ...data };
    io.to(roomId).emit('scoreboard-update', room.scoreboard);
  });

  socket.on('commentary-add', (data) => {
    const roomId = socket.data.roomId;
    if (!roomId || !socket.data.isDirector) return;

    const room = rooms.get(roomId);
    if (!room) return;

    room.scoreboard.commentary.unshift({
      ...data,
      timestamp: Date.now(),
      id: uuidv4()
    });
    room.scoreboard.commentary = room.scoreboard.commentary.slice(0, 50);

    io.to(roomId).emit('commentary-update', room.scoreboard.commentary);
  });

  // ===== GRAPHICS & OVERLAYS =====
  socket.on('graphics-event-banner', (data) => {
    const roomId = socket.data.roomId;
    if (!roomId || !socket.data.isDirector) return;

    const room = rooms.get(roomId);
    if (!room) return;

    room.graphics.eventBanner = {
      type: data.type, // 'four', 'six', 'wicket', 'no-ball', 'free-hit', 'drinks'
      text: data.text,
      visible: true
    };

    io.to(roomId).emit('graphics-update', room.graphics);

    // Auto-hide after duration
    setTimeout(() => {
      room.graphics.eventBanner.visible = false;
      io.to(roomId).emit('graphics-update', room.graphics);
    }, data.duration || 3000);
  });

  socket.on('graphics-sponsor-logo', (data) => {
    const roomId = socket.data.roomId;
    if (!roomId || !socket.data.isDirector) return;

    const room = rooms.get(roomId);
    if (!room) return;

    room.graphics.sponsorLogo = {
      url: data.url,
      visible: data.visible !== false
    };

    io.to(roomId).emit('graphics-update', room.graphics);
  });

  // ===== INSTANT REPLAY & DRS =====
  socket.on('replay-trigger', (data, callback) => {
    const roomId = socket.data.roomId;
    if (!roomId || !socket.data.isDirector) return callback?.({ success: false, error: 'Not authorized' });

    const { cameraId, duration = 15000, speed = 0.5 } = data;
    const room = rooms.get(roomId);
    if (!room) return callback?.({ success: false, error: 'Room not found' });

    const camera = room.cameras.get(cameraId);
    if (!camera) return callback?.({ success: false, error: 'Camera not found' });

    room.graphics.replayMode = true;
    room.graphics.replayCameraId = cameraId;
    room.graphics.replaySpeed = speed;

    // Tell the camera to start sending replay buffer
    io.to(camera.socketId).emit('replay-start', { duration, speed });

    // Notify all viewers
    io.to(roomId).emit('graphics-update', room.graphics);

    // Auto-return to live after duration
    setTimeout(() => {
      room.graphics.replayMode = false;
      room.graphics.replayCameraId = null;
      room.graphics.replaySpeed = 1.0;
      io.to(roomId).emit('graphics-update', room.graphics);
      io.to(camera.socketId).emit('replay-end');
    }, duration / speed);

    callback?.({ success: true });
    console.log(`Replay triggered: ${cameraId} for ${duration}ms at ${speed}x`);
  });

  socket.on('drs-pause', (data, callback) => {
    const roomId = socket.data.roomId;
    if (!roomId || !socket.data.isDirector) return callback?.({ success: false });

    const room = rooms.get(roomId);
    if (!room || !room.graphics.replayMode) return callback?.({ success: false, error: 'No active replay' });

    io.to(roomId).emit('drs-control', { action: 'pause' });
    callback?.({ success: true });
  });

  socket.on('drs-step', (data, callback) => {
    const roomId = socket.data.roomId;
    if (!roomId || !socket.data.isDirector) return callback?.({ success: false });

    const { direction } = data; // 'prev' or 'next'
    io.to(roomId).emit('drs-control', { action: 'step', direction });
    callback?.({ success: true });
  });

  socket.on('drs-zoom', (data, callback) => {
    const roomId = socket.data.roomId;
    if (!roomId || !socket.data.isDirector) return callback?.({ success: false });

    const { zoom } = data; // 1.0 to 4.0
    io.to(roomId).emit('drs-control', { action: 'zoom', zoom });
    callback?.({ success: true });
  });

  socket.on('replay-save-highlight', (data, callback) => {
    const roomId = socket.data.roomId;
    if (!roomId || !socket.data.isDirector) return callback?.({ success: false });

    const { cameraId, filename } = data;
    const room = rooms.get(roomId);
    if (!room) return callback?.({ success: false, error: 'Room not found' });

    const camera = room.cameras.get(cameraId);
    if (!camera) return callback?.({ success: false, error: 'Camera not found' });

    // Tell camera to save its replay buffer
    io.to(camera.socketId).emit('replay-save-highlight', { filename: filename || `highlight_${Date.now()}.webm` });
    callback?.({ success: true });
  });

  // ===== CAMERA REPLAY BUFFER =====
  socket.on('camera-replay-chunk', (data) => {
    const roomId = socket.data.roomId;
    const cameraId = socket.data.cameraId;
    if (!roomId || !cameraId) return;

    const room = rooms.get(roomId);
    if (!room) return;

    // Store chunk in rolling buffer (keep last 30 seconds)
    if (!room.replayBuffers.has(cameraId)) {
      room.replayBuffers.set(cameraId, { chunks: [], maxChunks: 150 }); // ~30s at 2s chunks
    }
    const buffer = room.replayBuffers.get(cameraId);
    buffer.chunks.push({ data: data.chunk, timestamp: Date.now() });
    if (buffer.chunks.length > buffer.maxChunks) {
      buffer.chunks.shift();
    }
  });

  // ===== DISCONNECT HANDLING =====
  socket.on('disconnect', (reason) => {
    const roomId = socket.data.roomId;
    const cameraId = socket.data.cameraId;
    const isDirector = socket.data.isDirector;

    console.log(`Socket disconnected: ${socket.id} (${reason})`);

    if (roomId && cameraId) {
      const room = rooms.get(roomId);
      if (room) {
        const camera = room.cameras.get(cameraId);
        if (camera) {
          // Check if this was the active camera
          const wasActive = room.activeCameraId === cameraId;
          room.cameras.delete(cameraId);

          // Notify everyone
          io.to(roomId).emit('camera-roster-update', {
            cameras: Array.from(room.cameras.values()).map(c => ({
              id: c.id,
              label: c.label,
              isActive: c.isActive,
              metadata: c.metadata
            })),
            activeCameraId: room.activeCameraId
          });

          // If active camera disconnected, clear active
          if (wasActive) {
            room.activeCameraId = null;
            io.to(roomId).emit('active-camera-changed', {
              activeCameraId: null,
              cameraLabel: null
            });
          }
        }

        // Clean up replay buffer
        room.replayBuffers.delete(cameraId);
      }
    }

    if (roomId && isDirector) {
      const room = rooms.get(roomId);
      if (room) {
        room.directorSocketId = null;
      }
    }

    if (roomId) {
      const room = rooms.get(roomId);
      if (room && room.viewers.delete(socket.id)) {
        io.to(roomId).emit('room-viewers-update', { viewerCount: room.viewers.size });
      }
    }
  });
});

const PORT = process.env.PORT || 3001;
const HOST = process.env.HOST || '0.0.0.0';

httpServer.listen(PORT, HOST, () => {
  console.log(`🎙️ CricApp Signaling Server running on ${HOST}:${PORT}`);
  console.log(`📡 WebSocket endpoint: ws://${HOST}:${PORT}`);
  console.log(`🏥 Health check: http://${HOST}:${PORT}/health`);
});