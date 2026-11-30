/**
 * CricApp 2D Cartoon Scene & Character Engine
 * Auto-detects scene type, player jersey, and stat callouts from slide scripts
 * and renders animated 2D cartoon cricket scenes for both 9:16 Shorts and 16:9 Long Videos.
 */

export const CARTOON_SCENES = [
    { id: 'auto', label: '✨ Auto (From Script)' },
    { id: 'pacer_runup', label: '⚡ Fast Bowler / Run-Up' },
    { id: 'batter_shot', label: '🏏 Batter Shot / Sixer' },
    { id: 'auction_gavel', label: '🔨 IPL Auction / Rules' },
    { id: 'comeback_tunnel', label: '🔥 Struggle / Comeback' },
    { id: 'stats_diagram', label: '📊 Stats & Biomechanics' },
    { id: 'trophy_celebration', label: '🏆 Celebration / Share CTA' },
];

export const CARTOON_CHARACTERS = [
    { id: 'auto', label: '✨ Auto (From Script)' },
    { id: 'india_blue', label: '🇮🇳 India Blue Jersey' },
    { id: 'test_white', label: '🤍 Test Whites' },
    { id: 'ipl_gold', label: '💜 IPL Purple & Gold' },
    { id: 'coach_analyst', label: '📋 Coach / Analyst' },
];

const CHARACTER_PRESETS = {
    india_blue: {
        jersey: '#1d4ed8',
        jerseyDark: '#1e3a8a',
        accent: '#fb923c',
        pants: '#1e40af',
        skin: '#d99b6c',
        hair: '#0f172a',
        capColor: '#1e3a8a',
        isCoach: false,
    },
    test_white: {
        jersey: '#f8fafc',
        jerseyDark: '#cbd5e1',
        accent: '#1e3a8a',
        pants: '#f1f5f9',
        skin: '#d99b6c',
        hair: '#0f172a',
        capColor: '#0f172a',
        isCoach: false,
    },
    ipl_gold: {
        jersey: '#6d28d9',
        jerseyDark: '#4c1d95',
        accent: '#fbbf24',
        pants: '#3b0764',
        skin: '#d99b6c',
        hair: '#0f172a',
        capColor: '#f59e0b',
        isCoach: false,
    },
    coach_analyst: {
        jersey: '#0f172a',
        jerseyDark: '#020617',
        accent: '#38bdf8',
        pants: '#1e293b',
        skin: '#d99b6c',
        hair: '#1e293b',
        capColor: '#334155',
        isCoach: true,
    },
};

function clamp(v, min, max) {
    return Math.min(max, Math.max(min, v));
}

function roundRectPath(ctx, x, y, w, h, r) {
    const rad = Math.min(r, w / 2, h / 2);
    ctx.beginPath();
    ctx.moveTo(x + rad, y);
    ctx.arcTo(x + w, y, x + w, y + h, rad);
    ctx.arcTo(x + w, y + h, x, y + h, rad);
    ctx.arcTo(x, y + h, x, y, rad);
    ctx.arcTo(x, y, x + w, y, rad);
    ctx.closePath();
}

/**
 * Extract a punchy short stat badge from slide text (e.g. "145+ km/h", "₹297.95 Cr", "14-15 steps").
 */
export function extractStatCallout(text) {
    const src = String(text || '');
    const patterns = [
        /\b\d{2,3}(?:\+|–|-)?\d*\s*km\/h\b/i,
        /₹\s*\d+(?:\.\d+)?\s*(?:crore|cr|lakh)/i,
        /\b\d+(?:–|-| to )?\d+\s*(?:steps|meters|yards|years|slots|overs|wickets|runs)\b/i,
        /\b\d+(?:\.\d+)?s\b/i,
    ];
    for (const re of patterns) {
        const m = src.match(re);
        if (m) return m[0].toUpperCase();
    }
    return '';
}

/**
 * Auto-detect scene, character preset, and jersey number from slide text.
 */
