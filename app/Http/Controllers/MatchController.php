<?php

namespace App\Http\Controllers;

use App\Models\CricketMatch;
use App\Models\MatchPlayer;
use App\Models\MatchPost;
use App\Models\PostComment;
use App\Models\Score;
use App\Models\Team;
use App\Models\User;
use App\Services\CricketDataService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class MatchController extends Controller
{
    /**
     * Check whether the user is a platform administrator.
     */
    protected function isAdminUser(?\App\Models\User $user): bool
    {
        if (!$user) {
            return false;
        }
        if ((bool) ($user->is_admin ?? false)) {
            return true;
        }
        $email = strtolower(trim((string) $user->email));
        $adminEmails = array_filter([
            'shubhamthakurst0007@gmail.com',
            'shubhamthakurst007@gmail.com',
            'shubhamthakurst07@gmail.com',
            strtolower(trim((string) env('ADMIN_EMAIL', ''))),
        ]);
        return in_array($email, $adminEmails, true);
    }

    /**
     * Matches Center & Organizer Arena.
     */
    public function index(Request $request): View
    {
        $user = $request->user() ?: Auth::user();
        $userId = $user?->id;
        $isAdmin = $this->isAdminUser($user);

        // 1. Identify User's Associated & Network Matches (Creator, Squad Player, Followed Creators)
        $userOwnedIds = [];
        $userPlayingIds = [];
        $followingMatchIds = [];
        $networkMatchIds = [];

        if ($user) {
            $userOwnedIds = CricketMatch::where('user_id', $userId)->pluck('id')->toArray();

            $userPlayingIds = MatchPlayer::where(function ($q) use ($user, $userId) {
                    $q->where('user_id', $userId)
                        ->when($user->phone, fn ($pq) => $pq->orWhere('player_phone', $user->phone))
                        ->orWhere('player_name', $user->name);
                })
                ->distinct()
                ->pluck('match_id')
                ->toArray();

            $followingIds = $user->following()->pluck('users.id')->toArray();
            if (!empty($followingIds)) {
                $followingMatchIds = CricketMatch::whereIn('user_id', $followingIds)->pluck('id')->toArray();
            }

            $networkMatchIds = array_values(array_unique(array_merge($userOwnedIds, $userPlayingIds, $followingMatchIds)));
        }

        // 2. Query Builder with Eager Loading (index cards only need scores & creator)
        $query = CricketMatch::with([
            'scores:id,match_id,inning_number,batting_team,runs,wickets,overs,status',
            'user',
        ]);

        // Scope filter: Admin & guests default to 'all'; regular logged-in users default to 'my' (their own organized matches)
        $scope = $request->get('scope', ($user && !$isAdmin) ? 'my' : 'all');
        if ($scope === 'my' && $user) {
            $query->where('user_id', $userId);
        }

        // 3. Search Filter: Tournament, Player Name, Ground/Venue, or Teams
        $search = trim((string) $request->get('search', ''));
        if (!empty($search)) {
            $query->where(function ($q) use ($search) {
                $q->where('tournament_name', 'LIKE', "%{$search}%")
                    ->orWhere('venue', 'LIKE', "%{$search}%")
                    ->orWhere('team1_name', 'LIKE', "%{$search}%")
                    ->orWhere('team2_name', 'LIKE', "%{$search}%")
                    ->orWhereHas('players', function ($pq) use ($search) {
                        $pq->where('player_name', 'LIKE', "%{$search}%");
                    });
            });
        }

        // 4. Status tab filter
        $tab = $request->get('tab', 'all');
        if ($tab === 'live') {
            $query->where('status', 'live');
        } elseif ($tab === 'upcoming' || $tab === 'scheduled') {
            $query->where('status', 'scheduled');
        } elseif ($tab === 'completed') {
            $query->where('status', 'completed');
        }

        // 5. Ordering:
        // For Admin viewing All Records: show LIVE first, then Scheduled, then latest created matches across ALL organizers.
        // For regular users viewing 'all' community scope: prioritize user's own & network matches.
        if ($isAdmin && $scope === 'all') {
            $query->orderByRaw("CASE WHEN status = 'live' THEN 0 WHEN status = 'scheduled' THEN 1 ELSE 2 END ASC")
                ->orderByDesc('created_at')
                ->orderByDesc('id');
        } elseif ($user && !empty($networkMatchIds)) {
            $ownedList = !empty($userOwnedIds) ? implode(',', $userOwnedIds) : '0';
            $networkList = implode(',', $networkMatchIds);
            $query->orderByRaw("CASE 
                WHEN id IN ({$ownedList}) THEN 1 
                WHEN id IN ({$networkList}) THEN 2 
                ELSE 3 
            END ASC");
        }

        $isDefaultGuest = empty($search) && ($tab === 'all') && ($scope === 'all') && !$user;
        $page = (int) $request->get('page', 1);

        $defaultPaginator = new \Illuminate\Pagination\LengthAwarePaginator([], 0, 12, $page, ['path' => $request->url()]);
        $defaultStats = ['total' => 0, 'live' => 0, 'upcoming' => 0, 'completed' => 0, 'my_network_count' => 0];

        try {
            if ($isDefaultGuest) {
                $bundle = \Illuminate\Support\Facades\Cache::remember("matches_index_page_{$page}", 120, function () use ($query) {
                    $statusCounts = CricketMatch::selectRaw('status, COUNT(*) as cnt')
                        ->groupBy('status')
                        ->pluck('cnt', 'status');

                    return [
                        'matches' => $query->orderByDesc('match_date')->orderByDesc('created_at')->paginate(12),
                        'stats' => [
                            'total' => (int) $statusCounts->sum(),
                            'live' => (int) ($statusCounts['live'] ?? 0),
                            'upcoming' => (int) ($statusCounts['scheduled'] ?? 0),
                            'completed' => (int) ($statusCounts['completed'] ?? 0),
                            'my_network_count' => 0,
                        ],
                    ];
                });
                $matches = $bundle['matches'] ?? $defaultPaginator;
                $stats = $bundle['stats'] ?? $defaultStats;
            } else {
                $perPage = ($isAdmin && $scope === 'all') ? 24 : 12;
                $matches = ($isAdmin && $scope === 'all')
                    ? $query->paginate($perPage)->withQueryString()
                    : $query->orderByDesc('match_date')
                        ->orderByDesc('created_at')
                        ->orderByDesc('id')
                        ->paginate($perPage)
                        ->withQueryString();

                $baseStatsQuery = CricketMatch::query();
                if ($scope === 'my' && $user) {
                    $baseStatsQuery->where('user_id', $userId);
                }

                $statusCounts = $baseStatsQuery->selectRaw('status, COUNT(*) as cnt')
                    ->groupBy('status')
                    ->pluck('cnt', 'status');

                $allTotalCount = $isAdmin ? (int) CricketMatch::count() : (int) $statusCounts->sum();

                $stats = [
                    'total' => (int) $statusCounts->sum(),
                    'live' => (int) ($statusCounts['live'] ?? 0),
                    'upcoming' => (int) ($statusCounts['scheduled'] ?? 0),
                    'completed' => (int) ($statusCounts['completed'] ?? 0),
                    'my_network_count' => count($userOwnedIds),
                    'all_total_count' => $allTotalCount,
                ];
            }
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('DB error in MatchController index: ' . $e->getMessage());
            $matches = $defaultPaginator;
            $stats = $defaultStats;
        }

        $activeStreamMatchIds = [];
        try {
            foreach ($matches as $mItem) {
                $room = \Illuminate\Support\Facades\Cache::get('broadcast_room_v2_match-' . $mItem->id);
                $hasRoomCam = is_array($room) && collect($room['cameras'] ?? [])->contains(fn ($c) => !empty($c['isBroadcasting']));
                $hasCamFlag = !empty(($mItem->live_state ?? [])['is_camera_live']);
                if ($hasRoomCam || $hasCamFlag || !empty($mItem->stream_url) || !empty($mItem->embed_stream_url)) {
                    $activeStreamMatchIds[] = $mItem->id;
                }
            }
        } catch (\Throwable $e) {}

        return view('matches.index', compact(
            'matches',
            'stats',
            'tab',
            'scope',
            'search',
            'isAdmin',
            'userOwnedIds',
            'userPlayingIds',
            'followingMatchIds',
            'networkMatchIds',
            'activeStreamMatchIds'
        ));
    }

    /**
     * Show the form for creating a new match.
     */
    public function create(): View
    {
        $teams = Team::orderBy('name')->get();
        $umpires = \App\Models\UmpireProfile::where('status', '!=', 'inactive')->orderBy('name')->get();
        $grounds = \App\Models\Ground::where('status', '!=', 'maintenance')->orderBy('name')->get();
        return view('matches.create', compact('teams', 'umpires', 'grounds'));
    }

    /**
     * Store a newly created match in storage.
     */
    public function store(Request $request): RedirectResponse|JsonResponse
    {
        $validated = $request->validate([
            'team1_name' => 'required|string|max:255',
            'team2_name' => 'required|string|max:255',
            'tournament_name' => 'nullable|string|max:255',
            'match_type' => 'nullable|string|max:50',
            'total_overs' => 'nullable|integer|min:1|max:100',
            'ball_type' => 'nullable|string|max:50',
            'ground_id' => 'nullable|exists:grounds,id',
            'venue' => 'nullable|string|max:255',
            'umpire_id' => 'nullable|exists:umpire_profiles,id',
            'umpire_name' => 'nullable|string|max:255',
            'match_date' => 'required|date',
            'status' => 'required|in:scheduled,live,completed,abandoned',
            'toss_decision' => 'nullable|string|max:255',
            'team1_runs' => 'nullable|integer|min:0',
            'team1_wickets' => 'nullable|integer|min:0|max:10',
            'team1_overs' => 'nullable|string|max:10',
            'team2_runs' => 'nullable|integer|min:0',
            'team2_wickets' => 'nullable|integer|min:0|max:10',
            'team2_overs' => 'nullable|string|max:10',
            'match_result' => 'nullable|string|max:255',
            'player_of_match' => 'nullable|string|max:255',
            'stream_url' => 'nullable|string|max:500',
        ]);

        $userId = $request->user()?->id ?? Auth::id();
        if (!$userId) {
            abort(401);
        }

        if ($request->filled('ground_id') && empty($validated['venue'])) {
            $gr = \App\Models\Ground::find($request->input('ground_id'));
            if ($gr) {
                $validated['venue'] = $gr->name . ($gr->city ? (', ' . $gr->city) : '');
            }
        }
        if ($request->filled('umpire_id') && empty($validated['umpire_name'])) {
            $ump = \App\Models\UmpireProfile::find($request->input('umpire_id'));
            if ($ump) {
                $validated['umpire_name'] = $ump->name;
            }
        }

        $matchData = [
            'user_id' => $userId,
            'team1_name' => $validated['team1_name'],
            'team2_name' => $validated['team2_name'],
            'tournament_name' => $validated['tournament_name'] ?? 'Friendly Match',
            'match_type' => $validated['match_type'] ?? 'T20',
            'total_overs' => $validated['total_overs'] ?? 20,
            'ball_type' => $validated['ball_type'] ?? 'Tennis Ball',
            'venue' => $validated['venue'] ?? 'Local Ground',
            'match_date' => $validated['match_date'],
            'status' => $validated['status'],
            'toss_decision' => $validated['toss_decision'] ?? null,
            'match_result' => $validated['match_result'] ?? null,
            'player_of_match' => $validated['player_of_match'] ?? null,
            'stream_url' => $validated['stream_url'] ?? null,
        ];

        // Safely check if ground and umpire columns exist in matches table
        if (\Illuminate\Support\Facades\Schema::hasColumn('matches', 'ground_id')) {
            $matchData['ground_id'] = $validated['ground_id'] ?? null;
        }
        if (\Illuminate\Support\Facades\Schema::hasColumn('matches', 'umpire_id')) {
            $matchData['umpire_id'] = $validated['umpire_id'] ?? null;
        }
        if (\Illuminate\Support\Facades\Schema::hasColumn('matches', 'umpire_name')) {
            $matchData['umpire_name'] = $validated['umpire_name'] ?? null;
        }
        if (\Illuminate\Support\Facades\Schema::hasColumn('matches', 'umpire_rating')) {
            $matchData['umpire_rating'] = $validated['umpire_rating'] ?? null;
        }

        $match = CricketMatch::create($matchData);

        // Create initial scores if provided or if match is live/completed
        if ($request->filled('team1_runs') || $validated['status'] === 'live' || $validated['status'] === 'completed') {
            Score::create([
                'match_id' => $match->id,
                'inning_number' => 1,
                'batting_team' => $validated['team1_name'],
                'runs' => $request->input('team1_runs', 0),
                'wickets' => $request->input('team1_wickets', 0),
                'overs' => $request->input('team1_overs', '0.0'),
                'status' => $validated['status'] === 'completed' ? 'completed' : 'live',
            ]);
        }

        if ($request->filled('team2_runs') || $validated['status'] === 'completed') {
            Score::create([
                'match_id' => $match->id,
                'inning_number' => 2,
                'batting_team' => $validated['team2_name'],
                'runs' => $request->input('team2_runs', 0),
                'wickets' => $request->input('team2_wickets', 0),
                'overs' => $request->input('team2_overs', '0.0'),
                'status' => $validated['status'] === 'completed' ? 'completed' : 'live',
            ]);
        }

        // Store Team 1 Players
        if ($request->filled('team1_players')) {
            $t1Players = is_array($request->input('team1_players')) 
                ? $request->input('team1_players') 
                : json_decode($request->input('team1_players'), true);
            if (is_array($t1Players)) {
                foreach ($t1Players as $p) {
                    if (!empty($p['player_name'])) {
                        $pUserId = $p['user_id'] ?? null;
                        if (!$pUserId && !empty($p['player_phone'])) {
                            $clean = preg_replace('/[^0-9]/', '', $p['player_phone']);
                            $existing = \App\Models\User::whereRaw("REPLACE(REPLACE(REPLACE(phone, ' ', ''), '-', ''), '+', '') LIKE ?", ["%{$clean}%"])->first();
                            if ($existing) $pUserId = $existing->id;
                        }
                        \App\Models\MatchPlayer::create([
                            'match_id' => $match->id,
                            'user_id' => $pUserId,
                            'team_number' => 1,
                            'team_name' => $validated['team1_name'],
                            'player_name' => $p['player_name'],
                            'player_phone' => $p['player_phone'] ?? null,
                            'player_role' => $p['player_role'] ?? 'Batter',
                            'is_captain' => !empty($p['is_captain']),
                            'is_wicketkeeper' => !empty($p['is_wicketkeeper']),
                        ]);
                    }
                }
            }
        }

        // Store Team 2 Players
        if ($request->filled('team2_players')) {
            $t2Players = is_array($request->input('team2_players')) 
                ? $request->input('team2_players') 
                : json_decode($request->input('team2_players'), true);
            if (is_array($t2Players)) {
                foreach ($t2Players as $p) {
                    if (!empty($p['player_name'])) {
                        $pUserId = $p['user_id'] ?? null;
                        if (!$pUserId && !empty($p['player_phone'])) {
                            $clean = preg_replace('/[^0-9]/', '', $p['player_phone']);
                            $existing = \App\Models\User::whereRaw("REPLACE(REPLACE(REPLACE(phone, ' ', ''), '-', ''), '+', '') LIKE ?", ["%{$clean}%"])->first();
                            if ($existing) $pUserId = $existing->id;
                        }
                        \App\Models\MatchPlayer::create([
                            'match_id' => $match->id,
                            'user_id' => $pUserId,
                            'team_number' => 2,
                            'team_name' => $validated['team2_name'],
                            'player_name' => $p['player_name'],
                            'player_phone' => $p['player_phone'] ?? null,
                            'player_role' => $p['player_role'] ?? 'Batter',
                            'is_captain' => !empty($p['is_captain']),
                            'is_wicketkeeper' => !empty($p['is_wicketkeeper']),
                        ]);
                    }
                }
            }
        }

        if ($match->status === 'completed') {
            $match->syncOfficialsAndGroundStats();
        }

        if ($request->wantsJson() || $request->ajax()) {
            return response()->json([
                'status' => 'success',
                'message' => 'Match created successfully!',
                'match' => $match,
            ]);
        }

        return redirect()->route('matches.index')->with('status', 'Match created successfully!');
    }

    /**
     * Display the specified match with CricHeroes scoreboard.
     */
    public function show(CricketMatch $match): \Illuminate\Http\Response
    {
        $match->load(['scores', 'players.user', 'umpire', 'ground']);
        $teams = Team::orderBy('name')->get();

        $state = $match->live_state ?: [
            'inning' => 1,
            'batting_team_number' => 1,
            'bowling_team_number' => 2,
            'striker_id' => null,
            'non_striker_id' => null,
            'bowler_id' => null,
            'this_over' => [],
            'history' => [],
        ];

        $this->ensureActiveMatchStateValid($state, $match);
        $this->enrichLiveStateDisplay($state, $match);

        if ($state !== $match->live_state) {
            $match->update(['live_state' => $state]);
        }

        $striker = ($state['striker_id'] ?? null) ? \App\Models\MatchPlayer::find($state['striker_id']) : null;
        $nonStriker = ($state['non_striker_id'] ?? null) ? \App\Models\MatchPlayer::find($state['non_striker_id']) : null;
        $bowler = ($state['bowler_id'] ?? null) ? \App\Models\MatchPlayer::find($state['bowler_id']) : null;

        $team1BattingSquad = $this->getSortedBattingSquad($match, 1, $state);
        $team2BattingSquad = $this->getSortedBattingSquad($match, 2, $state);

        return response()
            ->view('matches.show', compact('match', 'teams', 'state', 'striker', 'nonStriker', 'bowler', 'team1BattingSquad', 'team2BattingSquad'))
            ->header('Cache-Control', 'no-store, no-cache, must-revalidate, private');
    }

    /**
     * In-App Live Camera Broadcast with TV Scoreboard Overlay (CricHeroes Signature Live).
     */
    public function broadcast(Request $request, CricketMatch $match): \Illuminate\Http\Response
    {
        $match->load(['scores', 'players.user']);
        $isTrueOwner = $this->isMatchOrganizer($match);
        $isPublicPreview = $isTrueOwner && $request->boolean('public');
        $isOwner = $isTrueOwner && !$isPublicPreview;

        $state = $match->live_state ?: [
            'inning' => 1,
            'batting_team_number' => 1,
            'bowling_team_number' => 2,
            'striker_id' => null,
            'non_striker_id' => null,
            'bowler_id' => null,
            'this_over' => [],
            'history' => [],
        ];
        $this->ensureActiveMatchStateValid($state, $match);
        $this->enrichLiveStateDisplay($state, $match);

        $striker = ($state['striker_id'] ?? null) ? \App\Models\MatchPlayer::find($state['striker_id']) : null;
        $nonStriker = ($state['non_striker_id'] ?? null) ? \App\Models\MatchPlayer::find($state['non_striker_id']) : null;
        $bowler = ($state['bowler_id'] ?? null) ? \App\Models\MatchPlayer::find($state['bowler_id']) : null;

        $activeInningNum = $state['batting_team_number'] ?? 1;
        $activeBattingTeam = $activeInningNum == 1 ? $match->team1_name : $match->team2_name;
        $activeBowlingTeam = $activeInningNum == 1 ? $match->team2_name : $match->team1_name;
        $battingSquad = $activeInningNum == 1 ? $match->team1Players : $match->team2Players;
        $bowlingSquad = $activeInningNum == 1 ? $match->team2Players : $match->team1Players;

        $isPlayerOut = function($p) {
            if (!$p) return true;
            $d = strtolower(trim((string)$p->dismissal));
            return !empty($d) && $d !== 'not out';
        };

        $currentStrikerId = $striker?->id;
        $currentNonStrikerId = $nonStriker?->id;

        $availableNextBatsmen = $battingSquad->filter(function ($pl) use ($currentStrikerId, $currentNonStrikerId, $isPlayerOut) {
            if ($currentStrikerId && $pl->id == $currentStrikerId) return false;
            if ($currentNonStrikerId && $pl->id == $currentNonStrikerId) return false;
            return !$isPlayerOut($pl);
        })->values();

        $score1 = $match->getScoreForTeam($match->team1_name);
        $score2 = $match->getScoreForTeam($match->team2_name);
        $currentScoreObj = $activeInningNum == 1 ? $score1 : $score2;

        $now = now()->timestamp;
        $isCameraLive = !empty($state['is_camera_live']);
        // If broadcaster has not sent heartbeat within 25 seconds, mark as offline
        if ($isCameraLive) {
            $lastHeartbeat = (int) ($state['camera_live_at'] ?? 0);
            if ($lastHeartbeat === 0 || ($now - $lastHeartbeat > 25)) {
                $isCameraLive = false;
                $state['is_camera_live'] = false;
                $match->update(['live_state' => $state]);
            }
        }

        $webrtcIceServers = $this->webrtcIceServers();
        $directorToken = $isOwner
            ? \App\Http\Controllers\Api\BroadcastRoomController::directorToken('match-' . $match->id)
            : '';

        $videos = $match->videos;
        return response()
            ->view('matches.broadcast', compact(
                'match', 'state', 'striker', 'nonStriker', 'bowler',
                'score1', 'score2', 'currentScoreObj', 'activeInningNum',
                'isOwner', 'isTrueOwner', 'isPublicPreview', 'webrtcIceServers', 'directorToken', 'isCameraLive', 'videos',
                'battingSquad', 'bowlingSquad', 'activeBattingTeam', 'activeBowlingTeam', 'availableNextBatsmen'
            ))
            ->header('Cache-Control', 'no-store, no-cache, must-revalidate, private');
    }

    protected function webrtcIceServers(): array
    {
        $servers = [
            ['urls' => 'stun:stun.l.google.com:19302'],
            ['urls' => 'stun:stun1.l.google.com:19302'],
            ['urls' => 'stun:stun2.l.google.com:19302'],
            ['urls' => 'stun:stun.cloudflare.com:3478'],
        ];

        $turnUrls = trim((string) config('services.signaling.turn_urls', ''));
        if ($turnUrls !== '') {
            $username = (string) config('services.signaling.turn_username', '');
            $credential = (string) config('services.signaling.turn_password', '');
            foreach (array_filter(array_map('trim', explode(',', $turnUrls))) as $url) {
                $entry = ['urls' => $url];
                if ($username !== '') {
                    $entry['username'] = $username;
                }
                if ($credential !== '') {
                    $entry['credential'] = $credential;
                }
                $servers[] = $entry;
            }
        }

        return $servers;
    }

    /**
     * Real-time Broadcast State API for dynamic overlay sync.
     * Parameter stays un-typehinted so cache hits execute ZERO DB queries.
     */
    public function broadcastState(int|string $match): JsonResponse
    {
        $matchId = (int) $match;
        if ($matchId <= 0) {
            abort(404);
        }

        $cacheKey = "broadcast_state_v1_{$matchId}";
        $cached = \Illuminate\Support\Facades\Cache::get($cacheKey);

        if (!$cached) {
            $matchModel = CricketMatch::with(['scores', 'players.user'])->findOrFail($matchId);
            $state = $matchModel->live_state ?: [];
            $playersById = $matchModel->players->keyBy('id');
            $striker = ($state['striker_id'] ?? null) ? $playersById->get((int) $state['striker_id']) : null;
            $nonStriker = ($state['non_striker_id'] ?? null) ? $playersById->get((int) $state['non_striker_id']) : null;
            $bowler = ($state['bowler_id'] ?? null) ? $playersById->get((int) $state['bowler_id']) : null;

            $activeInningNum = $state['batting_team_number'] ?? 1;
            $score1 = $matchModel->getScoreForTeam($matchModel->team1_name);
            $score2 = $matchModel->getScoreForTeam($matchModel->team2_name);
            $currentScore = $activeInningNum == 1 ? $score1 : $score2;

            $rawCameraLive = !empty($state['is_camera_live']);
            $cameraLiveAt = (int) ($state['camera_live_at'] ?? 0);
            $isLiveNow = $rawCameraLive && $cameraLiveAt > 0 && ((now()->timestamp - $cameraLiveAt) <= 25);

            $cached = [
                'owner_user_id' => (int) ($matchModel->user_id ?? 0),
                'raw_camera_live' => $rawCameraLive,
                'camera_live_at' => $cameraLiveAt,
                'payload' => [
                    'status' => 'success',
                    'match_status' => $matchModel->status,
                    'match_result' => $matchModel->match_result,
                    'active_inning' => $activeInningNum,
                    'team1_name' => $matchModel->team1_name,
                    'team2_name' => $matchModel->team2_name,
                    'total_overs' => $matchModel->total_overs,
                    'score1' => $score1,
                    'score2' => $score2,
                    'current_score' => $currentScore,
                    'striker' => $striker,
                    'non_striker' => $nonStriker,
                    'nonStriker' => $nonStriker,
                    'bowler' => $bowler,
                    'this_over' => $state['this_over'] ?? [],
                    'commentary' => array_slice($state['commentary'] ?? [], 0, 30),
                    'wagon_wheel' => array_slice($state['wagon_wheel'] ?? [], 0, 250),
                    'stream_url' => $matchModel->stream_url,
                    'embed_stream_url' => $matchModel->embed_stream_url,
                    'is_direct_video' => (bool) $matchModel->is_direct_video,
                    'videos' => $matchModel->videos,
                    'webrtc_offers' => $state['webrtc_offers'] ?? [],
                    'webrtc_answers' => $state['webrtc_answers'] ?? [],
                ],
            ];

            $ttl = ($matchModel->status === 'completed' && !$isLiveNow) ? 120 : 20;
            \Illuminate\Support\Facades\Cache::put($cacheKey, $cached, $ttl);
        }

        $cameraLiveAt = (int) ($cached['camera_live_at'] ?? 0);
        $isCameraLive = !empty($cached['raw_camera_live']) && $cameraLiveAt > 0 && ((now()->timestamp - $cameraLiveAt) <= 25);

        $payload = $cached['payload'];
        $payload['is_camera_live'] = $isCameraLive;

        return response()->json($payload);
    }

    /**
     * Update Live Stream Signal (In-App Camera Direct WebRTC P2P sync).
     */
    public function updateStreamSignal(Request $request, CricketMatch $match): JsonResponse
    {
        $isOwner = $this->isMatchOrganizer($match);

        $state = $match->live_state ?: [];

        // Broadcaster / Match Owner updates
        if ($request->has('is_camera_live') || $request->filled('stream_url') || $request->boolean('heartbeat') || $request->has('webrtc_answers')) {
            if (!$isOwner) {
                return response()->json(['status' => 'error', 'message' => 'Unauthorized: Only match owner can start/stop live stream.'], 403);
            }
            if ($request->has('is_camera_live')) {
                $isLive = (bool) $request->boolean('is_camera_live');
                $state['is_camera_live'] = $isLive;
                if ($isLive) {
                    $state['camera_live_at'] = now()->timestamp;
                } else {
                    unset($state['camera_live_at']);
                    unset($state['webrtc_offers']);
                    unset($state['webrtc_answers']);
                }
            }
            if ($request->boolean('heartbeat')) {
                $state['camera_live_at'] = now()->timestamp;
            }
            if ($request->filled('stream_url')) {
                $match->stream_url = $request->input('stream_url');
                $match->save();
            }
            if ($request->has('webrtc_answers') && is_array($request->input('webrtc_answers'))) {
                $existingAnswers = $state['webrtc_answers'] ?? [];
                foreach ($request->input('webrtc_answers') as $vId => $ans) {
                    $existingAnswers[$vId] = $ans;
                }
                $state['webrtc_answers'] = $existingAnswers;
            }
        }

        // Viewer offer for P2P connection
        if ($request->filled('viewer_id') && $request->filled('webrtc_offer')) {
            $vId = $request->input('viewer_id');
            $offers = $state['webrtc_offers'] ?? [];
            $offers[$vId] = [
                'offer' => $request->input('webrtc_offer'),
                'time' => now()->timestamp,
            ];
            $now = now()->timestamp;
            $offers = array_filter($offers, fn($o) => ($now - ($o['time'] ?? 0)) < 60);
            $state['webrtc_offers'] = $offers;
        }

        $match->update(['live_state' => $state]);
        \Illuminate\Support\Facades\Cache::forget("broadcast_state_v1_{$match->id}");

        return response()->json([
            'status' => 'success',
            'is_camera_live' => (bool) ($state['is_camera_live'] ?? false),
            'stream_url' => $match->stream_url,
            'embed_stream_url' => $match->embed_stream_url,
        ]);
    }

    /**
     * Show the form for editing the specified match.
     */
    public function edit(CricketMatch $match): View
    {
        $this->authorizeMatch($match);
        $match->load(['players.user', 'umpire', 'ground']);
        $teams = Team::orderBy('name')->get();
        $umpires = \App\Models\UmpireProfile::where('status', '!=', 'inactive')->orderBy('name')->get();
        $grounds = \App\Models\Ground::where('status', '!=', 'maintenance')->orderBy('name')->get();
        return view('matches.edit', compact('match', 'teams', 'umpires', 'grounds'));
    }

    /**
     * Update the specified match.
     */
    public function update(Request $request, CricketMatch $match): RedirectResponse|JsonResponse
    {
        $this->authorizeMatch($match);

        $validated = $request->validate([
            'team1_name' => 'required|string|max:255',
            'team2_name' => 'required|string|max:255',
            'tournament_name' => 'nullable|string|max:255',
            'match_type' => 'nullable|string|max:50',
            'total_overs' => 'nullable|integer|min:1|max:100',
            'ball_type' => 'nullable|string|max:50',
            'ground_id' => 'nullable|exists:grounds,id',
            'venue' => 'nullable|string|max:255',
            'umpire_id' => 'nullable|exists:umpire_profiles,id',
            'umpire_name' => 'nullable|string|max:255',
            'match_date' => 'required|date',
            'status' => 'required|in:scheduled,live,completed,abandoned',
            'toss_decision' => 'nullable|string|max:255',
            'match_result' => 'nullable|string|max:255',
            'player_of_match' => 'nullable|string|max:255',
            'stream_url' => 'nullable|string|max:500',
        ]);

        if ($request->filled('ground_id') && empty($validated['venue'])) {
            $gr = \App\Models\Ground::find($request->input('ground_id'));
            if ($gr) {
                $validated['venue'] = $gr->name . ($gr->city ? (', ' . $gr->city) : '');
            }
        }
        if ($request->filled('umpire_id') && empty($validated['umpire_name'])) {
            $ump = \App\Models\UmpireProfile::find($request->input('umpire_id'));
            if ($ump) {
                $validated['umpire_name'] = $ump->name;
            }
        }

        $updateData = $validated;
        if (!\Illuminate\Support\Facades\Schema::hasColumn('matches', 'ground_id')) {
            unset($updateData['ground_id']);
        }
        if (!\Illuminate\Support\Facades\Schema::hasColumn('matches', 'umpire_id')) {
            unset($updateData['umpire_id']);
        }
        if (!\Illuminate\Support\Facades\Schema::hasColumn('matches', 'umpire_name')) {
            unset($updateData['umpire_name']);
        }
        if (!\Illuminate\Support\Facades\Schema::hasColumn('matches', 'umpire_rating')) {
            unset($updateData['umpire_rating']);
        }

        $wasDismissed = strtolower(trim((string) $match->status)) === 'abandoned'
            || str_contains(strtolower((string) $match->match_result), 'dismiss');
        $newDate = \Carbon\Carbon::parse($updateData['match_date'])->startOfDay();
        $oldDate = $match->match_date ? \Carbon\Carbon::parse($match->match_date)->startOfDay() : null;
        $today = \Carbon\Carbon::now()->startOfDay();
        $dateChangedToActiveWindow = $oldDate && $newDate->toDateString() !== $oldDate->toDateString() && $newDate->gte($today);

        // Revive auto-dismissed matches when organizer updates date to today/future or changes status back to live/scheduled
        if ($wasDismissed && $dateChangedToActiveWindow && $updateData['status'] === 'abandoned') {
            $updateData['status'] = 'live';
        }
        if (in_array($updateData['status'], ['live', 'scheduled'], true)) {
            $incomingResult = strtolower(trim((string) ($updateData['match_result'] ?? $match->match_result ?? '')));
            if (str_contains($incomingResult, 'dismiss')) {
                $updateData['match_result'] = null;
            }
        }

        $match->update($updateData);

        if ($match->status === 'completed') {
            $match->syncOfficialsAndGroundStats();
        }

        // Sync Team 1 Players if sent
        if ($request->filled('team1_players')) {
            $t1Players = is_array($request->input('team1_players'))
                ? $request->input('team1_players')
                : json_decode($request->input('team1_players'), true);
            if (is_array($t1Players)) {
                \App\Models\MatchPlayer::where('match_id', $match->id)->where('team_number', 1)->delete();
                foreach ($t1Players as $p) {
                    if (!empty($p['player_name'])) {
                        $pUserId = $p['user_id'] ?? null;
                        if (!$pUserId && !empty($p['player_phone'])) {
                            $clean = preg_replace('/[^0-9]/', '', $p['player_phone']);
                            $existing = \App\Models\User::whereRaw("REPLACE(REPLACE(REPLACE(phone, ' ', ''), '-', ''), '+', '') LIKE ?", ["%{$clean}%"])->first();
                            if ($existing) $pUserId = $existing->id;
                        }
                        \App\Models\MatchPlayer::create([
                            'match_id' => $match->id,
                            'user_id' => $pUserId,
                            'team_number' => 1,
                            'team_name' => $validated['team1_name'],
                            'player_name' => $p['player_name'],
                            'player_phone' => $p['player_phone'] ?? null,
                            'player_role' => $p['player_role'] ?? 'All-Rounder',
                            'is_captain' => !empty($p['is_captain']),
                            'is_wicketkeeper' => !empty($p['is_wicketkeeper']),
                        ]);
                    }
                }
            }
        }

        // Sync Team 2 Players if sent
        if ($request->filled('team2_players')) {
            $t2Players = is_array($request->input('team2_players'))
                ? $request->input('team2_players')
                : json_decode($request->input('team2_players'), true);
            if (is_array($t2Players)) {
                \App\Models\MatchPlayer::where('match_id', $match->id)->where('team_number', 2)->delete();
                foreach ($t2Players as $p) {
                    if (!empty($p['player_name'])) {
                        $pUserId = $p['user_id'] ?? null;
                        if (!$pUserId && !empty($p['player_phone'])) {
                            $clean = preg_replace('/[^0-9]/', '', $p['player_phone']);
                            $existing = \App\Models\User::whereRaw("REPLACE(REPLACE(REPLACE(phone, ' ', ''), '-', ''), '+', '') LIKE ?", ["%{$clean}%"])->first();
                            if ($existing) $pUserId = $existing->id;
                        }
                        \App\Models\MatchPlayer::create([
                            'match_id' => $match->id,
                            'user_id' => $pUserId,
                            'team_number' => 2,
                            'team_name' => $validated['team2_name'],
                            'player_name' => $p['player_name'],
                            'player_phone' => $p['player_phone'] ?? null,
                            'player_role' => $p['player_role'] ?? 'All-Rounder',
                            'is_captain' => !empty($p['is_captain']),
                            'is_wicketkeeper' => !empty($p['is_wicketkeeper']),
                        ]);
                    }
                }
            }
        }

        // Clear local center / broadcast cache cleanly when squads or match details change
        CricketMatch::forgetLocalCenterCache((int) $match->id);

        if ($request->wantsJson() || $request->ajax()) {
            return response()->json([
                'status' => 'success',
                'message' => 'Match updated successfully!',
                'match' => $match,
            ]);
        }

        return redirect()->route('matches.index')->with('status', 'Match updated successfully.');
    }

    /**
     * Quick Score Update (CricHeroes live scorer action).
     */
    public function quickScore(Request $request, CricketMatch $match): JsonResponse
    {
        $this->authorizeMatch($match);

        $validated = $request->validate([
            'inning_number' => 'required|integer|in:1,2',
            'batting_team' => 'required|string|max:255',
            'runs' => 'required|integer|min:0',
            'wickets' => 'required|integer|min:0|max:10',
            'overs' => 'required|string|max:10',
            'status' => 'nullable|string|in:scheduled,live,completed,abandoned',
            'match_result' => 'nullable|string|max:255',
        ]);

        $score = Score::updateOrCreate(
            [
                'match_id' => $match->id,
                'inning_number' => $validated['inning_number'],
            ],
            [
                'batting_team' => $validated['batting_team'],
                'runs' => $validated['runs'],
                'wickets' => $validated['wickets'],
                'overs' => $validated['overs'],
                'status' => ($validated['status'] ?? $match->status) === 'completed' ? 'completed' : 'live',
            ]
        );

        if (!empty($validated['status'])) {
            $match->status = $validated['status'];
        }
        if (array_key_exists('match_result', $validated) && $validated['match_result'] !== null) {
            $match->match_result = $validated['match_result'];
        } elseif ($match->status === 'live' && str_contains(strtolower((string) $match->match_result), 'dismiss')) {
            $match->match_result = null;
        }
        $match->save();
        CricketMatch::forgetLocalCenterCache((int) $match->id);

        if ($match->status === 'completed') {
            $match->syncOfficialsAndGroundStats();
        }

        return response()->json([
            'status' => 'success',
            'message' => 'Live Score updated! ⚡',
            'score' => $score,
            'match' => $match->load('scores'),
        ]);
    }

    /**
     * CricHeroes update individual player runs, wickets, overs & dismissal stats.
     */
    public function updatePlayerStats(Request $request, CricketMatch $match, \App\Models\MatchPlayer $player): JsonResponse
    {
        $this->authorizeMatch($match);

        $validated = $request->validate([
            'runs_scored' => 'required|integer|min:0',
            'balls_faced' => 'required|integer|min:0',
            'fours' => 'nullable|integer|min:0',
            'sixes' => 'nullable|integer|min:0',
            'dismissal' => 'nullable|string|max:100',
            'overs_bowled' => 'nullable|string|max:10',
            'maidens' => 'nullable|integer|min:0',
            'runs_conceded' => 'nullable|integer|min:0',
            'wickets_taken' => 'nullable|integer|min:0|max:10',
            'sync_team_score' => 'nullable|boolean',
        ]);

        $player->update([
            'runs_scored' => $validated['runs_scored'],
            'balls_faced' => $validated['balls_faced'],
            'fours' => $validated['fours'] ?? 0,
            'sixes' => $validated['sixes'] ?? 0,
            'dismissal' => $validated['dismissal'] ?: 'not out',
            'overs_bowled' => $validated['overs_bowled'] ?: '0.0',
            'maidens' => $validated['maidens'] ?? 0,
            'runs_conceded' => $validated['runs_conceded'] ?? 0,
            'wickets_taken' => $validated['wickets_taken'] ?? 0,
        ]);

        // Auto-link registered user if phone matches
        $user = $player->user;
        if (!$user && $player->player_phone) {
            $clean = preg_replace('/[^0-9]/', '', $player->player_phone);
            $user = \App\Models\User::whereRaw("REPLACE(REPLACE(REPLACE(phone, ' ', ''), '-', ''), '+', '') LIKE ?", ["%{$clean}%"])->first();
            if ($user) {
                $player->update(['user_id' => $user->id]);
            }
        }

        // Recalculate player's career passport stats
        if ($user) {
            $user->recalculateCricketStats();
        }

        // Optional: auto-sync team totals
        if (!empty($validated['sync_team_score'])) {
            $teamPlayers = \App\Models\MatchPlayer::where('match_id', $match->id)
                ->where('team_number', $player->team_number)
                ->get();
            $teamTotalRuns = $teamPlayers->sum('runs_scored');
            $teamTotalWickets = $teamPlayers->filter(fn($p) => $p->dismissal !== 'not out' && $p->dismissal !== 'dnb')->count();

            // Calculate overs from opponent bowlers
            $opponentTeamNum = $player->team_number == 1 ? 2 : 1;
            $opponentBowlers = \App\Models\MatchPlayer::where('match_id', $match->id)
                ->where('team_number', $opponentTeamNum)
                ->get();
            $totalBalls = 0;
            foreach ($opponentBowlers as $ob) {
                if ($ob->overs_bowled && $ob->overs_bowled !== '0.0') {
                    $parts = explode('.', (string) $ob->overs_bowled);
                    $totalBalls += ((int) ($parts[0] ?? 0) * 6) + (int) ($parts[1] ?? 0);
                }
            }
            $calculatedOvers = floor($totalBalls / 6) . '.' . ($totalBalls % 6);
            $existingOvers = $match->getScoreForTeam($player->team_name)?->overs;
            $finalOvers = ($totalBalls > 0) ? $calculatedOvers : ($existingOvers ?: '0.0');

            $score = $match->scores()->updateOrCreate(
                [
                    'match_id' => $match->id,
                    'inning_number' => $player->team_number,
                ],
                [
                    'batting_team' => $player->team_name,
                    'runs' => $teamTotalRuns,
                    'wickets' => $teamTotalWickets,
                    'overs' => $finalOvers,
                    'status' => $match->status === 'completed' ? 'completed' : 'live',
                ]
            );
        }

        return response()->json([
            'status' => 'success',
            'message' => "Stats updated for {$player->player_name}! 🏏",
            'player' => $player->fresh()->load('user'),
        ]);
    }

    /**
     * CricHeroes Player Career Profile & Performance Passport.
     */
    public function playerCareer(CricketMatch $match, MatchPlayer $player): JsonResponse
    {
        // Try to identify linked User account
        $user = $player->user;
        if (!$user && !empty($player->player_phone)) {
            $cleanPhone = preg_replace('/[^0-9]/', '', $player->player_phone);
            if (strlen($cleanPhone) >= 4) {
                $user = User::whereRaw("REPLACE(REPLACE(REPLACE(phone, ' ', ''), '-', ''), '+', '') LIKE ?", ["%{$cleanPhone}%"])->first();
            }
        }
        if (!$user) {
            $user = User::whereRaw('LOWER(name) = ?', [strtolower(trim($player->player_name))])->first();
        }

        // Query all match appearances across the entire platform
        $cleanName = strtolower(trim($player->player_name));
        $perfQuery = MatchPlayer::query();
        if ($user) {
            $perfQuery->where(function ($q) use ($user, $cleanName, $player) {
                $q->where('user_id', $user->id)
                  ->orWhereRaw('LOWER(player_name) = ?', [$cleanName]);
                if (!empty($player->player_phone)) {
                    $q->orWhere('player_phone', $player->player_phone);
                }
            });
        } else {
            $perfQuery->where(function ($q) use ($cleanName, $player) {
                $q->whereRaw('LOWER(player_name) = ?', [$cleanName]);
                if (!empty($player->player_phone)) {
                    $q->orWhere('player_phone', $player->player_phone);
                }
            });
        }

        $performances = $perfQuery->with('match')->get();

        // 1. Batting Career Statistics
        $matchesCount = $performances->pluck('match_id')->unique()->count();
        $inningsBatted = $performances->filter(function ($p) {
            return $p->balls_faced > 0 || $p->runs_scored > 0 || ($p->dismissal && !in_array(strtolower(trim($p->dismissal)), ['yet to bat', 'dnb', '']));
        })->count();
        $totalRuns = (int) $performances->sum('runs_scored');
        $totalBalls = (int) $performances->sum('balls_faced');
        $totalFours = (int) $performances->sum('fours');
        $totalSixes = (int) $performances->sum('sixes');
        $fifties = $performances->filter(fn($p) => $p->runs_scored >= 50 && $p->runs_scored < 100)->count();
        $hundreds = $performances->filter(fn($p) => $p->runs_scored >= 100)->count();
        $highestScore = (int) ($performances->max('runs_scored') ?? 0);
        $highestPerf = $performances->where('runs_scored', $highestScore)->first();
        $highestStr = (string) $highestScore;
        if ($highestPerf && ($highestPerf->dismissal === 'not out' || empty($highestPerf->dismissal)) && $highestScore > 0) {
            $highestStr .= '*';
        }
        $timesOut = $performances->filter(function ($p) {
            return $p->balls_faced > 0 && !in_array(strtolower(trim($p->dismissal ?? '')), ['not out', 'dnb', 'yet to bat', '']);
        })->count();
        $battingAvg = $timesOut > 0 ? round($totalRuns / $timesOut, 2) : ($inningsBatted > 0 ? $totalRuns : 0.0);
        $strikeRate = $totalBalls > 0 ? round(($totalRuns / $totalBalls) * 100, 2) : 0.0;
        $notOuts = $performances->filter(function ($p) {
            return ($p->balls_faced > 0 || $p->runs_scored > 0) && ($p->dismissal === 'not out' || empty($p->dismissal));
        })->count();

        // 2. Bowling Career Statistics
        $inningsBowled = $performances->filter(function ($p) {
            return !empty($p->overs_bowled) && $p->overs_bowled !== '0.0' && $p->overs_bowled !== '0';
        })->count();
        $totalWickets = (int) $performances->sum('wickets_taken');
        $totalRunsConceded = (int) $performances->sum('runs_conceded');
        $totalMaidens = (int) $performances->sum('maidens');
        $totalLegalBalls = 0;
        foreach ($performances as $perf) {
            if (!empty($perf->overs_bowled)) {
                $parts = explode('.', (string) $perf->overs_bowled);
                $ov = (int) ($parts[0] ?? 0);
                $bl = (int) ($parts[1] ?? 0);
                $totalLegalBalls += ($ov * 6) + $bl;
            }
        }
        $totalOversFormatted = floor($totalLegalBalls / 6) . '.' . ($totalLegalBalls % 6);
        $economyRate = $totalLegalBalls > 0 ? round(($totalRunsConceded / $totalLegalBalls) * 6, 2) : 0.0;
        $bowlingAvg = $totalWickets > 0 ? round($totalRunsConceded / $totalWickets, 2) : 0.0;
        $bestBowlingPerf = $performances->sortByDesc('wickets_taken')->sortBy('runs_conceded')->first();
        $bestBowling = ($bestBowlingPerf && $bestBowlingPerf->wickets_taken > 0)
            ? "{$bestBowlingPerf->wickets_taken}/{$bestBowlingPerf->runs_conceded}"
            : '0/0';

        // 3. Recent 5 Match Appearances
        $recentMatches = $performances->sortByDesc('created_at')->take(5)->map(function ($p) {
            $m = $p->match;
            return [
                'match_id' => $p->match_id,
                'title' => $m ? ($m->team1_name . ' vs ' . $m->team2_name) : 'Match #' . $p->match_id,
                'team' => $p->team_name,
                'runs' => $p->runs_scored,
                'balls' => $p->balls_faced,
                'dismissal' => $p->dismissal ?: 'not out',
                'overs' => $p->formatted_overs,
                'wickets' => $p->wickets_taken,
                'runs_conceded' => $p->runs_conceded,
                'date' => $m && $m->match_date ? \Carbon\Carbon::parse($m->match_date)->format('d M Y') : ($p->created_at ? $p->created_at->format('d M Y') : 'Recent'),
            ];
        })->values();

        $initials = urlencode($player->player_name ?: 'Cricket Player');
        $defaultAvatar = "https://ui-avatars.com/api/?name={$initials}&background=0284c7&color=ffffff&bold=true&size=200";

        return response()->json([
            'status' => 'success',
            'player' => [
                'id' => $player->id,
                'name' => $player->player_name,
                'role' => $player->player_role ?: 'All-Rounder',
                'team' => $player->team_name,
                'phone' => $player->player_phone,
                'is_captain' => (bool) $player->is_captain,
                'is_wicketkeeper' => (bool) $player->is_wicketkeeper,
                'user_id' => $user?->id,
                'profile_url' => $user ? route('profile.user', $user->id) : null,
                'avatar_url' => $user ? $user->avatar_url : $defaultAvatar,
                'city' => $user?->city ?? 'Local Cricket Arena',
                'bio' => $user?->bio ?? 'Cricket Player on CricApp',
            ],
            'batting' => [
                'matches' => max($matchesCount, 1),
                'innings' => $inningsBatted,
                'runs' => $totalRuns,
                'balls' => $totalBalls,
                'highest' => $highestStr,
                'average' => $battingAvg,
                'strike_rate' => $strikeRate,
                'fours' => $totalFours,
                'sixes' => $totalSixes,
                'fifties' => $fifties,
                'hundreds' => $hundreds,
                'not_outs' => $notOuts,
            ],
            'bowling' => [
                'innings' => $inningsBowled,
                'overs' => $totalOversFormatted,
                'wickets' => $totalWickets,
                'runs_conceded' => $totalRunsConceded,
                'maidens' => $totalMaidens,
                'economy' => $economyRate,
                'average' => $bowlingAvg,
                'best' => $bestBowling,
            ],
            'recent_matches' => $recentMatches,
        ]);
    }

    /**
     * CricHeroes Authentic Ball-By-Ball Scoring Action.
     */
    public function recordBall(Request $request, CricketMatch $match): JsonResponse
    {
        $this->authorizeMatch($match);

        $action = $request->input('action', 'run');
        $state = $match->live_state ?: [
            'inning' => 1,
            'batting_team_number' => 1,
            'bowling_team_number' => 2,
            'striker_id' => null,
            'non_striker_id' => null,
            'bowler_id' => null,
            'this_over' => [],
            'history' => [],
        ];

        $battingTeamNumber = $state['batting_team_number'] ?? 1;
        $battingTeamName = $battingTeamNumber == 1 ? $match->team1_name : $match->team2_name;
        $score = $match->scores()->firstOrCreate(
            [
                'match_id' => $match->id,
                'inning_number' => $battingTeamNumber,
            ],
            [
                'batting_team' => $battingTeamName,
                'runs' => 0,
                'wickets' => 0,
                'overs' => '0.0',
                'status' => 'live',
            ]
        );

        // Save previous snapshot for 1-click Undo
        if ($action !== 'undo') {
            $history = $state['history'] ?? [];
            $history[] = [
                'state' => [
                    'striker_id' => $state['striker_id'] ?? null,
                    'non_striker_id' => $state['non_striker_id'] ?? null,
                    'bowler_id' => $state['bowler_id'] ?? null,
                    'this_over' => $state['this_over'] ?? [],
                    'commentary' => $state['commentary'] ?? [],
                    'wagon_wheel' => $state['wagon_wheel'] ?? [],
                ],
                'score' => [
                    'runs' => $score->runs,
                    'wickets' => $score->wickets,
                    'overs' => $score->overs,
                ],
                'striker_stats' => ($state['striker_id'] ?? null) ? \App\Models\MatchPlayer::find($state['striker_id'])?->only(['runs_scored', 'balls_faced', 'fours', 'sixes', 'dismissal']) : null,
                'bowler_stats' => ($state['bowler_id'] ?? null) ? \App\Models\MatchPlayer::find($state['bowler_id'])?->only(['overs_bowled', 'maidens', 'runs_conceded', 'wickets_taken']) : null,
            ];
            if (count($history) > 20) array_shift($history);
            $state['history'] = $history;
        }

        // Action: Select Openers & Bowler
        if ($action === 'select_openers') {
            $strikerId = $request->input('striker_id') ? (int) $request->input('striker_id') : null;
            $nonStrikerId = $request->input('non_striker_id') ? (int) $request->input('non_striker_id') : null;
            $state['striker_id'] = $strikerId;
            $state['non_striker_id'] = $nonStrikerId;
            $state['bowler_id'] = $request->input('bowler_id') ? (int) $request->input('bowler_id') : null;
            $state['this_over'] = [];

            $teamNum = $state['batting_team_number'] ?? 1;
            $state["batting_order_{$teamNum}"] = array_values(array_filter([$strikerId, $nonStrikerId]));

            $matchUpdate = ['live_state' => $state, 'status' => 'live'];
            if (str_contains(strtolower((string) $match->match_result), 'dismiss')) {
                $matchUpdate['match_result'] = null;
            }
            $match->update($matchUpdate);

            return $this->cricHeroesResponse($match, 'Openers & Opening Bowler ready! Game ON 🏏');
        }

        // Action: Select / Change Bowler
        if ($action === 'select_bowler') {
            $bowlerId = (int) $request->input('bowler_id');
            $bowlingTeamNumber = ($state['batting_team_number'] ?? 1) == 1 ? 2 : 1;
            $validBowler = $match->players()->where('team_number', $bowlingTeamNumber)->find($bowlerId);
            if (!$validBowler) {
                return response()->json([
                    'status' => 'error',
                    'message' => 'Invalid bowler selected! Must be from the fielding team.'
                ], 422);
            }

            $state['bowler_id'] = $bowlerId;
            if (!empty($state['needs_new_bowler'])) {
                $state['this_over'] = [];
                $state['needs_new_bowler'] = false;
            }
            $match->update(['live_state' => $state]);

            return $this->cricHeroesResponse($match, "Bowler ready: {$validBowler->player_name}! 🎯");
        }

        // Action: Select / Change Batsmen (Striker / Non-Striker)
        if (in_array($action, ['select_batsmen', 'change_striker', 'change_non_striker'])) {
            $battingTeamNum = $state['batting_team_number'] ?? 1;
            $orderKey = "batting_order_{$battingTeamNum}";
            $battingOrder = $state[$orderKey] ?? [];
            if ($request->filled('striker_id')) {
                $sId = (int) $request->input('striker_id');
                $validStriker = $match->players()->where('team_number', $battingTeamNum)->find($sId);
                if ($validStriker) {
                    if (($state['non_striker_id'] ?? null) === $sId) {
                        $state['non_striker_id'] = $state['striker_id'] ?? null;
                    }
                    $state['striker_id'] = $sId;
                    if (!in_array($sId, $battingOrder, true)) {
                        $battingOrder[] = $sId;
                    }
                }
            }
            if ($request->filled('non_striker_id')) {
                $nsId = (int) $request->input('non_striker_id');
                $validNonStriker = $match->players()->where('team_number', $battingTeamNum)->find($nsId);
                if ($validNonStriker) {
                    if (($state['striker_id'] ?? null) === $nsId) {
                        $state['striker_id'] = $state['non_striker_id'] ?? null;
                    }
                    $state['non_striker_id'] = $nsId;
                    if (!in_array($nsId, $battingOrder, true)) {
                        $battingOrder[] = $nsId;
                    }
                }
            }
            $state[$orderKey] = array_values(array_unique(array_filter($battingOrder)));
            if ($request->filled('bowler_id')) {
                $bId = (int) $request->input('bowler_id');
                $bowlingTeamNum = $battingTeamNum == 1 ? 2 : 1;
                $validBowler = $match->players()->where('team_number', $bowlingTeamNum)->find($bId);
                if ($validBowler) {
                    $state['bowler_id'] = $bId;
                }
            }
            $match->update(['live_state' => $state]);

            return $this->cricHeroesResponse($match, 'Active batsmen and bowler updated! 🏏');
        }

        // Action: Swap Strike (Batter Strike Rotation)
        if ($action === 'swap_strike') {
            $tmp = $state['striker_id'];
            $state['striker_id'] = $state['non_striker_id'];
            $state['non_striker_id'] = $tmp;
            $match->update(['live_state' => $state]);

            return $this->cricHeroesResponse($match, 'Strike rotated! 🔄');
        }

        // Action: Undo Last Ball
        if ($action === 'undo') {
            $history = $state['history'] ?? [];
            if (!empty($history)) {
                $last = array_pop($history);
                $state['striker_id'] = $last['state']['striker_id'];
                $state['non_striker_id'] = $last['state']['non_striker_id'];
                $state['bowler_id'] = $last['state']['bowler_id'];
                $state['this_over'] = $last['state']['this_over'];
                if (isset($last['state']['commentary'])) {
                    $state['commentary'] = $last['state']['commentary'];
                }
                if (isset($last['state']['wagon_wheel'])) {
                    $state['wagon_wheel'] = $last['state']['wagon_wheel'];
                }
                $state['history'] = $history;
                $state['needs_new_bowler'] = false;

                $score->update($last['score']);

                if (!empty($last['striker_stats']) && $state['striker_id']) {
                    \App\Models\MatchPlayer::where('id', $state['striker_id'])->update($last['striker_stats']);
                }
                if (!empty($last['bowler_stats']) && $state['bowler_id']) {
                    \App\Models\MatchPlayer::where('id', $state['bowler_id'])->update($last['bowler_stats']);
                }

                $match->update(['live_state' => $state]);
                return $this->cricHeroesResponse($match, 'Last delivery undone! ↩️');
            }
            return $this->cricHeroesResponse($match, 'Nothing to undo.');
        }

        // Action: Switch Innings (Move to 2nd Innings or requested inning)
        if ($action === 'switch_innings') {
            $currentInning = (int) ($state['batting_team_number'] ?? 1);
            $requestedInning = $request->input('target_inning');
            $newInning = in_array((int) $requestedInning, [1, 2], true)
                ? (int) $requestedInning
                : ($currentInning === 1 ? 2 : 1);
            $state['inning'] = $newInning;
            $state['batting_team_number'] = $newInning;
            $state['bowling_team_number'] = $newInning === 1 ? 2 : 1;
            $state['striker_id'] = null;
            $state['non_striker_id'] = null;
            $state['bowler_id'] = null;
            $state['this_over'] = [];
            $state['needs_new_bowler'] = false;
            $state['all_out'] = false;

            $this->ensureActiveMatchStateValid($state, $match);

            $matchUpdate = ['live_state' => $state];
            if ($match->status === 'abandoned' || str_contains(strtolower((string) $match->match_result), 'dismiss')) {
                $matchUpdate['status'] = 'live';
                $matchUpdate['match_result'] = null;
            }
            $match->update($matchUpdate);

            $battingTeamName = $newInning === 1 ? $match->team1_name : $match->team2_name;

            // Ensure previous inning score completed when advancing from 1 -> 2
            if ($newInning === 2) {
                $prevScore = $match->scores()->where('inning_number', 1)->first();
                if ($prevScore && $prevScore->status !== 'completed') {
                    $prevScore->update(['status' => 'completed']);
                }
            }

            // Ensure target inning score exists
            $newScore = $match->scores()->firstOrCreate(
                ['match_id' => $match->id, 'inning_number' => $newInning],
                [
                    'batting_team' => $battingTeamName,
                    'runs' => 0,
                    'wickets' => 0,
                    'overs' => '0.0',
                    'status' => 'live',
                ]
            );
            if ($newScore->status !== 'live' && $match->status !== 'completed') {
                $newScore->update(['status' => 'live']);
            }

            return $this->cricHeroesResponse($match, "Innings {$newInning} started! {$battingTeamName} batting 🏏", [
                'inning_switched' => true,
                'active_inning' => $newInning,
            ]);
        }

        // Match Overs & Completion checks
        $totalMatchOvers = (int) ($match->total_overs ?: 20);
        $maxBalls = $totalMatchOvers * 6;
        $currentBalls = $this->getOversInBalls($score->overs);

        // Check if match is already completed
        if ($match->status === 'completed') {
            return response()->json([
                'status' => 'error',
                'message' => 'Match is already completed! 🏆',
                'match_completed' => true,
            ], 422);
        }

        // Check if current inning has already finished its total overs
        if (!in_array($action, ['select_bowler', 'select_openers', 'select_batsmen', 'change_striker', 'change_non_striker', 'switch_innings', 'undo'])) {
            if ($currentBalls >= $maxBalls) {
                return response()->json([
                    'status' => 'error',
                    'message' => "Innings {$score->inning_number} complete! Max overs limit ({$totalMatchOvers}.0 ov) reached.",
                    'inning_completed' => true,
                ], 422);
            }
        }

        // Validate state before scoring
        $this->ensureActiveMatchStateValid($state, $match);

        $striker = ($state['striker_id'] ?? null) ? \App\Models\MatchPlayer::find($state['striker_id']) : null;
        $nonStriker = ($state['non_striker_id'] ?? null) ? \App\Models\MatchPlayer::find($state['non_striker_id']) : null;
        $bowler = ($state['bowler_id'] ?? null) ? \App\Models\MatchPlayer::find($state['bowler_id']) : null;

        // CRITICAL SCORING VALIDATION: Reject scoring if bowler or batsmen are not selected
        if (!in_array($action, ['select_bowler', 'select_openers', 'select_batsmen', 'change_striker', 'change_non_striker', 'switch_innings', 'undo'])) {
            if (!$bowler || $bowler->match_id !== $match->id || $bowler->team_number == $battingTeamNumber) {
                return response()->json([
                    'status' => 'error',
                    'message' => '⚠️ Please select a Bowler from the bowling team first!',
                    'needs_new_bowler' => true,
                ], 422);
            }

            if (!empty($state['needs_new_bowler'])) {
                return response()->json([
                    'status' => 'error',
                    'message' => '⚠️ Over completed! Please select a Bowler for the next over.',
                    'needs_new_bowler' => true,
                ], 422);
            }

            if (!$striker || !$nonStriker || $striker->match_id !== $match->id || $nonStriker->match_id !== $match->id) {
                return response()->json([
                    'status' => 'error',
                    'message' => '⚠️ Please select Striker and Non-Striker first!',
                    'needs_openers' => true,
                ], 422);
            }
        }

        $isLegalDelivery = false;
        $overBallText = '0';
        $runsScored = 0;
        $batRunsOnExtra = 0;
        $isWicket = false;
        $overCompleted = false;

        // Normal Run (0, 1, 2, 3, 4, 6)
        if ($action === 'run') {
            $runsScored = (int) $request->input('runs', 0);
            $isLegalDelivery = true;
            $overBallText = (string) $runsScored;

            if ($striker) {
                $striker->runs_scored += $runsScored;
                $striker->balls_faced += 1;
                if ($runsScored === 4) $striker->fours += 1;
                if ($runsScored === 6) $striker->sixes += 1;
                $striker->save();
                $striker->user?->recalculateCricketStats();
            }

            if ($bowler) {
                $bowler->runs_conceded += $runsScored;
                $bowler = $this->incrementBowlerBall($bowler);
                $bowler->save();
                $bowler->user?->recalculateCricketStats();
            }

            $score->runs += $runsScored;
            $score->overs = $this->incrementOversString($score->overs);
            $score->save();

            // Odd runs rotate strike!
            if (in_array($runsScored, [1, 3, 5])) {
                $tmp = $state['striker_id'];
                $state['striker_id'] = $state['non_striker_id'];
                $state['non_striker_id'] = $tmp;
                $this->ensureActiveMatchStateValid($state, $match);
            }
        }
        // Wide or No Ball (Extras)
        elseif ($action === 'wide' || $action === 'no_ball') {
            $extraRuns = (int) $request->input('runs', 1);
            $batRunsOnExtra = ($action === 'no_ball')
                ? max(0, (int) $request->input('bat_runs', $request->boolean('off_bat', false) ? max(0, $extraRuns - 1) : 0))
                : 0;
            if ($action === 'no_ball' && $batRunsOnExtra > 0 && $extraRuns <= 1) {
                $extraRuns = 1 + $batRunsOnExtra;
            }
            $overBallText = ($action === 'wide')
                ? ($extraRuns > 1 ? "{$extraRuns}WD" : 'WD')
                : ($batRunsOnExtra > 0 ? "NB+{$batRunsOnExtra}" : ($extraRuns > 1 ? "{$extraRuns}NB" : 'NB'));
            $isLegalDelivery = false;

            if ($action === 'no_ball' && $batRunsOnExtra > 0 && $striker) {
                $striker->runs_scored += $batRunsOnExtra;
                if ($batRunsOnExtra === 4) $striker->fours += 1;
                if ($batRunsOnExtra === 6) $striker->sixes += 1;
                $striker->save();
                $striker->user?->recalculateCricketStats();
            }

            if ($bowler) {
                $bowler->runs_conceded += $extraRuns;
                $bowler->save();
                $bowler->user?->recalculateCricketStats();
            }

            $score->runs += $extraRuns;
            $score->save();

            if ($action === 'no_ball' && in_array($batRunsOnExtra, [1, 3, 5], true)) {
                $tmp = $state['striker_id'];
                $state['striker_id'] = $state['non_striker_id'];
                $state['non_striker_id'] = $tmp;
                $this->ensureActiveMatchStateValid($state, $match);
            }
        } 
        // Byes / Leg Byes
        elseif ($action === 'bye' || $action === 'leg_bye') {
            $runs = (int) $request->input('runs', 1);
            $isLegalDelivery = true;
            $overBallText = ($action === 'bye') ? "{$runs}B" : "{$runs}LB";

            if ($striker) {
                $striker->balls_faced += 1;
                $striker->save();
            }
            if ($bowler) {
                $bowler = $this->incrementBowlerBall($bowler);
                $bowler->save();
            }

            $score->runs += $runs;
            $score->overs = $this->incrementOversString($score->overs);
            $score->save();

            if (in_array($runs, [1, 3])) {
                $tmp = $state['striker_id'];
                $state['striker_id'] = $state['non_striker_id'];
                $state['non_striker_id'] = $tmp;
            }
        } 
        // Wicket
        elseif ($action === 'wicket') {
            $isLegalDelivery = true;
            $isWicket = true;
            $overBallText = 'W';
            $howOut = $request->input('how_out', 'bowled');
            $dismissalText = $howOut;
            if ($bowler && !in_array($howOut, ['run out', 'timed out'])) {
                $dismissalText .= " b {$bowler->player_name}";
            }

            if ($striker) {
                $striker->balls_faced += 1;
                $striker->dismissal = $dismissalText;
                $striker->save();
                $striker->user?->recalculateCricketStats();
            }

            if ($bowler && $howOut !== 'run out') {
                $bowler->wickets_taken += 1;
                $bowler = $this->incrementBowlerBall($bowler);
                $bowler->save();
                $bowler->user?->recalculateCricketStats();
            } elseif ($bowler) {
                $bowler = $this->incrementBowlerBall($bowler);
                $bowler->save();
            }

            $score->wickets += 1;
            $score->overs = $this->incrementOversString($score->overs);
            $score->save();

            // Next batsman: if not specified, automatically find next available batsman in order
            $nextId = $request->input('next_batsman_id');
            if ($nextId) {
                $state['striker_id'] = (int) $nextId;
            } else {
                $state['striker_id'] = null;
            }
            $this->ensureActiveMatchStateValid($state, $match);
        }

        // Add to this_over delivery chips
        $thisOver = $state['this_over'] ?? [];
        $thisOver[] = $overBallText;
        $state['this_over'] = $thisOver;

        // Generate Dynamic CricHeroes/Cricbuzz Ball-by-Ball Commentary & Wagon-Wheel Point
        $shot = $request->input('shot');
        $battingHand = strtoupper(trim((string) $request->input('batting_hand', 'RHB'))) === 'LHB' ? 'LHB' : 'RHB';
        $shotZone = \App\Support\CricketWagonWheel::normalizeZone($shot);
        $customText = $request->input('commentary');
        $deliveryBallNumber = $this->formatDeliveryBallNumber((string) $score->overs, $isLegalDelivery);
        $runsForCommentary = ($action === 'run') ? $runsScored : (($action === 'wide' || $action === 'no_ball') ? ($extraRuns ?? 1) : (($action === 'bye' || $action === 'leg_bye') ? ($runs ?? 1) : 0));
        $wagonRuns = ($action === 'run') ? $runsScored : (($action === 'no_ball') ? $batRunsOnExtra : (($action === 'bye' || $action === 'leg_bye') ? ($runs ?? 0) : 0));
        $shotAngle = \App\Support\CricketWagonWheel::sanitizeAngle($request->input('shot_angle'), $shotZone, $battingHand);
        $shotDistance = \App\Support\CricketWagonWheel::sanitizeDistance($request->input('shot_distance'), $wagonRuns, $action);

        $commentaryItem = $this->generateBallCommentary(
            action: $action,
            runs: $runsForCommentary,
            shot: $shot,
            howOut: $isWicket ? ($howOut ?? 'bowled') : null,
            striker: $striker,
            bowler: $bowler,
            customText: $customText,
            deliveryBall: $deliveryBallNumber,
            badge: $overBallText,
            teamScore: "{$score->runs}/{$score->wickets}",
            battingHand: $battingHand,
            batRuns: $batRunsOnExtra,
            inning: (int) $battingTeamNumber,
            shotAngle: $shotAngle,
            shotDistance: $shotDistance
        );

        $commentaryList = $state['commentary'] ?? [];
        array_unshift($commentaryList, $commentaryItem);
        $commentaryList = \App\Support\CricketWagonWheel::normalizeCommentary($commentaryList, (int) $battingTeamNumber);
        if (count($commentaryList) > 150) {
            $commentaryList = array_slice($commentaryList, 0, 150);
        }
        $state['commentary'] = $commentaryList;

        if ($shotZone !== null) {
            $wagonList = $state['wagon_wheel'] ?? [];
            array_unshift($wagonList, [
                'id' => $commentaryItem['id'],
                'ball' => $deliveryBallNumber,
                'inning' => (int) $battingTeamNumber,
                'striker_id' => $striker?->id,
                'striker' => $striker?->player_name ?? 'Batter',
                'bowler_id' => $bowler?->id,
                'bowler' => $bowler?->player_name ?? 'Bowler',
                'runs' => $wagonRuns,
                'badge' => $overBallText,
                'badge_type' => $commentaryItem['badge_type'],
                'shot_zone' => $shotZone,
                'shot' => $commentaryItem['shot'],
                'shot_angle' => $shotAngle,
                'shot_distance' => $shotDistance,
                'batting_hand' => $battingHand,
            ]);
            if (count($wagonList) > 300) {
                $wagonList = array_slice($wagonList, 0, 300);
            }
            $state['wagon_wheel'] = $wagonList;
        }

        // Check if over completed (legal ball % 6 == 0)
        if ($isLegalDelivery) {
            $parts = explode('.', (string) $score->overs);
            $ballsInOver = (int) ($parts[1] ?? 0);
            if ($ballsInOver === 0) {
                $overCompleted = true;
                // Strike automatically rotates for new over!
                $tmp = $state['striker_id'];
                $state['striker_id'] = $state['non_striker_id'];
                $state['non_striker_id'] = $tmp;
                $state['needs_new_bowler'] = true;
                $this->ensureActiveMatchStateValid($state, $match);
            }
        }

        // Check for Innings Completion / Match Result
        $newBalls = $this->getOversInBalls($score->overs);
        $inningCompleted = false;
        $matchCompleted = false;
        $matchResultText = '';

        $score1 = $match->scores()->where('inning_number', 1)->first();

        if ($score->inning_number == 1) {
            $isAllOut = $score->wickets >= 10 || !empty($state['all_out']);
            if ($newBalls >= $maxBalls || $isAllOut) {
                $inningCompleted = true;
                $score->status = 'completed';
                $score->save();
            }
        } elseif ($score->inning_number == 2) {
            $target = ($score1 ? $score1->runs : 0) + 1;
            $isAllOut = $score->wickets >= 10 || !empty($state['all_out']);

            // Case A: Target Chased
            if ($score->runs >= $target) {
                $matchCompleted = true;
                $wicketsLeft = max(1, 10 - $score->wickets);
                $matchResultText = "{$match->team2_name} won by {$wicketsLeft} wickets";
            }
            // Case B: Overs Finished or All Out
            elseif ($newBalls >= $maxBalls || $isAllOut) {
                $matchCompleted = true;
                if ($score->runs < ($score1 ? $score1->runs : 0)) {
                    $margin = ($score1->runs) - $score->runs;
                    $matchResultText = "{$match->team1_name} won by {$margin} runs";
                } elseif ($score->runs == ($score1 ? $score1->runs : 0)) {
                    $matchResultText = "Match Tied!";
                }
            }

            if ($matchCompleted) {
                $score->status = 'completed';
                $score->save();
                $match->status = 'completed';
                $match->match_result = $matchResultText;
                $match->save();
                $match->syncOfficialsAndGroundStats();
            }
        }

        $match->update(['live_state' => $state]);

        $customMsg = $isWicket ? 'WICKET! ☝️' : ($runsScored == 6 ? 'SIX! 💥' : ($runsScored == 4 ? 'FOUR! 🏏' : 'Ball recorded! ⚡'));
        if ($matchCompleted) {
            $customMsg = "🏆 MATCH OVER! {$matchResultText}";
        } elseif ($inningCompleted) {
            $customMsg = "🏏 Innings 1 Complete! Target: " . (($score1 ? $score1->runs : 0) + 1);
        }

        return $this->cricHeroesResponse(
            $match,
            $customMsg,
            [
                'over_completed' => $overCompleted,
                'wicket' => $isWicket,
                'inning_completed' => $inningCompleted,
                'match_completed' => $matchCompleted,
                'match_result' => $matchResultText,
            ]
        );
    }

    public function getOversInBalls(string|float|null $overs): int
    {
        $parts = explode('.', (string) ($overs ?: '0.0'));
        $ov = (int) ($parts[0] ?? 0);
        $bl = (int) ($parts[1] ?? 0);
        return ($ov * 6) + $bl;
    }

    protected function ensureActiveMatchStateValid(array &$state, CricketMatch $match): void
    {
        $battingTeamNumber = $state['batting_team_number'] ?? 1;
        $bowlingTeamNumber = $battingTeamNumber == 1 ? 2 : 1;

        $battingPlayers = $match->players()->where('team_number', $battingTeamNumber)->get();
        $bowlingPlayers = $match->players()->where('team_number', $bowlingTeamNumber)->get();

        // 1. Validate Batsmen
        $isPlayerOut = function(?int $playerId) use ($battingPlayers) {
            if (!$playerId) return true;
            $p = $battingPlayers->firstWhere('id', $playerId);
            if (!$p) return true;
            $d = strtolower(trim((string)$p->dismissal));
            return !empty($d) && $d !== 'not out';
        };

        $availableNotOut = function(array $excludeIds = []) use ($battingPlayers) {
            return $battingPlayers->filter(function($p) use ($excludeIds) {
                if (in_array($p->id, $excludeIds)) return false;
                $d = strtolower(trim((string)$p->dismissal));
                return empty($d) || $d === 'not out';
            });
        };

        // If striker is missing, invalid or already OUT, replace with next available not-out batsman
        if ($isPlayerOut($state['striker_id'] ?? null)) {
            $exclude = array_filter([$state['non_striker_id'] ?? null]);
            $next = $availableNotOut($exclude)->first();
            $state['striker_id'] = $next?->id ?? null;
        }

        // If non-striker is missing, invalid, already OUT, or duplicate of striker, replace
        if ($isPlayerOut($state['non_striker_id'] ?? null) || (!empty($state['non_striker_id']) && $state['non_striker_id'] === ($state['striker_id'] ?? null))) {
            $exclude = array_filter([$state['striker_id'] ?? null]);
            $next = $availableNotOut($exclude)->first();
            $state['non_striker_id'] = $next?->id ?? null;
        }

        // Check if both are empty (team is all out)
        if (empty($state['striker_id']) && empty($state['non_striker_id'])) {
            $state['all_out'] = true;
        }

        // 2. Validate Bowler: MUST belong to this match and bowling team
        $currentBowlerId = $state['bowler_id'] ?? null;
        $isValidBowler = false;
        if ($currentBowlerId) {
            $isValidBowler = $bowlingPlayers->contains('id', $currentBowlerId);
        }

        if (!$isValidBowler && $bowlingPlayers->isNotEmpty()) {
            // Find a preferred bowler (roles with Bowler or All-Rounder) or first available
            $preferred = $bowlingPlayers->first(function($p) {
                $role = strtolower((string)$p->player_role);
                return str_contains($role, 'bowler') || str_contains($role, 'all-rounder');
            }) ?? $bowlingPlayers->first();

            $state['bowler_id'] = $preferred?->id ?? null;
        } elseif (!$isValidBowler) {
            $state['bowler_id'] = null;
        }

        // 3. Batting order tracking: Track chronological order of batsmen coming to the crease
        $orderKey = "batting_order_{$battingTeamNumber}";
        $currentOrder = $state[$orderKey] ?? [];
        if (!empty($state['striker_id']) && !in_array((int)$state['striker_id'], $currentOrder)) {
            $currentOrder[] = (int) $state['striker_id'];
        }
        if (!empty($state['non_striker_id']) && !in_array((int)$state['non_striker_id'], $currentOrder)) {
            $currentOrder[] = (int) $state['non_striker_id'];
        }
        $state[$orderKey] = array_values(array_unique(array_filter($currentOrder)));
    }

    public function getSortedBattingSquad(CricketMatch $match, int $teamNumber, array $state): \Illuminate\Support\Collection
    {
        $players = $teamNumber == 1 ? $match->team1Players : $match->team2Players;
        $orderKey = "batting_order_{$teamNumber}";
        $battingOrder = $state[$orderKey] ?? [];

        $currentStrikerId = $state['striker_id'] ?? null;
        $currentNonStrikerId = $state['non_striker_id'] ?? null;

        if (empty($battingOrder) && ($state['batting_team_number'] ?? 1) == $teamNumber) {
            $battingOrder = array_values(array_filter([$currentStrikerId, $currentNonStrikerId]));
        }

        return $players->sort(function ($a, $b) use ($battingOrder, $currentStrikerId, $currentNonStrikerId) {
            $aInOrder = array_search($a->id, $battingOrder);
            $bInOrder = array_search($b->id, $battingOrder);

            $aIsOut = $a->dismissal && !in_array(strtolower(trim($a->dismissal)), ['not out', 'yet to bat', 'did not bat', 'dnb', '']);
            $bIsOut = $b->dismissal && !in_array(strtolower(trim($b->dismissal)), ['not out', 'yet to bat', 'did not bat', 'dnb', '']);

            $aIsAtCrease = in_array($a->id, array_filter([$currentStrikerId, $currentNonStrikerId]));
            $bIsAtCrease = in_array($b->id, array_filter([$currentStrikerId, $currentNonStrikerId]));

            $aHasBatted = ($aInOrder !== false) || $a->balls_faced > 0 || $a->runs_scored > 0 || $aIsOut || $aIsAtCrease;
            $bHasBatted = ($bInOrder !== false) || $b->balls_faced > 0 || $b->runs_scored > 0 || $bIsOut || $bIsAtCrease;

            // Batsmen who have batted come before those who have not
            if ($aHasBatted && !$bHasBatted) return -1;
            if (!$aHasBatted && $bHasBatted) return 1;

            // Both batted: sort by batting order of appearance (index in batting_order)
            if ($aHasBatted && $bHasBatted) {
                if ($aInOrder !== false && $bInOrder !== false) {
                    return $aInOrder <=> $bInOrder;
                }
                if ($aInOrder !== false) return -1;
                if ($bInOrder !== false) return 1;
                return $a->id <=> $b->id;
            }

            // Neither batted: sort by squad order / id
            return $a->id <=> $b->id;
        })->values();
    }

    protected function incrementOversString(?string $overs): string
    {
        $parts = explode('.', (string) ($overs ?: '0.0'));
        $ov = (int) ($parts[0] ?? 0);
        $bl = (int) ($parts[1] ?? 0) + 1;
        if ($bl >= 6) {
            $ov += 1;
            $bl = 0;
        }
        return "{$ov}.{$bl}";
    }

    protected function incrementBowlerBall(\App\Models\MatchPlayer $bowler): \App\Models\MatchPlayer
    {
        $parts = explode('.', (string) ($bowler->overs_bowled ?: '0.0'));
        $ov = (int) ($parts[0] ?? 0);
        $bl = (int) ($parts[1] ?? 0) + 1;
        if ($bl >= 6) {
            $ov += 1;
            $bl = 0;
        }
        $bowler->overs_bowled = "{$ov}.{$bl}";
        return $bowler;
    }

    /**
     * Compute delivery ball label (e.g. 0.1, 0.6, 1.2, etc.).
     */
    protected function formatDeliveryBallNumber(string $currentOvers, bool $isLegalDelivery): string
    {
        $parts = explode('.', $currentOvers ?: '0.0');
        $ov = (int) ($parts[0] ?? 0);
        $bl = (int) ($parts[1] ?? 0);
        if ($isLegalDelivery && $bl === 0 && $ov > 0) {
            return ($ov - 1) . '.6';
        }
        return "{$ov}.{$bl}";
    }

    /**
     * Generate dynamic CricHeroes / Cricbuzz style ball-by-ball commentary.
     */
    protected function generateBallCommentary(
        string $action,
        int $runs,
        ?string $shot,
        ?string $howOut,
        ?\App\Models\MatchPlayer $striker,
        ?\App\Models\MatchPlayer $bowler,
        ?string $customText,
        string $deliveryBall,
        string $badge,
        string $teamScore,
        string $battingHand = 'RHB',
        int $batRuns = 0,
        int $inning = 1,
        ?float $shotAngle = null,
        ?float $shotDistance = null
    ): array {
        $strikerName = $striker ? $striker->player_name : 'Batter';
        $bowlerName = $bowler ? $bowler->player_name : 'Bowler';
        $shotRaw = strtolower(trim((string) $shot));
        $zoneMeta = \App\Support\CricketWagonWheel::zoneMeta($shotRaw, $battingHand);
        $shotZone = $zoneMeta['key'] ?? null;
        $shotLabel = $zoneMeta['label'] ?? ($shotRaw !== '' ? ucwords(str_replace('_', ' ', $shotRaw)) : null);
        $zonePhrase = $zoneMeta['phrase'] ?? '';

        $effectiveRuns = ($action === 'no_ball' && $batRuns > 0) ? $batRuns : $runs;
        $badgeType = 'dot';
        if ($action === 'wicket') {
            $badgeType = 'wicket';
        } elseif ($action === 'no_ball' && $batRuns === 4) {
            $badgeType = 'four';
        } elseif ($action === 'no_ball' && $batRuns === 6) {
            $badgeType = 'six';
        } elseif ($action === 'wide' || $action === 'no_ball') {
            $badgeType = 'extra';
        } elseif ($action === 'bye' || $action === 'leg_bye') {
            $badgeType = 'bye';
        } elseif ($runs === 4) {
            $badgeType = 'four';
        } elseif ($runs === 6) {
            $badgeType = 'six';
        } elseif ($runs > 0) {
            $badgeType = 'run';
        }

        $baseItem = [
            'id' => (string) \Illuminate\Support\Str::uuid(),
            'ball' => $deliveryBall,
            'inning' => $inning,
            'badge' => $badge,
            'badge_type' => $badgeType,
            'bowler_id' => $bowler?->id,
            'bowler' => $bowlerName,
            'striker_id' => $striker?->id,
            'striker' => $strikerName,
            'runs' => $runs,
            'bat_runs' => $action === 'run' ? $runs : $batRuns,
            'shot' => $shotLabel,
            'shot_zone' => $shotZone,
            'shot_angle' => $shotAngle,
            'shot_distance' => $shotDistance,
            'batting_hand' => $battingHand === 'LHB' ? 'LHB' : 'RHB',
            'team_score' => $teamScore,
            'time' => now()->format('h:i A'),
        ];

        // Custom commentary entered by scorer takes top priority
        if (!empty($customText)) {
            $desc = trim($customText);
            $heading = "{$bowlerName} to {$strikerName}";
            if ($badgeType === 'four') $heading .= ', FOUR!';
            elseif ($badgeType === 'six') $heading .= ', SIX!';
            elseif ($badgeType === 'wicket') $heading .= ', OUT!';
            return array_merge($baseItem, [
                'heading' => $heading,
                'text' => $desc,
            ]);
        }

        $boundaryFourByZone = [
            'cover' => "Glorious cover drive! {$strikerName} leans into it and creams {$bowlerName} through extra cover to the fence!",
            'long_off' => "Crisp lofted drive past mid-off! {$strikerName} sends it racing across the turf to the long-off boundary for four!",
            'scoop' => "Cheeky scoop over the keeper! {$strikerName} uses {$bowlerName}'s pace brilliantly and races it away for four!",
            'point' => "Square cut! Short and wide outside off, {$strikerName} pounces and slashes {$bowlerName} past backward point for four!",
            'third_man' => "Steered safely past slip! {$strikerName} opens the face of the bat and guides it down to third man for four!",
            'long_on' => "Punched crisply past mid-on! {$strikerName} times it cleanly down the ground to the long-on fence!",
            'deep_square' => "Pulled away with disdain! {$strikerName} rocks back and hammers {$bowlerName} to deep square leg for four!",
            'straight' => "Textbook straight drive! {$strikerName} drives on the up past {$bowlerName} straight down the ground for four!",
            'midwicket' => "Whipped off the pads! Sublime wristwork by {$strikerName}, finds the gap through deep mid-wicket for a boundary!",
            'fine_leg' => "Glanced fine down to fine leg! {$strikerName} beats the diving fielder cleanly to the boundary!",
        ];

        $boundarySixByZone = [
            'cover' => "Inside out over extra cover! {$strikerName} stands tall and lofts {$bowlerName} over the off-side ropes for SIX!",
            'long_off' => "Lofted cleanly over long-off! {$strikerName} holds his shape beautifully and clears the boundary for SIX!",
            'long_on' => "Slogged clean over long-on! Massive arc off {$bowlerName}, clears the boundary ropes comfortably for SIX!",
            'straight' => "Straight as an arrow! {$strikerName} launches {$bowlerName} back over his head into the sightscreen for a huge SIX!",
            'scoop' => "Audacious scoop right over the keeper's head! {$strikerName} uses the pace and sends it flying for SIX!",
            'third_man' => "Upper-cut over third man! {$strikerName} rides the bounce and sends it sailing over the ropes behind square for SIX!",
            'fine_leg' => "Smoked over fine leg! {$strikerName} gets down low and sweeps {$bowlerName} high into the leg-side stands for SIX!",
            'deep_square' => "Hooked high over deep square leg! Pure power from {$strikerName} off {$bowlerName}, sails into the crowd for SIX!",
            'midwicket' => "Dispatched with immense authority! {$strikerName} hammers {$bowlerName} high and deep over mid-wicket for SIX!",
            'point' => "Carved over backward point! Tremendous bat speed by {$strikerName}, slices {$bowlerName} over the rope for SIX!",
        ];

        $heading = "{$bowlerName} to {$strikerName}";
        $desc = '';

        if ($action === 'wicket') {
            $howOutNorm = strtolower(trim((string) $howOut));
            $heading .= ', OUT!';
            if ($howOutNorm === 'bowled') {
                $desc = "Clean bowled! Stumps shattered as {$strikerName} plays all over a sharp delivery from {$bowlerName}. Timber!";
            } elseif ($howOutNorm === 'caught') {
                $desc = $shotLabel
                    ? "In the air {$zonePhrase}... TAKEN! {$strikerName} hits it straight to the fielder at {$shotLabel} off {$bowlerName}!"
                    : "In the air... and TAKEN! Mistimed stroke off {$bowlerName}, safe hands in the outfield send {$strikerName} back!";
            } elseif ($howOutNorm === 'lbw') {
                $desc = "Loud appeal for LBW and the finger goes UP! {$bowlerName} traps {$strikerName} plumb in front of the stumps!";
            } elseif ($howOutNorm === 'run out') {
                $desc = $shotLabel
                    ? "RUN OUT! Pushed {$zonePhrase}, sharp pick-up and direct hit catches {$strikerName} short of the crease!"
                    : "RUN OUT! Mix-up between the batters and a direct hit catches {$strikerName} well short of the crease!";
            } elseif ($howOutNorm === 'stumped') {
                $desc = "Stumped! {$strikerName} dances down the track, beaten by {$bowlerName}, and the keeper whips the bails off in a flash!";
            } else {
                $desc = "Wicket falls! Huge breakthrough for {$bowlerName} as {$strikerName} departs ({$howOutNorm}).";
            }
        } elseif ($action === 'no_ball') {
            if ($batRuns >= 6) {
                $heading .= ', NO BALL & SIX!';
                $desc = "Overstepped by {$bowlerName}! " . ($boundarySixByZone[$shotZone] ?? "{$strikerName} smashes the No Ball for SIX! Free Hit coming up!");
            } elseif ($batRuns === 4) {
                $heading .= ', NO BALL & FOUR!';
                $desc = "No Ball! {$strikerName} cashes in on the overstep" . ($zonePhrase !== '' ? " {$zonePhrase} to the fence" : '') . "! Free Hit next ball!";
            } elseif ($batRuns > 0) {
                $heading .= ", NO BALL (+{$batRuns})";
                $desc = "Overstepped by {$bowlerName}! {$strikerName} picks up {$batRuns} run(s)" . ($zonePhrase !== '' ? " {$zonePhrase}" : '') . " plus the No Ball penalty. Free Hit coming up!";
            } else {
                $heading .= ', NO BALL';
                $desc = "Overstepped the bowling crease! Umpire calls No Ball against {$bowlerName}, extra run awarded and Free Hit coming up!";
            }
        } elseif ($action === 'wide') {
            $heading .= $runs > 1 ? ", {$runs} WIDES" : ', WIDE';
            $desc = $runs >= 5
                ? "{$runs} Wides! {$bowlerName} strays way down the leg side, beats the keeper and races to the boundary!"
                : ($runs > 1
                    ? "{$runs} Wides! Loose delivery down the leg side from {$bowlerName}, batters sneak extra runs."
                    : "Wide ball! {$bowlerName} strays outside the tramline, umpire signals an extra run.");
        } elseif ($action === 'bye' || $action === 'leg_bye') {
            $labelExtra = $action === 'bye' ? 'Bye' : 'Leg Bye';
            $heading .= ", {$runs} " . ($runs === 1 ? $labelExtra : "{$labelExtra}s");
            $origin = $action === 'bye'
                ? "Beats the bat and keeper fails to collect cleanly"
                : "Struck on the pad off {$bowlerName}";
            $desc = $zonePhrase !== ''
                ? "{$origin}, deflected {$zonePhrase} as batters take {$runs} {$labelExtra}(s)."
                : "{$origin}, batters hustle across for {$runs} {$labelExtra}(s).";
        } elseif ($effectiveRuns === 6) {
            $heading .= ', SIX!';
            $desc = $boundarySixByZone[$shotZone] ?? "Massive hit! {$strikerName} launches {$bowlerName} high into the stands for a colossal SIX!";
        } elseif ($effectiveRuns === 4) {
            $heading .= ', FOUR!';
            $desc = $boundaryFourByZone[$shotZone] ?? "Cracking boundary! {$strikerName} pierces the infield off {$bowlerName} and it races to the fence for four!";
        } elseif ($effectiveRuns === 1) {
            $heading .= ', 1 run';
            $desc = $zonePhrase !== ''
                ? "{$strikerName} works {$bowlerName} smartly {$zonePhrase} with soft hands to rotate the strike for 1 run."
                : "Worked into the gap by {$strikerName} off {$bowlerName} for a brisk single.";
        } elseif ($effectiveRuns === 2 || $effectiveRuns === 3) {
            $heading .= ", {$effectiveRuns} runs";
            $desc = $zonePhrase !== ''
                ? "Placed cleanly {$zonePhrase}! Great running between the wickets by {$strikerName} turns it into {$effectiveRuns} runs."
                : "Driven into the deep off {$bowlerName}; sharp hustle between the wickets gets {$strikerName} {$effectiveRuns} runs.";
        } else {
            $heading .= ', no run';
            $desc = $zonePhrase !== ''
                ? "Struck cleanly {$zonePhrase} by {$strikerName}, but straight to the fielder — sharp stop, no run."
                : "Solid defense from {$strikerName} against a tight delivery from {$bowlerName}, no run.";
        }

        return array_merge($baseItem, [
            'heading' => $heading,
            'text' => $desc,
        ]);
    }

    protected function enrichLiveStateDisplay(array &$state, CricketMatch $match): void
    {
        $activeInn = (int) ($state['batting_team_number'] ?? $state['inning'] ?? 1);
        $commentary = is_array($state['commentary'] ?? null) ? $state['commentary'] : [];
        if (!empty($commentary)) {
            $state['commentary'] = \App\Support\CricketWagonWheel::normalizeCommentary($commentary, $activeInn);
        }
        $wagon = is_array($state['wagon_wheel'] ?? null) ? $state['wagon_wheel'] : [];
        $backfilled = \App\Support\CricketWagonWheel::backfillWagonWheel($wagon, $state['commentary'] ?? [], $activeInn);
        if (!empty($backfilled) || array_key_exists('wagon_wheel', $state)) {
            $state['wagon_wheel'] = $backfilled;
        }
    }

    protected function cricHeroesResponse(CricketMatch $match, string $msg, array $extra = []): JsonResponse
    {
        CricketMatch::forgetLocalCenterCache((int) $match->id);
        $match->load(['scores', 'players.user']);
        $state = $match->live_state ?: [];
        $this->enrichLiveStateDisplay($state, $match);
        $playersById = $match->players->keyBy('id');
        $striker = ($state['striker_id'] ?? null) ? $playersById->get((int) $state['striker_id']) : null;
        $nonStriker = ($state['non_striker_id'] ?? null) ? $playersById->get((int) $state['non_striker_id']) : null;
        $bowler = ($state['bowler_id'] ?? null) ? $playersById->get((int) $state['bowler_id']) : null;

        $score = $match->scores->where('inning_number', $state['batting_team_number'] ?? 1)->first();

        return response()->json(array_merge([
            'status' => 'success',
            'message' => $msg,
            'state' => $state,
            'striker' => $striker,
            'non_striker' => $nonStriker,
            'nonStriker' => $nonStriker,
            'bowler' => $bowler,
            'score' => $score,
            'match' => $match,
        ], $extra));
    }

    /**
     * Create a fresh Rematch (copying teams, match settings, and both squads without stats).
     */
    public function rematch(Request $request, CricketMatch $match): RedirectResponse|JsonResponse
    {
        $this->authorizeMatch($match);
        $match->load(['players']);

        // 1. Create cloned match
        $newMatch = CricketMatch::create([
            'user_id' => Auth::id(),
            'team1_name' => $match->team1_name,
            'team2_name' => $match->team2_name,
            'tournament_name' => $match->tournament_name ?? 'Friendly Match',
            'match_type' => $match->match_type ?? 'T20',
            'total_overs' => $match->total_overs ?? 20,
            'ball_type' => $match->ball_type ?? 'Tennis Ball',
            'venue' => $match->venue ?? 'Local Ground',
            'match_date' => now()->toDateString(),
            'status' => 'live',
            'toss_decision' => null,
            'match_result' => null,
            'player_of_match' => null,
            'stream_url' => $match->stream_url ?? null,
        ]);

        // 2. Create blank scores for Inning 1 and Inning 2
        Score::create([
            'match_id' => $newMatch->id,
            'inning_number' => 1,
            'batting_team' => $newMatch->team1_name,
            'runs' => 0,
            'wickets' => 0,
            'overs' => '0.0',
            'status' => 'live',
        ]);

        Score::create([
            'match_id' => $newMatch->id,
            'inning_number' => 2,
            'batting_team' => $newMatch->team2_name,
            'runs' => 0,
            'wickets' => 0,
            'overs' => '0.0',
            'status' => 'scheduled',
        ]);

        // 3. Clone all squad players with reset match stats
        foreach ($match->players as $p) {
            MatchPlayer::create([
                'match_id' => $newMatch->id,
                'user_id' => $p->user_id,
                'team_number' => $p->team_number,
                'team_name' => $p->team_name,
                'player_name' => $p->player_name,
                'player_phone' => $p->player_phone,
                'player_role' => $p->player_role,
                'is_captain' => $p->is_captain,
                'is_wicketkeeper' => $p->is_wicketkeeper,
                'runs_scored' => 0,
                'balls_faced' => 0,
                'fours' => 0,
                'sixes' => 0,
                'dismissal' => 'not out',
                'overs_bowled' => '0.0',
                'maidens' => 0,
                'runs_conceded' => 0,
                'wickets_taken' => 0,
            ]);
        }

        // 4. Initialize valid live state with openers & bowler for new match
        $newMatch->load(['players']);
        $state = [
            'inning' => 1,
            'batting_team_number' => 1,
            'bowling_team_number' => 2,
            'striker_id' => null,
            'non_striker_id' => null,
            'bowler_id' => null,
            'this_over' => [],
            'history' => [],
        ];
        $this->ensureActiveMatchStateValid($state, $newMatch);
        $newMatch->update(['live_state' => $state]);

        if ($request->wantsJson() || $request->ajax()) {
            return response()->json([
                'status' => 'success',
                'message' => 'Rematch created! Squads copied successfully 🏏',
                'match' => $newMatch,
                'redirect_url' => route('matches.show', $newMatch),
            ]);
        }

        return redirect()->route('matches.show', $newMatch)->with('status', 'Rematch created! Both squads copied successfully 🏏');
    }

    /**
     * Rate official umpire for this match (1-5 stars).
     */
    public function rateUmpire(Request $request, CricketMatch $match): JsonResponse|RedirectResponse
    {
        $validated = $request->validate([
            'rating' => 'required|numeric|min:1|max:5',
        ]);

        if (!$match->umpire_id) {
            return back()->with('error', 'No official umpire is assigned to this match.');
        }

        $match->update(['umpire_rating' => $validated['rating']]);
        if ($match->umpire) {
            $match->umpire->recalculateStats();
        }

        if ($request->wantsJson()) {
            return response()->json([
                'status' => 'success',
                'message' => 'Umpire rating submitted successfully! ⭐',
                'umpire_rating' => (float) $validated['rating'],
                'new_overall_rating' => (float) $match->umpire?->fresh()->rating,
            ]);
        }

        return back()->with('status', 'Umpire rating submitted successfully! ⭐');
    }

    /**
     * Remove the specified match from storage.
     */
    public function destroy(CricketMatch $match): RedirectResponse
    {
        $this->authorizeMatch($match);
        $match->delete();

        return redirect()->route('matches.index')->with('status', 'Match deleted successfully.');
    }

    /**
     * Check whether the currently authenticated user is the match organizer.
     */
    protected function isMatchOrganizer(CricketMatch $match): bool
    {
        $userId = Auth::id();
        return (bool) $userId && (int) $match->user_id === (int) $userId;
    }

    /**
     * Custom match authorization check.
     */
    protected function authorizeMatch(CricketMatch $match): void
    {
        if (!$this->isMatchOrganizer($match)) {
            abort(403, 'Unauthorized action.');
        }
    }

    /**
     * Add a player to a match squad from the organizer broadcast/scorecard studio.
     */
    public function addSquadPlayer(Request $request, CricketMatch $match): JsonResponse
    {
        $this->authorizeMatch($match);

        $validated = $request->validate([
            'team_number' => 'required|in:1,2',
            'player_name' => 'required|string|max:100',
            'player_phone' => 'nullable|string|max:30',
            'player_role' => 'nullable|string|max:50',
            'is_captain' => 'nullable|boolean',
            'is_wicketkeeper' => 'nullable|boolean',
            'user_id' => 'nullable|exists:users,id',
        ]);

        $teamName = (int) $validated['team_number'] === 1 ? $match->team1_name : $match->team2_name;
        $userId = $validated['user_id'] ?? null;
        if (!$userId && !empty($validated['player_phone'])) {
            $clean = preg_replace('/[^0-9]/', '', $validated['player_phone']);
            if ($clean !== '') {
                $userId = User::whereRaw("REPLACE(REPLACE(REPLACE(phone, ' ', ''), '-', ''), '+', '') LIKE ?", ["%{$clean}%"])->value('id');
            }
        }

        $player = MatchPlayer::create([
            'match_id' => $match->id,
            'user_id' => $userId,
            'team_number' => (int) $validated['team_number'],
            'team_name' => $teamName,
            'player_name' => trim($validated['player_name']),
            'player_phone' => $validated['player_phone'] ?? null,
            'player_role' => $validated['player_role'] ?? 'All-Rounder',
            'is_captain' => (bool) ($validated['is_captain'] ?? false),
            'is_wicketkeeper' => (bool) ($validated['is_wicketkeeper'] ?? false),
        ]);

        return response()->json([
            'status' => 'success',
            'message' => "{$player->player_name} added to {$teamName}!",
            'player' => $player->load('user'),
        ]);
    }

    /**
     * Dashboard view.
     */
    public function dashboard(Request $request, CricketDataService $cricket): View
    {
        $userId = $request->user()?->id ?? Auth::id();
        $cacheKey = 'dashboard_view_data_' . ($userId ?: 'guest');
        $staleKey = $cacheKey . '_stale';
        $force = $request->get('refresh') === 'true';
        $focusPostId = (int) $request->query('post', 0);

        if ($force) {
            \Illuminate\Support\Facades\Cache::forget($cacheKey);
            \Illuminate\Support\Facades\Cache::forget($staleKey);
        }

        $freshPosts = function ($matches) use ($focusPostId) {
            try {
                $hasPinCols = \Illuminate\Support\Facades\Cache::remember('post_comments_pin_ready_v1', 86400, function () {
                    if (!\Illuminate\Support\Facades\Schema::hasColumns('post_comments', ['likes_count', 'is_pinned'])) {
                        try {
                            \Illuminate\Support\Facades\Artisan::call('migrate', ['--force' => true]);
                        } catch (\Throwable $migEx) {
                            \Illuminate\Support\Facades\Log::warning('Feed auto-migrate warning: ' . $migEx->getMessage());
                        }
                    }
                    return \Illuminate\Support\Facades\Schema::hasColumns('post_comments', ['likes_count', 'is_pinned']);
                });

                $commentCols = ['id', 'match_post_id', 'user_id', 'user_name', 'avatar_color', 'comment', 'created_at'];
                if ($hasPinCols) {
                    $commentCols[] = 'likes_count';
                    $commentCols[] = 'is_pinned';
                }

                $cachedPosts = \Illuminate\Support\Facades\Cache::remember('feed_latest_posts_v2', 180, function () use ($commentCols, $hasPinCols) {
                    return MatchPost::select([
                            'id',
                            'match_id',
                            'user_id',
                            'user_name',
                            'avatar_color',
                            'content',
                            'content_hi',
                            'content_hn',
                            'post_type',
                            'media_url',
                            'insta_url',
                            'team_tag',
                            'likes_count',
                            'is_approved',
                            'over_metric',
                            'ball_metric',
                            'created_at',
                        ])
                        ->withCount('comments')
                        ->with(['user:id,name,username,avatar', 'comments' => function ($q) use ($commentCols, $hasPinCols) {
                            $q->select($commentCols);
                            if ($hasPinCols) {
                                $q->orderByDesc('is_pinned');
                            }
                            $q->latest()->take(25);
                        }])
                        ->latest()
                        ->take(25)
                        ->get();
                });

                $postsCollection = $cachedPosts->map(function ($post) use ($matches) {
                    $item = clone $post;
                    if (str_starts_with((string) $item->match_id, 'article_')) {
                        $item->match_name = 'CricApp Story • ' . ($item->team_tag ?: 'Cricket');
                        $item->series_name = 'Editorial & Fan Buzz';
                        $item->match_status = 'Story';
                    } else {
                        $matched = $matches->firstWhere('id', (string) $item->match_id);
                        $item->match_name = $matched ? $matched['title'] : ($item->team_tag ? $item->team_tag . ' Match' : 'Live Cricket Match');
                        $item->series_name = $matched ? $matched['series'] : 'Cricket Series';
                        $item->match_status = $matched ? $matched['status'] : 'Live';
                    }
                    return $item;
                });

                if ($focusPostId > 0 && !$postsCollection->contains('id', $focusPostId)) {
                    $focused = MatchPost::withCount('comments')
                        ->with(['user:id,name,username,avatar', 'comments' => function ($q) use ($commentCols, $hasPinCols) {
                            $q->select($commentCols);
                            if ($hasPinCols) {
                                $q->orderByDesc('is_pinned');
                            }
                            $q->latest()->take(25);
                        }])
                        ->find($focusPostId);
                    if ($focused) {
                        $matched = $matches->firstWhere('id', (string) $focused->match_id);
                        $focused->match_name = $matched ? $matched['title'] : ($focused->team_tag ? $focused->team_tag . ' Match' : 'Live Cricket Match');
                        $focused->series_name = $matched ? $matched['series'] : 'Cricket Series';
                        $focused->match_status = $matched ? $matched['status'] : 'Live';
                        $postsCollection = $postsCollection->prepend($focused);
                    }
                }

                return $postsCollection;
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::error('Feed $freshPosts error: ' . $e->getMessage());
                try {
                    return MatchPost::latest()->take(25)->get()->map(function ($post) use ($matches) {
                        $matched = $matches->firstWhere('id', (string) $post->match_id);
                        $post->match_name = $matched ? $matched['title'] : ($post->team_tag ? $post->team_tag . ' Match' : 'Live Cricket Match');
                        $post->series_name = $matched ? $matched['series'] : 'Cricket Series';
                        $post->match_status = $matched ? $matched['status'] : 'Live';
                        return $post;
                    });
                } catch (\Throwable $e2) {
                    return collect([]);
                }
            }
        };

        $cached = \Illuminate\Support\Facades\Cache::get($cacheKey);
        if ($cached && !$force) {
            $cached['allPosts'] = $freshPosts($cached['cricbuzzMatches'] ?? collect([]));
            $cached['focusPostId'] = $focusPostId;
            return view('dashboard', $cached);
        }

        $stale = \Illuminate\Support\Facades\Cache::get($staleKey);
        if ($stale && !$force) {
            $stale['allPosts'] = $freshPosts($stale['cricbuzzMatches'] ?? collect([]));
            $stale['focusPostId'] = $focusPostId;
            return view('dashboard', $stale);
        }

        $userMatches = collect([]);
        try {
            if ($userId) {
                $userMatches = CricketMatch::with(['scores'])
                    ->where('user_id', $userId)
                    ->orderByDesc('match_date')
                    ->get();
            }
        } catch (\Throwable $e) {
            $userMatches = collect([]);
        }

        $totalMatches = $userMatches->count();
        $liveMatches = $userMatches->where('status', 'live')->count();

        // 1. Sync Cricbuzz editorial news periodically (at most once every 30 mins, single duplicate-check query)
        \Illuminate\Support\Facades\Cache::remember('cricbuzz_news_periodic_sync', 1800, function () use ($cricket) {
            try {
                $newsArticles = $cricket->getCricketNews();
                if (!empty($newsArticles)) {
                    $recentContents = MatchPost::where('user_name', 'Cricbuzz Editorial')
                        ->latest()
                        ->take(20)
                        ->pluck('content')
                        ->implode("\n");

                    foreach (array_slice($newsArticles, 0, 5) as $news) {
                        $newsTitle = $news['title'] ?? '';
                        $newsImage = $news['image'] ?? null;
                        $newsStory = $news['story'] ?? '';
                        $newsContext = $news['context'] ?? 'CRICKET NEWS';

                        if (!empty($newsTitle) && !str_contains($recentContents, substr($newsTitle, 0, 25))) {
                            $editorialCreator = \App\Services\CommunityCreatorService::resolveOrCreateForName('Cricbuzz Editorial', 'Cricket News');
                            MatchPost::create([
                                'match_id' => '147942',
                                'user_id' => $editorialCreator->id,
                                'user_name' => $editorialCreator->name,
                                'avatar_color' => 'emerald',
                                'content' => "📰 **" . $newsTitle . "**\n\n" . $newsStory,
                                'post_type' => 'news',
                                'media_url' => $newsImage,
                                'insta_url' => null,
                                'team_tag' => strtoupper($newsContext),
                                'likes_count' => rand(15, 85),
                            ]);
                            \Illuminate\Support\Facades\Cache::forget('feed_latest_posts_v1');
                            \Illuminate\Support\Facades\Cache::forget('feed_latest_posts_v2');
                        }
                    }
                }
            } catch (\Throwable $e) {
                // ignore
            }
            return true;
        });

        // 2. Fetch live matches from warm cache without blocking /feed on external scrapers
        $cricbuzzMatches = collect([]);
        try {
            $fetched = $cricket->getCachedMatches();
            $cricbuzzMatches = collect($fetched)->map(function ($item) {
                return [
                    'id' => (string) ($item['id'] ?? 'cric_' . rand(1000, 9999)),
                    'title' => $item['title'] ?? 'Cricket Match',
                    'name' => $item['title'] ?? ($item['name'] ?? 'Cricket Match'),
                    'team1' => $item['team1'] ?? 'Team A',
                    'team2' => $item['team2'] ?? 'Team B',
                    'teams' => [$item['team1'] ?? 'Team A', $item['team2'] ?? 'Team B'],
                    'score1' => $item['score1'] ?? '',
                    'score2' => $item['score2'] ?? '',
                    'status' => $item['status'] ?? 'Live',
                    'series' => $item['series'] ?? 'Live Series',
                ];
            });
        } catch (\Throwable $e) {
            $cricbuzzMatches = collect([]);
        }

        $allPosts = $freshPosts($cricbuzzMatches);

        $data = [
            'totalMatches' => $totalMatches,
            'liveMatches' => $liveMatches,
            'cricbuzzMatches' => $cricbuzzMatches,
            'allPosts' => $allPosts,
            'focusPostId' => $focusPostId,
        ];

        try {
            \Illuminate\Support\Facades\Cache::put($cacheKey, $data, 60);
            \Illuminate\Support\Facades\Cache::put($staleKey, $data, 600);
        } catch (\Throwable $e) {
            // Ignore file-cache directory errors on ephemeral containers
        }

        return view('dashboard', $data);
    }

    /**
     * Upload and permanently attach recorded match live stream video to the match.
     */
    public function uploadRecording(Request $request, CricketMatch $match, \App\Services\ImageKitService $imageKit): JsonResponse
    {
        $this->authorizeMatch($match);

        $request->validate([
            'video' => 'required|file|max:512000',
            'title' => 'nullable|string|max:100',
            'score_snapshot' => 'nullable|string|max:150',
            'duration' => 'nullable|string|max:20',
        ]);

        $file = $request->file('video');
        $ext = $file->getClientOriginalExtension() ?: 'webm';
        $filename = "match_{$match->id}_" . time() . ".{$ext}";

        // Always save local copy in public storage for guaranteed 100% reliable replay
        $path = $file->storeAs('recordings', $filename, 'public');
        $videoUrl = "/storage/" . $path;

        // Try ImageKit Cloud upload if available
        try {
            $cloudUrl = $imageKit->upload($file, '/cricapp/recordings', $filename);
            if ($cloudUrl && !str_contains($cloudUrl, 'error') && !str_contains($cloudUrl, 'ELIMIT')) {
                if (str_contains($cloudUrl, 'imagekit.io') && !str_contains($cloudUrl, 'tr=orig')) {
                    $cloudUrl = str_contains($cloudUrl, '?') ? "{$cloudUrl}&tr=orig" : "{$cloudUrl}?tr=orig";
                }
                $videoUrl = $cloudUrl;
            }
        } catch (\Throwable $e) {
            // Keep local storage URL on any cloud exception
        }

        $state = $match->live_state ?: [];
        $videos = $state['videos'] ?? [];

        $newVideo = [
            'id' => 'vid_' . time() . '_' . substr(md5(uniqid()), 0, 6),
            'url' => $videoUrl,
            'title' => $request->input('title') ?: ('Match Recording #' . (count($videos) + 1)),
            'score_snapshot' => $request->input('score_snapshot') ?: ($match->team1_name . ' vs ' . $match->team2_name),
            'duration' => $request->input('duration') ?: 'Live',
            'file_size' => round($file->getSize() / (1024 * 1024), 1) . ' MB',
            'created_at' => now()->format('d M Y, h:i A'),
        ];

        array_unshift($videos, $newVideo);
        $state['videos'] = $videos;

        $match->update([
            'stream_url' => $videoUrl,
            'live_state' => $state,
        ]);

        return response()->json([
            'status' => 'success',
            'message' => 'Match recording saved permanently! Replay is now available to all users 📹',
            'video' => $newVideo,
            'videos' => $videos,
            'video_url' => $videoUrl,
        ]);
    }

    /**
     * Delete a recorded match video (Match Organizer / Admin Only).
     */
    public function deleteRecording(Request $request, CricketMatch $match, string $videoId): JsonResponse
    {
        $this->authorizeMatch($match);

        $state = $match->live_state ?: [];
        $videos = $state['videos'] ?? [];
        $deleted = null;

        $filtered = [];
        foreach ($videos as $v) {
            if (($v['id'] ?? '') === $videoId) {
                $deleted = $v;
                // Delete local storage file if exists
                if (!empty($v['url']) && str_starts_with($v['url'], '/storage/recordings/')) {
                    $localPath = str_replace('/storage/', '', $v['url']);
                    \Illuminate\Support\Facades\Storage::disk('public')->delete($localPath);
                }
            } else {
                $filtered[] = $v;
            }
        }

        $state['videos'] = $filtered;

        // If the deleted video was the match stream_url, update to next available or null
        $updates = ['live_state' => $state];
        if ($deleted && ($match->stream_url === ($deleted['url'] ?? ''))) {
            $updates['stream_url'] = count($filtered) > 0 ? $filtered[0]['url'] : null;
        }

        $match->update($updates);

        return response()->json([
            'status' => 'success',
            'message' => 'Match video deleted successfully! 🗑️',
            'videos' => $filtered,
            'current_stream_url' => $updates['stream_url'] ?? $match->stream_url,
        ]);
    }
}
