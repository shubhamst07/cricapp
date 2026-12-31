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
     * Repair any existing PostgreSQL feed posts: widen URL columns, link all community creators,
     * strip all dead placeholder Instagram links, and ensure every post & highlight card has a unique image.
     */
    public function up(): void
    {
        if (!Schema::hasTable('users') || !Schema::hasTable('match_posts')) {
            return;
        }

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
            // ignore if already TEXT / SQLite
        }

        // 1. Ensure all 20 community creators exist
        CommunityCreatorService::ensureCuratedCreatorsExist();

        // 2. Link any remaining unowned seeded match_posts
        $orphanNames = DB::table('match_posts')
            ->whereNull('user_id')
            ->whereNotNull('user_name')
            ->select('user_name', 'team_tag')
            ->distinct()
            ->get();

        foreach ($orphanNames as $orphan) {
            $rawName = trim((string) $orphan->user_name);
            if ($rawName === '' || strcasecmp($rawName, 'Cricket Fan') === 0) {
                continue;
            }
            $creator = CommunityCreatorService::resolveOrCreateForName($rawName, $orphan->team_tag ?? null);
            DB::table('match_posts')
                ->whereNull('user_id')
                ->where('user_name', $orphan->user_name)
                ->update(['user_id' => $creator->id]);
        }

        // 3. Clear ALL broken / placeholder Instagram links from seeded posts
        $communityUserIds = DB::table('users')
            ->where('email', 'like', '%@community.cricapp.in')
            ->pluck('id')
            ->all();

        $igRows = DB::table('match_posts')
            ->whereNotNull('insta_url')
            ->where('insta_url', 'like', '%instagram.com/%')
            ->get(['id', 'user_id', 'user_name', 'content', 'insta_url', 'post_type']);

        foreach ($igRows as $row) {
            $url = (string) $row->insta_url;
            $content = (string) $row->content;
            $isCommunityOrSeeded = $row->user_id === null
                || in_array((int) $row->user_id, $communityUserIds, true)
                || str_contains($content, 'WHAT A GRAB!')
                || str_contains($content, 'REEL OF THE DAY')
                || str_contains($content, 'HIGH VOLTAGE T20')
                || str_contains($url, 'C8q1Xy-p-oM')
                || str_contains($url, 'C72xP8gIaK4')
                || str_contains($url, 'C6yN12kL8pq')
                || str_contains($url, 'C8rP5kLgT8a')
                || str_contains($url, 'C79mKl0P9xQ')
                || str_contains($url, 'C5sW8eFv0vY');

            if ($isCommunityOrSeeded) {
                DB::table('match_posts')
                    ->where('id', $row->id)
                    ->update([
                        'insta_url' => null,
                        'post_type' => $row->post_type === 'instagram' ? 'highlight' : $row->post_type,
                    ]);
            }
        }

        // 4. Deduplicate & diversify ALL seeded/community post images (newest-first)
        $pool = MatchPostController::curatedCricketImagePool();
        $deadIds = [
            'photo-1531415074868-036b107e7752',
            'photo-1562077772-3b12ab86a810',
        ];

        $rows = DB::table('match_posts')
            ->where(function ($q) use ($communityUserIds) {
                $q->whereNull('user_id');
                if (!empty($communityUserIds)) {
                    $q->orWhereIn('user_id', $communityUserIds);
                }
            })
            ->whereIn('post_type', ['meme', 'instagram', 'highlight', 'reel', 'image'])
            ->orderByDesc('id')
            ->get(['id', 'content', 'media_url']);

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
                $seed = 700000 + ((int) $row->id * 41) + $poolIndex;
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
            // ignore
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        // Data repair migration
    }
};
