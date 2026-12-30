<?php

namespace App\Console\Commands;

use App\Models\CricketMatch;
use App\Services\CricketDataService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

class SyncLiveCommentaryCommand extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'cricket:sync-live {--daemon : Run continuously as a background daemon} {--interval=30 : Polling interval in seconds}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Polls active live cricket matches and persists scorecards, commentary, and ball-by-ball overs into the database.';

    /**
     * Execute the console command.
     */
    public function handle(CricketDataService $cricket): int
    {
        $isDaemon = $this->option('daemon');
        $interval = max(10, (int) $this->option('interval'));

        $this->info("Starting Cricket Live Sync" . ($isDaemon ? " (Daemon mode every {$interval}s)..." : "..."));

        // Setup graceful shutdown for daemon mode
        $keepRunning = true;
        if ($isDaemon && extension_loaded('pcntl')) {
            pcntl_async_signals(true);
            pcntl_signal(SIGTERM, function () use (&$keepRunning) {
                $this->warn("\nTermination signal received. Exiting gracefully...");
                $keepRunning = false;
            });
            pcntl_signal(SIGINT, function () use (&$keepRunning) {
                $this->warn("\nInterrupt signal received. Exiting gracefully...");
                $keepRunning = false;
            });
        }

        do {
            $startTime = microtime(true);
            $syncedCount = $this->syncActiveMatches($cricket);
            $duration = round(microtime(true) - $startTime, 2);

            $this->line(sprintf("[%s] Sync cycle finished in %ss. Active matches synced: %d", now()->toDateTimeString(), $duration, $syncedCount));

            if (!$isDaemon) {
                break;
            }

            // Sleep interval with short ticks to respond quickly to signals
            for ($s = 0; $s < $interval && $keepRunning; $s++) {
                sleep(1);
            }
        } while ($keepRunning);

        $this->info("Cricket Live Sync stopped.");
        return 0;
    }

    /**
     * Synchronize all currently live matches (international and local).
     *
     * @param CricketDataService $cricket
     * @param int $timeLimit Max seconds to run (0 for unlimited)
     */
    public function syncActiveMatches(CricketDataService $cricket, int $timeLimit = 0): int
    {
        $synced = 0;
        $liveMatchIds = [];
        $completedBackfillIds = [];
        $startTime = microtime(true);

        try {
            // 1. Fetch current matches from Cricbuzz / API (refresh DB snapshot if stale beyond ~12m in CricAPI mode)
            $ttlConfig = $cricket->getCacheTtl();
            $currentMatchesTtl = (int) ($ttlConfig['current_matches'] ?? 900);
            $matchesSnap = \App\Models\CricketSnapshot::getSnapshot('matches:current');
            $shouldRefreshCurrent = $cricket->isLocalProvider()
                || !$matchesSnap
                || !$matchesSnap->isFresh(max(300, $currentMatchesTtl - 120));

            $currentMatches = $cricket->getCurrentMatches($shouldRefreshCurrent);
            $currentMatches = CricketDataService::sortMatchesByPriority($currentMatches);

            foreach ($currentMatches as $match) {
                $status = strtolower($match['status'] ?? '');
                $stText = strtolower($match['status_text'] ?? '');
                $matchId = (string) ($match['id'] ?? '');

                if (!$matchId) {
                    continue;
                }

                // Persist normalized match summary in DB if no dedicated match_detail snapshot exists yet
                if (!str_starts_with($matchId, 'local_')) {
                    $existingDetail = \App\Models\CricketSnapshot::getSnapshot("match:{$matchId}");
                    if (!$existingDetail || !$existingDetail->isFresh(max(300, $currentMatchesTtl - 120))) {
                        \App\Models\CricketSnapshot::saveSnapshot(
                            "match:{$matchId}",
                            'match_detail',
                            $matchId,
                            $match,
                            $cricket->isLocalProvider() ? 'local' : 'cricapi',
                            false
                        );
                    }
                }

                // Detect if match is live or currently in progress
                $isCompleted = ($match['matchEnded'] ?? false) ||
                    $status === 'completed' ||
                    $status === 'abandoned' ||
                    str_contains($stText, 'won by') ||
                    str_contains($stText, 'won the match') ||
                    str_contains($stText, 'beat ') ||
                    str_contains($stText, 'tied');

                $isInningsBreak = str_contains($stText, 'innings break') ||
                    str_contains($stText, 'inn break') ||
                    str_contains($stText, 'break') ||
                    str_contains($stText, 'lunch') ||
                    str_contains($stText, 'tea') ||
                    str_contains($stText, 'dinner') ||
                    str_contains($stText, 'strategic timeout') ||
                    str_contains($stText, 'drinks');

                $isLive = !$isCompleted && (
                    $status === 'live' ||
                    $status === 'in progress' ||
                    $isInningsBreak ||
                    str_contains($stText, 'need ') ||
                    str_contains($stText, 'require ') ||
                    str_contains($stText, 'target ') ||
                    str_contains($stText, 'opt to') ||
                    str_contains($stText, 'elected to') ||
                    str_contains($stText, 'chose to') ||
                    str_contains($stText, 'trail') ||
                    str_contains($stText, 'lead') ||
                    (!empty($match['score']) && !$isCompleted)
                );

                $scoreParts = collect($match['score'] ?? [])->map(fn ($s) => ($s['r'] ?? '') . '/' . ($s['w'] ?? '') . '@' . ($s['o'] ?? ''))->implode('|');
                $sig = md5(($match['status'] ?? '') . '|' . ($match['status_text'] ?? '') . '|' . $scoreParts);

                if ($isLive) {
                    $liveMatchIds[$matchId] = [
                        'title' => $match['name'] ?? "Match #{$matchId}",
                        'sig' => $sig,
                        'priority' => CricketDataService::matchPriorityRank($match),
                        'has_score' => !empty($match['score']),
                    ];
                } elseif ($isCompleted && !empty($match['score']) && CricketDataService::matchPriorityRank($match) <= 3) {
                    // Backfill final scorecard for recently finished international/league matches if DB lacks player data
                    $scSnap = \App\Models\CricketSnapshot::getSnapshot("scorecard:{$matchId}");
                    if (!$scSnap || !$scSnap->has_player_data) {
                        $completedBackfillIds[$matchId] = [
                            'title' => $match['name'] ?? "Match #{$matchId}",
                            'sig' => $sig,
                            'priority' => CricketDataService::matchPriorityRank($match),
                            'has_score' => true,
                        ];
                    }
                }
            }
        } catch (\Throwable $e) {
            Log::warning("CricketLiveSync: Failed to fetch current matches: " . $e->getMessage());
        }

        // 2. Fetch local matches ONLY when cached flag shows at least one local live match exists
        try {
            if (CricketMatch::hasAnyLiveLocalMatch()) {
                $localMatches = CricketMatch::where('status', 'live')->get();
                foreach ($localMatches as $lm) {
                    $liveMatchIds["local_{$lm->id}"] = [
                        'title' => "{$lm->team1_name} vs {$lm->team2_name}",
                        'sig' => 'local',
                        'priority' => 0,
                        'has_score' => true,
                    ];
                }
            }
        } catch (\Throwable $e) {
            // DB offline fallback
        }

        // Merge prioritized external completed backfills (capped) after live matches
        $syncTargets = $liveMatchIds;
        foreach (array_slice($completedBackfillIds, 0, 2, true) as $mId => $meta) {
            if (!isset($syncTargets[$mId])) {
                $syncTargets[$mId] = $meta;
            }
        }

        // 3. Process each match and persist scorecards (+ local commentary) to DB
        $isLocalMode = $cricket->isLocalProvider();
        $scorecardTtl = (int) (($cricket->getCacheTtl()['scorecard'] ?? 900));
        $maxExternalScorecards = (int) env('CRICKET_SYNC_MAX_MATCHES', 6);
        $externalSyncedCount = 0;

        foreach ($syncTargets as $matchId => $meta) {
            $title = $meta['title'];
            $sig = $meta['sig'];
            try {
                if (!str_starts_with($matchId, 'local_')) {
                    if (!$isLocalMode) {
                        if ($externalSyncedCount >= $maxExternalScorecards) {
                            continue;
                        }

                        $scSnap = \App\Models\CricketSnapshot::getSnapshot("scorecard:{$matchId}");
                        $hasDbPlayers = $scSnap && $scSnap->has_player_data && CricketDataService::scorecardHasPlayerData($scSnap->payload);
                        $isUnchangedAndFresh = $hasDbPlayers && (
                            $scSnap->source_signature === $sig ||
                            $scSnap->isFresh(max(300, $scorecardTtl - 120))
                        );

                        if ($isUnchangedAndFresh) {
                            continue;
                        }

                        // Skip matches with no score started yet unless priority international match
                        if (empty($meta['has_score']) && ($meta['priority'] ?? 5) > 2) {
                            continue;
                        }

                        $sc = $cricket->getMatchScorecard($matchId, true, $sig);
                        $externalSyncedCount++;

                        if (CricketDataService::scorecardHasPlayerData($sc)) {
                            Cache::put("sync_live_sig_{$matchId}", $sig, 900);
                            $innCount = is_array($sc['data']['innings'] ?? null) ? count($sc['data']['innings']) : 0;
                            if ($this->output) {
                                $this->info(" -> Synced scorecard [{$matchId}] {$title} | Innings saved to DB: {$innCount}");
                            }
                        } else {
                            if ($this->output) {
                                $this->line(" -> Pending player figures [{$matchId}] {$title}");
                            }
                        }
                    } else {
                        $sigKey = "sync_live_sig_{$matchId}";
                        if (Cache::get($sigKey) === $sig) {
                            continue;
                        }

                        // Update scorecard cache & DB
                        $cricket->getMatchScorecard($matchId, true, $sig);

                        // Fetch commentary only for numeric Cricbuzz IDs in local mode
                        $deliveriesCount = 0;
                        if (is_numeric($matchId)) {
                            $comm = $cricket->getMatchCommentary($matchId);
                            $deliveriesCount = is_array($comm['data'] ?? null) ? count($comm['data']) : 0;
                        }
                        Cache::put($sigKey, $sig, 120);

                        if ($this->output) {
                            $this->info(" -> Synced [{$matchId}] {$title} | Deliveries recorded: {$deliveriesCount}");
                        }
                    }
                }

                $synced++;

                // If running within an HTTP web cron request, respect time budget
                if ($timeLimit > 0 && (microtime(true) - $startTime) >= $timeLimit) {
                    if ($this->output) {
                        $this->line("Time budget ({$timeLimit}s) reached. Yielding until next cron cycle.");
                    }
                    break;
                }
            } catch (\Throwable $e) {
                Log::warning("CricketLiveSync: Error syncing match {$matchId}: " . $e->getMessage());
            }
        }

        return $synced;
    }
}
