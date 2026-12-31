<?php

use App\Http\Controllers\Api\MatchPostController;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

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

        $pool = MatchPostController::curatedCricketImagePool();
        $deadIds = [
            'photo-1531415074868-036b107e7752',
            'photo-1562077772-3b12ab86a810',
        ];

        $rows = DB::table('match_posts')
            ->whereNull('user_id')
            ->whereNotNull('media_url')
            ->whereIn('post_type', ['meme', 'instagram', 'highlight'])
            ->orderByDesc('id')
            ->get(['id', 'match_id', 'post_type', 'content', 'media_url']);

        $seenBases = [];
        $poolIndex = 0;

        foreach ($rows as $row) {
            $url = trim((string) $row->media_url);
            if ($url === '' || str_starts_with($url, '/uploads/')) {
                continue;
            }

            $base = strtok($url, '?') ?: $url;
            $isDead = false;
            foreach ($deadIds as $dead) {
                if (str_contains($url, $dead)) {
                    $isDead = true;
                    break;
                }
            }

            if (!$isDead && !in_array($base, $seenBases, true)) {
                $seenBases[] = $base;
                continue;
            }

            // Pick next unused image from curated pool, or unique Pollinations cricket scene beyond pool size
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
                $snippet = preg_replace('/[^a-zA-Z0-9\s]/', ' ', substr((string) $row->content, 0, 80));
                $prompt = trim($snippet) !== ''
                    ? trim($snippet) . ', vibrant cricket match broadcast photography, no text, no watermark'
                    : 'dramatic floodlit cricket match action photography, no text, no watermark';
                $replacement = 'https://image.pollinations.ai/prompt/' . rawurlencode($prompt) . "?width=900&height=600&nologo=true&seed={$seed}";
                $seenBases[] = $replacement;
            }

            DB::table('match_posts')
                ->where('id', $row->id)
                ->update(['media_url' => $replacement]);
        }

        try {
            Cache::forget('feed_latest_posts_v1');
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
