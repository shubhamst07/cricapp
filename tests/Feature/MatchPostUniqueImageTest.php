<?php

namespace Tests\Feature;

use App\Models\MatchPost;
use App\Models\User;
use App\Services\CricketDataService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Mockery;
use Tests\TestCase;

class MatchPostUniqueImageTest extends TestCase
{
    use RefreshDatabase;

    public function test_seeded_match_posts_receive_unique_non_repeating_images_across_matches(): void
    {
        Cache::flush();

        $mockCricket = Mockery::mock(CricketDataService::class)->makePartial();
        $mockCricket->shouldReceive('getCurrentMatches')->andReturn([
            ['id' => 'match-odi-1', 'name' => 'India vs Sri Lanka, 2nd ODI', 'matchType' => 'odi', 'teams' => ['India', 'Sri Lanka'], 'venue' => 'Bengaluru'],
            ['id' => 'match-t20-2', 'name' => 'Australia vs England, 1st T20I', 'matchType' => 't20', 'teams' => ['Australia', 'England'], 'venue' => 'Sydney'],
            ['id' => 'match-test-3', 'name' => 'Australia vs New Zealand, 2nd Test', 'matchType' => 'test', 'teams' => ['Australia', 'New Zealand'], 'venue' => 'Adelaide'],
        ]);
        $mockCricket->shouldReceive('getMatchScorecard')->andReturn(['status' => 'success', 'data' => ['batting' => [], 'bowling' => [], 'innings' => []]]);
        $this->app->instance(CricketDataService::class, $mockCricket);

        $this->getJson('/api/matches/match-odi-1/posts')->assertOk();
        $this->getJson('/api/matches/match-t20-2/posts')->assertOk();
        $this->getJson('/api/matches/match-test-3/posts')->assertOk();

        $mediaUrls = MatchPost::whereNotNull('media_url')->pluck('media_url')->all();
        $this->assertGreaterThanOrEqual(8, count($mediaUrls));

        $uniqueUrls = array_unique($mediaUrls);
        $this->assertCount(count($mediaUrls), $uniqueUrls, 'All seeded match posts should have unique media_url values.');
    }

    public function test_diversify_migration_deduplicates_existing_seeded_post_images_without_touching_user_posts(): void
    {
        $user = User::factory()->create();
        $dupUrl = 'https://images.unsplash.com/photo-1540747913346-19e32dc3e97e?w=800&auto=format&fit=crop&q=80';

        $p1 = MatchPost::create([
            'match_id' => 'm1',
            'user_id' => null,
            'user_name' => 'Viral Cricket Reels 🎬',
            'content' => 'WHAT A GRAB!',
            'post_type' => 'instagram',
            'media_url' => $dupUrl,
        ]);

        $p2 = MatchPost::create([
            'match_id' => 'm1',
            'user_id' => null,
            'user_name' => 'Cricket Memes Hub 😂',
            'content' => 'Watching with chai-samosa!',
            'post_type' => 'meme',
            'media_url' => $dupUrl,
        ]);

        $userPost = MatchPost::create([
            'match_id' => 'm1',
            'user_id' => $user->id,
            'user_name' => $user->name,
            'content' => 'My custom stadium pic!',
            'post_type' => 'meme',
            'media_url' => $dupUrl,
        ]);

        $migration = require database_path('migrations/2026_12_31_000001_diversify_seeded_match_post_images.php');
        $migration->up();

        $p1Fresh = DB::table('match_posts')->where('id', $p1->id)->value('media_url');
        $p2Fresh = DB::table('match_posts')->where('id', $p2->id)->value('media_url');
        $userFresh = DB::table('match_posts')->where('id', $userPost->id)->value('media_url');

        $this->assertNotSame($p1Fresh, $p2Fresh);
        $this->assertSame($dupUrl, $userFresh);
    }

    public function test_repair_migration_fixes_over_twenty_duplicate_posts_and_clears_broken_ig_links(): void
    {
        $dupUrl = 'https://images.unsplash.com/photo-1540747913346-19e32dc3e97e?w=800&auto=format&fit=crop&q=80';
        $createdIds = [];

        for ($i = 1; $i <= 24; $i++) {
            $isReel = ($i % 2 === 0);
            $post = MatchPost::create([
                'match_id' => 'm-bulk',
                'user_id' => null,
                'user_name' => $isReel ? 'Viral Cricket Reels 🎬' : 'Cricket Memes Hub 😂',
                'content' => $isReel ? "WHAT A GRAB! Highlight #{$i}" : "Chai-samosa post #{$i}",
                'post_type' => $isReel ? 'instagram' : 'meme',
                'media_url' => $dupUrl,
                'insta_url' => $isReel ? 'https://www.instagram.com/reel/C8q1Xy-p-oM/' : null,
            ]);
            $createdIds[] = $post->id;
        }

        $migration = require database_path('migrations/2026_12_31_000003_repair_feed_images_and_remove_dead_ig_reels.php');
        $migration->up();

        $rows = DB::table('match_posts')->whereIn('id', $createdIds)->get();
        $urls = $rows->pluck('media_url')->all();

        $this->assertCount(24, array_unique($urls), 'All 24 posts must have distinct media_url values.');
        foreach ($rows as $row) {
            $this->assertNotNull($row->user_id, 'Every seeded post must be linked to a real creator.');
            $this->assertNull($row->insta_url, 'All broken placeholder Instagram links must be cleared.');
            $this->assertLessThanOrEqual(250, strlen((string) $row->media_url), 'Every media URL stays compact.');
        }

        // Feed page renders cleanly with zero Watch on IG broken reel cards
        $feedResp = $this->get('/feed');
        $feedResp->assertOk();
        $feedResp->assertDontSee('Watch on IG');
    }
}
