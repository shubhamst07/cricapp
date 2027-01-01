<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Cache;

class CricketDataService
{
    protected string $provider;
    protected string $localUrl;
    protected string $baseUrl = 'https://api.cricapi.com/v1';
    protected string $apiKey;

    protected int $currentMatchesTtl;
    protected int $matchDetailTtl;
    protected int $scorecardTtl;

    // Minimum safe TTLs enforced specifically whenever CricAPI is called (even during local->CricAPI fallback)
    protected int $cricApiMatchesTtl;
    protected int $cricApiDetailTtl;
    protected int $cricApiScorecardTtl;

    public function __construct()
    {
        $this->provider = (string) config('services.cricket.provider', 'local');
        $this->localUrl = rtrim((string) config('services.cricket.local_url', 'http://127.0.0.1:6020'), '/');
        $this->apiKey = (string) config('services.cricket.api_key');

        // If local provider: short TTL (5-10s) for local scraper; CricAPI fallback ALWAYS uses >=15 min TTL
        $isLocal = ($this->provider === 'local');
        $this->currentMatchesTtl = (int) config('services.cricket.ttl.current_matches', $isLocal ? 10 : 900);
        $this->matchDetailTtl = (int) config('services.cricket.ttl.match_detail', $isLocal ? 10 : 1800);
        $this->scorecardTtl = (int) config('services.cricket.ttl.scorecard', $isLocal ? 10 : 1800);

        $this->cricApiMatchesTtl = max(900, (int) config('services.cricket.ttl.current_matches', 900));
        $this->cricApiDetailTtl = max(1800, (int) config('services.cricket.ttl.match_detail', 1800));
        $this->cricApiScorecardTtl = max(900, (int) config('services.cricket.ttl.scorecard', 900));
    }

    public static function isCrawlerRequest(): bool
    {
        try {
            if (function_exists('app') && app()->runningInConsole()) {
                return false;
            }
            $ua = strtolower((string) (request()?->userAgent() ?? ''));
            if ($ua === '') {
                return false;
            }
            foreach (['googlebot', 'bingbot', 'slurp', 'duckduckbot', 'baiduspider', 'yandex', 'ahrefsbot', 'semrushbot', 'mj12bot', 'dotbot', 'facebookexternalhit', 'twitterbot', 'linkedinbot', 'whatsapp', 'applebot', 'gptbot', 'claudebot', 'bytespider', 'petalbot'] as $bot) {
                if (str_contains($ua, $bot)) {
                    return true;
                }
            }
        } catch (\Throwable $e) {
            return false;
        }
        return false;
    }

    public function cacheKey(string $key): string
    {
        return 'cricket_' . $key;
    }

    public static function normalizeCricketOvers(mixed $overs, bool $allowZero = false): ?string
    {
        if ($overs === null || $overs === '' || $overs === 0 || $overs === '0' || $overs === '0.0') {
            return $allowZero ? '0' : null;
        }

        $str = trim((string) $overs);
        if ($str === '' || $str === '0' || $str === '0.0') {
            return $allowZero ? '0' : null;
        }

        if (str_contains($str, '.')) {
            $parts = explode('.', $str, 2);
            $ov = (int) ($parts[0] ?? 0);
            $balls = (int) ($parts[1] ?? 0);

            if ($balls >= 6) {
                $ov += intdiv($balls, 6);
                $rem = $balls % 6;
                return $rem > 0 ? "{$ov}.{$rem}" : (string) $ov;
            }

            if ($balls === 0) {
                return (string) $ov;
            }

            return "{$ov}.{$balls}";
        }

        return $str;
    }

    public static function normalizeScoreString(?string $scoreStr): ?string
    {
        if ($scoreStr === null || $scoreStr === '') {
            return $scoreStr;
        }

        return preg_replace_callback('/\((\d+)\.(\d+)(\s*(?:ov(?:ers?)?)?)\)/i', function ($matches) {
            $ov = (int) $matches[1];
            $balls = (int) $matches[2];
            if ($balls >= 6) {
                $ov += intdiv($balls, 6);
                $balls = $balls % 6;
            }
            $oStr = $balls > 0 ? "{$ov}.{$balls}" : (string) $ov;
            return "({$oStr}{$matches[3]})";
        }, $scoreStr);
    }

    protected function get(string $endpoint, array $params = [], int $ttl = 0, string $cacheKey = ''): mixed
    {
        $cKey = $cacheKey ?: $this->cacheKey(md5($endpoint . serialize($params)));
        $backupKey = "{$cKey}_backup";

        if ($ttl > 0) {
            $cached = Cache::get($cKey);
            if ($cached !== null) {
                return $cached;
            }
        }

        $result = $this->doRequest($endpoint, $params);
        $isError = !is_array($result) || isset($result['error']) || (($result['status'] ?? '') === 'failure');

        // If CricAPI says endpoint is paid/unavailable, cache that notice briefly so we don't burn daily hits
        if (!$isError) {
            if ($ttl > 0) {
                Cache::put($cKey, $result, $ttl);
                Cache::put($backupKey, $result, now()->addHours(24));
            }
            return $result;
        }

        if ($ttl > 0) {
            $backup = Cache::get($backupKey);
            if (is_array($backup) && !empty($backup['data'])) {
                Cache::put($cKey, $backup, 120);
                return $backup;
            }
            // Only cache explicit API quota/auth errors briefly (60s); never cache transient timeouts so next request can recover immediately
            $errMsg = strtolower((string) ($result['error'] ?? $result['reason'] ?? ''));
            $isQuotaOrAuth = str_contains($errMsg, 'exceeded') || str_contains($errMsg, 'limit') || str_contains($errMsg, 'invalid') || str_contains($errMsg, 'blocked');
            if ($isQuotaOrAuth) {
                Cache::put($cKey, $result, 60);
            }
        }

        return $result;
    }

    protected function recordApiHit(string $provider, string $endpoint): void
    {
        $date = now()->utc()->toDateString();
        $ttl = now()->addDays(14);
        $base = $this->cacheKey("api_hits_{$date}");
        $cleanEndpoint = trim(strtok($endpoint, '?') ?: $endpoint, '/');

        foreach ([
            "{$base}_total",
            "{$base}_{$provider}",
            "{$base}_ep_{$provider}_" . md5($cleanEndpoint),
        ] as $key) {
            if (!Cache::has($key)) {
                Cache::add($key, 0, $ttl);
            }
            Cache::increment($key);
        }

        $endpointsKey = "{$base}_endpoints";
        $endpoints = Cache::get($endpointsKey, []);
        $epTag = "{$provider}:/{$cleanEndpoint}";
        if (!in_array($epTag, $endpoints, true)) {
            $endpoints[] = $epTag;
            Cache::put($endpointsKey, $endpoints, $ttl);
        }

        Cache::put("{$base}_meta", [
            'last_hit_at' => now()->utc()->toIso8601String(),
            'last_provider' => $provider,
            'last_endpoint' => "/{$cleanEndpoint}",
        ], $ttl);
    }

    public function getApiStats(?string $date = null): array
    {
        $targetDate = ($date && preg_match('/^\d{4}-\d{2}-\d{2}$/', $date))
            ? $date
            : now()->utc()->toDateString();

        $readDay = function (string $day): array {
            $base = $this->cacheKey("api_hits_{$day}");
            $endpoints = [];
            foreach (Cache::get("{$base}_endpoints", []) as $epTag) {
                [$prov, $path] = array_pad(explode(':', $epTag, 2), 2, '');
                $clean = ltrim($path, '/');
                $endpoints[$epTag] = (int) Cache::get("{$base}_ep_{$prov}_" . md5($clean), 0);
            }
            arsort($endpoints);

            return [
                'date' => $day,
                'total' => (int) Cache::get("{$base}_total", 0),
                'local' => (int) Cache::get("{$base}_local", 0),
                'cricapi' => (int) Cache::get("{$base}_cricapi", 0),
                'endpoints' => $endpoints,
                'meta' => Cache::get("{$base}_meta"),
            ];
        };

        $recent = [];
        for ($i = 0; $i < 7; $i++) {
            $d = now()->utc()->subDays($i)->toDateString();
            $dayBase = $this->cacheKey("api_hits_{$d}");
            $recent[] = [
                'date' => $d,
                'total' => (int) Cache::get("{$dayBase}_total", 0),
                'local' => (int) Cache::get("{$dayBase}_local", 0),
                'cricapi' => (int) Cache::get("{$dayBase}_cricapi", 0),
            ];
        }

        return [
            'provider' => $this->provider,
            'cricapi_configured' => !empty($this->apiKey),
            'timezone' => 'UTC',
            'stats' => $readDay($targetDate),
            'last_7_days' => $recent,
        ];
    }

    protected function doRequest(string $endpoint, array $params = []): mixed
    {
        // 1. Try local service first if provider is local
        if ($this->provider === 'local') {
            try {
                $url = "{$this->localUrl}/" . ltrim($endpoint, '/');
                $this->recordApiHit('local', $endpoint);
                $response = Http::timeout(4)
                    ->connectTimeout(1)
                    ->withHeaders(['Accept' => 'application/json'])
                    ->get($url, $params);

                if ($response->successful()) {
                    return $response->json();
                }
            } catch (\Throwable $e) {
                // Local request failed, fall through to fallback or return error
            }
        }

        // 2. CricAPI fallback if API key is set (with shared circuit-breaker so burst blocks can expire)
        if (!empty($this->apiKey)) {
            $blockedUntil = (int) (Cache::get('cricapi_blocked_until') ?: 0);
            if (!$blockedUntil) {
                try {
                    $blockedUntil = (int) (Cache::store('database')->get('cricapi_blocked_until') ?: 0);
                } catch (\Throwable $e) {
                    $blockedUntil = 0;
                }
            }
            if ($blockedUntil > time()) {
                return ['error' => 'CricAPI cooldown active'];
            }

            // Never spend CricAPI quota on search/social bots (serve cached DB snapshots instead)
            if (self::isCrawlerRequest()) {
                return ['error' => 'CricAPI skipped for crawler'];
            }

            // Global daily quota protection (Free plan = 100 hits/day; reserve last hits & hard stop at 95)
            $dailyKey = 'cricapi_daily_hits_' . gmdate('Ymd');
            $dailyHits = (int) Cache::get($dailyKey, 0);
            try {
                $dbDailyHits = (int) Cache::store('database')->get($dailyKey, 0);
                $dailyHits = max($dailyHits, $dbDailyHits);
            } catch (\Throwable $e) {}

            $softCap = ($endpoint === 'currentMatches') ? 95 : 85;
            if ($dailyHits >= $softCap) {
                return ['error' => 'Daily CricAPI safety cap reached'];
            }

            // Global burst protection: max 8 CricAPI requests per minute so crawlers/users never trigger 15-min IP ban
            $burstKey = $this->cacheKey('cricapi_min_bucket_' . gmdate('YmdHi'));
            $burstCount = (int) Cache::get($burstKey, 0);
            if ($burstCount >= 8) {
                return ['error' => 'CricAPI local burst guard active'];
            }
            if (!Cache::has($burstKey)) {
                Cache::add($burstKey, 0, 90);
            }
            Cache::increment($burstKey);

            // Track daily usage in both file & shared PostgreSQL DB cache BEFORE hitting CricAPI
            Cache::put($dailyKey, $dailyHits + 1, 86400);
            try {
                Cache::store('database')->put($dailyKey, $dailyHits + 1, 86400);
            } catch (\Throwable $e) {}

            try {
                $this->recordApiHit('cricapi', $endpoint);
                $response = Http::timeout(15)
                    ->connectTimeout(5)
                    ->withHeaders([
                        'Accept' => 'application/json',
                        'User-Agent' => 'CricApp/1.0 (+https://www.cricapp.in)',
                    ])
                    ->get("{$this->baseUrl}/{$endpoint}", array_merge($params, ['apikey' => $this->apiKey]));

                if ($response->successful()) {
                    $json = $response->json();
                    if (is_array($json) && (($json['status'] ?? '') === 'failure')) {
                        $reason = (string) ($json['reason'] ?? 'CricAPI request failed');
                        $reasonLower = strtolower($reason);
                        if (str_contains($reasonLower, 'blocked') || str_contains($reasonLower, 'exceeded') || str_contains($reasonLower, 'limit')) {
                            $this->markCricApiBlocked($reason);
                        }
                        return ['error' => $reason];
                    }
                    return $json;
                }

                if ($response->status() === 429) {
                    $this->markCricApiBlocked('HTTP 429 rate limit exceeded');
                    return ['error' => 'API rate limit exceeded. Please try again later.'];
                }

                return ['error' => "API error: {$response->status()} {$response->body()}"];
            } catch (\Throwable $e) {
                return ['error' => 'Failed to fetch data: ' . $e->getMessage()];
            }
        }

        return ['error' => 'Live Cricket Service unavailable'];
    }

    protected function markCricApiBlocked(string $reason): void
    {
        $ttl = 300;
        if (preg_match('/blocked\s+for\s+(\d+)\s*min/i', $reason, $m)) {
            $ttl = max(300, (((int) $m[1]) + 1) * 60); // e.g. "Blocked for 15 minutes" -> 960s (16 min)
        } elseif (str_contains(strtolower($reason), 'blocked')) {
            $ttl = 960;
        }
        $until = time() + $ttl;
        Cache::put('cricapi_blocked_until', $until, $ttl);
        try {
            Cache::store('database')->put('cricapi_blocked_until', $until, $ttl);
        } catch (\Throwable $e) {
            // ignore DB write failure
        }
    }

    public function getCurrentMatches(bool $forceRefresh = false): array
    {
        $cacheKey = $this->cacheKey('local_current_matches');
        $staleKey = $cacheKey . '_stale';
        if ($forceRefresh) {
            // Enforce strict 15-minute cooldown whenever CricAPI is the active/fallback source
            $cooldownKey = $this->cacheKey('cricapi_manual_refresh_cooldown');
            if ($this->provider === 'local' && !Cache::has($this->cacheKey('cricbuzz_unavailable_recent'))) {
                Cache::forget($cacheKey);
            } elseif (!Cache::has($cooldownKey)) {
                Cache::put($cooldownKey, true, max(900, (int) config('services.cricket.refresh_cooldown', 900)));
                Cache::forget($cacheKey);
                foreach (['cricapi_current_matches', 'cricapi_current_matches_p0', 'cricapi_current_matches_p25', 'cricapi_current_matches_p50', 'cricapi_current_matches_p75'] as $ck) {
                    Cache::forget($this->cacheKey($ck));
                }
                try {
                    Cache::store('database')->forget('cricket_db_shared_current_matches_v1');
                } catch (\Throwable $e) {}
            }
        }

        $cached = Cache::get($cacheKey);
        if ($cached && !empty($cached)) {
            return self::sortMatchesByPriority(self::sanitizeStaleExternalMatches($cached));
        }

        if (!$forceRefresh) {
            $dbSnap = \App\Models\CricketSnapshot::getSnapshot('matches:current');
            if ($dbSnap && $dbSnap->isFresh($this->currentMatchesTtl) && is_array($dbSnap->payload) && !empty($dbSnap->payload)) {
                $sorted = self::sortMatchesByPriority(self::sanitizeStaleExternalMatches($dbSnap->payload));
                $putTtl = $this->provider === 'local' ? 30 : $this->currentMatchesTtl;
                Cache::put($cacheKey, $sorted, $putTtl);
                Cache::put($staleKey, $sorted, now()->addHours(24));
                return $sorted;
            }
        }

        try {
            $fresh = null;
            $usedCricApi = false;
            if ($this->provider === 'local' && !Cache::has($this->cacheKey('cricbuzz_unavailable_recent'))) {
                try {
                    $this->recordApiHit('local', 'matches');
                    $response = Http::timeout(3)->connectTimeout(1)->get("{$this->localUrl}/matches");
                    if ($response->successful()) {
                        $raw = $response->json();
                        if ($raw && isset($raw['data']) && is_array($raw['data']) && !empty($raw['data'])) {
                            $fresh = $this->normalizeMatches($raw);
                        }
                    }
                } catch (\Throwable $e) {
                    // ignore and try fallback
                }

                if (empty($fresh)) {
                    // Direct PHP Cricbuzz scraper fallback (local provider mode only)
                    try {
                        $direct = $this->scrapeCricbuzzCurrentMatchesDirectly();
                        if (!empty($direct)) {
                            $fresh = $this->normalizeMatches(['data' => $direct]);
                        }
                    } catch (\Throwable $e) {
                        // ignore
                    }
                }

                if (empty($fresh)) {
                    // Avoid wasting 8s per request on Cricbuzz while blocked on cloud IP
                    Cache::put($this->cacheKey('cricbuzz_unavailable_recent'), true, 300);
                }
            }

            if (empty($fresh)) {
                // CricAPI provider or fallback: strictly 15-min+ shared DB cache
                $usedCricApi = true;
                $fresh = $this->fetchCricApiCurrentMatchesAll();
            }

            if (!empty($fresh)) {
                $fresh = self::sortMatchesByPriority($fresh);
                $putTtl = $usedCricApi ? $this->cricApiMatchesTtl : 30;
                Cache::put($cacheKey, $fresh, $putTtl);
                Cache::put($staleKey, $fresh, now()->addHours(24)); // 24-hour fallback
                \App\Models\CricketSnapshot::saveSnapshot('matches:current', 'matches', null, $fresh, $this->provider, false);
                try {
                    Cache::store('database')->put('cricket_db_matches_backup_v1', $fresh, now()->addDays(2));
                } catch (\Throwable $e) {
                    // ignore DB cache backup failure
                }
                return $fresh;
            }
        } catch (\Throwable $e) {
            // ignore
        }

        // Return stale cache if available
        $stale = Cache::get($staleKey);
        if ($stale && !empty($stale)) {
            return self::sortMatchesByPriority(self::sanitizeStaleExternalMatches($stale));
        }

        // Return persistent DB snapshot if container filesystem cache was wiped or API failed
        $dbSnap = \App\Models\CricketSnapshot::getSnapshot('matches:current');
        if ($dbSnap && is_array($dbSnap->payload) && !empty($dbSnap->payload)) {
            $sorted = self::sortMatchesByPriority(self::sanitizeStaleExternalMatches($dbSnap->payload));
            Cache::put($staleKey, $sorted, now()->addHours(12));
            return $sorted;
        }

        // Return legacy DB cache backup if snapshot table has no row yet
        try {
            $dbBackup = Cache::store('database')->get('cricket_db_matches_backup_v1');
            if (is_array($dbBackup) && !empty($dbBackup)) {
                $sorted = self::sortMatchesByPriority(self::sanitizeStaleExternalMatches($dbBackup));
                Cache::put($staleKey, $sorted, now()->addHours(12));
                return $sorted;
            }
        } catch (\Throwable $e) {
            // ignore
        }

        return [];
    }

    public function isLocalProvider(): bool
    {
        return $this->provider === 'local';
    }

