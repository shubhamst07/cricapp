<?php

namespace App\Services;

use App\Models\Article;
use App\Models\SocialConnection;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class GrowthAgentService
{
    public function __construct(
        protected CricketDataService $cricketData,
        protected ArticleGeneratorService $articleGen,
        protected IndexNowService $indexNow,
        protected ServerReelService $serverReel
    ) {
    }

    /**
     * Allow only International, Major T20 Leagues (IPL/WPL/ILT20/BBL/SA20/PSL/ICC),
     * and Domestic Knockouts (Final, Semi-Final, Qualifier, Eliminator).
     */
    public function isHighValueMatch(array $match): bool
    {
        $text = strtolower(trim(
            ($match['name'] ?? '') . ' ' .
            ($match['series'] ?? '') . ' ' .
            ($match['matchType'] ?? '')
        ));

        if ($text === '') {
            return false;
        }

        return (bool) preg_match(
            '/\b(india|ind|australia|aus|england|eng|south africa|sa|new zealand|nz|pakistan|pak|sri lanka|sl|west indies|wi|bangladesh|ban|afghanistan|afg|ipl|indian premier league|wpl|ilt20|bbl|big bash|sa20|psl|cpl|the hundred|mlc|icc|world cup|champions trophy|wtc|t20i|odi|test|final|semi[- ]final|qualifier|eliminator)\b/i',
            $text
        );
    }

    /**
     * Minutes remaining until match starts (negative if already started), or null if unknown.
     */
    public function minutesUntilStart(array $match): ?float
    {
        $raw = $match['startDateMs'] ?? $match['dateTimeGMT'] ?? $match['date'] ?? null;
        if ($raw === null || $raw === '') {
            return null;
        }

        try {
            $start = is_numeric($raw)
                ? Carbon::createFromTimestampMs((int) $raw, 'UTC')
                : Carbon::parse((string) $raw, 'UTC');

            return (float) now('UTC')->diffInMinutes($start, false);
        } catch (\Throwable $e) {
            return null;
        }
    }

    /**
     * Summarize active automation channels & credentials status.
     */
    public function getChannelStatus(): array
    {
        $igConn = SocialConnection::activeFor('instagram');
        $ytConn = SocialConnection::activeFor('youtube');
        $fbToken = (string) ($igConn?->meta['page_access_token'] ?? '');
        $fbPageId = (string) ($igConn?->page_id ?? '');

        return [
            'telegram' => [
                'connected' => $this->telegramConfigured(),
                'target' => (string) config('services.telegram.channel_id', ''),
            ],
            'facebook' => [
                'connected' => $fbPageId !== '' && $fbToken !== '',
                'page_name' => $igConn?->page_name ?: 'Facebook Page',
                'page_id' => $fbPageId,
            ],
            'youtube' => [
                'connected' => (bool) $ytConn,
                'account_name' => $ytConn?->account_name,
            ],
            'instagram' => [
                'connected' => (bool) $igConn,
                'account_name' => $igConn?->account_name,
            ],
            'indexnow' => [
                'connected' => true,
            ],
        ];
    }

    public function telegramConfigured(): bool
    {
        return trim((string) config('services.telegram.bot_token', '')) !== ''
            && trim((string) config('services.telegram.channel_id', '')) !== '';
    }

    /**
     * Collect live + upcoming high-interest matches from CricketDataService.
     */
    public function discoverTargetMatches(int $limit = 8): array
    {
        $current = $this->cricketData->getCurrentMatches();
        $upcoming = $this->cricketData->getUpcomingMatches();

        $merged = [];
        foreach (array_merge($current, $upcoming) as $match) {
            if (!is_array($match)) {
                continue;
            }
            $id = (string) ($match['id'] ?? $match['match_id'] ?? '');
            $name = trim((string) ($match['name'] ?? ''));
            if ($id === '' || $name === '' || isset($merged[$id]) || !$this->isHighValueMatch($match)) {
                continue;
            }
            $merged[$id] = $match;
        }

        // Prioritize pre-match (15-95m window), live, and India/IPL fixtures
        $list = array_values($merged);
        usort($list, function (array $a, array $b) {
            $score = function (array $m): int {
                $s = 0;
                $mins = $this->minutesUntilStart($m);
                if ($mins !== null && $mins >= 15 && $mins <= 95) {
                    $s += 75;
                }
                if (!empty($m['matchStarted']) && empty($m['matchEnded'])) {
                    $s += 50;
                }
                $text = strtolower((string) (($m['name'] ?? '') . ' ' . ($m['series'] ?? '') . ' ' . ($m['matchType'] ?? '')));
                if (preg_match('/\b(india|ind|ipl|world cup|champions trophy|wtc|final)\b/', $text)) {
                    $s += 35;
                }
                return $s;
            };
            return $score($b) <=> $score($a);
        });

        return array_slice($list, 0, max(1, $limit));
    }

    /**
     * Get/Set per-match automation mode in Cache (zero DB queries): auto | article_only | reel_only | skip
     */
    public function getMatchMode(string $matchId): string
    {
        if ($matchId === '') {
            return 'auto';
        }
        $mode = (string) Cache::get("growth_match_mode_{$matchId}", 'auto');
        return in_array($mode, ['auto', 'article_only', 'reel_only', 'skip'], true) ? $mode : 'auto';
    }

    public function setMatchMode(string $matchId, string $mode): void
    {
        if ($matchId === '') {
            return;
        }
        $clean = in_array($mode, ['auto', 'article_only', 'reel_only', 'skip'], true) ? $mode : 'auto';
        if ($clean === 'auto') {
            Cache::forget("growth_match_mode_{$matchId}");
        } else {
            Cache::put("growth_match_mode_{$matchId}", $clean, now()->addHours(48));
        }
    }

    /**
     * Describe what the next automated cron run will do for a given match.
     */
    public function describeMatchScheduleStatus(array $match): array
    {
        $matchId = (string) ($match['id'] ?? $match['match_id'] ?? '');
        $mode = $this->getMatchMode($matchId);
        $isLive = !empty($match['matchStarted']) && empty($match['matchEnded']);
        $isEnded = !empty($match['matchEnded']);
        $phase = $isEnded ? 'report' : ($isLive ? 'live' : 'preview');
        $alreadyGenerated = $matchId !== '' && Cache::has("growth_agent_match_{$matchId}_{$phase}");
        $mins = $this->minutesUntilStart($match);

        if ($mode === 'skip') {
            return ['badge' => '⏭️ Skipped by Admin', 'tone' => 'slate', 'will_run_next' => false, 'mode' => $mode];
        }
        if ($alreadyGenerated) {
            return ['badge' => '✅ Already Generated (' . $phase . ')', 'tone' => 'emerald', 'will_run_next' => false, 'mode' => $mode];
        }

        $modeTag = match ($mode) {
            'article_only' => 'Article Only',
            'reel_only' => 'Reel Only',
            default => 'Article + Reel',
        };

        if (!$isLive && !$isEnded && $mins !== null && $mins >= 10 && $mins <= 95) {
            return ['badge' => "🔥 Next Cron Target ({$modeTag} • " . (int) round($mins) . 'm)', 'tone' => 'amber', 'will_run_next' => true, 'mode' => $mode];
        }
        if ($isLive) {
            $liveLabel = $mode === 'reel_only' ? 'Reel Only' : 'Article';
            return ['badge' => "⚡ Live Target ({$liveLabel})", 'tone' => 'rose', 'will_run_next' => true, 'mode' => $mode];
        }
        if ($isEnded) {
            return ['badge' => '📝 Result Report Target', 'tone' => 'slate', 'will_run_next' => true, 'mode' => $mode];
        }
        $waitLabel = ($mins !== null && $mins > 95) ? ('Starts in ' . (int) round($mins) . 'm — waits for 95m window') : 'Waiting for start time';
        if ($mode !== 'auto') {
            $waitLabel .= " ({$modeTag})";
        }
        return ['badge' => '⏳ ' . $waitLabel, 'tone' => 'slate', 'will_run_next' => false, 'mode' => $mode];
    }

    /**
     * Generate & optionally broadcast SEO articles (and optional auto-reel) for target matches.
     */
    public function runMatchCycle(
        bool $broadcast = false,
        int $limit = 2,
        ?int $userId = null,
        bool $autoReel = false,
        bool $strictPreMatch = false
    ): array {
        $matches = $this->discoverTargetMatches($limit * 4);
        $processed = [];

        if ($broadcast) {
            try {
                $this->broadcastLiveMilestoneAlerts($matches, 2);
            } catch (\Throwable $e) {
                Log::warning('GrowthAgent milestone alerts skipped: ' . $e->getMessage());
            }
        }

        foreach ($matches as $match) {
            if (count($processed) >= $limit) {
                break;
            }

            $matchId = (string) ($match['id'] ?? $match['match_id'] ?? '');
            $mode = $this->getMatchMode($matchId);
            if ($mode === 'skip') {
                continue;
            }

            $isLive = !empty($match['matchStarted']) && empty($match['matchEnded']);
            $isEnded = !empty($match['matchEnded']);
            $mins = $this->minutesUntilStart($match);

            // In automated cron mode, ONLY generate Pre-Match Previews (10-95m before start).
            // Live/Ended matches receive Scoreboard/Toss/Wicket/Break/Result alerts on Telegram instead.
            if ($strictPreMatch) {
                if ($isLive || $isEnded || $mins === null || $mins < 10 || $mins > 95) {
                    continue;
                }
            }

            $phase = $isEnded ? 'report' : ($isLive ? 'live' : 'preview');

            $dedupeKey = "growth_agent_match_{$matchId}_{$phase}";
            if (Cache::has($dedupeKey)) {
                continue;
            }

            $doArticle = $mode !== 'reel_only';
            $doReel = match ($mode) {
                'article_only' => false,
                'reel_only' => true,
                default => ($autoReel && $phase === 'preview'),
            };

            $result = $this->executeMatchAction($match, $phase, $doArticle, $doReel, $broadcast, $userId);
            if ($result) {
                Cache::put($dedupeKey, $result['article_id'] ?: ('reel_' . now()->timestamp), now()->addHours(18));
                $processed[] = $result;
            }
        }

        return $processed;
    }

    /**
     * Manually trigger Article Only, Reel Only, or Both for a single match ID.
     */
    public function runSingleMatch(string $matchId, string $action = 'both', bool $broadcast = true, ?int $userId = null): array
    {
        $matches = $this->discoverTargetMatches(24);
        $target = null;
        foreach ($matches as $m) {
            if ((string) ($m['id'] ?? $m['match_id'] ?? '') === $matchId) {
                $target = $m;
                break;
            }
        }

        if (!$target) {
            return ['ok' => false, 'message' => 'Match not found in current feed.'];
        }

        $isLive = !empty($target['matchStarted']) && empty($target['matchEnded']);
        $isEnded = !empty($target['matchEnded']);
        $phase = $isEnded ? 'report' : ($isLive ? 'live' : 'preview');

        $doArticle = in_array($action, ['article_only', 'both'], true);
        $doReel = in_array($action, ['reel_only', 'both'], true);

        $res = $this->executeMatchAction($target, $phase, $doArticle, $doReel, $broadcast, $userId);
        if (!$res) {
            return ['ok' => false, 'message' => 'Could not execute action for this match.'];
        }

        Cache::put("growth_agent_match_{$matchId}_{$phase}", $res['article_id'] ?: ('reel_' . now()->timestamp), now()->addHours(18));
        return ['ok' => true, 'item' => $res];
    }

    protected function executeMatchAction(
        array $match,
        string $phase,
        bool $doArticle,
        bool $doReel,
        bool $broadcast,
        ?int $userId
    ): ?array {
        $matchId = (string) ($match['id'] ?? $match['match_id'] ?? '');
        $article = null;
        $url = url('/live-scores');
        $pingOk = false;
        $broadcastResult = ['telegram' => null, 'facebook' => null];

        if ($doArticle) {
            $article = $this->generateMatchArticle($match, $phase, $userId);
            if (!$article) {
                return null;
            }
            $url = url('/articles/' . $article->slug);
            try {
                $pingOk = $this->indexNow->pingUrls([$url, url('/sitemap.xml')]);
            } catch (\Throwable $e) {
                Log::warning('GrowthAgent IndexNow ping failed: ' . $e->getMessage());
            }
            if ($broadcast) {
                try {
                    $broadcastResult = $this->broadcastArticle($article);
                } catch (\Throwable $e) {
                    Log::warning('GrowthAgent broadcast failed: ' . $e->getMessage());
                    $broadcastResult = ['error' => $e->getMessage()];
                }
            }
        }

        $reelResult = null;
        if ($doReel) {
            try {
                $reelSource = $article ?: $this->buildEphemeralMatchArticle($match, $phase);
                $reelResult = $this->serverReel->generateAndPublishForArticle($reelSource, 4);
            } catch (\Throwable $e) {
                Log::warning('GrowthAgent auto-reel failed: ' . $e->getMessage());
                $reelResult = ['ok' => false, 'reason' => $e->getMessage()];
            }
        }

        return [
            'match_id' => $matchId,
            'match_name' => $match['name'] ?? 'Match',
            'phase' => $phase,
            'article_id' => $article?->id,
            'slug' => $article?->slug,
            'url' => $url,
            'indexnow' => $pingOk,
            'broadcast' => $broadcastResult,
            'auto_reel' => $reelResult,
        ];
    }

    /**
     * Build an unsaved in-memory Article object for Reel-Only generation (zero DB writes).
     */
    protected function buildEphemeralMatchArticle(array $match, string $phase): Article
    {
        $matchName = trim((string) ($match['name'] ?? 'Cricket Match'));
        $series = trim((string) ($match['series'] ?? 'Cricket'));
        $venue = trim((string) ($match['venue'] ?? 'Stadium'));
        $status = trim((string) ($match['status'] ?? 'Match update'));

        return new Article([
            'title' => "{$matchName} ({$series}) — {$phase} & Pitch Report",
            'slug' => Str::slug($matchName . '-' . $phase),
            'category' => 'Tournament News',
            'excerpt' => "{$matchName} at {$venue}. {$status}. Follow live scores on CricApp.in.",
            'content' => "{$matchName} in {$series} at {$venue}. Status: {$status}. Check live scores and match preview on CricApp.in.",
            'featured_image' => 'https://ik.imagekit.io/muuqkim6d/cricapp/articles/ind_vs_sl_cover_drive_1796360635919_DWDHTpU1ls.jpg',
        ]);
    }

    /**
     * Generate and save a structured SEO article for a given match array.
     */
    public function generateMatchArticle(array $match, string $phase = 'preview', ?int $userId = null): ?Article
    {
        $matchName = trim((string) ($match['name'] ?? 'Cricket Match'));
        $series = trim((string) ($match['series'] ?? 'International & T20 Cricket'));
        $venue = trim((string) ($match['venue'] ?? 'Stadium Ground'));
        $status = trim((string) ($match['status'] ?? 'Match scheduled'));
        $matchType = strtoupper(trim((string) ($match['matchType'] ?? 'T20')));

        $cleanTopic = match ($phase) {
            'report' => "{$matchName} Match Report, Turning Points & Analysis ({$series})",
            'live' => "{$matchName} Live Match Update, Pitch Report & Key Battles ({$series})",
            default => "{$matchName} Preview, Pitch Report & Live Score Guide ({$series})",
        };

        $category = $phase === 'report' ? 'Match Report' : 'Tournament News';
        $title = Str::limit($cleanTopic, 220, '');

        $baseSlug = rtrim(Str::limit(Str::slug($title), 160, ''), '-');
        if ($baseSlug === '') {
            $baseSlug = rtrim(Str::limit(Str::slug($matchName . '-' . $phase . '-' . now()->format('Y-m-d')), 160, ''), '-');
        }
        $slug = $baseSlug;
        $counter = 1;
        while (Article::where('slug', $slug)->exists()) {
            $slug = $baseSlug . '-' . $counter++;
        }

        $built = $this->buildUniqueMatchArticleBody($match, $phase, $cleanTopic);
        $content = $built['content'];
        $excerpt = Str::limit($built['excerpt'], 240, '');
        $coverImage = $built['image'];

        $tags = Str::limit("{$matchName}, {$series}, {$matchType}, Live Cricket Score, Pitch Report, CricApp", 240, '');

        $article = Article::create([
            'user_id' => $userId,
            'title' => $title,
            'slug' => $slug,
            'category' => $category,
            'category_hi' => $category === 'Match Report' ? 'मैच रिपोर्ट व अपडेट्स' : 'टूर्नामेंट व आईपीएल न्यूज़',
            'category_hinglish' => $category === 'Match Report' ? 'Match Report & Analysis' : 'Tournament & IPL News',
            'excerpt' => $excerpt,
            'content' => $content,
            'featured_image' => $coverImage,
            'author_name' => 'CricApp Desk',
            'tags' => $tags,
            'status' => 'published',
            'is_featured' => false,
            'reading_time' => max(3, (int) ceil(str_word_count(strip_tags($content)) / 200)),
            'published_at' => Carbon::now('UTC'),
        ]);

        Cache::forget('home_top_articles');
        Cache::forget('match_preview_articles_map_v1');

        return $article;
    }

    /**
     * Build a 100% match-specific, format-specific, and venue-specific article body (no boilerplate duplication).
     */
    protected function buildUniqueMatchArticleBody(array $match, string $phase, string $headline): array
    {
        $matchId = (string) ($match['id'] ?? $match['match_id'] ?? 'live');
        $matchName = trim((string) ($match['name'] ?? 'Cricket Match'));
        $series = trim((string) ($match['series'] ?? 'International & T20 Cricket'));
        $venue = trim((string) ($match['venue'] ?? 'International Cricket Ground'));
        $status = trim((string) ($match['status'] ?? 'Match scheduled'));
        $matchType = strtoupper(trim((string) ($match['matchType'] ?? 'T20')));

        $teams = preg_split('/\s+vs\.?\s+/i', $matchName) ?: [];
        $team1 = trim((string) ($teams[0] ?? 'Home Side'));
        $team2 = trim((string) ($teams[1] ?? 'Visitors'));

        $scoreLines = [];
        if (!empty($match['score']) && is_array($match['score'])) {
            foreach ($match['score'] as $sc) {
                $inning = trim((string) ($sc['inning'] ?? 'Innings'));
                $runs = $sc['r'] ?? 0;
                $wkts = $sc['w'] ?? 0;
                $overs = $sc['o'] ?? 0;
                $scoreLines[] = "- **{$inning}:** {$runs}/{$wkts} ({$overs} overs)";
            }
        }
        $scoreBlock = !empty($scoreLines)
            ? "\n\n### Current Scorecard Snapshot\n\n" . implode("\n", $scoreLines)
            : '';

        $pitchNote = $this->describeVenueConditions($venue, $matchType);
        $formatPlan = match ($matchType) {
            'TEST' => "In red-ball cricket between **{$team1}** and **{$team2}**, session management decides the contest. The opening 20 overs with the new ball test top-order leave discipline, while middle sessions reward patience, reverse swing, and spin control as the surface wears.",
            'ODI' => "Across 50 overs, **{$team1}** and **{$team2}** will look to balance Powerplay 1 wicket preservation with middle-over strike rotation (overs 11–40) before unleashing death-over hitting in the final 10 overs.",
            default => "In this high-tempo **{$matchType}** fixture, the first six Powerplay overs and death-over execution (overs 16–20) carry maximum weight. Whichever side between **{$team1}** and **{$team2}** controls dot-ball pressure in the middle overs will dictate the chase.",
        };

        $liveUrl = $matchId !== 'live' ? "/live-scores/{$matchId}" : '/live-scores';
        $matchSnapshot = "- **Fixture:** {$matchName}\n- **Tournament / Series:** {$series}\n- **Format:** {$matchType}\n- **Venue:** {$venue}\n- **Match Status:** {$status}";

        if ($phase === 'report') {
            $content = "**{$matchName}** in **{$series}** concluded at **{$venue}** with the official status: **{$status}**. Here is a complete tactical breakdown of how the contest unfolded between **{$team1}** and **{$team2}**.\n\n"
                . "### 1. Match Snapshot & Final Scorecard\n\n{$matchSnapshot}{$scoreBlock}\n\n"
                . "### 2. Pitch Behavior & Conditions at {$venue}\n\n{$pitchNote}\n\n"
                . "### 3. How {$team1} vs {$team2} Was Decided\n\n{$formatPlan} Execution during key momentum swings ultimately separated the two sides in this **{$series}** clash.\n\n"
                . "### Frequently Asked Questions (FAQ)\n\n"
                . "**Q1: What was the final result of {$matchName}?**\n{$status}.\n\n"
                . "**Q2: Where was {$matchName} played?**\nThe match was played at **{$venue}** as part of **{$series}**.\n\n"
                . "**Q3: Where can I check the full scorecard for {$team1} vs {$team2}?**\nView ball-by-ball commentary, batting cards, and bowling figures on [CricApp Match Center]({$liveUrl}) or explore more stories on [CricApp Articles](/articles).";
            $excerpt = "{$matchName} ({$series}) at {$venue}: {$status}. Full match report, pitch analysis, and scorecard breakdown on CricApp.in.";
        } elseif ($phase === 'live') {
            $content = "Action is underway in **{$matchName}** (**{$series}**) at **{$venue}**, where the latest match update reads: **{$status}**. Follow every tactical shift as **{$team1}** and **{$team2}** battle for control.\n\n"
                . "### 1. Live Match Snapshot\n\n{$matchSnapshot}{$scoreBlock}\n\n"
                . "### 2. Pitch & Surface Read at {$venue}\n\n{$pitchNote}\n\n"
                . "### 3. Key Battles to Watch Next\n\n{$formatPlan} Both captains will rely on disciplined bowling changes and smart matchup calls in the upcoming phase of play.\n\n"
                . "### Frequently Asked Questions (FAQ)\n\n"
                . "**Q1: What is the current status of {$matchName}?**\nLive update: **{$status}**.\n\n"
                . "**Q2: What format is {$team1} vs {$team2} in {$series}?**\nThis fixture is a **{$matchType}** match hosted at **{$venue}**.\n\n"
                . "**Q3: Where can I follow {$matchName} live ball-by-ball?**\nFollow real-time scores and over-by-over updates on [CricApp Live Match Center]({$liveUrl}) and read our latest [Cricket News & Analysis](/articles).";
            $excerpt = "LIVE: {$matchName} ({$series}) at {$venue} — {$status}. Pitch behavior, key battles, and ball-by-ball scorecard on CricApp.in.";
        } else {
            $content = "**{$team1}** and **{$team2}** face off in **{$series}** at **{$venue}** ({$status}). Before the first ball is bowled, here is everything you need to know about the surface, format strategy, and key matchups.\n\n"
                . "### 1. Pre-Match Snapshot\n\n{$matchSnapshot}\n\n"
                . "### 2. Pitch Report & Venue Guide: {$venue}\n\n{$pitchNote}\n\n"
                . "### 3. {$matchType} Tactical Preview: {$team1} vs {$team2}\n\n{$formatPlan} Expect both **{$team1}** and **{$team2}** to finalize their bowling combinations based on toss conditions and overhead weather.\n\n"
                . "### Frequently Asked Questions (FAQ)\n\n"
                . "**Q1: When and where is {$matchName} being played?**\n{$matchName} takes place at **{$venue}** ({$status}) in **{$series}**.\n\n"
                . "**Q2: What kind of pitch is expected at {$venue}?**\n{$pitchNote}\n\n"
                . "**Q3: Where can I watch live score updates for {$team1} vs {$team2}?**\nFollow live scores, toss updates, and full scorecards on [CricApp Live Scores]({$liveUrl}) or browse [CricApp Cricket Articles](/articles).";
            $excerpt = "{$matchName} Preview ({$series}) at {$venue}: Pitch report, {$matchType} tactical guide, and live score link on CricApp.in.";
        }

        $covers = [
            'https://images.unsplash.com/photo-1540747913346-19e32dc3e97e?auto=format&fit=crop&w=1200&q=80',
            'https://images.unsplash.com/photo-1531415074968-036ba1b575da?auto=format&fit=crop&w=1200&q=80',
            'https://images.unsplash.com/photo-1587280501635-68a0e82cd5ff?auto=format&fit=crop&w=1200&q=80',
            'https://images.unsplash.com/photo-1512719994953-eabf50895df7?auto=format&fit=crop&w=1200&q=80',
            'https://images.unsplash.com/photo-1562077772-3b12ab86a810?auto=format&fit=crop&w=1200&q=80',
            'https://ik.imagekit.io/muuqkim6d/cricapp/articles/ind_vs_sl_cover_drive_1796360635919_DWDHTpU1ls.jpg',
        ];
        $idx = abs(crc32($matchId . '_' . $phase . '_' . $matchName)) % count($covers);

        return [
            'content' => $content,
            'excerpt' => $excerpt,
            'image' => $covers[$idx],
        ];
    }

    protected function describeVenueConditions(string $venue, string $matchType): string
    {
        $v = strtolower($venue);
        if (str_contains($v, 'perth') || str_contains($v, 'gqeberha') || str_contains($v, 'durban') || str_contains($v, 'cape town') || str_contains($v, 'lord') || str_contains($v, 'melbourne')) {
            return "Conditions at **{$venue}** traditionally offer extra carry, bounce, and early seam movement for fast bowlers, especially with the new ball. Once batters survive the opening spell, true pace onto the bat allows fluent strokeplay across the square.";
        }
        if (str_contains($v, 'kathmandu') || str_contains($v, 'mulpani') || str_contains($v, 'gelephu') || str_contains($v, 'mumbai') || str_contains($v, 'wankhede') || str_contains($v, 'dubai') || str_contains($v, 'sharjah')) {
            return "The surface at **{$venue}** generally favors stroke-makers once set, while wrist-spinners and variations into the pitch come into play through the middle overs. Evening dew or breeze can make chasing a preferred option after winning the toss.";
        }
        return "At **{$venue}**, early moisture and overhead conditions can assist seamers in the opening overs before the track settles into a competitive {$matchType} batting surface where spin and cutters play a key role later on.";
    }

    /**
     * Send rate-limited Toss, Wicket/Scoreboard, Innings Break, and Final Result alerts to Telegram (0 extra DB queries).
     */
    public function broadcastLiveMilestoneAlerts(array $matches, int $maxPerCycle = 3): int
    {
        if (!$this->telegramConfigured()) {
            return 0;
        }

        $sent = 0;
        foreach ($matches as $match) {
            if ($sent >= $maxPerCycle) {
                break;
            }

            $matchId = (string) ($match['id'] ?? $match['match_id'] ?? '');
            $matchName = trim((string) ($match['name'] ?? 'Cricket Match'));
            $rawStatus = trim((string) ($match['status'] ?? ''));
            $status = strtolower($rawStatus);
            if ($matchId === '' || $rawStatus === '') {
                continue;
            }

            $isLive = !empty($match['matchStarted']) && empty($match['matchEnded']);
            $scoreLines = [];
            $totalWkts = 0;
            if (!empty($match['score']) && is_array($match['score'])) {
                foreach ($match['score'] as $sc) {
                    $inn = trim((string) ($sc['inning'] ?? 'Innings'));
                    $r = (int) ($sc['r'] ?? 0);
                    $w = (int) ($sc['w'] ?? 0);
                    $o = $sc['o'] ?? 0;
                    $totalWkts += $w;
                    $scoreLines[] = "🏏 <b>" . e($inn) . ":</b> {$r}/{$w} ({$o} ov)";
                }
            }

            $wktCacheKey = "tg_last_wkts_{$matchId}";
            $prevWkts = Cache::get($wktCacheKey);

            $milestone = null;
            $label = '';
            $dedupeKey = null;

            if (!empty($match['matchEnded']) || str_contains($status, ' won by ') || str_contains($status, 'match tied') || str_contains($status, 'match drawn')) {
                $milestone = 'result';
                $label = '🏆 FINAL RESULT';
                $dedupeKey = "tg_milestone_{$matchId}_result";
            } elseif (str_contains($status, 'innings break') || str_contains($status, 'tea break') || str_contains($status, 'lunch') || str_contains($status, 'stumps')) {
                $milestone = 'break';
                $label = '⏸️ INNINGS / BREAK UPDATE';
                $dedupeKey = "tg_milestone_{$matchId}_break_" . md5($rawStatus);
            } elseif (str_contains($status, 'opt to') || str_contains($status, 'elected to') || str_contains($status, 'chose to')) {
                $milestone = 'toss';
                $label = '🪙 TOSS UPDATE';
                $dedupeKey = "tg_milestone_{$matchId}_toss";
            } elseif ($isLive && $prevWkts !== null && $totalWkts > (int) $prevWkts) {
                $milestone = 'wicket';
                $label = '☝️ WICKET &amp; LIVE SCOREBOARD';
                $dedupeKey = "tg_milestone_{$matchId}_wkt_{$totalWkts}";
            }

            if ($isLive && $totalWkts >= 0) {
                Cache::put($wktCacheKey, $totalWkts, now()->addHours(18));
            }

            if (!$milestone || !$dedupeKey || Cache::has($dedupeKey)) {
                continue;
            }

            $series = trim((string) ($match['series'] ?? 'Cricket'));
            $matchUrl = url('/live-scores/' . $matchId);
            $scoreBlock = !empty($scoreLines) ? ("\n" . implode("\n", $scoreLines) . "\n") : '';
            $html = "<b>{$label}: " . e($matchName) . "</b>\n"
                . "<i>" . e($series) . "</i>\n"
                . $scoreBlock . "\n"
                . "📌 " . e($rawStatus) . "\n\n"
                . "🔴 Live Scorecard &amp; Commentary: {$matchUrl}";

            $res = $this->broadcastToTelegram($html);
            if (!empty($res['ok'])) {
                Cache::put($dedupeKey, true, now()->addHours(18));
                $sent++;
            }
        }

        return $sent;
    }

    /**
     * Broadcast an article to official configured channels (Telegram + Facebook Page).
     */
    public function broadcastArticle(Article $article): array
    {
        $url = url('/articles/' . $article->slug);
        $summary = Str::limit(trim(preg_replace('/\s+/', ' ', strip_tags($article->excerpt ?: $article->content))), 180);

        $telegramText = "🏏 <b>" . e($article->title) . "</b>\n\n"
            . e($summary) . "\n\n"
            . "📖 Read full breakdown & live scores:\n{$url}\n\n"
            . "#Cricket #CricApp #LiveCricket";

        $fbMessage = "🏏 {$article->title}\n\n{$summary}\n\nRead full breakdown & follow live scores on CricApp.in 👇";

        return [
            'telegram' => $this->broadcastToTelegram($telegramText),
            'facebook' => $this->postToFacebookPage($fbMessage, $url),
        ];
    }

    /**
     * Send an HTML message to the configured Telegram channel.
     */
    public function broadcastToTelegram(string $htmlMessage): array
    {
        if (!$this->telegramConfigured()) {
            return ['ok' => false, 'skipped' => true, 'message' => 'Set TELEGRAM_BOT_TOKEN and TELEGRAM_CHANNEL_ID in env.'];
        }

        $token = trim((string) config('services.telegram.bot_token'));
        $chatId = trim((string) config('services.telegram.channel_id'));

        try {
            $resp = Http::connectTimeout(5)
                ->timeout(15)
                ->post("https://api.telegram.org/bot{$token}/sendMessage", [
                    'chat_id' => $chatId,
                    'text' => $htmlMessage,
                    'parse_mode' => 'HTML',
                    'disable_web_page_preview' => false,
                ]);

            $json = $resp->json() ?? [];
            if (!$resp->successful() || empty($json['ok'])) {
                return ['ok' => false, 'message' => (string) ($json['description'] ?? $resp->body())];
            }

            return ['ok' => true, 'message_id' => $json['result']['message_id'] ?? null];
        } catch (\Throwable $e) {
            Log::warning('Telegram broadcast failed: ' . $e->getMessage());
            return ['ok' => false, 'message' => $e->getMessage()];
        }
    }

    /**
     * Post an update + link directly to the connected Facebook Page feed.
     */
    public function postToFacebookPage(string $message, ?string $link = null): array
    {
        $conn = SocialConnection::activeFor('instagram');
        $pageId = (string) ($conn?->page_id ?? '');
        $pageToken = (string) ($conn?->meta['page_access_token'] ?? '');

        if ($pageId === '' || $pageToken === '') {
            return ['ok' => false, 'skipped' => true, 'message' => 'Connect Facebook Page via Meta token first.'];
        }

        $version = (string) config('services.meta.graph_version', 'v22.0');
        $payload = [
            'message' => $message,
            'access_token' => $pageToken,
        ];
        if ($link) {
            $payload['link'] = $link;
        }

        try {
            $resp = Http::withOptions(['curl' => defined('CURLOPT_IPRESOLVE_V4') ? [CURLOPT_IPRESOLVE => CURL_IPRESOLVE_V4] : []])
                ->connectTimeout(5)
                ->timeout(20)
                ->post("https://graph.facebook.com/{$version}/{$pageId}/feed", $payload);

            $json = $resp->json() ?? [];
            if (!$resp->successful() || empty($json['id'])) {
                return ['ok' => false, 'message' => (string) ($json['error']['message'] ?? $resp->body())];
            }

            return ['ok' => true, 'post_id' => $json['id']];
        } catch (\Throwable $e) {
            Log::warning('Facebook Page post failed: ' . $e->getMessage());
            return ['ok' => false, 'message' => $e->getMessage()];
        }
    }

    /**
     * Build safe, ready-to-copy human-review drafts for Quora, Reddit, Pinterest, and WhatsApp.
     */
    public function buildPromotionPack(Article $article): array
    {
        $url = url('/articles/' . $article->slug);
        $excerpt = trim(preg_replace('/\s+/', ' ', strip_tags($article->excerpt ?: $article->content)));
        $shortExcerpt = Str::limit($excerpt, 190);
        $tagList = array_slice(array_filter(array_map('trim', explode(',', (string) $article->tags))), 0, 5);
        $hashtags = implode(' ', array_map(static fn ($t) => '#' . preg_replace('/[^A-Za-z0-9]/', '', $t), $tagList));

        return [
            'url' => $url,
            'quora' => "{$article->title}\n\n{$shortExcerpt}\n\nFor the full statistical breakdown and key takeaways, see [CricApp's full analysis]({$url}).",
            'reddit_safe' => "{$article->title}\n\n{$shortExcerpt}\n\nWhat do you think about this call—smart move or a gamble? Drop your thoughts below!",
            'reddit_link' => "{$article->title}\n\n{$shortExcerpt}\n\nRead full breakdown: {$url}",
            'pinterest_title' => Str::limit($article->title, 95, ''),
            'pinterest_desc' => "{$shortExcerpt} {$hashtags} #CricApp",
            'whatsapp' => "🏏 *{$article->title}*\n\n{$shortExcerpt}\n\n👉 Read full story & live scores: {$url}",
        ];
    }
}
