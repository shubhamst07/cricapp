<?php

namespace Tests\Feature;

use App\Models\MatchPost;
use App\Models\User;
use App\Services\CommunityCreatorService;
use App\Services\CricketDataService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Mockery;
use Tests\TestCase;

class CommunityCreatorAndFeedMediaTest extends TestCase
{
    use RefreshDatabase;

    public function test_seeded_posts_create_real_user_profiles_without_broken_instagram_links(): void
    {
        Cache::flush();

        $mockCricket = Mockery::mock(CricketDataService::class)->makePartial();
        $mockCricket->shouldReceive('getCurrentMatches')->andReturn([
            ['id' => 'match-real-1', 'name' => 'Australia vs India, 1st ODI', 'matchType' => 'odi', 'teams' => ['Australia', 'India'], 'venue' => 'MCG'],
        ]);
        $mockCricket->shouldReceive('getMatchScorecard')->andReturn(['status' => 'success', 'data' => ['batting' => [], 'bowling' => [], 'innings' => []]]);
        $this->app->instance(CricketDataService::class, $mockCricket);

        $this->getJson('/api/matches/match-real-1/posts')->assertOk();

        $posts = MatchPost::where('match_id', 'match-real-1')->get();
        $this->assertGreaterThanOrEqual(3, $posts->count());

        foreach ($posts as $post) {
            $this->assertNotNull($post->user_id, "Seeded post '{$post->user_name}' must be linked to a real user profile.");
            $this->assertNull($post->insta_url, 'Seeded post must not contain broken placeholder Instagram URLs.');
            $creator = User::find($post->user_id);
            $this->assertNotNull($creator);

            // Clicking profile by username, ID, or raw encoded name must render 200 OK (no 404!)
            $this->get('/profile/' . $creator->username)->assertOk()->assertSee($creator->name);
            $this->get('/profile/' . rawurlencode($creator->name))->assertOk()->assertSee($creator->name);
        }
    }

    public function test_search_console_404_profile_urls_and_expired_live_score_ids_resolve_cleanly(): void
    {
        CommunityCreatorService::ensureCuratedCreatorsExist();

        // All reported Search Console profile URLs should return 200 OK with real creator profiles
        $legacyUrls = [
            '/profile/Red%20Ball%20Memes%20Hub%20%F0%9F%98%82',
            '/profile/Mumbai%20Royals%20Fan%20Club',
            '/profile/Boland%20Fans%20United',
            '/profile/Rajasthani%20Yodhas%20Fan%20Club',
            '/profile/%40cricketaustralia%20Moments%20%F0%9F%8E%AC',
            '/profile/Proteas%20South%20Fanclub%20%F0%9F%87%BF%F0%9F%87%A6',
            '/profile/CKT%20Fans%20United',
            '/profile/Pitch%20%26%20Tactics%20Desk%20%F0%9F%93%8A',
            '/profile/India%20Women%20Fan%20Club',
        ];

        foreach ($legacyUrls as $url) {
            $this->get($url)->assertOk();
        }

        // Completely unknown profile redirects cleanly to /feed instead of 404
        $this->get('/profile/nonexistent-unknown-user-9999')->assertStatus(301)->assertRedirect(route('feed'));

        // Expired numeric live match ID redirects cleanly to /live-scores instead of 404
        $mockCricket = Mockery::mock(CricketDataService::class)->makePartial();
        $mockCricket->shouldReceive('getCachedMatches')->andReturn([]);
        $mockCricket->shouldReceive('getCurrentMatches')->andReturn([]);
        $mockCricket->shouldReceive('getMatchDetails')->andReturn([]);
        $this->app->instance(CricketDataService::class, $mockCricket);

        $this->get('/live-scores/179403')->assertStatus(301)->assertRedirect(route('live-scores.index'));
    }

    public function test_meme_image_can_be_downloaded_cleanly(): void
    {
        $post = MatchPost::create([
            'match_id' => 'm1',
            'user_name' => 'Cricket Memes Hub 😂',
            'content' => 'Meme test',
            'post_type' => 'meme',
            'media_url' => 'https://images.unsplash.com/photo-1540747913346-19e32dc3e97e?auto=format&fit=crop&w=900&q=80',
        ]);

        Http::fake([
            'https://images.unsplash.com/*' => Http::response('FAKEJPEGDATA', 200, ['Content-Type' => 'image/jpeg']),
        ]);

        $resp = $this->get(route('feed.posts.download-media', $post->id));
        $resp->assertOk();
        $this->assertStringContainsString('attachment;', (string) $resp->headers->get('Content-Disposition'));
        $this->assertStringContainsString("cricapp-meme-{$post->id}.jpg", (string) $resp->headers->get('Content-Disposition'));
        $this->assertSame('FAKEJPEGDATA', $resp->getContent());
    }
}