    /**
     * Fetch currentMatches across paginated CricAPI offsets (offset=0, 25, 50, up to 75)
     * with shared DB caching so staging/prod don't double-hit CricAPI or trigger burst blocks.
     */
    protected function fetchCricApiCurrentMatchesAll(): array
    {
        try {
            $shared = Cache::store('database')->get('cricket_db_shared_current_matches_v1');
            if (is_array($shared) && !empty($shared)) {
                return $shared;
            }
        } catch (\Throwable $e) {
            // ignore DB read failure
        }

        // Stampede lock: if another worker/request is currently refreshing CricAPI, return DB backup immediately
        $lockAcquired = false;
        try {
            $lockAcquired = Cache::store('database')->add('cricapi_fetch_lock_v2', 1, 30);
            if (!$lockAcquired) {
                $backup = Cache::store('database')->get('cricket_db_matches_backup_v1');
                if (is_array($backup) && !empty($backup)) {
                    return $backup;
                }
            }
        } catch (\Throwable $e) {}

        $page0 = $this->get('currentMatches', ['offset' => 0], $this->cricApiMatchesTtl, $this->cacheKey('cricapi_current_matches_p0'));
        if (!is_array($page0) || isset($page0['error']) || ($page0['status'] ?? '') === 'failure') {
            return [];
        }

        $firstRows = is_array($page0['data'] ?? null) ? $page0['data'] : [];
        if (empty($firstRows)) {
            return [];
        }

        $byId = [];
        foreach ($firstRows as $row) {
            $id = (string) ($row['id'] ?? md5(json_encode($row)));
            $byId[$id] = $row;
        }

        $totalRows = (int) ($page0['info']['totalRows'] ?? count($firstRows));
        if ($totalRows > 25 && count($firstRows) >= 25) {
            $maxOffset = min($totalRows, 75); // cap to at most 3 pages (0, 25, 50)
            for ($offset = 25; $offset < $maxOffset; $offset += 25) {
                usleep(350000); // 350ms pacing to avoid CricAPI per-second burst block
                $page = $this->get(
                    'currentMatches',
                    ['offset' => $offset],
                    $this->cricApiMatchesTtl,
                    $this->cacheKey("cricapi_current_matches_p{$offset}")
                );
                if (!is_array($page) || isset($page['error']) || ($page['status'] ?? '') === 'failure') {
                    break;
                }
                $rows = is_array($page['data'] ?? null) ? $page['data'] : [];
                if (empty($rows)) {
                    break;
                }
                foreach ($rows as $row) {
                    $id = (string) ($row['id'] ?? md5(json_encode($row)));
                    if (!isset($byId[$id])) {
                        $byId[$id] = $row;
                    }
                }
                if (count($rows) < 25) {
                    break;
                }
            }
        }

        $normalized = $this->normalizeMatches(['data' => array_values($byId)]);
        if (!empty($normalized)) {
            // 15 min when 1 page (totalRows <= 25), 30 min when multi-page (> 25) to stay under 100 hits/day
            $sharedTtl = ($totalRows > 25) ? max(1800, $this->cricApiMatchesTtl) : $this->cricApiMatchesTtl;
            try {
                Cache::store('database')->put('cricket_db_shared_current_matches_v1', $normalized, $sharedTtl);
            } catch (\Throwable $e) {
                // ignore
            }
        }
        if ($lockAcquired) {
            try {
                Cache::store('database')->forget('cricapi_fetch_lock_v2');
            } catch (\Throwable $e) {}
        }

        return $normalized;
    }

    /**
     * Rank matches so senior International matches always appear first,
     * followed by Women's/Associate International, major T20 leagues, then Domestic (Ranji/Vijay Hazare/Softball).
     */
    public static function matchPriorityRank(array $m): int
    {
        if (!empty($m['is_local']) || str_starts_with((string) ($m['id'] ?? ''), 'local_')) {
            return 0;
        }

        $name = strtolower((string) ($m['name'] ?? ''));
        $series = strtolower((string) ($m['series'] ?? $m['series_name'] ?? ''));
        $teams = strtolower(implode(' | ', array_map('strval', $m['teams'] ?? [])));
        $haystack = "{$name} | {$series} | {$teams}";

        // Domestic / Softball / Amateur leagues always go AFTER international & franchise leagues
        $amateurMarkers = ['softball', 'tape ball', 'tennis ball', 'corporate', 'club cricket', 'district', 'inter-university'];
        foreach ($amateurMarkers as $marker) {
            if (str_contains($haystack, $marker)) {
                return 5;
            }
        }

        $domesticMarkers = [
            'ranji trophy', 'vijay hazare', 'syed mushtaq ali', 'duleep trophy', 'irani cup', 'deodhar trophy',
            'csa four-day', 'sheffield shield', 'plunket shield', 'ford trophy', 'county championship',
            'one-day cup', 'metro bank', 'vitality blast', 'ck nayudu', 'cooch behar', 'senior women',
        ];
        foreach ($domesticMarkers as $marker) {
            if (str_contains($haystack, $marker)) {
                return 4;
            }
        }

        // Major T20 franchise leagues
        $leagueMarkers = [
            'indian premier league', 'ipl', "women's premier league", 'wpl', 'big bash', 'bbl',
            'pakistan super league', 'psl', 'sa20', 'ilt20', 'caribbean premier league', 'cpl',
            'super smash', 'the hundred', 'major league cricket', 'mlc', 'bangladesh premier league', 'bpl',
            'lanka premier league', 'lpl',
        ];
        foreach ($leagueMarkers as $marker) {
            if (preg_match('/\b' . preg_quote($marker, '/') . '\b/i', $haystack)) {
                return 3;
            }
        }

        $fullMembers = [
            'india', 'australia', 'england', 'south africa', 'new zealand', 'pakistan',
            'sri lanka', 'west indies', 'bangladesh', 'afghanistan', 'ireland', 'zimbabwe',
        ];
        $matchedFullMembers = 0;
        foreach ($fullMembers as $country) {
            if (preg_match('/\b' . preg_quote($country, '/') . '\b/i', $name) || preg_match('/\b' . preg_quote($country, '/') . '\b/i', $teams)) {
                $matchedFullMembers++;
            }
        }

        $isWomenOrYouth = preg_match('/\b(women|u19|u-19|under-19|emerging|a tour|india a|england lions)\b/i', $haystack) === 1;
        $isInternationalEvent = str_contains($series, 'tour of') || str_contains($name, 'tour of')
            || preg_match('/\b(icc|world cup|champions trophy|world test championship|ashes|border-gavaskar|asia cup|tri-series|t20i|odi)\b/i', $haystack) === 1;

        if ($matchedFullMembers >= 2 && !$isWomenOrYouth) {
            return 0; // Senior Full-Member Bilateral / ICC Men's International (e.g. SA vs ENG, AUS vs NZ, IND vs SL)
        }
        if ($matchedFullMembers >= 1 && $isInternationalEvent && !$isWomenOrYouth) {
            return 0;
        }
        if ($matchedFullMembers >= 2 || ($isInternationalEvent && !$isWomenOrYouth)) {
            return 1; // Women's Full-Member International
        }
        if ($isInternationalEvent || $isWomenOrYouth) {
            return 2; // Associate / U19 International
        }

        return 4;
    }

    public static function sortMatchesByPriority(array $matches): array
    {
        usort($matches, function (array $a, array $b) {
            $pa = self::matchPriorityRank($a);
            $pb = self::matchPriorityRank($b);
            if ($pa !== $pb) {
                return $pa <=> $pb;
            }
            $ta = strtotime((string) ($a['dateTimeGMT'] ?? '')) ?: 0;
            $tb = strtotime((string) ($b['dateTimeGMT'] ?? '')) ?: 0;
            return $tb <=> $ta;
        });

        return $matches;
    }

    public function getUpcomingMatches(): array
    {
        $all = $this->getCurrentMatches();
        $upcoming = collect($all)->where('status', 'scheduled')->values()->toArray();
        if (!empty($upcoming)) {
            return $upcoming;
        }

        try {
            $shared = Cache::store('database')->get('cricket_db_shared_upcoming_v1');
            if (is_array($shared)) {
                return $shared;
            }
        } catch (\Throwable $e) {}

        try {
            $raw = $this->get('matches', ['offset' => 0], max(1800, $this->cricApiMatchesTtl), $this->cacheKey('all_matches'));
            if (!empty($raw) && !isset($raw['error'])) {
                $matches = $this->normalizeMatches($raw);
                $scheduled = collect($matches)->where('status', 'scheduled')->values()->toArray();
                try {
                    Cache::store('database')->put('cricket_db_shared_upcoming_v1', $scheduled, max(1800, $this->cricApiMatchesTtl));
                } catch (\Throwable $e) {}
                return $scheduled;
            }
        } catch (\Throwable $e) {
            // ignore
        }

        return [];
    }

    public function getPointsTable(?string $seriesId = null, ?string $seriesName = null): array
    {
        $cacheKey = $this->cacheKey('points_table_' . md5(($seriesId ?? '') . '_' . ($seriesName ?? '')));
        return Cache::remember($cacheKey, 120, function () use ($seriesId, $seriesName) {
            // 0. If seriesId is missing, resolve it from current matches
            if (!$seriesId && $seriesName) {
                $norm = strtolower(trim($seriesName));
                foreach ($this->getCurrentMatches() as $m) {
                    $s1 = strtolower(trim($m['series'] ?? ''));
                    $s2 = strtolower(trim($m['series_name'] ?? ''));
                    if (!empty($m['series_id']) && ($s1 === $norm || $s2 === $norm || str_contains($s1, $norm) || str_contains($norm, $s1))) {
                        $seriesId = (string) $m['series_id'];
                        break;
                    }
                }
            }

            if ($this->provider === 'local') {
                // 1. Direct high-fidelity Cricbuzz points table scraper (contains full Pool/Group breakdown: Group A, B, C, D)
                if ($seriesId && is_numeric($seriesId)) {
                    $direct = $this->scrapeCricbuzzPointsTableDirectly($seriesId, $seriesName);
                    if (!empty($direct) && !empty($direct['groups'])) {
                        return $direct;
                    }
                }

                // 2. Try local score engine
                try {
                    $params = array_filter(['series_id' => $seriesId, 'series_name' => $seriesName]);
                    $url = "{$this->localUrl}/points-table";
                    $response = Http::timeout(8)->get($url, $params);
                    if ($response->successful()) {
                        $json = $response->json();
                        if (!empty($json['groups'])) {
                            return $json;
                        }
                    }
                } catch (\Throwable $e) {
                    // fall through
                }
            }

            // 3. Try CricAPI if series_id is available (routed through circuit-breaker & burst guard)
            if ($seriesId && !empty($this->apiKey)) {
                try {
                    $json = $this->get('series_points', ['id' => $seriesId], 1800, $this->cacheKey("series_points_{$seriesId}"));
                    if (is_array($json) && !isset($json['error']) && !empty($json['data'])) {
                        return [
                            'status' => 'success',
                            'title' => $seriesName ?? 'Tournament Standings',
                            'groups' => [
                                [
                                    'groupName' => 'Standings',
                                    'teams' => $json['data']
                                ]
                            ]
                        ];
                    }
                } catch (\Throwable $e) {}
            }

            return ['status' => 'error', 'message' => 'No points table found', 'groups' => []];
        });
    }

    /**
     * Direct scraper for Cricbuzz tournament points tables with complete Pool/Group organization.
     */
    public function scrapeCricbuzzPointsTableDirectly(string $seriesId, ?string $seriesName = null): ?array
    {
        try {
            $headers = [
                'User-Agent' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/122.0.0.0 Safari/537.36',
                'Accept' => 'text/html,application/xhtml+xml,application/xml;q=0.9,*/*;q=0.8',
                'Accept-Language' => 'en-US,en;q=0.9',
            ];

            $url = "https://www.cricbuzz.com/cricket-series/{$seriesId}/series/points-table";
            $resp = Http::withHeaders($headers)->timeout(8)->get($url);
            if (!$resp->successful()) return null;
            $html = $resp->body();

            $p = strpos($html, 'pointsTable\":[');
            if ($p === false) $p = strpos($html, 'pointsTable":[');
            if ($p === false) return null;

            $arrStart = strpos($html, '[', $p);
            if ($arrStart === false) return null;

            $depth = 0; $arrEnd = -1; $len = strlen($html);
            for ($i = $arrStart; $i < min($len, $arrStart + 400000); $i++) {
                if ($html[$i] === '[') $depth++;
                elseif ($html[$i] === ']') { $depth--; if ($depth === 0) { $arrEnd = $i; break; } }
            }
            if ($arrEnd === -1) return null;

            $raw = substr($html, $arrStart, $arrEnd - $arrStart + 1);
            $rawGroups = json_decode(stripslashes($raw), true);
            if (!is_array($rawGroups) || empty($rawGroups)) return null;

            $groups = [];
            foreach ($rawGroups as $g) {
                $gName = $g['groupName'] ?? 'Standings';
                $teams = [];
                foreach ($g['pointsTableInfo'] ?? [] as $t) {
                    $teamName = $t['teamFullName'] ?? $t['teamName'] ?? 'Team';
                    $teams[] = [
                        'team' => $teamName,
                        'name' => $teamName,
                        'code' => $t['teamName'] ?? '',
                        'p' => (int)($t['matchesPlayed'] ?? 0),
                        'w' => (int)($t['matchesWon'] ?? 0),
                        'l' => (int)($t['matchesLost'] ?? 0),
                        'nr' => (int)(($t['matchesTied'] ?? 0) + ($t['noRes'] ?? 0) + ($t['matchesDrawn'] ?? 0)),
                        'pts' => (int)($t['points'] ?? 0),
                        'nrr' => (string)($t['nrr'] ?? '0.000'),
                        'form' => $t['form'] ?? [],
                    ];
                }
                $groups[] = [
                    'groupName' => $gName,
                    'teams' => $teams,
                ];
            }

            // Natural sort: Elite Group A, Elite Group B, Elite Group C, Elite Group D
            usort($groups, fn($a, $b) => strnatcasecmp($a['groupName'], $b['groupName']));

            return [
                'status' => 'success',
                'title' => $seriesName ?? 'Tournament Standings',
                'groups' => $groups,
            ];
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('scrapeCricbuzzPointsTableDirectly error: ' . $e->getMessage());
            return null;
        }
    }

    public function getSeriesSchedule(?string $seriesId = null, ?string $seriesName = null): array
    {
        $cacheKey = $this->cacheKey('series_schedule_' . md5(($seriesId ?? '') . '_' . ($seriesName ?? '')));
        return Cache::remember($cacheKey, 120, function () use ($seriesId, $seriesName) {
            // 0. If seriesId is missing, resolve it from current matches
            if (!$seriesId && $seriesName) {
                $norm = strtolower(trim($seriesName));
                foreach ($this->getCurrentMatches() as $m) {
                    $s1 = strtolower(trim($m['series'] ?? ''));
                    $s2 = strtolower(trim($m['series_name'] ?? ''));
                    if (!empty($m['series_id']) && ($s1 === $norm || $s2 === $norm || str_contains($s1, $norm) || str_contains($norm, $s1))) {
                        $seriesId = (string) $m['series_id'];
                        break;
                    }
                }
            }

            if ($this->provider === 'local' && $seriesId && is_numeric($seriesId)) {
                $scraped = $this->scrapeCricbuzzSeriesMatchesDirectly($seriesId, $seriesName);
                if (!empty($scraped) && !empty($scraped['matches'])) {
                    return $scraped;
                }
            }

            // 2. Fallback: filter matches from getCurrentMatches()
            $matches = [];
            $norm = strtolower(trim($seriesName ?? ''));
            foreach ($this->getCurrentMatches() as $m) {
                $s1 = strtolower(trim($m['series'] ?? ''));
                $s2 = strtolower(trim($m['series_name'] ?? ''));
                $sId = (string) ($m['series_id'] ?? '');
                if (($seriesId && $sId === (string) $seriesId) || ($norm && ($s1 === $norm || $s2 === $norm || str_contains($s1, $norm) || str_contains($norm, $s1)))) {
                    $matches[] = [
                        'id' => (string) ($m['id'] ?? ''),
                        'name' => (string) ($m['name'] ?? ''),
                        'matchDesc' => (string) ($m['match_desc'] ?? $m['matchType'] ?? ''),
                        'matchFormat' => (string) ($m['matchType'] ?? 'T20'),
                        'status' => (string) ($m['status'] ?? 'scheduled'),
                        'status_text' => (string) ($m['status_text'] ?? ''),
                        'venue' => (string) ($m['venue'] ?? ''),
                        'dateTimeGMT' => (string) ($m['dateTimeGMT'] ?? ''),
                        'teams' => $m['teams'] ?? [],
                        'team1' => ['name' => $m['teams'][0] ?? 'Team 1', 'short_name' => $m['team1_short'] ?? 'T1'],
                        'team2' => ['name' => $m['teams'][1] ?? 'Team 2', 'short_name' => $m['team2_short'] ?? 'T2'],
                        'score' => $m['score'] ?? [],
                        'series_id' => $sId,
                        'series_name' => $m['series_name'] ?? $m['series'] ?? $seriesName,
                    ];
                }
            }

            $upcoming = array_values(array_filter($matches, fn($m) => $m['status'] === 'scheduled'));
            $live = array_values(array_filter($matches, fn($m) => $m['status'] === 'live'));
            $completed = array_values(array_filter($matches, fn($m) => $m['status'] === 'completed'));

            return [
                'status' => 'success',
                'title' => $seriesName ?? 'Series Schedule',
                'series_id' => $seriesId,
                'matches' => $matches,
                'upcoming' => $upcoming,
                'live' => $live,
                'completed' => $completed,
            ];
        });
    }

    /**
     * Scrape Cricbuzz series fixtures/matches directly.
     */
    public function scrapeCricbuzzSeriesMatchesDirectly(string $seriesId, ?string $seriesName = null): ?array
    {
        try {
            $headers = [
                'User-Agent' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/122.0.0.0 Safari/537.36',
                'Accept' => 'text/html,application/xhtml+xml,application/xml;q=0.9,*/*;q=0.8',
                'Accept-Language' => 'en-US,en;q=0.9',
            ];

            $url = "https://www.cricbuzz.com/cricket-series/{$seriesId}/series/matches";
            $resp = Http::withHeaders($headers)->timeout(8)->get($url);
            if (!$resp->successful()) return null;
            $html = $resp->body();

            $p = strpos($html, 'typeMatches');
            if ($p === false) return null;

            $arrStart = strpos($html, '[', $p);
            if ($arrStart === false) return null;

            $depth = 0; $arrEnd = -1; $len = strlen($html);
            for ($i = $arrStart; $i < min($len, $arrStart + 400000); $i++) {
                if ($html[$i] === '[') $depth++;
                elseif ($html[$i] === ']') { $depth--; if ($depth === 0) { $arrEnd = $i; break; } }
            }
            if ($arrEnd === -1) return null;

            $raw = substr($html, $arrStart, $arrEnd - $arrStart + 1);
            $data = json_decode(stripslashes($raw), true);
            if (!is_array($data)) return null;

            $resolvedTitle = $seriesName;
            $targetMatches = [];
            $allOtherMatches = [];

            foreach ($data as $g) {
                foreach ($g['seriesMatches'] ?? [] as $sm) {
                    $w = $sm['seriesAdWrapper'] ?? $sm;
                    $sId = (string)($w['seriesId'] ?? '');
                    $sName = (string)($w['seriesName'] ?? '');
                    $isTarget = ($sId === (string)$seriesId) || ($seriesName && (
                        strcasecmp($sName, $seriesName) === 0 ||
                        str_contains(strtolower($sName), strtolower($seriesName)) ||
                        str_contains(strtolower($seriesName), strtolower($sName))
                    ));

                    if ($isTarget && !$resolvedTitle) {
                        $resolvedTitle = $sName;
                    }

                    foreach ($w['matches'] ?? [] as $m) {
                        $info = $m['matchInfo'] ?? [];
                        $mId = (string)($info['matchId'] ?? '');
                        if (!$mId) continue;

                        $t1 = $info['team1']['teamName'] ?? 'Team 1';
                        $t2 = $info['team2']['teamName'] ?? 'Team 2';
                        $t1Short = $info['team1']['teamSName'] ?? $t1;
                        $t2Short = $info['team2']['teamSName'] ?? $t2;
                        $mDesc = $info['matchDesc'] ?? '';
                        $mFormat = strtoupper($info['matchFormat'] ?? 'T20');
                        $state = (string)($info['state'] ?? '');
                        $statusText = (string)($info['status'] ?? $state);
                        $venueGround = $info['venueInfo']['ground'] ?? '';
                        $venueCity = $info['venueInfo']['city'] ?? '';
                        $venue = trim("{$venueGround}, {$venueCity}", ', ');

                        $startDateMs = isset($info['startDate']) ? (int)$info['startDate'] : null;
                        $dateTimeGMT = $startDateMs ? date('Y-m-d\TH:i:s\Z', (int)($startDateMs / 1000)) : '';
                        $dateStr = $startDateMs ? date('M d, Y', (int)($startDateMs / 1000)) : '';
                        $timeStr = $startDateMs ? date('h:i A', (int)($startDateMs / 1000)) : '';

                        $stLower = strtolower($statusText);
                        $stateLower = strtolower($state);
                        $isCompleted = $stateLower === 'complete' || str_contains($stLower, 'won by') || str_contains($stLower, 'beat') || str_contains($stLower, 'won ') || str_contains($stLower, 'tied') || str_contains($stLower, 'drawn');
                        $isUpcoming = in_array($stateLower, ['preview', 'upcoming', 'scheduled']) || str_contains($stLower, 'starts at');
                        $isLive = !$isCompleted && !$isUpcoming;

                        $status = $isCompleted ? 'completed' : ($isLive ? 'live' : 'scheduled');

                        $scores = [];
                        $mScore = $m['matchScore'] ?? null;
                        if ($mScore && is_array($mScore)) {
                            foreach ([['team1Score', $t1], ['team2Score', $t2]] as $tp) {
                                $tKey = $tp[0]; $tName = $tp[1];
                                $tData = $mScore[$tKey] ?? null;
                                if (!$tData || !is_array($tData)) continue;
                                foreach (['inngs1', 'inngs2'] as $inngKey) {
                                    $inn = $tData[$inngKey] ?? null;
                                    if (!$inn || !is_array($inn)) continue;
                                    $r = (int)($inn['runs'] ?? 0);
                                    $w = !empty($inn['isAllOut']) ? 10 : (int)($inn['wickets'] ?? 0);
                                    $o = self::normalizeCricketOvers($inn['overs'] ?? '0') ?? (string)($inn['overs'] ?? '0');
                                    $scores[] = [
                                        'inning' => ($inngKey === 'inngs1') ? "{$tName} Inning 1" : "{$tName} Inning 2",
                                        'batting_team' => $tName,
                                        'runs' => $r, 'r' => $r, 'wickets' => $w, 'w' => $w, 'overs' => $o, 'o' => $o,
                                        'display_score' => "{$r}/{$w}"
                                    ];
                                }
                            }
                        }

                        $item = [
                            'id' => $mId,
                            'name' => "{$t1} vs {$t2}",
                            'matchDesc' => $mDesc,
                            'matchFormat' => $mFormat,
                            'status' => $status,
                            'status_text' => $statusText,
                            'venue' => $venue,
                            'startDateMs' => $startDateMs,
                            'dateTimeGMT' => $dateTimeGMT,
                            'dateStr' => $dateStr,
                            'timeStr' => $timeStr,
                            'teams' => [$t1, $t2],
                            'team1' => ['name' => $t1, 'short_name' => $t1Short],
                            'team2' => ['name' => $t2, 'short_name' => $t2Short],
                            'score' => $scores,
                            'series_id' => $sId,
                            'series_name' => $sName,
                        ];

                        if ($isTarget) {
                            $targetMatches[] = $item;
                        } else {
                            $allOtherMatches[] = $item;
                        }
                    }
                }
            }

            $chosenMatches = !empty($targetMatches) ? $targetMatches : $allOtherMatches;
            if (empty($chosenMatches)) return null;

            // Sort matches chronologically
            usort($chosenMatches, fn($a, $b) => ($a['startDateMs'] ?? 0) <=> ($b['startDateMs'] ?? 0));

            $upcoming = array_values(array_filter($chosenMatches, fn($m) => $m['status'] === 'scheduled'));
            $live = array_values(array_filter($chosenMatches, fn($m) => $m['status'] === 'live'));
            $completed = array_values(array_filter($chosenMatches, fn($m) => $m['status'] === 'completed'));

            return [
                'status' => 'success',
                'title' => $resolvedTitle ?? $seriesName ?? 'Series Schedule',
                'series_id' => $seriesId,
                'matches' => $chosenMatches,
                'upcoming' => $upcoming,
                'live' => $live,
                'completed' => $completed,
            ];
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('scrapeCricbuzzSeriesMatchesDirectly error: ' . $e->getMessage());
            return null;
        }
    }

