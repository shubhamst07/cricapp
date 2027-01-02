/**
 * CricApp Live Restream Compositor
 * Composites live camera/replay video + TV Scorebug + Event Banner + Sponsor Logo
 * + Wagon-Wheel overlay onto a 1280x720 canvas and streams WebM chunks to the
 * Laravel/FFmpeg RTMP relay (YouTube Live & Facebook Live).
 */
(function (global) {
    'use strict';

    class CricLiveRestreamer {
        constructor(options = {}) {
            this.roomId = options.roomId || '';
            this.authToken = options.authToken || '';
            this.apiBase = options.apiBase || `${window.location.origin}/api/broadcast-rooms`;
            this.getVideoElement = options.getVideoElement || (() => null);
            this.getAudioStreams = options.getAudioStreams || (() => []);
            this.getOverlayState = options.getOverlayState || (() => ({ scoreboard: {}, graphics: {} }));
            this.onStatus = options.onStatus || (() => {});

            this.canvas = document.createElement('canvas');
            this.canvas.width = 1280;
            this.canvas.height = 720;
            this.ctx = this.canvas.getContext('2d');

            this.isStreaming = false;
            this.sessionId = '';
            this.seq = 0;
            this.drawTimer = null;
            this.statusTimer = null;
            this.mediaRecorder = null;
            this.audioCtx = null;
            this.sponsorImg = null;
            this.sponsorUrl = '';
            this.uploadQueue = Promise.resolve();
        }

        async start(targetsPayload) {
            if (this.isStreaming) return;
            const res = await fetch(`${this.apiBase}/${encodeURIComponent(this.roomId)}/rtmp/start`, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-Broadcast-Token': this.authToken,
                },
                body: JSON.stringify(targetsPayload || {}),
            });
            const data = await res.json().catch(() => ({}));
            if (!res.ok || !data.success) {
                throw new Error(data.error || 'Could not start RTMP live broadcast');
            }

            this.sessionId = data.status?.sessionId || '';
            this.seq = 0;
            this.isStreaming = true;
            this.uploadQueue = Promise.resolve();

            this.startRenderLoop();
            this.startRecorder();
            this.startStatusPoller();
            this.onStatus(data.status || { status: 'starting' });
            return data.status;
        }

        async stop() {
            this.isStreaming = false;
            if (this.drawTimer) {
                clearInterval(this.drawTimer);
                this.drawTimer = null;
            }
            if (this.statusTimer) {
                clearInterval(this.statusTimer);
                this.statusTimer = null;
            }
            if (this.mediaRecorder && this.mediaRecorder.state !== 'inactive') {
                try { this.mediaRecorder.stop(); } catch (e) {}
            }
            this.mediaRecorder = null;
            if (this.audioCtx) {
                try { await this.audioCtx.close(); } catch (e) {}
                this.audioCtx = null;
            }
            if (this.sessionId) {
                try {
                    const res = await fetch(`${this.apiBase}/${encodeURIComponent(this.roomId)}/rtmp/stop`, {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json',
                            'Accept': 'application/json',
                            'X-Broadcast-Token': this.authToken,
                        },
                        body: JSON.stringify({ sessionId: this.sessionId }),
                    });
                    const data = await res.json().catch(() => ({}));
                    this.onStatus(data.status || { status: 'stopped' });
                } catch (e) {}
            }
            this.sessionId = '';
        }

        startRenderLoop() {
            if (this.drawTimer) clearInterval(this.drawTimer);
            this.drawTimer = setInterval(() => {
                if (!this.isStreaming) return;
                this.drawCompositeFrame();
            }, 40); // 25 FPS
            this.drawCompositeFrame();
        }

        startRecorder() {
            if (typeof MediaRecorder === 'undefined') {
                throw new Error('MediaRecorder is not supported in this browser.');
            }
            const videoStream = this.canvas.captureStream(25);
            const combinedTracks = [...videoStream.getVideoTracks()];

            // Mix live audio + silent bed so FFmpeg AAC track is always valid
            try {
                const AudioCtx = window.AudioContext || window.webkitAudioContext;
                if (AudioCtx) {
                    this.audioCtx = new AudioCtx({ sampleRate: 44100 });
                    const dest = this.audioCtx.createMediaStreamDestination();
                    const osc = this.audioCtx.createOscillator();
                    const silentGain = this.audioCtx.createGain();
                    silentGain.gain.value = 0.0001;
                    osc.connect(silentGain);
                    silentGain.connect(dest);
                    osc.start();

                    const streams = this.getAudioStreams() || [];
                    streams.forEach((s) => {
                        if (s && s.getAudioTracks && s.getAudioTracks().length > 0) {
                            try {
                                const src = this.audioCtx.createMediaStreamSource(s);
                                src.connect(dest);
                            } catch (e) {}
                        }
                    });
                    dest.stream.getAudioTracks().forEach((t) => combinedTracks.push(t));
                }
            } catch (e) {}

            const mixed = new MediaStream(combinedTracks);
            const mimeCandidates = [
                'video/webm;codecs=vp8,opus',
                'video/webm;codecs=vp8',
                'video/webm',
            ];
            let mimeType = '';
            for (const cand of mimeCandidates) {
                if (MediaRecorder.isTypeSupported(cand)) {
                    mimeType = cand;
                    break;
                }
            }

            const opts = { videoBitsPerSecond: 2000000, audioBitsPerSecond: 128000 };
            if (mimeType) opts.mimeType = mimeType;

            this.mediaRecorder = new MediaRecorder(mixed, opts);
            this.mediaRecorder.ondataavailable = (ev) => {
                if (!this.isStreaming || !ev.data || ev.data.size === 0) return;
                const seq = ++this.seq;
                const blob = ev.data;
                this.uploadQueue = this.uploadQueue.then(() => this.sendChunk(seq, blob));
            };
            this.mediaRecorder.start(1000);
        }

        async sendChunk(seq, blob) {
            if (!this.isStreaming || !this.sessionId) return;
            try {
                const res = await fetch(`${this.apiBase}/${encodeURIComponent(this.roomId)}/rtmp/chunk`, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/octet-stream',
                        'Accept': 'application/json',
                        'X-Broadcast-Token': this.authToken,
                        'X-Rtmp-Session': this.sessionId,
                        'X-Rtmp-Seq': String(seq),
                    },
                    body: blob,
                });
                if (res.ok) {
                    const data = await res.json().catch(() => ({}));
                    if (data.status) this.onStatus(data.status);
                }
            } catch (e) {}
        }

        startStatusPoller() {
            if (this.statusTimer) clearInterval(this.statusTimer);
            this.statusTimer = setInterval(async () => {
                if (!this.isStreaming || !this.sessionId) return;
                try {
                    const res = await fetch(`${this.apiBase}/${encodeURIComponent(this.roomId)}/rtmp/status?sessionId=${encodeURIComponent(this.sessionId)}`, {
                        headers: { 'Accept': 'application/json', 'X-Broadcast-Token': this.authToken },
                    });
                    if (res.ok) {
                        const data = await res.json().catch(() => ({}));
                        if (data.status) {
                            this.onStatus(data.status);
                            if (data.status.status === 'error') {
                                await this.stop();
                            }
                        }
                    }
                } catch (e) {}
            }, 3000);
        }

        drawCompositeFrame() {
            const ctx = this.ctx;
            const W = 1280;
            const H = 720;
            ctx.fillStyle = '#020617';
            ctx.fillRect(0, 0, W, H);

            // 1. Source Video / Replay Canvas
            const src = this.getVideoElement();
            if (src) {
                const vw = src.videoWidth || src.width || 0;
                const vh = src.videoHeight || src.height || 0;
                if (vw > 0 && vh > 0) {
                    const scale = Math.min(W / vw, H / vh);
                    const dw = vw * scale;
                    const dh = vh * scale;
                    ctx.drawImage(src, (W - dw) / 2, (H - dh) / 2, dw, dh);
                }
            } else {
                ctx.fillStyle = '#94a3b8';
                ctx.font = 'bold 28px sans-serif';
                ctx.textAlign = 'center';
                ctx.fillText('CricApp Live Broadcast Studio — Waiting for Camera', W / 2, H / 2);
                ctx.textAlign = 'left';
            }

            const state = this.getOverlayState() || {};
            const sb = state.scoreboard || {};
            const gfx = state.graphics || {};

            // 2. Top Brand Bug + LIVE Pill + Sponsor Logo
            this.drawRoundedRect(ctx, 24, 20, 178, 40, 12, 'rgba(2, 6, 23, 0.82)');
            ctx.fillStyle = '#ffffff';
            ctx.font = '900 18px sans-serif';
            ctx.fillText('Cric', 40, 46);
            ctx.fillStyle = '#fbbf24';
            ctx.fillText('App.in', 79, 46);

            const isReplay = !!gfx.replayMode;
            this.drawRoundedRect(ctx, W - 134, 20, 110, 36, 18, isReplay ? '#f59e0b' : '#dc2626');
            ctx.fillStyle = isReplay ? '#020617' : '#ffffff';
            ctx.font = '900 15px sans-serif';
            ctx.textAlign = 'center';
            ctx.fillText(isReplay ? 'REPLAY' : '● LIVE', W - 79, 43);
            ctx.textAlign = 'left';

            if (gfx.sponsorLogo && gfx.sponsorLogo.visible && gfx.sponsorLogo.url) {
                if (this.sponsorUrl !== gfx.sponsorLogo.url) {
                    this.sponsorUrl = gfx.sponsorLogo.url;
                    const img = new Image();
                    img.crossOrigin = 'anonymous';
                    img.onload = () => { this.sponsorImg = img; };
                    img.onerror = () => { this.sponsorImg = null; };
                    img.src = gfx.sponsorLogo.url;
                }
                if (this.sponsorImg) {
                    this.drawRoundedRect(ctx, 214, 20, 130, 42, 10, 'rgba(2, 6, 23, 0.82)');
                    ctx.drawImage(this.sponsorImg, 222, 24, 114, 34);
                }
            }

            // 3. Optional Wagon-Wheel Overlay Panel
            if (gfx.overlayPanel === 'wagon_wheel' && Array.isArray(sb.wagonWheel)) {
                this.drawWagonWheelOverlay(ctx, sb.wagonWheel);
            }

            // 4. Event Banner Popup
            if (gfx.eventBanner && gfx.eventBanner.visible && gfx.eventBanner.text) {
                this.drawRoundedRect(ctx, W / 2 - 240, H - 180, 480, 52, 16, 'rgba(225, 29, 72, 0.94)');
                ctx.fillStyle = '#ffffff';
                ctx.font = '900 24px sans-serif';
                ctx.textAlign = 'center';
                ctx.fillText(String(gfx.eventBanner.text).slice(0, 40), W / 2, H - 146);
                ctx.textAlign = 'left';
            }

            // 5. Lower-Third Broadcast Scorebug
            this.drawScorebug(ctx, sb, W, H);
        }

        drawScorebug(ctx, sb, W, H) {
            const boxX = 24;
            const boxY = H - 110;
            const boxW = W - 48;
            const boxH = 88;
            this.drawRoundedRect(ctx, boxX, boxY, boxW, boxH, 16, 'rgba(2, 6, 23, 0.90)');
            ctx.strokeStyle = 'rgba(255, 255, 255, 0.16)';
            ctx.lineWidth = 1.5;
            ctx.strokeRect(boxX, boxY, boxW, boxH);

            const inn = Number(sb.activeInning || 1);
            const t1 = sb.team1 || { name: 'Team A', runs: 0, wickets: 0, overs: '0.0' };
            const t2 = sb.team2 || { name: 'Team B', runs: 0, wickets: 0, overs: '0.0' };
            const activeTeam = inn === 2 ? t2 : t1;

            // Left Score Block
            ctx.fillStyle = '#fbbf24';
            ctx.font = '900 14px sans-serif';
            ctx.fillText(String(activeTeam.name || 'TEAM').toUpperCase().slice(0, 18), boxX + 20, boxY + 28);
            ctx.fillStyle = '#ffffff';
            ctx.font = '900 32px monospace';
            ctx.fillText(`${activeTeam.runs ?? 0}/${activeTeam.wickets ?? 0}`, boxX + 20, boxY + 64);
            ctx.fillStyle = '#cbd5e1';
            ctx.font = 'bold 16px monospace';
            ctx.fillText(`(${activeTeam.overs || '0.0'} ov)`, boxX + 145, boxY + 62);

            // Middle Batters
            const striker = sb.striker || {};
            const nonStriker = sb.nonStriker || {};
            ctx.fillStyle = '#34d399';
            ctx.font = 'bold 15px sans-serif';
            ctx.fillText(`🏏 ${striker.player_name || 'Striker'}*  ${striker.runs_scored ?? 0}(${striker.balls_faced ?? 0})`, boxX + 350, boxY + 34);
            ctx.fillStyle = '#cbd5e1';
            ctx.font = '600 14px sans-serif';
            ctx.fillText(`   ${nonStriker.player_name || 'Non-Striker'}  ${nonStriker.runs_scored ?? 0}(${nonStriker.balls_faced ?? 0})`, boxX + 350, boxY + 62);

            // Right Bowler + This Over
            const bowler = sb.bowler || {};
            ctx.fillStyle = '#fb7185';
            ctx.font = 'bold 15px sans-serif';
            ctx.fillText(`🎯 ${bowler.player_name || 'Bowler'}  ${bowler.wickets_taken ?? 0}-${bowler.runs_conceded ?? 0} (${bowler.overs_bowled || '0.0'})`, boxX + 760, boxY + 32);

            const overBalls = Array.isArray(sb.thisOver) ? sb.thisOver.slice(-7) : [];
            let bx = boxX + 760;
            overBalls.forEach((b) => {
                const lbl = typeof b === 'object' ? String(b.label ?? b.runs ?? '0') : String(b);
                const bg = lbl === '4' ? '#10b981' : (lbl === '6' ? '#f59e0b' : (lbl === 'W' ? '#e11d48' : '#334155'));
                this.drawRoundedRect(ctx, bx, boxY + 46, 36, 26, 8, bg);
                ctx.fillStyle = (lbl === '4' || lbl === '6') ? '#020617' : '#ffffff';
                ctx.font = '900 13px monospace';
                ctx.textAlign = 'center';
                ctx.fillText(lbl.slice(0, 4), bx + 18, boxY + 64);
                ctx.textAlign = 'left';
                bx += 42;
            });
        }

        drawWagonWheelOverlay(ctx, shots) {
            const cx = 1080;
            const cy = 300;
            const r = 138;
            this.drawRoundedRect(ctx, cx - 165, cy - 175, 330, 355, 18, 'rgba(2, 6, 23, 0.90)');
            ctx.fillStyle = '#fbbf24';
            ctx.font = '900 13px sans-serif';
            ctx.textAlign = 'center';
            ctx.fillText('WAGON WHEEL', cx, cy - 150);

            ctx.beginPath();
            ctx.arc(cx, cy + 10, r, 0, Math.PI * 2);
            ctx.fillStyle = '#065f46';
            ctx.fill();
            ctx.strokeStyle = '#34d399';
            ctx.lineWidth = 2;
            ctx.stroke();

            ctx.fillStyle = '#fde68a';
            ctx.fillRect(cx - 8, cy - 16, 16, 52);

            shots.slice(0, 60).forEach((s) => {
                const angleDeg = Number(s.shot_angle ?? 180);
                const dist = Math.max(0.25, Math.min(0.96, Number(s.shot_distance ?? 0.6)));
                const rad = ((angleDeg - 90) * Math.PI) / 180;
                const ex = cx + Math.cos(rad) * r * dist;
                const ey = (cy + 10) + Math.sin(rad) * r * dist;
                const runs = Number(s.runs ?? 0);
                ctx.beginPath();
                ctx.moveTo(cx, cy - 6);
                ctx.lineTo(ex, ey);
                ctx.strokeStyle = runs >= 6 ? '#a855f7' : (runs === 4 ? '#f59e0b' : (runs >= 2 ? '#10b981' : '#38bdf8'));
                ctx.lineWidth = runs >= 4 ? 3 : 2;
                ctx.stroke();
            });
            ctx.textAlign = 'left';
        }

        drawRoundedRect(ctx, x, y, w, h, r, fillStyle) {
            ctx.beginPath();
            ctx.moveTo(x + r, y);
            ctx.arcTo(x + w, y, x + w, y + h, r);
            ctx.arcTo(x + w, y + h, x, y + h, r);
            ctx.arcTo(x, y + h, x, y, r);
            ctx.arcTo(x, y, x + w, y, r);
            ctx.closePath();
            ctx.fillStyle = fillStyle;
            ctx.fill();
        }
    }

    global.CricLiveRestreamer = CricLiveRestreamer;
})(window);
