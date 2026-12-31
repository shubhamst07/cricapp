<?php

namespace App\Http\Controllers;

use App\Models\CricketMatch;
use App\Services\CricketDataService;
use Illuminate\Http\Request;

class LiveScoreController extends Controller
{
    public function index(CricketDataService $cricket, Request $request)
    {
        $section = $request->get('section', 'international');
        if (!in_array($section, ['international', 'local'])) {
            $section = 'international';
        }

        try {
            $forceRefresh = $request->get('refresh') === 'true';
            if ($forceRefresh) {
                $cricket->clearMatchCache();
            }

            $currentUserId = auth()->id();
            $currentUserPhone = auth()->user()->phone ?? null;

            $ver = CricketMatch::localCenterCacheVersion();
            $indexCacheKey = 'live_index_matches_v2_' . $ver . '_' . ($currentUserId ?: 'guest');
            $staleCacheKey = $indexCacheKey . '_stale';
            $refreshLockKey = $indexCacheKey . '_refresh_lock';
            if ($forceRefresh) {
                \Illuminate\Support\Facades\Cache::forget($indexCacheKey);
                \Illuminate\Support\Facades\Cache::forget($staleCacheKey);
                \Illuminate\Support\Facades\Cache::forget($refreshLockKey);
            }

            $bundle = \Illuminate\Support\Facades\Cache::get($indexCacheKey);
            $needsFetch = false;

            if (!$bundle) {
                $staleBundle = \Illuminate\Support\Facades\Cache::get($staleCacheKey);
                if ($staleBundle && !$forceRefresh) {
                    // Instant TTFB using warm stale cache; refresh asynchronously after response is sent
                    $bundle = $staleBundle;
                    if (\Illuminate\Support\Facades\Cache::add($refreshLockKey, 1, 30)) {
                        app()->terminating(function () use ($cricket, $currentUserId, $currentUserPhone, $indexCacheKey, $staleCacheKey, $refreshLockKey) {
                            try {
                                $fresh = $this->buildLiveIndexBundle($cricket, $currentUserId, $currentUserPhone, false);
                                \Illuminate\Support\Facades\Cache::put($indexCacheKey, $fresh, 90);
                                \Illuminate\Support\Facades\Cache::put($staleCacheKey, $fresh, 3600);
                            } catch (\Throwable $e) {
                                // Keep serving stale cache on transient API failure
                            } finally {
                                \Illuminate\Support\Facades\Cache::forget($refreshLockKey);
                            }
                        });
                    }
                } elseif ($forceRefresh) {
                    $bundle = $this->buildLiveIndexBundle($cricket, $currentUserId, $currentUserPhone, true);
                    \Illuminate\Support\Facades\Cache::put($indexCacheKey, $bundle, 90);
                    \Illuminate\Support\Facades\Cache::put($staleCacheKey, $bundle, 3600);
                } else {
                    // Cold cache: never block initial HTML response on slow external API calls.
                    // Client fetches /api/matches/summary immediately; warm cache after response.
                    $needsFetch = true;
                    $bundle = ['live' => [], 'scheduled' => [], 'completed' => [], 'matches' => []];
                    if (\Illuminate\Support\Facades\Cache::add($refreshLockKey, 1, 30)) {
                        app()->terminating(function () use ($cricket, $currentUserId, $currentUserPhone, $indexCacheKey, $staleCacheKey, $refreshLockKey) {
                            try {
                                $fresh = $this->buildLiveIndexBundle($cricket, $currentUserId, $currentUserPhone, false);
                                \Illuminate\Support\Facades\Cache::put($indexCacheKey, $fresh, 90);
                                \Illuminate\Support\Facades\Cache::put($staleCacheKey, $fresh, 3600);
                            } catch (\Throwable $e) {
                                // Ignore background warm failure
                            } finally {
                                \Illuminate\Support\Facades\Cache::forget($refreshLockKey);
                            }
                        });
                    }
                }
            }

            $live = $this->attachMatchPreviewUrls(collect($bundle['live'] ?? []));
            $scheduled = $this->attachMatchPreviewUrls(collect($bundle['scheduled'] ?? []));
            $completed = $this->attachMatchPreviewUrls(collect($bundle['completed'] ?? []));
            $matches = is_array($bundle['matches'] ?? null) ? $bundle['matches'] : (isset($bundle['all']) && is_array($bundle['all']) ? $bundle['all'] : []);

            $cacheTtl = $cricket->getCacheTtl();

            $tab = $request->get('tab');
            if (!in_array($tab, ['live', 'upcoming', 'recent', 'archives'])) {
                $tab = 'live';
            }

            // Top published articles for homepage editorial showcase (prefer original + backfill up to 7)
            $articles = collect([]);
            $totalArticlesCount = 0;
            try {
                $articles = \Illuminate\Support\Facades\Cache::remember('home_top_articles_v2', 600, function () {
                    $primary = \App\Models\Article::published()
                        ->where(function ($q) {
                            $q->whereNull('author_name')->orWhere('author_name', '!=', 'CricApp Desk');
                        })
                        ->select(['id', 'title', 'slug', 'category', 'excerpt', 'featured_image', 'author_name', 'reading_time', 'published_at', 'is_featured'])
                        ->orderByDesc('is_featured')
                        ->latest('published_at')
                        ->take(7)
                        ->get();

                    if ($primary->count() < 7) {
                        $existingIds = $primary->pluck('id')->all();
                        $extra = \App\Models\Article::published()
                            ->when(!empty($existingIds), fn ($q) => $q->whereNotIn('id', $existingIds))
                            ->select(['id', 'title', 'slug', 'category', 'excerpt', 'featured_image', 'author_name', 'reading_time', 'published_at', 'is_featured'])
                            ->latest('published_at')
                            ->take(7 - $primary->count())
                            ->get();
                        $primary = $primary->concat($extra);
                    }

                    return $primary;
                });
                $totalArticlesCount = (int) \Illuminate\Support\Facades\Cache::remember('home_articles_count_v1', 600, fn () => \App\Models\Article::published()->count());
            } catch (\Throwable $e) {}

            // Showcase local matches & active multi-camera live broadcasts (public viewer-safe metadata only)
            $showcaseMatches = collect([]);
            $liveBroadcastCount = 0;
            $showcaseTournaments = collect([]);
            try {
                $recentLocal = \Illuminate\Support\Facades\Cache::remember('home_showcase_local_matches_v1_' . $ver, 120, function () {
                    return CricketMatch::select(['id', 'team1_name', 'team2_name', 'team1_score', 'team1_wickets', 'team1_overs', 'team2_score', 'team2_wickets', 'team2_overs', 'venue', 'tournament_name', 'status', 'match_date', 'embed_stream_url', 'live_state', 'overs'])
                        ->latest('id')
                        ->take(24)
                        ->get()
                        ->sortBy(fn ($m) => match ($m->status) {
                            'live' => 0,
                            'scheduled' => 1,
                            default => 2,
                        })
                        ->take(6)
                        ->values();
                });

                $showcaseMatches = $recentLocal->map(function ($m) use (&$liveBroadcastCount) {
                    $room = \Illuminate\Support\Facades\Cache::get('broadcast_room_v2_match-' . $m->id);
                    $hasRoomCam = is_array($room) && collect($room['cameras'] ?? [])->contains(fn ($c) => !empty($c['isBroadcasting']));
                    $hasStream = $hasRoomCam
                        || !empty($m->embed_stream_url)
                        || !empty(($m->live_state ?? [])['is_camera_live']);
                    if ($hasStream || $m->status === 'live') {
                        $liveBroadcastCount++;
                    }
                    $m->setAttribute('is_live_broadcast', $hasStream);
                    $m->setAttribute('public_watch_url', route('broadcast.live', ['roomId' => 'match-' . $m->id]));
                    $m->setAttribute('scorecard_url', route('matches.show', $m));
                    return $m;
                });

                $showcaseTournaments = \Illuminate\Support\Facades\Cache::remember('home_showcase_tournaments_v1', 180, function () {
                    return \App\Models\Tournament::withCount('fixtures')->latest()->take(2)->get();
                });
            } catch (\Throwable $e) {}

            $isHomeEditorial = $request->routeIs('home') && !$request->has('section') && !$request->has('tab');

            return view('live.index', compact(
                'live', 'scheduled', 'completed', 'matches', 'cacheTtl', 'tab', 'section',
                'articles', 'totalArticlesCount', 'showcaseMatches', 'liveBroadcastCount', 'showcaseTournaments', 'isHomeEditorial', 'needsFetch'
            ));
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::error('LiveScoreController@index error: ' . $e->getMessage() . "\n" . $e->getTraceAsString());
            return view('live.index', [
                'live' => collect([]),
                'scheduled' => collect([]),
                'completed' => collect([]),
                'matches' => [],
                'cacheTtl' => ['current_matches' => 30],
                'tab' => 'live',
                'section' => $section,
                'articles' => collect([]),
                'totalArticlesCount' => 0,
                'showcaseMatches' => collect([]),
                'liveBroadcastCount' => 0,
                'showcaseTournaments' => collect([]),
                'isHomeEditorial' => $request->routeIs('home'),
                'needsFetch' => true,
            ]);
        }
    }