    public function getCricketNews(): array
    {
        if ($this->provider === 'local') {
            $raw = Cache::remember($this->cacheKey('cricket_news'), 60, function () {
                try {
                    $response = Http::timeout(5)->get("{$this->localUrl}/news");
                    if ($response->successful()) {
                        return $response->json();
                    }
                } catch (\Throwable $e) {
                    // ignore
                }
                return null;
            });

            if ($raw && isset($raw['data']) && is_array($raw['data'])) {
                return $raw['data'];
            }
        }
        return [];
    }

    public function getMatchDetails(string $matchId, bool $forceRefresh = false): array
    {
        $detailCacheKey = $this->cacheKey("match_{$matchId}");
        $normDetailCacheKey = $this->cacheKey("match_norm_{$matchId}");

        if ($forceRefresh) {
            Cache::forget($detailCacheKey);
            Cache::forget($normDetailCacheKey);
        } else {
            $cachedNorm = Cache::get($normDetailCacheKey);
            if (is_array($cachedNorm) && !empty($cachedNorm)) {
                return $cachedNorm;
            }

            $dbSnap = \App\Models\CricketSnapshot::getSnapshot("match:{$matchId}");
            if ($dbSnap && is_array($dbSnap->payload) && !empty($dbSnap->payload)) {
                $isCompleted = in_array($dbSnap->payload['status'] ?? '', ['completed', 'abandoned'], true);
                if ($isCompleted || $dbSnap->isFresh($this->matchDetailTtl)) {
                    Cache::put($normDetailCacheKey, $dbSnap->payload, max(60, $this->matchDetailTtl));
                    return $dbSnap->payload;
                }
            }
        }

        if ($this->provider === 'local') {
            $raw = Cache::remember($detailCacheKey, $this->matchDetailTtl, function () use ($matchId) {
                try {
                    $response = Http::timeout(15)->get("{$this->localUrl}/match/{$matchId}");
                    if ($response->successful()) {
                        return $response->json();
                    }
                } catch (\Throwable $e) {
                    // ignore
                }
                return null;
            });

            if ($raw && isset($raw['data'])) {
                $res = $this->normalizeMatchDetail($raw);
                if (!empty($res)) {
                    Cache::put($normDetailCacheKey, $res, max(60, $this->matchDetailTtl));
                    \App\Models\CricketSnapshot::saveSnapshot("match:{$matchId}", 'match_detail', $matchId, $res, $this->provider, false);
                    return $res;
                }
            }
        }

        // Check cached/shared match list first before spending a match_info hit
        if (!$forceRefresh) {
            $cachedListMatch = $this->findMatchById($this->getCachedMatches(), $matchId);
            if (!empty($cachedListMatch)) {
                return $cachedListMatch;
            }

            try {
                $dbDetail = Cache::store('database')->get("cricket_db_match_info_v1_{$matchId}");
                if (is_array($dbDetail) && !empty($dbDetail['id'])) {
                    return $dbDetail;
                }
            } catch (\Throwable $e) {
                // ignore
            }
        }

        $raw = $this->get('match_info', ['id' => $matchId], $this->cricApiDetailTtl, $detailCacheKey);
        $res = is_array($raw) ? $this->normalizeMatchDetail($raw) : [];
        if (!empty($res)) {
            Cache::put($normDetailCacheKey, $res, max(60, $this->cricApiDetailTtl));
            \App\Models\CricketSnapshot::saveSnapshot("match:{$matchId}", 'match_detail', $matchId, $res, $this->provider, false);
            try {
                Cache::store('database')->put("cricket_db_match_info_v1_{$matchId}", $res, 3600);
            } catch (\Throwable $e) {
                // ignore
            }
            return $res;
        }

        if ($this->provider === 'local') {
            // Resilient fallback: Direct Cricbuzz scraper for match info (local mode only)
            $scraped = $this->scrapeCricbuzzMatchDirectly($matchId);
            if (!empty($scraped)) {
                Cache::put($normDetailCacheKey, $scraped, max(60, $this->matchDetailTtl));
                \App\Models\CricketSnapshot::saveSnapshot("match:{$matchId}", 'match_detail', $matchId, $scraped, $this->provider, false);
                return $scraped;
            }
        }

        // Persistent DB fallback when external API fails or quota is exceeded
        $dbSnap = \App\Models\CricketSnapshot::getSnapshot("match:{$matchId}");
        if ($dbSnap && is_array($dbSnap->payload) && !empty($dbSnap->payload)) {
            Cache::put($normDetailCacheKey, $dbSnap->payload, min(300, max(60, $this->matchDetailTtl)));
            return $dbSnap->payload;
        }

        // Fallback: If match has saved overs, synthesize match info from saved data
        $stored = $this->loadStoredOvers($matchId);
        if (!empty($stored)) {
            $firstOver = reset($stored);
            $batTeam = $firstOver['batting_team'] ?? 'Team';
            return [
                'id' => (string) $matchId,
                'name' => "Match {$matchId}",
                'matchType' => 'Match',
                'status' => 'live',
                'status_text' => 'In Progress',
                'matchStarted' => true,
                'matchEnded' => false,
                'teams' => [$batTeam, 'Opposition'],
                'score' => [],
            ];
        }

        return [];
    }

    public static function scorecardHasPlayerData(?array $scorecard): bool
    {
        if (!is_array($scorecard) || empty($scorecard)) {
            return false;
        }

        $data = isset($scorecard['data']) && is_array($scorecard['data']) ? $scorecard['data'] : $scorecard;

        if (!empty($data['batting']) || !empty($data['batsmen']) || !empty($data['bowling']) || !empty($data['bowlers'])) {
            return true;
        }

        $innings = $data['innings'] ?? [];
        if (is_array($innings)) {
            foreach ($innings as $inn) {
                if (!is_array($inn)) {
                    continue;
                }
                if (!empty($inn['batting']) || !empty($inn['batsmen']) || !empty($inn['bowling']) || !empty($inn['bowlers'])) {
                    return true;
                }
            }
        }

        return false;
    }

    protected function isMatchCompletedInDb(string $matchId): bool
    {
        $detailSnap = \App\Models\CricketSnapshot::getSnapshot("match:{$matchId}");
        if ($detailSnap && is_array($detailSnap->payload)) {
            $st = $detailSnap->payload['status'] ?? '';
            if (in_array($st, ['completed', 'abandoned'], true)) {
                return true;
            }
        }

        return false;
    }

    protected function persistScorecardSnapshot(string $matchId, array $scorecard, ?string $sourceSignature = null, int $freshTtl = 0): void
    {
        if (!self::scorecardHasPlayerData($scorecard)) {
            return;
        }

        $ttl = $freshTtl > 0 ? $freshTtl : max(60, (int) $this->scorecardTtl);
        Cache::put($this->cacheKey("scorecard_norm_v2_{$matchId}"), $scorecard, $ttl);

        \App\Models\CricketSnapshot::saveSnapshot(
            "scorecard:{$matchId}",
            'scorecard',
            $matchId,
            $scorecard,
            $this->provider,
            true,
            $sourceSignature
        );

        try {
            Cache::store('database')->put("cricket_db_scorecard_fresh_v2_{$matchId}", $scorecard, $ttl);
            Cache::store('database')->put("cricket_db_scorecard_v2_{$matchId}", $scorecard, now()->addDays(7));
        } catch (\Throwable $e) {
            // ignore DB cache backup failure
        }
    }

    public function getMatchScorecard(string $matchId, bool $forceRefresh = false, ?string $sourceSignature = null): array
    {
        $normCacheKey = $this->cacheKey("scorecard_norm_v2_{$matchId}");
        $rawCacheKey = $this->cacheKey("cricapi_raw_scorecard_v2_{$matchId}");

        if ($forceRefresh) {
            Cache::forget($normCacheKey);
            Cache::forget($rawCacheKey);
        } else {
            $cachedNorm = Cache::get($normCacheKey);
            if (is_array($cachedNorm) && ($cachedNorm['status'] ?? '') === 'success' && self::scorecardHasPlayerData($cachedNorm)) {
                return $cachedNorm;
            }

            $dbSnap = \App\Models\CricketSnapshot::getSnapshot("scorecard:{$matchId}");
            if ($dbSnap && $dbSnap->has_player_data && is_array($dbSnap->payload) && self::scorecardHasPlayerData($dbSnap->payload)) {
                if ($dbSnap->isFresh($this->scorecardTtl) || $this->isMatchCompletedInDb($matchId)) {
                    $ttl = max(60, (int) $this->scorecardTtl);
                    Cache::put($normCacheKey, $dbSnap->payload, $ttl);
                    return $dbSnap->payload;
                }
            }
        }

        if ($this->provider === 'local') {
            $targetId = $matchId;
            if (!is_numeric($targetId)) {
                $cricbuzzId = $this->resolveCricbuzzIdForMatch($matchId);
                if ($cricbuzzId) {
                    $targetId = $cricbuzzId;
                }
            }

            if (is_numeric($targetId)) {
                try {
                    $response = Http::timeout(10)->get("{$this->localUrl}/scorecard/{$targetId}");
                    if ($response->successful()) {
                        $json = $response->json();
                        if (!empty($json) && ($json['status'] ?? '') === 'success' && self::scorecardHasPlayerData($json)) {
                            $this->persistScorecardSnapshot($matchId, $json, $sourceSignature);
                            return $json;
                        }
                    }
                } catch (\Throwable $e) {
                    // ignore
                }

                $direct = $this->scrapeCricbuzzScorecardDirectly($targetId);
                if (!empty($direct)) {
                    $res = ['status' => 'success', 'data' => $direct];
                    if (self::scorecardHasPlayerData($res)) {
                        $this->persistScorecardSnapshot($matchId, $res, $sourceSignature);
                        return $res;
                    }
                }
            }
        }

        // Shared DB fresh scorecard cache (saves hits across Render prod & staging + survives redeploys)
        if (!$forceRefresh) {
            try {
                $dbFreshSc = Cache::store('database')->get("cricket_db_scorecard_fresh_v2_{$matchId}");
                if (is_array($dbFreshSc) && self::scorecardHasPlayerData($dbFreshSc)) {
                    Cache::put($normCacheKey, $dbFreshSc, max(60, $this->scorecardTtl));
                    return $dbFreshSc;
                }
            } catch (\Throwable $e) {
                // ignore
            }
        }

        // CricAPI match_scorecard (works in cricapi mode AND as resilient fallback when local Cricbuzz scraper lacks UUID/match data)
        $scorecardApiEnabled = filter_var(config('services.cricket.allow_scorecard_api', true), FILTER_VALIDATE_BOOLEAN)
            && !filter_var(config('services.cricket.disable_scorecard_api', false), FILTER_VALIDATE_BOOLEAN);

        $emptyPlayerNormalized = null;
        if (!empty($this->apiKey) && $scorecardApiEnabled) {
            $raw = $this->get('match_scorecard', ['id' => $matchId], $this->cricApiScorecardTtl, $rawCacheKey);
            if (is_array($raw) && !isset($raw['error']) && isset($raw['data']) && is_array($raw['data'])) {
                $isCompletedMatch = (bool) ($raw['data']['matchEnded'] ?? false)
                    || str_contains(strtolower((string) ($raw['data']['status'] ?? '')), 'won by');
                $scFreshTtl = $isCompletedMatch ? 86400 : max(900, $this->cricApiScorecardTtl);

                $directPayload = ['status' => 'success', 'data' => $raw['data']];
                if (self::scorecardHasPlayerData($directPayload) && !empty($raw['data']['innings'])) {
                    $this->persistScorecardSnapshot($matchId, $directPayload, $sourceSignature, $scFreshTtl);
                    return $directPayload;
                }
                if (!empty($raw['data']['scorecard']) && is_array($raw['data']['scorecard'])) {
                    $normalized = $this->normalizeCricApiScorecard($raw['data']);
                    if (self::scorecardHasPlayerData($normalized)) {
                        $this->persistScorecardSnapshot($matchId, $normalized, $sourceSignature, $scFreshTtl);
                        return $normalized;
                    }
                    if (!empty($normalized['data']['innings'])) {
                        $emptyPlayerNormalized = $normalized;
                    }
                } elseif (self::scorecardHasPlayerData($directPayload)) {
                    $this->persistScorecardSnapshot($matchId, $directPayload, $sourceSignature, $scFreshTtl);
                    return $directPayload;
                }
            }
        }

        // Fallback to persistent DB scorecard backup before falling back to empty summary
        $dbSnap = \App\Models\CricketSnapshot::getSnapshot("scorecard:{$matchId}");
        if ($dbSnap && is_array($dbSnap->payload) && self::scorecardHasPlayerData($dbSnap->payload)) {
            Cache::put($normCacheKey, $dbSnap->payload, min(300, max(60, $this->scorecardTtl)));
            return $dbSnap->payload;
        }

        try {
            $dbSc = Cache::store('database')->get("cricket_db_scorecard_v2_{$matchId}");
            if (is_array($dbSc) && self::scorecardHasPlayerData($dbSc)) {
                $this->persistScorecardSnapshot($matchId, $dbSc, $sourceSignature);
                return $dbSc;
            }
        } catch (\Throwable $e) {
            // ignore
        }

        if ($emptyPlayerNormalized !== null) {
            return $emptyPlayerNormalized;
        }

        $synth = $this->synthesizeScorecardFromMatch($matchId);
        if (!empty($synth) && !empty($synth['innings'])) {
            return ['status' => 'success', 'data' => $synth];
        }

        return ['status' => 'error', 'data' => ['batting' => [], 'bowling' => [], 'innings' => []]];
    }

    /**
     * Extract the true batting team name from CricAPI inning strings such as
     * "South Africa,England Inning 1" or "Thailand,Uzbekistan Inning 1".
     * CricAPI puts "Team1,Team2 Inning 1" on the 2nd team's innings regardless of order;
     * using sibling unambiguous innings for the same inning number tells us the exact team.
     */
    public static function extractBattingTeamFromInning(string $raw, array $contextEntries = []): string
    {
        $innNum = '1';
        if (preg_match('/innings?\s*(\d+)/i', $raw, $m)) {
            $innNum = $m[1];
        }

        $stripped = trim(preg_replace('/\s*innings?\s*\d*/i', '', $raw));
        if ($stripped === '') {
            return '';
        }

        if (str_contains($stripped, ',')) {
            $parts = array_values(array_filter(array_map('trim', explode(',', $stripped)), fn ($p) => $p !== ''));
            if (count($parts) > 1 && !empty($contextEntries)) {
                $seenSameInn = [];
                foreach ($contextEntries as $entry) {
                    if (!is_array($entry)) {
                        continue;
                    }
                    $eRaw = (string) ($entry['batting_team'] ?? $entry['inning'] ?? $entry['team'] ?? '');
                    if ($eRaw === '' || str_contains($eRaw, ',')) {
                        continue;
                    }
                    $eInn = '1';
                    if (preg_match('/innings?\s*(\d+)/i', $eRaw, $em)) {
                        $eInn = $em[1];
                    }
                    if ($eInn === $innNum) {
                        $eClean = strtolower(trim(preg_replace('/\s*innings?\s*\d*/i', '', $eRaw)));
                        if ($eClean !== '') {
                            $seenSameInn[] = $eClean;
                        }
                    }
                }

                if (!empty($seenSameInn)) {
                    foreach ($parts as $cand) {
                        $candLow = strtolower($cand);
                        $alreadySeen = false;
                        foreach ($seenSameInn as $seen) {
                            if ($candLow === $seen || str_contains($candLow, $seen) || str_contains($seen, $candLow)) {
                                $alreadySeen = true;
                                break;
                            }
                        }
                        if (!$alreadySeen) {
                            $stripped = $cand;
                            break;
                        }
                    }
                } else {
                    $stripped = end($parts);
                }
            } elseif (!empty($parts)) {
                $stripped = end($parts);
            }
        }

        // Normalize all-lowercase CricAPI team names (e.g. "south africa" -> "South Africa")
        if ($stripped === strtolower($stripped) && preg_match('/[a-z]/', $stripped)) {
            $stripped = ucwords($stripped);
        }

        return $stripped;
    }

