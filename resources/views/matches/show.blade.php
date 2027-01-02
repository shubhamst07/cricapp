@extends('layouts.app')

@php
    $mTitle = ($match->team1_name ?? 'Team 1') . ' vs ' . ($match->team2_name ?? 'Team 2');
    $mDesc = trim("{$mTitle} live cricket scorecard, ball-by-ball commentary, player stats, and match result" . ($match->tournament_name ? " ({$match->tournament_name})" : '') . ($match->venue ? " at {$match->venue}" : '') . ' on CricApp.in.');
@endphp

@section('title', $mTitle . ' - Live Score & Scorecard | CricApp.in')
@section('meta_description', \Illuminate\Support\Str::limit($mDesc, 160))
@section('canonical', route('matches.show', $match))
@section('schema')
    @php
        $schemaService = app(\App\Services\StructuredDataService::class);
        $matchUrl = route('matches.show', $match);
        $eventNode = $schemaService->buildSportsEventForLocalMatch($match, $mTitle, $mDesc, $matchUrl);
        $matchBreadcrumb = $schemaService->buildBreadcrumbList([
            ['name' => 'Home', 'url' => url('/')],
            ['name' => 'Local Matches', 'url' => route('matches.index')],
            ['name' => $mTitle, 'url' => $matchUrl],
        ]);
    @endphp
    <script type="application/ld+json">{!! json_encode([
        '@context' => 'https://schema.org',
        '@graph' => [$eventNode, $matchBreadcrumb],
    ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) !!}</script>
@endsection

@section('header')
    @php
        $isOwner = auth()->check() && (int) auth()->id() === (int) $match->user_id;
        $headerTournament = $match->resolvedTournament();
        $backHref = $headerTournament
            ? route('tournaments.show', [$headerTournament, 'tab' => 'fixtures'])
            : ((request('from') === 'local' || !$isOwner) ? route('live-scores.index', ['section' => 'local']) : route('matches.index'));
        $backTitle = $headerTournament
            ? 'Back to ' . $headerTournament->name
            : ((request('from') === 'local' || !$isOwner) ? 'Back to Local Cricket' : 'Back to My Matches');
    @endphp
    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
        <div class="flex items-center gap-3 min-w-0">
            <a href="{{ $backHref }}" class="p-2 rounded-xl bg-slate-100 hover:bg-slate-200 dark:bg-white/10 dark:hover:bg-white/15 text-slate-700 dark:text-slate-200 transition shrink-0" title="{{ $backTitle }}">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 19l-7-7m0 0l7-7m-7 7h18" />
                </svg>
            </a>
            <div class="min-w-0">
                <span class="text-[10px] sm:text-[11px] font-black uppercase text-red-600 dark:text-rose-400 tracking-wider block">CRICAPP MATCH CENTER</span>
                <h2 class="font-black text-lg sm:text-2xl text-slate-900 dark:text-white leading-tight truncate">
                    {{ $match->team1_name }} vs {{ $match->team2_name }}
                </h2>
            </div>
        </div>

        <div class="flex items-center gap-1.5 sm:gap-2 flex-wrap">
            <a href="{{ route('matches.broadcast', $match) }}" class="px-3 py-1.5 rounded-lg bg-red-600 hover:bg-red-500 text-white text-xs font-black transition flex items-center gap-1.5 shadow-md shadow-red-600/30">
                <span class="w-2 h-2 rounded-full bg-white animate-pulse"></span>
                <span>{{ $isOwner ? 'Go Live 🎥' : 'Watch Broadcast 📺' }}</span>
            </a>
            @if($isOwner)
                <form method="POST" action="{{ route('matches.rematch', $match) }}" onsubmit="return confirm('Start Rematch with identical squads? 🏏');" class="inline">
                    @csrf
                    <button type="submit" class="px-2.5 sm:px-3 py-1.5 rounded-lg bg-emerald-50 hover:bg-emerald-100 dark:bg-emerald-950/40 dark:text-emerald-300 dark:border dark:border-emerald-500/30 text-emerald-700 text-xs font-bold transition flex items-center gap-1 shadow-sm">
                        <span>🔁</span><span>Rematch</span>
                    </button>
                </form>
                <a href="{{ route('matches.edit', $match) }}" class="px-2.5 sm:px-3 py-1.5 rounded-lg bg-gray-100 hover:bg-gray-200 dark:bg-white/10 dark:hover:bg-white/15 dark:text-slate-200 text-gray-700 text-xs font-bold transition flex items-center gap-1">
                    <span>⚙️</span><span>Settings</span>
                </a>
                <form method="POST" action="{{ route('matches.destroy', $match) }}" onsubmit="return confirm('Delete this match permanently? This action cannot be undone.');" class="inline">
                    @csrf
                    @method('DELETE')
                    <button type="submit" class="px-2.5 sm:px-3 py-1.5 rounded-lg bg-rose-50 hover:bg-rose-100 dark:bg-rose-950/40 dark:text-rose-400 dark:border dark:border-rose-500/30 text-rose-600 text-xs font-bold transition flex items-center gap-1 shadow-sm">
                        <span>🗑️</span><span>Delete</span>
                    </button>
                </form>
            @endif
        </div>
</div>
@endsection

@section('content')
<script src="{{ asset('js/voice-to-score.js') }}"></script>
@php
    $isOwner = auth()->check() && (int) auth()->id() === (int) $match->user_id;
    $score1 = $match->getScoreForTeam($match->team1_name);
    $score2 = $match->getScoreForTeam($match->team2_name);
    $activeInningNum = $state['batting_team_number'] ?? 1;
    $activeBattingTeam = $activeInningNum == 1 ? $match->team1_name : $match->team2_name;
    $activeBowlingTeam = $activeInningNum == 1 ? $match->team2_name : $match->team1_name;
    $currentScoreObj = $activeInningNum == 1 ? $score1 : $score2;

    $battingSquad = $activeInningNum == 1 ? $match->team1Players : $match->team2Players;

    $isPlayerOut = function($p) {
        if (!$p) return true;
        $d = strtolower(trim((string)$p->dismissal));
        return !empty($d) && $d !== 'not out';
    };

    // Ensure striker and non-striker are never dismissed players
    if ($isPlayerOut($striker)) {
        $striker = $battingSquad->first(fn($p) => !$isPlayerOut($p) && $p->id !== ($nonStriker?->id ?? null));
    }
    if ($isPlayerOut($nonStriker) || ($nonStriker && $striker && $nonStriker->id === $striker->id)) {
        $nonStriker = $battingSquad->first(fn($p) => !$isPlayerOut($p) && $p->id !== ($striker?->id ?? null));
    }

    $currentStrikerId = $striker?->id;
    $currentNonStrikerId = $nonStriker?->id;

    // Filter available next batsmen: exclude currently batting striker & non-striker, and exclude already dismissed players
    $availableNextBatsmen = $battingSquad->filter(function ($pl) use ($currentStrikerId, $currentNonStrikerId, $isPlayerOut) {
        if ($currentStrikerId && $pl->id == $currentStrikerId) return false;
        if ($currentNonStrikerId && $pl->id == $currentNonStrikerId) return false;
        return !$isPlayerOut($pl);
    })->values();

    $defaultNextBatterId = $availableNextBatsmen->first()?->id ?? '';

    $bowlingSquad = $activeInningNum == 1 ? $match->team2Players : $match->team1Players;

    // Ensure bowler belongs to the bowling squad of this match
    if (!$bowler || !$bowlingSquad->contains('id', $bowler->id)) {
        $bowler = $bowlingSquad->first(function($p) {
            $role = strtolower((string)$p->player_role);
            return str_contains($role, 'bowler') || str_contains($role, 'all-rounder');
        }) ?? $bowlingSquad->first();
    }

    $currentBowlerId = $bowler?->id;
    $availableBowlers = $bowlingSquad->filter(function($b) use ($currentBowlerId, $bowlingSquad) {
        if ($bowlingSquad->count() > 1 && $b->id == $currentBowlerId) return false;
        return true;
    })->values();
    $defaultNewBowlerId = $availableBowlers->first()?->id ?? ($bowlingSquad->first()?->id ?? '');

    $totalMatchOvers = (int) ($match->total_overs ?: 20);
    $ov1Parts = explode('.', (string) ($score1 ? ($score1->overs ?? '0.0') : '0.0'));
    $ballsIn1 = ((int) ($ov1Parts[0] ?? 0) * 6) + (int) ($ov1Parts[1] ?? 0);
    $isInning1Done = ($score1 && ($score1->status === 'completed' || $ballsIn1 >= ($totalMatchOvers * 6) || $score1->wickets >= 10));

    $isMatchDone = ($match->status === 'completed' || !empty($match->match_result));
@endphp

<div class="py-8 bg-slate-50 dark:bg-transparent min-h-screen text-slate-900 dark:text-slate-100 font-sans transition-colors duration-200" x-data="{
    scorecardInning: {{ $activeInningNum }},
    scoreInning: {{ $activeInningNum }},
    scoreBattingTeam: '{{ $activeBattingTeam }}',
    scoreRuns: {{ $currentScoreObj ? $currentScoreObj->runs : 0 }},
    scoreWickets: {{ $currentScoreObj ? $currentScoreObj->wickets : 0 }},
    scoreOvers: '{{ $currentScoreObj ? ($currentScoreObj->overs ?? '0.0') : '0.0' }}',
    scoreStatus: '{{ $match->status }}',
    scoreResult: '{{ $match->match_result ?? '' }}',
    toastMsg: '',
    showToast(msg) {
        this.toastMsg = msg;
        setTimeout(() => { this.toastMsg = ''; }, 3000);
    },

    // Match Videos & Replays
    matchVideos: {{ Js::from($match->videos) }},
    activeVideoUrl: '{{ $match->stream_url ?: (!empty($match->videos) ? $match->videos[0]['url'] : '') }}',
    activeVideoTitle: '{{ !empty($match->videos) ? ($match->videos[0]['title'] ?? 'Match Video Replay') : 'Match Video Replay' }}',
    showScoreboardOverlayOnVideo: true,
    videoDeletingId: null,
    streamOpen: true,

    fixVideoUrl(url) {
        if (!url) return '';
        if (url.includes('imagekit.io') && (url.includes('.webm') || url.includes('.mp4') || url.includes('.mov')) && !url.includes('tr=orig')) {
            return url.includes('?') ? (url + '&tr=orig') : (url + '?tr=orig');
        }
        return url;
    },

    getEmbedUrl(url) {
        if (!url) return null;
        const ytMatch = url.match(/(?:youtube\.com\/(?:watch\?v=|live\/|embed\/|shorts\/)|youtu\.be\/)([A-Za-z0-9_-]{6,})/);
        if (ytMatch && ytMatch[1]) {
            return 'https://www.youtube-nocookie.com/embed/' + ytMatch[1] + '?rel=0&playsinline=1&fs=0&modestbranding=1';
        }
        if (url.includes('facebook.com') || url.includes('fb.watch')) {
            return 'https://www.facebook.com/plugins/video.php?href=' + encodeURIComponent(url) + '&show_text=false&t=0';
        }
        return null;
    },

    selectAndPlayVideo(video) {
        const url = this.fixVideoUrl(video.url);
        this.activeVideoUrl = url;
        this.activeVideoTitle = video.title || 'Match Video Replay';
        this.showScoreboardOverlayOnVideo = true;
        this.streamOpen = true;
        this.$nextTick(() => {
            const videoEl = document.getElementById('scorecardMatchVideoPlayer');
            if (videoEl) {
                videoEl.src = url;
                videoEl.play().catch(() => {});
            }
        });
    },

    async deleteMatchVideo(video) {
        if (!confirm('Are you sure you want to delete this match video: ' + (video.title || 'Video') + '? This action cannot be undone.')) {
            return;
        }
        this.videoDeletingId = video.id;
        try {
            const resp = await fetch(`/matches/{{ $match->id }}/recordings/${video.id}`, {
                method: 'DELETE',
                headers: {
                    'X-CSRF-TOKEN': '{{ csrf_token() }}',
                    'Accept': 'application/json',
                }
            });
            const data = await resp.json();
            if (data.status === 'success') {
                this.matchVideos = this.matchVideos.filter(v => v.id !== video.id);
                if (this.activeVideoUrl === video.url) {
                    if (this.matchVideos.length > 0) {
                        this.selectAndPlayVideo(this.matchVideos[0]);
                    } else {
                        this.activeVideoUrl = '';
                    }
                }
                this.showToast('Video deleted successfully! 🗑️');
            } else {
                alert(data.message || 'Could not delete video.');
            }
        } catch (e) {
            console.error('Delete error:', e);
            alert('Failed to delete video.');
        } finally {
            this.videoDeletingId = null;
        }
    },

    // CricHeroes Authentic Real-Time State
    liveStriker: @js($striker),
    liveNonStriker: @js($nonStriker),
    liveBowler: @js($bowler),
    thisOverBalls: @js($state['this_over'] ?? []),
    isProcessingBall: false,
    wicketModalOpen: false,
    wicketHowOut: 'bowled',
    wicketNextBatterId: '{{ $defaultNextBatterId }}',
    bowlerModalOpen: {{ (!empty($state['needs_new_bowler']) && $isOwner) ? 'true' : 'false' }},
    needsNewBowler: {{ (!empty($state['needs_new_bowler']) && $isOwner) ? 'true' : 'false' }},
    newBowlerId: '{{ $defaultNewBowlerId }}',
    openersModalOpen: false,
    selectStrikerId: '{{ $state['striker_id'] ?? '' }}',
    selectNonStrikerId: '{{ $state['non_striker_id'] ?? '' }}',
    selectBowlerId: '{{ $state['bowler_id'] ?? '' }}',

    // Ball-by-Ball Commentary & Shot Direction System
    activeMainTab: 'scorecard',
    selectedShot: '',
    customCommentaryText: '',
    showCustomCommentaryInput: false,
    wagonModalOpen: false,
    wagonSecondsLeft: 5,
    wagonBattingHand: 'RHB',
    wagonPendingAction: null,
    wagonPendingPayload: null,
    wagonPendingLabel: '',
    wagonTimerId: null,
    wagonWheelList: {{ json_encode($state['wagon_wheel'] ?? []) }},
    getWagonWheelData() {
        return this.wagonWheelList || [];
    },
    tapRunWithWagon(runs, extraAction = 'run', extraPayload = {}) {
        if (!this.liveBowler || !this.liveBowler.id) {
            this.showToast('⚠️ Please select a Bowler first!');
            this.bowlerModalOpen = true;
            return;
        }
        if (this.needsNewBowler) {
            this.showToast('⚠️ Over completed! Please select a Bowler for the next over.');
            this.bowlerModalOpen = true;
            return;
        }
        if (!this.liveStriker || !this.liveStriker.id || !this.liveNonStriker || !this.liveNonStriker.id) {
            this.showToast('⚠️ Please select Striker and Non-Striker first!');
            this.openersModalOpen = true;
            return;
        }
        if (this.selectedShot) {
            this.recordBallAction(extraAction, Object.assign({ runs: runs }, extraPayload));
            return;
        }
        if (this.wagonModalOpen && this.wagonPendingAction) {
            this.skipWagonWheel();
        }
        this.wagonPendingAction = extraAction;
        this.wagonPendingPayload = Object.assign({ runs: runs }, extraPayload);
        this.wagonPendingLabel = extraAction === 'wicket'
            ? 'Wicket Caught — Where was it caught?'
            : (runs === 4 ? '4 Runs (FOUR 🏏)' : (runs === 6 ? '6 Runs (SIX 💥)' : (runs === 1 ? '1 Run' : runs + ' Runs')));
        this.wagonSecondsLeft = 5;
        this.wagonModalOpen = true;
        if (this.wagonTimerId) clearInterval(this.wagonTimerId);
        this.wagonTimerId = setInterval(() => {
            if (this.wagonSecondsLeft <= 1) {
                this.skipWagonWheel();
            } else {
                this.wagonSecondsLeft--;
            }
        }, 1000);
    },
    pickWagonZone(zoneKey, ev = null) {
        if (!this.wagonPendingAction) return;
        const action = this.wagonPendingAction;
        const coords = window.CricWagonWheel
            ? window.CricWagonWheel.extractClickCoords(ev, zoneKey, this.wagonBattingHand)
            : { shot: zoneKey, batting_hand: this.wagonBattingHand };
        const payload = Object.assign({}, this.wagonPendingPayload || {}, coords);
        this.clearWagonState();
        this.recordBallAction(action, payload);
    },
    skipWagonWheel() {
        if (!this.wagonPendingAction) {
            this.clearWagonState();
            return;
        }
        const action = this.wagonPendingAction;
        const payload = Object.assign({}, this.wagonPendingPayload || {});
        this.clearWagonState();
        this.recordBallAction(action, payload);
    },
    clearWagonState() {
        if (this.wagonTimerId) {
            clearInterval(this.wagonTimerId);
            this.wagonTimerId = null;
        }
        this.wagonModalOpen = false;
        this.wagonPendingAction = null;
        this.wagonPendingPayload = null;
        this.wagonSecondsLeft = 5;
    },
    commentaryFilter: 'all',
    commentaryInning: 'all',
    commentaryList: {{ json_encode($state['commentary'] ?? []) }},
    openOpenersModal() {
        this.selectStrikerId = this.liveStriker && this.liveStriker.id ? String(this.liveStriker.id) : '';
        this.selectNonStrikerId = this.liveNonStriker && this.liveNonStriker.id ? String(this.liveNonStriker.id) : '';
        this.selectBowlerId = this.liveBowler && this.liveBowler.id ? String(this.liveBowler.id) : '';
        this.openersModalOpen = true;
    },

    selectedShotLabel() {
        const labels = {
            'cover': 'Cover Drive 🏏',
            'cut': 'Square Cut ⚡',
            'pull': 'Pull Shot 💥',
            'straight': 'Straight Drive 🎯',
            'midwicket': 'Mid-Wicket 🔄',
            'sweep': 'Sweep 🧹',
            'edge': 'Edge / Cut 🧤'
        };
        return labels[this.selectedShot] || this.selectedShot;
    },

    filteredCommentary() {
        if (!Array.isArray(this.commentaryList)) return [];
        const sorted = [...this.commentaryList].sort((a, b) => {
            const innDiff = Number((b && b.inning) || 1) - Number((a && a.inning) || 1);
            if (innDiff !== 0) return innDiff;
            const weight = (entry) => {
                const m = String((entry && entry.ball) || '0.0').match(/^(\d+)(?:\.(\d+))?/);
                return m ? (Number(m[1]) * 10 + Number(m[2] || 0)) : 0;
            };
            return weight(b) - weight(a);
        });
        return sorted.filter(c => {
            if (!c) return false;
            if (this.commentaryInning !== 'all' && Number(c.inning || 1) !== Number(this.commentaryInning)) return false;
            if (this.commentaryFilter === 'boundaries') {
                return c.badge_type === 'four' || c.badge_type === 'six' || c.badge === '4' || c.badge === '6';
            }
            if (this.commentaryFilter === 'wickets') {
                return c.badge_type === 'wicket' || c.badge === 'W';
            }
            return true;
        });
    },

    // Voice-to-Score State
    voiceSupported: !!(window.SpeechRecognition || window.webkitSpeechRecognition),
    voiceListening: false,
    voiceAutoApply: false,
    voiceTranscript: '',
    voicePendingCmd: null,
    voiceScorerInstance: null,

    toggleVoiceScorer() {
        if (!window.CricVoiceScorer || !this.voiceSupported) {
            this.showToast('🎙️ Voice scoring works in Chrome / Edge / Android Chrome');
            return;
        }
        if (!this.voiceScorerInstance) {
            this.voiceScorerInstance = window.CricVoiceScorer.create(
                (cmd) => this.handleVoiceCommand(cmd),
                (st) => {
                    if (typeof st.listening === 'boolean') this.voiceListening = st.listening;
                    if (typeof st.transcript === 'string') this.voiceTranscript = st.transcript;
                    if (st.error) this.showToast('⚠️ ' + st.error);
                }
            );
        }
        if (this.voiceListening) {
            this.voiceScorerInstance.stop();
            this.showToast('🎙️ Voice Scorer paused');
        } else {
            this.voiceScorerInstance.start();
            this.showToast('🎙️ Listening: say Four, Six, Single, Wide, Out...');
        }
    },

    handleVoiceCommand(cmd) {
        if (this.voiceAutoApply) {
            this.executeVoiceCommand(cmd);
        } else {
            this.voicePendingCmd = cmd;
            this.showToast('🎙️ Detected: ' + cmd.label + ' — Tap Confirm');
        }
    },

    confirmVoiceCommand() {
        if (!this.voicePendingCmd) return;
        const cmd = this.voicePendingCmd;
        this.voicePendingCmd = null;
        this.executeVoiceCommand(cmd);
    },

    executeVoiceCommand(cmd) {
        if (cmd.action === 'open_wicket') {
            this.wicketModalOpen = true;
            return;
        }
        this.recordBallAction(cmd.action, cmd.payload || {});
    },

    // CricHeroes Ball-By-Ball Action Dispatcher
    async recordBallAction(action, payload = {}) {
        // Exclude setup/meta actions from active bowler and batsman requirement
        const isSetupAction = ['select_bowler', 'select_openers', 'switch_innings', 'undo'].includes(action);

        if (!isSetupAction) {
            // Attach selected shot and custom commentary if not specified
            if (!payload.shot && this.selectedShot) {
                payload.shot = this.selectedShot;
            }
            if (!payload.commentary && this.customCommentaryText) {
                payload.commentary = this.customCommentaryText;
            }

            // 1. Strict Bowler Check
            if (!this.liveBowler || !this.liveBowler.id) {
                this.showToast('⚠️ Please select a Bowler first!');
                this.bowlerModalOpen = true;
                return;
            }
            if (this.needsNewBowler) {
                this.showToast('⚠️ Over completed! Please select a Bowler for the next over.');
                this.bowlerModalOpen = true;
                return;
            }
            // 2. Strict Batsmen Check
            if (!this.liveStriker || !this.liveStriker.id || !this.liveNonStriker || !this.liveNonStriker.id) {
                this.showToast('⚠️ Please select Striker and Non-Striker first!');
                this.openersModalOpen = true;
                return;
            }
        }

        if (this.isProcessingBall) return;
        this.isProcessingBall = true;
        try {
            const res = await fetch('{{ route('matches.ball-by-ball', $match) }}', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': '{{ csrf_token() }}'
                },
                body: JSON.stringify(Object.assign({ action: action }, payload))
            });

            const data = await res.json();
            if (res.ok && data.status === 'success') {
                this.showToast(data.message);
                if (data.striker) this.liveStriker = data.striker;
                if (data.non_striker) this.liveNonStriker = data.non_striker;
                if (data.bowler) this.liveBowler = data.bowler;
                if (data.state && data.state.this_over) this.thisOverBalls = data.state.this_over;
                if (data.state && data.state.commentary) this.commentaryList = data.state.commentary;
                if (data.state && data.state.wagon_wheel) this.wagonWheelList = data.state.wagon_wheel;
                if (data.active_inning || (data.state && data.state.batting_team_number)) {
                    const innNum = Number(data.active_inning || data.state.batting_team_number || 1);
                    this.scoreInning = innNum;
                    this.scorecardInning = innNum;
                    this.scoreBattingTeam = innNum === 2 ? '{{ $match->team2_name }}' : '{{ $match->team1_name }}';
                }
                this.selectedShot = '';
                this.customCommentaryText = '';
                this.showCustomCommentaryInput = false;
                if (data.score) {
                    this.scoreRuns = data.score.runs;
                    this.scoreWickets = data.score.wickets;
                    this.scoreOvers = data.score.overs;
                }

                if (action === 'select_bowler') {
                    this.needsNewBowler = false;
                }

                // If wicket was taken and next batsman not yet selected, open wicket modal
                if (data.wicket && !payload.next_batsman_id) {
                    this.wicketModalOpen = true;
                }

                // If over completed, prompt next bowler
                if (data.over_completed) {
                    this.needsNewBowler = true;
                    this.bowlerModalOpen = true;
                }

                // Refresh page after short delay to keep all scorecard tables 100% updated
                setTimeout(() => { window.location.reload(); }, 600);
            } else {
                this.showToast(data.message || 'Error recording ball');
                if (data.needs_new_bowler) {
                    this.needsNewBowler = true;
                    this.bowlerModalOpen = true;
                }
                if (data.needs_openers) {
                    this.openersModalOpen = true;
                }
            }
        } catch(e) {
            console.error(e);
            this.showToast('Network error recording ball');
        } finally {
            this.isProcessingBall = false;
        }
    },

    submitWicket() {
        let nextId = this.wicketNextBatterId;
        if (!nextId) {
            nextId = '{{ $defaultNextBatterId }}';
        }
        this.recordBallAction('wicket', {
            how_out: this.wicketHowOut,
            next_batsman_id: nextId
        });
        this.wicketModalOpen = false;
    },

    submitNewBowler() {
        let bId = this.newBowlerId;
        if (!bId) {
            bId = '{{ $defaultNewBowlerId }}';
        }
        if (!bId) {
            this.showToast('Please select a bowler');
            return;
        }
        this.recordBallAction('select_bowler', {
            bowler_id: bId
        });
        this.bowlerModalOpen = false;
    },

    submitOpeners() {
        if (!this.selectStrikerId || !this.selectNonStrikerId || !this.selectBowlerId) {
            this.showToast('Please select Striker, Non-Striker, and Bowler');
            return;
        }
        this.recordBallAction('select_openers', {
            striker_id: this.selectStrikerId,
            non_striker_id: this.selectNonStrikerId,
            bowler_id: this.selectBowlerId
        });
        this.openersModalOpen = false;
    },

    // Manual quick-score fallback save
    isSavingManualScore: false,
    async saveManualScore() {
        this.isSavingManualScore = true;
        try {
            const res = await fetch('{{ route('matches.quick-score', $match) }}', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': '{{ csrf_token() }}'
                },
                body: JSON.stringify({
                    inning_number: this.scoreInning,
                    batting_team: this.scoreBattingTeam,
                    runs: parseInt(this.scoreRuns),
                    wickets: parseInt(this.scoreWickets),
                    overs: this.scoreOvers,
                    status: this.scoreStatus,
                    match_result: this.scoreResult
                })
            });

            const data = await res.json();
            if (res.ok && data.status === 'success') {
                this.showToast('Scorecard updated! ⚡');
                setTimeout(() => { window.location.reload(); }, 600);
            } else {
                this.showToast(data.message || 'Failed to update score');
            }
        } catch(e) {
            console.error(e);
            this.showToast('Error saving score');
        } finally {
            this.isSavingManualScore = false;
        }
    },

    // Player Stats Scorer Modal State
    playerModalOpen: false,
    selectedPlayer: null,
    editRuns: 0,
    editBalls: 0,
    editFours: 0,
    editSixes: 0,
    editDismissal: 'not out',
    editOvers: '0.0',
    editMaidens: 0,
    editRunsConceded: 0,
    editWickets: 0,
    editSyncTeam: true,
    isSavingPlayer: false,

    // CricHeroes Player Career Profile Modal State
    careerModalOpen: false,
    careerLoading: false,
    careerError: '',
    careerTab: 'batting',
    careerData: null,

    async openCareerModal(playerId) {
        if (!playerId) return;
        this.careerModalOpen = true;
        this.careerLoading = true;
        this.careerError = '';
        this.careerTab = 'batting';
        this.careerData = null;
        try {
            const res = await fetch(`/matches/{{ $match->id }}/players/${playerId}/career`, {
                headers: {
                    'Accept': 'application/json'
                }
            });
            if (!res.ok) throw new Error('Could not fetch player career data');
            const data = await res.json();
            this.careerData = data;
        } catch (e) {
            console.error('Failed to load player career data:', e);
            this.careerError = 'Unable to load player career stats at the moment.';
        } finally {
            this.careerLoading = false;
        }
    },

    openPlayerModal(p) {
        this.selectedPlayer = p;
        this.editRuns = parseInt(p.runs_scored || 0);
        this.editBalls = parseInt(p.balls_faced || 0);
        this.editFours = parseInt(p.fours || 0);
        this.editSixes = parseInt(p.sixes || 0);
        this.editDismissal = p.dismissal || 'not out';
        this.editOvers = p.overs_bowled || '0.0';
        this.editMaidens = parseInt(p.maidens || 0);
        this.editRunsConceded = parseInt(p.runs_conceded || 0);
        this.editWickets = parseInt(p.wickets_taken || 0);
        this.playerModalOpen = true;
    },

    async savePlayerStats() {
        if (!this.selectedPlayer) return;
        this.isSavingPlayer = true;
        try {
            const url = '/matches/{{ $match->id }}/players/' + this.selectedPlayer.id + '/stats';
            const res = await fetch(url, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': '{{ csrf_token() }}'
                },
                body: JSON.stringify({
                    runs_scored: parseInt(this.editRuns || 0),
                    balls_faced: parseInt(this.editBalls || 0),
                    fours: parseInt(this.editFours || 0),
                    sixes: parseInt(this.editSixes || 0),
                    dismissal: this.editDismissal,
                    overs_bowled: this.editOvers || '0.0',
                    maidens: parseInt(this.editMaidens || 0),
                    runs_conceded: parseInt(this.editRunsConceded || 0),
                    wickets_taken: parseInt(this.editWickets || 0),
                    sync_team_score: this.editSyncTeam
                })
            });

            const data = await res.json();
            if (res.ok && data.status === 'success') {
                this.showToast(data.message || 'Player stats updated! 🏏');
                this.playerModalOpen = false;
                setTimeout(() => { window.location.reload(); }, 600);
            } else {
                this.showToast(data.message || 'Failed to update player stats');
            }
        } catch(e) {
            console.error(e);
            this.showToast('Error saving player stats');
        } finally {
            this.isSavingPlayer = false;
        }
    }
}">
    <!-- Floating Toast -->
    <div x-cloak x-show="toastMsg" x-transition 
         class="fixed bottom-6 right-6 z-50 bg-gradient-to-r from-emerald-600 to-teal-600 text-white px-5 py-3 rounded-2xl shadow-2xl font-bold text-sm flex items-center gap-2 border border-white/20">
        <span class="w-2 h-2 rounded-full bg-white animate-pulse"></span>
        <span x-text="toastMsg"></span>
    </div>

    <div class="max-w-5xl mx-auto px-4 sm:px-6 lg:px-8 space-y-6">

        @php $resolvedTournament = $match->resolvedTournament(); @endphp
        @include('tournaments.partials.sponsor-strip', ['tournament' => $resolvedTournament])

        @if($resolvedTournament)
            <div class="flex flex-wrap items-center justify-between gap-2 px-4 py-2.5 rounded-2xl bg-white dark:bg-[#131b2e] border border-slate-200 dark:border-white/10 shadow-sm text-xs">
                <a href="{{ route('tournaments.show', $resolvedTournament) }}" class="font-black text-amber-500 hover:text-amber-400 flex items-center gap-1.5 truncate">
                    <span>🏆</span>
                    <span class="truncate">{{ $resolvedTournament->name }}</span>
                </a>
                <div class="flex items-center gap-1.5 overflow-x-auto">
                    <a href="{{ route('tournaments.show', [$resolvedTournament, 'tab' => 'fixtures']) }}" class="px-2.5 py-1 rounded-lg bg-slate-100 hover:bg-indigo-600 hover:text-white dark:bg-white/5 dark:hover:bg-indigo-600 text-slate-700 dark:text-slate-200 font-bold transition shrink-0">📅 Matches</a>
                    <a href="{{ route('tournaments.show', [$resolvedTournament, 'tab' => 'table']) }}" class="px-2.5 py-1 rounded-lg bg-slate-100 hover:bg-amber-500 hover:text-slate-950 dark:bg-white/5 dark:hover:bg-amber-500 text-slate-700 dark:text-slate-200 font-bold transition shrink-0">📊 Points Table</a>
                    <a href="{{ route('tournaments.show', [$resolvedTournament, 'tab' => 'stats']) }}" class="px-2.5 py-1 rounded-lg bg-slate-100 hover:bg-emerald-500 hover:text-slate-950 dark:bg-white/5 dark:hover:bg-emerald-500 text-slate-700 dark:text-slate-200 font-bold transition shrink-0">📈 Stats</a>
                    <a href="{{ route('tournaments.show', [$resolvedTournament, 'tab' => 'squads']) }}" class="px-2.5 py-1 rounded-lg bg-slate-100 hover:bg-sky-500 hover:text-slate-950 dark:bg-white/5 dark:hover:bg-sky-500 text-slate-700 dark:text-slate-200 font-bold transition shrink-0">👥 Squads</a>
                </div>
            </div>
        @endif

        <!-- ============================================== -->
        <!-- CRICHEROES GIANT MATCH BANNER & SCORES -->
        <!-- ============================================== -->
        <div class="bg-white dark:bg-[#131b2e] border border-slate-200 dark:border-white/10 rounded-3xl p-6 sm:p-8 shadow-sm dark:shadow-2xl relative overflow-hidden">
            <div class="flex flex-wrap items-center justify-between gap-2 pb-4 border-b border-slate-200 dark:border-white/10 text-xs">
                <div>
                    <span class="font-black text-rose-600 dark:text-rose-400 uppercase tracking-wider">{{ $match->tournament_name ?? 'Local Tournament' }}</span>
                    <span class="text-slate-500 dark:text-slate-400 ml-2">• {{ $match->total_overs }} Overs • {{ $match->ball_type }}</span>
                </div>
                <div>
                    @if($match->status === 'live')
                        <span class="px-3 py-1 rounded-full text-xs font-black bg-red-500/15 dark:bg-red-600/20 text-red-600 dark:text-red-400 border border-red-500/30 flex items-center gap-1.5 animate-pulse">
                            <span class="w-2 h-2 rounded-full bg-red-500"></span> LIVE
                        </span>
                    @elseif($match->status === 'completed')
                        <span class="px-3 py-1 rounded-full text-xs font-bold bg-emerald-500/15 dark:bg-emerald-600/20 text-emerald-700 dark:text-emerald-400 border border-emerald-500/30">
                            COMPLETED
                        </span>
                    @else
                        <span class="px-3 py-1 rounded-full text-xs font-bold bg-amber-500/15 dark:bg-amber-600/20 text-amber-700 dark:text-amber-400 border border-amber-500/30">
                            UPCOMING
                        </span>
                    @endif
                </div>
            </div>

            <!-- Teams Big Scores Row (Interactive Innings Switcher) -->
            <div class="grid grid-cols-1 md:grid-cols-2 gap-4 sm:gap-6 my-6">
                <!-- Team 1 Card (Clickable 1st Innings) -->
                <button type="button" 
                        @click="scorecardInning = 1"
                        class="p-4 sm:p-5 rounded-2xl border flex items-center justify-between text-left transition w-full cursor-pointer group"
                        :class="scorecardInning === 1 
                            ? 'bg-blue-50 dark:bg-blue-950/40 border-blue-500 ring-2 ring-blue-500/50 shadow-lg shadow-blue-500/15 dark:shadow-blue-500/20' 
                            : 'bg-slate-50 dark:bg-white/5 border-slate-200 dark:border-white/10 hover:bg-slate-100 dark:hover:bg-white/10 hover:border-slate-300 dark:hover:border-white/20 opacity-85 dark:opacity-70 hover:opacity-100'">
                    <div class="min-w-0 pr-3">
                        <div class="flex items-center gap-1.5 flex-wrap">
                            <span class="text-[10px] font-black uppercase tracking-wider px-2 py-0.5 rounded"
                                  :class="scorecardInning === 1 ? 'bg-blue-600 text-white' : 'bg-slate-200 dark:bg-white/10 text-blue-700 dark:text-blue-300'">
                                1st Innings
                            </span>
                            <span x-show="scorecardInning === 1" class="text-[10px] text-blue-600 dark:text-blue-400 font-bold flex items-center gap-1">
                                <span>🏏 Active</span>
                            </span>
                            <span x-show="scorecardInning !== 1" class="text-[10px] text-slate-500 dark:text-slate-400 group-hover:text-slate-900 dark:group-hover:text-white transition">
                                <span>Tap to view ➔</span>
                            </span>
                        </div>
                        <div class="font-extrabold text-slate-900 dark:text-white text-base sm:text-xl mt-1.5 truncate">{{ $match->team1_name }}</div>
                        <div class="text-xs text-slate-500 dark:text-slate-400 mt-1 font-mono">Overs: {{ $score1 ? $score1->formatted_overs : '0.0' }} / {{ $match->total_overs }}</div>
                    </div>
                    <div class="text-right shrink-0">
                        <div class="text-3xl sm:text-4xl font-black font-mono transition"
                             :class="scorecardInning === 1 ? 'text-slate-900 dark:text-white' : 'text-slate-500 dark:text-slate-300'">
                            {{ $score1 ? "{$score1->runs}/{$score1->wickets}" : '0/0' }}
                        </div>
                    </div>
                </button>

                <!-- Team 2 Card (Clickable 2nd Innings) -->
                <button type="button" 
                        @click="scorecardInning = 2"
                        class="p-4 sm:p-5 rounded-2xl border flex items-center justify-between text-left transition w-full cursor-pointer group"
                        :class="scorecardInning === 2 
                            ? 'bg-rose-50 dark:bg-rose-950/40 border-rose-500 ring-2 ring-rose-500/50 shadow-lg shadow-rose-500/15 dark:shadow-rose-500/20' 
                            : 'bg-slate-50 dark:bg-white/5 border-slate-200 dark:border-white/10 hover:bg-slate-100 dark:hover:bg-white/10 hover:border-slate-300 dark:hover:border-white/20 opacity-85 dark:opacity-70 hover:opacity-100'">
                    <div class="min-w-0 pr-3">
                        <div class="flex items-center gap-1.5 flex-wrap">
                            <span class="text-[10px] font-black uppercase tracking-wider px-2 py-0.5 rounded"
                                  :class="scorecardInning === 2 ? 'bg-rose-600 text-white' : 'bg-slate-200 dark:bg-white/10 text-rose-700 dark:text-rose-300'">
                                2nd Innings
                            </span>
                            <span x-show="scorecardInning === 2" class="text-[10px] text-rose-600 dark:text-rose-400 font-bold flex items-center gap-1">
                                <span>🎯 Active</span>
                            </span>
                            <span x-show="scorecardInning !== 2" class="text-[10px] text-slate-500 dark:text-slate-400 group-hover:text-slate-900 dark:group-hover:text-white transition">
                                <span>Tap to view ➔</span>
                            </span>
                        </div>
                        <div class="font-extrabold text-slate-900 dark:text-white text-base sm:text-xl mt-1.5 truncate">{{ $match->team2_name }}</div>
                        <div class="text-xs text-slate-500 dark:text-slate-400 mt-1 font-mono">Overs: {{ $score2 ? $score2->formatted_overs : '0.0' }} / {{ $match->total_overs }}</div>
                    </div>
                    <div class="text-right shrink-0">
                        <div class="text-3xl sm:text-4xl font-black font-mono transition"
                             :class="scorecardInning === 2 ? 'text-slate-900 dark:text-white' : 'text-slate-500 dark:text-slate-300'">
                            {{ $score2 ? "{$score2->runs}/{$score2->wickets}" : '0/0' }}
                        </div>
                    </div>
                </button>
            </div>

            <!-- Match Situation Strip -->
            <div class="pt-4 border-t border-slate-200 dark:border-white/10 flex flex-wrap items-center justify-between text-xs gap-3">
                <div class="font-bold text-amber-700 dark:text-amber-300 flex items-center gap-2">
                    <span>⚡</span>
                    <span>
                        @if(!empty($match->match_result))
                            {{ $match->match_result }}
                        @elseif($activeInningNum == 2)
                            {{ $match->team2_name }} need {{ max(0, (($score1->runs ?? 0) + 1) - ($score2->runs ?? 0)) }} runs to win (Target: {{ ($score1->runs ?? 0) + 1 }})
                        @elseif($isInning1Done)
                            1st Innings completed • {{ $match->team2_name }} need {{ ($score1->runs ?? 0) + 1 }} runs to win
                        @else
                            {{ $match->toss_decision ?: 'Match in progress' }}
                        @endif
                    </span>
                </div>
                <div class="text-slate-500 dark:text-slate-400 flex flex-wrap items-center gap-y-1 gap-x-2">
                    <span class="flex items-center gap-1">
                        <span>📍</span>
                        @if($match->ground_id)
                            <a href="{{ route('grounds.show', $match->ground_id) }}" class="text-emerald-600 dark:text-emerald-400 hover:text-emerald-500 dark:hover:text-emerald-300 font-bold hover:underline transition">
                                {{ $match->venue ?? 'Ground Venue' }} 🏟️
                            </a>
                        @else
                            <span>{{ $match->venue ?? 'Ground Venue' }}</span>
                        @endif
                    </span>

                    @if($match->umpire_id && $match->umpire)
                        <span class="text-slate-300 dark:text-white/20">•</span>
                        <span class="flex items-center gap-1">
                            <span>⚖️ Umpire:</span>
                            <a href="{{ route('umpires.show', $match->umpire_id) }}" class="text-indigo-600 dark:text-indigo-400 hover:text-indigo-500 dark:hover:text-indigo-300 font-bold hover:underline transition inline-flex items-center gap-1">
                                <span>{{ $match->umpire->name }}</span>
                                <span class="px-1.5 py-0.5 rounded-full bg-amber-500/15 dark:bg-amber-500/20 text-amber-700 dark:text-amber-300 text-[10px]">⭐ {{ number_format($match->umpire->rating, 1) }}</span>
                            </a>
                        </span>
                    @elseif(!empty($match->umpire_name))
                        <span class="text-slate-300 dark:text-white/20">•</span>
                        <span>⚖️ Umpire: <strong>{{ $match->umpire_name }}</strong></span>
                    @endif
                </div>
            </div>

            @if($match->player_of_match)
                <div class="mt-3 p-3 rounded-xl bg-emerald-500/10 border border-emerald-500/20 text-emerald-700 dark:text-emerald-300 text-xs font-bold flex items-center gap-2">
                    <span>🏆 Player of the Match:</span>
                    <span>{{ $match->player_of_match }}</span>
                </div>
            @endif

            @if($match->umpire_id && $match->umpire && $match->status === 'completed')
                <div class="mt-3 p-3.5 rounded-2xl bg-indigo-50 dark:bg-indigo-950/40 border border-indigo-200 dark:border-indigo-500/20 flex flex-col sm:flex-row sm:items-center justify-between gap-3 text-xs"
                     x-data="{
                        currentRating: {{ (float) ($match->umpire_rating ?: 0) }},
                        hoverRating: 0,
                        saving: false,
                        rated: {{ $match->umpire_rating ? 'true' : 'false' }},
                        async submitRating(val) {
                            this.saving = true;
                            try {
                                const res = await fetch('{{ route('matches.rate-umpire', $match) }}', {
                                    method: 'POST',
                                    headers: {
                                        'Content-Type': 'application/json',
                                        'X-CSRF-TOKEN': '{{ csrf_token() }}',
                                        'Accept': 'application/json'
                                    },
                                    body: JSON.stringify({ rating: val })
                                });
                                const data = await res.json();
                                if (data.status === 'success') {
                                    this.currentRating = val;
                                    this.rated = true;
                                }
                            } catch(e) {}
                            this.saving = false;
                        }
                     }">
                    <div class="flex items-center gap-2">
                        <span class="p-1.5 rounded-lg bg-indigo-600/15 dark:bg-indigo-600/30 text-indigo-700 dark:text-indigo-300">⚖️</span>
                        <div>
                            <span class="font-bold text-slate-900 dark:text-white block">Official Umpire: {{ $match->umpire->name }}</span>
                            <span class="text-[11px] text-slate-500 dark:text-slate-400" x-text="rated ? 'Thanks! You gave a ' + currentRating + '★ rating.' : 'Rate this match\'s umpiring performance'"></span>
                        </div>
                    </div>
                    <div class="flex items-center gap-1">
                        <template x-for="star in [1, 2, 3, 4, 5]" :key="star">
                            <button type="button"
                                    @mouseenter="hoverRating = star"
                                    @mouseleave="hoverRating = 0"
                                    @click="submitRating(star)"
                                    :disabled="saving"
                                    class="text-lg transition transform hover:scale-125 focus:outline-none"
                                    :class="(hoverRating || currentRating) >= star ? 'text-amber-400' : 'text-slate-300 dark:text-slate-600'">
                                ★
                            </button>
                        </template>
                        <span class="ml-1 text-[11px] font-bold text-amber-600 dark:text-amber-300" x-show="currentRating > 0" x-text="currentRating + ' / 5'"></span>
                    </div>
                </div>
            @endif
        </div>

        <!-- ============================================== -->
        <!-- MATCH VIDEOS & REPLAYS (TV SCOREBOARD & LOGO OVERLAY) -->
        <!-- ============================================== -->
        <div class="bg-white dark:bg-[#131b2e] border border-slate-200 dark:border-white/10 rounded-3xl p-5 sm:p-6 shadow-sm dark:shadow-2xl space-y-5" id="matchVideosSection">
            <!-- Header & Switcher Bar -->
            <div class="flex flex-wrap items-center justify-between gap-3 pb-3 border-b border-slate-200 dark:border-white/10">
                <div class="flex items-center gap-3">
                    <span class="text-2xl">🎬</span>
                    <div>
                        <div class="flex items-center gap-2">
                            <h3 class="text-base sm:text-lg font-black text-slate-900 dark:text-white">Match Videos & Replays</h3>
                            <span class="px-2.5 py-0.5 rounded-full bg-emerald-500/15 dark:bg-emerald-500/20 text-emerald-700 dark:text-emerald-400 font-mono text-xs font-bold border border-emerald-500/30" 
                                  x-text="matchVideos.length + ' Video' + (matchVideos.length === 1 ? '' : 's')"></span>
                        </div>
                        <p class="text-slate-500 dark:text-slate-400 text-xs mt-0.5">
                            Watch recorded match streams & highlights with TV scoreboard overlay and LiveCricket branding.
                        </p>
                    </div>
                </div>

                <div class="flex items-center gap-2">
                    <a href="{{ route('matches.broadcast', $match) }}" 
                       class="px-4 py-2 rounded-xl bg-gradient-to-r from-red-600 to-rose-600 hover:from-red-500 text-white font-extrabold text-xs transition flex items-center gap-2 shadow-lg shadow-red-600/30">
                        <span class="w-2 h-2 rounded-full bg-white animate-pulse"></span>
                        <span>{{ $isOwner ? '🔴 Broadcast Studio' : '📺 Live Broadcast' }}</span>
                    </a>
                    <button type="button" @click="streamOpen = !streamOpen" 
                            class="px-3 py-2 rounded-xl bg-slate-100 dark:bg-white/10 hover:bg-slate-200 dark:hover:bg-white/20 text-xs font-bold text-slate-700 dark:text-slate-300 transition">
                        <span x-text="streamOpen ? 'Hide 🔼' : 'Show Player 🔽'"></span>
                    </button>
                </div>
            </div>

            <div x-show="streamOpen" x-transition class="space-y-5">
                <!-- 1. Active Video Replay Player with TV Scoreboard Overlay & App Watermark -->
                <template x-if="activeVideoUrl">
                    <div id="scorecardReplayContainer" class="relative w-full aspect-video rounded-3xl overflow-hidden bg-black border border-white/10 shadow-2xl group">
                        <template x-if="getEmbedUrl(activeVideoUrl)">
                            <iframe :src="getEmbedUrl(activeVideoUrl)"
                                    class="w-full h-full border-0"
                                    allow="autoplay; encrypted-media; picture-in-picture"></iframe>
                        </template>
                        <template x-if="!getEmbedUrl(activeVideoUrl)">
                            <video id="scorecardMatchVideoPlayer" :src="fixVideoUrl(activeVideoUrl)" controls controlsList="nofullscreen" playsinline class="w-full h-full object-contain"></video>
                        </template>

                        <!-- App Logo & TV Replay Watermark Overlay -->
                        <div class="absolute top-3 left-3 z-10 flex items-center gap-2 px-3 py-1.5 rounded-full bg-slate-950/85 backdrop-blur-md border border-white/20 shadow-2xl pointer-events-none">
                            <span class="text-sm">🏏</span>
                            <span class="font-black text-xs text-white tracking-wider">LiveCricket</span>
                            <span class="px-1.5 py-0.5 rounded bg-red-600 text-white font-mono font-bold text-[9px] uppercase tracking-widest">REPLAY HD</span>
                        </div>

                        <!-- Video Title Badge -->
                        <div class="absolute top-3 right-3 z-10 px-3 py-1.5 rounded-full bg-slate-900/90 backdrop-blur-md border border-emerald-500/40 text-emerald-400 text-xs font-black flex items-center gap-2 pointer-events-none shadow-xl">
                            <span class="w-2 h-2 rounded-full bg-emerald-400"></span>
                            <span x-text="activeVideoTitle || '📼 MATCH REPLAY'"></span>
                        </div>

                        <!-- TV Scoreboard Overlay on Video Replay -->
                        <div x-show="showScoreboardOverlayOnVideo" 
                             class="absolute bottom-2 left-2 right-2 sm:bottom-3 sm:left-3 sm:right-3 z-10 p-1.5 sm:p-3 rounded-xl sm:rounded-2xl bg-slate-950/90 backdrop-blur-md border border-white/20 shadow-2xl flex items-center justify-between gap-1.5 sm:gap-2 pointer-events-auto">
                            <!-- Scoreboard Left: Teams & Runs -->
                            <div class="flex items-center gap-1.5 sm:gap-3 text-[11px] sm:text-sm font-black text-white min-w-0">
                                <span class="truncate max-w-[80px] sm:max-w-[110px]">{{ $match->team1_name }}</span>
                                <span class="px-1.5 sm:px-2 py-0.5 rounded bg-emerald-600 text-white font-mono text-[10px] sm:text-xs font-black shadow shrink-0" x-text="scoreRuns + '/' + scoreWickets"></span>
                                <span class="text-slate-400 text-[10px] sm:text-xs font-mono shrink-0" x-text="'(' + scoreOvers + ' ov)'"></span>
                                <span class="text-slate-500 font-bold text-[10px] sm:text-xs">vs</span>
                                <span class="text-slate-300 truncate max-w-[80px] sm:max-w-[110px]">{{ $match->team2_name }}</span>
                            </div>

                            <!-- Scoreboard Right: Batsmen / Bowler -->
                            <div class="hidden md:flex items-center gap-3 text-xs text-slate-300">
                                <template x-if="liveStriker">
                                    <div class="flex items-center gap-1">
                                        <span class="text-amber-400 font-bold">🏏 *<span x-text="liveStriker.player_name"></span></span>
                                        <span class="font-mono text-white" x-text="liveStriker.runs_scored + '(' + liveStriker.balls_faced + ')'"></span>
                                    </div>
                                </template>
                                <template x-if="liveBowler">
                                    <div class="flex items-center gap-1 border-l border-white/20 pl-3">
                                        <span class="text-rose-400 font-bold">🎯 <span x-text="liveBowler.player_name"></span></span>
                                        <span class="font-mono text-white" x-text="liveBowler.wickets_taken + '/' + liveBowler.runs_conceded"></span>
                                    </div>
                                </template>
                            </div>

                            <!-- Toggle Overlay & Container Fullscreen Buttons -->
                            <div class="flex items-center gap-1 shrink-0">
                                <button type="button" @click="const el = document.getElementById('scorecardReplayContainer'); if (!el) return; const fs = document.fullscreenElement || document.webkitFullscreenElement; if (!fs) { (el.requestFullscreen || el.webkitRequestFullscreen)?.call(el); } else { (document.exitFullscreen || document.webkitExitFullscreen)?.call(document); }"
                                        class="text-[9px] sm:text-[10px] px-2 py-1 rounded-lg bg-indigo-600/80 hover:bg-indigo-500 text-white font-bold shrink-0"
                                        title="Fullscreen with TV Scoreboard">
                                    ⛶ Fullscreen
                                </button>
                                <button type="button" @click="showScoreboardOverlayOnVideo = false" 
                                        class="text-[9px] sm:text-[10px] px-2 py-1 rounded-lg bg-white/10 hover:bg-white/20 text-slate-300 font-bold shrink-0">
                                    ✕ Hide
                                </button>
                            </div>
                        </div>

                        <!-- Button to Re-Show Scoreboard Overlay if hidden -->
                        <div x-show="!showScoreboardOverlayOnVideo" 
                             class="absolute bottom-2 right-2 sm:bottom-3 sm:right-3 z-10 pointer-events-auto">
                            <button type="button" @click="showScoreboardOverlayOnVideo = true" 
                                    class="px-2.5 sm:px-3 py-1 sm:py-1.5 rounded-full bg-slate-900/90 text-white text-[10px] sm:text-xs font-bold border border-white/20 shadow-xl backdrop-blur-md hover:bg-slate-800 flex items-center gap-1.5">
                                <span>📊 Show TV Scoreboard</span>
                            </button>
                        </div>
                    </div>
                </template>

                <!-- YouTube / External Stream Fallback if no direct video is active -->
                <template x-if="!activeVideoUrl && '{{ $match->embed_stream_url ?? '' }}'">
                    <div class="relative w-full aspect-video rounded-3xl overflow-hidden bg-black border border-white/10 shadow-2xl">
                        <iframe src="{{ $match->embed_stream_url }}" 
                                class="w-full h-full border-0" 
                                allow="accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture; web-share" 
                                allowfullscreen></iframe>
                    </div>
                </template>

                <!-- 2. Match Videos Gallery Grid -->
                <template x-if="matchVideos.length > 0">
                    <div class="space-y-3">
                        <div class="text-xs font-black uppercase text-slate-500 dark:text-slate-400 tracking-wider">
                            Recorded Match Videos & Clips (<span x-text="matchVideos.length"></span>)
                        </div>

                        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-4">
                            <template x-for="(video, index) in matchVideos" :key="video.id || index">
                                <div class="rounded-2xl border transition duration-200 overflow-hidden flex flex-col justify-between"
                                     :class="activeVideoUrl === video.url ? 'bg-indigo-50 dark:bg-indigo-950/40 border-indigo-500/50 shadow-lg ring-1 ring-indigo-500/50' : 'bg-slate-50 dark:bg-white/5 border-slate-200 dark:border-white/10 hover:border-slate-300 dark:hover:border-white/20'">
                                    
                                    <!-- Video Header Info -->
                                    <div class="p-3.5 space-y-2">
                                        <div class="flex items-start justify-between gap-2">
                                            <div class="flex items-center gap-2">
                                                <div class="w-8 h-8 rounded-xl bg-red-500/15 dark:bg-red-600/20 border border-red-500/30 flex items-center justify-center text-base shrink-0">
                                                    📹
                                                </div>
                                                <div>
                                                    <h4 class="font-extrabold text-sm text-slate-900 dark:text-white line-clamp-1" x-text="video.title || ('Video #' + (index + 1))"></h4>
                                                    <span class="text-[10px] text-slate-500 dark:text-slate-400 block font-mono" x-text="video.created_at || 'Recorded'"></span>
                                                </div>
                                            </div>

                                            <span class="px-2 py-0.5 rounded-full text-[10px] font-black uppercase"
                                                  :class="activeVideoUrl === video.url ? 'bg-emerald-500 text-slate-950' : 'bg-slate-200 dark:bg-white/10 text-slate-700 dark:text-slate-300'"
                                                  x-text="activeVideoUrl === video.url ? 'Playing' : (video.duration || 'Replay')"></span>
                                        </div>

                                        <!-- Score Snapshot pill -->
                                        <template x-if="video.score_snapshot">
                                            <div class="px-2.5 py-1 rounded-xl bg-white dark:bg-black/40 border border-slate-200 dark:border-white/5 text-[11px] font-mono text-amber-700 dark:text-amber-300 truncate">
                                                <span class="text-slate-500 dark:text-slate-400">Score:</span>
                                                <span class="font-bold ml-1" x-text="video.score_snapshot"></span>
                                            </div>
                                        </template>

                                        <div class="flex items-center justify-between text-[10px] text-slate-500 dark:text-slate-400 font-mono pt-1">
                                            <span x-text="'Size: ' + (video.file_size || 'Cloud Stream')"></span>
                                            <span class="text-emerald-600 dark:text-emerald-400 flex items-center gap-1 font-bold">
                                                <span class="w-1.5 h-1.5 rounded-full bg-emerald-500 dark:bg-emerald-400"></span>
                                                <span>TV Scoreboard + Logo</span>
                                            </span>
                                        </div>
                                    </div>

                                    <!-- Video Card Actions -->
                                    <div class="p-3 bg-slate-100/70 dark:bg-white/5 border-t border-slate-200 dark:border-white/5 flex items-center justify-between gap-2">
                                        <button type="button" @click="selectAndPlayVideo(video)"
                                                class="flex-1 py-2 px-3 rounded-xl bg-gradient-to-r from-emerald-600 to-teal-600 hover:from-emerald-500 text-white font-extrabold text-xs shadow-md transition flex items-center justify-center gap-1.5">
                                            <span>▶</span>
                                            <span x-text="activeVideoUrl === video.url ? 'Watching Now' : 'Watch Replay'"></span>
                                        </button>

                                        <a :href="fixVideoUrl(video.url)" :download="'Match_{{ $match->id }}_video_' + (video.id || index) + '.webm'" target="_blank"
                                           class="py-2 px-3 rounded-xl bg-white dark:bg-white/10 hover:bg-slate-200 dark:hover:bg-white/20 text-slate-700 dark:text-slate-200 hover:text-slate-900 dark:hover:text-white font-bold text-xs transition flex items-center justify-center border border-slate-200 dark:border-transparent" title="Download video to gallery">
                                            <span>📥</span>
                                        </a>

                                        @if($isOwner)
                                            <button type="button" @click="deleteMatchVideo(video)" :disabled="videoDeletingId === video.id"
                                                    class="py-2 px-3 rounded-xl bg-rose-500/15 dark:bg-rose-600/20 hover:bg-rose-500/30 dark:hover:bg-rose-600/40 border border-rose-500/40 text-rose-700 dark:text-rose-300 hover:text-rose-900 dark:hover:text-rose-100 font-bold text-xs transition flex items-center justify-center gap-1" title="Delete video (Organizer Only)">
                                                <template x-if="videoDeletingId === video.id">
                                                    <span class="w-3.5 h-3.5 rounded-full border-2 border-rose-400 border-t-transparent animate-spin"></span>
                                                </template>
                                                <template x-if="videoDeletingId !== video.id">
                                                    <span>🗑️</span>
                                                </template>
                                            </button>
                                        @endif
                                    </div>
                                </div>
                            </template>
                        </div>
                    </div>
                </template>

                <!-- Empty State (No videos recorded yet) -->
                <template x-if="matchVideos.length === 0 && !activeVideoUrl && !'{{ $match->embed_stream_url ?? '' }}'">
                    <div class="py-8 text-center space-y-3 border border-dashed border-slate-300 dark:border-white/10 rounded-2xl bg-slate-50 dark:bg-black/20 p-6">
                        <div class="text-4xl">📹</div>
                        <div class="text-sm font-bold text-slate-900 dark:text-white">No Match Videos Recorded Yet</div>
                        <p class="text-xs text-slate-500 dark:text-slate-400 max-w-sm mx-auto">
                            @if($isOwner)
                                Go live with your phone camera in Broadcast Studio. When you finish broadcasting, the video recording will automatically be saved here with TV scoreboard overlay!
                            @else
                                When the match organizer starts broadcasting or uploads match highlights, videos will appear here with live TV scoreboard.
                            @endif
                        </p>
                        <a href="{{ route('matches.broadcast', $match) }}"
                           class="inline-flex items-center gap-2 px-5 py-2.5 rounded-2xl bg-gradient-to-r from-red-600 to-rose-600 hover:from-red-500 text-white font-black text-xs uppercase tracking-wider shadow-lg shadow-red-600/30 transition">
                            <span class="w-2 h-2 rounded-full bg-white animate-pulse"></span>
                            <span>{{ $isOwner ? '🔴 Go to Broadcast Studio' : '📺 Watch Broadcast' }}</span>
                        </a>
                    </div>
                </template>
            </div>
        </div>

        <!-- ============================================================== -->
        <!-- CRICHEROES AUTHENTIC LIVE SCORING ARENA (PITCH & KEYPAD) -->
        <!-- ============================================================== -->
        @if($isOwner)
            <div class="bg-white dark:bg-[#131b2e] border-2 border-emerald-500/30 rounded-3xl p-4 sm:p-8 shadow-sm dark:shadow-2xl space-y-5 sm:space-y-6 relative overflow-hidden">
                <!-- Top Status Header -->
                <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 pb-4 border-b border-slate-200 dark:border-white/10">
                    <div class="flex items-center gap-3">
                        <div class="w-10 h-10 rounded-xl bg-emerald-600 text-white font-black text-xl flex items-center justify-center shadow-lg shadow-emerald-600/30">
                            🏏
                        </div>
                        <div>
                            <span class="text-[10px] font-black uppercase text-emerald-600 dark:text-emerald-400 tracking-wider flex items-center gap-1.5">
                                <span class="w-2 h-2 rounded-full bg-emerald-500 dark:bg-emerald-400 animate-pulse"></span>
                                CRICHEROES LIVE BALL-BY-BALL SCORER
                            </span>
                            <h3 class="font-black text-xl text-slate-900 dark:text-white mt-0.5">
                                {{ $activeBattingTeam }} Batting
                            </h3>
                        </div>
                    </div>

                    <div class="flex flex-wrap items-center gap-2">
                        <button type="button" @click="openOpenersModal()"
                                class="min-h-11 px-3 py-2 rounded-xl bg-slate-100 dark:bg-white/10 hover:bg-slate-200 dark:hover:bg-white/20 text-xs font-bold text-slate-800 dark:text-slate-200 transition flex items-center gap-1.5">
                            <span>🏏 Change Lineup / Openers</span>
                        </button>
                        <button type="button" @click="recordBallAction('undo')" :disabled="isProcessingBall"
                                class="min-h-11 px-3 py-2 rounded-xl bg-rose-500/15 dark:bg-rose-600/20 hover:bg-rose-500/25 dark:hover:bg-rose-600/30 disabled:opacity-50 text-rose-700 dark:text-rose-300 border border-rose-500/30 text-xs font-bold transition flex items-center gap-1">
                            <span>↩️ Undo Last Ball</span>
                        </button>
                    </div>
                </div>

                <div class="flex flex-wrap items-center justify-between gap-2 rounded-2xl border border-emerald-500/20 bg-emerald-500/5 px-3 py-2.5">
                    <div class="flex items-center gap-2 text-xs">
                        <span class="h-2 w-2 rounded-full" :class="isProcessingBall ? 'bg-amber-400 animate-pulse' : 'bg-emerald-500 dark:bg-emerald-400'"></span>
                        <span class="font-bold text-slate-700 dark:text-slate-200" x-text="isProcessingBall ? 'Saving ball… please wait' : 'Ready to score' "></span>
                    </div>
                    <div class="font-mono text-sm font-black text-amber-600 dark:text-amber-300" x-text="scoreRuns + '/' + scoreWickets + '  •  ' + scoreOvers + ' ov'"></div>
                </div>

                <!-- CricHeroes 22-Yards Active Pitch & Crease View -->
                <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                    <!-- Striker (On Strike) -->
                    <div class="p-4 rounded-2xl bg-gradient-to-br from-emerald-50 via-white to-slate-50 dark:from-emerald-950/40 dark:via-slate-900 dark:to-slate-950 border-2 border-emerald-500/50 shadow-sm dark:shadow-lg relative">
                        <div class="flex items-center justify-between text-[11px] mb-1">
                            <span class="px-2 py-0.5 rounded-md bg-emerald-600 text-white font-black uppercase text-[9px] flex items-center gap-1 shadow-sm">
                                <span>🏏 ON STRIKE</span>
                            </span>
                            <button type="button" @click="openOpenersModal()"
                                    class="px-2 py-0.5 rounded bg-emerald-500/15 dark:bg-emerald-600/30 hover:bg-emerald-500/25 text-emerald-700 dark:text-emerald-300 text-[10px] font-bold transition">
                                Change 🔄
                            </button>
                        </div>
                        <button type="button" 
                             @click="liveStriker && openCareerModal(liveStriker.id)"
                             title="View Career Profile"
                             class="font-black text-slate-900 dark:text-white hover:text-emerald-600 dark:hover:text-emerald-400 text-base sm:text-lg truncate mt-1 text-left block w-full transition cursor-pointer" 
                             x-text="liveStriker ? liveStriker.player_name : 'Select Striker'"></button>
                        <div class="mt-2 text-xs font-mono flex items-baseline justify-between">
                            <span class="text-xl font-black text-amber-600 dark:text-amber-300" 
                                  x-text="liveStriker ? (liveStriker.runs_scored + '*' ) : '0*'"></span>
                            <span class="text-slate-500 dark:text-slate-400" 
                                  x-text="liveStriker ? ('(' + liveStriker.balls_faced + 'b) • ' + liveStriker.fours + 'x4 ' + liveStriker.sixes + 'x6') : '(0b)'"></span>
                        </div>
                        <div class="text-[10px] text-slate-500 dark:text-slate-400 mt-1 flex justify-between">
                            <span>SR: <b class="text-slate-800 dark:text-slate-200" x-text="liveStriker && liveStriker.balls_faced > 0 ? ((liveStriker.runs_scored / liveStriker.balls_faced) * 100).toFixed(1) : '0.0'"></b></span>
                            <button type="button" @click="openPlayerModal(liveStriker)" x-show="liveStriker" class="text-emerald-600 dark:text-emerald-400 hover:underline">Edit ✏️</button>
                        </div>
                    </div>

                    <!-- Non-Striker (Runner End) -->
                    <div class="p-4 rounded-2xl bg-slate-50 dark:bg-slate-900 border border-slate-200 dark:border-white/10 shadow-sm dark:shadow-lg relative">
                        <div class="flex items-center justify-between text-[11px] mb-1 gap-1">
                            <span class="px-2 py-0.5 rounded-md bg-slate-200 dark:bg-white/10 text-slate-700 dark:text-slate-300 font-bold uppercase text-[9px]">
                                NON-STRIKER
                            </span>
                            <div class="flex items-center gap-1">
                                <button type="button" @click="openOpenersModal()"
                                        class="px-2 py-0.5 rounded bg-slate-200/80 dark:bg-white/10 hover:bg-slate-300 dark:hover:bg-white/20 text-slate-700 dark:text-slate-200 text-[10px] font-bold transition">
                                    Change 🔄
                                </button>
                                <!-- Swap Strike Button -->
                                <button type="button" @click="recordBallAction('swap_strike')" 
                                        class="px-2 py-0.5 rounded bg-blue-500/15 dark:bg-blue-600/30 hover:bg-blue-500/25 dark:hover:bg-blue-600/50 text-blue-700 dark:text-blue-300 text-[10px] font-bold transition flex items-center gap-1">
                                    <span>🔄 Swap</span>
                                </button>
                            </div>
                        </div>
                        <button type="button" 
                             @click="liveNonStriker && openCareerModal(liveNonStriker.id)"
                             title="View Career Profile"
                             class="font-black text-slate-900 dark:text-white hover:text-blue-600 dark:hover:text-blue-400 text-base sm:text-lg truncate mt-1 text-left block w-full transition cursor-pointer" 
                             x-text="liveNonStriker ? liveNonStriker.player_name : 'Select Non-Striker'"></button>
                        <div class="mt-2 text-xs font-mono flex items-baseline justify-between">
                            <span class="text-xl font-black text-slate-800 dark:text-slate-200" 
                                  x-text="liveNonStriker ? liveNonStriker.runs_scored : '0'"></span>
                            <span class="text-slate-500 dark:text-slate-400" 
                                  x-text="liveNonStriker ? ('(' + liveNonStriker.balls_faced + 'b) • ' + liveNonStriker.fours + 'x4 ' + liveNonStriker.sixes + 'x6') : '(0b)'"></span>
                        </div>
                        <div class="text-[10px] text-slate-500 dark:text-slate-400 mt-1 flex justify-between">
                            <span>SR: <b class="text-slate-800 dark:text-slate-200" x-text="liveNonStriker && liveNonStriker.balls_faced > 0 ? ((liveNonStriker.runs_scored / liveNonStriker.balls_faced) * 100).toFixed(1) : '0.0'"></b></span>
                            <button type="button" @click="openPlayerModal(liveNonStriker)" x-show="liveNonStriker" class="text-blue-600 dark:text-blue-400 hover:underline">Edit ✏️</button>
                        </div>
                    </div>

                    <!-- Active Bowler -->
                    <div class="p-4 rounded-2xl shadow-sm dark:shadow-lg relative transition"
                         :class="(!liveBowler || !liveBowler.id || needsNewBowler) ? 'bg-amber-50 dark:bg-amber-950/40 border-2 border-amber-500 shadow-amber-500/20 animate-pulse' : 'bg-slate-50 dark:bg-slate-900 border border-rose-500/30'">
                        <div class="flex items-center justify-between text-[11px] mb-1">
                            <span class="px-2 py-0.5 rounded-md text-white font-black uppercase text-[9px] flex items-center gap-1 shadow-sm"
                                  :class="(!liveBowler || !liveBowler.id || needsNewBowler) ? 'bg-amber-600' : 'bg-rose-600'">
                                <span>🎯 BOWLER</span>
                            </span>
                            <button type="button" @click="bowlerModalOpen = true" 
                                    class="px-2.5 py-1 rounded text-[10px] font-bold transition flex items-center gap-1"
                                    :class="(!liveBowler || !liveBowler.id) ? 'bg-amber-500 text-slate-950 font-black shadow-md' : 'bg-rose-500/15 dark:bg-rose-600/30 hover:bg-rose-500/25 dark:hover:bg-rose-600/50 text-rose-700 dark:text-rose-300'">
                                <span x-text="(!liveBowler || !liveBowler.id) ? '+ Select Bowler ⚠️' : (needsNewBowler ? 'New Bowler 🎯' : 'Change 🔄')"></span>
                            </button>
                        </div>
                        <button type="button" 
                             @click="(!liveBowler || !liveBowler.id || needsNewBowler) ? (bowlerModalOpen = true) : openCareerModal(liveBowler.id)"
                             title="View Career Profile"
                             class="font-black text-slate-900 dark:text-white hover:text-rose-600 dark:hover:text-rose-400 text-base sm:text-lg truncate mt-1 text-left block w-full transition cursor-pointer" 
                             x-text="liveBowler ? liveBowler.player_name : '⚠️ Tap to Select Bowler'"></button>
                        <div class="mt-2 text-xs font-mono flex items-baseline justify-between">
                            <span class="text-xl font-black text-rose-600 dark:text-rose-400" 
                                  x-text="liveBowler ? (liveBowler.wickets_taken + '/' + liveBowler.runs_conceded) : '0/0'"></span>
                            <span class="text-slate-500 dark:text-slate-400" 
                                  x-text="liveBowler ? ('(' + (liveBowler.overs_bowled || '0.0') + ' ov)') : '(0.0 ov)'"></span>
                        </div>
                        <div class="text-[10px] text-slate-500 dark:text-slate-400 mt-1 flex justify-between">
                            <span>M: <b class="text-slate-800 dark:text-slate-200" x-text="liveBowler ? liveBowler.maidens : 0"></b></span>
                            <button type="button" @click="openPlayerModal(liveBowler)" x-show="liveBowler" class="text-rose-600 dark:text-rose-400 hover:underline">Edit ✏️</button>
                        </div>
                    </div>
                </div>

                <!-- CricHeroes Current Over Timeline (Circles) -->
                <div class="p-4 rounded-2xl bg-slate-100 dark:bg-black/40 border border-slate-200 dark:border-white/10 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                    <div class="flex items-center gap-2">
                        <span class="text-xs font-black uppercase text-slate-500 dark:text-slate-400 tracking-wider">THIS OVER:</span>
                        <div class="flex items-center gap-2 flex-wrap">
                            <template x-if="thisOverBalls.length === 0">
                                <span class="text-xs text-slate-500 italic">No balls bowled in this over yet.</span>
                            </template>
                            <template x-for="(ball, idx) in thisOverBalls" :key="idx">
                                <div class="w-8 h-8 rounded-full flex items-center justify-center font-black text-xs font-mono shadow-sm dark:shadow-md border"
                                     :class="{
                                         'bg-rose-600 text-white border-rose-400 animate-bounce': ball === 'W',
                                         'bg-purple-600 text-white border-purple-400': ball === '6',
                                         'bg-blue-600 text-white border-blue-400': ball === '4',
                                         'bg-amber-600 text-white border-amber-400 text-[10px]': ball.includes('WD') || ball.includes('NB'),
                                         'bg-slate-200 dark:bg-slate-800 text-slate-700 dark:text-slate-300 border-slate-300 dark:border-white/10': ball === '0',
                                         'bg-slate-300 dark:bg-slate-700 text-slate-900 dark:text-white border-slate-400 dark:border-white/20': ball !== '0' && ball !== '4' && ball !== '6' && ball !== 'W' && !ball.includes('WD') && !ball.includes('NB')
                                     }">
                                    <span x-text="ball"></span>
                                </div>
                            </template>
                        </div>
                    </div>

                    <div class="text-xs font-mono text-right flex items-center justify-end gap-3">
                        <span class="text-slate-500 dark:text-slate-400">Total: <b class="text-slate-900 dark:text-white" x-text="scoreRuns + '/' + scoreWickets"></b></span>
                        <span class="px-2.5 py-1 rounded-lg bg-white dark:bg-white/10 border border-slate-200 dark:border-transparent text-amber-700 dark:text-amber-300 font-bold">Over: <span x-text="scoreOvers"></span></span>
                    </div>
                </div>

                @if($isMatchDone)
                    <!-- Match Completed Trophy Card -->
                    <div class="p-6 sm:p-8 rounded-2xl bg-gradient-to-r from-amber-500/15 via-purple-500/15 to-emerald-500/15 border-2 border-amber-500/40 text-center space-y-3 shadow-sm dark:shadow-2xl">
                        <div class="inline-flex items-center justify-center w-16 h-16 rounded-full bg-amber-500/20 text-amber-600 dark:text-amber-300 text-3xl mb-1 shadow-inner">
                            🏆
                        </div>
                        <h3 class="text-xl sm:text-2xl font-black text-slate-900 dark:text-white tracking-wide">MATCH COMPLETED</h3>
                        <p class="text-base sm:text-lg font-bold text-amber-700 dark:text-amber-300">{{ $match->match_result ?: 'Match Finished' }}</p>
                        <div class="pt-2 flex flex-wrap items-center justify-center gap-3">
                            <span class="px-3.5 py-1.5 rounded-full bg-slate-100 dark:bg-white/10 text-slate-700 dark:text-slate-300 text-xs font-semibold">Total Overs: {{ $match->total_overs }}</span>
                            <span class="px-3.5 py-1.5 rounded-full bg-emerald-500/15 dark:bg-emerald-500/20 text-emerald-700 dark:text-emerald-300 text-xs font-bold border border-emerald-500/30">Official Result Recorded</span>
                        </div>
                        @if($isOwner)
                            <div class="pt-3">
                                <form method="POST" action="{{ route('matches.rematch', $match) }}" onsubmit="return confirm('Start a fresh Rematch with identical squads? 🏏');">
                                    @csrf
                                    <button type="submit" 
                                            class="px-6 py-3 rounded-2xl bg-gradient-to-r from-emerald-500 to-teal-600 hover:from-emerald-400 hover:to-teal-500 active:scale-95 text-slate-950 font-black text-xs sm:text-sm uppercase tracking-wider shadow-xl shadow-emerald-500/25 transition inline-flex items-center gap-2">
                                        <span>Start Rematch (Same Squads) 🔁</span>
                                    </button>
                                </form>
                                <p class="text-[11px] text-slate-500 dark:text-slate-400 mt-1.5">No need to re-select players. A fresh match starts immediately with both squads ready.</p>
                            </div>
                        @endif
                    </div>
                @elseif($activeInningNum == 1 && $isInning1Done)
                    <!-- Innings 1 Break Card with Target & Start 2nd Innings button -->
                    <div class="p-6 sm:p-8 rounded-2xl bg-gradient-to-r from-blue-50 via-indigo-50 to-slate-50 dark:from-blue-900/40 dark:via-indigo-900/40 dark:to-slate-800/80 border-2 border-blue-500/50 text-center space-y-4 shadow-sm dark:shadow-2xl">
                        <div class="flex items-center justify-center gap-2">
                            <span class="px-3.5 py-1.5 rounded-full bg-blue-500/15 dark:bg-blue-500/20 text-blue-700 dark:text-blue-300 border border-blue-400/30 text-xs font-black uppercase tracking-wider">
                                🔔 1st Innings Completed ({{ $score1 ? $score1->formatted_overs : '0.0' }} / {{ $match->total_overs }} Ov)
                            </span>
                        </div>

                        <div>
                            <div class="text-xs uppercase font-bold text-slate-500 dark:text-slate-400">{{ $match->team1_name }} Final Score</div>
                            <div class="text-3xl sm:text-4xl font-black font-mono text-slate-900 dark:text-white mt-1">
                                {{ $score1->runs ?? 0 }}/{{ $score1->wickets ?? 0 }}
                                <span class="text-sm sm:text-base font-sans font-normal text-slate-500 dark:text-slate-400">({{ $score1 ? $score1->formatted_overs : '0.0' }} ov)</span>
                            </div>
                        </div>

                        <div class="p-4 rounded-xl bg-white dark:bg-black/40 border border-slate-200 dark:border-white/10 inline-block px-8">
                            <div class="text-xs text-slate-500 dark:text-slate-400 font-bold uppercase tracking-wider">Target for {{ $match->team2_name }}</div>
                            <div class="text-2xl sm:text-3xl font-black text-amber-600 dark:text-amber-400 font-mono mt-1">
                                {{ ($score1->runs ?? 0) + 1 }} runs in {{ $match->total_overs }} overs
                            </div>
                        </div>

                        <div class="pt-2">
                            <button type="button" 
                                    @click="recordBallAction('switch_innings')"
                                    :disabled="isProcessingBall"
                                    class="w-full sm:w-auto px-8 py-3.5 rounded-2xl bg-gradient-to-r from-emerald-500 to-teal-600 hover:from-emerald-400 hover:to-teal-500 active:scale-95 text-slate-950 font-black text-sm uppercase tracking-wider shadow-xl shadow-emerald-500/25 transition inline-flex items-center justify-center gap-2">
                                <span>Start 2nd Innings</span>
                                <span class="text-lg">➔</span>
                            </button>
                            <p class="text-xs text-slate-500 dark:text-slate-400 mt-2">Click to start {{ $match->team2_name }}'s batting and scorecard.</p>
                        </div>
                    </div>
                @else
                    <!-- CricHeroes Signature Scorer Touch Keypad -->
                    <div class="space-y-3">
                    <!-- Missing Bowler Warning Banner -->
                    <div x-cloak x-show="!liveBowler || !liveBowler.id" 
                         @click="bowlerModalOpen = true"
                         class="cursor-pointer p-3.5 rounded-2xl bg-gradient-to-r from-amber-500/20 to-rose-500/20 dark:from-amber-600/30 dark:to-rose-600/30 border-2 border-amber-500 text-amber-900 dark:text-amber-200 text-xs font-bold flex items-center justify-between hover:brightness-105 transition shadow-lg shadow-amber-500/20">
                        <div class="flex items-center gap-2.5">
                            <span class="text-xl animate-bounce">⚠️</span>
                            <div>
                                <div class="text-slate-900 dark:text-white font-black text-sm">Bowler Not Selected!</div>
                                <div class="text-amber-800 dark:text-amber-300/80 text-[11px]">Cannot score ball without a bowler. Click here to select a bowler.</div>
                            </div>
                        </div>
                        <span class="px-3.5 py-1.5 rounded-xl bg-amber-500 text-slate-950 font-black text-xs shadow-md">Select Bowler 🎯</span>
                    </div>

                    <!-- Over Complete Bowler Banner -->
                    <div x-cloak x-show="needsNewBowler" 
                         @click="bowlerModalOpen = true"
                         class="cursor-pointer p-3.5 rounded-2xl bg-gradient-to-r from-blue-500/15 to-indigo-500/15 dark:from-blue-600/30 dark:to-indigo-600/30 border-2 border-blue-500 text-blue-900 dark:text-blue-200 text-xs font-bold flex items-center justify-between hover:brightness-105 transition shadow-lg shadow-blue-500/20">
                        <div class="flex items-center gap-2.5">
                            <span class="text-xl animate-bounce">🎯</span>
                            <div>
                                <div class="text-slate-900 dark:text-white font-black text-sm">Over Complete! Select Next Bowler</div>
                                <div class="text-blue-700 dark:text-blue-200/80 text-[11px]">Select a bowler from the bowling squad for the next over.</div>
                            </div>
                        </div>
                        <span class="px-3.5 py-1.5 rounded-xl bg-blue-600 dark:bg-blue-500 text-white font-black text-xs shadow-md">Choose Bowler 🎯</span>
                    </div>

                    <div class="text-[11px] font-black uppercase text-slate-500 dark:text-slate-400 tracking-wider">
                        TAP TO RECORD BALL (AUTO ROTATES STRIKE & ADVANCES OVERS)
                    </div>

                    <!-- Shot Direction & Commentary Preset Selector -->
                    <div class="p-3 rounded-2xl bg-slate-50 dark:bg-black/40 border border-slate-200 dark:border-white/10 space-y-2">
                        <div class="flex items-center justify-between text-[11px]">
                            <div class="flex items-center gap-1.5 font-bold text-slate-700 dark:text-slate-300">
                                <span>🎙️ Shot Commentary:</span>
                                <span class="text-amber-600 dark:text-amber-400 font-mono font-bold" x-text="selectedShot ? ('[' + selectedShotLabel() + ']') : '[Auto Smart AI ⚡]'"></span>
                            </div>
                            <button type="button" @click="showCustomCommentaryInput = !showCustomCommentaryInput"
                                    class="text-[10px] text-blue-600 dark:text-blue-400 hover:text-blue-500 dark:hover:text-blue-300 font-bold flex items-center gap-1 transition">
                                <span x-text="showCustomCommentaryInput ? '✕ Hide Note' : '✍️ Custom Note'"></span>
                            </button>
                        </div>

                        <!-- 1-Click Shot Direction Chips -->
                        <div class="flex items-center gap-1.5 overflow-x-auto pb-1 text-[11px] scrollbar-none font-medium">
                            <button type="button" @click="selectedShot = ''"
                                    :class="selectedShot === '' ? 'bg-amber-500 text-slate-950 font-black shadow-md shadow-amber-500/30' : 'bg-white dark:bg-white/5 hover:bg-slate-200 dark:hover:bg-white/10 text-slate-600 dark:text-slate-400 border border-slate-200 dark:border-transparent'"
                                    class="px-2.5 py-1 rounded-lg shrink-0 transition text-xs">
                                ⚡ Auto
                            </button>
                            <button type="button" @click="selectedShot = (selectedShot === 'cover' ? '' : 'cover')"
                                    :class="selectedShot === 'cover' ? 'bg-emerald-500 text-slate-950 font-black shadow-md shadow-emerald-500/30' : 'bg-white dark:bg-white/5 hover:bg-slate-200 dark:hover:bg-white/10 text-slate-700 dark:text-slate-300 border border-slate-200 dark:border-transparent'"
                                    class="px-2.5 py-1 rounded-lg shrink-0 transition">
                                🏏 Cover Drive
                            </button>
                            <button type="button" @click="selectedShot = (selectedShot === 'cut' ? '' : 'cut')"
                                    :class="selectedShot === 'cut' ? 'bg-emerald-500 text-slate-950 font-black shadow-md shadow-emerald-500/30' : 'bg-white dark:bg-white/5 hover:bg-slate-200 dark:hover:bg-white/10 text-slate-700 dark:text-slate-300 border border-slate-200 dark:border-transparent'"
                                    class="px-2.5 py-1 rounded-lg shrink-0 transition">
                                ⚡ Square Cut
                            </button>
                            <button type="button" @click="selectedShot = (selectedShot === 'pull' ? '' : 'pull')"
                                    :class="selectedShot === 'pull' ? 'bg-emerald-500 text-slate-950 font-black shadow-md shadow-emerald-500/30' : 'bg-white dark:bg-white/5 hover:bg-slate-200 dark:hover:bg-white/10 text-slate-700 dark:text-slate-300 border border-slate-200 dark:border-transparent'"
                                    class="px-2.5 py-1 rounded-lg shrink-0 transition">
                                💥 Pull Shot
                            </button>
                            <button type="button" @click="selectedShot = (selectedShot === 'straight' ? '' : 'straight')"
                                    :class="selectedShot === 'straight' ? 'bg-emerald-500 text-slate-950 font-black shadow-md shadow-emerald-500/30' : 'bg-white dark:bg-white/5 hover:bg-slate-200 dark:hover:bg-white/10 text-slate-700 dark:text-slate-300 border border-slate-200 dark:border-transparent'"
                                    class="px-2.5 py-1 rounded-lg shrink-0 transition">
                                🎯 Straight Drive
                            </button>
                            <button type="button" @click="selectedShot = (selectedShot === 'midwicket' ? '' : 'midwicket')"
                                    :class="selectedShot === 'midwicket' ? 'bg-emerald-500 text-slate-950 font-black shadow-md shadow-emerald-500/30' : 'bg-white dark:bg-white/5 hover:bg-slate-200 dark:hover:bg-white/10 text-slate-700 dark:text-slate-300 border border-slate-200 dark:border-transparent'"
                                    class="px-2.5 py-1 rounded-lg shrink-0 transition">
                                🔄 Mid-Wicket
                            </button>
                            <button type="button" @click="selectedShot = (selectedShot === 'sweep' ? '' : 'sweep')"
                                    :class="selectedShot === 'sweep' ? 'bg-emerald-500 text-slate-950 font-black shadow-md shadow-emerald-500/30' : 'bg-white dark:bg-white/5 hover:bg-slate-200 dark:hover:bg-white/10 text-slate-700 dark:text-slate-300 border border-slate-200 dark:border-transparent'"
                                    class="px-2.5 py-1 rounded-lg shrink-0 transition">
                                🧹 Sweep
                            </button>
                            <button type="button" @click="selectedShot = (selectedShot === 'long_on' ? '' : 'long_on')"
                                    :class="selectedShot === 'long_on' ? 'bg-emerald-500 text-slate-950 font-black shadow-md shadow-emerald-500/30' : 'bg-white dark:bg-white/5 hover:bg-slate-200 dark:hover:bg-white/10 text-slate-700 dark:text-slate-300 border border-slate-200 dark:border-transparent'"
                                    class="px-2.5 py-1 rounded-lg shrink-0 transition">
                                🏏 Long-On
                            </button>
                            <button type="button" @click="selectedShot = (selectedShot === 'third_man' ? '' : 'third_man')"
                                    :class="selectedShot === 'third_man' ? 'bg-emerald-500 text-slate-950 font-black shadow-md shadow-emerald-500/30' : 'bg-white dark:bg-white/5 hover:bg-slate-200 dark:hover:bg-white/10 text-slate-700 dark:text-slate-300 border border-slate-200 dark:border-transparent'"
                                    class="px-2.5 py-1 rounded-lg shrink-0 transition">
                                🧤 Third Man
                            </button>
                            <button type="button" @click="selectedShot = (selectedShot === 'fine_leg' ? '' : 'fine_leg')"
                                    :class="selectedShot === 'fine_leg' ? 'bg-emerald-500 text-slate-950 font-black shadow-md shadow-emerald-500/30' : 'bg-white dark:bg-white/5 hover:bg-slate-200 dark:hover:bg-white/10 text-slate-700 dark:text-slate-300 border border-slate-200 dark:border-transparent'"
                                    class="px-2.5 py-1 rounded-lg shrink-0 transition">
                                🧹 Fine Leg
                            </button>
                            <button type="button" @click="selectedShot = (selectedShot === 'edge' ? '' : 'edge')"
                                    :class="selectedShot === 'edge' ? 'bg-emerald-500 text-slate-950 font-black shadow-md shadow-emerald-500/30' : 'bg-white dark:bg-white/5 hover:bg-slate-200 dark:hover:bg-white/10 text-slate-700 dark:text-slate-300 border border-slate-200 dark:border-transparent'"
                                    class="px-2.5 py-1 rounded-lg shrink-0 transition">
                                🧤 Edge / Cut
                            </button>
                        </div>

                        <!-- Optional Custom Note Input -->
                        <div x-show="showCustomCommentaryInput" x-cloak class="pt-1">
                            <input type="text" x-model="customCommentaryText" 
                                   placeholder="Optional: Type custom ball commentary (e.g. Magnificent upper-cut over third man!)"
                                   class="w-full bg-white dark:bg-slate-950 border border-slate-200 dark:border-white/10 rounded-xl px-3 py-1.5 text-xs text-slate-900 dark:text-white placeholder:text-slate-400 dark:placeholder:text-slate-500 focus:border-amber-400 focus:ring-0">
                        </div>
                    </div>

                    <!-- Voice-to-Score Mic Control Bar -->
                    <div class="flex flex-wrap items-center justify-between gap-2 p-2.5 rounded-2xl bg-slate-50 dark:bg-white/5 border border-slate-200 dark:border-white/10 text-xs">
                        <div class="flex flex-wrap items-center gap-2 min-w-0">
                            <button type="button" @click="toggleVoiceScorer()"
                                    :class="voiceListening ? 'bg-rose-600 text-white animate-pulse shadow-lg shadow-rose-600/30' : 'bg-indigo-600/15 dark:bg-indigo-600/30 hover:bg-indigo-600/25 dark:hover:bg-indigo-600/50 text-indigo-700 dark:text-indigo-200 border border-indigo-500/40'"
                                    class="px-3 py-1.5 rounded-xl font-black flex items-center gap-1.5 transition shrink-0">
                                <span x-text="voiceListening ? '🔴 Listening...' : '🎙️ Voice-to-Score'"></span>
                            </button>
                            <button type="button" @click="voiceAutoApply = !voiceAutoApply"
                                    :class="voiceAutoApply ? 'bg-emerald-600/15 dark:bg-emerald-600/30 text-emerald-700 dark:text-emerald-300 border-emerald-500/40' : 'bg-white dark:bg-white/5 text-slate-600 dark:text-slate-400 border-slate-200 dark:border-white/10'"
                                    class="px-2.5 py-1.5 rounded-xl border font-bold text-[11px] transition shrink-0"
                                    title="Auto-apply spoken score without manual confirm">
                                <span x-text="voiceAutoApply ? 'Auto-Apply: ON' : 'Auto-Apply: OFF'"></span>
                            </button>
                            <span class="text-[11px] text-slate-500 dark:text-slate-400 hidden sm:inline">Say: "Four", "Six", "Single", "Wide", "No Ball", "Out"</span>
                            <span x-show="voiceTranscript" class="text-[11px] text-amber-700 dark:text-amber-300 truncate max-w-[180px] italic" x-text="'“' + voiceTranscript + '”'"></span>
                        </div>
                        <template x-if="voicePendingCmd">
                            <div class="flex items-center gap-1.5">
                                <button type="button" @click="confirmVoiceCommand()"
                                        class="px-3 py-1.5 rounded-xl bg-emerald-600 hover:bg-emerald-500 text-white font-black text-xs transition shadow-lg">
                                    ✓ Confirm <span x-text="voicePendingCmd.label"></span>
                                </button>
                                <button type="button" @click="voicePendingCmd = null" class="px-2 py-1.5 rounded-xl bg-slate-200 dark:bg-white/10 text-slate-700 dark:text-slate-300 hover:text-slate-900 dark:hover:text-white font-bold">✕</button>
                            </div>
                        </template>
                    </div>

                    <!-- Row 1: Primary Runs (Big Rounded Buttons) -->
                    <div class="grid grid-cols-3 sm:grid-cols-6 gap-2 sm:gap-3 text-base sm:text-lg font-black font-mono">
                        <button type="button" @click="recordBallAction('run', { runs: 0 })" :disabled="isProcessingBall"
                                class="min-h-[68px] py-3 sm:py-4 rounded-2xl disabled:opacity-50 disabled:cursor-wait bg-slate-100 dark:bg-white/10 hover:bg-slate-200 dark:hover:bg-white/20 active:scale-95 text-slate-900 dark:text-white border border-slate-200 dark:border-transparent transition flex flex-col items-center justify-center shadow-sm dark:shadow-lg">
                            <span>0</span>
                            <span class="text-[9px] font-sans font-bold text-slate-500 dark:text-slate-400">DOT</span>
                        </button>
                        <button type="button" @click="tapRunWithWagon(1)" :disabled="isProcessingBall"
                                class="min-h-[68px] py-3 sm:py-4 rounded-2xl disabled:opacity-50 disabled:cursor-wait bg-slate-100 dark:bg-white/10 hover:bg-slate-200 dark:hover:bg-white/20 active:scale-95 text-slate-900 dark:text-white border border-slate-200 dark:border-transparent transition flex flex-col items-center justify-center shadow-sm dark:shadow-lg">
                            <span>1</span>
                            <span class="text-[9px] font-sans font-bold text-slate-500 dark:text-slate-400">SINGLE</span>
                        </button>
                        <button type="button" @click="tapRunWithWagon(2)" :disabled="isProcessingBall"
                                class="min-h-[68px] py-3 sm:py-4 rounded-2xl disabled:opacity-50 disabled:cursor-wait bg-slate-100 dark:bg-white/10 hover:bg-slate-200 dark:hover:bg-white/20 active:scale-95 text-slate-900 dark:text-white border border-slate-200 dark:border-transparent transition flex flex-col items-center justify-center shadow-sm dark:shadow-lg">
                            <span>2</span>
                            <span class="text-[9px] font-sans font-bold text-slate-500 dark:text-slate-400">DOUBLE</span>
                        </button>
                        <button type="button" @click="tapRunWithWagon(3)" :disabled="isProcessingBall"
                                class="min-h-[68px] py-3 sm:py-4 rounded-2xl disabled:opacity-50 disabled:cursor-wait bg-slate-100 dark:bg-white/10 hover:bg-slate-200 dark:hover:bg-white/20 active:scale-95 text-slate-900 dark:text-white border border-slate-200 dark:border-transparent transition flex flex-col items-center justify-center shadow-sm dark:shadow-lg">
                            <span>3</span>
                            <span class="text-[9px] font-sans font-bold text-slate-500 dark:text-slate-400">THREE</span>
                        </button>
                        <button type="button" @click="tapRunWithWagon(4)" :disabled="isProcessingBall"
                                class="min-h-[68px] py-3 sm:py-4 rounded-2xl disabled:opacity-50 disabled:cursor-wait bg-gradient-to-b from-blue-500 to-blue-700 hover:from-blue-400 hover:to-blue-600 active:scale-95 text-white transition flex flex-col items-center justify-center shadow-xl shadow-blue-600/30">
                            <span>4</span>
                            <span class="text-[9px] font-sans font-black text-blue-200">FOUR 🏏</span>
                        </button>
                        <button type="button" @click="tapRunWithWagon(6)" :disabled="isProcessingBall"
                                class="min-h-[68px] py-3 sm:py-4 rounded-2xl disabled:opacity-50 disabled:cursor-wait bg-gradient-to-b from-purple-500 to-purple-700 hover:from-purple-400 hover:to-purple-600 active:scale-95 text-white transition flex flex-col items-center justify-center shadow-xl shadow-purple-600/30">
                            <span>6</span>
                            <span class="text-[9px] font-sans font-black text-purple-200">SIX 💥</span>
                        </button>
                    </div>

                    <!-- Row 2: Extras & Wicket Keypad -->
                    <div class="grid grid-cols-2 sm:grid-cols-5 gap-2 sm:gap-3 text-xs sm:text-sm font-bold">
                        <button type="button" @click="recordBallAction('wide', { runs: 1 })" :disabled="isProcessingBall"
                                class="min-h-[64px] py-3 rounded-2xl disabled:opacity-50 disabled:cursor-wait bg-amber-500/15 dark:bg-amber-600/20 hover:bg-amber-500/25 dark:hover:bg-amber-600/30 border border-amber-500/40 text-amber-700 dark:text-amber-300 active:scale-95 transition flex flex-col items-center justify-center">
                            <span>WD (Wide)</span>
                            <span class="text-[9px] text-amber-600 dark:text-amber-400/80">+1 Run (Ball Not Counted)</span>
                        </button>
                        <button type="button" @click="recordBallAction('no_ball', { runs: 1 })" :disabled="isProcessingBall"
                                class="min-h-[64px] py-3 rounded-2xl disabled:opacity-50 disabled:cursor-wait bg-orange-500/15 dark:bg-orange-600/20 hover:bg-orange-500/25 dark:hover:bg-orange-600/30 border border-orange-500/40 text-orange-700 dark:text-orange-300 active:scale-95 transition flex flex-col items-center justify-center">
                            <span>NB (No Ball)</span>
                            <span class="text-[9px] text-orange-600 dark:text-orange-400/80">+1 Run (Free Hit)</span>
                        </button>
                        <button type="button" @click="recordBallAction('bye', { runs: 1 })" :disabled="isProcessingBall"
                                class="min-h-[64px] py-3 rounded-2xl disabled:opacity-50 disabled:cursor-wait bg-slate-100 dark:bg-white/10 hover:bg-slate-200 dark:hover:bg-white/20 border border-slate-200 dark:border-white/10 text-slate-800 dark:text-white active:scale-95 transition flex flex-col items-center justify-center">
                            <span>Bye (1B)</span>
                            <span class="text-[9px] text-slate-500 dark:text-slate-400">Team run only</span>
                        </button>
                        <button type="button" @click="recordBallAction('leg_bye', { runs: 1 })" :disabled="isProcessingBall"
                                class="min-h-[64px] py-3 rounded-2xl disabled:opacity-50 disabled:cursor-wait bg-slate-100 dark:bg-white/10 hover:bg-slate-200 dark:hover:bg-white/20 border border-slate-200 dark:border-white/10 text-slate-800 dark:text-white active:scale-95 transition flex flex-col items-center justify-center">
                            <span>Leg Bye (1LB)</span>
                            <span class="text-[9px] text-slate-500 dark:text-slate-400">Team run only</span>
                        </button>
                        <button type="button" @click="wicketNextBatterId = '{{ $defaultNextBatterId }}'; wicketModalOpen = true" :disabled="isProcessingBall"
                                class="col-span-2 sm:col-span-1 min-h-[64px] py-3 rounded-2xl bg-gradient-to-b from-rose-500 to-rose-700 hover:from-rose-400 hover:to-rose-600 active:scale-95 text-white transition flex flex-col items-center justify-center shadow-xl shadow-rose-600/40">
                            <span class="text-sm font-black">☝️ WICKET</span>
                            <span class="text-[9px] font-bold text-rose-200">Fall of Wicket</span>
                        </button>
                    </div>
                    </div>
                @endif
            </div>
        @endif

        @include('articles.partials.ad-unit', [
            'slot' => config('services.adsense.banner_slot'),
            'placement' => 'match-scorecard',
            'isFluid' => false,
        ])

        <!-- ============================================================== -->
        <!-- MASTER NAVIGATION TABS: SCORECARD | LIVE COMMENTARY | SQUADS -->
        <!-- ============================================================== -->
        <div class="flex items-center gap-2 p-1.5 bg-white dark:bg-[#131b2e] border border-slate-200 dark:border-white/10 rounded-2xl shadow-sm dark:shadow-xl">
            <button type="button" @click="activeMainTab = 'scorecard'"
                    :class="activeMainTab === 'scorecard' ? 'bg-gradient-to-r from-red-600 to-rose-600 text-white font-black shadow-lg shadow-red-600/30' : 'text-slate-600 dark:text-slate-400 hover:text-slate-900 dark:hover:text-white font-bold'"
                    class="flex-1 py-3 px-3 sm:px-5 rounded-xl text-xs sm:text-sm transition flex items-center justify-center gap-2">
                <span>📊 Scorecard</span>
            </button>
            <button type="button" @click="activeMainTab = 'commentary'"
                    :class="activeMainTab === 'commentary' ? 'bg-gradient-to-r from-red-600 to-rose-600 text-white font-black shadow-lg shadow-red-600/30' : 'text-slate-600 dark:text-slate-400 hover:text-slate-900 dark:hover:text-white font-bold'"
                    class="flex-1 py-3 px-3 sm:px-5 rounded-xl text-xs sm:text-sm transition flex items-center justify-center gap-2">
                <span>🎙️ Commentary</span>
                <span class="px-2 py-0.5 rounded-full text-[10px] bg-slate-200 dark:bg-black/40 text-slate-800 dark:text-white font-mono font-bold" x-text="commentaryList.length"></span>
            </button>
            <button type="button" @click="activeMainTab = 'wagon_wheel'"
                    :class="activeMainTab === 'wagon_wheel' ? 'bg-gradient-to-r from-emerald-600 to-teal-600 text-white font-black shadow-lg shadow-emerald-600/30' : 'text-slate-600 dark:text-slate-400 hover:text-slate-900 dark:hover:text-white font-bold'"
                    class="flex-1 py-3 px-3 sm:px-5 rounded-xl text-xs sm:text-sm transition flex items-center justify-center gap-2">
                <span>🎯 Wagon-Wheel</span>
                <span class="px-2 py-0.5 rounded-full text-[10px] bg-slate-200 dark:bg-black/40 text-slate-800 dark:text-white font-mono font-bold" x-text="(wagonWheelList || []).length"></span>
            </button>
            <button type="button" @click="activeMainTab = 'squads'"
                    :class="activeMainTab === 'squads' ? 'bg-gradient-to-r from-red-600 to-rose-600 text-white font-black shadow-lg shadow-red-600/30' : 'text-slate-600 dark:text-slate-400 hover:text-slate-900 dark:hover:text-white font-bold'"
                    class="flex-1 py-3 px-3 sm:px-5 rounded-xl text-xs sm:text-sm transition flex items-center justify-center gap-2">
                <span>👥 Squads ({{ $match->team1Players->count() + $match->team2Players->count() }})</span>
            </button>
        </div>

        <!-- ============================================================== -->
        <!-- TAB 1: CRICHEROES COMPLETE SCORECARD (INDIVIDUAL RUNS & WICKETS) -->
        <!-- ============================================================== -->
        <div x-show="activeMainTab === 'scorecard'" class="space-y-6">
        <div class="bg-white dark:bg-[#131b2e] border border-slate-200 dark:border-white/10 rounded-3xl p-6 sm:p-8 shadow-sm dark:shadow-2xl space-y-6">
            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 pb-4 border-b border-slate-200 dark:border-white/10">
                <div>
                    <span class="text-[10px] font-black uppercase text-amber-500 dark:text-amber-400 tracking-wider">CRICHEROES SCORECARD</span>
                    <h3 class="font-black text-xl text-slate-900 dark:text-white mt-0.5">Player Personal Runs & Wickets</h3>
                    <p class="text-slate-500 dark:text-slate-400 text-xs">Detailed individual batting & bowling cards with strike rates, maidens, and economy.</p>
                </div>

                <!-- Innings Switcher Buttons (1st Innings & 2nd Innings) -->
                <div class="self-start sm:self-auto flex flex-wrap items-center gap-1.5 p-1 bg-slate-100 dark:bg-black/40 rounded-xl border border-slate-200 dark:border-white/10">
                    <button type="button" @click="scorecardInning = 1"
                            :class="scorecardInning === 1
                                ? 'bg-blue-600 text-white shadow-sm'
                                : 'text-slate-600 dark:text-slate-400 hover:text-slate-900 dark:hover:text-white'"
                            class="px-3 py-1.5 rounded-lg text-xs font-black transition flex items-center gap-1.5 cursor-pointer">
                        <span>🏏 1st: {{ $match->team1_name }}</span>
                    </button>
                    <button type="button" @click="scorecardInning = 2"
                            :class="scorecardInning === 2
                                ? 'bg-rose-600 text-white shadow-sm'
                                : 'text-slate-600 dark:text-slate-400 hover:text-slate-900 dark:hover:text-white'"
                            class="px-3 py-1.5 rounded-lg text-xs font-black transition flex items-center gap-1.5 cursor-pointer">
                        <span>🎯 2nd: {{ $match->team2_name }}</span>
                    </button>
                </div>
            </div>

            <!-- ==================== INNINGS 1: TEAM 1 BATTING & TEAM 2 BOWLING ==================== -->
            <div x-show="scorecardInning === 1" class="space-y-6">
                <!-- Batting Table: Team 1 -->
                <div class="space-y-3">
                    <div class="flex items-center justify-between">
                        <h4 class="font-black text-sm text-blue-600 dark:text-blue-400 flex items-center gap-2">
                            <span>🏏 {{ $match->team1_name }} Batting Card</span>
                        </h4>
                        <span class="text-xs text-slate-600 dark:text-slate-400 font-mono">
                            Overs: {{ $score1 ? $score1->formatted_overs : '0.0' }} / {{ $match->total_overs }}
                        </span>
                    </div>

                    <div class="overflow-x-auto rounded-2xl border border-slate-200 dark:border-white/10 bg-slate-50 dark:bg-black/20">
                        <table class="w-full text-left text-xs">
                            <thead class="bg-slate-100 dark:bg-white/5 text-slate-600 dark:text-slate-400 font-bold uppercase text-[10px] tracking-wider border-b border-slate-200 dark:border-white/10">
                                <tr>
                                    <th class="py-2.5 px-2.5 sm:px-4 text-left">Batter</th>
                                    <th class="py-2.5 px-1.5 sm:px-3 text-right">R</th>
                                    <th class="py-2.5 px-1.5 sm:px-3 text-right">B</th>
                                    <th class="py-2.5 px-1.5 sm:px-3 text-right">4s</th>
                                    <th class="py-2.5 px-1.5 sm:px-3 text-right">6s</th>
                                    <th class="py-2.5 px-1.5 sm:px-3 text-right">SR</th>
                                    @if($isOwner)
                                        <th class="py-2.5 px-1 sm:px-2 text-center w-8 sm:w-16">Edit</th>
                                    @endif
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-200 dark:divide-white/5">
                                @php
                                    $t1Batters = $team1BattingSquad ?? $match->team1Players;
                                    $strikerId = $state['striker_id'] ?? ($striker?->id ?? null);
                                    $nonStrikerId = $state['non_striker_id'] ?? ($nonStriker?->id ?? null);
                                @endphp
                                @forelse($t1Batters as $p)
                                    @php
                                        $pHasBatted = $p->balls_faced > 0 || $p->runs_scored > 0 || in_array($p->id, array_filter([$strikerId, $nonStrikerId])) || ($p->dismissal && !in_array(strtolower(trim($p->dismissal)), ['not out', 'dnb', 'yet to bat', '']));
                                    @endphp
                                    <tr class="hover:bg-slate-100/70 dark:hover:bg-white/5 transition"
                                        :class="liveStriker && liveStriker.id === {{ $p->id }} ? 'bg-emerald-50 dark:bg-emerald-950/20' : ''">
                                        <td class="py-2.5 px-2 sm:px-4">
                                            <div class="flex items-center gap-2">
                                                <button type="button" 
                                                        @click="openCareerModal({{ $p->id }})" 
                                                        title="View {{ $p->player_name }}'s Career Profile"
                                                        class="w-7 h-7 rounded-lg bg-blue-50 dark:bg-blue-600/30 hover:bg-blue-100 dark:hover:bg-blue-600/60 text-blue-700 dark:text-blue-300 font-bold text-[11px] flex items-center justify-center shrink-0 border border-blue-200 dark:border-blue-500/20 transition cursor-pointer">
                                                    {{ strtoupper(substr($p->player_name, 0, 1)) }}
                                                </button>
                                                <div class="min-w-0">
                                                    <button type="button" 
                                                            @click="openCareerModal({{ $p->id }})"
                                                            title="View {{ $p->player_name }}'s Career Profile"
                                                            class="font-extrabold text-slate-900 dark:text-white hover:text-blue-600 dark:hover:text-blue-400 text-left flex items-center gap-1 transition group truncate max-w-[130px] sm:max-w-none cursor-pointer">
                                                        <span class="truncate group-hover:underline">{{ $p->player_name }}</span>
                                                        <template x-if="liveStriker && liveStriker.id === {{ $p->id }}">
                                                            <span class="px-1 rounded bg-emerald-600 text-[8px] font-black text-white shrink-0">*</span>
                                                        </template>
                                                        @if($p->is_captain)<span class="px-1 rounded bg-red-600 text-[8px] font-black text-white shrink-0">C</span>@endif
                                                        @if($p->is_wicketkeeper)<span class="px-1 rounded bg-amber-600 text-[8px] font-black text-white shrink-0">WK</span>@endif
                                                    </button>
                                                    <div class="text-[10px] leading-tight truncate max-w-[140px] sm:max-w-none mt-0.5">
                                                        @if(!$pHasBatted)
                                                            <span class="text-slate-500 italic">yet to bat</span>
                                                        @elseif($p->dismissal === 'not out' || empty($p->dismissal))
                                                            <span class="text-emerald-600 dark:text-emerald-400 font-bold">not out</span>
                                                        @elseif($p->dismissal === 'dnb')
                                                            <span class="text-slate-500 italic">did not bat</span>
                                                        @else
                                                            <span class="text-slate-600 dark:text-slate-300 font-medium">{{ $p->dismissal }}</span>
                                                        @endif
                                                        @if($p->player_role)
                                                            <span class="text-slate-500">• {{ $p->player_role }}</span>
                                                        @endif
                                                    </div>
                                                </div>
                                            </div>
                                        </td>
                                        <td class="py-2.5 px-1.5 sm:px-3 text-right font-black font-mono text-xs sm:text-sm">
                                            @if($p->runs_scored >= 100)
                                                <span class="px-1.5 py-0.5 rounded-md bg-purple-600 text-white shadow-xs">{{ $p->runs_scored }}</span>
                                            @elseif($p->runs_scored >= 50)
                                                <span class="px-1.5 py-0.5 rounded-md bg-amber-600 text-white shadow-xs">{{ $p->runs_scored }}</span>
                                            @else
                                                <span class="text-slate-900 dark:text-white">{{ $p->runs_scored }}</span>
                                            @endif
                                        </td>
                                        <td class="py-2.5 px-1.5 sm:px-3 text-right text-slate-700 dark:text-slate-300 font-mono">{{ $p->balls_faced }}</td>
                                        <td class="py-2.5 px-1.5 sm:px-3 text-right text-slate-700 dark:text-slate-300 font-mono">{{ $p->fours }}</td>
                                        <td class="py-2.5 px-1.5 sm:px-3 text-right text-slate-700 dark:text-slate-300 font-mono">{{ $p->sixes }}</td>
                                        <td class="py-2.5 px-1.5 sm:px-3 text-right text-slate-700 dark:text-slate-300 font-mono font-bold">{{ $p->strike_rate }}</td>
                                        @if($isOwner)
                                            <td class="py-2.5 px-1 sm:px-2 text-center">
                                                <button type="button" 
                                                        @click="openPlayerModal({{ json_encode($p) }})"
                                                        title="Edit Player Score"
                                                        class="p-1 sm:px-2 sm:py-1 rounded-lg bg-slate-100 hover:bg-slate-200 dark:bg-white/10 dark:hover:bg-white/20 text-slate-700 dark:text-white text-[10px] font-bold transition flex items-center justify-center gap-1 mx-auto">
                                                    <span>✏️</span><span class="hidden sm:inline">Score</span>
                                                </button>
                                            </td>
                                        @endif
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="{{ $isOwner ? 7 : 6 }}" class="py-4 text-center text-slate-500 italic">No players in {{ $match->team1_name }} squad.</td>
                                    </tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>

                    @php
                        $yetToBat1 = $t1Batters->filter(function($pl) use ($strikerId, $nonStrikerId) {
                            $hasBatted = $pl->balls_faced > 0 || $pl->runs_scored > 0 || in_array($pl->id, array_filter([$strikerId, $nonStrikerId])) || ($pl->dismissal && !in_array(strtolower(trim($pl->dismissal)), ['not out', 'dnb', 'yet to bat', '']));
                            return !$hasBatted;
                        });
                    @endphp
                    @if($yetToBat1->isNotEmpty())
                        <div class="p-3 bg-slate-50 dark:bg-white/5 rounded-2xl border border-slate-200 dark:border-white/5 text-xs flex items-center gap-2 flex-wrap">
                            <span class="text-slate-600 dark:text-slate-400 font-bold uppercase text-[10px] tracking-wider shrink-0">Yet to Bat:</span>
                            @foreach($yetToBat1 as $yb)
                                <button type="button" 
                                        @click="openCareerModal({{ $yb->id }})"
                                        title="View {{ $yb->player_name }}'s Career Profile"
                                        class="px-2.5 py-1 rounded-lg bg-white hover:bg-slate-100 dark:bg-slate-800 dark:hover:bg-slate-700 text-slate-700 hover:text-slate-900 dark:text-slate-300 dark:hover:text-white text-xs border border-slate-200 dark:border-white/5 font-medium transition cursor-pointer">
                                    {{ $yb->player_name }}
                                </button>
                            @endforeach
                        </div>
                    @endif
                </div>

                <!-- Bowling Table: Team 2 Bowlers bowling against Team 1 -->
                <div class="space-y-3 pt-2">
                    <div class="flex items-center justify-between">
                        <h4 class="font-black text-sm text-rose-600 dark:text-rose-400 flex items-center gap-2">
                            <span>🎯 {{ $match->team2_name }} Bowling Card</span>
                        </h4>
                    </div>

                    <div class="overflow-x-auto rounded-2xl border border-slate-200 dark:border-white/10 bg-slate-50 dark:bg-black/20">
                        <table class="w-full text-left text-xs">
                            <thead class="bg-slate-100 dark:bg-white/5 text-slate-600 dark:text-slate-400 font-bold uppercase text-[10px] tracking-wider border-b border-slate-200 dark:border-white/10">
                                <tr>
                                    <th class="py-2.5 px-2.5 sm:px-4 text-left">Bowler</th>
                                    <th class="py-2.5 px-1.5 sm:px-3 text-right">O</th>
                                    <th class="py-2.5 px-1.5 sm:px-3 text-right">M</th>
                                    <th class="py-2.5 px-1.5 sm:px-3 text-right">R</th>
                                    <th class="py-2.5 px-1.5 sm:px-3 text-right">W</th>
                                    <th class="py-2.5 px-1.5 sm:px-3 text-right">ECO</th>
                                    @if($isOwner)
                                        <th class="py-2.5 px-1 sm:px-2 text-center w-8 sm:w-16">Edit</th>
                                    @endif
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-200 dark:divide-white/5">
                                @forelse($match->team2Players as $b)
                                    <tr class="hover:bg-slate-100/70 dark:hover:bg-white/5 transition"
                                        :class="liveBowler && liveBowler.id === {{ $b->id }} ? 'bg-rose-50 dark:bg-rose-950/20' : ''">
                                        <td class="py-2.5 px-2 sm:px-4">
                                            <div class="flex items-center gap-2">
                                                <button type="button" 
                                                        @click="openCareerModal({{ $b->id }})" 
                                                        title="View {{ $b->player_name }}'s Career Profile"
                                                        class="w-7 h-7 rounded-lg bg-rose-50 dark:bg-rose-600/30 hover:bg-rose-100 dark:hover:bg-rose-600/60 text-rose-700 dark:text-rose-300 font-bold text-[11px] flex items-center justify-center shrink-0 border border-rose-200 dark:border-rose-500/20 transition cursor-pointer">
                                                    {{ strtoupper(substr($b->player_name, 0, 1)) }}
                                                </button>
                                                <div class="min-w-0">
                                                    <button type="button" 
                                                            @click="openCareerModal({{ $b->id }})"
                                                            title="View {{ $b->player_name }}'s Career Profile"
                                                            class="font-extrabold text-slate-900 dark:text-white hover:text-rose-600 dark:hover:text-rose-400 text-left flex items-center gap-1 transition group truncate max-w-[130px] sm:max-w-none cursor-pointer">
                                                        <span class="truncate group-hover:underline">{{ $b->player_name }}</span>
                                                        <template x-if="liveBowler && liveBowler.id === {{ $b->id }}">
                                                            <span class="px-1 rounded bg-rose-600 text-[8px] font-black text-white shrink-0">ACTIVE</span>
                                                        </template>
                                                        @if($b->is_captain)<span class="px-1 rounded bg-red-600 text-[8px] font-black text-white shrink-0">C</span>@endif
                                                    </button>
                                                    <div class="text-[10px] text-slate-500 dark:text-slate-400 truncate max-w-[140px] sm:max-w-none mt-0.5">{{ $b->player_role }}</div>
                                                </div>
                                            </div>
                                        </td>
                                        <td class="py-2.5 px-1.5 sm:px-3 text-right text-slate-700 dark:text-slate-300 font-mono">{{ $b->formatted_overs ?: '0.0' }}</td>
                                        <td class="py-2.5 px-1.5 sm:px-3 text-right text-slate-700 dark:text-slate-300 font-mono">{{ $b->maidens }}</td>
                                        <td class="py-2.5 px-1.5 sm:px-3 text-right text-slate-700 dark:text-slate-300 font-mono">{{ $b->runs_conceded }}</td>
                                        <td class="py-2.5 px-1.5 sm:px-3 text-right font-black font-mono text-xs sm:text-sm">
                                            @if($b->wickets_taken > 0)
                                                <span class="px-1.5 py-0.5 rounded-md bg-rose-600 text-white shadow-xs">{{ $b->wickets_taken }}</span>
                                            @else
                                                <span class="text-slate-500 dark:text-slate-400">0</span>
                                            @endif
                                        </td>
                                        <td class="py-2.5 px-1.5 sm:px-3 text-right text-slate-700 dark:text-slate-300 font-mono">{{ $b->economy_rate }}</td>
                                        @if($isOwner)
                                            <td class="py-2.5 px-1 sm:px-2 text-center">
                                                <button type="button" 
                                                        @click="openPlayerModal({{ json_encode($b) }})"
                                                        title="Edit Bowler Score"
                                                        class="p-1 sm:px-2 sm:py-1 rounded-lg bg-slate-100 hover:bg-slate-200 dark:bg-white/10 dark:hover:bg-white/20 text-slate-700 dark:text-white text-[10px] font-bold transition flex items-center justify-center gap-1 mx-auto">
                                                    <span>✏️</span><span class="hidden sm:inline">Score</span>
                                                </button>
                                            </td>
                                        @endif
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="{{ $isOwner ? 7 : 6 }}" class="py-4 text-center text-slate-500 italic">No bowlers in {{ $match->team2_name }} squad.</td>
                                    </tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            <!-- ==================== INNINGS 2: TEAM 2 BATTING & TEAM 1 BOWLING ==================== -->
            <div x-show="scorecardInning === 2" class="space-y-6">
                <!-- Batting Table: Team 2 -->
                <div class="space-y-3">
                    <div class="flex items-center justify-between">
                        <h4 class="font-black text-sm text-rose-600 dark:text-rose-400 flex items-center gap-2">
                            <span>🏏 {{ $match->team2_name }} Batting Card</span>
                        </h4>
                        <span class="text-xs text-slate-600 dark:text-slate-400 font-mono">
                            Overs: {{ $score2 ? $score2->formatted_overs : '0.0' }} / {{ $match->total_overs }}
                        </span>
                    </div>

                    <div class="overflow-x-auto rounded-2xl border border-slate-200 dark:border-white/10 bg-slate-50 dark:bg-black/20">
                        <table class="w-full text-left text-xs">
                            <thead class="bg-slate-100 dark:bg-white/5 text-slate-600 dark:text-slate-400 font-bold uppercase text-[10px] tracking-wider border-b border-slate-200 dark:border-white/10">
                                <tr>
                                    <th class="py-2.5 px-2.5 sm:px-4 text-left">Batter</th>
                                    <th class="py-2.5 px-1.5 sm:px-3 text-right">R</th>
                                    <th class="py-2.5 px-1.5 sm:px-3 text-right">B</th>
                                    <th class="py-2.5 px-1.5 sm:px-3 text-right">4s</th>
                                    <th class="py-2.5 px-1.5 sm:px-3 text-right">6s</th>
                                    <th class="py-2.5 px-1.5 sm:px-3 text-right">SR</th>
                                    @if($isOwner)
                                        <th class="py-2.5 px-1 sm:px-2 text-center w-8 sm:w-16">Edit</th>
                                    @endif
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-200 dark:divide-white/5">
                                @php
                                    $t2Batters = $team2BattingSquad ?? $match->team2Players;
                                    $t2StrikerId = ($state['batting_team_number'] ?? 1) == 2 ? ($state['striker_id'] ?? null) : null;
                                    $t2NonStrikerId = ($state['batting_team_number'] ?? 1) == 2 ? ($state['non_striker_id'] ?? null) : null;
                                @endphp
                                @forelse($t2Batters as $p)
                                    @php
                                        $p2HasBatted = $p->balls_faced > 0 || $p->runs_scored > 0 || in_array($p->id, array_filter([$t2StrikerId, $t2NonStrikerId])) || ($p->dismissal && !in_array(strtolower(trim($p->dismissal)), ['not out', 'dnb', 'yet to bat', '']));
                                    @endphp
                                    <tr class="hover:bg-slate-100/70 dark:hover:bg-white/5 transition"
                                        :class="liveStriker && liveStriker.id === {{ $p->id }} ? 'bg-rose-50 dark:bg-rose-950/20' : ''">
                                        <td class="py-2.5 px-2 sm:px-4">
                                            <div class="flex items-center gap-2">
                                                <button type="button" 
                                                        @click="openCareerModal({{ $p->id }})" 
                                                        title="View {{ $p->player_name }}'s Career Profile"
                                                        class="w-7 h-7 rounded-lg bg-rose-50 dark:bg-rose-600/30 hover:bg-rose-100 dark:hover:bg-rose-600/60 text-rose-700 dark:text-rose-300 font-bold text-[11px] flex items-center justify-center shrink-0 border border-rose-200 dark:border-rose-500/20 transition cursor-pointer">
                                                    {{ strtoupper(substr($p->player_name, 0, 1)) }}
                                                </button>
                                                <div class="min-w-0">
                                                    <button type="button" 
                                                            @click="openCareerModal({{ $p->id }})"
                                                            title="View {{ $p->player_name }}'s Career Profile"
                                                            class="font-extrabold text-slate-900 dark:text-white hover:text-rose-600 dark:hover:text-rose-400 text-left flex items-center gap-1 transition group truncate max-w-[130px] sm:max-w-none cursor-pointer">
                                                        <span class="truncate group-hover:underline">{{ $p->player_name }}</span>
                                                        <template x-if="liveStriker && liveStriker.id === {{ $p->id }}">
                                                            <span class="px-1 rounded bg-rose-600 text-[8px] font-black text-white shrink-0">*</span>
                                                        </template>
                                                        @if($p->is_captain)<span class="px-1 rounded bg-red-600 text-[8px] font-black text-white shrink-0">C</span>@endif
                                                        @if($p->is_wicketkeeper)<span class="px-1 rounded bg-amber-600 text-[8px] font-black text-white shrink-0">WK</span>@endif
                                                    </button>
                                                    <div class="text-[10px] leading-tight truncate max-w-[140px] sm:max-w-none mt-0.5">
                                                        @if(!$p2HasBatted)
                                                            <span class="text-slate-500 italic">yet to bat</span>
                                                        @elseif($p->dismissal === 'not out' || empty($p->dismissal))
                                                            <span class="text-emerald-600 dark:text-emerald-400 font-bold">not out</span>
                                                        @elseif($p->dismissal === 'dnb')
                                                            <span class="text-slate-500 italic">did not bat</span>
                                                        @else
                                                            <span class="text-slate-600 dark:text-slate-300 font-medium">{{ $p->dismissal }}</span>
                                                        @endif
                                                        @if($p->player_role)
                                                            <span class="text-slate-500">• {{ $p->player_role }}</span>
                                                        @endif
                                                    </div>
                                                </div>
                                            </div>
                                        </td>
                                        <td class="py-2.5 px-1.5 sm:px-3 text-right font-black font-mono text-xs sm:text-sm">
                                            @if($p->runs_scored >= 100)
                                                <span class="px-1.5 py-0.5 rounded-md bg-purple-600 text-white shadow-xs">{{ $p->runs_scored }}</span>
                                            @elseif($p->runs_scored >= 50)
                                                <span class="px-1.5 py-0.5 rounded-md bg-amber-600 text-white shadow-xs">{{ $p->runs_scored }}</span>
                                            @else
                                                <span class="text-slate-900 dark:text-white">{{ $p->runs_scored }}</span>
                                            @endif
                                        </td>
                                        <td class="py-2.5 px-1.5 sm:px-3 text-right text-slate-700 dark:text-slate-300 font-mono">{{ $p->balls_faced }}</td>
                                        <td class="py-2.5 px-1.5 sm:px-3 text-right text-slate-700 dark:text-slate-300 font-mono">{{ $p->fours }}</td>
                                        <td class="py-2.5 px-1.5 sm:px-3 text-right text-slate-700 dark:text-slate-300 font-mono">{{ $p->sixes }}</td>
                                        <td class="py-2.5 px-1.5 sm:px-3 text-right text-slate-700 dark:text-slate-300 font-mono font-bold">{{ $p->strike_rate }}</td>
                                        @if($isOwner)
                                            <td class="py-2.5 px-1 sm:px-2 text-center">
                                                <button type="button" 
                                                        @click="openPlayerModal({{ json_encode($p) }})"
                                                        title="Edit Player Score"
                                                        class="p-1 sm:px-2 sm:py-1 rounded-lg bg-slate-100 hover:bg-slate-200 dark:bg-white/10 dark:hover:bg-white/20 text-slate-700 dark:text-white text-[10px] font-bold transition flex items-center justify-center gap-1 mx-auto">
                                                    <span>✏️</span><span class="hidden sm:inline">Score</span>
                                                </button>
                                            </td>
                                        @endif
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="{{ $isOwner ? 7 : 6 }}" class="py-4 text-center text-slate-500 italic">No players in {{ $match->team2_name }} squad.</td>
                                    </tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>

                    @php
                        $yetToBat2 = $t2Batters->filter(function($pl) use ($t2StrikerId, $t2NonStrikerId) {
                            $hasBatted = $pl->balls_faced > 0 || $pl->runs_scored > 0 || in_array($pl->id, array_filter([$t2StrikerId, $t2NonStrikerId])) || ($pl->dismissal && !in_array(strtolower(trim($pl->dismissal)), ['not out', 'dnb', 'yet to bat', '']));
                            return !$hasBatted;
                        });
                    @endphp
                    @if($yetToBat2->isNotEmpty())
                        <div class="p-3 bg-slate-50 dark:bg-white/5 rounded-2xl border border-slate-200 dark:border-white/5 text-xs flex items-center gap-2 flex-wrap">
                            <span class="text-slate-600 dark:text-slate-400 font-bold uppercase text-[10px] tracking-wider shrink-0">Yet to Bat:</span>
                            @foreach($yetToBat2 as $yb)
                                <button type="button" 
                                        @click="openCareerModal({{ $yb->id }})"
                                        title="View {{ $yb->player_name }}'s Career Profile"
                                        class="px-2.5 py-1 rounded-lg bg-white hover:bg-slate-100 dark:bg-slate-800 dark:hover:bg-slate-700 text-slate-700 hover:text-slate-900 dark:text-slate-300 dark:hover:text-white text-xs border border-slate-200 dark:border-white/5 font-medium transition cursor-pointer">
                                    {{ $yb->player_name }}
                                </button>
                            @endforeach
                        </div>
                    @endif
                </div>

                <!-- Bowling Table: Team 1 Bowlers bowling against Team 2 -->
                <div class="space-y-3 pt-2">
                    <div class="flex items-center justify-between">
                        <h4 class="font-black text-sm text-blue-600 dark:text-blue-400 flex items-center gap-2">
                            <span>🎯 {{ $match->team1_name }} Bowling Card</span>
                        </h4>
                    </div>

                    <div class="overflow-x-auto rounded-2xl border border-slate-200 dark:border-white/10 bg-slate-50 dark:bg-black/20">
                        <table class="w-full text-left text-xs">
                            <thead class="bg-slate-100 dark:bg-white/5 text-slate-600 dark:text-slate-400 font-bold uppercase text-[10px] tracking-wider border-b border-slate-200 dark:border-white/10">
                                <tr>
                                    <th class="py-2.5 px-2.5 sm:px-4 text-left">Bowler</th>
                                    <th class="py-2.5 px-1.5 sm:px-3 text-right">O</th>
                                    <th class="py-2.5 px-1.5 sm:px-3 text-right">M</th>
                                    <th class="py-2.5 px-1.5 sm:px-3 text-right">R</th>
                                    <th class="py-2.5 px-1.5 sm:px-3 text-right">W</th>
                                    <th class="py-2.5 px-1.5 sm:px-3 text-right">ECO</th>
                                    @if($isOwner)
                                        <th class="py-2.5 px-1 sm:px-2 text-center w-8 sm:w-16">Edit</th>
                                    @endif
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-200 dark:divide-white/5">
                                @forelse($match->team1Players as $b)
                                    <tr class="hover:bg-slate-100/70 dark:hover:bg-white/5 transition">
                                        <td class="py-2.5 px-2 sm:px-4">
                                            <div class="flex items-center gap-2">
                                                <button type="button" 
                                                        @click="openCareerModal({{ $b->id }})" 
                                                        title="View {{ $b->player_name }}'s Career Profile"
                                                        class="w-7 h-7 rounded-lg bg-blue-50 dark:bg-blue-600/30 hover:bg-blue-100 dark:hover:bg-blue-600/60 text-blue-700 dark:text-blue-300 font-bold text-[11px] flex items-center justify-center shrink-0 border border-blue-200 dark:border-blue-500/20 transition cursor-pointer">
                                                    {{ strtoupper(substr($b->player_name, 0, 1)) }}
                                                </button>
                                                <div class="min-w-0">
                                                    <button type="button" 
                                                            @click="openCareerModal({{ $b->id }})"
                                                            title="View {{ $b->player_name }}'s Career Profile"
                                                            class="font-extrabold text-slate-900 dark:text-white hover:text-blue-600 dark:hover:text-blue-400 text-left flex items-center gap-1 transition group truncate max-w-[130px] sm:max-w-none cursor-pointer">
                                                        <span class="truncate group-hover:underline">{{ $b->player_name }}</span>
                                                        @if($b->is_captain)<span class="px-1 rounded bg-red-600 text-[8px] font-black text-white shrink-0">C</span>@endif
                                                    </button>
                                                    <div class="text-[10px] text-slate-500 dark:text-slate-400 truncate max-w-[140px] sm:max-w-none mt-0.5">{{ $b->player_role }}</div>
                                                </div>
                                            </div>
                                        </td>
                                        <td class="py-2.5 px-1.5 sm:px-3 text-right text-slate-700 dark:text-slate-300 font-mono">{{ $b->formatted_overs ?: '0.0' }}</td>
                                        <td class="py-2.5 px-1.5 sm:px-3 text-right text-slate-700 dark:text-slate-300 font-mono">{{ $b->maidens }}</td>
                                        <td class="py-2.5 px-1.5 sm:px-3 text-right text-slate-700 dark:text-slate-300 font-mono">{{ $b->runs_conceded }}</td>
                                        <td class="py-2.5 px-1.5 sm:px-3 text-right font-black font-mono text-xs sm:text-sm">
                                            @if($b->wickets_taken > 0)
                                                <span class="px-1.5 py-0.5 rounded-md bg-rose-600 text-white shadow-xs">{{ $b->wickets_taken }}</span>
                                            @else
                                                <span class="text-slate-500 dark:text-slate-400">0</span>
                                            @endif
                                        </td>
                                        <td class="py-2.5 px-1.5 sm:px-3 text-right text-slate-700 dark:text-slate-300 font-mono">{{ $b->economy_rate }}</td>
                                        @if($isOwner)
                                            <td class="py-2.5 px-1 sm:px-2 text-center">
                                                <button type="button" 
                                                        @click="openPlayerModal({{ json_encode($b) }})"
                                                        title="Edit Bowler Score"
                                                        class="p-1 sm:px-2 sm:py-1 rounded-lg bg-slate-100 hover:bg-slate-200 dark:bg-white/10 dark:hover:bg-white/20 text-slate-700 dark:text-white text-[10px] font-bold transition flex items-center justify-center gap-1 mx-auto">
                                                    <span>✏️</span><span class="hidden sm:inline">Score</span>
                                                </button>
                                            </td>
                                        @endif
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="{{ $isOwner ? 7 : 6 }}" class="py-4 text-center text-slate-500 italic">No bowlers in {{ $match->team1_name }} squad.</td>
                                    </tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
        </div> <!-- End of Tab 1: Scorecard -->

        <!-- ============================================================== -->
        <!-- TAB 2: BALL-BY-BALL COMMENTARY FEED (CRICBUZZ / CRICHEROES) -->
        <!-- ============================================================== -->
        <div x-show="activeMainTab === 'commentary'" x-cloak class="space-y-6">
            <div class="bg-white dark:bg-[#131b2e] border border-slate-200 dark:border-white/10 rounded-3xl p-6 sm:p-8 shadow-sm dark:shadow-2xl space-y-6">
                <!-- Header with Filters -->
                <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 pb-4 border-b border-slate-200 dark:border-white/10">
                    <div class="flex items-center gap-2">
                        <span class="w-2.5 h-2.5 rounded-full bg-red-500 animate-pulse"></span>
                        <span class="text-xs font-black uppercase text-red-500 tracking-wider">LIVE COMMENTARY (LATEST FIRST)</span>
                    </div>

                    <div class="flex flex-wrap items-center gap-2">
                        <!-- Innings Filter -->
                        <div class="flex items-center gap-1 p-1 bg-slate-100 dark:bg-black/40 rounded-xl border border-slate-200 dark:border-white/10 text-xs font-bold">
                            <button type="button" @click="commentaryInning = 'all'"
                                    :class="commentaryInning === 'all' ? 'bg-slate-900 dark:bg-white text-white dark:text-slate-900' : 'text-slate-600 dark:text-slate-400'"
                                    class="px-2.5 py-1 rounded-lg transition">All Inn</button>
                            <button type="button" @click="commentaryInning = '2'"
                                    :class="commentaryInning === '2' ? 'bg-rose-600 text-white' : 'text-slate-600 dark:text-slate-400'"
                                    class="px-2.5 py-1 rounded-lg transition">2nd Inn</button>
                            <button type="button" @click="commentaryInning = '1'"
                                    :class="commentaryInning === '1' ? 'bg-blue-600 text-white' : 'text-slate-600 dark:text-slate-400'"
                                    class="px-2.5 py-1 rounded-lg transition">1st Inn</button>
                        </div>

                        <!-- Commentary Outcome Filter Buttons -->
                        <div class="flex items-center gap-1.5 p-1 bg-slate-100 dark:bg-black/40 rounded-xl border border-slate-200 dark:border-white/10 text-xs font-bold">
                            <button type="button" @click="commentaryFilter = 'all'"
                                    :class="commentaryFilter === 'all' ? 'bg-red-600 text-white' : 'text-slate-600 dark:text-slate-400 hover:text-slate-900 dark:hover:text-white'"
                                    class="px-3 py-1 rounded-lg transition">
                                All Balls
                            </button>
                            <button type="button" @click="commentaryFilter = 'boundaries'"
                                    :class="commentaryFilter === 'boundaries' ? 'bg-blue-600 text-white' : 'text-slate-600 dark:text-slate-400 hover:text-slate-900 dark:hover:text-white'"
                                    class="px-3 py-1 rounded-lg transition">
                                4s & 6s 💥
                            </button>
                            <button type="button" @click="commentaryFilter = 'wickets'"
                                    :class="commentaryFilter === 'wickets' ? 'bg-rose-600 text-white' : 'text-slate-600 dark:text-slate-400 hover:text-slate-900 dark:hover:text-white'"
                                    class="px-3 py-1 rounded-lg transition">
                                Wickets ☝️
                            </button>
                        </div>
                    </div>
                </div>

                <!-- Commentary Feed List -->
                <div class="space-y-3">
                    <template x-if="filteredCommentary().length === 0">
                        <div class="py-12 text-center text-slate-500 space-y-2">
                            <span class="text-3xl block">🎙️</span>
                            <p class="text-sm font-bold text-slate-600 dark:text-slate-400">No commentary balls recorded yet.</p>
                            <p class="text-xs text-slate-500">Every ball bowled by scorers will appear here automatically with shot descriptions!</p>
                        </div>
                    </template>

                    <template x-for="item in filteredCommentary()" :key="item.id || ((item.inning || 1) + '-' + item.ball + '-' + item.time)">
                        <div class="p-4 sm:p-5 rounded-2xl bg-slate-50 dark:bg-white/5 border border-slate-200 dark:border-white/5 hover:border-slate-300 dark:hover:border-white/10 transition flex items-start gap-3 sm:gap-4">
                            <!-- Left: Over Badge, Inning Tag & Time -->
                            <div class="shrink-0 text-center w-14">
                                <span class="px-2 py-1 rounded-lg bg-white dark:bg-black/50 border border-slate-200 dark:border-white/10 font-mono font-bold text-xs sm:text-sm text-slate-800 dark:text-slate-200 block" x-text="item.ball"></span>
                                <span class="mt-1 inline-block px-1.5 py-0.5 rounded text-[9px] font-black uppercase"
                                      :class="Number(item.inning || 1) === 2 ? 'bg-rose-500/20 text-rose-600 dark:text-rose-300' : 'bg-blue-500/20 text-blue-600 dark:text-blue-300'"
                                      x-text="Number(item.inning || 1) === 2 ? '2nd Inn' : '1st Inn'"></span>
                                <span class="text-[9px] text-slate-500 mt-0.5 block truncate" x-text="item.time"></span>
                            </div>

                            <!-- Outcome Chip Badge -->
                            <div class="shrink-0 w-8 h-8 sm:w-9 sm:h-9 rounded-xl flex items-center justify-center font-mono font-black text-xs sm:text-sm shadow-md"
                                 :class="{
                                     'bg-rose-600 text-white shadow-rose-600/40 animate-pulse': item.badge_type === 'wicket' || item.badge === 'W',
                                     'bg-purple-600 text-white shadow-purple-600/40': item.badge_type === 'six' || item.badge === '6',
                                     'bg-blue-600 text-white shadow-blue-600/40': item.badge_type === 'four' || item.badge === '4',
                                     'bg-amber-600 text-white shadow-amber-600/40': item.badge_type === 'extra',
                                     'bg-slate-200 dark:bg-slate-800 text-slate-700 dark:text-slate-300 border border-slate-300 dark:border-white/10': item.badge_type === 'dot' || item.badge === '0',
                                     'bg-emerald-100 dark:bg-emerald-600/30 text-emerald-700 dark:text-emerald-300 border border-emerald-300 dark:border-emerald-500/30': item.badge_type === 'run' || (!['wicket','six','four','extra','dot'].includes(item.badge_type))
                                 }">
                                <span x-text="item.badge"></span>
                            </div>

                            <!-- Right: Heading, Tags, and Commentary Prose -->
                            <div class="flex-1 min-w-0">
                                <div class="flex flex-wrap items-center justify-between gap-1.5">
                                    <h5 class="text-xs sm:text-sm font-black text-slate-900 dark:text-white" x-text="item.heading"></h5>
                                    <div class="flex items-center gap-1.5 shrink-0">
                                        <template x-if="item.shot">
                                            <span class="px-2 py-0.5 rounded-full bg-emerald-100 dark:bg-emerald-500/20 text-emerald-700 dark:text-emerald-300 text-[10px] font-bold border border-emerald-300 dark:border-emerald-500/30" x-text="'🏏 ' + item.shot"></span>
                                        </template>
                                        <span class="text-[10px] font-mono text-slate-600 dark:text-slate-400 bg-slate-200/70 dark:bg-white/5 px-2 py-0.5 rounded-md" x-text="item.team_score"></span>
                                    </div>
                                </div>
                                <p class="text-xs sm:text-sm text-slate-700 dark:text-slate-300 mt-1 leading-relaxed font-sans" x-text="item.text"></p>
                            </div>
                        </div>
                    </template>
                </div>
            </div>
        </div> <!-- End of Tab 2: Commentary -->

        <!-- ============================================================== -->
        <!-- TAB 2B: INTERACTIVE WAGON-WHEEL ANALYTICS -->
        <!-- ============================================================== -->
        <div x-show="activeMainTab === 'wagon_wheel'" x-cloak class="space-y-6">
            @include('matches.partials.wagon-wheel-chart')
        </div>

        <!-- ============================================================== -->
        <!-- TAB 3: SQUADS & PLAYING XI -->
        <!-- ============================================================== -->
        <div x-show="activeMainTab === 'squads'" x-cloak class="space-y-6">

        <!-- ============================================== -->
        <!-- MANUAL MATCH SITUATION & OVERRIDE CONTROLS -->
        <!-- ============================================== -->
        @if($isOwner)
            <div class="bg-white dark:bg-[#131b2e] border border-slate-200 dark:border-white/10 rounded-3xl p-6 shadow-sm dark:shadow-xl space-y-4">
                <div class="flex items-center justify-between pb-3 border-b border-slate-200 dark:border-white/10">
                    <div>
                        <h4 class="font-black text-sm text-slate-900 dark:text-white">⚙️ Manual Situation & Result Overrides</h4>
                        <p class="text-slate-500 dark:text-slate-400 text-[11px]">Optional: customize result banners or change innings status manually.</p>
                    </div>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                    <div>
                        <label class="block text-[10px] font-bold text-slate-600 dark:text-slate-400 mb-1">Match Status</label>
                        <select x-model="scoreStatus" class="w-full bg-slate-50 dark:bg-slate-950 border border-slate-200 dark:border-white/10 rounded-xl px-3 py-2 text-xs text-slate-900 dark:text-white">
                            <option value="live">🔴 Live Now</option>
                            <option value="completed">🏆 Completed</option>
                            <option value="scheduled">⏳ Scheduled</option>
                            <option value="abandoned">🚫 Abandoned</option>
                        </select>
                    </div>
                    <div class="sm:col-span-2">
                        <label class="block text-[10px] font-bold text-slate-600 dark:text-slate-400 mb-1">Match Situation / Commentary Note</label>
                        <input type="text" x-model="scoreResult" placeholder="e.g. Royal Strikers need 14 runs in 10 balls to win"
                               class="w-full bg-slate-50 dark:bg-slate-950 border border-slate-200 dark:border-white/10 rounded-xl px-3 py-2 text-xs text-slate-900 dark:text-white">
                    </div>
                </div>

                <div class="flex items-center justify-end pt-2">
                    <button type="button" @click="saveManualScore()" 
                            class="px-5 py-2 rounded-xl bg-slate-100 hover:bg-slate-200 dark:bg-white/10 dark:hover:bg-white/20 text-slate-800 dark:text-white font-bold text-xs transition border border-slate-200 dark:border-transparent">
                        Update Situation Banner ⚡
                    </button>
                </div>
            </div>
        @endif

        <!-- ============================================== -->
        <!-- CRICHEROES TEAM SQUADS & PLAYING XI CHIPS -->
        <!-- ============================================== -->
        <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
            <!-- Team 1 Squad -->
            <div class="p-6 rounded-3xl bg-white dark:bg-[#131b2e] border border-slate-200 dark:border-white/10 shadow-sm dark:shadow-xl space-y-4">
                <div class="flex items-center justify-between pb-3 border-b border-slate-200 dark:border-white/10">
                    <div>
                        <span class="text-[10px] font-black uppercase text-blue-500 dark:text-blue-400">TEAM 1 SQUAD</span>
                        <h4 class="font-black text-base text-slate-900 dark:text-white mt-0.5">{{ $match->team1_name }}</h4>
                    </div>
                    <span class="px-2.5 py-0.5 rounded-full text-[10px] font-bold bg-blue-50 dark:bg-blue-600/20 text-blue-700 dark:text-blue-400 border border-blue-200 dark:border-blue-500/30">
                        {{ $match->team1Players->count() }} Players
                    </span>
                </div>

                @if($match->team1Players->isEmpty())
                    <p class="text-xs text-slate-500 italic py-2">No players added to this team squad yet.</p>
                @else
                    <div class="space-y-2">
                        @foreach($match->team1Players as $p)
                            <div class="p-3 rounded-xl bg-slate-50 dark:bg-white/5 border border-slate-200 dark:border-white/5 flex items-center justify-between text-xs hover:border-blue-400 dark:hover:border-blue-500/30 transition">
                                <div class="flex items-center gap-2.5 min-w-0">
                                    <div class="w-8 h-8 rounded-lg bg-blue-600 text-white font-black text-xs flex items-center justify-center shrink-0">
                                        {{ strtoupper(substr($p->player_name, 0, 1)) }}
                                    </div>
                                    <div class="min-w-0">
                                        <div class="font-bold text-slate-900 dark:text-white truncate flex items-center gap-1.5">
                                            @if($p->user_id)
                                                <a href="{{ route('profile.user', $p->user_id) }}" class="hover:underline text-blue-600 dark:text-blue-400">
                                                    {{ $p->player_name }}
                                                </a>
                                            @else
                                                <span>{{ $p->player_name }}</span>
                                            @endif
                                            @if($p->is_captain)<span class="px-1 rounded bg-red-600 text-[8px] font-black text-white">C</span>@endif
                                            @if($p->is_wicketkeeper)<span class="px-1 rounded bg-amber-600 text-[8px] font-black text-white">WK</span>@endif
                                        </div>
                                        <div class="text-[10px] text-slate-500 dark:text-slate-400">{{ $p->player_role }} @if($p->player_phone)• {{ $p->player_phone }}@endif</div>
                                    </div>
                                </div>
                                <div class="flex items-center gap-2 shrink-0">
                                    <div class="text-right font-mono text-[11px]">
                                        <div class="font-black text-amber-600 dark:text-amber-300">
                                            {{ $p->runs_scored }} <span class="text-[9px] text-slate-500 dark:text-slate-400">({{ $p->balls_faced }}b)</span>
                                        </div>
                                        @if($p->overs_bowled && $p->overs_bowled !== '0.0')
                                            <div class="text-[10px] text-rose-600 dark:text-rose-400">
                                                {{ $p->wickets_taken }}/{{ $p->runs_conceded }} <span class="text-[9px] text-slate-500">({{ $p->overs_bowled }}ov)</span>
                                            </div>
                                        @endif
                                    </div>
                                    @if($isOwner)
                                        <button type="button" 
                                                @click="openPlayerModal({{ json_encode($p) }})"
                                                class="p-1.5 rounded-lg bg-slate-200/80 hover:bg-slate-300 dark:bg-white/10 dark:hover:bg-white/20 text-slate-700 dark:text-white text-xs transition" title="Edit player score">
                                            ✏️
                                        </button>
                                    @endif
                                </div>
                            </div>
                        @endforeach
                    </div>
                @endif
            </div>

            <!-- Team 2 Squad -->
            <div class="p-6 rounded-3xl bg-white dark:bg-[#131b2e] border border-slate-200 dark:border-white/10 shadow-sm dark:shadow-xl space-y-4">
                <div class="flex items-center justify-between pb-3 border-b border-slate-200 dark:border-white/10">
                    <div>
                        <span class="text-[10px] font-black uppercase text-rose-500 dark:text-rose-400">TEAM 2 SQUAD</span>
                        <h4 class="font-black text-base text-slate-900 dark:text-white mt-0.5">{{ $match->team2_name }}</h4>
                    </div>
                    <span class="px-2.5 py-0.5 rounded-full text-[10px] font-bold bg-rose-50 dark:bg-rose-600/20 text-rose-700 dark:text-rose-400 border border-rose-200 dark:border-rose-500/30">
                        {{ $match->team2Players->count() }} Players
                    </span>
                </div>

                @if($match->team2Players->isEmpty())
                    <p class="text-xs text-slate-500 italic py-2">No players added to this team squad yet.</p>
                @else
                    <div class="space-y-2">
                        @foreach($match->team2Players as $p)
                            <div class="p-3 rounded-xl bg-slate-50 dark:bg-white/5 border border-slate-200 dark:border-white/5 flex items-center justify-between text-xs hover:border-rose-400 dark:hover:border-rose-500/30 transition">
                                <div class="flex items-center gap-2.5 min-w-0">
                                    <div class="w-8 h-8 rounded-lg bg-rose-600 text-white font-black text-xs flex items-center justify-center shrink-0">
                                        {{ strtoupper(substr($p->player_name, 0, 1)) }}
                                    </div>
                                    <div class="min-w-0">
                                        <div class="font-bold text-slate-900 dark:text-white truncate flex items-center gap-1.5">
                                            @if($p->user_id)
                                                <a href="{{ route('profile.user', $p->user_id) }}" class="hover:underline text-rose-600 dark:text-rose-400">
                                                    {{ $p->player_name }}
                                                </a>
                                            @else
                                                <span>{{ $p->player_name }}</span>
                                            @endif
                                            @if($p->is_captain)<span class="px-1 rounded bg-red-600 text-[8px] font-black text-white">C</span>@endif
                                            @if($p->is_wicketkeeper)<span class="px-1 rounded bg-amber-600 text-[8px] font-black text-white">WK</span>@endif
                                        </div>
                                        <div class="text-[10px] text-slate-500 dark:text-slate-400">{{ $p->player_role }} @if($p->player_phone)• {{ $p->player_phone }}@endif</div>
                                    </div>
                                </div>
                                <div class="flex items-center gap-2 shrink-0">
                                    <div class="text-right font-mono text-[11px]">
                                        <div class="font-black text-amber-600 dark:text-amber-300">
                                            {{ $p->runs_scored }} <span class="text-[9px] text-slate-500 dark:text-slate-400">({{ $p->balls_faced }}b)</span>
                                        </div>
                                        @if($p->overs_bowled && $p->overs_bowled !== '0.0')
                                            <div class="text-[10px] text-rose-600 dark:text-rose-400">
                                                {{ $p->wickets_taken }}/{{ $p->runs_conceded }} <span class="text-[9px] text-slate-500">({{ $p->overs_bowled }}ov)</span>
                                            </div>
                                        @endif
                                    </div>
                                    @if($isOwner)
                                        <button type="button" 
                                                @click="openPlayerModal({{ json_encode($p) }})"
                                                class="p-1.5 rounded-lg bg-slate-200/80 hover:bg-slate-300 dark:bg-white/10 dark:hover:bg-white/20 text-slate-700 dark:text-white text-xs transition" title="Edit player score">
                                            ✏️
                                        </button>
                                    @endif
                                </div>
                            </div>
                        @endforeach
                    </div>
                @endif
            </div>
        </div>
        </div> <!-- End of Tab 3: Squads -->

    </div>

