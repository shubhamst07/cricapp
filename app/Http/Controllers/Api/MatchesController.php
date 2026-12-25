<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\CricketMatch;
use App\Models\MatchPlayer;
use App\Models\User;
use App\Services\CricketDataService;
use App\Services\PlayerDataService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class MatchesController extends Controller
{
    public function current(CricketDataService $cricket): JsonResponse
    {
        $matches = $cricket->getCurrentMatches();
        return response()->json($matches);
    }

    public function summary(CricketDataService $cricket, Request $request): JsonResponse
    {
        $force = $request->get('refresh') === 'true';
        $currentUserId = auth()->id();
        $currentUserPhone = auth()->user()->phone ?? null;

        $ver = CricketMatch::localCenterCacheVersion();
        $cacheKey = 'api_matches_summary_v2_' . $ver . '_' . ($currentUserId ?: 'guest');
        $staleKey = $cacheKey . '_stale';
        if ($force) {
            $cricket->clearMatchCache();
            \Illuminate\Support\Facades\Cache::forget($cacheKey);
            \Illuminate\Support\Facades\Cache::forget($staleKey);
        }

        $cached = \Illuminate\Support\Facades\Cache::get($cacheKey);
        if ($cached) {
            return response()->json($cached);
        }

        $stale = \Illuminate\Support\Facades\Cache::get($staleKey);
        if ($stale && !$force) {
            return response()->json($stale);
        }

        $data = \Illuminate\Support\Facades\Cache::remember($cacheKey, 90, function () use ($cricket, $currentUserId, $currentUserPhone, $force, $staleKey) {
            // 1. Fetch all local platform matches
            $localMatches = CricketMatch::getAllFormattedForLiveCenter($currentUserId, $currentUserPhone);

            // 2. Fetch external matches
            $externalMatches = [];
            try {
                $externalMatches = $cricket->getCurrentMatches($force);
            } catch (\Throwable $e) {
                $externalMatches = [];
            }

            // 3. Merge matches
            $matches = array_merge($localMatches, $externalMatches);

            // Ensure any match with active score data is marked correctly as completed or live
            $matches = array_map(function ($m) {
                // Local platform matches are already strictly categorized by the match admin/database
                if (!empty($m['is_local']) || str_starts_with((string)($m['id'] ?? ''), 'local_')) {
                    return $m;
                }

                $statusLower = strtolower(trim($m['status_text'] ?? ''));

                // 1. Abandoned / Cancelled / No Result matches must NEVER be live or upcoming!
                $isAbandoned = str_contains($statusLower, 'abandon') || str_contains($statusLower, 'cancel') || str_contains($statusLower, 'no result') || ($m['status'] ?? '') === 'abandoned';
                if ($isAbandoned) {
                    $m['status'] = 'abandoned';
                    $m['matchEnded'] = true;
                    $m['matchStarted'] = true;
                    return $m;
                }

                // 2. Completed text detection (won by, beat, tied, drawn, etc.)
                $isCompletedText = str_contains($statusLower, 'won by') ||
                    str_contains($statusLower, 'won the match') ||
                    str_contains($statusLower, 'won the series') ||
                    str_contains($statusLower, 'beat ') ||
                    str_contains($statusLower, 'tied') ||
                    str_contains($statusLower, 'drawn') ||
                    str_contains($statusLower, 'conceded') ||
                    str_contains($statusLower, 'match ended');

                // 3. INNINGS BREAK / Ongoing Live Sessions / Chasing / Toss / Weather Delays: ALWAYS LIVE, NEVER COMPLETED!
                $isInningsBreak = str_contains($statusLower, 'innings break') ||
                    str_contains($statusLower, 'inn break') ||
                    str_contains($statusLower, 'break') ||
                    str_contains($statusLower, 'lunch') ||
                    str_contains($statusLower, 'tea') ||
                    str_contains($statusLower, 'dinner') ||
                    str_contains($statusLower, 'strategic timeout') ||
                    str_contains($statusLower, 'drinks');
                $isChasing = str_contains($statusLower, 'need ') || str_contains($statusLower, 'require ') || str_contains($statusLower, 'target ');
                $isToss = (str_contains($statusLower, 'opt to') || str_contains($statusLower, 'elected to') || str_contains($statusLower, 'chose to') || (str_contains($statusLower, 'toss') && !str_contains($statusLower, 'abandon')));
                $isTestOngoing = (str_contains($statusLower, 'stump') || str_contains($statusLower, 'trail') || str_contains($statusLower, 'lead') || preg_match('/day\s*[1-4]/i', $statusLower))
                    && !$isCompletedText;
                $isInProgress = str_contains($statusLower, 'in progress') || str_contains($statusLower, 'rain') || str_contains($statusLower, 'delay') || $isChasing || $isToss || $isTestOngoing || $isInningsBreak;

                // An Innings Break or ongoing live session takes 100% priority over any premature matchEnded flag!
                if ($isInProgress && !$isCompletedText) {
                    $m['status'] = 'live';
                    $m['matchEnded'] = false;
                    $m['matchStarted'] = true;
                    return $m;
                }

                if ($isCompletedText) {
                    $m['status'] = 'completed';
                    $m['matchEnded'] = true;
                    $m['matchStarted'] = true;
                    return $m;
                }

                $isEnded = ($m['matchEnded'] ?? false) || ($m['status'] ?? '') === 'completed';

                if ($isEnded) {
                    $m['status'] = 'completed';
                    $m['matchEnded'] = true;
                    $m['matchStarted'] = true;
                    return $m;
                }

                // Scheduled matches with no scores are definitely upcoming
                if (($m['status'] ?? '') === 'scheduled' && empty($m['score'])) {
                    return $m;
                }

                if (($m['status'] ?? '') === 'scheduled' && !empty($m['score'])) {
                    $m['status'] = 'live';
                    $m['matchStarted'] = true;
                    if (in_array($statusLower, ['', 'scheduled', 'match scheduled', 'upcoming'])) {
                        $m['status_text'] = 'In Progress';
                    }
                }
                return $m;
            }, $matches);

            $sortFn = function ($m) {
                $name = strtolower($m['name'] ?? '');
                $series = strtolower($m['series'] ?? $m['series_name'] ?? '');
                $teams = implode(' ', array_map('strtolower', $m['teams'] ?? []));
                if (str_contains($teams, 'ind') || str_contains($teams, 'india') || str_contains($name, 'india')) {
                    return 0;
                }
                $topTeams = ['australia', 'england', 'new zealand', 'south africa', 'pakistan', 'sri lanka', 'west indies', 'afghanistan', 'bangladesh'];
                foreach ($topTeams as $tt) {
                    if (str_contains($teams, $tt)) {
                        return 1;
                    }
                }
                if (str_contains($series, 'tour of') || str_contains($series, 'icc') || str_contains($series, 'world cup')) {
                    return 2;
                }
                return 3;
            };

            $live = collect($matches)->where('status', 'live')->sortBy($sortFn)->values();
            $liveIds = $live->pluck('id')->filter()->toArray();

            $scheduled = collect($matches)->where('status', 'scheduled')
                ->reject(fn($m) => in_array($m['id'] ?? '', $liveIds))
                ->sortBy($sortFn)
                ->values();

            $completed = collect($matches)->filter(fn($m) => in_array($m['status'] ?? '', ['completed', 'abandoned']))
                ->reject(fn($m) => in_array($m['id'] ?? '', $liveIds))
                ->sortBy($sortFn)
                ->values();

            if ($scheduled->isEmpty()) {
                try {
                    $upcomingFromAll = $cricket->getUpcomingMatches();
                    if (!empty($upcomingFromAll)) {
                        $scheduled = collect($upcomingFromAll)->values();
                    }
                } catch (\Throwable $e) {
                    // ignore
                }
            }

            return [
                'live' => $live,
                'scheduled' => $scheduled,
                'completed' => $completed,
                'all' => $matches,
                'cacheTtl' => $cricket->getCacheTtl(),
            ];
        });

        if (!empty($data)) {
            \Illuminate\Support\Facades\Cache::put($staleKey, $data, 600);
        }

        return response()->json($data);
    }

    public function show(string $matchId, CricketDataService $cricket): JsonResponse
    {
        try {
            if (CricketMatch::isLocalMatchId($matchId)) {
                $localId = (int) str_replace('local_', '', $matchId);
                $localMatch = CricketMatch::with(['scores', 'players', 'team1Players', 'team2Players', 'user'])->find($localId);
                if ($localMatch) {
                    return response()->json($localMatch->formatForLiveCenter(auth()->id(), auth()->user()->phone ?? null));
                }
            }
        } catch (\Throwable $e) {
            // DB offline fallback
        }

        $matches = $cricket->getCurrentMatches();
        $match = $cricket->findMatchById($matches, $matchId);
        $detail = $cricket->getMatchDetails($matchId);

        if (!$match) {
            if (!empty($detail)) {
                return response()->json($detail);
            }
            return response()->json(['error' => 'Match not found'], 404);
        }

        if (!empty($detail)) {
            $match = array_merge($match, array_filter($detail, fn($v) => !is_null($v) && $v !== ''));
        }

        if (in_array($match['status'] ?? '', ['scheduled', 'upcoming', '']) && (!empty($match['score']) || !empty($match['current_batsmen']))) {
            $hasLiveBatters = !empty($match['current_batsmen']) && collect($match['current_batsmen'])->contains(fn($b) => !empty($b['name']) && $b['name'] !== 'score not found');
            if (!empty($match['score']) || $hasLiveBatters) {
                $match['status'] = 'live';
                $match['matchStarted'] = true;
                if (in_array(strtolower(trim($match['status_text'] ?? '')), ['', 'scheduled', 'match scheduled', 'upcoming'])) {
                    $match['status_text'] = 'In Progress';
                }
            }
        }

        return response()->json($match);
    }

    public function scorecard(string $matchId, CricketDataService $cricket): JsonResponse
    {
        try {
            if (CricketMatch::isLocalMatchId($matchId)) {
                $localId = (int) str_replace('local_', '', $matchId);
                $localMatch = CricketMatch::with(['scores', 'players', 'team1Players', 'team2Players'])->find($localId);
                if ($localMatch) {
                    $liveState = $localMatch->live_state ?: [];
                    $activeStrikerId = $liveState['striker_id'] ?? null;
                    $activeNonStrikerId = $liveState['non_striker_id'] ?? null;
                    $activeBowlerId = $liveState['bowler_id'] ?? null;

                    $batting = [];
                    $bowling = [];
                    foreach ($localMatch->players as $p) {
                        $isCurrentActiveBatter = ($activeStrikerId && $p->id == $activeStrikerId) || ($activeNonStrikerId && $p->id == $activeNonStrikerId);
                        if ($p->runs_scored > 0 || $p->balls_faced > 0 || $isCurrentActiveBatter || in_array($p->dismissal, ['bowled', 'caught', 'lbw', 'run out', 'stumped', 'not out'])) {
                            $sr = $p->balls_faced > 0 ? round(($p->runs_scored / $p->balls_faced) * 100, 1) : 0;
                            $dismissalText = $p->dismissal ?: ($isCurrentActiveBatter ? 'not out*' : 'not out');
                            $batting[] = [
                                'name' => $p->player_name . ($p->id == $activeStrikerId ? ' *' : ''),
                                'player_name' => $p->player_name,
                                'runs' => (int) $p->runs_scored,
                                'balls' => (int) $p->balls_faced,
                                'fours' => (int) $p->fours,
                                'sixes' => (int) $p->sixes,
                                'strikeRate' => $sr,
                                'sr' => $sr,
                                'dismissal' => $dismissalText,
                                'out' => $dismissalText,
                                'is_striker' => ($p->id == $activeStrikerId),
                                'team' => $p->team_number == 1 ? $localMatch->team1_name : $localMatch->team2_name,
                            ];
                        }
                        $isCurrentBowler = ($activeBowlerId && $p->id == $activeBowlerId);
                        if (($p->overs_bowled && $p->overs_bowled !== '0.0' && $p->overs_bowled !== '0') || $isCurrentBowler) {
                            $ovParts = explode('.', (string)($p->overs_bowled ?: '0.0'));
                            $balls = ((int)($ovParts[0] ?? 0) * 6) + ((int)($ovParts[1] ?? 0));
                            $econ = $balls > 0 ? round(($p->runs_conceded / ($balls / 6)), 2) : 0;
                            $bowling[] = [
                                'name' => $p->player_name . ($isCurrentBowler ? ' *' : ''),
                                'player_name' => $p->player_name,
                                'overs' => (string) ($p->overs_bowled ?: '0.0'),
                                'maidens' => (int) $p->maidens,
                                'runs' => (int) $p->runs_conceded,
                                'wickets' => (int) $p->wickets_taken,
                                'economy' => $econ,
                                'econ' => $econ,
                                'team' => $p->team_number == 1 ? $localMatch->team1_name : $localMatch->team2_name,
                            ];
                        }
                    }

                    // Format innings objects matching Cricbuzz format
                    $inningsList = [];
                    foreach ($localMatch->scores as $sc) {
                        $teamName = $sc->batting_team;
                        $teamBatters = array_values(array_filter($batting, fn($b) => $b['team'] === $teamName));
                        $teamBowlers = array_values(array_filter($bowling, fn($bw) => $bw['team'] !== $teamName));
                        $inningsList[] = [
                            'team' => $teamName,
                            'short_name' => $teamName,
                            'score' => "{$sc->runs}/{$sc->wickets}",
                            'overs' => (string)$sc->overs,
                            'runs' => (int)$sc->runs,
                            'wickets' => (int)$sc->wickets,
                            'batsmen' => $teamBatters,
                            'bowlers' => $teamBowlers,
                        ];
                    }

                    return response()->json([
                        'status' => 'success',
                        'data' => [
                            'batting' => $batting,
                            'bowling' => $bowling,
                            'innings' => $inningsList,
                        ]
                    ]);
                }
            }
        } catch (\Throwable $e) {
            // DB offline fallback
        }

        $scorecard = $cricket->getMatchScorecard($matchId);
        return response()->json($scorecard);
    }

    public function commentary(string $matchId, Request $request, CricketDataService $cricket): JsonResponse
    {
        try {
            if (CricketMatch::isLocalMatchId($matchId)) {
                $localId = (int) str_replace('local_', '', $matchId);
                $localMatch = CricketMatch::with(['scores', 'players'])->find($localId);
                if ($localMatch) {
                    return response()->json([
                        'status' => 'success',
                        'matchId' => $matchId,
                        'isLocal' => true,
                        'miniscore' => null,
                        'data' => []
                    ]);
                }
            }
        } catch (\Throwable $e) {
            // DB offline fallback
        }

        $commentary = $cricket->getMatchCommentary($matchId);
        if (!$request->boolean('history')) {
            $commentary['data'] = array_slice($commentary['data'] ?? [], 0, 30);
        }
        return response()->json($commentary);
    }

    public function player(string $playerId, Request $request, PlayerDataService $playerService): JsonResponse
    {
        $name = (string) $request->get('name', '');
        $data = $playerService->getProfile($playerId, $name);
        return response()->json($data);
    }

    public function validateKey(CricketDataService $cricket): JsonResponse
    {
        $valid = $cricket->validateApiKey();
        return response()->json(['valid' => $valid]);
    }

    public function stats(Request $request, CricketDataService $cricket): JsonResponse
    {
        $secret = (string) config('services.cricket.stats_secret', '');
        $provided = (string) ($request->header('X-Stats-Key') ?: $request->query('key', ''));

        if ($secret === '' || $provided === '' || !hash_equals($secret, $provided)) {
            return response()->json(['error' => 'Forbidden'], 403);
        }

        $date = $request->query('date');
        return response()->json($cricket->getApiStats(is_string($date) ? $date : null));
    }

    /**
     * Look up players by Name, Keyword, or WhatsApp / Phone (International stars + CricHeroes).
     */
    public function lookupPlayer(Request $request, PlayerDataService $playerService): JsonResponse
    {
        $query = trim((string) ($request->get('query') ?: $request->get('q') ?: $request->get('phone') ?: ''));
        if (empty($query)) {
            return response()->json([
                'status' => 'error',
                'message' => 'Please enter a player name or search term.',
                'players' => [],
            ], 400);
        }

        // 1. Search player directory (international superstars + local users + grassroots)
        $players = $playerService->search($query);

        // 2. Backward compatibility for CricHeroes WhatsApp lookup
        $cleanPhone = preg_replace('/[^0-9]/', '', $query);
        $user = null;
        if (!empty($cleanPhone) && strlen($cleanPhone) >= 4) {
            $user = User::whereRaw("REPLACE(REPLACE(REPLACE(phone, ' ', ''), '-', ''), '+', '') LIKE ?", ["%{$cleanPhone}%"])->first();
        }

        if ($user) {
            $userPlayer = [
                'id' => (string) $user->id,
                'user_id' => $user->id,
                'name' => $user->name,
                'handle' => $user->handle,
                'phone' => $user->phone ?? $query,
                'avatar' => $user->avatar_url,
                'country' => 'Local Club',
                'role' => $user->player_role ?? 'All-Rounder',
                'batting_style' => $user->batting_style ?? 'Right Handed Bat',
                'bowling_style' => $user->bowling_style ?? 'Right Arm Medium',
                'highlights' => "Registered Club Star • {$user->matches_played} matches",
                'stats' => [
                    'matches' => (int) $user->matches_played,
                    'runs' => (int) $user->total_runs,
                    'highest_score' => (string) $user->highest_score,
                    'batting_avg' => (float) $user->batting_avg,
                    'strike_rate' => (float) $user->strike_rate,
                    'fifties' => (int) $user->fifties,
                    'hundreds' => (int) $user->hundreds,
                    'wickets' => (int) $user->wickets_taken,
                    'best_bowling' => (string) $user->best_bowling,
                    'economy' => (float) $user->economy_rate,
                ]
            ];

            return response()->json([
                'status' => 'success',
                'found' => true,
                'source' => 'user_profile',
                'player' => $userPlayer,
                'players' => array_merge([$userPlayer], $players),
            ]);
        }

        if (!empty($players)) {
            return response()->json([
                'status' => 'success',
                'found' => true,
                'source' => 'player_directory',
                'player' => $players[0],
                'players' => $players,
            ]);
        }

        // Check if player was added in past matches (MatchPlayer history)
        $pastPlayerQuery = MatchPlayer::query();
        if (!empty($cleanPhone) && strlen($cleanPhone) >= 4) {
            $pastPlayerQuery->where(function ($sub) use ($cleanPhone) {
                $sub->where('player_phone', 'LIKE', "%{$cleanPhone}%")
                    ->orWhereRaw("REPLACE(REPLACE(REPLACE(player_phone, ' ', ''), '-', ''), '+', '') LIKE ?", ["%{$cleanPhone}%"]);
            });
        } else {
            $pastPlayerQuery->where('player_name', 'LIKE', "%{$query}%");
        }
        $pastPlayer = $pastPlayerQuery->latest()->first();

        if ($pastPlayer) {
            $phoneFilter = $pastPlayer->player_phone ?: $query;
            $matchesPlayedCount = MatchPlayer::where('player_name', $pastPlayer->player_name)
                ->when($pastPlayer->player_phone, fn($q) => $q->orWhere('player_phone', $pastPlayer->player_phone))
                ->count();
            $runsScored = (int) MatchPlayer::where('player_name', $pastPlayer->player_name)
                ->when($pastPlayer->player_phone, fn($q) => $q->orWhere('player_phone', $pastPlayer->player_phone))
                ->sum('runs_scored');
            $wickets = (int) MatchPlayer::where('player_name', $pastPlayer->player_name)
                ->when($pastPlayer->player_phone, fn($q) => $q->orWhere('player_phone', $pastPlayer->player_phone))
                ->sum('wickets_taken');
            $highest = (int) MatchPlayer::where('player_name', $pastPlayer->player_name)
                ->when($pastPlayer->player_phone, fn($q) => $q->orWhere('player_phone', $pastPlayer->player_phone))
                ->max('runs_scored');

            $pastData = [
                'id' => 'mp_' . md5($pastPlayer->player_name),
                'user_id' => $pastPlayer->user_id,
                'name' => $pastPlayer->player_name,
                'handle' => '@' . Str::slug($pastPlayer->player_name),
                'phone' => $pastPlayer->player_phone ?? $query,
                'avatar' => 'https://ui-avatars.com/api/?name=' . urlencode($pastPlayer->player_name) . '&background=0D8ABC&color=fff',
                'country' => 'Grassroots Cricket',
                'role' => $pastPlayer->player_role ?? 'All-Rounder',
                'batting_style' => 'Right Handed Bat',
                'bowling_style' => 'Right Arm Medium',
                'highlights' => 'Grassroots League Player',
                'stats' => [
                    'matches' => $matchesPlayedCount,
                    'runs' => $runsScored,
                    'highest_score' => (string) $highest,
                    'batting_avg' => $matchesPlayedCount > 0 ? round($runsScored / $matchesPlayedCount, 1) : 0,
                    'strike_rate' => 125.0,
                    'fifties' => 0,
                    'hundreds' => 0,
                    'wickets' => $wickets,
                    'best_bowling' => 'N/A',
                    'economy' => 7.2,
                ]
            ];

            return response()->json([
                'status' => 'success',
                'found' => true,
                'source' => 'past_matches',
                'player' => $pastData,
                'players' => [$pastData],
            ]);
        }

        return response()->json([
            'status' => 'success',
            'found' => false,
            'message' => 'No cricketers or users found matching this search.',
            'players' => [],
            'suggested_phone' => $query,
        ]);
    }

    /**
     * Get squad players for a match.
     */
    public function getMatchPlayers(string|int|CricketMatch $match): JsonResponse
    {
        if (!$match instanceof CricketMatch) {
            $match = CricketMatch::findOrFail($match);
        }
        $players = $match->players()->with('user')->get();
        return response()->json([
            'status' => 'success',
            'team1' => $players->where('team_number', 1)->values(),
            'team2' => $players->where('team_number', 2)->values(),
        ]);
    }

    /**
     * Add a player to a match squad.
     */
    public function addMatchPlayer(Request $request, string|int|CricketMatch $match): JsonResponse
    {
        if (!$match instanceof CricketMatch) {
            $match = CricketMatch::findOrFail($match);
        }

        $authUser = $request->user() ?: \Illuminate\Support\Facades\Auth::user();
        if (!$authUser || (int) $authUser->id !== (int) $match->user_id) {
            return response()->json(['status' => 'error', 'message' => 'Unauthorized: Only match organizer can add players.'], 403);
        }

        $validated = $request->validate([
            'team_number' => 'required|in:1,2',
            'player_name' => 'required|string|max:100',
            'player_phone' => 'nullable|string|max:30',
            'player_role' => 'nullable|string|max:50',
            'is_captain' => 'nullable|boolean',
            'is_wicketkeeper' => 'nullable|boolean',
            'user_id' => 'nullable|exists:users,id',
        ]);

        $teamName = $validated['team_number'] == 1 ? $match->team1_name : $match->team2_name;

        $userId = $validated['user_id'] ?? null;
        if (!$userId && !empty($validated['player_phone'])) {
            $clean = preg_replace('/[^0-9]/', '', $validated['player_phone']);
            $existing = User::whereRaw("REPLACE(REPLACE(REPLACE(phone, ' ', ''), '-', ''), '+', '') LIKE ?", ["%{$clean}%"])->first();
            if ($existing) {
                $userId = $existing->id;
            }
        }

        $player = MatchPlayer::create([
            'match_id' => $match->id,
            'user_id' => $userId,
            'team_number' => $validated['team_number'],
            'team_name' => $teamName,
            'player_name' => $validated['player_name'],
            'player_phone' => $validated['player_phone'] ?? null,
            'player_role' => $validated['player_role'] ?? 'All-Rounder',
            'is_captain' => $validated['is_captain'] ?? false,
            'is_wicketkeeper' => $validated['is_wicketkeeper'] ?? false,
        ]);

        return response()->json([
            'status' => 'success',
            'message' => "{$player->player_name} added to {$teamName}!",
            'player' => $player->load('user'),
        ]);
    }

    /**
     * Remove a player from match squad.
     */
    public function removeMatchPlayer(Request $request, string|int|MatchPlayer $player): JsonResponse
    {
        if (!$player instanceof MatchPlayer) {
            $player = MatchPlayer::findOrFail($player);
        }

        $authUser = $request->user() ?: \Illuminate\Support\Facades\Auth::user();
        $match = $player->match;
        if (!$authUser || !$match || (int) $authUser->id !== (int) $match->user_id) {
            return response()->json(['status' => 'error', 'message' => 'Unauthorized: Only match organizer can remove players.'], 403);
        }
        $player->delete();
        return response()->json([
            'status' => 'success',
            'message' => 'Player removed from squad.',
        ]);
    }

    /**
     * Web Cron Endpoint: Triggered by cron services (e.g. cron-job.org / UptimeRobot / Laravel Scheduler)
     * Keeps Render alive and continuously persists live scorecards, commentary, and ball-by-ball overs into the database.
     */
    public function syncLiveMatches(CricketDataService $cricket, Request $request): JsonResponse
    {
        $cronSecret = config('services.cron.secret') ?? env('CRON_SECRET');
        if (!empty($cronSecret)) {
            $token = $request->header('X-Cron-Secret') ?? $request->query('token');
            if ($token !== $cronSecret) {
                return response()->json(['status' => 'error', 'message' => 'Unauthorized cron token.'], 401);
            }
        }

        $command = new \App\Console\Commands\SyncLiveCommentaryCommand();
        $syncedCount = $command->syncActiveMatches($cricket, 25);

        return response()->json([
            'status' => 'success',
            'timestamp' => now()->toIso8601String(),
            'synced_matches_count' => $syncedCount,
            'message' => "Successfully synced {$syncedCount} live matches to persistent storage.",
        ]);
    }
}
