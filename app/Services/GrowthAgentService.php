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

            // In automated cron mode, trigger previews ~30-90m before start (or active live/ended matches)
            if ($strictPreMatch && !$isLive && !$isEnded) {
                if ($mins === null || $mins < 10 || $mins > 95) {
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

        $prompt = match ($phase) {
            'report' => "Write an 800-word AdSense-safe cricket match report for {$matchName} ({$series}) played at {$venue}. Final status: {$status}. Include key turning points, tactical takeaways, internal links to /live-scores and /articles, and a 3-question FAQ.",
            'live' => "Write an 800-word AdSense-safe live cricket match update & tactical breakdown for {$matchName} ({$series}) at {$venue}. Current status: {$status}. Include pitch behavior, key battles, internal links to /live-scores and /articles, and a 3-question FAQ.",
            default => "Write an 800-word AdSense-safe pre-match preview, pitch report, and key players guide for {$matchName} ({$series}, {$matchType}) at {$venue}. Status: {$status}. Include probable team balance, venue conditions, internal links to /live-scores and /articles, and a 3-question FAQ.",
        };

        $category = $phase === 'report' ? 'Match Report' : 'Tournament News';
        $generated = $this->articleGen->generate($prompt, $category, 'Analytical & Engaging');

        $title = trim((string) ($generated['title'] ?? ''));
        if ($title === '') {
            $title = $phase === 'report'
                ? "{$matchName} Match Report & Key Turning Points ({$series})"
                : "{$matchName} Preview, Pitch Report & Live Score Guide ({$series})";
        }

        $baseSlug = Str::slug($title);
        if ($baseSlug === '') {
            $baseSlug = Str::slug($matchName . '-' . $phase . '-' . now()->format('Y-m-d'));
        }
        $slug = $baseSlug;
        $counter = 1;
        while (Article::where('slug', $slug)->exists()) {
            $slug = $baseSlug . '-' . $counter++;
        }

        $content = trim((string) ($generated['content'] ?? ''));
        if ($content === '') {
            $content = "{$matchName} in **{$series}** at **{$venue}** brings a high-stakes {$matchType} clash for cricket fans.\n\n### Match Snapshot\n\n- **Fixture:** {$matchName}\n- **Venue:** {$venue}\n- **Current Status:** {$status}\n\nFollow ball-by-ball updates anytime on [CricApp Live Scores](/live-scores).";
        }

        $excerpt = trim((string) ($generated['excerpt'] ?? ''));
        if ($excerpt === '') {
            $excerpt = Str::limit(trim(preg_replace('/\s+/', ' ', strip_tags($content))), 160);
        }

        $tags = trim((string) ($generated['tags'] ?? "{$matchName}, {$series}, {$matchType}, Live Cricket Score, CricApp"));

        $article = Article::create([
            'user_id' => $userId,
            'title' => $title,
            'slug' => $slug,
            'category' => $category,
            'category_hi' => $category === 'Match Report' ? 'मैच रिपोर्ट व अपडेट्स' : 'टूर्नामेंट व आईपीएल न्यूज़',
            'category_hinglish' => $category === 'Match Report' ? 'Match Report & Analysis' : 'Tournament & IPL News',
            'excerpt' => $excerpt,
            'content' => $content,
            'featured_image' => 'https://ik.imagekit.io/muuqkim6d/cricapp/articles/ind_vs_sl_cover_drive_1796360635919_DWDHTpU1ls.jpg',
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