@if($isOwner)
    <!-- ============================================================== -->
    <!-- MODAL 1: WICKET DOWN - SELECT HOW OUT & NEXT BATSMAN -->
    <!-- ============================================================== -->
    <div x-cloak x-show="wicketModalOpen" 
         class="fixed inset-0 z-50 overflow-y-auto flex items-center justify-center p-4 bg-black/70 dark:bg-black/80 backdrop-blur-md"
         @keydown.escape.window="wicketModalOpen = false">
        <div class="relative bg-white dark:bg-slate-900 border-2 border-rose-400 dark:border-rose-500/50 rounded-3xl max-w-md w-full p-6 shadow-2xl space-y-5"
             @click.away="wicketModalOpen = false">
            <div class="flex items-center justify-between pb-3 border-b border-slate-200 dark:border-white/10">
                <div class="flex items-center gap-2.5">
                    <span class="w-8 h-8 rounded-lg bg-rose-600 text-white font-black flex items-center justify-center text-sm">☝️</span>
                    <h3 class="font-black text-lg text-slate-900 dark:text-white">Fall of Wicket!</h3>
                </div>
                <button type="button" @click="wicketModalOpen = false" class="text-slate-500 hover:text-slate-900 dark:text-slate-400 dark:hover:text-white font-bold">✕</button>
            </div>

            <div class="space-y-4 text-xs">
                <div>
                    <label class="block text-slate-700 dark:text-slate-300 font-bold mb-1 uppercase tracking-wider text-[10px]">How Was Out?</label>
                    <select x-model="wicketHowOut" class="w-full bg-slate-50 dark:bg-slate-950 border border-slate-300 dark:border-white/10 rounded-xl px-3 py-2.5 text-xs text-slate-900 dark:text-white">
                        <option value="bowled">🔴 Bowled (Clean Bowled)</option>
                        <option value="caught">🔴 Caught</option>
                        <option value="lbw">🔴 LBW</option>
                        <option value="run out">🔴 Run Out</option>
                        <option value="stumped">🔴 Stumped</option>
                        <option value="hit wicket">🔴 Hit Wicket</option>
                    </select>
                </div>

                <div>
                    <div class="flex items-center justify-between mb-1">
                        <label class="block text-slate-700 dark:text-slate-300 font-bold uppercase tracking-wider text-[10px]">Next Batsman Coming to Crease</label>
                        @if(!empty($defaultNextBatterId))
                            <span class="text-[10px] text-emerald-600 dark:text-emerald-400 font-bold flex items-center gap-1">⚡ Auto-Selected</span>
                        @endif
                    </div>
                    <select x-model="wicketNextBatterId" class="w-full bg-slate-50 dark:bg-slate-950 border border-slate-300 dark:border-white/10 rounded-xl px-3 py-2.5 text-xs text-slate-900 dark:text-white">
                        @if($availableNextBatsmen->isNotEmpty())
                            @foreach($availableNextBatsmen as $index => $pl)
                                <option value="{{ $pl->id }}">
                                    {{ $pl->player_name }} ({{ $pl->player_role }}){{ $index === 0 ? ' — Next In Line (Default)' : '' }}
                                </option>
                            @endforeach
                        @else
                            <option value="">⚠️ No batsmen left (All Out)</option>
                        @endif
                    </select>
                    @if($availableNextBatsmen->isNotEmpty())
                        <p class="text-[11px] text-slate-600 dark:text-slate-400 mt-1.5 flex items-center gap-1">
                            <span class="text-emerald-600 dark:text-emerald-400 font-bold">✓</span> If not selected, <strong class="text-slate-900 dark:text-white ml-0.5">{{ $availableNextBatsmen->first()->player_name }}</strong> will be selected automatically.
                        </p>
                    @else
                        <p class="text-[11px] text-rose-600 dark:text-rose-400 mt-1.5 font-medium">
                            ⚠️ All batsmen in this team have been dismissed (All Out / Inning Complete).
                        </p>
                    @endif
                </div>
            </div>

            <div class="flex items-center justify-end gap-3 pt-3 border-t border-slate-200 dark:border-white/10">
                <button type="button" @click="wicketModalOpen = false" class="px-4 py-2 rounded-xl text-xs font-bold text-slate-600 hover:text-slate-900 dark:text-slate-400 dark:hover:text-white">Cancel</button>
                <button type="button" @click="submitWicket()" 
                        class="px-6 py-2.5 rounded-xl bg-gradient-to-r from-rose-600 to-red-600 text-white font-black text-xs shadow-lg shadow-rose-600/30">
                    Confirm Wicket ☝️
                </button>
            </div>
        </div>
    </div>

    <!-- ============================================================== -->
    <!-- MODAL 2: OVER COMPLETE - SELECT NEW BOWLER -->
    <!-- ============================================================== -->
    <div x-cloak x-show="bowlerModalOpen" 
         class="fixed inset-0 z-50 overflow-y-auto flex items-center justify-center p-4 bg-black/70 dark:bg-black/80 backdrop-blur-md"
         @keydown.escape.window="bowlerModalOpen = false">
        <div class="relative bg-white dark:bg-slate-900 border-2 border-blue-400 dark:border-blue-500/50 rounded-3xl max-w-md w-full p-6 shadow-2xl space-y-5"
             @click.away="bowlerModalOpen = false">
            <div class="flex items-center justify-between pb-3 border-b border-slate-200 dark:border-white/10">
                <div class="flex items-center gap-2.5">
                    <span class="w-8 h-8 rounded-lg bg-blue-600 text-white font-black flex items-center justify-center text-sm">🎯</span>
                    <div>
                        <h3 class="font-black text-lg text-slate-900 dark:text-white">Over Completed!</h3>
                        <p class="text-[11px] text-slate-500 dark:text-slate-400">Strike has rotated. Choose bowler for the next over.</p>
                    </div>
                </div>
                <button type="button" @click="bowlerModalOpen = false" class="text-slate-500 hover:text-slate-900 dark:text-slate-400 dark:hover:text-white font-bold">✕</button>
            </div>

            <div class="space-y-4 text-xs">
                <div>
                    <div class="flex items-center justify-between mb-1">
                        <label class="block text-slate-700 dark:text-slate-300 font-bold uppercase tracking-wider text-[10px]">Select Bowler from {{ $activeBowlingTeam }}</label>
                        @if(!empty($defaultNewBowlerId))
                            <span class="text-[10px] text-blue-600 dark:text-blue-400 font-bold flex items-center gap-1">🎯 Auto-Selected</span>
                        @endif
                    </div>
                    <select x-model="newBowlerId" class="w-full bg-slate-50 dark:bg-slate-950 border border-slate-300 dark:border-white/10 rounded-xl px-3 py-2.5 text-xs text-slate-900 dark:text-white">
                        @if($availableBowlers->isNotEmpty())
                            @foreach($availableBowlers as $index => $bw)
                                <option value="{{ $bw->id }}">
                                    {{ $bw->player_name }} • {{ $bw->overs_bowled }} ov ({{ $bw->wickets_taken }}/{{ $bw->runs_conceded }}){{ $index === 0 ? ' — Next In Line (Default)' : '' }}
                                </option>
                            @endforeach
                        @else
                            <option value="">-- Choose Bowler --</option>
                            @foreach($bowlingSquad as $bw)
                                <option value="{{ $bw->id }}">
                                    {{ $bw->player_name }} • {{ $bw->overs_bowled }} ov ({{ $bw->wickets_taken }}/{{ $bw->runs_conceded }})
                                </option>
                            @endforeach
                        @endif
                    </select>
                </div>
            </div>

            <div class="flex items-center justify-end gap-3 pt-3 border-t border-slate-200 dark:border-white/10">
                <button type="button" @click="bowlerModalOpen = false" class="px-4 py-2 rounded-xl text-xs font-bold text-slate-600 hover:text-slate-900 dark:text-slate-400 dark:hover:text-white">Cancel</button>
                <button type="button" @click="submitNewBowler()" 
                        class="px-6 py-2.5 rounded-xl bg-gradient-to-r from-blue-600 to-indigo-600 text-white font-black text-xs shadow-lg shadow-blue-600/30">
                    Start Next Over 🎯
                </button>
            </div>
        </div>
    </div>

    <!-- ============================================================== -->
    <!-- MODAL 3: OPENERS & OPENING BOWLER SELECTOR -->
    <!-- ============================================================== -->
    <div x-cloak x-show="openersModalOpen" 
         class="fixed inset-0 z-50 overflow-y-auto flex items-center justify-center p-4 bg-black/70 dark:bg-black/80 backdrop-blur-md"
         @keydown.escape.window="openersModalOpen = false">
        <div class="relative bg-white dark:bg-slate-900 border border-slate-200 dark:border-white/20 rounded-3xl max-w-md w-full p-6 shadow-2xl space-y-5"
             @click.away="openersModalOpen = false">
            <div class="flex items-center justify-between pb-3 border-b border-slate-200 dark:border-white/10">
                <div class="flex items-center gap-2.5">
                    <span class="w-8 h-8 rounded-lg bg-emerald-600 text-white font-black flex items-center justify-center text-sm">🏏</span>
                    <h3 class="font-black text-lg text-slate-900 dark:text-white">Select Opening Pair & Bowler</h3>
                </div>
                <button type="button" @click="openersModalOpen = false" class="text-slate-500 hover:text-slate-900 dark:text-slate-400 dark:hover:text-white font-bold">✕</button>
            </div>

            <div class="space-y-4 text-xs">
                <div>
                    <label class="block text-slate-700 dark:text-slate-300 font-bold mb-1 uppercase tracking-wider text-[10px]">Striker (Batter 1)</label>
                    <select x-model="selectStrikerId" class="w-full bg-slate-50 dark:bg-slate-950 border border-slate-300 dark:border-white/10 rounded-xl px-3 py-2.5 text-xs text-slate-900 dark:text-white">
                        <option value="">-- Choose Striker --</option>
                        @foreach($battingSquad as $p)
                            <option value="{{ $p->id }}">{{ $p->player_name }} ({{ $p->player_role }})</option>
                        @endforeach
                    </select>
                </div>

                <div>
                    <label class="block text-slate-700 dark:text-slate-300 font-bold mb-1 uppercase tracking-wider text-[10px]">Non-Striker (Batter 2)</label>
                    <select x-model="selectNonStrikerId" class="w-full bg-slate-50 dark:bg-slate-950 border border-slate-300 dark:border-white/10 rounded-xl px-3 py-2.5 text-xs text-slate-900 dark:text-white">
                        <option value="">-- Choose Non-Striker --</option>
                        @foreach($battingSquad as $p)
                            <option value="{{ $p->id }}">{{ $p->player_name }} ({{ $p->player_role }})</option>
                        @endforeach
                    </select>
                </div>

                <div>
                    <label class="block text-slate-700 dark:text-slate-300 font-bold mb-1 uppercase tracking-wider text-[10px]">Opening Bowler (from {{ $activeBowlingTeam }})</label>
                    <select x-model="selectBowlerId" class="w-full bg-slate-50 dark:bg-slate-950 border border-slate-300 dark:border-white/10 rounded-xl px-3 py-2.5 text-xs text-slate-900 dark:text-white">
                        <option value="">-- Choose Opening Bowler --</option>
                        @foreach($bowlingSquad as $p)
                            <option value="{{ $p->id }}">{{ $p->player_name }} ({{ $p->player_role }})</option>
                        @endforeach
                    </select>
                </div>
            </div>

            <div class="flex items-center justify-end gap-3 pt-3 border-t border-slate-200 dark:border-white/10">
                <button type="button" @click="openersModalOpen = false" class="px-4 py-2 rounded-xl text-xs font-bold text-slate-600 hover:text-slate-900 dark:text-slate-400 dark:hover:text-white">Cancel</button>
                <button type="button" @click="submitOpeners()" 
                        class="px-6 py-2.5 rounded-xl bg-gradient-to-r from-emerald-600 to-teal-600 text-white font-black text-xs shadow-lg shadow-emerald-600/30">
                    Confirm & Start ⚡
                </button>
            </div>
        </div>
    </div>

    <!-- ============================================================== -->
    <!-- MODAL 4: CRICHEROES INDIVIDUAL PLAYER STATS SCORER MODAL -->
    <!-- ============================================================== -->
    <div x-cloak x-show="playerModalOpen" 
         class="fixed inset-0 z-50 overflow-y-auto flex items-center justify-center p-4 bg-black/70 dark:bg-black/80 backdrop-blur-md"
         @keydown.escape.window="playerModalOpen = false">
        <div class="relative bg-white dark:bg-slate-900 border border-slate-200 dark:border-white/10 rounded-3xl max-w-lg w-full p-6 sm:p-7 shadow-2xl space-y-5"
             @click.away="playerModalOpen = false">

            <!-- Modal Header -->
            <div class="flex items-center justify-between pb-4 border-b border-slate-200 dark:border-white/10">
                <div class="flex items-center gap-3">
                    <div class="w-10 h-10 rounded-xl bg-gradient-to-tr from-red-600 to-rose-600 text-white font-black text-base flex items-center justify-center shadow-lg">
                        🏏
                    </div>
                    <div>
                        <span class="text-[10px] font-black uppercase text-red-600 dark:text-red-500 tracking-wider">CRICHEROES PLAYER SCORER</span>
                        <h3 class="font-black text-lg text-slate-900 dark:text-white" x-text="selectedPlayer ? selectedPlayer.player_name : 'Player'"></h3>
                        <div class="text-[11px] text-slate-500 dark:text-slate-400 flex items-center gap-2">
                            <span x-text="selectedPlayer ? selectedPlayer.team_name : ''"></span>
                            <span x-text="selectedPlayer && selectedPlayer.player_phone ? '• 📱 ' + selectedPlayer.player_phone : ''"></span>
                        </div>
                    </div>
                </div>
                <button type="button" @click="playerModalOpen = false" class="text-slate-500 hover:text-slate-900 dark:text-slate-400 dark:hover:text-white text-lg font-bold">✕</button>
            </div>

            <!-- Batting Card Inputs -->
            <div class="p-4 rounded-2xl bg-slate-50 dark:bg-white/5 border border-slate-200 dark:border-white/5 space-y-3">
                <div class="flex items-center justify-between">
                    <span class="text-xs font-black uppercase text-amber-600 dark:text-amber-400 flex items-center gap-1.5">
                        <span>🏏 Batting Performance (Runs & Balls)</span>
                    </span>
                    <!-- Quick Increment Buttons -->
                    <div class="flex items-center gap-1 text-[10px] font-bold">
                        <button type="button" @click="editRuns = parseInt(editRuns || 0) + 1; editBalls = parseInt(editBalls || 0) + 1" class="px-2 py-0.5 rounded bg-slate-200 hover:bg-slate-300 dark:bg-white/10 dark:hover:bg-white/20 text-slate-800 dark:text-white">+1</button>
                        <button type="button" @click="editRuns = parseInt(editRuns || 0) + 4; editBalls = parseInt(editBalls || 0) + 1; editFours = parseInt(editFours || 0) + 1" class="px-2 py-0.5 rounded bg-blue-600 text-white">+4</button>
                        <button type="button" @click="editRuns = parseInt(editRuns || 0) + 6; editBalls = parseInt(editBalls || 0) + 1; editSixes = parseInt(editSixes || 0) + 1" class="px-2 py-0.5 rounded bg-purple-600 text-white">+6</button>
                    </div>
                </div>

                <div class="grid grid-cols-2 sm:grid-cols-4 gap-3 text-xs">
                    <div>
                        <label class="block text-[10px] font-bold text-slate-600 dark:text-slate-400 mb-1">Runs Scored</label>
                        <input type="number" x-model="editRuns" min="0" class="w-full bg-white dark:bg-slate-950 border border-slate-300 dark:border-white/10 rounded-xl px-3 py-2 text-slate-900 dark:text-white font-mono font-bold text-sm">
                    </div>
                    <div>
                        <label class="block text-[10px] font-bold text-slate-600 dark:text-slate-400 mb-1">Balls Faced</label>
                        <input type="number" x-model="editBalls" min="0" class="w-full bg-white dark:bg-slate-950 border border-slate-300 dark:border-white/10 rounded-xl px-3 py-2 text-slate-900 dark:text-white font-mono text-sm">
                    </div>
                    <div>
                        <label class="block text-[10px] font-bold text-slate-600 dark:text-slate-400 mb-1">4s (Fours)</label>
                        <input type="number" x-model="editFours" min="0" class="w-full bg-white dark:bg-slate-950 border border-slate-300 dark:border-white/10 rounded-xl px-3 py-2 text-slate-900 dark:text-white font-mono text-sm">
                    </div>
                    <div>
                        <label class="block text-[10px] font-bold text-slate-600 dark:text-slate-400 mb-1">6s (Sixes)</label>
                        <input type="number" x-model="editSixes" min="0" class="w-full bg-white dark:bg-slate-950 border border-slate-300 dark:border-white/10 rounded-xl px-3 py-2 text-slate-900 dark:text-white font-mono text-sm">
                    </div>
                </div>

                <div>
                    <label class="block text-[10px] font-bold text-slate-600 dark:text-slate-400 mb-1">Dismissal Status</label>
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-2">
                        <select x-model="editDismissal" class="w-full bg-white dark:bg-slate-950 border border-slate-300 dark:border-white/10 rounded-xl px-3 py-2 text-xs text-slate-900 dark:text-white">
                            <option value="not out">🟢 not out</option>
                            <option value="bowled">🔴 Bowled (b Bowler)</option>
                            <option value="caught">🔴 Caught (c Fielder b Bowler)</option>
                            <option value="lbw">🔴 LBW</option>
                            <option value="run out">🔴 Run Out</option>
                            <option value="stumped">🔴 Stumped (st Keeper b Bowler)</option>
                            <option value="hit wicket">🔴 Hit Wicket</option>
                            <option value="dnb">⚪ dnb (Did not bat)</option>
                        </select>
                        <input type="text" x-model="editDismissal" placeholder="Custom: c Aman b Rohit" 
                               class="w-full bg-white dark:bg-slate-950 border border-slate-300 dark:border-white/10 rounded-xl px-3 py-2 text-xs text-slate-900 dark:text-white">
                    </div>
                </div>
            </div>

            <!-- Bowling Card Inputs -->
            <div class="p-4 rounded-2xl bg-slate-50 dark:bg-white/5 border border-slate-200 dark:border-white/5 space-y-3">
                <div class="flex items-center justify-between">
                    <span class="text-xs font-black uppercase text-rose-600 dark:text-rose-400 flex items-center gap-1.5">
                        <span>🎯 Bowling Performance (Wickets & Overs)</span>
                    </span>
                    <!-- Quick Increment Buttons -->
                    <div class="flex items-center gap-1 text-[10px] font-bold">
                        <button type="button" @click="editWickets = parseInt(editWickets || 0) + 1" class="px-2 py-0.5 rounded bg-rose-600 text-white">+1 Wicket</button>
                    </div>
                </div>

                <div class="grid grid-cols-2 sm:grid-cols-4 gap-3 text-xs">
                    <div>
                        <label class="block text-[10px] font-bold text-slate-600 dark:text-slate-400 mb-1">Overs (e.g. 4.0)</label>
                        <input type="text" x-model="editOvers" placeholder="4.0" class="w-full bg-white dark:bg-slate-950 border border-slate-300 dark:border-white/10 rounded-xl px-3 py-2 text-slate-900 dark:text-white font-mono text-sm">
                    </div>
                    <div>
                        <label class="block text-[10px] font-bold text-slate-600 dark:text-slate-400 mb-1">Maidens</label>
                        <input type="number" x-model="editMaidens" min="0" class="w-full bg-white dark:bg-slate-950 border border-slate-300 dark:border-white/10 rounded-xl px-3 py-2 text-slate-900 dark:text-white font-mono text-sm">
                    </div>
                    <div>
                        <label class="block text-[10px] font-bold text-slate-600 dark:text-slate-400 mb-1">Runs Conceded</label>
                        <input type="number" x-model="editRunsConceded" min="0" class="w-full bg-white dark:bg-slate-950 border border-slate-300 dark:border-white/10 rounded-xl px-3 py-2 text-slate-900 dark:text-white font-mono text-sm">
                    </div>
                    <div>
                        <label class="block text-[10px] font-bold text-slate-600 dark:text-slate-400 mb-1">Wickets Taken</label>
                        <input type="number" x-model="editWickets" min="0" max="10" class="w-full bg-white dark:bg-slate-950 border border-slate-300 dark:border-white/10 rounded-xl px-3 py-2 text-slate-900 dark:text-white font-mono font-bold text-sm">
                    </div>
                </div>
            </div>

            <!-- Sync Checkbox -->
            <div class="flex items-center gap-2 px-1">
                <input type="checkbox" id="syncTeam" x-model="editSyncTeam" class="rounded bg-white dark:bg-slate-950 border-slate-300 dark:border-white/20 text-red-600 focus:ring-0">
                <label for="syncTeam" class="text-xs text-slate-700 dark:text-slate-300">
                    ⚡ Auto-update Team Total Runs & Wickets from players
                </label>
            </div>

            <!-- Modal Actions -->
            <div class="flex items-center justify-end gap-3 pt-3 border-t border-slate-200 dark:border-white/10">
                <button type="button" @click="playerModalOpen = false" class="px-4 py-2 rounded-xl text-xs font-bold text-slate-600 hover:text-slate-900 dark:text-slate-400 dark:hover:text-white">
                    Cancel
                </button>
                <button type="button" @click="savePlayerStats()" 
                        class="px-6 py-2.5 rounded-xl bg-gradient-to-r from-red-600 to-rose-600 hover:from-red-500 hover:to-rose-500 text-white font-extrabold text-xs shadow-lg shadow-red-600/30 transition transform active:scale-95 flex items-center gap-2">
                    <span x-show="!isSavingPlayer">Save Player Stats & Sync Passport ⚡</span>
                    <span x-show="isSavingPlayer">Saving...</span>
                </button>
            </div>

        </div>
    </div>