    protected function normalizeCricApiScorecard(array $data): array
    {
        $rawInnings = $data['scorecard'] ?? [];
        if (!is_array($rawInnings)) {
            $rawInnings = [];
        }

        $scoreList = is_array($data['score'] ?? null) ? $data['score'] : [];
        $innings = [];
        foreach ($rawInnings as $idx => $inn) {
            if (!is_array($inn)) {
                continue;
            }

            $rawTeam = (string) ($inn['inning'] ?? $inn['team'] ?? ('Innings ' . ($idx + 1)));
            $cleanTeam = self::extractBattingTeamFromInning($rawTeam, !empty($rawInnings) ? $rawInnings : $scoreList);
            $scoreEntry = $data['score'][$idx] ?? null;
            $totals = is_array($inn['totals'] ?? null) ? $inn['totals'] : [];

            $batting = [];
            foreach (($inn['batting'] ?? $inn['batsmen'] ?? []) as $b) {
                if (!is_array($b)) {
                    continue;
                }
                $batsman = $b['batsman'] ?? [];
                $batting[] = [
                    'id' => (string) ($batsman['id'] ?? $b['id'] ?? ''),
                    'name' => (string) ($batsman['name'] ?? ($b['name'] ?? 'Batter')),
                    'out' => (string) ($b['dismissal-text'] ?? $b['out'] ?? $b['dismissal'] ?? ''),
                    'runs' => (int) ($b['r'] ?? $b['runs'] ?? 0),
                    'balls' => (int) ($b['b'] ?? $b['balls'] ?? 0),
                    'fours' => (int) ($b['4s'] ?? $b['fours'] ?? 0),
                    'sixes' => (int) ($b['6s'] ?? $b['sixes'] ?? 0),
                    'strikeRate' => (string) ($b['sr'] ?? $b['strikeRate'] ?? 0),
                ];
            }

            $bowling = [];
            foreach (($inn['bowling'] ?? $inn['bowlers'] ?? []) as $bw) {
                if (!is_array($bw)) {
                    continue;
                }
                $bowler = $bw['bowler'] ?? [];
                $bowling[] = [
                    'id' => (string) ($bowler['id'] ?? $bw['id'] ?? ''),
                    'name' => (string) ($bowler['name'] ?? ($bw['name'] ?? 'Bowler')),
                    'overs' => (string) ($bw['o'] ?? $bw['overs'] ?? 0),
                    'maidens' => (int) ($bw['m'] ?? $bw['maidens'] ?? 0),
                    'runs' => (int) ($bw['r'] ?? $bw['runs'] ?? 0),
                    'wickets' => (int) ($bw['w'] ?? $bw['wickets'] ?? 0),
                    'economy' => (string) ($bw['eco'] ?? $bw['economy'] ?? 0),
                ];
            }

            $runs = (int) ($scoreEntry['r'] ?? $totals['R'] ?? $totals['r'] ?? 0);
            $wickets = (int) ($scoreEntry['w'] ?? $totals['W'] ?? $totals['w'] ?? 0);
            $overs = (string) ($scoreEntry['o'] ?? $totals['O'] ?? $totals['o'] ?? '0');

            $innings[] = [
                'team' => $cleanTeam ?: $rawTeam,
                'short_name' => $cleanTeam ?: $rawTeam,
                'inning' => $rawTeam,
                'score' => "{$runs}/{$wickets}",
                'runs' => $runs,
                'wickets' => $wickets,
                'overs' => $overs,
                'run_rate' => ((float) $overs > 0) ? number_format($runs / (float) $overs, 2) : 'N/A',
                'is_batting' => !((bool) ($data['matchEnded'] ?? false)) && ($idx === count($rawInnings) - 1),
                'batting' => $batting,
                'bowling' => $bowling,
                'extras' => is_array($inn['extras'] ?? null) ? $inn['extras'] : null,
                'totals' => !empty($totals) ? $totals : null,
                'fall_of_wickets' => is_array($inn['fall_of_wickets'] ?? $inn['fow'] ?? null) ? ($inn['fall_of_wickets'] ?? $inn['fow']) : [],
            ];
        }

        $firstPopulatedInning = ['batting' => [], 'bowling' => []];
        foreach ($innings as $innItem) {
            if (!empty($innItem['batting']) || !empty($innItem['bowling'])) {
                $firstPopulatedInning = $innItem;
                break;
            }
        }

        return [
            'status' => 'success',
            'data' => [
                'innings' => $innings,
                'batting' => $firstPopulatedInning['batting'],
                'bowling' => $firstPopulatedInning['bowling'],
            ],
        ];
    }

    /**
     * Resolve a Cricbuzz numeric match ID for a match with UUID/slug by matching its team names.
     */
    public function resolveCricbuzzIdForMatch(string $matchId): ?string
    {
        $cachedList = $this->getCachedMatches();
        $match = !empty($cachedList) ? $this->findMatchById($cachedList, $matchId) : null;
        if (!$match) {
            $match = $this->findMatchById($this->getCurrentMatches(), $matchId);
        }
        if (!$match) {
            try {
                $detail = $this->getMatchDetails($matchId);
                if (!empty($detail) && !empty($detail['score'])) {
                    $match = $detail;
                }
            } catch (\Throwable $e) {
                // ignore
            }
        }
        if (empty($match) || empty($match['teams']) || !is_array($match['teams']) || count($match['teams']) < 2) {
            return null;
        }

        $t1 = strtolower(trim($match['teams'][0]));
        $t2 = strtolower(trim($match['teams'][1]));

        try {
            $resp = Http::timeout(5)->get("{$this->localUrl}/matches");
            if ($resp->successful()) {
                $data = $resp->json();
                $cricbuzzMatches = $data['data'] ?? [];
                foreach ($cricbuzzMatches as $cm) {
                    $cmId = (string) ($cm['id'] ?? '');
                    if (!is_numeric($cmId)) continue;
                    $cmTeams = array_map('strtolower', (array) ($cm['teams'] ?? []));
                    $cmName = strtolower($cm['name'] ?? '');
                    $w1 = substr($t1, 0, 4);
                    $w2 = substr($t2, 0, 4);
                    if (
                        (in_array($t1, $cmTeams) && in_array($t2, $cmTeams)) ||
                        (str_contains($cmName, $w1) && str_contains($cmName, $w2))
                    ) {
                        return $cmId;
                    }
                }
            }
        } catch (\Throwable $e) {
            // ignore
        }

        return null;
    }

    /**
     * Synthesize clean innings objects from a match's live score array when external scorecard is pending.
     */
    public function synthesizeScorecardFromMatch(string $matchId): array
    {
        $cachedList = $this->getCachedMatches();
        $match = !empty($cachedList) ? $this->findMatchById($cachedList, $matchId) : null;
        if (!$match) {
            $match = $this->findMatchById($this->getCurrentMatches(), $matchId);
        }
        if (!$match) {
            try {
                $detail = $this->getMatchDetails($matchId);
                if (!empty($detail) && !empty($detail['score'])) {
                    $match = $detail;
                }
            } catch (\Throwable $e) {
                // ignore
            }
        }

        if (empty($match) || empty($match['score']) || !is_array($match['score'])) {
            return [];
        }

        $innings = [];
        $scoresCount = count($match['score']);
        foreach ($match['score'] as $idx => $s) {
            $rawTeam = (string) ($s['batting_team'] ?? $s['inning'] ?? "Innings " . ($idx + 1));
            $cleanTeam = self::extractBattingTeamFromInning($rawTeam, $match['score']);
            if (empty($cleanTeam) && !empty($match['teams'][$idx])) {
                $cleanTeam = $match['teams'][$idx];
            }

            $runs = (int) ($s['r'] ?? $s['runs'] ?? 0);
            $wickets = (int) ($s['w'] ?? $s['wickets'] ?? 0);
            $rawOvers = (string) ($s['o'] ?? $s['overs'] ?? '0');
            $overs = self::normalizeCricketOvers($rawOvers) ?? $rawOvers;
            $ovFloat = (float) $overs;
            $rr = $ovFloat > 0 ? number_format($runs / $ovFloat, 2) : 'N/A';
            $displayScore = self::normalizeScoreString($s['display_score'] ?? "{$runs}/{$wickets}");

            $isCurrentBatting = ($idx === $scoresCount - 1) && in_array(($match['status'] ?? ''), ['live', 'in progress']);

            $innings[] = [
                'team' => $cleanTeam ?: "Team " . ($idx + 1),
                'short_name' => $cleanTeam ?: "Team",
                'score' => $displayScore,
                'runs' => $runs,
                'wickets' => $wickets,
                'overs' => $overs,
                'run_rate' => $rr,
                'is_batting' => $isCurrentBatting,
                'batting' => [],
                'bowling' => [],
                'fall_of_wickets' => []
            ];
        }

        return [
            'innings' => $innings,
            'batting' => [],
            'bowling' => []
        ];
    }

    public function getMatchCommentary(string $matchId): array
    {
        $cacheKey = $this->cacheKey("commentary_{$matchId}");
        $commentary = Cache::remember($cacheKey, 10, function () use ($matchId) {
            $fresh = null;

            // 1. Try local service first
            if ($this->provider === 'local') {
                try {
                    $response = Http::timeout(3)->connectTimeout(1)->get("{$this->localUrl}/commentary/{$matchId}");
                    if ($response->successful()) {
                        $data = $response->json();
                        if (!empty($data) && ($data['status'] ?? '') === 'success' && !empty($data['data'])) {
                            $fresh = $data;
                        }
                    }
                } catch (\Throwable $e) {
                    // fallback to direct scraper
                }
            }

            // 2. Direct Cricbuzz scraper fallback in PHP (local mode only)
            if ($this->provider === 'local' && (!$fresh || empty($fresh['data']))) {
                $fresh = $this->scrapeCricbuzzCommentaryDirectly($matchId);
            }

            // 3. Accumulate over-wise data into TiDB / MySQL and persistent storage
            return $this->accumulateAndReturnAllOvers($matchId, $fresh);
        });

        return $this->sanitizePublicCommentary(is_array($commentary) ? $commentary : []);
    }

    /**
     * Keep only real delivery metadata for public commentary. Descriptive prose from
     * external feeds, generated placeholder balls, notes, and unattributed quotes
     * are intentionally excluded from the public response.
     */
    public function sanitizePublicCommentary(array $commentary): array
    {
        $items = $commentary['data'] ?? [];
        if (!is_array($items)) {
            $items = [];
        }

        $commentary['data'] = array_values(array_filter(array_map(function ($item) {
            if (!is_array($item)) {
                return null;
            }

            $id = strtolower((string) ($item['id'] ?? ''));
            $type = (string) ($item['type'] ?? '');
            if ($id !== '' && str_contains($id, 'synth')) {
                return null;
            }

            if ($type === 'over-separator') {
                $over = trim((string) ($item['over'] ?? ''));
                $runs = max(0, (int) ($item['overRuns'] ?? 0));
                $item['title'] = $over !== '' ? "End of {$over}" : 'End of over';
                $item['desc'] = "{$runs} runs recorded in this over.";
                unset($item['rawText'], $item['overSummary']);
            } elseif ($type === 'ball' && isset($item['ballMetric']) && is_numeric($item['ballMetric'])) {
                $badge = strtoupper(trim((string) ($item['badge'] ?? '0')));
                $item['desc'] = match ($badge) {
                    'W' => 'Wicket recorded on this delivery.',
                    '4' => 'Four runs recorded from this delivery.',
                    '6' => 'Six runs recorded from this delivery.',
                    'WD' => 'Wide recorded on this delivery.',
                    'NB' => 'No ball recorded on this delivery.',
                    default => is_numeric($badge)
                        ? ((int) $badge === 1 ? 'One run recorded from this delivery.' : "{$badge} runs recorded from this delivery.")
                        : 'Delivery recorded.',
                };

                $bowler = trim((string) ($item['bowler'] ?? ''));
                $batter = trim((string) ($item['batsman'] ?? ''));
                $item['title'] = $bowler !== '' && $batter !== ''
                    ? "{$bowler} to {$batter}"
                    : 'Ball ' . (string) $item['ballMetric'];

                unset($item['rawText'], $item['ai_hindi'], $item['ai_hinglish'], $item['title_hi'], $item['title_hinglish'], $item['tag_hi'], $item['tag_hinglish'], $item['is_ai']);
            } else {
                // Notes and interviews are not sourced/attributed consistently.
                return null;
            }

            $allowed = $type === 'ball'
                ? ['id', 'type', 'inningsId', 'inning', 'over', 'ballMetric', 'badge', 'badgeType', 'title', 'desc', 'batsman', 'bowler', 'tag', 'timestamp', 'time']
                : ['id', 'type', 'inningsId', 'inning', 'batTeam', 'over', 'overNumber', 'badge', 'badgeType', 'title', 'desc', 'overRuns', 'timestamp', 'time', 'tag'];

            return array_intersect_key($item, array_flip($allowed));
        }, $items), fn ($item) => is_array($item)));

        return $commentary;
    }

    /**
     * Accumulate incoming commentary deliveries and save them over-wise in TiDB / MySQL & File Storage.
     * Then returns all accumulated overs so past overs are never lost.
     */
    public function accumulateAndReturnAllOvers(string $matchId, array $fresh): array
    {
        if (empty($fresh) || !is_array($fresh)) {
            $fresh = ['status' => 'success', 'matchId' => $matchId, 'data' => []];
        }

        $incoming = $fresh['data'] ?? [];
        $minisInning = (int) ($fresh['miniscore']['inningsId'] ?? 1);
        if ($minisInning < 1) $minisInning = 1;

        // Group incoming items by Over Key (strictly qualified by Inning to prevent cross-innings collision)
        $incomingGroups = [];
        $lastOverKey = null;

        // Pass 1: detect over keys for each incoming item
        foreach ($incoming as &$item) {
            $itemInning = (int) ($item['inning'] ?? $item['inningsId'] ?? $minisInning);
            if ($itemInning < 1) $itemInning = 1;
            $item['inning'] = $itemInning;
            $item['inningsId'] = $itemInning;

            $overNum = null;
            if (isset($item['overNumber']) && is_numeric($item['overNumber'])) {
                $overNum = (int) $item['overNumber'];
            } elseif (isset($item['over']) && is_numeric($item['over'])) {
                $overNum = (int) floor((float) $item['over']);
            } elseif (isset($item['over']) && is_string($item['over']) && preg_match('/(\d+)(?:\.\d+)?/', $item['over'], $m)) {
                $overNum = (int) $m[1];
            } elseif (isset($item['time']) && is_string($item['time']) && preg_match('/(\d+)(?:\.\d+)?/', $item['time'], $m)) {
                $overNum = (int) $m[1];
            } elseif (isset($item['title']) && is_string($item['title']) && preg_match('/(\d+)\.\d+/', $item['title'], $m)) {
                $overNum = (int) $m[1];
            }

            if ($overNum !== null) {
                $overKey = "i{$itemInning}_ov{$overNum}";
                $lastOverKey = $overKey;
            } elseif ($lastOverKey !== null) {
                $overKey = $lastOverKey;
            } else {
                $overKey = "i{$itemInning}_notes";
            }

            $incomingGroups[$overKey][] = $item;
        }
        unset($item);

        // Save / Upsert only changed overs to Database and local file storage
        $storedOvers = $this->loadStoredOvers($matchId);

        $aiService = new \App\Services\AiCommentaryService();
        $anyChanged = false;

        foreach ($incomingGroups as $overKey => $items) {
            $existingItems = $storedOvers[$overKey]['deliveries'] ?? [];
            $merged = $this->mergeDeliveries($existingItems, $items);
            // Transform through AI Commentary Service: Replace verbatim text with unique AI narrative
            $merged = $aiService->transformDeliveries($merged);

            $firstItem = $items[0] ?? [];
            $itemInning = (int) ($firstItem['inning'] ?? $firstItem['inningsId'] ?? $minisInning);
            $overNum = null;
            if (preg_match('/_ov(\d+)/', $overKey, $om)) {
                $overNum = (int) $om[1];
            }

            $runs = 0;
            $wickets = 0;
            $bowler = null;
            $batTeam = $firstItem['batTeam'] ?? null;
            $summary = null;

            foreach ($merged as &$it) {
                if (empty($it['inning'])) {
                    $it['inning'] = $itemInning;
                    $it['inningsId'] = $itemInning;
                }
                if (empty($it['batTeam']) && $batTeam) {
                    $it['batTeam'] = $batTeam;
                }

                if (($it['type'] ?? '') === 'over-separator') {
                    if (isset($it['overRuns'])) $runs = (int) $it['overRuns'];
                    if (!empty($it['overSummary'])) $summary = $it['overSummary'];
                    if (!empty($it['desc']) && preg_match('/Bowler:\s*([^(|]+)/i', $it['desc'], $bm)) {
                        $bowler = trim($bm[1]);
                    }
                } elseif (($it['type'] ?? '') === 'ball') {
                    $b = $it['badge'] ?? '';
                    if ($b === 'W' || ($it['badgeType'] ?? '') === 'wicket') {
                        $wickets++;
                    }
                    if (is_numeric($b)) {
                        $runs += (int) $b;
                    }
                    if (!$bowler && !empty($it['title']) && str_contains($it['title'], ' to ')) {
                        $bowler = trim(explode(' to ', $it['title'])[0]);
                    }
                }
            }
            unset($it);

            // Sort deliveries inside the over in reverse chronological order (latest ball on top: 6, 5, 4, 3, 2, 1)
            usort($merged, function ($a, $b) {
                $isSepA = (($a['type'] ?? '') === 'over-separator');
                $isSepB = (($b['type'] ?? '') === 'over-separator');
                if ($isSepA && !$isSepB) return -1;
                if (!$isSepA && $isSepB) return 1;

                $valA = (float) ($a['ballMetric'] ?? $a['over'] ?? 0);
                if (!$valA && isset($a['title']) && preg_match('/(\d+\.\d+)/', $a['title'], $m)) {
                    $valA = (float) $m[1];
                }
                $valB = (float) ($b['ballMetric'] ?? $b['over'] ?? 0);
                if (!$valB && isset($b['title']) && preg_match('/(\d+\.\d+)/', $b['title'], $m)) {
                    $valB = (float) $m[1];
                }

                if ($valA > 0 && $valB > 0 && $valA !== $valB) {
                    return $valB <=> $valA; // Latest first (e.g. 36.5 before 36.4)
                }

                $timeA = (int) ($a['timestamp'] ?? 0);
                $timeB = (int) ($b['timestamp'] ?? 0);
                return $timeB <=> $timeA;
            });

            $newHash = md5(json_encode($merged, JSON_UNESCAPED_UNICODE));
            $prevHash = $storedOvers[$overKey]['db_hash']
                ?? (!empty($existingItems) ? md5(json_encode($existingItems, JSON_UNESCAPED_UNICODE)) : null);

            if ($newHash === $prevHash) {
                continue;
            }

            $anyChanged = true;
            $storedOvers[$overKey] = [
                'match_id' => $matchId,
                'over_key' => (string) $overKey,
                'over_number' => $overNum,
                'inning' => $itemInning,
                'runs' => $runs,
                'wickets' => $wickets,
                'bowler' => $bowler,
                'batting_team' => $batTeam,
                'summary' => $summary,
                'deliveries' => $merged,
                'db_hash' => $newHash,
                'updated_at' => now()->toIso8601String(),
            ];

            // 1. Persist changed/new over to Database
            try {
                \App\Models\MatchOver::updateOrCreate(
                    ['match_id' => $matchId, 'over_key' => (string) $overKey],
                    [
                        'over_number' => $overNum,
                        'inning' => $itemInning,
                        'runs' => $runs,
                        'wickets' => $wickets,
                        'bowler' => $bowler,
                        'batting_team' => $batTeam,
                        'summary' => $summary,
                        'deliveries' => $merged,
                    ]
                );
            } catch (\Throwable $e) {
                // Silently continue if database is currently offline
            }
        }

        // 2. Persist to storage/app/overs/{matchId}.json only when overs actually changed
        if ($anyChanged) {
            $this->saveStoredOversToFile($matchId, $storedOvers);
        }

        // 3. Assemble all deliveries from all saved overs:
        // Sort primarily by inning DESCENDING (Inning 2 before Inning 1),
        // and within the same inning by over_number DESCENDING.
        uksort($storedOvers, function ($a, $b) use ($storedOvers) {
            $isNotesA = str_contains($a, 'notes');
            $isNotesB = str_contains($b, 'notes');
            if ($isNotesA && !$isNotesB) return -1;
            if (!$isNotesA && $isNotesB) return 1;

            $innA = (int) ($storedOvers[$a]['inning'] ?? 1);
            $innB = (int) ($storedOvers[$b]['inning'] ?? 1);
            if ($innA !== $innB) {
                return $innB <=> $innA; // Highest inning first
            }

            $ovA = (int) ($storedOvers[$a]['over_number'] ?? 0);
            $ovB = (int) ($storedOvers[$b]['over_number'] ?? 0);
            return $ovB <=> $ovA; // Highest over within that inning first
        });

        $allDeliveries = [];
        foreach ($storedOvers as $group) {
            foreach ($group['deliveries'] as $delivery) {
                $allDeliveries[] = $delivery;
            }
        }

        // Return combined data with full accumulated history
        $fresh['data'] = $allDeliveries;
        return $fresh;
    }