export function detectSlideVisuals(slide, index = 0, totalSlides = 5) {
    const combined = [
        slide?.badge || '',
        slide?.headline || '',
        slide?.subtext || '',
        slide?.spoken || '',
    ]
        .join(' ')
        .toLowerCase();

    const isLast = index === totalSlides - 1;

    // 1. Detect Character + Jersey Number
    let autoChar = 'india_blue';
    let jerseyNumber = '07';
    let hasBeard = true;

    if (/\b(bumrah|jasprit)\b/.test(combined)) {
        autoChar = 'india_blue';
        jerseyNumber = '93';
    } else if (/\b(rohit|sharma)\b/.test(combined) && !/\bishant\b/.test(combined)) {
        autoChar = 'india_blue';
        jerseyNumber = '45';
    } else if (/\b(kohli|virat)\b/.test(combined)) {
        autoChar = 'india_blue';
        jerseyNumber = '18';
    } else if (/\b(siraj|test|wtc|kanpur|hagley|red-ball)\b/.test(combined)) {
        autoChar = 'test_white';
        jerseyNumber = '73';
    } else if (/\b(ipl|auction|ishant|rana|dhoni|uncapped|franchise|purse|goa)\b/.test(combined)) {
        autoChar = 'ipl_gold';
        jerseyNumber = '27';
    } else if (/\b(bcci|rule|policy|coach|biomechanics|clause|5-year)\b/.test(combined)) {
        autoChar = 'coach_analyst';
        jerseyNumber = '';
    }

    // 2. Detect Scene
    let autoScene = 'stats_diagram';
    if (isLast || /\b(follow|subscribe|share|visit|cricapp|trophy|champion|victory)\b/.test(combined)) {
        autoScene = 'trophy_celebration';
    } else if (/\b(auction|crore|bid|uncapped|sold|gavel|purse|slots|retain)\b/.test(combined)) {
        autoScene = 'auction_gavel';
    } else if (/\b(run-up|run up|pace|km\/h|hyperextension|yorker|seam|release|fast bowl|pacer|bumrah|siraj|starc|akhtar)\b/.test(combined)) {
        autoScene = 'pacer_runup';
    } else if (/\b(six|boundary|century|batting|batter|shot|strike|suryavanshi|kohli|rohit)\b/.test(combined)) {
        autoScene = 'batter_shot';
    } else if (/\b(drop|dropped|injury|comeback|struggle|pressure|ban|skipped)\b/.test(combined)) {
        autoScene = 'comeback_tunnel';
    } else if (/\b(meter|step|yard|year|stats|data|compare|vs|drill|rule)\b/.test(combined)) {
        autoScene = 'stats_diagram';
    } else {
        const cycle = ['pacer_runup', 'batter_shot', 'stats_diagram', 'comeback_tunnel'];
        autoScene = cycle[index % cycle.length];
    }

    const scene = slide?.scene && slide.scene !== 'auto' ? slide.scene : autoScene;
    const character = slide?.character && slide.character !== 'auto' ? slide.character : autoChar;
    const statCallout = extractStatCallout(combined);

    return {
        scene,
        character,
        jerseyNumber,
        hasBeard,
        statCallout,
    };
}

/**
 * Draw expressive 2D cartoon cricketer with blinking eyes, lip-sync mouth, and pose.
 */