@endif

    <!-- ============================================================== -->
    <!-- MODAL 5: CRICHEROES PLAYER CAREER PROFILE & PASSPORT MODAL -->
    <!-- ============================================================== -->
    <div x-cloak x-show="careerModalOpen" 
         class="fixed inset-0 z-50 overflow-y-auto flex items-center justify-center p-3 sm:p-5 bg-black/75 dark:bg-black/85 backdrop-blur-md"
         @keydown.escape.window="careerModalOpen = false">
        <div class="relative bg-white dark:bg-slate-900 border border-slate-200 dark:border-white/15 rounded-3xl max-w-lg w-full p-4 sm:p-6 shadow-2xl space-y-4 max-h-[92vh] overflow-y-auto"
             @click.away="careerModalOpen = false">
            
            <!-- Close Button -->
            <button type="button" @click="careerModalOpen = false" 
                    class="absolute top-4 right-4 w-8 h-8 rounded-full bg-slate-100 hover:bg-slate-200 dark:bg-white/10 dark:hover:bg-white/20 text-slate-600 hover:text-slate-900 dark:text-slate-300 dark:hover:text-white flex items-center justify-center font-bold text-sm transition z-20">
                ✕
            </button>

            <!-- Loading Spinner State -->
            <template x-if="careerLoading">
                <div class="py-16 flex flex-col items-center justify-center gap-3">
                    <div class="w-10 h-10 border-4 border-blue-500 border-t-transparent rounded-full animate-spin"></div>
                    <p class="text-xs font-bold text-slate-600 dark:text-slate-300">Loading CricApp Career Passport...</p>
                </div>
            </template>

            <!-- Error State -->
            <template x-if="!careerLoading && careerError">
                <div class="py-10 text-center space-y-3">
                    <div class="text-3xl">⚠️</div>
                    <p class="text-xs text-rose-600 dark:text-rose-400 font-bold" x-text="careerError"></p>
                    <button type="button" @click="careerModalOpen = false" class="px-4 py-2 rounded-xl bg-slate-100 hover:bg-slate-200 dark:bg-white/10 dark:hover:bg-white/20 text-xs font-bold text-slate-800 dark:text-white">Close</button>
                </div>
            </template>

            <!-- Loaded Career Profile Content -->
            <template x-if="!careerLoading && careerData">
                <div class="space-y-4">
                    <!-- Player Header Card -->
                    <div class="p-4 sm:p-5 rounded-2xl bg-gradient-to-br from-blue-50 via-white to-slate-50 dark:from-blue-900/40 dark:via-slate-900 dark:to-slate-950 border border-blue-200 dark:border-blue-500/30 flex items-start gap-3.5 relative overflow-hidden">
                        <div class="absolute -right-6 -bottom-6 text-7xl opacity-5 pointer-events-none select-none">🏏</div>
                        <img :src="careerData.player.avatar_url" 
                             :alt="careerData.player.name" 
                             class="w-14 h-14 sm:w-16 sm:h-16 rounded-2xl object-cover border-2 border-blue-300 dark:border-blue-400/40 shadow-lg shrink-0">
                        <div class="min-w-0 flex-1">
                            <div class="flex items-center gap-1.5 flex-wrap">
                                <span class="px-2 py-0.5 rounded bg-blue-100 dark:bg-blue-600/30 text-blue-700 dark:text-blue-300 border border-blue-200 dark:border-blue-500/30 text-[9px] font-black uppercase tracking-wider">
                                    PLAYER PASSPORT
                                </span>
                                <template x-if="careerData.player.is_captain">
                                    <span class="px-1.5 py-0.5 rounded bg-red-600 text-white text-[9px] font-black">CAPTAIN</span>
                                </template>
                                <template x-if="careerData.player.is_wicketkeeper">
                                    <span class="px-1.5 py-0.5 rounded bg-amber-600 text-white text-[9px] font-black">WK</span>
                                </template>
                            </div>
                            <h3 class="text-base sm:text-lg font-black text-slate-900 dark:text-white truncate mt-1" x-text="careerData.player.name"></h3>
                            <div class="text-xs text-slate-700 dark:text-slate-300 flex items-center gap-1.5 flex-wrap mt-0.5">
                                <span class="text-blue-600 dark:text-blue-400 font-bold" x-text="careerData.player.role"></span>
                                <span class="text-slate-400 dark:text-slate-500">•</span>
                                <span class="text-slate-700 dark:text-slate-300 truncate" x-text="careerData.player.team"></span>
                            </div>
                            <div class="text-[11px] text-slate-600 dark:text-slate-400 mt-1 flex items-center gap-2 flex-wrap">
                                <span x-text="'📍 ' + careerData.player.city"></span>
                                <template x-if="careerData.player.profile_url">
                                    <a :href="careerData.player.profile_url" 
                                       class="text-blue-600 dark:text-blue-400 hover:text-blue-500 dark:hover:text-blue-300 hover:underline font-bold flex items-center gap-1 text-[11px]">
                                        <span>Full Social Profile</span>
                                        <span>➔</span>
                                    </a>
                                </template>
                            </div>
                        </div>
                    </div>

                    <!-- Career Navigation Tabs -->
                    <div class="flex items-center gap-1.5 p-1 rounded-xl bg-slate-100 dark:bg-white/5 border border-slate-200 dark:border-white/5 text-xs font-bold">
                        <button type="button" 
                                @click="careerTab = 'batting'"
                                class="flex-1 py-2 rounded-lg transition text-center flex items-center justify-center gap-1.5"
                                :class="careerTab === 'batting' ? 'bg-gradient-to-r from-blue-600 to-indigo-600 text-white shadow-md' : 'text-slate-600 hover:text-slate-900 dark:text-slate-400 dark:hover:text-white'">
                            <span>🏏 Batting</span>
                        </button>
                        <button type="button" 
                                @click="careerTab = 'bowling'"
                                class="flex-1 py-2 rounded-lg transition text-center flex items-center justify-center gap-1.5"
                                :class="careerTab === 'bowling' ? 'bg-gradient-to-r from-rose-600 to-red-600 text-white shadow-md' : 'text-slate-600 hover:text-slate-900 dark:text-slate-400 dark:hover:text-white'">
                            <span>🎯 Bowling</span>
                        </button>
                        <button type="button" 
                                @click="careerTab = 'matches'"
                                class="flex-1 py-2 rounded-lg transition text-center flex items-center justify-center gap-1.5"
                                :class="careerTab === 'matches' ? 'bg-gradient-to-r from-emerald-600 to-teal-600 text-white shadow-md' : 'text-slate-600 hover:text-slate-900 dark:text-slate-400 dark:hover:text-white'">
                            <span>📋 Recent Form</span>
                        </button>
                    </div>

                    <!-- TAB 1: BATTING CAREER STATS -->
                    <div x-show="careerTab === 'batting'" class="space-y-3">
                        <!-- Key Highlights Strip -->
                        <div class="grid grid-cols-4 gap-2 text-center">
                            <div class="p-2.5 rounded-xl bg-slate-50 dark:bg-white/5 border border-slate-200 dark:border-white/5">
                                <div class="text-[10px] text-slate-500 dark:text-slate-400 font-bold uppercase">Runs</div>
                                <div class="text-base sm:text-lg font-black text-amber-600 dark:text-amber-300 font-mono" x-text="careerData.batting.runs"></div>
                            </div>
                            <div class="p-2.5 rounded-xl bg-slate-50 dark:bg-white/5 border border-slate-200 dark:border-white/5">
                                <div class="text-[10px] text-slate-500 dark:text-slate-400 font-bold uppercase">Highest</div>
                                <div class="text-base sm:text-lg font-black text-slate-900 dark:text-white font-mono" x-text="careerData.batting.highest"></div>
                            </div>
                            <div class="p-2.5 rounded-xl bg-slate-50 dark:bg-white/5 border border-slate-200 dark:border-white/5">
                                <div class="text-[10px] text-slate-500 dark:text-slate-400 font-bold uppercase">Average</div>
                                <div class="text-base sm:text-lg font-black text-emerald-600 dark:text-emerald-400 font-mono" x-text="careerData.batting.average"></div>
                            </div>
                            <div class="p-2.5 rounded-xl bg-slate-50 dark:bg-white/5 border border-slate-200 dark:border-white/5">
                                <div class="text-[10px] text-slate-500 dark:text-slate-400 font-bold uppercase">SR</div>
                                <div class="text-base sm:text-lg font-black text-blue-600 dark:text-blue-400 font-mono" x-text="careerData.batting.strike_rate"></div>
                            </div>
                        </div>

                        <!-- Complete Batting Metrics Grid -->
                        <div class="p-3.5 rounded-2xl bg-slate-50 dark:bg-white/5 border border-slate-200 dark:border-white/5">
                            <div class="grid grid-cols-3 sm:grid-cols-4 gap-2.5 text-xs">
                                <div>
                                    <span class="text-[10px] text-slate-500 dark:text-slate-400 block">Matches</span>
                                    <span class="font-black text-slate-900 dark:text-white font-mono text-sm" x-text="careerData.batting.matches"></span>
                                </div>
                                <div>
                                    <span class="text-[10px] text-slate-500 dark:text-slate-400 block">Innings</span>
                                    <span class="font-black text-slate-900 dark:text-white font-mono text-sm" x-text="careerData.batting.innings"></span>
                                </div>
                                <div>
                                    <span class="text-[10px] text-slate-500 dark:text-slate-400 block">Balls Faced</span>
                                    <span class="font-black text-slate-900 dark:text-white font-mono text-sm" x-text="careerData.batting.balls"></span>
                                </div>
                                <div>
                                    <span class="text-[10px] text-slate-500 dark:text-slate-400 block">Not Outs</span>
                                    <span class="font-black text-emerald-600 dark:text-emerald-400 font-mono text-sm" x-text="careerData.batting.not_outs"></span>
                                </div>
                                <div>
                                    <span class="text-[10px] text-slate-500 dark:text-slate-400 block">Fours (4s)</span>
                                    <span class="font-black text-slate-900 dark:text-white font-mono text-sm" x-text="careerData.batting.fours"></span>
                                </div>
                                <div>
                                    <span class="text-[10px] text-slate-500 dark:text-slate-400 block">Sixes (6s)</span>
                                    <span class="font-black text-slate-900 dark:text-white font-mono text-sm" x-text="careerData.batting.sixes"></span>
                                </div>
                                <div>
                                    <span class="text-[10px] text-slate-500 dark:text-slate-400 block">Fifties (50s)</span>
                                    <span class="font-black text-amber-600 dark:text-amber-400 font-mono text-sm" x-text="careerData.batting.fifties"></span>
                                </div>
                                <div>
                                    <span class="text-[10px] text-slate-500 dark:text-slate-400 block">Hundreds (100s)</span>
                                    <span class="font-black text-purple-600 dark:text-purple-400 font-mono text-sm" x-text="careerData.batting.hundreds"></span>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- TAB 2: BOWLING CAREER STATS -->
                    <div x-show="careerTab === 'bowling'" class="space-y-3">
                        <!-- Key Highlights Strip -->
                        <div class="grid grid-cols-4 gap-2 text-center">
                            <div class="p-2.5 rounded-xl bg-slate-50 dark:bg-white/5 border border-slate-200 dark:border-white/5">
                                <div class="text-[10px] text-slate-500 dark:text-slate-400 font-bold uppercase">Wickets</div>
                                <div class="text-base sm:text-lg font-black text-rose-600 dark:text-rose-400 font-mono" x-text="careerData.bowling.wickets"></div>
                            </div>
                            <div class="p-2.5 rounded-xl bg-slate-50 dark:bg-white/5 border border-slate-200 dark:border-white/5">
                                <div class="text-[10px] text-slate-500 dark:text-slate-400 font-bold uppercase">Best</div>
                                <div class="text-base sm:text-lg font-black text-slate-900 dark:text-white font-mono" x-text="careerData.bowling.best"></div>
                            </div>
                            <div class="p-2.5 rounded-xl bg-slate-50 dark:bg-white/5 border border-slate-200 dark:border-white/5">
                                <div class="text-[10px] text-slate-500 dark:text-slate-400 font-bold uppercase">Economy</div>
                                <div class="text-base sm:text-lg font-black text-emerald-600 dark:text-emerald-400 font-mono" x-text="careerData.bowling.economy"></div>
                            </div>
                            <div class="p-2.5 rounded-xl bg-slate-50 dark:bg-white/5 border border-slate-200 dark:border-white/5">
                                <div class="text-[10px] text-slate-500 dark:text-slate-400 font-bold uppercase">Average</div>
                                <div class="text-base sm:text-lg font-black text-blue-600 dark:text-blue-400 font-mono" x-text="careerData.bowling.average"></div>
                            </div>
                        </div>

                        <!-- Complete Bowling Metrics Grid -->
                        <div class="p-3.5 rounded-2xl bg-slate-50 dark:bg-white/5 border border-slate-200 dark:border-white/5">
                            <div class="grid grid-cols-3 sm:grid-cols-4 gap-2.5 text-xs">
                                <div>
                                    <span class="text-[10px] text-slate-500 dark:text-slate-400 block">Innings Bowled</span>
                                    <span class="font-black text-slate-900 dark:text-white font-mono text-sm" x-text="careerData.bowling.innings"></span>
                                </div>
                                <div>
                                    <span class="text-[10px] text-slate-500 dark:text-slate-400 block">Overs</span>
                                    <span class="font-black text-slate-900 dark:text-white font-mono text-sm" x-text="careerData.bowling.overs"></span>
                                </div>
                                <div>
                                    <span class="text-[10px] text-slate-500 dark:text-slate-400 block">Maidens</span>
                                    <span class="font-black text-slate-900 dark:text-white font-mono text-sm" x-text="careerData.bowling.maidens"></span>
                                </div>
                                <div>
                                    <span class="text-[10px] text-slate-500 dark:text-slate-400 block">Runs Conceded</span>
                                    <span class="font-black text-slate-900 dark:text-white font-mono text-sm" x-text="careerData.bowling.runs_conceded"></span>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- TAB 3: RECENT MATCHES FORM -->
                    <div x-show="careerTab === 'matches'" class="space-y-2">
                        <template x-if="careerData.recent_matches && careerData.recent_matches.length > 0">
                            <div class="space-y-2">
                                <template x-for="rm in careerData.recent_matches" :key="rm.match_id">
                                    <div class="p-3 rounded-xl bg-slate-50 dark:bg-white/5 border border-slate-200 dark:border-white/5 flex items-center justify-between gap-3 text-xs">
                                        <div class="min-w-0">
                                            <div class="font-bold text-slate-900 dark:text-white truncate" x-text="rm.title"></div>
                                            <div class="text-[10px] text-slate-500 dark:text-slate-400 flex items-center gap-1.5 mt-0.5">
                                                <span x-text="rm.date"></span>
                                                <span>•</span>
                                                <span class="text-slate-700 dark:text-slate-300" x-text="rm.team"></span>
                                            </div>
                                        </div>
                                        <div class="text-right shrink-0">
                                            <div class="font-mono font-bold text-amber-600 dark:text-amber-300" x-text="rm.runs + ' (' + rm.balls + 'b)'"></div>
                                            <div class="text-[10px] font-mono text-slate-500 dark:text-slate-400" x-text="rm.overs + ' ov, ' + rm.wickets + '/' + rm.runs_conceded"></div>
                                        </div>
                                    </div>
                                </template>
                            </div>
                        </template>
                        <template x-if="!careerData.recent_matches || careerData.recent_matches.length === 0">
                            <div class="py-8 text-center text-slate-500 italic text-xs">
                                No recent match history recorded for this player yet.
                            </div>
                        </template>
                    </div>

                    <!-- Modal Bottom Actions -->
                    <div class="flex items-center justify-between gap-3 pt-3 border-t border-slate-200 dark:border-white/10">
                        <template x-if="careerData.player.profile_url">
                            <a :href="careerData.player.profile_url" 
                               class="px-4 py-2 rounded-xl bg-blue-50 dark:bg-blue-600/30 hover:bg-blue-100 dark:hover:bg-blue-600/50 text-blue-700 dark:text-blue-300 border border-blue-200 dark:border-blue-500/30 text-xs font-bold transition flex items-center gap-1.5">
                                <span>📱 Social Profile</span>
                            </a>
                        </template>
                        <template x-if="!careerData.player.profile_url">
                            <span class="text-[10px] text-slate-500 italic">Unregistered / Guest Squad Member</span>
                        </template>
                        <button type="button" @click="careerModalOpen = false" 
                                class="px-5 py-2 rounded-xl bg-slate-100 hover:bg-slate-200 dark:bg-white/10 dark:hover:bg-white/20 text-slate-800 dark:text-white font-bold text-xs transition">
                            Close
                        </button>
                    </div>
                </div>
            </template>

        </div>
    </div>

@include('matches.partials.wagon-wheel-modal')
</div>
@endsection
