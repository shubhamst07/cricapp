/**
 * CricApp 9:16 Reel Studio Renderer & Audio Mixer
 * Runs purely in-browser on 720x1280 HTML5 Canvas + Web Audio API,
 * using same-origin image proxy (/admin/reels/proxy-image) and optional
 * server Edge TTS (/admin/reels/tts) + FFmpeg MP4 (/admin/reels/convert-mp4).
 */

const ASPECT_CONFIGS = {
    '9:16': { width: 720, height: 1280, bgWidth: 1080, bgHeight: 1920, label: '9:16' },
    '16:9': { width: 1280, height: 720, bgWidth: 1920, bgHeight: 1080, label: '16:9' },
};

const THEMES = {
    stadium: {
        name: 'Stadium Night',
        bg: '#050b18',
        topTint: 'rgba(6, 13, 30, 0.72)',
        bottomTint: 'rgba(4, 9, 20, 0.94)',
        accent: '#10b981',
        accentText: '#042f1f',
        highlight: '#f59e0b',
        badgeBg: 'rgba(16, 185, 129, 0.22)',
        badgeBorder: 'rgba(52, 211, 153, 0.65)',
        badgeColor: '#6ee7b7',
        brandBg: '#10b981',
    },
    crimson: {
        name: 'Matchday Red',
        bg: '#12050b',
        topTint: 'rgba(20, 6, 14, 0.74)',
        bottomTint: 'rgba(15, 4, 10, 0.95)',
        accent: '#f43f5e',
        accentText: '#fff1f2',
        highlight: '#fbbf24',
        badgeBg: 'rgba(244, 63, 94, 0.24)',
        badgeBorder: 'rgba(251, 113, 133, 0.7)',
        badgeColor: '#fda4af',
        brandBg: '#e11d48',
    },
    pitch: {
        name: 'Gold & Turf',
        bg: '#04120b',
        topTint: 'rgba(4, 18, 11, 0.72)',
        bottomTint: 'rgba(3, 14, 9, 0.95)',
        accent: '#f59e0b',
        accentText: '#1c1002',
        highlight: '#34d399',
        badgeBg: 'rgba(245, 158, 11, 0.24)',
        badgeBorder: 'rgba(251, 191, 36, 0.7)',
        badgeColor: '#fcd34d',
        brandBg: '#d97706',
    },
};

function clamp(val, min, max) {
    return Math.min(max, Math.max(min, val));
}

function cleanImportedMarkdown(str) {
    return String(str ?? '')
        .replace(/\r\n?/g, '\n')
        .split('\n')
        .map((ln) => ln.replace(/^\s*(?:>\s*)+/, '').trim())
        .filter(Boolean)
        .join(' ')
        .replace(/\*\*|__/g, '')
        .replace(/`+/g, '')
        .replace(/\s+/g, ' ')
        .trim();
}

function generateUniqueSeed(usedSeeds) {
    for (let attempt = 0; attempt < 50; attempt++) {
        const candidate = Math.floor(100000 + Math.random() * 900000000);
        if (!usedSeeds.has(candidate)) {
            usedSeeds.add(candidate);
            return candidate;
        }
    }
    let fallback = Date.now() % 900000000 + 100000;
    while (usedSeeds.has(fallback)) fallback++;
    usedSeeds.add(fallback);
    return fallback;
}

export function parseImportedScript(rawText, options = {}) {
    const {
        autoGenerateBg = true,
        existingSeeds = [],
        fallbackImages = [],
        voice = 'hi-IN-MadhurNeural',
        aspectRatio = '9:16',
    } = options;
    const isWide = aspectRatio === '16:9';
    const bgDims = isWide ? 'width=1920&height=1080' : 'width=1080&height=1920';

    const lines = String(rawText || '').replace(/\r\n?/g, '\n').split('\n');
    const blocks = [];
    let activeBlock = null;

    const slideHeaderRe = /^(?:#{1,6}\s*)?(?:[*_`>\-\s]*)slide\s+(\d+)\b(.*)$/i;

    for (const rawLine of lines) {
        const trimmed = rawLine.trim();
        const headerMatch = trimmed.match(slideHeaderRe);
        if (headerMatch) {
            if (activeBlock) blocks.push(activeBlock);
            const cleanedHeader = cleanImportedMarkdown(trimmed);
            const secMatch = cleanedHeader.match(/\bsec(?:onds?)?\s*[:=]\s*(\d+(?:\.\d+)?)/i);
            const parsedSec = secMatch ? Number(secMatch[1]) : 7;
            activeBlock = {
                slideNumber: Number(headerMatch[1]),
                sec: Number.isFinite(parsedSec) && parsedSec > 0 ? parsedSec : 7,
                lines: [],
            };
            continue;
        }
        if (activeBlock) {
            activeBlock.lines.push(rawLine);
        }
    }
    if (activeBlock) blocks.push(activeBlock);

    if (!blocks.length) {
        return [];
    }

    const fieldAliases = {
        'top badge': 'top_badge',
        'badge': 'top_badge',
        'bold screen headline': 'headline',
        'screen headline': 'headline',
        'headline': 'headline',
        'supporting subtext': 'subtext',
        'subtext': 'subtext',
        'hindi vo': 'hindi_vo',
        'hindi voiceover': 'hindi_vo',
        'hindi': 'hindi_vo',
        'english vo': 'english_vo',
        'english voiceover': 'english_vo',
        'english': 'english_vo',
        'bg image prompt (9:16)': 'bg_prompt',
        'bg image prompt': 'bg_prompt',
        'bg prompt': 'bg_prompt',
        'image prompt': 'bg_prompt',
        'sec': 'sec_override',
        'duration': 'sec_override',
    };

    const usedSeeds = new Set(existingSeeds.filter((s) => Number.isInteger(s) && s > 0));
    const wantsEnglish = String(voice || '').startsWith('en-');

    return blocks.map((block, idx) => {
        const fields = {
            sec: block.sec,
            top_badge: '',
            headline: '',
            subtext: '',
            hindi_vo: '',
            english_vo: '',
            bg_prompt: '',
        };

        let currentField = null;

        for (const rawLine of block.lines) {
            const noBullet = rawLine.replace(/^\s*(?:>\s*|[*+-]\s+)+/, '').trim();
            if (!noBullet) {
                continue;
            }

            const labelMatch = noBullet.match(/^[*_`]*([A-Za-z][A-Za-z0-9 ()\/\-:.]*?)\s*:\s*[*_`]*\s*(.*)$/);
            let matchedKey = null;
            let inlineRest = '';

            if (labelMatch) {
                const rawLabel = labelMatch[1].replace(/[*_`]/g, '').trim().toLowerCase();
                if (fieldAliases[rawLabel]) {
                    matchedKey = fieldAliases[rawLabel];
                    inlineRest = labelMatch[2] || '';
                } else {
                    // Handle labels containing "(9:16)" where inner colon split the non-greedy capture
                    const altMatch = noBullet.match(/^[*_`]*([A-Za-z][A-Za-z0-9 ()\/\-]*\([^)]*\))\s*:\s*[*_`]*\s*(.*)$/);
                    if (altMatch) {
                        const altLabel = altMatch[1].replace(/[*_`]/g, '').trim().toLowerCase();
                        if (fieldAliases[altLabel]) {
                            matchedKey = fieldAliases[altLabel];
                            inlineRest = altMatch[2] || '';
                        }
                    }
                }
            }

            if (matchedKey) {
                if (matchedKey === 'sec_override') {
                    const n = parseFloat(cleanImportedMarkdown(inlineRest));
                    if (Number.isFinite(n) && n > 0) fields.sec = n;
                    currentField = null;
                } else {
                    currentField = matchedKey;
                    const cleanedVal = cleanImportedMarkdown(inlineRest);
                    if (cleanedVal) {
                        fields[currentField] = fields[currentField]
                            ? `${fields[currentField]} ${cleanedVal}`
                            : cleanedVal;
                    }
                }
            } else if (currentField) {
                const contVal = cleanImportedMarkdown(rawLine);
                if (contVal) {
                    fields[currentField] = fields[currentField]
                        ? `${fields[currentField]} ${contVal}`
                        : contVal;
                }
            }
        }

        const seed = generateUniqueSeed(usedSeeds);
        let imageUrl = fallbackImages.length ? fallbackImages[idx % fallbackImages.length] : '';
        if (autoGenerateBg && fields.bg_prompt) {
            imageUrl = `https://image.pollinations.ai/prompt/${encodeURIComponent(fields.bg_prompt)}?${bgDims}&nologo=true&seed=${seed}`;
        }

        const activeNarration = wantsEnglish
            ? (fields.english_vo || fields.hindi_vo)
            : (fields.hindi_vo || fields.english_vo);

        return {
            badge: fields.top_badge || `SLIDE ${idx + 1}`,
            top_badge: fields.top_badge || `SLIDE ${idx + 1}`,
            headline: fields.headline,
            subtext: fields.subtext,
            hindi_vo: fields.hindi_vo,
            english_vo: fields.english_vo,
            narration_hi: fields.hindi_vo,
            narration_en: fields.english_vo,
            narration: activeNarration,
            _hinglishBase: activeNarration,
            bg_prompt: fields.bg_prompt,
            _bgPrompt: fields.bg_prompt,
            _bgSeed: autoGenerateBg && fields.bg_prompt ? seed : null,
            sec: fields.sec,
            duration: fields.sec,
            image: imageUrl,
        };
    });
}

const PUTER_ANGLE_MOODS = [
    'dramatic low-angle pitch perspective with emerald and indigo stadium lights',
    'sweeping aerial stadium view with warm golden twilight haze',
    'cinematic telephoto close-up of glowing red cricket ball and misty stumps',
    'dynamic silhouette of cricket batter hitting a lofted six under night floodlights',
    'moody ground-level turf perspective with volumetric spotlight beams',
    'stormy cobalt night arena with crisp stadium rim lighting and bokeh flares',
];

export function buildSlideImagePrompt(slide = {}, aspectRatio = '9:16', variationSeed = 0) {
    const isWide = aspectRatio === '16:9';
    const strictRules = isWide
        ? 'horizontal 16:9 widescreen cricket broadcast background, cinematic floodlights, dark clean center space for typography overlay, no text, no letters, no logos, no watermarks.'
        : 'vertical 9:16 cricket broadcast background, cinematic floodlights, dark clean center space for typography overlay, no text, no letters, no logos, no watermarks.';

    const basePrompt = String(slide._bgPrompt || slide.bg_prompt || '').trim();
    const headline = String(slide.headline || '').trim();
    const subtext = String(slide.subtext || '').trim();
    const rawMood = PUTER_ANGLE_MOODS[Math.abs(Number(variationSeed) || 0) % PUTER_ANGLE_MOODS.length];

    let core = basePrompt;
    if (!core) {
        const topic = [headline, subtext].filter(Boolean).join(' — ').slice(0, 140);
        core = topic
            ? `Dramatic cricket match scene inspired by ${topic}, ${rawMood}`
            : `Dramatic international cricket stadium at night, ${rawMood}`;
    } else if (variationSeed > 0) {
        core = `${core.replace(/[.,;]+$/, '')}, ${rawMood}`;
    }

    const lower = core.toLowerCase();
    if (lower.includes('no text') && lower.includes('no watermarks') && (isWide ? lower.includes('16:9') : lower.includes('9:16'))) {
        return core;
    }

    return `${core.replace(/[.,;]+$/, '')}, ${strictRules}`;
}

export function buildPollinationsFallbackUrl(prompt, aspectRatio = '9:16', seed = null) {
    const cfg = ASPECT_CONFIGS[aspectRatio === '16:9' ? '16:9' : '9:16'];
    const uniqueSeed = Number.isInteger(seed) && seed > 0
        ? seed
        : Math.floor(100000 + Math.random() * 900000000);
    return `https://image.pollinations.ai/prompt/${encodeURIComponent(prompt)}?width=${cfg.bgWidth}&height=${cfg.bgHeight}&nologo=true&seed=${uniqueSeed}`;
}

function easeOutCubic(t) {
    const x = clamp(t, 0, 1);
    return 1 - Math.pow(1 - x, 3);
}

function escapeHtml(str) {
    return String(str ?? '')
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;');
}

function base64ToArrayBuffer(b64) {
    const binary = atob(b64);
    const len = binary.length;
    const bytes = new Uint8Array(len);
    for (let i = 0; i < len; i++) {
        bytes[i] = binary.charCodeAt(i);
    }
    return bytes.buffer;
}

function drawRoundedRect(ctx, x, y, w, h, r) {
    const radius = Math.min(r, w / 2, h / 2);
    ctx.beginPath();
    ctx.moveTo(x + radius, y);
    ctx.arcTo(x + w, y, x + w, y + h, radius);
    ctx.arcTo(x + w, y + h, x, y + h, radius);
    ctx.arcTo(x, y + h, x, y, radius);
    ctx.arcTo(x, y, x + w, y, radius);
    ctx.closePath();
}

function wrapLines(ctx, text, maxWidth, maxLines) {
    const clean = String(text || '').replace(/\s+/g, ' ').trim();
    if (!clean) return [];

    const words = clean.split(' ');
    const lines = [];
    let current = '';

    for (let i = 0; i < words.length; i++) {
        const word = words[i];
        const testLine = current ? `${current} ${word}` : word;
        if (ctx.measureText(testLine).width <= maxWidth) {
            current = testLine;
        } else {
            if (current) lines.push(current);
            current = word;
            if (lines.length >= maxLines) {
                break;
            }
        }
    }
    if (current && lines.length < maxLines) {
        lines.push(current);
    } else if (lines.length === maxLines && current) {
        const lastIdx = maxLines - 1;
        while (ctx.measureText(lines[lastIdx] + '...').width > maxWidth && lines[lastIdx].length > 4) {
            lines[lastIdx] = lines[lastIdx].slice(0, -1).trim();
        }
        if (!lines[lastIdx].endsWith('...')) {
            lines[lastIdx] += '...';
        }
    }

    return lines;
}

/**
 * Procedural royalty-free cricket percussion groove generated via Web Audio API.
 */
async function buildProceduralBeatBuffer(audioCtx, style, durationSec = 4.0) {
    if (style === 'off') return null;

    const sampleRate = audioCtx.sampleRate || 44100;
    const totalSamples = Math.floor(sampleRate * durationSec);
    const offline = new OfflineAudioContext(1, totalSamples, sampleRate);

    const stepSec = style === 'hype' ? 0.25 : 0.5;
    const steps = Math.floor(durationSec / stepSec);

    for (let i = 0; i < steps; i++) {
        const t = i * stepSec;

        // Kick on downbeats
        if (i % 2 === 0) {
            const osc = offline.createOscillator();
            const gain = offline.createGain();
            osc.type = 'sine';
            osc.frequency.setValueAtTime(128, t);
            osc.frequency.exponentialRampToValueAtTime(42, t + 0.14);
            gain.gain.setValueAtTime(0.55, t);
            gain.gain.exponentialRampToValueAtTime(0.001, t + 0.18);
            osc.connect(gain);
            gain.connect(offline.destination);
            osc.start(t);
            osc.stop(t + 0.19);
        }

        // Crisp hi-hat / shaker pulse
        const noiseLen = Math.floor(sampleRate * 0.045);
        const noiseBuf = offline.createBuffer(1, noiseLen, sampleRate);
        const data = noiseBuf.getChannelData(0);
        for (let j = 0; j < noiseLen; j++) {
            data[j] = (Math.random() * 2 - 1) * Math.exp(-j / (noiseLen * 0.3));
        }
        const noise = offline.createBufferSource();
        noise.buffer = noiseBuf;
        const hp = offline.createBiquadFilter();
        hp.type = 'highpass';
        hp.frequency.value = 5200;
        const ng = offline.createGain();
        ng.gain.setValueAtTime(i % 2 === 1 ? 0.22 : 0.1, t);
        ng.gain.exponentialRampToValueAtTime(0.001, t + 0.05);
        noise.connect(hp);
        hp.connect(ng);
        ng.connect(offline.destination);
        noise.start(t);

        // Subtle warm bass pad note on bar start
        if (i % 4 === 0) {
            const bass = offline.createOscillator();
            const bg = offline.createGain();
            bass.type = 'triangle';
            const notes = [65.41, 73.42, 82.41, 61.74];
            bass.frequency.setValueAtTime(notes[(i / 4) % notes.length], t);
            bg.gain.setValueAtTime(0.18, t);
            bg.gain.exponentialRampToValueAtTime(0.001, t + stepSec * 3.6);
            bass.connect(bg);
            bg.connect(offline.destination);
            bass.start(t);
            bass.stop(t + stepSec * 3.8);
        }
    }

    return offline.startRendering();
}