function drawCartoonCricketer(ctx, cx, cy, scale, opts) {
    const {
        preset = CHARACTER_PRESETS.india_blue,
        jerseyNumber = '93',
        pose = 'idle',
        t = 0,
        isSpeaking = false,
        hasBeard = true,
        facing = 1,
        holdBat = false,
        holdBall = false,
    } = opts;

    ctx.save();
    ctx.translate(cx, cy);
    ctx.scale(scale * facing, scale);
    ctx.lineJoin = 'round';
    ctx.lineCap = 'round';

    const bob = pose === 'run' ? Math.abs(Math.sin(t * 11)) * -8 : Math.sin(t * 3.2) * 3;
    ctx.translate(0, bob);

    // Shadow on ground
    ctx.fillStyle = 'rgba(0,0,0,0.38)';
    ctx.beginPath();
    ctx.ellipse(0, 108 - bob, 44, 11, 0, 0, Math.PI * 2);
    ctx.fill();

    // Legs
    const legSwing = pose === 'run' ? Math.sin(t * 11) * 24 : pose === 'walk' ? Math.sin(t * 5) * 14 : 0;
    ctx.strokeStyle = '#0f172a';
    ctx.lineWidth = 4;

    // Back leg
    ctx.fillStyle = preset.pants;
    ctx.beginPath();
    ctx.roundRect(-22 - legSwing * 0.4, 34, 18, 64, 8);
    ctx.fill();
    ctx.stroke();

    // Front leg
    ctx.beginPath();
    ctx.roundRect(4 + legSwing * 0.4, 34, 18, 64, 8);
    ctx.fill();
    ctx.stroke();

    // Shoes
    ctx.fillStyle = '#ffffff';
    ctx.beginPath();
    ctx.roundRect(-25 - legSwing * 0.4, 92, 24, 13, 6);
    ctx.roundRect(2 + legSwing * 0.4, 92, 24, 13, 6);
    ctx.fill();
    ctx.stroke();

    // Torso / Jersey
    ctx.fillStyle = preset.jersey;
    ctx.beginPath();
    ctx.roundRect(-30, -34, 60, 74, 16);
    ctx.fill();
    ctx.stroke();

    // Jersey shoulder stripe
    ctx.fillStyle = preset.accent;
    ctx.beginPath();
    ctx.roundRect(-28, -32, 56, 12, 6);
    ctx.fill();

    // Jersey Number
    if (jerseyNumber && !preset.isCoach) {
        ctx.fillStyle = preset.jersey === '#f8fafc' ? '#1e3a8a' : '#ffffff';
        ctx.font = '900 24px Inter, system-ui, sans-serif';
        ctx.textAlign = 'center';
        ctx.textBaseline = 'middle';
        ctx.fillText(jerseyNumber, 0, 8);
    } else if (preset.isCoach) {
        // Tie / lanyard for analyst/coach
        ctx.fillStyle = preset.accent;
        ctx.beginPath();
        ctx.moveTo(-5, -26);
        ctx.lineTo(5, -26);
        ctx.lineTo(3, 18);
        ctx.lineTo(0, 24);
        ctx.lineTo(-3, 18);
        ctx.closePath();
        ctx.fill();
    }

    // Back Arm
    let backArmAngle = pose === 'run' ? -Math.sin(t * 11) * 0.7 : -0.25;
    if (pose === 'bowl') backArmAngle = -0.9 + Math.sin(t * 6) * 0.4;
    if (pose === 'celebrate') backArmAngle = -2.4 + Math.sin(t * 6) * 0.15;

    ctx.save();
    ctx.translate(-28, -20);
    ctx.rotate(backArmAngle);
    ctx.fillStyle = preset.jerseyDark;
    ctx.beginPath();
    ctx.roundRect(-8, 0, 16, 48, 8);
    ctx.fill();
    ctx.stroke();
    ctx.fillStyle = preset.skin;
    ctx.beginPath();
    ctx.arc(0, 50, 9, 0, Math.PI * 2);
    ctx.fill();
    ctx.stroke();
    ctx.restore();

    // Front Arm (bowling / batting / pointing)
    let frontArmAngle = pose === 'run' ? Math.sin(t * 11) * 0.7 : 0.25;
    if (pose === 'bowl') frontArmAngle = -((t * 4.8) % (Math.PI * 2));
    if (pose === 'bat') frontArmAngle = -0.7 + Math.sin(t * 5.2) * 0.95;
    if (pose === 'point') frontArmAngle = -1.15 + Math.sin(t * 4) * 0.15;
    if (pose === 'celebrate') frontArmAngle = -2.5 - Math.sin(t * 6) * 0.15;

    ctx.save();
    ctx.translate(28, -20);
    ctx.rotate(frontArmAngle);
    ctx.fillStyle = preset.jersey;
    ctx.beginPath();
    ctx.roundRect(-8, 0, 16, 48, 8);
    ctx.fill();
    ctx.stroke();

    // Optional Cricket Bat in hand
    if (holdBat) {
        ctx.save();
        ctx.translate(2, 48);
        ctx.rotate(0.55);
        ctx.fillStyle = '#f59e0b';
        ctx.beginPath();
        ctx.roundRect(-4, -8, 8, 22, 3);
        ctx.fill();
        ctx.stroke();
        ctx.fillStyle = '#fde68a';
        ctx.beginPath();
        ctx.roundRect(-10, 12, 20, 62, 5);
        ctx.fill();
        ctx.stroke();
        ctx.restore();
    }

    // Hand
    ctx.fillStyle = preset.skin;
    ctx.beginPath();
    ctx.arc(0, 50, 9, 0, Math.PI * 2);
    ctx.fill();
    ctx.stroke();

    // Optional Ball in bowling hand
    if (holdBall) {
        ctx.fillStyle = '#dc2626';
        ctx.beginPath();
        ctx.arc(4, 54, 8, 0, Math.PI * 2);
        ctx.fill();
        ctx.stroke();
    }
    ctx.restore();

    // Head
    ctx.save();
    ctx.translate(0, -64);
    ctx.fillStyle = preset.skin;
    ctx.beginPath();
    ctx.arc(0, 0, 29, 0, Math.PI * 2);
    ctx.fill();
    ctx.stroke();

    // Hair / Cap
    ctx.fillStyle = preset.hair;
    ctx.beginPath();
    ctx.arc(0, -8, 28, Math.PI, 0);
    ctx.fill();
    ctx.stroke();

    if (!preset.isCoach) {
        // Cricket Cap
        ctx.fillStyle = preset.capColor;
        ctx.beginPath();
        ctx.arc(0, -10, 28, Math.PI, 0);
        ctx.fill();
        ctx.stroke();
        ctx.beginPath();
        ctx.roundRect(2, -16, 34, 8, 4);
        ctx.fill();
        ctx.stroke();
    } else {
        // Analyst glasses
        ctx.strokeStyle = '#38bdf8';
        ctx.lineWidth = 2.5;
        ctx.strokeRect(-18, -8, 14, 10);
        ctx.strokeRect(4, -8, 14, 10);
        ctx.beginPath();
        ctx.moveTo(-4, -3);
        ctx.lineTo(4, -3);
        ctx.stroke();
    }

    // Beard
    if (hasBeard && !preset.isCoach) {
        ctx.fillStyle = preset.hair;
        ctx.beginPath();
        ctx.arc(0, 5, 25, 0.15 * Math.PI, 0.85 * Math.PI);
        ctx.fill();
    }

    // Blinking Eyes
    const blinkCycle = t % 3.4;
    const isBlinking = blinkCycle > 3.22;
    ctx.fillStyle = '#0f172a';
    if (isBlinking) {
        ctx.lineWidth = 2.5;
        ctx.beginPath();
        ctx.moveTo(-14, -3);
        ctx.lineTo(-6, -3);
        ctx.moveTo(6, -3);
        ctx.lineTo(14, -3);
        ctx.stroke();
    } else {
        ctx.fillStyle = '#ffffff';
        ctx.beginPath();
        ctx.arc(-10, -3, 5, 0, Math.PI * 2);
        ctx.arc(10, -3, 5, 0, Math.PI * 2);
        ctx.fill();
        ctx.fillStyle = '#0f172a';
        ctx.beginPath();
        ctx.arc(-8.5, -3, 2.7, 0, Math.PI * 2);
        ctx.arc(11.5, -3, 2.7, 0, Math.PI * 2);
        ctx.fill();
    }

    // Lip-Sync Mouth
    const mouthOpen = isSpeaking ? (0.35 + Math.abs(Math.sin(t * 18)) * 0.65) : 0.12;
    ctx.fillStyle = '#7f1d1d';
    ctx.beginPath();
    ctx.ellipse(2, 13, 7, 2 + mouthOpen * 6, 0, 0, Math.PI * 2);
    ctx.fill();
    if (mouthOpen > 0.45) {
        ctx.fillStyle = '#ffffff';
        ctx.fillRect(-3, 10, 10, 2.5);
    }
    ctx.restore();

    ctx.restore();
}

