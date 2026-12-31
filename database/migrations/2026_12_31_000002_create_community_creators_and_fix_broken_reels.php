<?php

use App\Services\CommunityCreatorService;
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
        if (!Schema::hasTable('users') || !Schema::hasTable('match_posts')) {
            return;
        }

        // 1. Seed 20 curated cricket creator profiles in users table
        CommunityCreatorService::ensureCuratedCreatorsExist();

        // 2. Link existing unowned match_posts (user_id IS NULL) to real creator User profiles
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

        // 3. Remove broken placeholder Instagram Reel links so cards render clean cricket highlights instead of dead embeds
        $brokenReelIds = [
            'C8q1Xy-p-oM',
            'C72xP8gIaK4',
            'C6yN12kL8pq',
            'C8rP5kLgT8a',
            'C79mKl0P9xQ',
            'C5sW8eFv0vY',
        ];

        $igRows = DB::table('match_posts')
            ->whereNotNull('insta_url')
            ->get(['id', 'insta_url', 'post_type']);

        foreach ($igRows as $row) {
            $url = (string) $row->insta_url;
            foreach ($brokenReelIds as $deadId) {
                if (str_contains($url, $deadId)) {
                    DB::table('match_posts')
                        ->where('id', $row->id)
                        ->update([
                            'insta_url' => null,
                            'post_type' => $row->post_type === 'instagram' ? 'highlight' : $row->post_type,
                        ]);
                    break;
                }
            }
        }

        try {
            Cache::forget('feed_latest_posts_v1');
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
        // Non-destructive profile linkage and broken reel cleanup
    }
};