export function initReelStudio(root) {
    let initialProject;
    let curatedImages = [];
    try {
        initialProject = JSON.parse(root.getAttribute('data-project') || '{}');
        curatedImages = JSON.parse(root.getAttribute('data-curated-images') || '[]');
    } catch (e) {
        console.error('Failed to parse Reel Studio project JSON', e);
        return;
    }

    const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
    const refreshEndpoint = root.getAttribute('data-refresh-url') || '/admin/reels/refresh';
    const generateScriptEndpoint = root.getAttribute('data-generate-script-url') || '/admin/reels/generate-script';
    const generateBgsEndpoint = root.getAttribute('data-generate-bgs-url') || '/admin/reels/generate-slide-bgs';
    const ttsEndpoint = root.getAttribute('data-tts-url') || '/admin/reels/tts';
    const translateEndpoint = root.getAttribute('data-translate-url') || '/admin/reels/translate-script';
    const convertEndpoint = root.getAttribute('data-convert-url') || '/admin/reels/convert-mp4';
    const publishEndpoint = root.getAttribute('data-publish-url') || '/admin/reels/publish';
    const proxyEndpoint = root.getAttribute('data-proxy-url') || '/admin/reels/proxy-image';
    const studioBaseUrl = root.getAttribute('data-studio-url') || '/admin/reels';

    // DOM Elements
    const canvas = document.getElementById('reel-canvas');
    const canvasWrapper = document.getElementById('reel-canvas-wrapper');
    const ctx = canvas.getContext('2d');
    const previewBgLoader = document.getElementById('reel-preview-bg-loader');
    const previewBgLoaderText = document.getElementById('reel-preview-bg-loader-text');
    const slidesListEl = document.getElementById('reel-slides-list');
    const refreshReelBtn = document.getElementById('btn-refresh-reel');
    const shuffleBgBtn = document.getElementById('btn-shuffle-bg');
    const imageEngineSelect = document.getElementById('reel-image-engine');
    const connectPuterBtn = document.getElementById('btn-connect-puter');
    const importScriptBtn = document.getElementById('btn-import-script');
    const addSlideBtn = document.getElementById('btn-add-slide');
    const importModal = document.getElementById('reel-import-modal');
    const importTextarea = document.getElementById('import-script-textarea');
    const importAutoBgCheckbox = document.getElementById('import-auto-bg-checkbox');
    const importErrorBox = document.getElementById('import-script-error');
    const closeImportModalBtn = document.getElementById('btn-close-import-modal');
    const cancelImportModalBtn = document.getElementById('btn-cancel-import-script');
    const applyImportModalBtn = document.getElementById('btn-apply-import-script');
    const toastEl = document.getElementById('reel-toast');
    const themeSelect = document.getElementById('reel-theme');
    const animationSelect = document.getElementById('reel-animation-style');
    const aspectSelect = document.getElementById('reel-aspect-ratio');
    const voiceSelect = document.getElementById('reel-voice');
    const voiceRateSelect = document.getElementById('reel-voice-rate');
    const beatSelect = document.getElementById('reel-beat-style');
    const musicVolInput = document.getElementById('reel-music-volume');
    const captionsToggle = document.getElementById('reel-captions-toggle');
    const convertMp4Toggle = document.getElementById('reel-convert-mp4-toggle');
    const generateTtsBtn = document.getElementById('btn-generate-tts');
    const clearVoiceBtn = document.getElementById('btn-clear-voice');
    const recordMicBtn = document.getElementById('btn-record-mic');
    const uploadVoiceInput = document.getElementById('input-upload-voice');
    const uploadMusicInput = document.getElementById('input-upload-music');
    const previewBtn = document.getElementById('btn-preview-reel');
    const exportBtn = document.getElementById('btn-export-reel');
    const articlePicker = document.getElementById('reel-article-picker');
    const loadArticleBtn = document.getElementById('btn-load-article');
    const statusBox = document.getElementById('reel-status-box');
    const voiceFeedbackBox = document.getElementById('reel-voice-feedback');
    const autoVoiceToggle = document.getElementById('reel-auto-voice-toggle');
    const timeLabel = document.getElementById('reel-time-label');
    const progressRange = document.getElementById('reel-scrub-bar');
    const captionTextarea = document.getElementById('reel-social-caption');
    const copyCaptionBtn = document.getElementById('btn-copy-caption');
    const exportResultBox = document.getElementById('reel-export-result');
    const exportVideoPreview = document.getElementById('reel-export-video');
    const exportDownloadLink = document.getElementById('reel-export-download');
    const voiceStatusBadge = document.getElementById('reel-voice-status');
    const publishSocialBtn = document.getElementById('btn-publish-social');
    const pubCheckIg = document.getElementById('pub-check-instagram');
    const pubCheckYt = document.getElementById('pub-check-youtube');
    const pubYtPrivacy = document.getElementById('pub-youtube-privacy');
    const socialResultsBox = document.getElementById('reel-social-results');

    // Mutable State
    const state = {
        articleId: initialProject.source_article_id || null,
        variant: Number(initialProject.variant || 0),
        bgShuffleStep: 0,
        title: initialProject.title || 'CricApp Reel',
        theme: initialProject.theme || 'stadium',
        animationStyle: initialProject.animation_style || '2d',
        aspectRatio: initialProject.aspect_ratio === '16:9' ? '16:9' : '9:16',
        imageEngine: ['manual', 'pollinations', 'puter_flux', 'puter'].includes(imageEngineSelect?.value)
            ? imageEngineSelect.value
            : 'manual',
        voice: initialProject.voice || 'hi-IN-MadhurNeural',
        rate: '+5%',
        beatStyle: 'pulse',
        musicVolume: 0.25,
        autoVoice: true,
        voiceMode: 'ai', // 'ai' | 'mic' | 'upload' | 'off'
        showCaptions: true,
        convertMp4: true,
        slides: Array.isArray(initialProject.slides) && initialProject.slides.length
            ? initialProject.slides.map((s) => normalizeSlideState(s, initialProject.voice || 'hi-IN-MadhurNeural'))
            : [],
        selectedSlideIndex: 0,
        playing: false,
        recording: false,
        micRecording: false,
        playhead: 0,
        audioCtx: null,
        activeAudioNodes: [],
        // Audio tracks: per-slide TTS OR single uploaded/recorded voice track
        slideVoiceBuffers: [], // Array<{ buffer: AudioBuffer|null, boundaries: Array, text: string, cacheKey: string }>
        masterVoiceBuffer: null,
        customMusicBuffer: null,
        exportedVideo: null,
        micRecorder: null,
        micChunks: [],
        imageCache: new Map(),
        objectUrls: [],
    };

    if (themeSelect) themeSelect.value = state.theme;
    if (animationSelect) animationSelect.value = state.animationStyle;
    if (aspectSelect) aspectSelect.value = state.aspectRatio;
    if (imageEngineSelect) imageEngineSelect.value = state.imageEngine;
    if (voiceSelect) voiceSelect.value = state.voice;
    if (autoVoiceToggle) autoVoiceToggle.checked = state.autoVoice;
    if (captionTextarea && initialProject.social_caption) {
        captionTextarea.value = initialProject.social_caption;
    }

    function normalizeSlideState(s, voiceId = state?.voice || 'hi-IN-MadhurNeural') {
        const wantsEnglish = String(voiceId || '').startsWith('en-');
        const hindiVo = String(s.hindi_vo ?? s.narration_hi ?? '').trim();
        const englishVo = String(s.english_vo ?? s.narration_en ?? '').trim();
        const activeNarration = wantsEnglish
            ? (englishVo || String(s.narration || '').trim() || hindiVo)
            : (hindiVo || String(s.narration || '').trim() || englishVo);
        const secVal = Number(s.sec ?? s.duration) || 5.0;

        return {
            ...s,
            hindi_vo: hindiVo,
            english_vo: englishVo,
            narration_hi: hindiVo,
            narration_en: englishVo,
            narration: activeNarration,
            _hinglishBase: String(s.narration_hinglish || activeNarration).trim(),
            duration: secVal,
        };
    }

    function setStatus(msg, tone = 'info') {
        const colors = {
            info: 'bg-slate-800/80 border-white/10 text-slate-200',
            success: 'bg-emerald-500/15 border-emerald-500/30 text-emerald-300',
            warn: 'bg-amber-500/15 border-amber-500/30 text-amber-300',
            error: 'bg-rose-500/15 border-rose-500/30 text-rose-300',
        };
        const cls = `px-3.5 py-2.5 rounded-xl border text-xs font-semibold transition ${colors[tone] || colors.info}`;
        [statusBox, voiceFeedbackBox].forEach((box) => {
            if (!box) return;
            box.className = cls;
            box.textContent = msg;
            box.classList.remove('hidden');
        });
    }

    function updateVoiceBadge(text, active = false) {
        if (!voiceStatusBadge) return;
        voiceStatusBadge.textContent = text;
        voiceStatusBadge.className = active
            ? 'inline-flex items-center gap-1 px-2.5 py-1 rounded-full text-[11px] font-bold bg-emerald-500/20 text-emerald-300 border border-emerald-500/30'
            : 'inline-flex items-center gap-1 px-2.5 py-1 rounded-full text-[11px] font-bold bg-slate-800 text-slate-400 border border-white/10';
    }

    async function ensureAudioContext() {
        if (!state.audioCtx) {
            const Ctx = window.AudioContext || window.webkitAudioContext;
            state.audioCtx = new Ctx();
        }
        if (state.audioCtx.state === 'suspended') {
            try {
                await state.audioCtx.resume();
            } catch (_) {
                // Ignore if resumed cleanly on subsequent gesture
            }
        }
        return state.audioCtx;
    }

    function resolveImageSrc(rawUrl) {
        const clean = String(rawUrl || '').trim();
        if (!clean) return '';
        if (clean.startsWith('blob:') || clean.startsWith('data:') || clean.startsWith('/')) {
            return clean;
        }
        if (clean.startsWith('http://') || clean.startsWith('https://')) {
            // Same-origin already? Load directly
            if (clean.startsWith(window.location.origin + '/')) {
                return clean;
            }
            return `${proxyEndpoint}?url=${encodeURIComponent(clean)}`;
        }
        return clean;
    }

    function updatePreviewBgLoader(seg = null) {
        if (!previewBgLoader) return;
        if (state.recording) {
            previewBgLoader.classList.add('hidden');
            return;
        }
        const activeSlide = seg?.slide || state.slides[state.selectedSlideIndex];
        if (activeSlide && (activeSlide._bgLoading || activeSlide._imgLoading)) {
            if (previewBgLoaderText) {
                const ratioLabel = state.aspectRatio === '16:9' ? '16:9' : '9:16';
                const engineTag = activeSlide._bgLoadingEngine === 'puter' ? 'Puter AI ' : '';
                previewBgLoaderText.textContent = activeSlide._bgLoading
                    ? `Generating ${engineTag}${ratioLabel} BG...`
                    : `Loading ${ratioLabel} background...`;
            }
            previewBgLoader.classList.remove('hidden');
        } else {
            previewBgLoader.classList.add('hidden');
        }
    }

    function applyAspectRatio(nextRatio, rewritePollinationsUrls = true) {
        const ratio = nextRatio === '16:9' ? '16:9' : '9:16';
        state.aspectRatio = ratio;
        const cfg = ASPECT_CONFIGS[ratio];
        const isWide = ratio === '16:9';

        canvas.width = cfg.width;
        canvas.height = cfg.height;

        if (canvasWrapper) {
            canvasWrapper.classList.toggle('max-w-[330px]', !isWide);
            canvasWrapper.classList.toggle('max-w-full', isWide);
        }
        canvas.classList.toggle('aspect-[9/16]', !isWide);
        canvas.classList.toggle('aspect-[16/9]', isWide);

        if (exportVideoPreview) {
            exportVideoPreview.classList.toggle('max-w-[260px]', !isWide);
            exportVideoPreview.classList.toggle('max-w-full', isWide);
        }

        if (rewritePollinationsUrls) {
            let changed = false;
            state.slides.forEach((slide, idx) => {
                const raw = String(slide.image || '');
                if (raw.includes('image.pollinations.ai/prompt/')) {
                    try {
                        const u = new URL(raw);
                        u.searchParams.set('width', String(cfg.bgWidth));
                        u.searchParams.set('height', String(cfg.bgHeight));
                        slide.image = u.toString();
                        loadCanvasImage(slide.image, idx);
                        syncSlideBgDom(idx);
                        changed = true;
                    } catch (_) {
                        // Ignore malformed custom URL
                    }
                }
            });
            if (changed) {
                renderSlidesEditor();
            }
        }

        invalidateExportedVideo();
        renderAt(state.playhead);
    }

    function syncSlideBgDom(idx) {
        const card = slidesListEl?.querySelector(`[data-slide-idx="${idx}"]`);
        const slide = state.slides[idx];
        if (!card || !slide) return;

        const imgInput = card.querySelector('[data-field="image"]');
        if (imgInput && document.activeElement !== imgInput) {
            imgInput.value = slide.image || '';
        }

        const isLoading = Boolean(slide._bgLoading || slide._imgLoading);
        const badgeEl = card.querySelector('[data-role="slide-bg-loading"]');
        if (badgeEl) {
            if (isLoading) {
                badgeEl.textContent = slide._bgLoading ? '⏳ Generating BG...' : '⏳ Loading image...';
                badgeEl.classList.remove('hidden');
            } else {
                badgeEl.classList.add('hidden');
            }
        }

        const nextBtn = card.querySelector('[data-action="cycle-bg"]');
        if (nextBtn) {
            nextBtn.disabled = Boolean(slide._bgLoading);
            nextBtn.textContent = slide._bgLoading ? '⏳ Generating...' : '🔄 Next BG';
            nextBtn.classList.toggle('opacity-60', Boolean(slide._bgLoading));
        }
    }

    function clearImageLoadingForUrl(rawUrl) {
        let changed = false;
        state.slides.forEach((slide, idx) => {
            if (slide._imgLoading && String(slide.image || '').trim() === String(rawUrl || '').trim()) {
                slide._imgLoading = false;
                if (slide._imgTimer) {
                    clearTimeout(slide._imgTimer);
                    slide._imgTimer = null;
                }
                syncSlideBgDom(idx);
                changed = true;
            }
        });
        if (changed) {
            updatePreviewBgLoader();
        }
    }

    function loadCanvasImage(rawUrl, slideIndex = 0) {
        const resolved = resolveImageSrc(rawUrl);
        if (!resolved) return null;

        const cached = state.imageCache.get(resolved);
        if (cached) {
            if (cached.loaded || cached.error) {
                clearImageLoadingForUrl(rawUrl);
            }
            if (cached.error && curatedImages.length > 0) {
                const fallbackUrl = curatedImages[slideIndex % curatedImages.length]?.url || '';
                if (fallbackUrl && fallbackUrl !== rawUrl) {
                    return loadCanvasImage(fallbackUrl, slideIndex);
                }
            }
            return cached.loaded ? cached.img : null;
        }

        const entry = { img: new Image(), loaded: false, error: false };
        entry.img.crossOrigin = 'anonymous';
        entry.img.onload = () => {
            entry.loaded = true;
            clearImageLoadingForUrl(rawUrl);
            if (!state.playing && !state.recording) {
                renderAt(state.playhead);
            }
        };
        entry.img.onerror = () => {
            entry.error = true;
            clearImageLoadingForUrl(rawUrl);
            if (curatedImages.length > 0) {
                const fallbackUrl = curatedImages[slideIndex % curatedImages.length]?.url || '';
                if (fallbackUrl && fallbackUrl !== rawUrl) {
                    loadCanvasImage(fallbackUrl, slideIndex);
                    if (!state.playing && !state.recording) {
                        renderAt(state.playhead);
                    }
                }
            }
        };
        entry.img.src = resolved;
        state.imageCache.set(resolved, entry);
        return null;
    }

    function getTimeline() {
        let cursor = 0;
        const segments = state.slides.map((slide, index) => {
            const dur = clamp(Number(slide.duration) || 5.0, 2.0, 120.0);
            const seg = { index, slide, start: cursor, end: cursor + dur, duration: dur };
            cursor += dur;
            return seg;
        });
        return { segments, total: Math.max(cursor, 2.0) };
    }

    function findSegmentAt(timeSec, timeline) {
        for (const seg of timeline.segments) {
            if (timeSec < seg.end) return seg;
        }
        return timeline.segments[timeline.segments.length - 1];
    }

    function getCaptionStateAt(seg, localSec) {
        const slideVoice = state.slideVoiceBuffers[seg.index];
        const narration = String(seg.slide.narration || '').trim();
        if (!narration) return null;

        // Always display words from slide.narration (Hinglish) timed proportionally or synced to duration
        const words = narration.split(/\s+/).filter(Boolean);
        if (!words.length) return null;

        let totalWindow = Math.max(seg.duration - 0.4, 1.0);
        if (slideVoice && slideVoice.buffer && slideVoice.buffer.duration > 0.5) {
            totalWindow = slideVoice.buffer.duration;
        }
        const progress = clamp(localSec / totalWindow, 0, 0.999);
        const activeIdx = Math.floor(progress * words.length);
        const chunkSize = 5;
        const windowStart = Math.floor(activeIdx / chunkSize) * chunkSize;
        return {
            words: words.slice(windowStart, windowStart + chunkSize),
            activeOffset: activeIdx - windowStart,
        };
    }

    // Clean subtle stadium light sweep without blocking cover images or adding cartoon overlays.
    function drawAnimatedScene(seg, localSec, theme, canvasW, canvasH) {
        const threeD = state.animationStyle === "3d";
        ctx.save();
        ctx.globalAlpha = threeD ? 0.14 : 0.08;
        const sweepY = Math.round(canvasH * 0.15);
        for (let i = 0; i < 3; i++) {
            const lx = ((i * Math.round(canvasW * 0.35) + localSec * 36) % (canvasW + 180)) - 90;
            const glow = ctx.createRadialGradient(lx, sweepY, 4, lx, sweepY, 130);
            glow.addColorStop(0, "#ffffff");
            glow.addColorStop(1, "rgba(255,255,255,0)");
            ctx.fillStyle = glow;
            ctx.fillRect(lx - 130, Math.max(0, sweepY - 130), 260, 270);
        }
        ctx.restore();
    }
    function renderAt(timeSec) {
        const timeline = getTimeline();
        const t = clamp(timeSec, 0, timeline.total);
        const seg = findSegmentAt(t, timeline);
        if (!seg) return;

        const cfg = ASPECT_CONFIGS[state.aspectRatio] || ASPECT_CONFIGS['9:16'];
        const canvasW = cfg.width;
        const canvasH = cfg.height;
        const isWide = state.aspectRatio === '16:9';

        const theme = THEMES[state.theme] || THEMES.stadium;
        const localSec = t - seg.start;
        const slideProgress = clamp(localSec / seg.duration, 0, 1);
        const enterEase = easeOutCubic(clamp(localSec / 0.38, 0, 1));
        const isLastSlide = seg.index === timeline.segments.length - 1;

        // 1. Background Fill
        ctx.fillStyle = theme.bg;
        ctx.fillRect(0, 0, canvasW, canvasH);

        // 2. Background Image with dynamic motion effects (Zoom In, Zoom Out, Pan Left/Right, Pulse, Drift)
        const img = loadCanvasImage(seg.slide.image, seg.index);
        if (img && img.naturalWidth > 0) {
            const effects = ['zoom-in', 'zoom-out', 'pan-left', 'pan-right', 'pulse', 'drift'];
            const effect = seg.slide.effect || effects[seg.index % effects.length];
            let zoom = 1.08;
            let panX = 0;
            let panY = 0;

            if (effect === 'zoom-in') {
                zoom = 1.04 + slideProgress * 0.18;
            } else if (effect === 'zoom-out') {
                zoom = 1.22 - slideProgress * 0.18;
            } else if (effect === 'pan-left') {
                zoom = 1.14;
                panX = (0.5 - slideProgress) * 60;
            } else if (effect === 'pan-right') {
                zoom = 1.14;
                panX = (slideProgress - 0.5) * 60;
            } else if (effect === 'pulse') {
                zoom = 1.08 + Math.sin(slideProgress * Math.PI * 2) * 0.05;
            } else {
                // drift
                zoom = 1.10 + slideProgress * 0.08;
                panX = (seg.index % 2 === 0 ? 1 : -1) * (slideProgress - 0.5) * 40;
                panY = (slideProgress - 0.5) * 28;
            }

            const scale = Math.max(canvasW / img.naturalWidth, canvasH / img.naturalHeight) * zoom;
            const drawW = img.naturalWidth * scale;
            const drawH = img.naturalHeight * scale;
            const dx = (canvasW - drawW) / 2 + panX;
            const dy = (canvasH - drawH) / 2 + panY;

            ctx.save();
            ctx.globalAlpha = 0.92;
            ctx.drawImage(img, dx, dy, drawW, drawH);
            ctx.restore();
        } else {
            // Stylish radial stadium glow fallback
            const rad = ctx.createRadialGradient(canvasW / 2, canvasH * 0.35, 40, canvasW / 2, canvasH * 0.45, Math.max(canvasW, canvasH) * 0.6);
            rad.addColorStop(0, theme.badgeBg);
            rad.addColorStop(1, theme.bg);
            ctx.fillStyle = rad;
            ctx.fillRect(0, 0, canvasW, canvasH);
        }

        drawAnimatedScene(seg, localSec, theme, canvasW, canvasH);

        // 3. Cinematic Top + Bottom Vignette Gradients
        const topGradH = isWide ? 210 : 420;
        const topGrad = ctx.createLinearGradient(0, 0, 0, topGradH);
        topGrad.addColorStop(0, theme.topTint);
        topGrad.addColorStop(1, 'rgba(0,0,0,0)');
        ctx.fillStyle = topGrad;
        ctx.fillRect(0, 0, canvasW, topGradH);

        const botStartY = isWide ? 180 : 420;
        const bottomGrad = ctx.createLinearGradient(0, botStartY, 0, canvasH);
        bottomGrad.addColorStop(0, 'rgba(0,0,0,0.08)');
        bottomGrad.addColorStop(0.38, 'rgba(4, 9, 20, 0.72)');
        bottomGrad.addColorStop(0.72, theme.bottomTint);
        bottomGrad.addColorStop(1, '#020612');
        ctx.fillStyle = bottomGrad;
        ctx.fillRect(0, botStartY, canvasW, canvasH - botStartY);

        // Subtle stadium grid accent lines
        const headerLineY = isWide ? 96 : 108;
        const marginX = isWide ? 56 : 40;
        ctx.save();
        ctx.strokeStyle = 'rgba(255,255,255,0.04)';
        ctx.lineWidth = 1;
        ctx.beginPath();
        ctx.moveTo(marginX, headerLineY);
        ctx.lineTo(canvasW - marginX, headerLineY);
        ctx.stroke();
        ctx.restore();

        // 4. Top Story Segmented Progress Bars
        const barGap = 8;
        const barY = isWide ? 24 : 36;
        const barTotalW = canvasW - marginX * 2 - barGap * (timeline.segments.length - 1);
        const barW = barTotalW / timeline.segments.length;
        for (let i = 0; i < timeline.segments.length; i++) {
            const bx = marginX + i * (barW + barGap);
            drawRoundedRect(ctx, bx, barY, barW, 6, 3);
            ctx.fillStyle = 'rgba(255,255,255,0.22)';
            ctx.fill();

            let fillRatio = 0;
            if (i < seg.index) fillRatio = 1;
            else if (i === seg.index) fillRatio = slideProgress;
            if (fillRatio > 0) {
                drawRoundedRect(ctx, bx, barY, Math.max(6, barW * fillRatio), 6, 3);
                ctx.fillStyle = theme.accent;
                ctx.fill();
            }
        }

        // 5. Brand Pill & Slide Counter
        const pillTopY = isWide ? 44 : 62;
        ctx.save();
        drawRoundedRect(ctx, marginX, pillTopY, 188, 38, 19);
        ctx.fillStyle = theme.brandBg;
        ctx.fill();
        ctx.fillStyle = '#ffffff';
        ctx.font = '800 18px Inter, system-ui, -apple-system, sans-serif';
        ctx.textAlign = 'center';
        ctx.textBaseline = 'middle';
        ctx.fillText('CRICAPP.IN', marginX + 94, pillTopY + 20);

        const counterText = `${seg.index + 1} / ${timeline.segments.length}`;
        const counterX = canvasW - marginX - 82;
        drawRoundedRect(ctx, counterX, pillTopY, 82, 38, 19);
        ctx.fillStyle = 'rgba(15, 23, 42, 0.72)';
        ctx.fill();
        ctx.strokeStyle = 'rgba(255,255,255,0.18)';
        ctx.lineWidth = 1.5;
        ctx.stroke();
        ctx.fillStyle = '#e2e8f0';
        ctx.font = '700 17px Inter, system-ui, sans-serif';
        ctx.fillText(counterText, counterX + 41, pillTopY + 20);
        ctx.restore();

        // 6. Slide Content Card (Animated Entrance — stays crisp at t=0 too)
        const slideOffsetY = (1 - enterEase) * 20;
        ctx.save();
        ctx.globalAlpha = 0.25 + 0.75 * enterEase;
        ctx.translate(0, slideOffsetY);

        const contentX = isWide ? 58 : 44;
        const maxTextW = canvasW - contentX * 2;
        let cursorY = isWide
            ? (isLastSlide ? 195 : 235)
            : (isLastSlide ? 560 : 610);

        // Category / Step Badge
        const badgeLabel = String(seg.slide.badge || 'CRICKET UPDATE').toUpperCase();
        ctx.font = '800 19px Inter, system-ui, sans-serif';
        const badgeW = Math.min(maxTextW, ctx.measureText(badgeLabel).width + 44);
        drawRoundedRect(ctx, contentX, cursorY, badgeW, 40, 12);
        ctx.fillStyle = theme.badgeBg;
        ctx.fill();
        ctx.strokeStyle = theme.badgeBorder;
        ctx.lineWidth = 1.5;
        ctx.stroke();
        ctx.fillStyle = theme.badgeColor;
        ctx.textAlign = 'left';
        ctx.textBaseline = 'middle';
        ctx.fillText(badgeLabel, contentX + 22, cursorY + 21);

        cursorY += isWide ? 56 : 66;

        // Main Headline
        ctx.font = isWide
            ? '900 44px Inter, system-ui, -apple-system, sans-serif'
            : '900 48px Inter, system-ui, -apple-system, sans-serif';
        ctx.fillStyle = '#ffffff';
        ctx.shadowColor = 'rgba(0,0,0,0.65)';
        ctx.shadowBlur = 16;
        ctx.shadowOffsetY = 4;
        const headLines = wrapLines(ctx, seg.slide.headline || '', maxTextW, isWide ? 2 : 3);
        ctx.textBaseline = 'top';
        for (const line of headLines) {
            ctx.fillText(line, contentX, cursorY);
            cursorY += isWide ? 52 : 58;
        }
        ctx.shadowBlur = 0;
        ctx.shadowOffsetY = 0;

        // Accent bar
        cursorY += isWide ? 6 : 8;
        drawRoundedRect(ctx, contentX, cursorY, 76, 6, 3);
        ctx.fillStyle = theme.highlight;
        ctx.fill();
        cursorY += isWide ? 18 : 24;

        // Subtext
        ctx.font = isWide
            ? '600 25px Inter, system-ui, sans-serif'
            : '600 28px Inter, system-ui, sans-serif';
        ctx.fillStyle = '#e2e8f0';
        const subLines = wrapLines(ctx, seg.slide.subtext || '', maxTextW, isWide ? 2 : 3);
        for (const line of subLines) {
            ctx.fillText(line, contentX, cursorY);
            cursorY += isWide ? 34 : 38;
        }

        // Last slide CTA pill
        if (isLastSlide) {
            cursorY += isWide ? 14 : 22;
            const ctaH = isWide ? 52 : 62;
            drawRoundedRect(ctx, contentX, cursorY, 360, ctaH, 16);
            ctx.fillStyle = theme.highlight;
            ctx.fill();
            ctx.fillStyle = '#090d16';
            ctx.font = isWide ? '900 22px Inter, system-ui, sans-serif' : '900 24px Inter, system-ui, sans-serif';
            ctx.textAlign = 'center';
            ctx.textBaseline = 'middle';
            ctx.fillText('VISIT WWW.CRICAPP.IN', contentX + 180, cursorY + ctaH / 2 + 1);
        }

        ctx.restore();

        // 7. Animated Karaoke Word Captions (above safe zone)
        if (state.showCaptions) {
            const cap = getCaptionStateAt(seg, localSec);
            if (cap && cap.words.length > 0) {
                ctx.save();
                ctx.font = '800 26px Inter, system-ui, sans-serif';
                const wordWidths = cap.words.map((w) => ctx.measureText(w).width);
                const spaceW = 11;
                const totalW = wordWidths.reduce((a, b) => a + b, 0) + spaceW * (cap.words.length - 1);
                const pillW = Math.min(canvasW - 64, totalW + 46);
                const pillX = (canvasW - pillW) / 2;
                const pillY = isWide ? canvasH - 114 : 1090;

                drawRoundedRect(ctx, pillX, pillY, pillW, 56, 16);
                ctx.fillStyle = 'rgba(2, 6, 18, 0.84)';
                ctx.fill();
                ctx.strokeStyle = 'rgba(255,255,255,0.16)';
                ctx.lineWidth = 1.5;
                ctx.stroke();

                let wx = pillX + (pillW - totalW) / 2;
                ctx.textAlign = 'left';
                ctx.textBaseline = 'middle';
                cap.words.forEach((word, idx) => {
                    ctx.fillStyle = idx === cap.activeOffset ? theme.highlight : '#f8fafc';
                    ctx.fillText(word, wx, pillY + 29);
                    wx += wordWidths[idx] + spaceW;
                });
                ctx.restore();
            }
        }

        // 8. Persistent Safe Footer Watermark
        ctx.save();
        ctx.fillStyle = 'rgba(203, 213, 225, 0.72)';
        ctx.font = '700 17px Inter, system-ui, sans-serif';
        ctx.textAlign = 'center';
        ctx.textBaseline = 'middle';
        ctx.fillText('Live Scores  •  Ball-by-Ball  •  Cricket News @ CricApp.in', canvasW / 2, isWide ? canvasH - 32 : 1205);
        ctx.restore();

        // Update time UI
        if (timeLabel) {
            timeLabel.textContent = `${t.toFixed(1)}s / ${timeline.total.toFixed(1)}s`;
        }
        if (progressRange && document.activeElement !== progressRange) {
            progressRange.max = String(timeline.total);
            progressRange.value = String(t);
        }
        updatePreviewBgLoader(seg);
    }

    function preloadSlideImages(timeoutMs = 2500) {
        const promises = state.slides.map((slide, idx) => {
            const resolved = resolveImageSrc(slide.image);
            if (!resolved) return Promise.resolve();
            const existing = state.imageCache.get(resolved);
            if (existing && (existing.loaded || existing.error)) {
                return Promise.resolve();
            }
            loadCanvasImage(slide.image, idx);
            const entry = state.imageCache.get(resolved);
            if (!entry) return Promise.resolve();
            return new Promise((resolve) => {
                const onDone = () => resolve();
                entry.img.addEventListener('load', onDone, { once: true });
                entry.img.addEventListener('error', onDone, { once: true });
            });
        });
        return Promise.race([
            Promise.all(promises),
            new Promise((resolve) => setTimeout(resolve, timeoutMs)),
        ]);
    }

    function stopAudioPlayback() {
        state.activeAudioNodes.forEach((node) => {
            try {
                node.stop();
            } catch (_) {
                // Already stopped
            }
            try {
                node.disconnect();
            } catch (_) {
                // Already disconnected
            }
        });
        state.activeAudioNodes = [];
    }

    async function prepareMusicBuffer(audioCtx) {
        if (state.beatStyle === 'off' && !state.customMusicBuffer) {
            return null;
        }
        if (state.customMusicBuffer) {
            return state.customMusicBuffer;
        }
        return buildProceduralBeatBuffer(audioCtx, state.beatStyle, 4.0);
    }

    function scheduleAudioGraph(audioCtx, destinationNode, offsetSec = 0, musicBuf = null, keepalive = false) {
        const timeline = getTimeline();
        const hasAnyVoice = Boolean(
            state.masterVoiceBuffer || state.slideVoiceBuffers.some((v) => v && v.buffer)
        );

        // Compute startAt AFTER any async buffer work so start times are always in the future
        const startAt = audioCtx.currentTime + 0.06;

        if (keepalive && typeof audioCtx.createConstantSource === 'function') {
            try {
                const keeper = audioCtx.createConstantSource();
                keeper.offset.value = 0;
                const kGain = audioCtx.createGain();
                kGain.gain.value = 0;
                keeper.connect(kGain);
                kGain.connect(destinationNode);
                keeper.start(audioCtx.currentTime);
                state.activeAudioNodes.push(keeper);
            } catch (_) {
                // Optional silent keepalive
            }
        }

        // Background music (custom file or procedural Web Audio beat)
        if (musicBuf) {
            const src = audioCtx.createBufferSource();
            src.buffer = musicBuf;
            src.loop = true;

            const gainNode = audioCtx.createGain();
            // Auto-duck background music when voiceover is present
            const baseVol = clamp(state.musicVolume, 0, 1);
            gainNode.gain.value = hasAnyVoice ? baseVol * 0.25 : baseVol * 0.65;

            src.connect(gainNode);
            gainNode.connect(destinationNode);

            const musicOffset = offsetSec % musicBuf.duration;
            const remaining = Math.max(0.1, timeline.total - offsetSec);
            src.start(startAt, musicOffset, remaining);
            state.activeAudioNodes.push(src);
        }

        // Master single voice track (Mic / Uploaded MP3)
        if (state.masterVoiceBuffer) {
            if (offsetSec < state.masterVoiceBuffer.duration) {
                const vSrc = audioCtx.createBufferSource();
                vSrc.buffer = state.masterVoiceBuffer;
                const vGain = audioCtx.createGain();
                vGain.gain.value = 1.05;
                vSrc.connect(vGain);
                vGain.connect(destinationNode);
                vSrc.start(startAt, offsetSec);
                state.activeAudioNodes.push(vSrc);
            }
            return startAt;
        }

        // Per-slide synthesized TTS buffers
        timeline.segments.forEach((seg) => {
            const voiceItem = state.slideVoiceBuffers[seg.index];
            if (!voiceItem || !voiceItem.buffer) return;
            if (seg.end <= offsetSec) return;

            const vSrc = audioCtx.createBufferSource();
            vSrc.buffer = voiceItem.buffer;
            const vGain = audioCtx.createGain();
            vGain.gain.value = 1.1;
            vSrc.connect(vGain);
            vGain.connect(destinationNode);

            if (offsetSec <= seg.start) {
                vSrc.start(startAt + (seg.start - offsetSec));
            } else {
                const trim = offsetSec - seg.start;
                if (trim < voiceItem.buffer.duration) {
                    vSrc.start(startAt, trim);
                }
            }
            state.activeAudioNodes.push(vSrc);
        });

        return startAt;
    }

    async function generateAllSlidesTts(forceAll = true) {
        if (!state.slides.length) return false;
        const audioCtx = await ensureAudioContext();
        const voice = voiceSelect?.value || 'hi-IN-MadhurNeural';
        const rate = voiceRateSelect?.value || '+5%';

        if (generateTtsBtn) generateTtsBtn.disabled = true;
        const origLabel = generateTtsBtn ? generateTtsBtn.textContent : '🎙️ Generate AI Voiceover';
        state.masterVoiceBuffer = null;
        state.voiceMode = 'ai';

        let lastEngine = '';

        try {
            const newBuffers = [];
            for (let i = 0; i < state.slides.length; i++) {
                const slide = state.slides[i];
                const captionScript = String(slide.narration || slide.headline || '').trim();
                const isEditedHinglish = Boolean(slide._hinglishBase && captionScript !== slide._hinglishBase);
                // When user kept the auto-generated Hinglish caption & chose a Hindi voice, speak matched Devanagari Hindi for crisp natural pronunciation
                const speechToSend = (voice.startsWith('hi-') && slide.narration_hi && !isEditedHinglish)
                    ? String(slide.narration_hi).trim()
                    : captionScript;
                const cacheKey = `${voice}|${rate}|${captionScript}|${speechToSend}`;
                const prev = state.slideVoiceBuffers[i];

                if (!forceAll && prev && prev.buffer && prev.cacheKey === cacheKey) {
                    newBuffers.push(prev);
                    continue;
                }

                if (generateTtsBtn) {
                    generateTtsBtn.textContent = `🎙️ Voice ${i + 1}/${state.slides.length}...`;
                }
                setStatus(`Generating AI voiceover (${i + 1}/${state.slides.length})...`, 'info');

                if (!speechToSend) {
                    newBuffers.push(null);
                    continue;
                }

                const resp = await fetch(ttsEndpoint, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': csrfToken,
                    },
                    body: JSON.stringify({
                        text: speechToSend,
                        voice,
                        rate,
                        pitch: '+0Hz',
                        auto_translate_hindi: true,
                    }),
                });

                const data = await resp.json().catch(() => ({}));
                if (!resp.ok || !data.audio_base64) {
                    throw new Error(data.message || 'Voice synthesis failed.');
                }

                if (data.engine) lastEngine = data.engine;
                if (!voice.startsWith('hi-') && !slide.narration_en) {
                    slide.narration_en = captionScript;
                }
                if (data.spoken_text && voice.startsWith('hi-')) {
                    slide.narration_hi = data.spoken_text;
                    slide.narration = data.spoken_text;
                    slide._hinglishBase = data.spoken_text;
                }
                if (data.hinglish_text && voice.startsWith('hi-')) {
                    slide.narration_hinglish = data.hinglish_text;
                }

                const finalCaption = String(slide.narration || captionScript).trim();
                const finalKey = `${voice}|${rate}|${finalCaption}|${slide.narration_hi || speechToSend}`;
                const arrayBuf = base64ToArrayBuffer(data.audio_base64);
                const decoded = await audioCtx.decodeAudioData(arrayBuf);
                // Match slide duration tightly to natural speech + 0.45s breathing gap
                slide.duration = Number(clamp(decoded.duration + 0.45, 2.5, 20.0).toFixed(1));
                newBuffers.push({
                    buffer: decoded,
                    boundaries: Array.isArray(data.boundaries) ? data.boundaries : [],
                    text: finalCaption,
                    cacheKey: finalKey,
                });
            }

            state.slideVoiceBuffers = newBuffers;
            renderSlidesEditor();
            renderAt(state.playhead);
            const engineTag = lastEngine ? ` • ${lastEngine}` : '';
            updateVoiceBadge(`AI Voice Ready (${voice.split('-')[2] || voice}${engineTag})`, true);
            setStatus(`Voiceover synced across ${state.slides.length} slides!`, 'success');
            return true;
        } catch (err) {
            setStatus(err.message || 'Could not generate AI voiceover.', 'warn');
            return false;
        } finally {
            if (generateTtsBtn) {
                generateTtsBtn.disabled = false;
                generateTtsBtn.textContent = origLabel;
            }
        }
    }

    async function ensureVoiceoverReady() {
        if (!state.autoVoice || state.voiceMode !== 'ai') {
            return true;
        }
        if (state.masterVoiceBuffer) {
            return true;
        }
        const voice = voiceSelect?.value || 'hi-IN-MadhurNeural';
        const rate = voiceRateSelect?.value || '+8%';
        const pitch = voice.startsWith('hi-') ? '+2Hz' : '+0Hz';
        const allReady = state.slides.length > 0 && state.slides.every((slide, idx) => {
            const captionScript = String(slide.narration || slide.headline || '').trim();
            const isEditedHinglish = Boolean(slide._hinglishBase && captionScript !== slide._hinglishBase);
            const speechToSend = (voice.startsWith('hi-') && slide.narration_hi && !isEditedHinglish)
                ? String(slide.narration_hi).trim()
                : captionScript;
            if (!speechToSend) return true;
            const prev = state.slideVoiceBuffers[idx];
            return prev && prev.buffer && prev.engine !== 'gtts' && prev.engine !== 'google-tts' && prev.cacheKey === `${voice}|${rate}|${pitch}|${captionScript}|${speechToSend}`;
        });
        if (allReady) {
            return true;
        }
        return generateAllSlidesTts(false);
    }

    async function togglePreviewPlayback() {
        if (state.playing) {
            state.playing = false;
            stopAudioPlayback();
            if (previewBtn) previewBtn.textContent = '▶ Play Preview';
            return;
        }

        const origLabel = previewBtn ? previewBtn.textContent : '▶ Play Preview';
        if (previewBtn) {
            previewBtn.disabled = true;
            previewBtn.textContent = '⏳ Preparing Voice...';
        }

        try {
            await ensureVoiceoverReady();
            const timeline = getTimeline();
            if (state.playhead >= timeline.total - 0.1) {
                state.playhead = 0;
            }

            const audioCtx = await ensureAudioContext();
            const musicBuf = await prepareMusicBuffer(audioCtx);
            const startAt = scheduleAudioGraph(audioCtx, audioCtx.destination, state.playhead, musicBuf, false);

            state.playing = true;
            if (previewBtn) {
                previewBtn.disabled = false;
                previewBtn.textContent = '⏸ Pause';
            }

            const delayMs = Math.max(0, (startAt - audioCtx.currentTime) * 1000);
            const startPerf = performance.now() + delayMs;
            const startPlayhead = state.playhead;

            const tick = (now) => {
                if (!state.playing || state.recording) return;
                const elapsed = startPlayhead + Math.max(0, (now - startPerf) / 1000);
                state.playhead = elapsed;
                renderAt(elapsed);

                if (elapsed >= timeline.total) {
                    state.playing = false;
                    state.playhead = 0;
                    stopAudioPlayback();
                    renderAt(0);
                    if (previewBtn) previewBtn.textContent = '▶ Play Preview';
                    return;
                }
                requestAnimationFrame(tick);
            };
            requestAnimationFrame(tick);
        } catch (err) {
            if (previewBtn) {
                previewBtn.disabled = false;
                previewBtn.textContent = origLabel;
            }
            setStatus(`Preview error: ${err.message || 'Could not start audio'}`, 'error');
        }
    }

    async function toggleMicRecording() {
        if (state.micRecording && state.micRecorder) {
            state.micRecorder.stop();
            return;
        }

        if (!navigator.mediaDevices?.getUserMedia) {
            setStatus('Browser microphone recording is unavailable on this connection. Upload an MP3/WAV file instead.', 'warn');
            return;
        }

        try {
            const stream = await navigator.mediaDevices.getUserMedia({ audio: true });
            const recorder = new MediaRecorder(stream);
            state.micChunks = [];
            state.micRecorder = recorder;
            state.micRecording = true;
            recordMicBtn.textContent = '⏹ Stop Mic';
            recordMicBtn.classList.add('bg-rose-600', 'text-white');

            recorder.ondataavailable = (e) => {
                if (e.data && e.data.size > 0) state.micChunks.push(e.data);
            };
            recorder.onstop = async () => {
                stream.getTracks().forEach((tr) => tr.stop());
                state.micRecording = false;
                recordMicBtn.textContent = '🎤 Record Mic';
                recordMicBtn.classList.remove('bg-rose-600', 'text-white');

                const blob = new Blob(state.micChunks, { type: recorder.mimeType || 'audio/webm' });
                const arr = await blob.arrayBuffer();
                const audioCtx = await ensureAudioContext();
                state.masterVoiceBuffer = await audioCtx.decodeAudioData(arr);
                state.slideVoiceBuffers = [];
                state.voiceMode = 'mic';
                updateVoiceBadge(`Mic Recording (${state.masterVoiceBuffer.duration.toFixed(1)}s)`, true);
                setStatus('Mic voiceover loaded! Press Play Preview to listen with the visuals.', 'success');
            };
            recorder.start();
            setStatus('Recording microphone... Speak your cricket commentary, then click Stop Mic.', 'info');
        } catch (e) {
            setStatus('Microphone permission denied or unavailable.', 'error');
        }
    }

    function invalidateExportedVideo() {
        state.exportedVideo = null;
    }

    function pickBestRecorderMime() {
        const candidates = [
            'video/mp4;codecs=avc1.42E01E,mp4a.40.2',
            'video/mp4;codecs=avc1',
            'video/mp4',
            'video/webm;codecs=vp8,opus',
            'video/webm;codecs=vp9,opus',
            'video/webm',
        ];
        for (const m of candidates) {
            if (typeof MediaRecorder !== 'undefined' && MediaRecorder.isTypeSupported(m)) {
                return m;
            }
        }
        return '';
    }

    async function exportReelVideo(options = {}) {
        const shouldDownload = options && typeof options === 'object' && 'autoDownload' in options
            ? Boolean(options.autoDownload)
            : true;
        if (state.recording) return null;
        if (state.playing) {
            state.playing = false;
            stopAudioPlayback();
            if (previewBtn) previewBtn.textContent = '▶ Play Preview';
        }

        if (typeof canvas.captureStream !== 'function' || typeof MediaRecorder === 'undefined') {
            setStatus('Your browser does not support HTML5 Canvas video recording. Try Chrome, Edge, or Brave.', 'error');
            return null;
        }

        state.recording = true;
        exportBtn.disabled = true;
        const origText = exportBtn.textContent;

        try {
            exportBtn.textContent = '🎙️ Preparing Voice...';
            await ensureVoiceoverReady();

            const timeline = getTimeline();
            setStatus('Loading images & syncing voiceover audio track...', 'info');
            await preloadSlideImages(2500);

            const audioCtx = await ensureAudioContext();
            const musicBuf = await prepareMusicBuffer(audioCtx);
            const hasVoice = Boolean(
                state.masterVoiceBuffer || state.slideVoiceBuffers.some((v) => v && v.buffer)
            );
            const hasAudio = Boolean(musicBuf || hasVoice);

            renderAt(0);
            const canvasStream = canvas.captureStream(30);
            const tracks = [...canvasStream.getVideoTracks()];

            let dest = null;
            if (hasAudio) {
                dest = audioCtx.createMediaStreamDestination();
                dest.stream.getAudioTracks().forEach((tr) => tracks.push(tr));
            }

            const combinedStream = new MediaStream(tracks);
            const mimeType = pickBestRecorderMime();
            const recorderOptions = { videoBitsPerSecond: state.aspectRatio === '16:9' ? 3500000 : 2500000 };
            if (mimeType) recorderOptions.mimeType = mimeType;

            const recorder = new MediaRecorder(combinedStream, recorderOptions);
            const chunks = [];
            recorder.ondataavailable = (e) => {
                if (e.data && e.data.size > 0) chunks.push(e.data);
            };

            const stoppedPromise = new Promise((resolve) => {
                recorder.onstop = resolve;
            });

            // Start MediaRecorder BEFORE scheduling WebAudio so frame 0 captures initial audio samples cleanly
            recorder.start(250);
            await new Promise((r) => setTimeout(r, 60));

            let startAt = audioCtx.currentTime;
            if (hasAudio && dest) {
                startAt = scheduleAudioGraph(audioCtx, dest, 0, musicBuf, true);
            }

            setStatus(`Recording ${state.aspectRatio} video with voiceover + beat... Keep this tab open.`, 'info');
            const delayMs = Math.max(0, (startAt - audioCtx.currentTime) * 1000);
            const renderStart = performance.now() + delayMs;

            await new Promise((resolve) => {
                const step = (now) => {
                    const elapsed = Math.max(0, (now - renderStart) / 1000);
                    state.playhead = Math.min(elapsed, timeline.total);
                    renderAt(state.playhead);

                    const pct = Math.min(99, Math.round((elapsed / timeline.total) * 100));
                    exportBtn.textContent = `⏺ Recording ${pct}%`;

                    if (elapsed >= timeline.total) {
                        resolve();
                        return;
                    }
                    requestAnimationFrame(step);
                };
                requestAnimationFrame(step);
            });

            await new Promise((r) => setTimeout(r, 150));
            recorder.stop();
            await stoppedPromise;
            stopAudioPlayback();
            combinedStream.getTracks().forEach((tr) => tr.stop());

            const rawType = recorder.mimeType || mimeType || 'video/webm';
            const rawBlob = new Blob(chunks, { type: rawType });

            let finalBlob = rawBlob;
            let finalExt = rawType.includes('mp4') ? 'mp4' : 'webm';

            // Try server-side FFmpeg conversion for universal Instagram/YouTube/WhatsApp MP4 compatibility
            if (state.convertMp4 && convertEndpoint) {
                exportBtn.textContent = '⚙️ Converting to MP4...';
                setStatus('Converting to Instagram & YouTube Shorts MP4 (H.264/AAC)...', 'info');
                const form = new FormData();
                form.append('video', rawBlob, `cricapp-reel.${finalExt}`);
                form.append('max_duration', String(Math.ceil(timeline.total + 2)));
                form.append('aspect_ratio', state.aspectRatio);

                try {
                    const mp4Resp = await fetch(convertEndpoint, {
                        method: 'POST',
                        headers: { 'X-CSRF-TOKEN': csrfToken },
                        body: form,
                    });
                    if (mp4Resp.ok && (mp4Resp.headers.get('Content-Type') || '').includes('video/mp4')) {
                        finalBlob = await mp4Resp.blob();
                        finalExt = 'mp4';
                        setStatus('Reel exported as universal MP4 (H.264/AAC)! Ready to upload to Instagram & YouTube.', 'success');
                    } else {
                        const errJson = await mp4Resp.json().catch(() => ({}));
                        setStatus(
                            (errJson.message || 'Server MP4 converter unavailable here.') +
                                ` Saved native .${finalExt.toUpperCase()} video directly.`,
                            'warn'
                        );
                    }
                } catch (_) {
                    setStatus(`MP4 server offline — saved high-quality .${finalExt.toUpperCase()} directly from browser.`, 'warn');
                }
            } else {
                setStatus(`Reel rendered successfully (.${finalExt.toUpperCase()})!`, 'success');
            }

            const blobUrl = URL.createObjectURL(finalBlob);
            state.objectUrls.push(blobUrl);
            const fileName = `cricapp-reel-${Date.now()}.${finalExt}`;

            if (exportVideoPreview && exportResultBox && exportDownloadLink) {
                exportVideoPreview.src = blobUrl;
                exportDownloadLink.href = blobUrl;
                exportDownloadLink.download = fileName;
                exportDownloadLink.textContent = `⬇️ Download ${finalExt.toUpperCase()} (${(finalBlob.size / (1024 * 1024)).toFixed(1)} MB)`;
                exportResultBox.classList.remove('hidden');
            }

            const durationCeil = Math.ceil(timeline.total + 2);
            state.exportedVideo = { blob: finalBlob, ext: finalExt, duration: durationCeil };
            if (typeof window.gtag === 'function') {
                window.gtag('event', 'reel_create', { format: finalExt, export_method: 'browser_renderer' });
            }

            // Trigger immediate download for convenience when Export button clicked directly
            if (shouldDownload) {
                const autoA = document.createElement('a');
                autoA.href = blobUrl;
                autoA.download = fileName;
                document.body.appendChild(autoA);
                autoA.click();
                autoA.remove();
            }
            return state.exportedVideo;
        } catch (err) {
            console.error(err);
            setStatus(`Export failed: ${err.message || 'Unknown error'}`, 'error');
            return null;
        } finally {
            state.recording = false;
            state.playhead = 0.4;
            renderAt(0.4);
            exportBtn.disabled = false;
            exportBtn.textContent = origText;
        }
    }

    async function publishToSocialPlatforms() {
        if (!publishSocialBtn || state.recording) return;
        const platforms = [];
        if (pubCheckIg && pubCheckIg.checked && !pubCheckIg.disabled) platforms.push('instagram');
        if (pubCheckYt && pubCheckYt.checked && !pubCheckYt.disabled) platforms.push('youtube');

        if (!platforms.length) {
            setStatus('Select Instagram or YouTube first (connect at least one channel above).', 'warn');
            return;
        }

        const origLabel = publishSocialBtn.textContent;
        publishSocialBtn.disabled = true;
        publishSocialBtn.textContent = '⏳ Rendering & Publishing...';
        if (socialResultsBox) {
            socialResultsBox.innerHTML = '';
            socialResultsBox.classList.add('hidden');
        }

        try {
            let rendered = state.exportedVideo;
            if (!rendered || !rendered.blob) {
                setStatus('Step 1/2: Rendering 9:16 Reel with voiceover & audio...', 'info');
                rendered = await exportReelVideo({ autoDownload: false });
            }
            if (!rendered || !rendered.blob) {
                return;
            }

            publishSocialBtn.textContent = '🚀 Uploading to IG/YT...';
            setStatus(`Step 2/2: Uploading MP4 & publishing to ${platforms.join(' & ')} (may take ~25-45s)...`, 'info');

            const caption = (captionTextarea?.value || state.title || '').trim();
            const headlineTitle = (state.slides[0]?.headline || state.title || 'CricApp Live Cricket').trim();
            const form = new FormData();
            form.append('video', rendered.blob, `cricapp-reel.${rendered.ext || 'mp4'}`);
            platforms.forEach((p) => form.append('platforms[]', p));
            form.append('title', headlineTitle);
            form.append('caption', caption);
            form.append('privacy', pubYtPrivacy?.value || 'public');
            form.append('max_duration', String(rendered.duration || 90));
            form.append('aspect_ratio', state.aspectRatio);

            const resp = await fetch(publishEndpoint, {
                method: 'POST',
                headers: {
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': csrfToken,
                },
                body: form,
            });
            const data = await resp.json().catch(() => ({}));
            const results = data.results || {};
            const lines = [];

            if (results.instagram) {
                if (results.instagram.ok) {
                    const igUrl = escapeHtml(results.instagram.url || 'https://www.instagram.com/cricapp_official/reels/');
                    lines.push(`<div class="px-3 py-2 rounded-xl bg-emerald-500/15 border border-emerald-500/30 text-emerald-200 font-bold flex items-center justify-between gap-2"><span>✅ Instagram Reel Published!</span><a href="${igUrl}" target="_blank" rel="noopener" class="underline text-emerald-300">Open Reel ↗</a></div>`);
                } else {
                    lines.push(`<div class="px-3 py-2 rounded-xl bg-rose-500/15 border border-rose-500/30 text-rose-200">⚠️ Instagram failed: ${escapeHtml(results.instagram.message || 'Unknown error')}</div>`);
                }
            }

            if (results.youtube) {
                if (results.youtube.ok) {
                    const ytUrl = escapeHtml(results.youtube.url || 'https://studio.youtube.com');
                    const privTag = results.youtube.privacy ? ` (${escapeHtml(results.youtube.privacy)})` : '';
                    lines.push(`<div class="px-3 py-2 rounded-xl bg-emerald-500/15 border border-emerald-500/30 text-emerald-200 font-bold flex items-center justify-between gap-2"><span>✅ YouTube Short Uploaded${privTag}!</span><a href="${ytUrl}" target="_blank" rel="noopener" class="underline text-emerald-300">Watch Short ↗</a></div>`);
                } else {
                    lines.push(`<div class="px-3 py-2 rounded-xl bg-rose-500/15 border border-rose-500/30 text-rose-200">⚠️ YouTube failed: ${escapeHtml(results.youtube.message || 'Unknown error')}</div>`);
                }
            }

            if (!lines.length) {
                lines.push(`<div class="px-3 py-2 rounded-xl bg-rose-500/15 border border-rose-500/30 text-rose-200">⚠️ ${escapeHtml(data.message || 'Auto-post failed.')}</div>`);
            }

            if (socialResultsBox) {
                socialResultsBox.innerHTML = lines.join('');
                socialResultsBox.classList.remove('hidden');
            }

            const anyOk = Object.values(results).some((r) => r && r.ok);
            if (anyOk && typeof window.gtag === 'function') {
                window.gtag('event', 'reel_publish', { platforms: Object.keys(results).filter((platform) => results[platform]?.ok).join(',') });
            }
            setStatus(
                anyOk ? 'Auto-Post complete! Links are ready in the Social results below.' : (data.message || 'Auto-Post failed — check error details below.'),
                anyOk ? 'success' : 'error'
            );
        } catch (err) {
            setStatus(`Auto-Post error: ${err.message || 'Network failure'}`, 'error');
        } finally {
            publishSocialBtn.disabled = false;
            publishSocialBtn.textContent = origLabel;
        }
    }

    function renderSlidesEditor() {
        if (!slidesListEl) return;

        const curatedOptions = curatedImages
            .map(
                (c) =>
                    `<button type="button" data-action="pick-curated" data-url="${escapeHtml(c.url)}" class="px-2 py-1 rounded-lg bg-slate-800 hover:bg-slate-700 text-[10px] font-bold text-slate-300 border border-white/10 transition">${escapeHtml(c.label)}</button>`
            )
            .join('');

        slidesListEl.innerHTML = state.slides
            .map((slide, idx) => {
                const isSelected = idx === state.selectedSlideIndex;
                return `
                <div class="rounded-2xl border ${isSelected ? 'border-emerald-500/50 bg-slate-900/90' : 'border-white/10 bg-slate-900/55'} p-4 space-y-3 transition" data-slide-idx="${idx}">
                    <div class="flex items-center justify-between gap-2">
                        <button type="button" data-action="focus-slide" class="flex items-center gap-2 text-left">
                            <span class="w-6 h-6 rounded-lg bg-emerald-500/20 text-emerald-300 text-xs font-black flex items-center justify-center border border-emerald-500/30">${idx + 1}</span>
                            <span class="text-xs font-black uppercase tracking-wider text-slate-200">${escapeHtml(slide.badge || 'Slide')}</span>
                        </button>
                        <div class="flex items-center gap-2 flex-wrap">
                            <select data-field="effect" class="px-2 py-1 rounded-lg bg-slate-950 border border-white/10 text-[11px] text-amber-300 font-bold">
                                <option value="" ${!slide.effect ? 'selected' : ''}>Effect: Auto</option>
                                <option value="zoom-in" ${slide.effect === 'zoom-in' ? 'selected' : ''}>Zoom In</option>
                                <option value="zoom-out" ${slide.effect === 'zoom-out' ? 'selected' : ''}>Zoom Out</option>
                                <option value="pan-left" ${slide.effect === 'pan-left' ? 'selected' : ''}>Pan Left</option>
                                <option value="pan-right" ${slide.effect === 'pan-right' ? 'selected' : ''}>Pan Right</option>
                                <option value="pulse" ${slide.effect === 'pulse' ? 'selected' : ''}>Pulse</option>
                                <option value="drift" ${slide.effect === 'drift' ? 'selected' : ''}>Drift</option>
                            </select>
                            <label class="text-[11px] text-slate-400 font-bold flex items-center gap-1">
                                Sec:
                                <input type="number" step="0.5" min="2" max="120" data-field="duration" value="${escapeHtml(slide.duration)}" class="w-14 px-2 py-1 rounded-lg bg-slate-950 border border-white/10 text-xs text-white font-bold">
                            </label>
                            ${state.slides.length > 2 ? `<button type="button" data-action="remove-slide" class="px-2 py-1 rounded-lg bg-rose-500/15 hover:bg-rose-500/30 text-rose-300 text-[11px] font-bold">Remove</button>` : ''}
                        </div>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-2.5">
                        <div>
                            <label class="block text-[10px] font-bold uppercase tracking-wider text-slate-400 mb-1">Top Badge</label>
                            <input type="text" data-field="badge" value="${escapeHtml(slide.badge)}" class="w-full px-3 py-1.5 rounded-xl bg-slate-950 border border-white/10 text-xs font-bold text-white">
                        </div>
                        <div>
                            <div class="flex items-center justify-between gap-2 mb-1">
                                <label class="block text-[10px] font-bold uppercase tracking-wider text-slate-400">Background Image URL or Upload</label>
                                <span data-role="slide-bg-loading" class="${slide._bgLoading || slide._imgLoading ? '' : 'hidden '}text-[10px] font-bold text-indigo-300 animate-pulse">${slide._bgLoading ? '⏳ Generating BG...' : '⏳ Loading image...'}</span>
                            </div>
                            <div class="flex items-center gap-1.5">
                                <input type="text" data-field="image" value="${escapeHtml(slide.image)}" class="w-full px-2.5 py-1.5 rounded-xl bg-slate-950 border border-white/10 text-xs text-slate-300">
                                <label class="shrink-0 px-2.5 py-1.5 rounded-xl bg-slate-800 hover:bg-slate-700 text-xs font-bold text-white cursor-pointer border border-white/10">
                                    Upload
                                    <input type="file" accept="image/*" data-action="upload-slide-image" class="hidden">
                                </label>
                            </div>
                        </div>
                    </div>

                    <div>
                        <label class="block text-[10px] font-bold uppercase tracking-wider text-slate-400 mb-1">Bold Screen Headline</label>
                        <input type="text" data-field="headline" value="${escapeHtml(slide.headline)}" class="w-full px-3 py-1.5 rounded-xl bg-slate-950 border border-white/10 text-xs font-bold text-white">
                    </div>

                    <div>
                        <label class="block text-[10px] font-bold uppercase tracking-wider text-slate-400 mb-1">Supporting Subtext</label>
                        <input type="text" data-field="subtext" value="${escapeHtml(slide.subtext)}" class="w-full px-3 py-1.5 rounded-xl bg-slate-950 border border-white/10 text-xs text-slate-200">
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-2.5">
                        <div>
                            <label class="block text-[10px] font-bold uppercase tracking-wider text-slate-400 mb-1">Hindi Voiceover (Devanagari)</label>
                            <textarea rows="2" data-field="hindi_vo" class="w-full px-3 py-1.5 rounded-xl bg-slate-950 border border-white/10 text-xs text-slate-200">${escapeHtml(slide.hindi_vo ?? slide.narration_hi ?? '')}</textarea>
                        </div>
                        <div>
                            <label class="block text-[10px] font-bold uppercase tracking-wider text-slate-400 mb-1">English Voiceover</label>
                            <textarea rows="2" data-field="english_vo" class="w-full px-3 py-1.5 rounded-xl bg-slate-950 border border-white/10 text-xs text-slate-200">${escapeHtml(slide.english_vo ?? slide.narration_en ?? '')}</textarea>
                        </div>
                    </div>

                    <div class="flex flex-wrap items-center gap-1.5 pt-1">
                        <span class="text-[10px] font-bold text-slate-500 uppercase mr-1">Quick Pics:</span>
                        ${curatedOptions}
                        <button type="button" data-action="cycle-bg" ${slide._bgLoading ? 'disabled' : ''} class="px-2 py-1 rounded-lg bg-indigo-500/20 hover:bg-indigo-500/35 text-[10px] font-bold text-indigo-300 border border-indigo-500/30 transition cursor-pointer ${slide._bgLoading ? 'opacity-60' : ''}">${slide._bgLoading ? '⏳ Generating...' : '🔄 Next BG'}</button>
                    </div>
                </div>`;
            })
            .join('');
    }

    // Delegate Slide Card Inputs & Buttons
    slidesListEl?.addEventListener('input', (e) => {
        const card = e.target.closest('[data-slide-idx]');
        if (!card) return;
        const idx = Number(card.getAttribute('data-slide-idx'));
        const field = e.target.getAttribute('data-field');
        if (!field || !state.slides[idx]) return;

        state.selectedSlideIndex = idx;
        const val = field === 'duration' ? (Number(e.target.value) || 5.0) : e.target.value;
        state.slides[idx][field] = val;

        const currentVoice = voiceSelect?.value || state.voice || 'hi-IN-MadhurNeural';
        const isHindiVoice = String(currentVoice).startsWith('hi-');
        if (field === 'hindi_vo') {
            state.slides[idx].narration_hi = val;
            if (isHindiVoice) {
                state.slides[idx].narration = val;
            }
        } else if (field === 'english_vo') {
            state.slides[idx].narration_en = val;
            if (!isHindiVoice) {
                state.slides[idx].narration = val;
            }
        } else if (field === 'narration') {
            if (isHindiVoice) {
                state.slides[idx].hindi_vo = val;
                state.slides[idx].narration_hi = val;
            } else {
                state.slides[idx].english_vo = val;
                state.slides[idx].narration_en = val;
            }
        }

        if (field === 'image') {
            state.slides[idx]._bgReqId = (state.slides[idx]._bgReqId || 0) + 1;
            state.slides[idx]._bgLoading = false;
            state.slides[idx]._imgLoading = false;
            if (state.slides[idx]._imgTimer) {
                clearTimeout(state.slides[idx]._imgTimer);
                state.slides[idx]._imgTimer = null;
            }
            syncSlideBgDom(idx);
            updatePreviewBgLoader();
        }
        invalidateExportedVideo();

        const timeline = getTimeline();
        const seg = timeline.segments[idx];
        if (seg && !state.playing && !state.recording) {
            state.playhead = seg.start + 0.5;
            renderAt(state.playhead);
        }
    });

    slidesListEl?.addEventListener('change', (e) => {
        if (e.target.getAttribute('data-action') !== 'upload-slide-image') return;
        const file = e.target.files?.[0];
        if (!file) return;
        const card = e.target.closest('[data-slide-idx]');
        const idx = Number(card?.getAttribute('data-slide-idx'));
        if (!state.slides[idx]) return;

        const blobUrl = URL.createObjectURL(file);
        state.objectUrls.push(blobUrl);
        state.slides[idx]._bgReqId = (state.slides[idx]._bgReqId || 0) + 1;
        state.slides[idx]._bgLoading = false;
        state.slides[idx]._imgLoading = false;
        if (state.slides[idx]._imgTimer) {
            clearTimeout(state.slides[idx]._imgTimer);
            state.slides[idx]._imgTimer = null;
        }
        state.slides[idx].image = blobUrl;
        state.selectedSlideIndex = idx;
        renderSlidesEditor();
        const timeline = getTimeline();
        state.playhead = (timeline.segments[idx]?.start || 0) + 0.4;
        renderAt(state.playhead);
    });

    slidesListEl?.addEventListener('click', (e) => {
        const actionEl = e.target.closest('[data-action]');
        if (!actionEl) return;
        const card = actionEl.closest('[data-slide-idx]');
        const idx = Number(card?.getAttribute('data-slide-idx'));
        if (!state.slides[idx]) return;

        const action = actionEl.getAttribute('data-action');
        if (action === 'focus-slide') {
            state.selectedSlideIndex = idx;
            const timeline = getTimeline();
            state.playhead = (timeline.segments[idx]?.start || 0) + 0.4;
            renderSlidesEditor();
            renderAt(state.playhead);
        } else if (action === 'remove-slide') {
            state.slides.splice(idx, 1);
            state.slideVoiceBuffers.splice(idx, 1);
            state.selectedSlideIndex = Math.max(0, Math.min(state.selectedSlideIndex, state.slides.length - 1));
            renderSlidesEditor();
            renderAt(0);
        } else if (action === 'pick-curated') {
            const url = actionEl.getAttribute('data-url') || '';
            if (url) {
                state.slides[idx]._bgReqId = (state.slides[idx]._bgReqId || 0) + 1;
                state.slides[idx]._bgLoading = false;
                state.slides[idx]._imgLoading = false;
                if (state.slides[idx]._imgTimer) {
                    clearTimeout(state.slides[idx]._imgTimer);
                    state.slides[idx]._imgTimer = null;
                }
                state.slides[idx].image = url;
            }
            state.selectedSlideIndex = idx;
            renderSlidesEditor();
            const timeline = getTimeline();
            state.playhead = (timeline.segments[idx]?.start || 0) + 0.4;
            renderAt(state.playhead);
        } else if (action === 'cycle-bg') {
            state.selectedSlideIndex = idx;
            const timeline = getTimeline();
            state.playhead = (timeline.segments[idx]?.start || 0) + 0.4;
            renderSlidesEditor();
            renderAt(state.playhead);
            generateSlideBackgrounds([idx]);
        }
    });

    async function browserTranslateToHindi(text) {
        const clean = String(text || '').replace(/\s+/g, ' ').trim();
        if (!clean) return '';
        try {
            const url = `https://translate.googleapis.com/translate_a/single?client=gtx&sl=auto&tl=hi&dt=t&q=${encodeURIComponent(clean)}`;
            const resp = await fetch(url);
            if (!resp.ok) return '';
            const arr = await resp.json();
            if (Array.isArray(arr) && Array.isArray(arr[0])) {
                const out = arr[0].map((part) => (part && part[0] ? part[0] : '')).join('').trim();
                if (/[\u0900-\u097F]/.test(out)) return out;
            }
        } catch (_) {
            // Browser blocked or offline
        }
        return '';
    }

    async function callTranslateEndpoint(target) {
        const resp = await fetch(translateEndpoint, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'Accept': 'application/json',
                'X-CSRF-TOKEN': csrfToken,
            },
            body: JSON.stringify({
                target,
                slides: state.slides.map((s) => ({
                    text: s.narration || s.headline || '',
                    narration_en: s.narration_en || '',
                    narration_hi: s.narration_hi || '',
                    narration_hinglish: s.narration_hinglish || '',
                })),
            }),
        });
        const data = await resp.json().catch(() => ({}));
        return { ok: resp.ok, data };
    }

    async function syncScriptsToSelectedVoice(voice) {
        const wantsHinglish = String(voice || 'hi-IN-MadhurNeural').startsWith('hi-');
        const target = wantsHinglish ? 'hinglish' : 'en';

        // Quick local switch if every slide genuinely has cached target text
        const allCachedLocally = state.slides.every((s) =>
            wantsHinglish
                ? Boolean(s.narration_hinglish && s.narration_hi && s.narration_hinglish !== s.narration_en)
                : Boolean(s.narration_en)
        );

        if (allCachedLocally) {
            state.slides.forEach((s) => {
                s.narration = wantsHinglish ? (s.narration_hi || s.narration_hinglish) : s.narration_en;
                if (wantsHinglish) s._hinglishBase = s.narration;
            });
            renderSlidesEditor();
            renderAt(state.playhead);
            updateVoiceBadge(wantsHinglish ? 'Hindi Script Ready (Hindi Voice)' : 'English Script Ready', false);
            return;
        }

        setStatus(
            wantsHinglish ? 'Converting Spoken Voiceover & Captions to Hinglish...' : 'Switching Spoken Voiceover & Captions to English...',
            'info'
        );

        try {
            let { ok, data } = await callTranslateEndpoint(target);
            if (ok && Array.isArray(data.slides)) {
                data.slides.forEach((res, idx) => {
                    if (!state.slides[idx]) return;
                    if (res.narration_hi !== undefined) state.slides[idx].narration_hi = res.narration_hi;
                    if (res.narration_hinglish !== undefined) state.slides[idx].narration_hinglish = res.narration_hinglish;
                    state.slides[idx].narration = wantsHinglish
                        ? (state.slides[idx].narration_hi || res.narration || state.slides[idx].narration)
                        : (res.narration_en || res.narration || state.slides[idx].narration);
                    if (wantsHinglish && state.slides[idx].narration) state.slides[idx]._hinglishBase = state.slides[idx].narration;
                    if (res.narration_en) state.slides[idx].narration_en = res.narration_en;
                });
            }

            // If Render server IP was rate-limited on some slides, translate via browser Google CORS -> PHP Hinglish
            if (wantsHinglish && state.slides.some((s) => !s.narration_hi)) {
                let filledAny = false;
                await Promise.all(
                    state.slides.map(async (s) => {
                        if (s.narration_hi) return;
                        const src = s.narration_en || s.narration || s.headline || '';
                        const hiText = await browserTranslateToHindi(src);
                        if (hiText) {
                            s.narration_hi = hiText;
                            if (!s.narration_en) s.narration_en = src;
                            filledAny = true;
                        }
                    })
                );

                if (filledAny) {
                    const second = await callTranslateEndpoint('hinglish');
                    if (second.ok && Array.isArray(second.data.slides)) {
                        second.data.slides.forEach((res, idx) => {
                            if (!state.slides[idx]) return;
                            state.slides[idx].narration = res.narration || state.slides[idx].narration;
                            if (res.narration_hinglish) {
                                state.slides[idx].narration_hinglish = res.narration_hinglish;
                                state.slides[idx]._hinglishBase = res.narration_hinglish;
                            }
                            if (res.narration_hi) state.slides[idx].narration_hi = res.narration_hi;
                        });
                    }
                }
            }

            renderSlidesEditor();
            renderAt(state.playhead);

            const allHinglishReady = state.slides.every((s) => Boolean(s.narration_hi && s.narration_hinglish));
            if (wantsHinglish) {
                if (allHinglishReady) {
                    updateVoiceBadge('Hinglish Script Ready (Hindi Voice)', false);
                    setStatus('Spoken Voiceover & Captions are ready in Hinglish!', 'success');
                } else {
                    updateVoiceBadge('Translation Partial', false);
                    setStatus('Some slides could not be auto-translated — you can use Generate AI Voiceover or edit manually.', 'warn');
                }
            } else {
                updateVoiceBadge('English Script Ready', false);
                setStatus('Spoken Voiceover & Captions switched to English.', 'success');
            }
        } catch (_) {
            // Keep existing slides gracefully if offline
        }
    }

    function shuffleBackgroundsOnly() {
        if (state.recording || !state.slides.length) return;

        const pool = [...new Set([
            ...curatedImages.map((c) => c.url),
            ...(Array.isArray(initialProject.slides) ? initialProject.slides.map((s) => s.image) : []),
        ].filter(Boolean))];

        if (!pool.length) return;

        state.bgShuffleStep += 1;
        const offset = state.bgShuffleStep % pool.length;
        const rotated = [...pool.slice(offset), ...pool.slice(0, offset)];

        let prevUrl = '';
        state.slides.forEach((slide, idx) => {
            const cur = String(slide.image || '').trim();
            const picked =
                rotated.find((u) => u !== cur && u !== prevUrl) ||
                rotated.find((u) => u !== cur) ||
                rotated[idx % rotated.length];
            slide.image = picked;
            prevUrl = picked;
        });

        const themeKeys = Object.keys(THEMES);
        if (themeKeys.length > 1) {
            const nextTheme = themeKeys[(themeKeys.indexOf(state.theme) + 1) % themeKeys.length];
            state.theme = nextTheme;
            if (themeSelect) themeSelect.value = nextTheme;
        }

        renderSlidesEditor();
        preloadSlideImages(1500);
        invalidateExportedVideo();
        renderAt(state.playhead);
        setStatus(`Backgrounds & visual theme (${THEMES[state.theme]?.name || state.theme}) updated!`, 'success');
    }

    function isPuterEngine() {
        return state.imageEngine === 'puter' || state.imageEngine === 'puter_flux';
    }

    function refreshPuterAuthButton() {
        if (!connectPuterBtn) return;
        const showPuter = isPuterEngine();
        connectPuterBtn.classList.toggle('hidden', !showPuter);
        if (!showPuter) return;

        const signedIn = Boolean(window.puter?.auth?.isSignedIn?.());
        if (signedIn) {
            connectPuterBtn.textContent = '✅ Connected';
            connectPuterBtn.className = 'px-2 py-0.5 rounded-lg bg-emerald-500/20 border border-emerald-500/40 text-[10px] font-bold text-emerald-300 transition cursor-pointer';
        } else {
            connectPuterBtn.textContent = '🔑 Connect';
            connectPuterBtn.className = 'px-2 py-0.5 rounded-lg bg-amber-500/15 hover:bg-amber-500/25 border border-amber-500/35 text-[10px] font-bold text-amber-300 transition cursor-pointer';
        }
    }

    async function ensurePuterSignedIn() {
        if (!window.puter || !window.puter.ai || typeof window.puter.ai.txt2img !== 'function') {
            throw new Error('Puter.js is not loaded.');
        }
        if (window.puter.auth && typeof window.puter.auth.isSignedIn === 'function' && !window.puter.auth.isSignedIn()) {
            setStatus('Complete Puter sign-in in the popup (or close popup to use Pollinations fallback)...', 'info');
            if (typeof window.puter.auth.signIn === 'function') {
                await Promise.race([
                    window.puter.auth.signIn(),
                    new Promise((_, reject) => setTimeout(() => reject(new Error('Puter sign-in timed out')), 25000)),
                ]);
            }
            refreshPuterAuthButton();
            if (!window.puter.auth.isSignedIn()) {
                throw new Error('Puter sign-in was not completed.');
            }
        }
    }

    async function generateBgViaPuter(slide, slideIdx, variationStep = 0) {
        await ensurePuterSignedIn();

        const prompt = buildSlideImagePrompt(slide, state.aspectRatio, variationStep > 0 ? (slideIdx + variationStep) : 0);
        const runTxt2Img = (opts) => {
            const timeoutPromise = new Promise((_, reject) =>
                setTimeout(() => reject(new Error('Puter AI generation timed out.')), 25000)
            );
            return Promise.race([
                opts ? window.puter.ai.txt2img(prompt, opts) : window.puter.ai.txt2img(prompt),
                timeoutPromise,
            ]);
        };

        let result;
        const chosenModel = state.imageEngine === 'puter_flux' ? 'black-forest-labs/flux-schnell' : 'gpt-image-1';
        try {
            result = await runTxt2Img({ model: chosenModel });
        } catch (firstErr) {
            const msg = String(firstErr?.message || firstErr?.error?.message || firstErr?.code || '');
            if (/cancel|abort|auth|login|quota|limit|denied|timeout/i.test(msg)) {
                throw new Error(msg || 'Puter AI cancelled or quota reached.');
            }
            // Retry with Puter default model if gpt-image-1 is unavailable
            try {
                result = await runTxt2Img(null);
            } catch (secondErr) {
                const msg2 = String(secondErr?.message || secondErr?.error?.message || secondErr?.code || msg || 'Puter AI failed');
                throw new Error(msg2);
            }
        }

        let rawSrc = '';
        if (typeof result === 'string') {
            rawSrc = result;
        } else if (result && typeof result.src === 'string') {
            rawSrc = result.src;
        } else if (result && typeof result.url === 'string') {
            rawSrc = result.url;
        }

        if (!rawSrc) {
            throw new Error('Puter AI returned an empty image.');
        }

        let finalSrc = rawSrc;
        // Convert remote URL from an already-loaded HTMLImageElement into data URL when CORS permits
        if (
            !rawSrc.startsWith('data:') &&
            !rawSrc.startsWith('blob:') &&
            result instanceof HTMLImageElement &&
            result.complete &&
            result.naturalWidth > 0
        ) {
            try {
                const offscreen = document.createElement('canvas');
                offscreen.width = result.naturalWidth;
                offscreen.height = result.naturalHeight;
                offscreen.getContext('2d').drawImage(result, 0, 0);
                finalSrc = offscreen.toDataURL('image/png');
            } catch (_) {
                // Keep rawSrc; resolveImageSrc() will proxy external URL cleanly
            }
        }

        // Prime cache immediately when we already have a decoded local data/blob image
        if (
            result instanceof HTMLImageElement &&
            result.complete &&
            result.naturalWidth > 0 &&
            (finalSrc.startsWith('data:') || finalSrc.startsWith('blob:'))
        ) {
            const cachedImg = finalSrc === rawSrc ? result : new Image();
            if (finalSrc !== rawSrc) {
                cachedImg.src = finalSrc;
            }
            state.imageCache.set(finalSrc, { img: cachedImg, loaded: true, error: false });
        }

        return { imageUrl: finalSrc, prompt };
    }

    async function generateSlideBackgrounds(slideIndices = null, options = {}) {
        if (state.recording || !state.slides.length) return false;

        const targetIndices = Array.isArray(slideIndices) && slideIndices.length
            ? slideIndices.filter((i) => Number.isInteger(i) && Boolean(state.slides[i]))
            : state.slides.map((_, i) => i);

        if (!targetIndices.length) return false;

        if (state.imageEngine === 'manual' && !options.forcePollinations) {
            const pool = [...new Set([
                ...curatedImages.map((c) => c.url),
                ...(Array.isArray(initialProject.slides) ? initialProject.slides.map((s) => s.image) : []),
            ].filter(Boolean))];
            if (pool.length) {
                state.bgShuffleStep += 1;
                targetIndices.forEach((slideIdx, pos) => {
                    const slide = state.slides[slideIdx];
                    if (!slide) return;
                    const cur = String(slide.image || '').trim();
                    const curIdx = pool.indexOf(cur);
                    const nextUrl = curIdx >= 0
                        ? pool[(curIdx + 1) % pool.length]
                        : pool[(slideIdx + state.bgShuffleStep + pos) % pool.length];
                    slide.image = nextUrl;
                    loadCanvasImage(nextUrl, slideIdx);
                    syncSlideBgDom(slideIdx);
                });
                invalidateExportedVideo();
                renderAt(state.playhead);
                setStatus(
                    targetIndices.length === 1
                        ? `Switched Slide ${targetIndices[0] + 1} to next stock background (Manual mode — 0 credits used).`
                        : `Updated ${targetIndices.length} slide backgrounds (Manual mode — 0 credits used).`,
                    'info'
                );
            }
            return true;
        }

        const usePuter = isPuterEngine() && !options.forcePollinations;

        const reqTokens = new Map();
        targetIndices.forEach((idx) => {
            const slide = state.slides[idx];
            const nextToken = (slide._bgReqId || 0) + 1;
            slide._bgReqId = nextToken;
            slide._bgLoading = true;
            slide._bgLoadingEngine = usePuter ? 'puter' : 'pollinations';
            slide._imgLoading = false;
            if (slide._imgTimer) {
                clearTimeout(slide._imgTimer);
                slide._imgTimer = null;
            }
            reqTokens.set(idx, nextToken);
            syncSlideBgDom(idx);
        });
        updatePreviewBgLoader();

        if (usePuter) {
            let puterSuccessCount = 0;
            let fallbackFromPos = -1;
            let lastPuterErr = '';

            for (let pos = 0; pos < targetIndices.length; pos++) {
                const slideIdx = targetIndices[pos];
                const slide = state.slides[slideIdx];
                if (!slide || slide._bgReqId !== reqTokens.get(slideIdx)) {
                    continue;
                }

                try {
                    const useVariation = options.preservePrompt ? 0 : ++state.bgShuffleStep;
                    const { imageUrl, prompt } = await generateBgViaPuter(slide, slideIdx, useVariation);
                    if (slide._bgReqId !== reqTokens.get(slideIdx)) {
                        continue;
                    }

                    slide._bgLoading = false;
                    slide._bgLoadingEngine = null;
                    slide.image = imageUrl;
                    slide._bgPrompt = prompt;
                    slide._usedPuter = true;

                    const resolved = resolveImageSrc(imageUrl);
                    const cached = resolved ? state.imageCache.get(resolved) : null;
                    if (!cached || (!cached.loaded && !cached.error)) {
                        slide._imgLoading = true;
                        slide._imgTimer = setTimeout(() => {
                            if (slide._imgLoading) {
                                slide._imgLoading = false;
                                syncSlideBgDom(slideIdx);
                                updatePreviewBgLoader();
                            }
                        }, 16000);
                    }
                    loadCanvasImage(imageUrl, slideIdx);
                    syncSlideBgDom(slideIdx);
                    renderAt(state.playhead);
                    puterSuccessCount++;
                } catch (err) {
                    lastPuterErr = err?.message || 'Puter AI unavailable';
                    fallbackFromPos = pos;
                    break;
                }
            }

            if (fallbackFromPos === -1) {
                if (puterSuccessCount > 0) {
                    invalidateExportedVideo();
                    renderAt(state.playhead);
                    setStatus(
                        targetIndices.length === 1
                            ? `Puter AI (OpenAI) generated ${state.aspectRatio} background for Slide ${targetIndices[0] + 1}!`
                            : `Puter AI (OpenAI) generated ${puterSuccessCount} ${state.aspectRatio} backgrounds!`,
                        'success'
                    );
                }
                updatePreviewBgLoader();
                return true;
            }

            // Graceful fallback to Pollinations.ai URL for single-slide or remaining slides
            const remainingIndices = targetIndices.slice(fallbackFromPos);
            if (remainingIndices.length === 1) {
                const slideIdx = remainingIndices[0];
                const slide = state.slides[slideIdx];
                if (slide && slide._bgReqId === reqTokens.get(slideIdx)) {
                    const usedSeeds = new Set(state.slides.map((s) => s._bgSeed).filter((n) => Number.isInteger(n) && n > 0));
                    const seed = generateUniqueSeed(usedSeeds);
                    const prompt = buildSlideImagePrompt(slide, state.aspectRatio, slideIdx + state.bgShuffleStep + 1);
                    const fallbackUrl = buildPollinationsFallbackUrl(prompt, state.aspectRatio, seed);

                    slide._bgLoading = false;
                    slide._bgLoadingEngine = null;
                    slide.image = fallbackUrl;
                    slide._bgPrompt = prompt;
                    slide._bgSeed = seed;
                    slide._usedPuter = false;
                    slide._imgLoading = true;
                    slide._imgTimer = setTimeout(() => {
                        if (slide._imgLoading) {
                            slide._imgLoading = false;
                            syncSlideBgDom(slideIdx);
                            updatePreviewBgLoader();
                        }
                    }, 16000);
                    loadCanvasImage(fallbackUrl, slideIdx);
                    syncSlideBgDom(slideIdx);
                    invalidateExportedVideo();
                    renderAt(state.playhead);
                    setStatus(`Puter AI skipped (${lastPuterErr}) — fell back to Pollinations.ai for Slide ${slideIdx + 1}.`, 'warn');
                }
                updatePreviewBgLoader();
                return true;
            }

            // Batch fallback for remaining slides via backend Pollinations endpoint
            return generateSlideBackgrounds(remainingIndices, { forcePollinations: true });
        }

        const excludeSeeds = state.slides.map((s) => s._bgSeed).filter((n) => Number.isInteger(n) && n > 0);
        const excludeMoods = state.slides.map((s) => s._bgMood).filter(Boolean);
        const excludeAngles = state.slides.map((s) => s._bgAngle).filter(Boolean);

        const payloadSlides = targetIndices.map((idx) => {
            const s = state.slides[idx];
            return {
                headline: String(s.headline || '').trim(),
                subtext: String(s.subtext || '').trim(),
                voiceover: String(s.narration || s.narration_en || '').trim(),
            };
        });

        try {
            const resp = await fetch(generateBgsEndpoint, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': csrfToken,
                },
                body: JSON.stringify({
                    slides: payloadSlides,
                    exclude_seeds: excludeSeeds,
                    exclude_moods: excludeMoods,
                    exclude_angles: excludeAngles,
                    aspect_ratio: state.aspectRatio,
                }),
            });

            const data = await resp.json().catch(() => ({}));
            if (!resp.ok || !Array.isArray(data.slides)) {
                throw new Error(data.message || 'Could not generate slide backgrounds.');
            }

            let updatedCount = 0;
            targetIndices.forEach((slideIdx, pos) => {
                const slide = state.slides[slideIdx];
                const gen = data.slides[pos];
                if (!slide || slide._bgReqId !== reqTokens.get(slideIdx)) {
                    return;
                }

                slide._bgLoading = false;
                if (gen && gen.image_url) {
                    slide.image = gen.image_url;
                    slide._bgPrompt = gen.prompt || '';
                    slide._bgSeed = Number(gen.seed) || null;
                    slide._bgMood = gen.mood || '';
                    slide._bgAngle = gen.angle || '';
                    slide._usedGemini = Boolean(gen.used_gemini);

                    const resolved = resolveImageSrc(gen.image_url);
                    const cached = resolved ? state.imageCache.get(resolved) : null;
                    if (!cached || (!cached.loaded && !cached.error)) {
                        slide._imgLoading = true;
                        slide._imgTimer = setTimeout(() => {
                            if (slide._imgLoading) {
                                slide._imgLoading = false;
                                syncSlideBgDom(slideIdx);
                                updatePreviewBgLoader();
                            }
                        }, 16000);
                    }
                    loadCanvasImage(gen.image_url, slideIdx);
                    updatedCount++;
                }
                syncSlideBgDom(slideIdx);
            });

            if (updatedCount > 0) {
                invalidateExportedVideo();
                renderAt(state.playhead);
                const modeLabel = data.used_gemini ? 'Gemini AI' : 'Smart Keyword AI';
                if (targetIndices.length === 1) {
                    setStatus(`Fresh unique ${state.aspectRatio} background ready for Slide ${targetIndices[0] + 1} (${modeLabel}).`, 'success');
                } else {
                    setStatus(`Generated ${updatedCount} unique ${state.aspectRatio} slide backgrounds (${modeLabel}).`, 'success');
                }
            }
            updatePreviewBgLoader();
            return true;
        } catch (err) {
            targetIndices.forEach((slideIdx) => {
                const slide = state.slides[slideIdx];
                if (slide && slide._bgReqId === reqTokens.get(slideIdx)) {
                    slide._bgLoading = false;
                    slide._bgLoadingEngine = null;
                    syncSlideBgDom(slideIdx);
                }
            });
            updatePreviewBgLoader();
            setStatus(err.message || `Could not generate new ${state.aspectRatio} slide backgrounds.`, 'warn');
            return false;
        }
    }

    async function loadGeneratedScriptAndBackgrounds(targetVariant, isRefresh = false) {
        if (state.recording) return;
        if (state.playing) {
            state.playing = false;
            stopAudioPlayback();
            if (previewBtn) previewBtn.textContent = '▶ Play Preview';
        }

        const origLabel = refreshReelBtn ? refreshReelBtn.textContent : '🔄 Refresh Script & BG';
        if (isRefresh && refreshReelBtn) {
            refreshReelBtn.disabled = true;
            refreshReelBtn.textContent = '⏳ Refreshing...';
        }
        setStatus(
            isRefresh
                ? 'Generating a new punchy script and background photos...'
                : 'Loading high-retention script and background photos for article...',
            'info'
        );

        const currentVoice = voiceSelect?.value || state.voice || 'hi-IN-MadhurNeural';

        try {
            const resp = await fetch(generateScriptEndpoint || refreshEndpoint, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': csrfToken,
                },
                body: JSON.stringify({
                    article_id: state.articleId,
                    variant: targetVariant,
                    voice: currentVoice,
                    exclude_images: state.slides.map((s) => s.image || ''),
                }),
            });

            const data = await resp.json().catch(() => ({}));
            const nextProj = data.project || {};
            const nextSlides = Array.isArray(data.slides) && data.slides.length
                ? data.slides
                : (Array.isArray(nextProj.slides) ? nextProj.slides : []);

            if (!resp.ok || !nextSlides.length) {
                throw new Error(data.message || 'Could not generate Reel script.');
            }

            state.variant = Number(data.variant ?? nextProj.variant ?? targetVariant);
            state.title = nextProj.title || state.title;
            state.theme = nextProj.theme || state.theme;
            if (themeSelect) themeSelect.value = state.theme;

            if (captionTextarea && nextProj.social_caption) {
                captionTextarea.value = nextProj.social_caption;
            }

            state.slides = nextSlides.map((s) => normalizeSlideState(s, currentVoice));

            // Drop old voiceover buffers so preview/export matches the new script cleanly
            state.slideVoiceBuffers = [];
            state.masterVoiceBuffer = null;
            if (state.autoVoice) {
                state.voiceMode = 'ai';
            }
            if (isRefresh) {
                state.selectedSlideIndex = 0;
                state.playhead = 0.4;
            }

            renderSlidesEditor();
            invalidateExportedVideo();
            renderAt(state.playhead);

            const wantsHindi = String(currentVoice).startsWith('hi-');
            const scriptMode = data.used_gemini ? 'Gemini AI' : 'Smart Script AI';
            updateVoiceBadge(
                wantsHindi ? `Hindi Script Ready (${scriptMode})` : `English Script Ready (${scriptMode})`,
                false
            );

            await generateSlideBackgrounds(null, { forcePollinations: !isRefresh });
        } catch (err) {
            setStatus(err.message || 'Refresh failed — please try again.', 'error');
        } finally {
            if (isRefresh && refreshReelBtn) {
                refreshReelBtn.disabled = false;
                refreshReelBtn.textContent = origLabel;
            }
        }
    }

    async function refreshScriptAndBackgrounds() {
        return loadGeneratedScriptAndBackgrounds(state.variant + 1, true);
    }

    refreshReelBtn?.addEventListener('click', refreshScriptAndBackgrounds);
    shuffleBgBtn?.addEventListener('click', shuffleBackgroundsOnly);

    addSlideBtn?.addEventListener('click', () => {
        const fallbackImg = curatedImages[state.slides.length % Math.max(1, curatedImages.length)]?.url || '';
        const isHindi = (voiceSelect?.value || state.voice || 'hi-IN-MadhurNeural').startsWith('hi-');
        const enLine = 'Here is another key highlight from today\'s cricket action.';
        const hiLine = 'आज के क्रिकेट मुकाबले की एक और बड़ी खास बात जानिए।';
        const hinglishLine = 'Aaj ke cricket match ki ek aur badi highlight janiye.';
        state.slides.push({
            badge: `SLIDE ${state.slides.length + 1}`,
            headline: 'Add Key Cricket Moment Headline',
            subtext: 'Short match insight or batting/bowling stat line.',
            hindi_vo: hiLine,
            english_vo: enLine,
            narration: isHindi ? hiLine : enLine,
            narration_hinglish: hinglishLine,
            narration_hi: hiLine,
            narration_en: enLine,
            _hinglishBase: hinglishLine,
            image: fallbackImg,
            duration: 5.0,
        });
        state.selectedSlideIndex = state.slides.length - 1;
        renderSlidesEditor();
        const timeline = getTimeline();
        state.playhead = (timeline.segments[state.selectedSlideIndex]?.start || 0) + 0.4;
        renderAt(state.playhead);
    });

    voiceSelect?.addEventListener('change', async () => {
        const nextVoice = voiceSelect.value || 'hi-IN-MadhurNeural';
        state.voice = nextVoice;
        state.voiceMode = 'ai';
        state.slideVoiceBuffers = [];
        invalidateExportedVideo();

        const wantsHindi = String(nextVoice).startsWith('hi-');
        const allHavePair = state.slides.every((s) =>
            wantsHindi ? Boolean(s.hindi_vo || s.narration_hi) : Boolean(s.english_vo || s.narration_en)
        );
        if (allHavePair) {
            state.slides.forEach((s) => {
                s.narration = wantsHindi
                    ? (s.hindi_vo || s.narration_hi || s.narration)
                    : (s.english_vo || s.narration_en || s.narration);
            });
            renderSlidesEditor();
            renderAt(state.playhead);
            updateVoiceBadge(wantsHindi ? 'Hindi Script Ready' : 'English Script Ready', false);
            return;
        }
        await syncScriptsToSelectedVoice(nextVoice);
    });

    themeSelect?.addEventListener('change', () => {
        state.theme = themeSelect.value;
        invalidateExportedVideo();
        renderAt(state.playhead);
    });

    animationSelect?.addEventListener('change', () => {
        state.animationStyle = animationSelect.value === '3d' ? '3d' : '2d';
        invalidateExportedVideo();
        renderAt(state.playhead);
    });

    aspectSelect?.addEventListener('change', () => {
        applyAspectRatio(aspectSelect.value, true);
        setStatus(
            state.aspectRatio === '16:9'
                ? 'Switched to 16:9 YouTube Landscape (1280×720)!'
                : 'Switched to 9:16 Vertical Reels / Shorts (720×1280)!',
            'success'
        );
    });

    imageEngineSelect?.addEventListener('change', () => {
        const val = imageEngineSelect.value;
        state.imageEngine = ['manual', 'pollinations', 'puter_flux', 'puter'].includes(val) ? val : 'manual';
        refreshPuterAuthButton();
        const labels = {
            manual: 'Image Engine set to Manual (Free stock / Quick Pics / Upload — 0 credits).',
            pollinations: 'Image Engine set to Pollinations (Fast Free).',
            puter_flux: 'Image Engine set to Puter AI (FLUX Schnell — Credit Saver).',
            puter: 'Image Engine set to Puter AI (OpenAI gpt-image-1).',
        };
        setStatus(labels[state.imageEngine], 'info');
    });

    connectPuterBtn?.addEventListener('click', async () => {
        if (!window.puter?.auth?.signIn) {
            setStatus('Puter.js is unavailable right now — switch Image Engine to Pollinations (Fast Free).', 'warn');
            return;
        }
        try {
            await window.puter.auth.signIn();
            refreshPuterAuthButton();
            if (window.puter.auth.isSignedIn()) {
                setStatus('Puter connected! Now Next BG & Import Script will generate via Puter AI.', 'success');
            }
        } catch (err) {
            refreshPuterAuthButton();
            setStatus(`Puter sign-in cancelled (${err?.message || 'closed'}). Pollinations fallback remains ready.`, 'warn');
        }
    });

    beatSelect?.addEventListener('change', () => {
        state.beatStyle = beatSelect.value;
    });

    musicVolInput?.addEventListener('input', () => {
        state.musicVolume = Number(musicVolInput.value) / 100;
    });

    captionsToggle?.addEventListener('change', () => {
        state.showCaptions = captionsToggle.checked;
        renderAt(state.playhead);
    });

    autoVoiceToggle?.addEventListener('change', () => {
        state.autoVoice = autoVoiceToggle.checked;
        if (state.autoVoice && state.voiceMode === 'off') {
            state.voiceMode = 'ai';
            updateVoiceBadge('AI Voice Auto-Ready', false);
        } else if (!state.autoVoice) {
            state.voiceMode = 'off';
            updateVoiceBadge('Voice Muted', false);
        }
    });

    convertMp4Toggle?.addEventListener('change', () => {
        state.convertMp4 = convertMp4Toggle.checked;
    });

    progressRange?.addEventListener('input', () => {
        if (state.playing) {
            state.playing = false;
            stopAudioPlayback();
            if (previewBtn) previewBtn.textContent = '▶ Play Preview';
        }
        state.playhead = Number(progressRange.value) || 0;
        renderAt(state.playhead);
    });

    generateTtsBtn?.addEventListener('click', () => {
        invalidateExportedVideo();
        return generateAllSlidesTts(true);
    });
    recordMicBtn?.addEventListener('click', () => {
        invalidateExportedVideo();
        return toggleMicRecording();
    });
    previewBtn?.addEventListener('click', togglePreviewPlayback);
    exportBtn?.addEventListener('click', exportReelVideo);
    publishSocialBtn?.addEventListener('click', publishToSocialPlatforms);

    clearVoiceBtn?.addEventListener('click', () => {
        state.slideVoiceBuffers = [];
        state.masterVoiceBuffer = null;
        state.voiceMode = 'off';
        state.autoVoice = false;
        if (autoVoiceToggle) autoVoiceToggle.checked = false;
        updateVoiceBadge('Voice Muted', false);
        setStatus('Voiceover muted. Background beat / silent captions active.', 'info');
    });

    uploadVoiceInput?.addEventListener('change', async () => {
        const file = uploadVoiceInput.files?.[0];
        if (!file) return;
        try {
            const arr = await file.arrayBuffer();
            const audioCtx = await ensureAudioContext();
            state.masterVoiceBuffer = await audioCtx.decodeAudioData(arr);
            state.slideVoiceBuffers = [];
            state.voiceMode = 'upload';
            updateVoiceBadge(`Uploaded (${state.masterVoiceBuffer.duration.toFixed(1)}s)`, true);
            setStatus(`Loaded custom voice file "${file.name}".`, 'success');
        } catch (_) {
            setStatus('Could not decode uploaded audio file. Please try MP3 or WAV.', 'error');
        }
    });

    uploadMusicInput?.addEventListener('change', async () => {
        const file = uploadMusicInput.files?.[0];
        if (!file) return;
        try {
            const arr = await file.arrayBuffer();
            const audioCtx = await ensureAudioContext();
            state.customMusicBuffer = await audioCtx.decodeAudioData(arr);
            setStatus(`Custom music track "${file.name}" loaded!`, 'success');
        } catch (_) {
            setStatus('Could not decode background music file.', 'error');
        }
    });

    loadArticleBtn?.addEventListener('click', () => {
        const artId = articlePicker?.value;
        if (!artId) return;
        window.location.href = `${studioBaseUrl}?article_id=${encodeURIComponent(artId)}`;
    });

    let toastTimer = null;
    function showToast(msg) {
        if (!toastEl) return;
        toastEl.textContent = msg;
        toastEl.classList.remove('hidden');
        if (toastTimer) clearTimeout(toastTimer);
        toastTimer = setTimeout(() => {
            toastEl.classList.add('hidden');
        }, 4000);
    }

    function openImportModal() {
        if (!importModal) return;
        if (importErrorBox) {
            importErrorBox.textContent = '';
            importErrorBox.classList.add('hidden');
        }
        importModal.classList.remove('hidden');
        setTimeout(() => importTextarea?.focus(), 30);
    }

    function closeImportModal() {
        importModal?.classList.add('hidden');
    }

    function applyImportedScript() {
        const raw = String(importTextarea?.value || '').trim();
        if (!raw) {
            if (importErrorBox) {
                importErrorBox.textContent = 'Please paste a script containing at least one Slide block (e.g. "Slide 1").';
                importErrorBox.classList.remove('hidden');
            }
            return;
        }

        const mode = document.querySelector('input[name="import_script_mode"]:checked')?.value === 'append'
            ? 'append'
            : 'replace';
        const autoGenerateBg = importAutoBgCheckbox ? importAutoBgCheckbox.checked : true;
        const currentVoice = voiceSelect?.value || state.voice || 'hi-IN-MadhurNeural';
        const existingSeeds = state.slides.map((s) => s._bgSeed).filter((n) => Number.isInteger(n) && n > 0);
        const fallbackPool = curatedImages.map((c) => c.url).filter(Boolean);

        const parsedSlides = parseImportedScript(raw, {
            autoGenerateBg,
            existingSeeds: mode === 'append' ? existingSeeds : [],
            fallbackImages: fallbackPool,
            voice: currentVoice,
            aspectRatio: state.aspectRatio,
        });

        if (!parsedSlides.length) {
            if (importErrorBox) {
                importErrorBox.textContent = 'No slide blocks detected. Start each slide with a heading like "Slide 1" or "### Slide 1 (Hook) — Sec: 5.5".';
                importErrorBox.classList.remove('hidden');
            }
            return;
        }

        if (state.playing) {
            state.playing = false;
            stopAudioPlayback();
            if (previewBtn) previewBtn.textContent = '▶ Play Preview';
        }

        const startIndex = mode === 'append' ? state.slides.length : 0;
        const normalized = parsedSlides.map((s) => normalizeSlideState(s, currentVoice));

        if (mode === 'append') {
            state.slides = [...state.slides, ...normalized];
        } else {
            state.slides = normalized;
            state.slideVoiceBuffers = [];
            state.masterVoiceBuffer = null;
        }

        state.selectedSlideIndex = startIndex;
        invalidateExportedVideo();
        renderSlidesEditor();

        const timeline = getTimeline();
        state.playhead = (timeline.segments[startIndex]?.start || 0) + 0.4;

        // Track loading state & preload Pollinations / fallback BG URLs
        normalized.forEach((_, offset) => {
            const slideIdx = startIndex + offset;
            const slide = state.slides[slideIdx];
            if (!slide || !slide.image) return;
            const resolved = resolveImageSrc(slide.image);
            const cached = resolved ? state.imageCache.get(resolved) : null;
            if (!cached || (!cached.loaded && !cached.error)) {
                slide._imgLoading = true;
                slide._imgTimer = setTimeout(() => {
                    if (slide._imgLoading) {
                        slide._imgLoading = false;
                        syncSlideBgDom(slideIdx);
                        updatePreviewBgLoader();
                    }
                }, 16000);
            }
            syncSlideBgDom(slideIdx);
            loadCanvasImage(slide.image, slideIdx);
        });

        renderAt(state.playhead);
        updatePreviewBgLoader();
        closeImportModal();

        const wantsHindi = String(currentVoice).startsWith('hi-');
        updateVoiceBadge(wantsHindi ? 'Imported Hindi Script Ready' : 'Imported English Script Ready', false);

        const countLabel = `Imported ${normalized.length} slide${normalized.length === 1 ? '' : 's'} successfully!`;
        setStatus(countLabel, 'success');
        showToast(`✅ ${countLabel}`);

        if (autoGenerateBg && isPuterEngine()) {
            const importedIndices = normalized.map((_, offset) => startIndex + offset);
            generateSlideBackgrounds(importedIndices, { preservePrompt: true });
        }
    }

    importScriptBtn?.addEventListener('click', openImportModal);
    closeImportModalBtn?.addEventListener('click', closeImportModal);
    cancelImportModalBtn?.addEventListener('click', closeImportModal);
    applyImportModalBtn?.addEventListener('click', applyImportedScript);
    importModal?.addEventListener('click', (e) => {
        if (e.target === importModal) closeImportModal();
    });
    document.addEventListener('keydown', (e) => {
        if (e.key === 'Escape' && importModal && !importModal.classList.contains('hidden')) {
            closeImportModal();
        }
    });

    copyCaptionBtn?.addEventListener('click', async () => {
        if (!captionTextarea) return;
        try {
            await navigator.clipboard.writeText(captionTextarea.value);
            copyCaptionBtn.textContent = '✅ Copied!';
            setTimeout(() => {
                copyCaptionBtn.textContent = '📋 Copy Caption & Tags';
            }, 2000);
        } catch (_) {
            captionTextarea.select();
        }
    });

    // Initial render
    refreshPuterAuthButton();
    renderSlidesEditor();
    renderAt(0.4);

    if (state.articleId && state.slides.length > 0) {
        loadGeneratedScriptAndBackgrounds(state.variant, false);
    } else if (state.slides.length > 0) {
        generateSlideBackgrounds(null, { forcePollinations: true });
    }

    if (!state.articleId && String(state.voice || '').startsWith('hi-') && state.slides.some((s) => !s.narration_hi)) {
        syncScriptsToSelectedVoice(state.voice);
    }
}
