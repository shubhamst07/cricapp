<?php

use App\Http\Controllers\Api\MatchPostController;
use App\Services\CommunityCreatorService;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        if (!Schema::hasTable('match_posts')) {
            return;
        }

        // 1. Widen media_url and insta_url on PostgreSQL/MySQL so long AI/CDN URLs never truncate
        try {
            $driver = DB::connection()->getDriverName();
            if ($driver === 'pgsql') {
                DB::statement('ALTER TABLE match_posts ALTER COLUMN media_url TYPE TEXT');
                DB::statement('ALTER TABLE match_posts ALTER COLUMN insta_url TYPE TEXT');
            } elseif (in_array($driver, ['mysql', 'mariadb'], true)) {
                DB::statement('ALTER TABLE match_posts MODIFY media_url TEXT NULL');
                DB::statement('ALTER TABLE match_posts MODIFY insta_url TEXT NULL');
            }
        } catch (\Throwable $e) {
            // Keep going on SQLite or if already TEXT
        }

        $pool = MatchPostController::curatedCricketImagePool();
        $deadIds = [
            'photo-1531415074868-036b107e7752',
            'photo-1562077772-3b12ab86a810',
        ];

        $communityEmails = array_map(
            static fn (array $p): string => $p['username'] . '@community.cricapp.in',
            CommunityCreatorService::curatedProfiles()
        );

        $communityUserIds = [];
        if (Schema::hasTable('users')) {
            $communityUserIds = DB::table('users')
                ->whereIn('email', $communityEmails)
                ->orWhere('email', 'like', '%@community.cricapp.in')
                ->pluck('id')
                ->all();
        }

        $rows = DB::table('match_posts')
            ->where(function ($q) use ($communityUserIds) {
                $q->whereNull('user_id');
                if (!empty($communityUserIds)) {
                    $q->orWhereIn('user_id', $communityUserIds);
                }
            })
            ->whereIn('post_type', ['meme', 'instagram', 'highlight', 'reel', 'image'])
            ->orderByDesc('id')
            ->get(['id', 'match_id', 'post_type', 'content', 'media_url']);

        $seenBases = [];
        $poolIndex = 0;

        foreach ($rows as $row) {
            $url = trim((string) ($row->media_url ?? ''));
            if ($url !== '' && str_starts_with($url, '/uploads/')) {
                continue;
            }

            $base = $url !== '' ? (strtok($url, '?') ?: $url) : '';
            $isDead = ($url === '');
            foreach ($deadIds as $dead) {
                if ($url !== '' && str_contains($url, $dead)) {
                    $isDead = true;
                    break;
                }
            }

            if (!$isDead && !in_array($base, $seenBases, true)) {
                $seenBases[] = $base;
                continue;
            }

            $replacement = null;
            foreach ($pool as $candidate) {
                $cBase = strtok($candidate, '?') ?: $candidate;
                if (!in_array($cBase, $seenBases, true)) {
                    $replacement = $candidate;
                    $seenBases[] = $cBase;
                    break;
                }
            }

            if ($replacement === null) {
                $seed = 500000 + ((int) $row->id * 37) + $poolIndex;
                $poolIndex++;
                $snippet = preg_replace('/[^a-zA-Z0-9\s]/', ' ', (string) $row->content);
                $shortSnippet = Str::limit(trim((string) $snippet), 50, '');
                $prompt = $shortSnippet !== ''
                    ? "{$shortSnippet} cricket match stadium photo no text"
                    : 'floodlit cricket stadium match action photo no text';
                $replacement = 'https://image.pollinations.ai/prompt/' . rawurlencode($prompt) . "?width=900&height=600&nologo=true&seed={$seed}";
                $seenBases[] = $replacement;
            }

            DB::table('match_posts')
                ->where('id', $row->id)
                ->update(['media_url' => $replacement]);
        }

        try {
            Cache::forget('feed_latest_posts_v1');
            Cache::forget('feed_latest_posts_v2');
            Cache::forget('dashboard_view_data_guest');
            Cache::forget('dashboard_view_data_guest_stale');
        } catch (\Throwable $e) {
            // ignore cache clear issues during migration
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        // Data normalization only; no schema rollback required.
    }
};