    protected function buildLiveIndexBundle(CricketDataService $cricket, ?int $currentUserId, ?string $currentUserPhone, bool $forceRefresh): array
    {
        // 1. Fetch all local platform matches (with network matches sorted top)
        $localMatches = CricketMatch::getAllFormattedForLiveCenter($currentUserId, $currentUserPhone);

        // 2. Fetch external cric matches (with graceful fallback)
        $externalMatches = [];
        try {
            $externalMatches = $cricket->getCurrentMatches($forceRefresh);
        } catch (\Throwable $e) {
            $externalMatches = [];
        }

        // 3. Merge: Local community & network matches lead the list, followed by external matches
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

            // 1.5 Upcoming / Starts at indicators: ALWAYS SCHEDULED, NEVER LIVE OR COMPLETED!
            $isStartsAt = str_contains($statusLower, 'match starts at') || str_contains($statusLower, 'starts at') || str_contains($statusLower, 'upcoming') || $statusLower === 'preview';
            if ($isStartsAt && empty($m['score'])) {
                $m['status'] = 'scheduled';
                $m['matchStarted'] = false;
                $m['matchEnded'] = false;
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

            // An Innings Break or ongoing live session takes 100% priority over any premature matchEnded flag,
            // unless the upstream match timestamp is already days/weeks stale (e.g. ghost CricAPI rain match).
            if ($isInProgress && !$isCompletedText) {
                if (CricketDataService::isStaleExternalMatch($m)) {
                    $m['status'] = (str_contains($statusLower, 'rain') || str_contains($statusLower, 'delay')) ? 'abandoned' : 'completed';
                    $m['matchEnded'] = true;
                    $m['matchStarted'] = true;
                    return $m;
                }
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

        $live = collect(CricketDataService::sortMatchesByPriority(collect($matches)->where('status', 'live')->values()->all()));
        $scheduled = collect(CricketDataService::sortMatchesByPriority(collect($matches)->where('status', 'scheduled')->values()->all()));
        $completed = collect(CricketDataService::sortMatchesByPriority(collect($matches)->filter(fn($m) => in_array($m['status'] ?? '', ['completed', 'abandoned']))->values()->all()));

        // If no scheduled matches found in currentMatches, try cached upcoming matches once per 30 min
        if ($scheduled->isEmpty()) {
            try {
                $upcomingFromAll = \Illuminate\Support\Facades\Cache::remember('upcoming_matches_fallback', 1800, function () use ($cricket) {
                    return $cricket->getUpcomingMatches();
                });
                if (!empty($upcomingFromAll)) {
                    $scheduled = collect($upcomingFromAll)->values();
                }
            } catch (\Throwable $e) {
                // ignore
            }
        }

        return compact('live', 'scheduled', 'completed', 'matches');
    }

    public function show(string $matchId, CricketDataService $cricket, Request $request)
    {
        // Redirect local platform matches directly to matches.show
        if (CricketMatch::isLocalMatchId($matchId)) {
            $localId = str_replace('local_', '', $matchId);
            return redirect()->route('matches.show', $localId);
        }

        $forceRefresh = $request->get('refresh') === 'true';

        if ($forceRefresh) {
            $cricket->clearMatchCache($matchId);
        }

        // Fast cached match lookup (never blocks for 10s on Cricbuzz round trips)
        $match = null;
        if (!$forceRefresh) {
            $cachedList = $cricket->getCachedMatches();
            if (!empty($cachedList)) {
                $match = $cricket->findMatchById($cachedList, $matchId);
            }
        }

        if (!$match) {
            $match = $cricket->findMatchById($cricket->getCurrentMatches($forceRefresh), $matchId);
        }

        // Fallback: If match was not found in current matches list, fetch details
        if (!$match) {
            $details = $cricket->getMatchDetails($matchId);
            $match = $details;
            if (empty($match)) {
                return redirect()->route('live-scores.index', [], 301);
            }
        }

        if (empty($match['id'])) {
            $match['id'] = $matchId;
        }
        if (isset($match['series']) && is_array($match['series'])) {
            $match['series'] = (string) ($match['series']['name'] ?? $match['series']['title'] ?? '');
        }

        // Fast RAM/disk cache lookup for scorecard and commentary - progressive asynchronous loading
        $scorecard = $cricket->getCachedScorecard($matchId);
        $hasPlayers = !empty($scorecard['data']['batting']) || !empty($scorecard['data']['innings'][0]['batting']);
        if (empty($scorecard) || empty($scorecard['data']['innings']) || !$hasPlayers) {
            try {
                $scorecard = $cricket->getMatchScorecard($matchId);
            } catch (\Throwable $e) {
                $scorecard = ['status' => 'success', 'data' => []];
            }
        }
        if (empty($scorecard)) {
            $scorecard = ['status' => 'success', 'data' => []];
        }

        $commentary = $cricket->getCachedCommentary($matchId);
        if (empty($commentary) || empty($commentary['data'])) {
            try {
                $commentary = $cricket->getMatchCommentary($matchId);
            } catch (\Throwable $e) {
                $commentary = ['status' => 'success', 'data' => []];
            }
        }
        $commentary = $cricket->sanitizePublicCommentary(is_array($commentary) ? $commentary : []);
        $inlineCommentary = $commentary;
        $inlineCommentary['data'] = array_slice(array_values(array_filter(
            $commentary['data'] ?? [],
            fn ($item) => ($item['type'] ?? '') === 'ball'
        )), 0, 30);
        $serverCommentary = array_values(array_filter(
            $commentary['data'] ?? [],
            fn ($item) => ($item['type'] ?? '') === 'ball'
        ));
        $serverCommentary = array_slice($serverCommentary, 0, 15);

        if (empty($match['player_of_the_match']) && !empty($scorecard['data']['player_of_the_match'])) {
            $match['player_of_the_match'] = $scorecard['data']['player_of_the_match'];
        }

        // Auto-correct status if scorecard has live innings or batting data
        $scInnings = $scorecard['data']['innings'] ?? [];
        $scBatting = $scorecard['data']['batting'] ?? [];
        $hasActiveScorecard = !empty($scInnings) || !empty($scBatting);

        if ($hasActiveScorecard && in_array($match['status'] ?? '', ['scheduled', 'upcoming', ''])) {
            $match['status'] = 'live';
            $match['matchStarted'] = true;
            if (in_array(strtolower(trim($match['status_text'] ?? '')), ['', 'scheduled', 'match scheduled', 'upcoming'])) {
                $firstInn = $scInnings[0] ?? null;
                $match['status_text'] = $firstInn && !empty($firstInn['team']) ? "{$firstInn['team']} batting ({$firstInn['score']})" : 'Match in progress';
            }
        }

        return view('live.show', compact('match', 'scorecard', 'inlineCommentary', 'serverCommentary', 'forceRefresh'));
    }

    public function pointsTable(Request $request, CricketDataService $cricket)
    {
        $seriesId = $request->query('series_id');
        $seriesName = $request->query('series_name');
        $data = $cricket->getPointsTable($seriesId, $seriesName);
        return response()->json($data);
    }

    public function seriesSchedule(Request $request, CricketDataService $cricket)
    {
        $seriesId = $request->query('series_id');
        $seriesName = $request->query('series_name');
        $data = $cricket->getSeriesSchedule($seriesId, $seriesName);
        return response()->json($data);
    }

    /**
     * Attach matching preview article URLs to match cards using a single 5-minute cached query.
     */
    protected function attachMatchPreviewUrls(\Illuminate\Support\Collection $items): \Illuminate\Support\Collection
    {
        if ($items->isEmpty()) {
            return $items;
        }

        $articles = [];
        try {
            $articles = \Illuminate\Support\Facades\Cache::remember('match_preview_articles_map_v1', 300, function () {
                return \App\Models\Article::published()
                    ->select(['slug', 'title'])
                    ->latest('published_at')
                    ->take(25)
                    ->get()
                    ->map(fn ($a) => [
                        'slug' => (string) $a->slug,
                        'haystack' => strtolower($a->title . ' ' . str_replace('-', ' ', (string) $a->slug)),
                    ])
                    ->all();
            });
        } catch (\Throwable $e) {
            return $items;
        }

        if (empty($articles)) {
            return $items;
        }

        return $items->map(function ($item) use ($articles) {
            $m = is_array($item) ? $item : (array) $item;
            $name = trim((string) ($m['name'] ?? ''));
            $teams = preg_split('/\s+vs\.?\s+/i', $name) ?: [];
            $t1 = strtolower(trim((string) ($teams[0] ?? ($m['t1'] ?? ''))));
            $t2 = strtolower(trim((string) ($teams[1] ?? ($m['t2'] ?? ''))));

            if ($t1 !== '' && $t2 !== '') {
                $t1Clean = preg_replace('/\b(women|men|u19|a|xi)\b/i', '', $t1);
                $t2Clean = preg_replace('/\b(women|men|u19|a|xi)\b/i', '', $t2);
                $k1 = trim(preg_replace('/\s+/', ' ', $t1Clean ?: $t1));
                $k2 = trim(preg_replace('/\s+/', ' ', $t2Clean ?: $t2));

                foreach ($articles as $art) {
                    $hay = $art['haystack'];
                    if (
                        ($t1 !== '' && str_contains($hay, $t1) && str_contains($hay, $t2)) ||
                        ($k1 !== '' && $k2 !== '' && strlen($k1) >= 3 && strlen($k2) >= 3 && str_contains($hay, $k1) && str_contains($hay, $k2))
                    ) {
                        $m['preview_url'] = '/articles/' . $art['slug'];
                        break;
                    }
                }
            }

            return is_array($item) ? $m : (object) $m;
        });
    }
}