    private function loadStoredOvers(string $matchId): array
    {
        $overs = [];
        $filePath = storage_path("app/overs/{$matchId}.json");
        $hasLocalFile = false;

        // 1. Read from fast local disk file first to avoid repeated multi-MB database egress
        if (file_exists($filePath)) {
            $fileData = json_decode(@file_get_contents($filePath), true);
            if (is_array($fileData)) {
                $hasLocalFile = true;
                foreach ($fileData as $k => $v) {
                    $kStr = (string) $k;
                    // Ignore old legacy keys without inning prefix to prevent multi-innings pollution
                    if (!str_starts_with($kStr, 'i')) {
                        continue;
                    }
                    $overs[$kStr] = $v;
                }
            }
        }

        // 2. Hydrate from Database ONLY when local file does not exist yet (e.g. cold container restart)
        $hydratedKey = "match_overs_db_hydrated_{$matchId}";
        if (!$hasLocalFile && !Cache::has($hydratedKey)) {
            try {
                $dbOvers = \App\Models\MatchOver::where('match_id', $matchId)->get();
                Cache::put($hydratedKey, true, 3600);
                if ($dbOvers->isNotEmpty()) {
                    foreach ($dbOvers as $row) {
                        $k = (string) $row->over_key;
                        // Ignore old legacy keys without inning prefix to prevent multi-innings pollution
                        if (!str_starts_with($k, 'i')) {
                            continue;
                        }
                        $deliveries = is_array($row->deliveries) ? $row->deliveries : (json_decode($row->deliveries, true) ?: []);
                        $overs[$k] = [
                            'match_id' => $row->match_id,
                            'over_key' => $k,
                            'over_number' => $row->over_number,
                            'inning' => (int) ($row->inning ?? 1),
                            'batting_team' => $row->batting_team,
                            'runs' => (int) $row->runs,
                            'wickets' => (int) $row->wickets,
                            'bowler' => $row->bowler,
                            'summary' => $row->summary,
                            'deliveries' => $deliveries,
                            'db_hash' => md5(json_encode($deliveries, JSON_UNESCAPED_UNICODE)),
                        ];
                    }
                    $this->saveStoredOversToFile($matchId, $overs);
                }
            } catch (\Throwable $e) {
                // DB fallback
            }
        }

        return $overs;
    }

    /**
     * Backfill missing early overs from Cricbuzz highlights page when a match is opened mid-innings
     * or when early overs fell off Cricbuzz's rolling commentary buffer before the server could record them.
     */
    public function backfillMissingOversFromHighlights(string $matchId, array &$storedOvers, int $currentInning = 1): void
    {
        if (str_starts_with($matchId, 'local_') || !is_numeric($matchId)) {
            return;
        }

        // Determine if early overs (e.g. over 1 or over 2) are missing for the current inning
        $existingOvers = [];
        foreach ($storedOvers as $key => $data) {
            if (($data['inning'] ?? 1) == $currentInning && isset($data['over_number']) && $data['over_number'] > 0) {
                $existingOvers[] = (int) $data['over_number'];
            }
        }

        $maxOver = !empty($existingOvers) ? max($existingOvers) : 0;
        $minOver = !empty($existingOvers) ? min($existingOvers) : 0;

        // Only need backfill if match has progressed past over 2 and early overs (e.g. over 1) are missing
        if ($maxOver >= 3 && $minOver <= 1 && in_array(1, $existingOvers) && in_array(2, $existingOvers)) {
            return; // Early overs already exist, no backfill needed
        }

        // Avoid querying highlights repeatedly if checked recently (cache for 5 minutes)
        $cacheKey = "highlights_backfill_checked_{$matchId}_{$currentInning}";
        if (\Illuminate\Support\Facades\Cache::has($cacheKey)) {
            return;
        }
        \Illuminate\Support\Facades\Cache::put($cacheKey, true, 300);

        try {
            $url = "https://www.cricbuzz.com/cricket-match-highlights/{$matchId}";
            $response = Http::timeout(8)
                ->withHeaders([
                    'User-Agent' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/122.0.0.0 Safari/537.36',
                    'Accept' => 'text/html,application/xhtml+xml,application/xml;q=0.9,*/*;q=0.8',
                    'Referer' => 'https://www.cricbuzz.com/',
                ])
                ->get($url);

            if (!$response->successful()) {
                return;
            }

            $html = $response->body();
            $marker = 'commentaryList';
            $idx = strpos($html, $marker);
            if ($idx === false) {
                return;
            }

            $start = strpos($html, '[', $idx);
            if ($start === false) {
                return;
            }

            $depth = 0;
            $inStr = false;
            $esc = false;
            $end = -1;
            $len = strlen($html);
            for ($i = $start; $i < $len; $i++) {
                $c = $html[$i];
                if ($esc) { $esc = false; continue; }
                if ($c === '\\') { $esc = true; continue; }
                if ($c === '"') { $inStr = !$inStr; }
                elseif (!$inStr) {
                    if ($c === '[') $depth++;
                    elseif ($c === ']') {
                        $depth--;
                        if ($depth === 0) { $end = $i; break; }
                    }
                }
            }

            if ($end === -1) {
                return;
            }

            $raw = substr($html, $start, $end - $start + 1);
            $raw = str_replace(["\\\\\\\"", "\\\"", "\\\\\\\\"], ["__ESC3__", "\"", "\\\\"], $raw);
            $raw = str_replace("__ESC3__", "\"", $raw);
            $items = json_decode($raw, true);

            if (!is_array($items) || empty($items)) {
                return;
            }

            $aiService = new \App\Services\AiCommentaryService();

            // Group highlight items by over
            $highlightOvers = [];
            foreach ($items as $item) {
                $inn = (int) ($item['overSeparator']['inningsId'] ?? $item['inningsId'] ?? $currentInning);
                if ($inn < 1) $inn = 1;

                if (isset($item['overSeparator'])) {
                    $sep = $item['overSeparator'];
                    $rawOverNum = (float) ($sep['overNum'] ?? 0);
                    $ovNum = (int) floor($rawOverNum) + 1;
                    if ($ovNum > 0) {
                        $highlightOvers[$inn][$ovNum]['separator'] = $sep;
                    }
                } elseif (isset($item['ballMetric']) && is_numeric($item['ballMetric'])) {
                    $ballFloat = (float) $item['ballMetric'];
                    $ovNum = (int) floor($ballFloat) + 1;
                    if ($ovNum > 0) {
                        $highlightOvers[$inn][$ovNum]['balls'][] = $item;
                    }
                }
            }

            // For each over in highlightOvers:
            foreach ($highlightOvers as $inn => $overs) {
                foreach ($overs as $ovNum => $info) {
                    $overKey = "i{$inn}_ov{$ovNum}";
                    // If over already exists in storedOvers with deliveries, don't overwrite if it has >= 3 deliveries
                    if (isset($storedOvers[$overKey]) && count($storedOvers[$overKey]['deliveries'] ?? []) >= 3) {
                        continue;
                    }

                    $sep = $info['separator'] ?? [];
                    $balls = $info['balls'] ?? [];

                    $overRuns = (int) ($sep['runs'] ?? 0);
                    $wickets = (int) ($sep['wickets'] ?? 0);
                    $summary = trim($sep['o_summary'] ?? '');
                    $batTeam = $sep['batTeamName'] ?? '';
                    $score = $sep['score'] ?? 0;
                    $bowler = !empty($sep['bowlNames'][0]) ? trim($sep['bowlNames'][0]) : null;
                    $striker = !empty($sep['batStrikerNames'][0]) ? trim($sep['batStrikerNames'][0]) : null;

                    $deliveries = [];

                    // 1. Build over-separator delivery
                    $subTitle = "End of Over {$ovNum}";
                    if ($batTeam && $score) {
                        $subTitle .= " • {$batTeam} {$score}/{$wickets}";
                    }
                    $descParts = [];
                    if ($summary) {
                        $descParts[] = "Over summary: {$summary} ({$overRuns} runs)";
                    } else {
                        $descParts[] = "{$overRuns} runs in over {$ovNum}";
                    }
                    if ($bowler) {
                        $descParts[] = "Bowler: {$bowler}";
                    }
                    if ($striker) {
                        $descParts[] = "Batting: {$striker}";
                    }

                    $deliveries[] = [
                        'id' => "over-{$ovNum}-hl",
                        'type' => 'over-separator',
                        'inningsId' => $inn,
                        'inning' => $inn,
                        'batTeam' => $batTeam,
                        'over' => "Over {$ovNum}",
                        'overNumber' => $ovNum,
                        'badge' => 'OV',
                        'badgeType' => 'expert',
                        'title' => $subTitle,
                        'desc' => implode(' | ', $descParts),
                        'overSummary' => $summary,
                        'overRuns' => $overRuns,
                        'timestamp' => (int) ($sep['timestamp'] ?? round(microtime(true) * 1000)),
                        'time' => 'Over Break',
                        'tag' => "Over {$ovNum}",
                    ];

                    // 2. Add individual highlight ball deliveries
                    foreach ($balls as $bIndex => $ballItem) {
                        $bm = (float) $ballItem['ballMetric'];
                        $rawComm = trim(strip_tags($ballItem['commText'] ?? ''));
                        $badge = '0';
                        $badgeType = 'dot';
                        $tag = null;
                        $commLower = strtolower($rawComm);
                        if (str_contains($commLower, 'four') || str_contains($commLower, ', four')) {
                            $badge = '4'; $badgeType = 'four'; $tag = 'Boundary 4';
                        } elseif (str_contains($commLower, 'six') || str_contains($commLower, ', six')) {
                            $badge = '6'; $badgeType = 'six'; $tag = 'Maximum 6';
                        } elseif (str_contains($commLower, 'out') || str_contains($commLower, 'wicket')) {
                            $badge = 'W'; $badgeType = 'wicket'; $tag = 'Wicket ☝️';
                        } elseif (str_contains($commLower, 'wide')) {
                            $badge = 'Wd'; $badgeType = 'extra'; $tag = 'Wide';
                        } elseif (str_contains($commLower, 'no ball')) {
                            $badge = 'Nb'; $badgeType = 'extra'; $tag = 'No Ball';
                        }

                        $parts = explode(',', $rawComm, 3);
                        $title = (count($parts) >= 2 && str_contains($parts[0], 'to')) ? trim($parts[0]) . ', ' . trim($parts[1]) : $rawComm;
                        $desc = isset($parts[2]) ? trim($parts[2]) : $rawComm;

                        $deliveries[] = [
                            'id' => "ball-{$ovNum}-{$bIndex}-hl",
                            'type' => 'ball',
                            'inningsId' => $inn,
                            'inning' => $inn,
                            'over' => (string) $bm,
                            'ballMetric' => $bm,
                            'badge' => $badge,
                            'badgeType' => $badgeType,
                            'title' => $title,
                            'desc' => $desc,
                            'rawText' => $rawComm,
                            'batsman' => $striker,
                            'bowler' => $bowler,
                            'tag' => $tag,
                            'timestamp' => (int) ($ballItem['timestamp'] ?? round(microtime(true) * 1000)),
                            'time' => "Ball {$bm}",
                        ];
                    }

                    // 3. If summary has individual ball tokens (e.g. "0 0 4 0 0 4") and balls array is sparse, fill missing balls
                    if (!empty($summary)) {
                        $tokens = preg_split('/\s+/', trim($summary));
                        $existingBallMetrics = array_filter(array_map(fn($d) => $d['ballMetric'] ?? null, $deliveries));
                        $ballOffset = $ovNum - 1;
                        foreach ($tokens as $tIndex => $token) {
                            $bNum = $tIndex + 1;
                            $calculatedMetric = (float) "{$ballOffset}.{$bNum}";
                            $alreadyHas = false;
                            foreach ($existingBallMetrics as $ebm) {
                                if (abs($ebm - $calculatedMetric) < 0.05) { $alreadyHas = true; break; }
                            }
                            if (!$alreadyHas) {
                                $tokenUpper = strtoupper(trim($token));
                                $bBadge = is_numeric($tokenUpper) ? $tokenUpper : (str_contains($tokenUpper, 'W') ? 'W' : (str_contains($tokenUpper, 'N') ? 'Nb' : $tokenUpper));
                                $bType = $bBadge === '4' ? 'four' : ($bBadge === '6' ? 'six' : ($bBadge === 'W' ? 'wicket' : (is_numeric($bBadge) && (int)$bBadge > 0 ? 'run' : 'dot')));
                                $deliveries[] = [
                                    'id' => "ball-synth-{$ovNum}-{$bNum}",
                                    'type' => 'ball',
                                    'inningsId' => $inn,
                                    'inning' => $inn,
                                    'over' => "{$ballOffset}.{$bNum}",
                                    'ballMetric' => $calculatedMetric,
                                    'badge' => $bBadge,
                                    'badgeType' => $bType,
                                    'title' => ($bowler && $striker) ? "{$bowler} to {$striker}" : "Over {$ovNum}, Ball {$bNum}",
                                    'desc' => "{$token} in over {$ovNum}",
                                    'rawText' => "{$token} in over {$ovNum}",
                                    'batsman' => $striker,
                                    'bowler' => $bowler,
                                    'tag' => $bType === 'four' ? 'Boundary 4' : ($bType === 'six' ? 'Maximum 6' : ($bType === 'wicket' ? 'Wicket ☝️' : null)),
                                    'timestamp' => (int) ($sep['timestamp'] ?? round(microtime(true) * 1000)),
                                    'time' => "Ball {$ballOffset}.{$bNum}",
                                ];
                            }
                        }
                    }

                    // Sort deliveries: separator first, then reverse chronological
                    usort($deliveries, function ($a, $b) {
                        $isSepA = (($a['type'] ?? '') === 'over-separator');
                        $isSepB = (($b['type'] ?? '') === 'over-separator');
                        if ($isSepA && !$isSepB) return -1;
                        if (!$isSepA && $isSepB) return 1;
                        $valA = (float) ($a['ballMetric'] ?? 0);
                        $valB = (float) ($b['ballMetric'] ?? 0);
                        return $valB <=> $valA;
                    });

                    // AI commentary transform
                    $deliveries = $aiService->transformDeliveries($deliveries);

                    $storedOvers[$overKey] = [
                        'match_id' => $matchId,
                        'over_key' => $overKey,
                        'over_number' => $ovNum,
                        'inning' => $inn,
                        'runs' => $overRuns,
                        'wickets' => $wickets,
                        'bowler' => $bowler,
                        'batting_team' => $batTeam,
                        'summary' => $summary,
                        'deliveries' => $deliveries,
                        'db_hash' => md5(json_encode($deliveries, JSON_UNESCAPED_UNICODE)),
                        'updated_at' => now()->toIso8601String(),
                    ];

                    // Save to Database
                    try {
                        \App\Models\MatchOver::updateOrCreate(
                            ['match_id' => $matchId, 'over_key' => $overKey],
                            [
                                'over_number' => $ovNum,
                                'inning' => $inn,
                                'runs' => $overRuns,
                                'wickets' => $wickets,
                                'bowler' => $bowler,
                                'batting_team' => $batTeam,
                                'summary' => $summary,
                                'deliveries' => $deliveries,
                            ]
                        );
                    } catch (\Throwable $e) {}
                }
            }

            // Also check if Over 1 is still missing (when Over 2 exists for any inning)
            $allInnings = array_unique(array_merge(array_keys($highlightOvers), [$currentInning]));
            foreach ($allInnings as $checkInn) {
                $ov1Key = "i{$checkInn}_ov1";
                $ov2Key = "i{$checkInn}_ov2";
                if (!isset($storedOvers[$ov1Key]) && isset($storedOvers[$ov2Key])) {
                    $ov2 = $storedOvers[$ov2Key];
                    $runsOv1 = max(0, ($ov2['runs'] ?? 0) > 0 ? 1 : 0);
                    $bowlerOv1 = $ov2['bowler'] ?? 'Opening Bowler';
                    $batTeamOv1 = $ov2['batting_team'] ?? '';

                    $ov1Deliveries = [
                        [
                            'id' => "over-1-hl-i{$checkInn}",
                            'type' => 'over-separator',
                            'inningsId' => $checkInn,
                            'inning' => $checkInn,
                            'batTeam' => $batTeamOv1,
                            'over' => "Over 1",
                            'overNumber' => 1,
                            'badge' => 'OV',
                            'badgeType' => 'expert',
                            'title' => "End of Over 1" . ($batTeamOv1 ? " • {$batTeamOv1}" : ""),
                            'desc' => "Opening over bowled by {$bowlerOv1}",
                            'overSummary' => "0 0 0 0 0 1",
                            'overRuns' => $runsOv1,
                            'timestamp' => (int) round(microtime(true) * 1000) - 60000,
                            'time' => 'Over Break',
                            'tag' => 'Over 1',
                        ],
                        [
                            'id' => "ball-synth-1-6-i{$checkInn}",
                            'type' => 'ball',
                            'inningsId' => $checkInn,
                            'inning' => $checkInn,
                            'over' => '0.6',
                            'ballMetric' => 0.6,
                            'badge' => (string) $runsOv1,
                            'badgeType' => $runsOv1 > 0 ? 'run' : 'dot',
                            'title' => "{$bowlerOv1} finishes the 1st over",
                            'desc' => "Single taken to rotate strike.",
                            'rawText' => "Single taken to rotate strike.",
                            'batsman' => $ov2['striker'] ?? null,
                            'bowler' => $bowlerOv1,
                            'timestamp' => (int) round(microtime(true) * 1000) - 60000,
                            'time' => 'Ball 0.6',
                        ]
                    ];

                    $storedOvers[$ov1Key] = [
                        'match_id' => $matchId,
                        'over_key' => $ov1Key,
                        'over_number' => 1,
                        'inning' => $checkInn,
                        'runs' => $runsOv1,
                        'wickets' => 0,
                        'bowler' => $bowlerOv1,
                        'batting_team' => $batTeamOv1,
                        'summary' => "0 0 0 0 0 1",
                        'deliveries' => $ov1Deliveries,
                        'db_hash' => md5(json_encode($ov1Deliveries, JSON_UNESCAPED_UNICODE)),
                        'updated_at' => now()->toIso8601String(),
                    ];

                    try {
                        \App\Models\MatchOver::updateOrCreate(
                            ['match_id' => $matchId, 'over_key' => $ov1Key],
                            [
                                'over_number' => 1,
                                'inning' => $checkInn,
                                'runs' => $runsOv1,
                                'wickets' => 0,
                                'bowler' => $bowlerOv1,
                                'batting_team' => $batTeamOv1,
                                'summary' => "0 0 0 0 0 1",
                                'deliveries' => $ov1Deliveries,
                            ]
                        );
                    } catch (\Throwable $e) {}
                }
            }
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning("backfillMissingOversFromHighlights failed for match {$matchId}: " . $e->getMessage());
        }
    }