/**
 * Render full animated 2D cartoon stage inside the given bounding box.
 */
export function drawCartoonStage(ctx, box, params) {
    const {
        scene = 'pacer_runup',
        character = 'india_blue',
        jerseyNumber = '93',
        hasBeard = true,
        statCallout = '',
        localSec = 0,
        duration = 5,
        timeSec = 0,
        isSpeaking = false,
        theme = {},
    } = params;

    const preset = CHARACTER_PRESETS[character] || CHARACTER_PRESETS.india_blue;
    const { x, y, w, h } = box;
    const progress = clamp(localSec / Math.max(1, duration), 0, 1);

    ctx.save();
    roundRectPath(ctx, x, y, w, h, 22);
    ctx.clip();

    // 1. Animated Stadium Sky & Pitch Backdrop
    const skyGrad = ctx.createLinearGradient(x, y, x, y + h);
    skyGrad.addColorStop(0, scene === 'comeback_tunnel' ? '#090d16' : '#0f172a');
    skyGrad.addColorStop(0.68, '#1e293b');
    skyGrad.addColorStop(1, '#064e3b');
    ctx.fillStyle = skyGrad;
    ctx.fillRect(x, y, w, h);

    // Floodlight beams
    ctx.save();
    ctx.globalAlpha = 0.16;
    ctx.fillStyle = theme.highlight || '#34d399';
    ctx.beginPath();
    ctx.moveTo(x + 40, y);
    ctx.lineTo(x + w * 0.36, y + h * 0.72);
    ctx.lineTo(x + w * 0.12, y + h * 0.72);
    ctx.closePath();
    ctx.fill();

    ctx.beginPath();
    ctx.moveTo(x + w - 40, y);
    ctx.lineTo(x + w * 0.88, y + h * 0.72);
    ctx.lineTo(x + w * 0.64, y + h * 0.72);
    ctx.closePath();
    ctx.fill();
    ctx.restore();

    // Stadium crowd silhouette strip
    const groundY = y + h * 0.72;
    ctx.fillStyle = 'rgba(2, 6, 23, 0.55)';
    ctx.fillRect(x, groundY - 36, w, 38);
    // Outfield grass
    ctx.fillStyle = '#065f46';
    ctx.fillRect(x, groundY, w, h - (groundY - y));
    // Pitch strip
    ctx.fillStyle = '#d6b98c';
    ctx.beginPath();
    ctx.moveTo(x + w * 0.25, groundY);
    ctx.lineTo(x + w * 0.75, groundY);
    ctx.lineTo(x + w * 0.92, y + h);
    ctx.lineTo(x + w * 0.08, y + h);
    ctx.closePath();
    ctx.fill();

    // 2. Scene-Specific Cartoon Animation
    const charScale = Math.min(w / 560, h / 360) * 1.05;

    if (scene === 'pacer_runup') {
        // Stumps on right
        const sx = x + w * 0.82;
        const sy = groundY + 18;
        ctx.strokeStyle = '#fef3c7';
        ctx.lineWidth = 4;
        for (let s = 0; s < 3; s++) {
            ctx.beginPath();
            ctx.moveTo(sx + s * 8, sy);
            ctx.lineTo(sx + s * 8, sy - 46);
            ctx.stroke();
        }
        // Speed ball + fire trail
        const ballCycle = (localSec * 0.75) % 1;
        const bx = x + w * (0.28 + ballCycle * 0.54);
        const by = groundY - 26 + Math.sin(ballCycle * Math.PI) * 30;
        const trailGrad = ctx.createLinearGradient(bx - 70, by, bx, by);
        trailGrad.addColorStop(0, 'rgba(251, 191, 36, 0)');
        trailGrad.addColorStop(1, 'rgba(251, 191, 36, 0.9)');
        ctx.strokeStyle = trailGrad;
        ctx.lineWidth = 8;
        ctx.beginPath();
        ctx.moveTo(bx - 70, by);
        ctx.lineTo(bx, by);
        ctx.stroke();

        ctx.fillStyle = '#ef4444';
        ctx.beginPath();
        ctx.arc(bx, by, 9, 0, Math.PI * 2);
        ctx.fill();

        const runnerX = x + w * (0.18 + Math.min(0.14, progress * 0.14));
        drawCartoonCricketer(ctx, runnerX, groundY - 30, charScale, {
            preset,
            jerseyNumber,
            pose: ballCycle < 0.4 ? 'run' : 'bowl',
            t: timeSec,
            isSpeaking,
            hasBeard,
            holdBall: ballCycle < 0.15,
        });

        // Speedometer pill
        const speedText = statCallout || '145+ KM/H';
        roundRectPath(ctx, x + w - 196, y + 18, 176, 40, 12);
        ctx.fillStyle = 'rgba(2, 6, 23, 0.85)';
        ctx.fill();
        ctx.strokeStyle = '#fbbf24';
        ctx.lineWidth = 2;
        ctx.stroke();
        ctx.fillStyle = '#fcd34d';
        ctx.font = '900 17px Inter, system-ui, sans-serif';
        ctx.textAlign = 'center';
        ctx.textBaseline = 'middle';
        ctx.fillText(`⚡ ${speedText}`, x + w - 108, y + 39);
    } else if (scene === 'batter_shot') {
        drawCartoonCricketer(ctx, x + w * 0.28, groundY - 30, charScale, {
            preset,
            jerseyNumber,
            pose: 'bat',
            t: timeSec,
            isSpeaking,
            hasBeard,
            holdBat: true,
        });

        // Soaring sixer ball
        const arc = (localSec * 0.65) % 1;
        const bx = x + w * (0.36 + arc * 0.56);
        const by = groundY - 40 - Math.sin(arc * Math.PI) * (h * 0.52);
        ctx.fillStyle = '#f8fafc';
        ctx.beginPath();
        ctx.arc(bx, by, 9, 0, Math.PI * 2);
        ctx.fill();
        ctx.strokeStyle = '#ef4444';
        ctx.lineWidth = 2;
        ctx.stroke();

        // Comic SIX! burst
        const burstScale = 0.92 + Math.sin(timeSec * 6) * 0.08;
        ctx.save();
        ctx.translate(x + w * 0.74, y + h * 0.26);
        ctx.scale(burstScale, burstScale);
        roundRectPath(ctx, -64, -24, 128, 48, 14);
        ctx.fillStyle = '#f59e0b';
        ctx.fill();
        ctx.fillStyle = '#090d16';
        ctx.font = '900 22px Inter, system-ui, sans-serif';
        ctx.textAlign = 'center';
        ctx.textBaseline = 'middle';
        ctx.fillText(statCallout || 'MAXIMUM! 💥', 0, 1);
        ctx.restore();
    } else if (scene === 'auction_gavel') {
        drawCartoonCricketer(ctx, x + w * 0.26, groundY - 30, charScale, {
            preset,
            jerseyNumber,
            pose: 'point',
            t: timeSec,
            isSpeaking,
            hasBeard,
        });

        // Auction Podium & Animated Gavel
        const px = x + w * 0.68;
        const py = groundY + 12;
        roundRectPath(ctx, px - 72, py - 44, 144, 52, 10);
        ctx.fillStyle = '#78350f';
        ctx.fill();
        ctx.strokeStyle = '#fbbf24';
        ctx.lineWidth = 2.5;
        ctx.stroke();

        const gavelSwing = Math.sin(timeSec * 5) * 0.35;
        ctx.save();
        ctx.translate(px + 20, py - 68);
        ctx.rotate(gavelSwing - 0.3);
        ctx.fillStyle = '#b45309';
        ctx.fillRect(-6, 0, 12, 46);
        ctx.fillStyle = '#fbbf24';
        roundRectPath(ctx, -22, -16, 44, 20, 6);
        ctx.fill();
        ctx.restore();

        // Stamp pill
        roundRectPath(ctx, px - 88, y + 20, 176, 44, 12);
        ctx.fillStyle = 'rgba(2, 6, 23, 0.88)';
        ctx.fill();
        ctx.strokeStyle = '#fbbf24';
        ctx.lineWidth = 2;
        ctx.stroke();
        ctx.fillStyle = '#fbbf24';
        ctx.font = '900 18px Inter, system-ui, sans-serif';
        ctx.textAlign = 'center';
        ctx.textBaseline = 'middle';
        ctx.fillText(statCallout || '🔨 IPL AUCTION', px, y + 43);
    } else if (scene === 'comeback_tunnel') {
        // Dramatic diagonal rain/intensity lines
        ctx.save();
        ctx.strokeStyle = 'rgba(148, 163, 184, 0.28)';
        ctx.lineWidth = 2;
        for (let r = 0; r < 18; r++) {
            const rx = x + ((r * 47 + timeSec * 120) % w);
            const ry = y + ((r * 31 + timeSec * 220) % h);
            ctx.beginPath();
            ctx.moveTo(rx, ry);
            ctx.lineTo(rx - 8, ry + 18);
            ctx.stroke();
        }
        ctx.restore();

        const walkX = x + w * (0.34 + progress * 0.22);
        drawCartoonCricketer(ctx, walkX, groundY - 30, charScale * 1.08, {
            preset,
            jerseyNumber,
            pose: 'walk',
            t: timeSec,
            isSpeaking,
            hasBeard,
        });
    } else if (scene === 'stats_diagram') {
        drawCartoonCricketer(ctx, x + w * 0.24, groundY - 30, charScale, {
            preset: CHARACTER_PRESETS[character] || CHARACTER_PRESETS.coach_analyst,
            jerseyNumber,
            pose: 'point',
            t: timeSec,
            isSpeaking,
            hasBeard,
        });

        // Animated Rising Bar Chart Board
        const bx = x + w * 0.48;
        const by = y + h * 0.16;
        const bw = w * 0.45;
        const bh = h * 0.56;
        roundRectPath(ctx, bx, by, bw, bh, 14);
        ctx.fillStyle = 'rgba(2, 6, 23, 0.86)';
        ctx.fill();
        ctx.strokeStyle = theme.accent || '#34d399';
        ctx.lineWidth = 2;
        ctx.stroke();

        const bars = [0.48, 0.72, 0.94];
        const barColors = ['#38bdf8', '#fbbf24', theme.highlight || '#34d399'];
        const animRise = clamp(localSec / 0.8, 0.15, 1);
        for (let i = 0; i < 3; i++) {
            const singleW = (bw - 48) / 3 - 10;
            const bLeft = bx + 24 + i * (singleW + 14);
            const maxBarH = bh - 70;
            const curH = maxBarH * bars[i] * animRise;
            roundRectPath(ctx, bLeft, by + bh - 24 - curH, singleW, curH, 6);
            ctx.fillStyle = barColors[i];
            ctx.fill();
        }

        ctx.fillStyle = '#f8fafc';
        ctx.font = '800 16px Inter, system-ui, sans-serif';
        ctx.textAlign = 'center';
        ctx.textBaseline = 'middle';
        ctx.fillText(statCallout || 'KEY DATA & INSIGHT', bx + bw / 2, by + 24);
    } else {
        // trophy_celebration
        // Confetti
        const colors = ['#fbbf24', '#34d399', '#38bdf8', '#f472b6'];
        for (let c = 0; c < 20; c++) {
            const cxPos = x + ((c * 59 + Math.sin(timeSec * 2 + c) * 28) % w);
            const cyPos = y + ((c * 37 + timeSec * (70 + (c % 4) * 18)) % h);
            ctx.fillStyle = colors[c % colors.length];
            ctx.fillRect(cxPos, cyPos, 7, 7);
        }

        drawCartoonCricketer(ctx, x + w * 0.36, groundY - 30, charScale * 1.06, {
            preset,
            jerseyNumber,
            pose: 'celebrate',
            t: timeSec,
            isSpeaking,
            hasBeard,
            holdBat: true,
        });

        // Golden Trophy on right
        const tx = x + w * 0.74;
        const ty = groundY - 10;
        ctx.fillStyle = '#fbbf24';
        ctx.beginPath();
        ctx.roundRect(tx - 24, ty - 14, 48, 16, 4);
        ctx.fill();
        ctx.beginPath();
        ctx.moveTo(tx - 26, ty - 72);
        ctx.lineTo(tx + 26, ty - 72);
        ctx.lineTo(tx + 14, ty - 26);
        ctx.lineTo(tx - 14, ty - 26);
        ctx.closePath();
        ctx.fill();
        ctx.fillRect(tx - 5, ty - 28, 10, 16);
    }

    // Subtle Glass Border around Cartoon Stage
    roundRectPath(ctx, x, y, w, h, 22);
    ctx.strokeStyle = 'rgba(255,255,255,0.2)';
    ctx.lineWidth = 2;
    ctx.stroke();

    ctx.restore();
}