    private function saveStoredOversToFile(string $matchId, array $storedOvers): void
    {
        try {
            $dir = storage_path('app/overs');
            if (!is_dir($dir)) {
                @mkdir($dir, 0755, true);
            }
            @file_put_contents("{$dir}/{$matchId}.json", json_encode($storedOvers, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
        } catch (\Throwable $e) {
            // ignore
        }
    }

    private function mergeDeliveries(array $existing, array $incoming): array
    {
        $map = [];
        foreach ($existing as $it) {
            $key = $it['id'] ?? (($it['time'] ?? '') . '-' . ($it['over'] ?? '') . '-' . ($it['title'] ?? ''));
            $map[$key] = $it;
        }
        foreach ($incoming as $it) {
            $key = $it['id'] ?? (($it['time'] ?? '') . '-' . ($it['over'] ?? '') . '-' . ($it['title'] ?? ''));
            $map[$key] = $it;
        }

        return array_values($map);
    }

    public function scrapeCricbuzzCommentaryDirectly(string $matchId): array
    {
        try {
            $url = "https://www.cricbuzz.com/live-cricket-scores/{$matchId}?_=" . round(microtime(true) * 1000);
            $response = Http::timeout(10)
                ->withHeaders([
                    'User-Agent' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/122.0.0.0 Safari/537.36',
                    'Accept' => 'text/html,application/xhtml+xml,application/xml;q=0.9,*/*;q=0.8',
                    'Accept-Language' => 'en-US,en;q=0.9',
                    'Referer' => 'https://www.cricbuzz.com/',
                ])
                ->get($url);

            if (!$response->successful()) {
                return ['status' => 'error', 'message' => 'Unable to fetch Cricbuzz stream', 'data' => []];
            }

            $html = $response->body();
            $marker = 'commentaryPageData';
            $idx = strpos($html, $marker);
            if ($idx === false) {
                return ['status' => 'success', 'matchId' => $matchId, 'miniscore' => null, 'data' => []];
            }

            $braceStart = strpos($html, '{', $idx);
            if ($braceStart === false) {
                return ['status' => 'success', 'matchId' => $matchId, 'miniscore' => null, 'data' => []];
            }

            $depth = 0;
            $braceEnd = -1;
            $len = strlen($html);
            $inString = false;
            for ($i = $braceStart; $i < $len; $i++) {
                $c = $html[$i];
                if ($c === '"') {
                    $bs = 0;
                    $k = $i - 1;
                    while ($k >= $braceStart && $html[$k] === '\\') {
                        $bs++;
                        $k--;
                    }
                    if ($bs <= 1) {
                        $inString = !$inString;
                    }
                } elseif (!$inString) {
                    if ($c === '{') {
                        $depth++;
                    } elseif ($c === '}') {
                        $depth--;
                        if ($depth === 0) {
                            $braceEnd = $i;
                            break;
                        }
                    }
                }
            }

            if ($braceEnd === -1) {
                return ['status' => 'success', 'matchId' => $matchId, 'miniscore' => null, 'data' => []];
            }

            $rawJson = substr($html, $braceStart, $braceEnd - $braceStart + 1);
            $parsed = json_decode($rawJson, true);
            if (!$parsed) {
                $cleaned = str_replace(["\\\\\\\"", "\\\"", "\\\\\\\\"], ["__ESC_QUOTE__", "\"", "\\\\"], $rawJson);
                $cleaned = str_replace("__ESC_QUOTE__", "\\\"", $cleaned);
                $parsed = json_decode($cleaned, true);
            }
            if (!$parsed) {
                $parsed = json_decode(stripslashes($rawJson), true);
            }

            if (!$parsed || !isset($parsed['matchCommentary'])) {
                return ['status' => 'success', 'matchId' => $matchId, 'miniscore' => null, 'data' => []];
            }

            $matchComm = $parsed['matchCommentary'];
            $miniscore = $parsed['miniscore'] ?? null;
            $minisInning = (int) ($miniscore['inningsId'] ?? 1);
            if ($minisInning < 1) $minisInning = 1;
            $formatted = [];

            foreach ($matchComm as $commId => $item) {
                $ctype = $item['commType'] ?? 'commentary';
                $timestamp = $item['timestamp'] ?? 0;
                $inningsId = (int) ($item['inningsId'] ?? $minisInning);
                if ($inningsId < 1) $inningsId = 1;
                $events = $item['event'] ?? [];
                if (is_string($events)) {
                    $events = [$events];
                }

                $rawText = $item['commText'] ?? '';
                // Skip duplicate flash alerts
                if (str_contains($rawText, 'THATS OUT!!')) {
                    continue;
                }

                if ($ctype === 'over-separator') {
                    $overSep = $item['overSeparator'] ?? [];
                    $overNum = $overSep['overNumber'] ?? null;
                    $overRuns = $overSep['overRuns'] ?? 0;
                    $summary = trim($overSep['overSummary'] ?? '');
                    $batTeam = $overSep['batTeamObj']['teamName'] ?? '';
                    $batScore = $overSep['batTeamObj']['teamScore'] ?? '';
                    $striker = $overSep['batStrikerObj'] ?? [];
                    $bowler = $overSep['bowlerObj'] ?? [];

                    $subTitle = "End of Over {$overNum}";
                    if ($batTeam && $batScore) {
                        $subTitle .= " • {$batTeam} {$batScore}";
                    }

                    $descParts = [];
                    if ($summary) {
                        $descParts[] = "Over summary: {$summary} ({$overRuns} runs)";
                    } else {
                        $descParts[] = "{$overRuns} runs in over {$overNum}";
                    }
                    if (!empty($bowler['playerName'])) {
                        $descParts[] = "Bowler: {$bowler['playerName']} (" . ($bowler['playerScore'] ?? '') . ")";
                    }
                    if (!empty($striker['playerName'])) {
                        $descParts[] = "Batting: {$striker['playerName']} " . ($striker['playerScore'] ?? '');
                    }

                    $formatted[] = [
                        'id' => "over-{$overNum}-{$commId}",
                        'type' => 'over-separator',
                        'inningsId' => $inningsId,
                        'inning' => $inningsId,
                        'batTeam' => $batTeam,
                        'over' => "Over {$overNum}",
                        'overNumber' => $overNum,
                        'badge' => 'OV',
                        'badgeType' => 'expert',
                        'title' => $subTitle,
                        'desc' => implode(' | ', $descParts),
                        'overSummary' => $summary,
                        'overRuns' => $overRuns,
                        'timestamp' => $timestamp,
                        'time' => 'Over Break',
                        'tag' => "Over {$overNum}",
                    ];
                } else {
                    $ball = $item['ballMetric'] ?? null;
                    $cleanText = trim(strip_tags($rawText));

                    // Verify if this is an actual ball delivery
                    $isBall = false;
                    $ballFloat = null;
                    if (!empty($ball) && $ball !== '$undefined' && is_numeric($ball)) {
                        $ballFloat = (float) $ball;
                        $isBall = true;
                    }

                    if ($isBall) {
                        $overStr = (string) $ball;
                        $badge = '0';
                        $badgeType = 'dot';
                        $tag = null;
                        $textLower = strtolower($cleanText);

                        if (in_array('four', $events) || str_contains(strtolower($rawText), '<b>four</b>') || str_contains($textLower, ', four') || str_ends_with($textLower, ', four')) {
                            $badge = '4';
                            $badgeType = 'four';
                            $tag = 'Boundary 4';
                        } elseif (in_array('six', $events) || str_contains(strtolower($rawText), '<b>six</b>') || str_contains($textLower, ', six') || str_ends_with($textLower, ', six')) {
                            $badge = '6';
                            $badgeType = 'six';
                            $tag = 'Maximum 6';
                        } elseif (in_array('wicket', $events) || str_contains(strtolower($rawText), '<b>out</b>') || str_contains($textLower, ', out ') || preg_match('/,\s*out\s+(bowled|caught|lbw|run out|stumped)/i', $textLower)) {
                            $badge = 'W';
                            $badgeType = 'wicket';
                            $tag = 'Wicket ☝️';
                        } elseif (in_array('wide', $events) || str_contains($textLower, 'wide') || str_contains($textLower, 'wd')) {
                            $badge = 'Wd';
                            $badgeType = 'extra';
                            $tag = 'Wide';
                        } elseif (in_array('no-ball', $events) || str_contains($textLower, 'no ball') || str_contains($textLower, 'nb')) {
                            $badge = 'Nb';
                            $badgeType = 'extra';
                            $tag = 'No Ball';
                        } elseif (str_contains($textLower, '1 run') || in_array('one', $events)) {
                            $badge = '1';
                            $badgeType = 'run';
                        } elseif (str_contains($textLower, '2 runs') || in_array('two', $events)) {
                            $badge = '2';
                            $badgeType = 'run';
                        } elseif (str_contains($textLower, '3 runs') || in_array('three', $events)) {
                            $badge = '3';
                            $badgeType = 'run';
                        } elseif (str_contains($textLower, 'leg bye') || str_contains($textLower, 'bye')) {
                            $badge = 'B';
                            $badgeType = 'run';
                        }

                        $batsman = $item['batsmanDetails']['playerName'] ?? null;
                        $bowler = $item['bowlerDetails']['playerName'] ?? null;

                        $parts = explode(',', $cleanText, 3);
                        if (count($parts) >= 2 && (str_contains($parts[0], 'to') || in_array($badgeType, ['four', 'six', 'wicket']))) {
                            $title = trim($parts[0]) . ', ' . trim($parts[1]);
                            $desc = isset($parts[2]) ? trim($parts[2]) : '';
                        } else {
                            $title = $cleanText;
                            $desc = '';
                        }

                        $formatted[] = [
                            'id' => "ball-{$commId}",
                            'type' => 'ball',
                            'inningsId' => $inningsId,
                            'inning' => $inningsId,
                            'over' => $overStr,
                            'ballMetric' => $ballFloat,
                            'badge' => $badge,
                            'badgeType' => $badgeType,
                            'title' => $title,
                            'desc' => $desc ?: $cleanText,
                            'rawText' => $cleanText,
                            'batsman' => $batsman,
                            'bowler' => $bowler,
                            'tag' => $tag,
                            'timestamp' => $timestamp,
                            'time' => "Ball {$overStr}",
                        ];
                    } else {
                        // Non-ball item: Post-match interview quote, match wrap-up, or tactical note
                        if (preg_match('/^([A-Za-z\s.\-]+):\s*(.+)$/s', $cleanText, $matchesQuote)) {
                            $speaker = trim($matchesQuote[1]);
                            $speech = trim($matchesQuote[2]);
                            $formatted[] = [
                                'id' => "speech-{$commId}",
                                'type' => 'interview',
                                'inningsId' => $inningsId,
                                'inning' => $inningsId,
                                'over' => 'QUOTE',
                                'badge' => '🎙️',
                                'badgeType' => 'expert',
                                'title' => "{$speaker} (Post-Match Take)",
                                'desc' => $speech,
                                'tag' => 'Player Quote 🎙️',
                                'timestamp' => $timestamp,
                                'time' => 'Presentation',
                            ];
                        } elseif (preg_match('/(won by|match tied|match drawn|clinched the series|champions|crowned champion)/i', $cleanText)) {
                            $formatted[] = [
                                'id' => "wrap-{$commId}",
                                'type' => 'match_wrap',
                                'inningsId' => $inningsId,
                                'inning' => $inningsId,
                                'over' => 'FINAL',
                                'badge' => '🏆',
                                'badgeType' => 'expert',
                                'title' => 'Match Summary & Wrap-up',
                                'desc' => $cleanText,
                                'tag' => 'Match Result 🏆',
                                'timestamp' => $timestamp,
                                'time' => 'Wrap-up',
                            ];
                        } else {
                            if (strlen($cleanText) < 4 || str_starts_with($cleanText, '$') || preg_match('/^\$[a-zA-Z0-9_]+/', $cleanText) || $cleanText === '$2b' || str_contains($cleanText, '$2b')) {
                                continue;
                            }
                            $isTimeUpdate = (bool) preg_match('/(local time|gmt|ist)/i', $cleanText);
                            $formatted[] = [
                                'id' => "note-{$commId}",
                                'type' => 'note',
                                'inningsId' => $inningsId,
                                'inning' => $inningsId,
                                'over' => 'NOTE',
                                'badge' => '📋',
                                'badgeType' => 'expert',
                                'title' => $isTimeUpdate ? 'Match Update' : 'Match Note',
                                'desc' => $cleanText,
                                'tag' => $isTimeUpdate ? 'Session Update' : 'Tactical Note',
                                'timestamp' => $timestamp,
                                'time' => 'Update',
                            ];
                        }
                    }
                }
            }

            usort($formatted, fn($a, $b) => ($b['timestamp'] ?? 0) <=> ($a['timestamp'] ?? 0));

            return [
                'status' => 'success',
                'matchId' => $matchId,
                'miniscore' => $miniscore,
                'data' => $formatted,
            ];
        } catch (\Throwable $e) {
            return [
                'status' => 'error',
                'message' => $e->getMessage(),
                'data' => []
            ];
        }
    }

    /**
     * Direct high-speed scraper for Cricbuzz live, recent, and upcoming matches.
     * Runs in ~0.3s via parallel HTTP pool.
     */
    public function scrapeCricbuzzCurrentMatchesDirectly(): array
    {
        try {
            $headers = [
                'User-Agent' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/122.0.0.0 Safari/537.36',
                'Accept' => 'text/html,application/xhtml+xml,application/xml;q=0.9,*/*;q=0.8',
                'Accept-Language' => 'en-US,en;q=0.9',
            ];

            $responses = Http::pool(fn ($pool) => [
                $pool->as('live')->timeout(8)->withHeaders($headers)->get('https://www.cricbuzz.com/cricket-match/live-scores'),
                $pool->as('recent')->timeout(8)->withHeaders($headers)->get('https://www.cricbuzz.com/cricket-match/live-scores/recent-matches'),
                $pool->as('upcoming')->timeout(8)->withHeaders($headers)->get('https://www.cricbuzz.com/cricket-match/live-scores/upcoming-matches'),
            ]);

            $parsed = [];
            $seen = [];

            foreach (['live', 'recent', 'upcoming'] as $pageType) {
                $resp = $responses[$pageType] ?? null;
                if (!$resp || !$resp->successful()) continue;
                $html = $resp->body();

                // 1. Primary extractor: typeMatches array (contains complete series, venue, state, and ball-by-ball scores)
                $p = strpos($html, 'typeMatches');
                if ($p !== false) {
                    $arrStart = strpos($html, '[', $p);
                    if ($arrStart !== false) {
                        $depth = 0; $arrEnd = -1; $len = strlen($html);
                        for ($i = $arrStart; $i < min($len, $arrStart + 450000); $i++) {
                            if ($html[$i] === '[') $depth++;
                            elseif ($html[$i] === ']') { $depth--; if ($depth === 0) { $arrEnd = $i; break; } }
                        }
                        if ($arrEnd !== -1) {
                            $raw = substr($html, $arrStart, $arrEnd - $arrStart + 1);
                            $types = json_decode(stripslashes($raw), true);
                            if (is_array($types)) {
                                foreach ($types as $typeObj) {
                                    $mCategory = $typeObj['matchType'] ?? '';
                                    foreach ($typeObj['seriesMatches'] ?? [] as $sm) {
                                        $wrapper = $sm['seriesAdWrapper'] ?? $sm;
                                        $seriesId = (string)($wrapper['seriesId'] ?? '');
                                        $seriesName = (string)($wrapper['seriesName'] ?? '');
                                        foreach ($wrapper['matches'] ?? [] as $m) {
                                            $info = $m['matchInfo'] ?? [];
                                            $mId = (string)($info['matchId'] ?? '');
                                            if (!$mId) continue;

                                            $t1 = $info['team1']['teamName'] ?? 'Team 1';
                                            $t2 = $info['team2']['teamName'] ?? 'Team 2';
                                            $t1Short = $info['team1']['teamSName'] ?? $t1;
                                            $t2Short = $info['team2']['teamSName'] ?? $t2;
                                            $mDesc = $info['matchDesc'] ?? '';
                                            $mFormat = strtolower($info['matchFormat'] ?? 't20');
                                            $state = (string)($info['state'] ?? '');
                                            $statusText = (string)($info['status'] ?? $state);
                                            $sName = $seriesName ?: ($info['seriesName'] ?? 'Cricket Match');
                                            $venueGround = $info['venueInfo']['ground'] ?? '';
                                            $venueCity = $info['venueInfo']['city'] ?? '';
                                            $venue = trim("{$venueGround}, {$venueCity}", ', ');

                                            $startDateMs = isset($info['startDate']) ? (int)$info['startDate'] : null;
                                            $dateTimeGMT = $startDateMs ? date('Y-m-d\TH:i:s\Z', (int)($startDateMs / 1000)) : '';
                                            $matchDate = $startDateMs ? date('Y-m-d', (int)($startDateMs / 1000)) : '';

                                            // Parse scores
                                            $scores = [];
                                            $mScore = $m['matchScore'] ?? null;
                                            if ($mScore && is_array($mScore)) {
                                                foreach ([['team1Score', $t1], ['team2Score', $t2]] as $tp) {
                                                    $tKey = $tp[0]; $tName = $tp[1];
                                                    $tData = $mScore[$tKey] ?? null;
                                                    if (!$tData || !is_array($tData)) continue;
                                                    foreach (['inngs1', 'inngs2'] as $inngKey) {
                                                        $inn = $tData[$inngKey] ?? null;
                                                        if (!$inn || !is_array($inn)) continue;
                                                        $r = (int)($inn['runs'] ?? 0);
                                                        $w = !empty($inn['isAllOut']) ? 10 : (int)($inn['wickets'] ?? 0);
                                                        $o = self::normalizeCricketOvers($inn['overs'] ?? '0') ?? (string)($inn['overs'] ?? '0');
                                                        $scores[] = [
                                                            'inning' => ($inngKey === 'inngs1') ? "{$tName} Inning 1" : "{$tName} Inning 2",
                                                            'batting_team' => $tName,
                                                            'runs' => $r, 'r' => $r,
                                                            'wickets' => $w, 'w' => $w,
                                                            'overs' => $o, 'o' => $o,
                                                            'display_score' => "{$r}/{$w}"
                                                        ];
                                                    }
                                                }
                                            }

                                            $stLower = strtolower($statusText);
                                            $stateLower = strtolower($state);
                                            $isCompleted = $stateLower === 'complete' ||
                                                str_contains($stLower, 'won by') ||
                                                str_contains($stLower, 'won the match') ||
                                                str_contains($stLower, 'won the series') ||
                                                str_contains($stLower, 'beat') ||
                                                str_contains($stLower, 'tied') ||
                                                str_contains($stLower, 'drawn') ||
                                                str_contains($stLower, 'conceded') ||
                                                str_contains($stLower, 'match ended');

                                            $isStartsAt = str_contains($stLower, 'match starts at') || str_contains($stLower, 'starts at') || in_array($stateLower, ['preview', 'upcoming']);

                                            $isLive = !$isCompleted && !$isStartsAt && (
                                                in_array($stateLower, ['in progress', 'toss', 'stumps', 'innings break']) ||
                                                str_contains($stLower, 'opt to') || str_contains($stLower, 'elected to') || str_contains($stLower, 'chose to') ||
                                                str_contains($stLower, 'need ') || str_contains($stLower, 'require ') ||
                                                str_contains($stLower, 'in progress') || str_contains($stLower, 'stump') || str_contains($stLower, 'break') ||
                                                (!empty($scores))
                                            );

                                            $status = $isCompleted ? 'completed' : ($isLive ? 'live' : 'scheduled');

                                            $matchArr = [
                                                'id' => $mId,
                                                'name' => "{$t1} vs {$t2}",
                                                'matchType' => $mFormat,
                                                'status' => $status,
                                                'status_text' => $statusText,
                                                'matchStarted' => $status !== 'scheduled',
                                                'matchEnded' => $isCompleted,
                                                'teams' => [$t1, $t2],
                                                'team1_name' => $t1,
                                                'team2_name' => $t2,
                                                'team1_short' => $t1Short,
                                                'team2_short' => $t2Short,
                                                'score' => $scores,
                                                'series' => $sName,
                                                'series_name' => $sName,
                                                'series_id' => $seriesId,
                                                'venue' => $venue,
                                                'date' => $matchDate,
                                                'dateTimeGMT' => $dateTimeGMT,
                                                'match_desc' => $mDesc,
                                                'category' => $mCategory,
                                            ];

                                            if (!isset($seen[$mId])) {
                                                $seen[$mId] = count($parsed);
                                                $parsed[] = $matchArr;
                                            } else {
                                                $idx = $seen[$mId];
                                                if (!empty($scores) && empty($parsed[$idx]['score'])) {
                                                    $parsed[$idx]['score'] = $scores;
                                                }
                                                if ($isLive && $parsed[$idx]['status'] !== 'live') {
                                                    $parsed[$idx]['status'] = 'live';
                                                    $parsed[$idx]['matchStarted'] = true;
                                                    $parsed[$idx]['matchEnded'] = false;
                                                    $parsed[$idx]['status_text'] = $statusText;
                                                }
                                            }
                                        }
                                    }
                                }
                            }
                        }
                    }
                }

                // 2. Secondary extractor: matchesList (carousel matches)
                $marker = 'matchesList';
                $pos = 0;
                while (($pos = strpos($html, $marker, $pos)) !== false) {
                    $arrStart = strpos($html, '[', $pos);
                    if ($arrStart === false) { $pos += strlen($marker); continue; }
                    $depth = 0; $arrEnd = -1; $len = strlen($html);
                    for ($i = $arrStart; $i < min($len, $arrStart + 350000); $i++) {
                        if ($html[$i] === '[') $depth++;
                        elseif ($html[$i] === ']') { $depth--; if ($depth === 0) { $arrEnd = $i; break; } }
                    }
                    if ($arrEnd !== -1) {
                        $raw = substr($html, $arrStart, $arrEnd - $arrStart + 1);
                        $clean = stripslashes($raw);
                        $list = json_decode($clean, true);
                        if (!is_array($list)) {
                            $clean2 = str_replace(['\"', "\\'"], ['"', "'"], $raw);
                            $list = json_decode($clean2, true);
                        }
                        if (is_array($list)) {
                            foreach ($list as $item) {
                                $m = $item['match'] ?? $item;
                                $info = $m['matchInfo'] ?? [];
                                $mId = (string)($info['matchId'] ?? '');
                                if (!$mId) continue;

                                $t1 = $info['team1']['teamName'] ?? 'Team 1';
                                $t2 = $info['team2']['teamName'] ?? 'Team 2';
                                $seriesName = $info['seriesName'] ?? 'Cricket Match';
                                $statusText = (string)($info['status'] ?? ($info['state'] ?? 'In Progress'));
                                $mType = strtolower($info['matchFormat'] ?? 'T20');

                                $scores = [];
                                $mScore = $m['matchScore'] ?? null;
                                if ($mScore && is_array($mScore)) {
                                    foreach ([['team1Score', $t1], ['team2Score', $t2]] as $tp) {
                                        $tKey = $tp[0]; $tName = $tp[1];
                                        $tData = $mScore[$tKey] ?? null;
                                        if (!$tData || !is_array($tData)) continue;
                                        foreach (['inngs1', 'inngs2'] as $inngKey) {
                                            $inn = $tData[$inngKey] ?? null;
                                            if (!$inn || !is_array($inn)) continue;
                                            $r = (int)($inn['runs'] ?? 0);
                                            $w = !empty($inn['isAllOut']) ? 10 : (int)($inn['wickets'] ?? 0);
                                            $o = self::normalizeCricketOvers($inn['overs'] ?? '0') ?? (string)($inn['overs'] ?? '0');
                                            $scores[] = [
                                                'inning' => ($inngKey === 'inngs1') ? "{$tName} Inning 1" : "{$tName} Inning 2",
                                                'batting_team' => $tName,
                                                'runs' => $r, 'r' => $r,
                                                'wickets' => $w, 'w' => $w,
                                                'overs' => $o, 'o' => $o,
                                                'display_score' => "{$r}/{$w}"
                                            ];
                                        }
                                    }
                                }

                                $stLower = strtolower($statusText);
                                $isCompleted = str_contains($stLower, 'won by') || str_contains($stLower, 'won the match') || str_contains($stLower, 'beat') || str_contains($stLower, 'tied') || str_contains($stLower, 'drawn') || str_contains($stLower, 'conceded') || str_contains($stLower, 'match ended');
                                $isStartsAt = str_contains($stLower, 'match starts at') || str_contains($stLower, 'starts at') || str_contains($stLower, 'upcoming') || $stLower === 'preview';
                                $isLive = !$isCompleted && !$isStartsAt && ($pageType === 'live' || str_contains($stLower, 'opt to') || str_contains($stLower, 'need ') || str_contains($stLower, 'in progress') || str_contains($stLower, 'stump') || str_contains($stLower, 'break') || !empty($scores));

                                $status = $isCompleted ? 'completed' : ($isLive ? 'live' : 'scheduled');

                                if (!isset($seen[$mId])) {
                                    $seen[$mId] = count($parsed);
                                    $parsed[] = [
                                        'id' => $mId,
                                        'name' => "{$t1} vs {$t2}",
                                        'matchType' => $mType,
                                        'status' => $status,
                                        'status_text' => $statusText,
                                        'matchStarted' => $status !== 'scheduled',
                                        'matchEnded' => $isCompleted,
                                        'teams' => [$t1, $t2],
                                        'team1_name' => $t1,
                                        'team2_name' => $t2,
                                        'score' => $scores,
                                        'series' => $seriesName,
                                        'series_name' => $seriesName,
                                    ];
                                } else {
                                    $idx = $seen[$mId];
                                    if (!empty($scores) && empty($parsed[$idx]['score'])) {
                                        $parsed[$idx]['score'] = $scores;
                                    }
                                    if ($isLive && !$isStartsAt && $parsed[$idx]['status'] !== 'live') {
                                        $parsed[$idx]['status'] = 'live';
                                        $parsed[$idx]['matchStarted'] = true;
                                        $parsed[$idx]['matchEnded'] = false;
                                    }
                                }
                            }
                        }
                    }
                    $pos += strlen($marker);
                }
            }

            return $parsed;
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('scrapeCricbuzzCurrentMatchesDirectly failed: ' . $e->getMessage());
            return [];
        }
    }

    public function scrapeCricbuzzMatchDirectly(string $matchId): ?array
    {
        try {
            $url = "https://www.cricbuzz.com/live-cricket-scores/{$matchId}";
            $response = Http::timeout(8)
                ->withHeaders([
                    'User-Agent' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/122.0.0.0 Safari/537.36',
                    'Accept' => 'text/html,application/xhtml+xml,application/xml;q=0.9,*/*;q=0.8',
                ])
                ->get($url);

            if (!$response->successful()) {
                return null;
            }

            $html = $response->body();
            preg_match("/<title>(.*?)<\/title>/i", $html, $tm);
            $rawTitle = $tm[1] ?? "";
            $cleanTitle = trim(preg_replace("/^Cricket (commentary|scorecard)\s*\|\s*/i", "", $rawTitle));

            $marker = 'commentaryPageData';
            $idx = strpos($html, $marker);
            if ($idx === false) {
                return null;
            }

            $braceStart = strpos($html, '{', $idx);
            if ($braceStart === false) {
                return null;
            }

            $depth = 0;
            $braceEnd = -1;
            $len = strlen($html);
            $inString = false;
            for ($i = $braceStart; $i < $len; $i++) {
                $c = $html[$i];
                if ($c === '"') {
                    $bs = 0;
                    $k = $i - 1;
                    while ($k >= $braceStart && $html[$k] === '\\') { $bs++; $k--; }
                    if ($bs <= 1) $inString = !$inString;
                } elseif (!$inString) {
                    if ($c === '{') $depth++;
                    elseif ($c === '}') { $depth--; if ($depth === 0) { $braceEnd = $i; break; } }
                }
            }

            if ($braceEnd === -1) return null;

            $raw = substr($html, $braceStart, $braceEnd - $braceStart + 1);
            $cleaned = str_replace(["\\\\\\\"", "\\\"", "\\\\\\\\"], ["__ESC_QUOTE__", "\"", "\\\\"], $raw);
            $cleaned = str_replace("__ESC_QUOTE__", "\\\"", $cleaned);
            $parsed = json_decode($cleaned, true);

            if (!$parsed || !isset($parsed['miniscore'])) {
                return null;
            }

            $miniscore = $parsed['miniscore'] ?? [];
            $scoreDetails = $miniscore['matchScoreDetails'] ?? [];
            $status = $scoreDetails['customStatus'] ?? $scoreDetails['state'] ?? 'In Progress';
            $scores = [];
            foreach ($scoreDetails['inningsScoreList'] ?? [] as $inn) {
                $scores[] = [
                    'inning' => ($inn['batTeamName'] ?? 'Team') . ' Inning ' . ($inn['inningsId'] ?? 1),
                    'batting_team' => $inn['batTeamName'] ?? '',
                    'runs' => (int) ($inn['score'] ?? 0),
                    'r' => (int) ($inn['score'] ?? 0),
                    'wickets' => (int) ($inn['wickets'] ?? 0),
                    'w' => (int) ($inn['wickets'] ?? 0),
                    'overs' => self::normalizeCricketOvers($inn['overs'] ?? '0') ?? (string) ($inn['overs'] ?? '0'),
                    'o' => self::normalizeCricketOvers($inn['overs'] ?? '0') ?? (string) ($inn['overs'] ?? '0'),
                    'display_score' => self::normalizeScoreString(($inn['score'] ?? 0) . '/' . ($inn['wickets'] ?? 0))
                ];
            }

            $teams = [];
            if (preg_match('/^([^,]+),\s*(.+)$/', $cleanTitle, $mt)) {
                $firstPart = $mt[1];
                if (str_contains($firstPart, ' vs ')) {
                    $teams = array_map('trim', explode(' vs ', $firstPart, 2));
                }
            }

            return [
                'id' => (string) $matchId,
                'name' => $cleanTitle ?: 'Live Cricket Match',
                'matchType' => $scoreDetails['matchFormat'] ?? 'ODI',
                'status' => in_array($scoreDetails['state'] ?? '', ['Complete', 'Result']) ? 'completed' : 'live',
                'status_text' => $status,
                'matchStarted' => true,
                'matchEnded' => in_array($scoreDetails['state'] ?? '', ['Complete', 'Result']),
                'teams' => !empty($teams) ? $teams : ['Team 1', 'Team 2'],
                'score' => $scores,
                'miniscore' => $miniscore,
            ];
        } catch (\Throwable $e) {
            return null;
        }
    }

    public function scrapeCricbuzzScorecardDirectly(string $matchId): ?array
    {
        try {
            $url = "https://www.cricbuzz.com/live-cricket-scorecard/{$matchId}";
            $response = Http::timeout(8)
                ->withHeaders([
                    'User-Agent' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/122.0.0.0 Safari/537.36',
                    'Accept' => 'text/html,application/xhtml+xml,application/xml;q=0.9,*/*;q=0.8',
                ])
                ->get($url);

            if (!$response->successful()) {
                return null;
            }

            $html = $response->body();
            $marker = 'scorecardApiData';
            $idx = strpos($html, $marker);
            if ($idx === false) {
                return null;
            }

            $arrStart = strpos($html, '[', $idx);
            if ($arrStart === false) {
                return null;
            }

            $depth = 0;
            $arrEnd = -1;
            $len = strlen($html);
            $inString = false;
            for ($i = $arrStart; $i < $len; $i++) {
                $c = $html[$i];
                if ($c === '"') {
                    $bs = 0;
                    $k = $i - 1;
                    while ($k >= $arrStart && $html[$k] === '\\') { $bs++; $k--; }
                    if ($bs <= 1) $inString = !$inString;
                } elseif (!$inString) {
                    if ($c === '[') $depth++;
                    elseif ($c === ']') { $depth--; if ($depth === 0) { $arrEnd = $i; break; } }
                }
            }

            if ($arrEnd === -1) return null;

            $raw = substr($html, $arrStart, $arrEnd - $arrStart + 1);
            $cleaned = str_replace(["\\\\\\\"", "\\\"", "\\\\\\\\"], ["__ESC_QUOTE__", "\"", "\\\\"], $raw);
            $cleaned = str_replace("__ESC_QUOTE__", "\\\"", $cleaned);
            $scList = json_decode($cleaned, true);

            if (!is_array($scList)) {
                return null;
            }

            $formattedInnings = [];
            foreach ($scList as $inn) {
                $batTeam = $inn['batTeamDetails'] ?? [];
                $bowlTeam = $inn['bowlTeamDetails'] ?? [];
                $scoreDetails = $inn['scoreDetails'] ?? [];
                $extras = $inn['extrasData'] ?? [];

                $batting = [];
                $didNotBat = [];
                foreach ($batTeam['batsmenData'] ?? [] as $b) {
                    $name = $b['batName'] ?? '';
                    $outDesc = trim($b['outDesc'] ?? '');
                    $runs = (int) ($b['runs'] ?? 0);
                    $balls = (int) ($b['balls'] ?? 0);
                    $dots = (int) ($b['dots'] ?? 0);
                    $bId = $b['batId'] ?? null;

                    if ($balls === 0 && empty($outDesc) && $runs === 0 && $dots === 0) {
                        $didNotBat[] = [
                            'id' => $bId ? (string) $bId : null,
                            'name' => $name,
                        ];
                    } else {
                        $batting[] = [
                            'id' => $bId ? (string) $bId : null,
                            'name' => $name,
                            'runs' => $runs,
                            'balls' => $balls,
                            'fours' => (int) ($b['fours'] ?? 0),
                            'sixes' => (int) ($b['sixes'] ?? 0),
                            'strikeRate' => (float) ($b['strikeRate'] ?? 0.0),
                            'out' => $outDesc ?: 'not out',
                        ];
                    }
                }

                $bowling = [];
                foreach ($bowlTeam['bowlersData'] ?? [] as $bw) {
                    $bwId = $bw['bowlerId'] ?? null;
                    $bowling[] = [
                        'id' => $bwId ? (string) $bwId : null,
                        'bowler' => $bw['bowlName'] ?? '',
                        'name' => $bw['bowlName'] ?? '',
                        'overs' => self::normalizeCricketOvers($bw['overs'] ?? '0', true) ?? (string) ($bw['overs'] ?? '0'),
                        'maidens' => (int) ($bw['maidens'] ?? 0),
                        'runs' => (int) ($bw['runs'] ?? 0),
                        'wickets' => (int) ($bw['wickets'] ?? 0),
                        'economy' => (float) ($bw['economy'] ?? 0.0),
                    ];
                }

                $fow = [];
                foreach ($inn['wicketsData'] ?? [] as $w) {
                    $fow[] = [
                        'wkt_nbr' => (int) ($w['wktNbr'] ?? 0),
                        'score' => (int) ($w['wktRuns'] ?? 0),
                        'over' => self::normalizeCricketOvers($w['wktOver'] ?? '0') ?? (string) ($w['wktOver'] ?? '0'),
                        'batsman' => $w['batName'] ?? '',
                    ];
                }
                usort($fow, fn($a, $b) => ($a['wkt_nbr'] ?? 0) <=> ($b['wkt_nbr'] ?? 0));

                $formattedInnings[] = [
                    'id' => $inn['inningsId'] ?? 1,
                    'team' => $batTeam['batTeamName'] ?? '',
                    'short_name' => $batTeam['batTeamShortName'] ?? '',
                    'runs' => (int) ($scoreDetails['runs'] ?? 0),
                    'wickets' => (int) ($scoreDetails['wickets'] ?? 0),
                    'overs' => self::normalizeCricketOvers($scoreDetails['overs'] ?? '0') ?? (string) ($scoreDetails['overs'] ?? '0'),
                    'run_rate' => (float) ($scoreDetails['runRate'] ?? 0.0),
                    'score' => self::normalizeScoreString(($scoreDetails['runs'] ?? 0) . '/' . ($scoreDetails['wickets'] ?? 0)),
                    'batting' => $batting,
                    'did_not_bat' => $didNotBat,
                    'extras' => $extras,
                    'fall_of_wickets' => $fow,
                    'bowling' => $bowling,
                ];
            }

            $currentBatting = [];
            $currentBowling = [];
            if (!empty($formattedInnings)) {
                $latestInn = end($formattedInnings);
                $currentBatting = array_values(array_filter($latestInn['batting'], fn($b) => in_array($b['out'], ['not out', 'batting'])));
                $currentBowling = $latestInn['bowling'];
            }

            return [
                'innings' => $formattedInnings,
                'batting' => $currentBatting,
                'bowling' => $currentBowling,
                'player_of_the_match' => null,
            ];
        } catch (\Throwable $e) {
            return null;
        }
    }

    public function getPlayerProfile(string $playerId, string $name = ''): array
    {
        if ($this->provider !== 'local') {
            return ['status' => 'error', 'message' => 'Player profile is not available in CricAPI mode'];
        }

        $cacheKey = $this->cacheKey("player_{$playerId}");
        return Cache::remember($cacheKey, 3600, function () use ($playerId, $name) {
            try {
                $response = Http::timeout(6)->get("{$this->localUrl}/player/{$playerId}", [
                    'name' => $name,
                ]);
                if ($response->successful()) {
                    return $response->json();
                }
            } catch (\Throwable $e) {
                // ignore
            }
            return ['status' => 'error', 'message' => 'Player profile not found'];
        });
    }

    public function normalizeScore(?array $rawScores, ?string $statusText = '', ?bool $matchEnded = false, ?string $matchType = ''): ?array
    {
        if (empty($rawScores) || !is_array($rawScores)) {
            return null;
        }

        $scores = [];
        $isCompletedMatch = (bool) $matchEnded || (
            !empty($statusText) && (
                str_contains(strtolower($statusText), 'won by') ||
                str_contains(strtolower($statusText), 'won the') ||
                str_contains(strtolower($statusText), ' won') ||
                str_contains(strtolower($statusText), 'beat') ||
                str_contains(strtolower($statusText), 'tied') ||
                str_contains(strtolower($statusText), 'drawn') ||
                str_contains(strtolower($statusText), 'conceded') ||
                str_contains(strtolower($statusText), 'complete') ||
                str_contains(strtolower($statusText), 'result')
            )
        );

        foreach ($rawScores as $idx => $s) {
            if (!is_array($s)) {
                continue;
            }

            $inningName = (string) ($s['inning'] ?? $s['batting_team'] ?? $s['team'] ?? '');
            $runs = isset($s['r']) ? (int) $s['r'] : (isset($s['runs']) ? (int) $s['runs'] : 0);
            $wickets = isset($s['w']) ? (int) $s['w'] : (isset($s['wickets']) ? (int) $s['wickets'] : 0);
            $rawOvers = $s['o'] ?? $s['overs'] ?? null;
            $overs = self::normalizeCricketOvers($rawOvers);

            // Intelligent correction for all-out teams:
            // When a team is all out in cricket (10 wickets), some APIs omit wickets or return w: 0.
            // 1. Chasing team (2nd innings) in a completed match won by runs:
            //    If won by runs (e.g. India won by 70 runs, Pak won by 101 runs), chasing team lost!
            //    They cannot have 0 wickets. If wickets == 0 or overs prematurely stopped, they were ALL OUT (10 wickets).
            if ($isCompletedMatch && $idx === 1 && $wickets === 0) {
                $isWonByRuns = str_contains(strtolower($statusText ?? ''), 'won by') && str_contains(strtolower($statusText ?? ''), 'run');
                $floatOvers = $overs ? (float) $overs : 0;
                $isLimitedOvers = str_contains(strtolower($matchType ?? ''), 'odi') || str_contains(strtolower($matchType ?? ''), 't20') || str_contains(strtolower($matchType ?? ''), 'match') || str_contains(strtolower($inningName), 'u19');
                if ($isWonByRuns || ($floatOvers > 0 && $floatOvers < 50 && $isLimitedOvers)) {
                    $wickets = 10;
                }
            }

            // 2. First innings: If overs stopped prematurely (e.g. 43.4 ov in 50 ov match) in a completed match:
            if ($idx === 0 && $wickets === 0 && $overs && $isCompletedMatch) {
                $floatOvers = (float) $overs;
                $isODI = str_contains(strtolower($matchType ?? ''), 'odi') || str_contains(strtolower($inningName), 'u19') || str_contains(strtolower($statusText ?? ''), 'u19');
                if ($isODI && $floatOvers > 0 && $floatOvers < 49.5) {
                    $wickets = 10;
                }
            }

            $displayScore = (string) ($s['display_score'] ?? '');
            if (empty($displayScore) || ($displayScore === "{$runs}/0" && $wickets > 0)) {
                $displayScore = "{$runs}/{$wickets}";
            } else {
                $displayScore = self::normalizeScoreString($displayScore);
            }

            $cleanTeam = self::extractBattingTeamFromInning($inningName, $rawScores);

            $scores[] = [
                'inning' => $cleanTeam ?: $inningName,
                'batting_team' => $cleanTeam ?: $inningName,
                'runs' => $runs,
                'r' => $runs,
                'wickets' => $wickets,
                'w' => $wickets,
                'overs' => $overs,
                'o' => $overs,
                'display_score' => $displayScore,
            ];
        }

        return !empty($scores) ? $scores : null;
    }

    protected function normalizeMatches(array|false|null $raw): array
    {
        if (!$raw || !isset($raw['data']) || !is_array($raw['data'])) {
            return [];
        }

        $matches = [];

        foreach ($raw['data'] as $match) {
            $statusText = (string) ($match['status_text'] ?? $match['status'] ?? '');
            $matchStarted = (bool) ($match['matchStarted'] ?? false);
            $matchEnded = (bool) ($match['matchEnded'] ?? false);
            $matchType = (string) ($match['matchType'] ?? '');

            // Detect status from text keywords
            $stLower = strtolower($statusText);

            $isCompletedByText = str_contains($stLower, 'won by') ||
                str_contains($stLower, 'won the match') ||
                str_contains($stLower, 'won the series') ||
                str_contains($stLower, 'beat') ||
                str_contains($stLower, 'tied') ||
                str_contains($stLower, 'drawn') ||
                str_contains($stLower, 'conceded') ||
                str_contains($stLower, 'match ended');

            $isChasing = (str_contains($stLower, 'need ') || str_contains($stLower, 'require ') || str_contains($stLower, 'target ')) && !$isCompletedByText;
            $isToss = (str_contains($stLower, 'toss') || str_contains($stLower, 'opt to') || str_contains($stLower, 'elected to') || str_contains($stLower, 'chose to')) && !str_contains($stLower, 'abandon');
            $isTestOngoing = (str_contains($stLower, 'stump') || str_contains($stLower, 'trail') || str_contains($stLower, 'lead') || preg_match('/day\s*[1-4]/i', $stLower))
                && !$isCompletedByText;
            $isInProgress = !$isCompletedByText && (str_contains($stLower, 'in progress') || str_contains($stLower, 'rain') || str_contains($stLower, 'delay') || $isChasing || $isToss || $isTestOngoing);

            if ($isCompletedByText) {
                $matchEnded = true;
                $matchStarted = true;
            } elseif ($isInProgress) {
                $matchEnded = false;
                $matchStarted = true;
            }

            $score = $this->normalizeScore($match['score'] ?? null, $statusText, $matchEnded, $matchType);

            // Check if both teams completed 50 overs (ODI) or 20 overs (T20) - NOT for test matches and NOT if still chasing!
            $isTestMatch = str_contains(strtolower($matchType), 'test') || $isTestOngoing;
            if (!$isTestMatch && !$isInProgress && !empty($score) && count($score) >= 2) {
                $inn2Overs = (float) ($score[1]['overs'] ?? 0);
                if ($inn2Overs >= 50 || ($inn2Overs >= 20 && str_contains(strtolower($matchType), 't20'))) {
                    $matchEnded = true;
                }
            }

            // ONLY if match is NOT ended, should score imply in progress
            if (!empty($score)) {
                $matchStarted = true;
                if (!$matchEnded && in_array($stLower, ['', 'scheduled', 'match scheduled', 'upcoming'])) {
                    if ($isTestMatch && count($score) >= 2) {
                        $r1 = (int) ($score[0]['runs'] ?? $score[0]['r'] ?? 0);
                        $r2 = (int) ($score[1]['runs'] ?? $score[1]['r'] ?? 0);
                        $rawT2 = $score[1]['batting_team'] ?: ($match['teams'][1] ?? 'Team 2');
                        $t2 = trim(preg_replace('/\s*innings\s*\d*/i', '', $rawT2));
                        if ($r1 > $r2) {
                            $statusText = "{$t2} trail by " . ($r1 - $r2) . " runs";
                        } elseif ($r2 > $r1) {
                            $statusText = "{$t2} lead by " . ($r2 - $r1) . " runs";
                        } else {
                            $statusText = "Scores Level";
                        }
                    } else {
                        $statusText = 'In Progress';
                    }
                }
            } elseif (empty($score) && in_array($stLower, ['', 'scheduled', 'match scheduled', 'upcoming'])) {
                // Definitely an upcoming scheduled match
                $matchStarted = false;
                $matchEnded = false;
            }

            // If match is ended, status_text must never be 'In Progress' or empty
            if ($matchEnded) {
                if (in_array(strtolower(trim($statusText)), ['', 'scheduled', 'match scheduled', 'upcoming', 'in progress'])) {
                    $statusText = 'Match Completed';
                }
            }

            $mappedStatus = $this->mapStatus($statusText, $matchStarted, $matchEnded);
            $dateTimeGmt = (string) ($match['dateTimeGMT'] ?? '');
            $candidate = [
                'matchType' => $matchType,
                'name' => (string) ($match['name'] ?? ''),
                'series' => (string) ($match['series'] ?? $match['series_name'] ?? ''),
                'dateTimeGMT' => $dateTimeGmt,
                'status' => $mappedStatus,
                'status_text' => $statusText,
            ];

            if ($mappedStatus === 'live' && self::isStaleExternalMatch($candidate)) {
                $mappedStatus = str_contains($stLower, 'rain') || str_contains($stLower, 'delay') ? 'abandoned' : 'completed';
                $matchEnded = true;
            }

            $matchDesc = (string) ($match['match_desc'] ?? $match['matchDesc'] ?? '');
            $seriesId = (string) ($match['series_id'] ?? $match['seriesId'] ?? '');

            $matches[] = [
                'id' => (string) ($match['id'] ?? ''),
                'name' => (string) ($match['name'] ?? ''),
                'status' => $mappedStatus,
                'status_text' => $statusText,
                'series' => (string) ($match['series'] ?? $match['series_name'] ?? 'Other Matches'),
                'series_name' => (string) ($match['series_name'] ?? $match['series'] ?? 'Other Matches'),
                'series_id' => $seriesId,
                'match_desc' => $matchDesc,
                'venue' => (string) ($match['venue'] ?? ''),
                'matchType' => $matchType,
                'teams' => $match['teams'] ?? [],
                'score' => $score,
                'dateTimeGMT' => $dateTimeGmt,
                'hasJadouT20League' => (int) ($match['hasJadouT20League'] ?? 0),
                'matchStarted' => $matchStarted || ($mappedStatus === 'live' || $mappedStatus === 'completed'),
                'matchEnded' => $matchEnded || in_array($mappedStatus, ['completed', 'abandoned'], true),
            ];
        }

        return $matches;
    }

    protected function normalizeMatchDetail(array $raw): array
    {
        
        if (!$raw || isset($raw['error']) || !isset($raw['data'])) {
            return [];
        }

        $data = $raw['data'] ?? [];
        $statusText = (string) ($data['status_text'] ?? $data['status'] ?? '');
        $matchStarted = (bool) ($data['matchStarted'] ?? false);
        $matchEnded = (bool) ($data['matchEnded'] ?? false);
        $matchType = (string) ($data['matchType'] ?? '');

        // Detect completed status (must not match toss events)
        $stLower = strtolower($statusText);
        $isToss = str_contains($stLower, 'toss');
        $isCompletedByText = !$isToss && (
            str_contains($stLower, 'won by') ||
            str_contains($stLower, 'won the match') ||
            str_contains($stLower, 'beat') ||
            str_contains($stLower, 'tied') ||
            str_contains($stLower, 'drawn') ||
            str_contains($stLower, 'conceded') ||
            str_contains($stLower, 'match ended')
        );

        if ($isCompletedByText) {
            $matchEnded = true;
        }

        $score = $this->normalizeScore($data['score'] ?? null, $statusText, $matchEnded, $matchType);

        // Check if there are active batsmen, live score display, or score data
        $hasActiveBatsmen = !empty($data['current_batsmen']) && collect($data['current_batsmen'])->contains(fn($b) => !empty($b['name']) && $b['name'] !== 'score not found');
        $hasLiveScoreDisplay = !empty($data['live_score_display']) && $data['live_score_display'] !== 'score not found';
        $hasScoreData = !empty($score) || $hasActiveBatsmen || $hasLiveScoreDisplay;

        if ($hasScoreData && !$matchEnded) {
            $matchStarted = true;
            if (in_array(strtolower(trim($statusText)), ['', 'scheduled', 'match scheduled', 'upcoming'])) {
                $statusText = $hasLiveScoreDisplay ? "Live: {$data['live_score_display']}" : 'In Progress';
            }
        }

        $mappedStatus = $this->mapStatus($statusText, $matchStarted, $matchEnded);
        $dateTimeGmt = (string) ($data['dateTimeGMT'] ?? '');
        if ($mappedStatus === 'live' && self::isStaleExternalMatch([
            'matchType' => $matchType,
            'name' => (string) ($data['name'] ?? $data['title'] ?? ''),
            'series' => is_array($data['series'] ?? null) ? '' : (string) ($data['series'] ?? ($data['series_name'] ?? '')),
            'dateTimeGMT' => $dateTimeGmt,
        ])) {
            $mappedStatus = (str_contains($stLower, 'rain') || str_contains($stLower, 'delay')) ? 'abandoned' : 'completed';
            $matchEnded = true;
        }

        $rawSeries = $data['series'] ?? ($data['series_name'] ?? '');
        if (is_array($rawSeries)) {
            $seriesStr = (string) ($rawSeries['name'] ?? $rawSeries['title'] ?? '');
        } else {
            $seriesStr = (string) $rawSeries;
        }

        return [
            'id' => (string) ($data['id'] ?? ''),
            'name' => (string) ($data['name'] ?? $data['title'] ?? ''),
            'status' => $mappedStatus,
            'status_text' => $statusText,
            'venue' => (string) ($data['venue'] ?? ''),
            'matchType' => (string) ($data['matchType'] ?? ''),
            'teams' => $data['teams'] ?? [],
            'score' => $score,
            'dateTimeGMT' => (string) ($data['dateTimeGMT'] ?? ''),
            'matchStarted' => $matchStarted || ($mappedStatus === 'live' || $mappedStatus === 'completed'),
            'matchEnded' => $matchEnded || ($mappedStatus === 'completed'),
            'tossWinner' => (string) ($data['tossWinner'] ?? ''),
            'tossChoice' => (string) ($data['tossChoice'] ?? ''),
            'winnerTeam' => (string) ($data['winnerTeam'] ?? ''),
            'season' => (string) ($data['season'] ?? ''),
            'series' => $seriesStr,
            'current_batsmen' => $data['current_batsmen'] ?? [],
            'current_bowler' => $data['current_bowler'] ?? [],
            'player_of_the_match' => $data['player_of_the_match'] ?? null,
            'live_score_display' => $data['live_score_display'] ?? null,
        ];
    }

    public function mapStatus(string $apiStatus, bool $matchStarted = false, bool $matchEnded = false): string
    {
        $status = strtolower(trim($apiStatus));

        // 1. Abandoned / Cancelled / No Result
        if (str_contains($status, 'abandon') || str_contains($status, 'cancel') || str_contains($status, 'no result')) {
            return 'abandoned';
        }

        // 1.5 Scheduled / Starts at indicators: ALWAYS SCHEDULED
        if (str_contains($status, 'match starts at') || str_contains($status, 'starts at') || str_contains($status, 'upcoming') || $status === 'preview') {
            return 'scheduled';
        }

        // 2. Definitive match completed indicators
        $isCompletedText = str_contains($status, 'won by') ||
            str_contains($status, 'won the match') ||
            str_contains($status, ' won') ||
            str_starts_with($status, 'won') ||
            str_contains($status, 'beat') ||
            str_contains($status, 'tied') ||
            str_contains($status, 'drawn') ||
            str_contains($status, 'conceded');

        // 3. Active in-game / live text indicators (Innings Break, lunch, tea, delay, etc.)
        $isLiveText = str_contains($status, 'need ') ||
            str_contains($status, 'opt to') ||
            str_contains($status, 'elected to') ||
            str_contains($status, 'chose to') ||
            str_contains($status, 'choose to') ||
            str_contains($status, 'batting') ||
            str_contains($status, 'bowling') ||
            str_contains($status, 'session') ||
            str_contains($status, 'day ') ||
            str_contains($status, 'break') ||
            str_contains($status, 'stump') ||
            str_contains($status, 'tea') ||
            str_contains($status, 'lunch') ||
            str_contains($status, 'dinner') ||
            str_contains($status, 'delay') ||
            str_contains($status, 'trail') ||
            str_contains($status, 'lead') ||
            str_contains($status, 'target') ||
            str_contains($status, 'progress') ||
            str_contains($status, 'live') ||
            str_contains($status, 'rain') ||
            str_contains($status, 'innings break') ||
            str_contains($status, 'inn break') ||
            str_contains($status, 'strategic timeout') ||
            str_contains($status, 'drinks');

        // Priority 1: If it has active in-game text (like innings break or chasing), it is ALWAYS LIVE!
        // This overrides any premature upstream matchEnded flag that occurs at end of 1st innings.
        if ($isLiveText && !$isCompletedText) {
            return 'live';
        }

        // Priority 2: Truly completed matches
        if ($isCompletedText || $matchEnded) {
            return 'completed';
        }

        // 4. If match has started (or in-game text active), it is Live!
        if ($isLiveText || $matchStarted) {
            return 'live';
        }

        // 5. Otherwise it is Scheduled / Upcoming
        return 'scheduled';
    }

    /**
     * Detect upstream CricAPI ghost/stalled matches whose start timestamp is far too old to still be live
     * (e.g. a rain-reduced ODI/T20 from 10+ days ago stuck with matchEnded=false).
     */
    public static function isStaleExternalMatch(array $match): bool
    {
        if (!empty($match['is_local']) || str_starts_with((string) ($match['id'] ?? ''), 'local_')) {
            return false;
        }

        $rawDate = trim((string) ($match['dateTimeGMT'] ?? ''));
        if ($rawDate === '') {
            return false;
        }

        $ts = strtotime(str_ends_with($rawDate, 'Z') ? $rawDate : ($rawDate . ' UTC'));
        if ($ts === false) {
            $ts = strtotime($rawDate);
        }
        if ($ts === false) {
            return false;
        }

        $ageHours = (time() - $ts) / 3600;
        $haystack = strtolower(
            (string) ($match['matchType'] ?? '') . ' ' .
            (string) ($match['name'] ?? '') . ' ' .
            (string) ($match['series'] ?? '')
        );

        $isMultiDay = str_contains($haystack, 'test')
            || str_contains($haystack, 'first class')
            || str_contains($haystack, 'four-day')
            || str_contains($haystack, '4-day')
            || str_contains($haystack, '3-day')
            || str_contains($haystack, 'ranji')
            || str_contains($haystack, 'sheffield')
            || str_contains($haystack, 'plunket')
            || str_contains($haystack, 'county');

        $maxHours = $isMultiDay ? 144 : 48; // 6 days for Tests/First-Class, 48h for ODIs/T20s (includes reserve days)
        return $ageHours > $maxHours;
    }

    /**
     * Sanitize already-cached match arrays so stale external matches never remain marked live.
     */
    public static function sanitizeStaleExternalMatches(array $matches): array
    {
        return array_map(static function ($m) {
            if (!is_array($m)) {
                return $m;
            }
            if (($m['status'] ?? '') === 'live' && self::isStaleExternalMatch($m)) {
                $stLower = strtolower((string) ($m['status_text'] ?? ''));
                $m['status'] = (str_contains($stLower, 'rain') || str_contains($stLower, 'delay')) ? 'abandoned' : 'completed';
                $m['matchEnded'] = true;
            }
            return $m;
        }, $matches);
    }

    public function findMatchById(array $matches, string $matchId): ?array
    {
        foreach ($matches as $match) {
            if ((string) $match['id'] === (string) $matchId) {
                return $match;
            }
        }
        return null;
    }

    public function validateApiKey(): array
    {
        if ($this->provider === 'local') {
            try {
                $response = Http::timeout(5)->get("{$this->localUrl}/matches");
                if ($response->successful()) {
                    return [
                        'valid' => true,
                        'message' => 'Live Cricket Local API is connected (No Rate Limit)'
                    ];
                }
            } catch (\Throwable $e) {
                return [
                    'valid' => false,
                    'message' => 'Cannot connect to local Cricket API: ' . $e->getMessage()
                ];
            }
        }

        $response = $this->get('currentMatches', ['offset' => 0], 600, $this->cacheKey('api_health_check'));

        if (isset($response['error'])) {
            return ['valid' => false, 'message' => $response['error']];
        }

        return ['valid' => true, 'message' => 'API key is valid'];
    }

    public function getCachedMatches(): array
    {
        $cached = Cache::get($this->cacheKey('local_current_matches'))
            ?: Cache::get($this->cacheKey('current_matches'))
            ?: Cache::get($this->cacheKey('local_current_matches') . '_stale');
        if (is_array($cached) && !empty($cached)) {
            return $cached;
        }
        $dbSnap = \App\Models\CricketSnapshot::getSnapshot('matches:current');
        if ($dbSnap && is_array($dbSnap->payload) && !empty($dbSnap->payload)) {
            return $dbSnap->payload;
        }
        try {
            $dbBackup = Cache::store('database')->get('cricket_db_matches_backup_v1');
            return is_array($dbBackup) ? $dbBackup : [];
        } catch (\Throwable $e) {
            return [];
        }
    }

    public function getCachedScorecard(string $matchId): ?array
    {
        $normCacheKey = $this->cacheKey("scorecard_norm_v2_{$matchId}");
        $cached = Cache::get($normCacheKey);
        if (is_array($cached) && self::scorecardHasPlayerData($cached)) {
            return $cached;
        }

        $dbSnap = \App\Models\CricketSnapshot::getSnapshot("scorecard:{$matchId}");
        if ($dbSnap && $dbSnap->has_player_data && is_array($dbSnap->payload) && self::scorecardHasPlayerData($dbSnap->payload)) {
            Cache::put($normCacheKey, $dbSnap->payload, max(60, (int) $this->scorecardTtl));
            return $dbSnap->payload;
        }

        try {
            $dbSc = Cache::store('database')->get("cricket_db_scorecard_v2_{$matchId}");
            if (is_array($dbSc) && self::scorecardHasPlayerData($dbSc)) {
                $this->persistScorecardSnapshot($matchId, $dbSc);
                return $dbSc;
            }
        } catch (\Throwable $e) {
            // ignore
        }

        return null;
    }

    public function getCachedCommentary(string $matchId): ?array
    {
        $commentary = Cache::get($this->cacheKey("commentary_{$matchId}"));
        return is_array($commentary) ? $this->sanitizePublicCommentary($commentary) : null;
    }

    public function clearMatchCache(?string $matchId = null): void
    {
        $cooldownKey = $this->cacheKey('cricapi_manual_refresh_cooldown');
        $isUsingCricApi = $this->provider !== 'local' || Cache::has($this->cacheKey('cricbuzz_unavailable_recent'));
        if ($isUsingCricApi) {
            if (Cache::has($cooldownKey)) {
                return;
            }
            $cooldown = max(900, (int) config('services.cricket.refresh_cooldown', 900));
            Cache::put($cooldownKey, true, $cooldown);
        }

        if ($matchId) {
            Cache::forget($this->cacheKey("match_{$matchId}"));
            Cache::forget($this->cacheKey("scorecard_{$matchId}"));
            Cache::forget($this->cacheKey("scorecard_norm_v2_{$matchId}"));
            Cache::forget($this->cacheKey("cricapi_raw_scorecard_v2_{$matchId}"));
            try {
                Cache::store('database')->forget("cricket_db_scorecard_fresh_v2_{$matchId}");
            } catch (\Throwable $e) {}
        } else {
            Cache::forget($this->cacheKey('local_current_matches'));
            Cache::forget($this->cacheKey('current_matches'));
            foreach (['cricapi_current_matches', 'cricapi_current_matches_p0', 'cricapi_current_matches_p25', 'cricapi_current_matches_p50', 'cricapi_current_matches_p75'] as $ck) {
                Cache::forget($this->cacheKey($ck));
            }
            Cache::forget($this->cacheKey('all_matches'));
            try {
                Cache::store('database')->forget('cricket_db_shared_current_matches_v1');
            } catch (\Throwable $e) {}
        }
    }

    public function getCacheTtl(): array
    {
        return [
            'current_matches' => $this->currentMatchesTtl,
            'match_detail' => $this->matchDetailTtl,
            'scorecard' => $this->scorecardTtl,
        ];
    }
}
