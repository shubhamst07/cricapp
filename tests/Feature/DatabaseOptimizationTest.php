<?php

namespace Tests\Feature;

use App\Models\Article;
use App\Models\CricketMatch;
use App\Models\MatchPlayer;
use App\Models\MatchPost;
use App\Models\PostComment;
use App\Models\Score;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class DatabaseOptimizationTest extends TestCase
{
    use RefreshDatabase;

    public function test_performance_indexes_migration_creates_expected_indexes(): void
    {
        $this->assertTrue(Schema::hasIndex('articles', 'articles_status_author_pub_idx'));
        $this->assertTrue(Schema::hasIndex('articles', 'articles_status_cat_pub_idx'));
        $this->assertTrue(Schema::hasIndex('articles', 'articles_status_feat_pub_idx'));

        $this->assertTrue(Schema::hasIndex('match_posts', 'match_posts_created_at_idx'));
        $this->assertTrue(Schema::hasIndex('match_posts', 'match_posts_match_created_idx'));
        $this->assertTrue(Schema::hasIndex('match_posts', 'match_posts_match_app_created_idx'));
        $this->assertTrue(Schema::hasIndex('match_posts', 'match_posts_user_created_idx'));

        $this->assertTrue(Schema::hasIndex('post_comments', 'post_comments_post_created_idx'));
        $this->assertTrue(Schema::hasIndex('matches', 'matches_status_date_idx'));
        $this->assertTrue(Schema::hasIndex('matches', 'matches_created_at_idx'));
        $this->assertTrue(Schema::hasIndex('scores', 'scores_match_id_idx'));
        $this->assertTrue(Schema::hasIndex('match_players', 'match_players_match_team_idx'));
        $this->assertTrue(Schema::hasIndex('match_players', 'match_players_user_id_idx'));
        $this->assertTrue(Schema::hasIndex('match_players', 'match_players_name_idx'));
    }

    public function test_live_center_query_avoids_redundant_eager_loads(): void
    {
        $user = User::factory()->create();

        $match = CricketMatch::create([
            'user_id' => $user->id,
            'team1_name' => 'Mumbai Lions',
            'team2_name' => 'Delhi Titans',
            'match_date' => now()->toDateString(),
            'venue' => 'Wankhede',
            'status' => 'live',
        ]);

        Score::create([
            'match_id' => $match->id,
            'inning_number' => 1,
            'batting_team' => 'Mumbai Lions',
            'runs' => 120,
            'wickets' => 2,
            'overs' => '14.2',
            'status' => 'live',
        ]);

        MatchPlayer::create([
            'match_id' => $match->id,
            'user_id' => $user->id,
            'team_number' => 1,
            'team_name' => 'Mumbai Lions',
            'player_name' => 'R. Sharma',
        ]);

        Cache::forget('local_platform_matches_guest');

        DB::enableQueryLog();
        $formatted = CricketMatch::getAllFormattedForLiveCenter();
        $queries = DB::getQueryLog();
        DB::disableQueryLog();

        $this->assertCount(1, $formatted);
        $this->assertSame('Mumbai Lions vs Delhi Titans', $formatted[0]['name']);
        // Only matches, scores, and match_players should be queried (3 queries total)
        $this->assertCount(3, $queries);
    }

    public function test_article_views_are_buffered_and_flushed_in_batches(): void
    {
        $article = Article::create([
            'title' => 'IPL 2027 Auction Strategy',
            'slug' => 'ipl-2027-auction-strategy-test',
            'category' => 'Tournament News',
            'content' => '<p>Auction tactical guide</p>',
            'status' => 'published',
            'views_count' => 10,
            'published_at' => now(),
        ]);

        // Hits 1..4 should buffer in cache without writing to DB
        for ($i = 1; $i <= 4; $i++) {
            $res = $this->withHeaders(['User-Agent' => 'Mozilla/5.0 Chrome/120.0'])
                ->get(route('articles.show', $article->slug));
            $res->assertStatus(200);
        }

        $this->assertSame(10, (int) $article->fresh()->views_count);
        $this->assertSame(4, (int) Cache::get("article_pending_views_{$article->id}"));

        // 5th hit should flush +5 to DB and clear pending buffer
        $this->withHeaders(['User-Agent' => 'Mozilla/5.0 Chrome/120.0'])
            ->get(route('articles.show', $article->slug))
            ->assertStatus(200);

        $this->assertSame(15, (int) $article->fresh()->views_count);
        $this->assertNull(Cache::get("article_pending_views_{$article->id}"));
    }

    public function test_feed_caches_posts_and_invalidates_on_comment_and_like(): void
    {
        $post = MatchPost::create([
            'match_id' => 'global_feed',
            'user_name' => 'Cricket Fan',
            'content' => 'What a finish in the final over!',
            'post_type' => 'text',
            'likes_count' => 1,
            'is_approved' => true,
        ]);

        PostComment::create([
            'match_post_id' => $post->id,
            'user_name' => 'Viewer 1',
            'comment' => 'Unbelievable yorker!',
        ]);

        Cache::forget('feed_latest_posts_v1');

        $feedRes = $this->get('/feed');
        $feedRes->assertStatus(200);
        $feedRes->assertDontSee('replace(/\"/g', false);
        $this->assertTrue(Cache::has('feed_latest_posts_v1'));
        $cachedPosts = Cache::get('feed_latest_posts_v1');
        $this->assertSame(1, (int) $cachedPosts->first()->comments_count);

        // Liking invalidates feed cache
        $this->postJson("/api/posts/{$post->id}/like")->assertStatus(200);
        $this->assertFalse(Cache::has('feed_latest_posts_v1'));

        // Re-populate and test comment invalidation
        $feedRes = $this->get('/feed');
        $feedRes->assertStatus(200);
        $feedRes->assertDontSee('replace(/\"/g', false);
        $this->assertTrue(Cache::has('feed_latest_posts_v1'));

        $this->postJson("/api/posts/{$post->id}/comments", [
            'comment' => 'Clutch bowling!',
            'user_name' => 'Viewer 2',
        ])->assertStatus(201);

        $this->assertFalse(Cache::has('feed_latest_posts_v1'));
    }

    public function test_posts_by_ids_endpoint_returns_bookmarked_posts(): void
    {
        $post = MatchPost::create([
            'match_id' => 'global_feed',
            'user_name' => 'Tushar Thakur',
            'content' => 'Saved bookmark post test!',
            'post_type' => 'text',
            'likes_count' => 7,
            'is_approved' => true,
        ]);

        $res = $this->getJson('/api/posts/by-ids?ids=' . $post->id . ',999999');
        $res->assertStatus(200)
            ->assertJsonPath('status', 'success')
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $post->id)
            ->assertJsonPath('data.0.likes_count', 7);
    }

    public function test_feed_post_and_comment_save_authenticated_user_id_and_profile_resolves_legacy_posts(): void
    {
        $tushar = User::factory()->create([
            'name' => 'tushar thakur',
            'username' => 'tushar_thakur',
        ]);

        // Legacy post with user_id = null
        MatchPost::create([
            'match_id' => 'global_feed',
            'user_id' => null,
            'user_name' => 'tushar thakur',
            'content' => 'Legacy post without user_id',
            'post_type' => 'text',
            'is_approved' => true,
        ]);

        // New post via web route attaches user_id
        $postRes = $this->actingAs($tushar)->postJson('/feed/matches/global_feed/posts', [
            'content' => 'New post with session auth!',
            'user_name' => 'tushar thakur',
        ]);
        $postRes->assertStatus(201);
        $createdId = $postRes->json('data.id');
        $this->assertSame($tushar->id, (int) MatchPost::find($createdId)->user_id);

        // Comment via web route attaches user_id
        $commentRes = $this->actingAs($tushar)->postJson("/feed/posts/{$createdId}/comments", [
            'comment' => '@Shubham Thakur nice!',
        ]);
        $commentRes->assertStatus(201);
        $this->assertSame($tushar->id, (int) $commentRes->json('data.user_id'));

        // Profile by name resolves and shows both posts
        $profileRes = $this->get('/profile/' . rawurlencode('tushar thakur'));
        $profileRes->assertStatus(200);
        $profileRes->assertSee('Posts (2)');
    }

    public function test_comment_like_and_author_pin_work_correctly(): void
    {
        $author = User::factory()->create(['name' => 'Author User']);
        $other = User::factory()->create(['name' => 'Other User']);

        $post = MatchPost::create([
            'match_id' => 'global_feed',
            'user_id' => $author->id,
            'user_name' => 'Author User',
            'content' => 'Post for comment pin/like',
            'post_type' => 'text',
            'is_approved' => true,
        ]);

        $c1 = PostComment::create([
            'match_post_id' => $post->id,
            'user_id' => $other->id,
            'user_name' => 'Other User',
            'comment' => 'First comment',
        ]);

        $c2 = PostComment::create([
            'match_post_id' => $post->id,
            'user_id' => $other->id,
            'user_name' => 'Other User',
            'comment' => 'Second comment',
        ]);

        // Any user can like a comment
        $this->postJson("/feed/comments/{$c1->id}/like")
            ->assertStatus(200)
            ->assertJsonPath('likes_count', 1);
        $this->assertSame(1, (int) $c1->fresh()->likes_count);

        // Non-author cannot pin
        $this->actingAs($other)
            ->postJson("/feed/comments/{$c1->id}/pin")
            ->assertStatus(403);

        // Author can pin c1, and c1 appears first in ordered comments
        $this->actingAs($author)
            ->postJson("/feed/comments/{$c1->id}/pin")
            ->assertStatus(200)
            ->assertJsonPath('is_pinned', true);

        $orderedIds = $post->comments()->pluck('id')->all();
        $this->assertSame($c1->id, $orderedIds[0]);
    }

    public function test_my_matches_defaults_to_only_user_organized_matches(): void
    {
        $admin = User::factory()->create(['name' => 'Admin User', 'is_admin' => true]);
        $organizerA = User::factory()->create(['name' => 'Organizer A']);
        $organizerB = User::factory()->create(['name' => 'Organizer B']);

        CricketMatch::create([
            'user_id' => $organizerA->id,
            'team1_name' => 'Alpha XI',
            'team2_name' => 'Beta XI',
            'match_date' => now()->toDateString(),
            'status' => 'scheduled',
        ]);

        CricketMatch::create([
            'user_id' => $organizerB->id,
            'team1_name' => 'Gamma XI',
            'team2_name' => 'Delta XI',
            'match_date' => now()->toDateString(),
            'status' => 'scheduled',
        ]);

        $res = $this->actingAs($organizerA)->get('/matches');
        $res->assertStatus(200);
        $res->assertSee('Alpha XI');
        $res->assertDontSee('Gamma XI');

        $adminRes = $this->actingAs($admin)->get('/matches');
        $adminRes->assertStatus(200);
        $adminRes->assertSee('Alpha XI');
        $adminRes->assertSee('Gamma XI');
        $adminRes->assertSee('All Matches (Admin Record)');

        // Admin email without is_admin flag in DB + 15 older completed admin matches still shows other user's LIVE match on Page 1
        $emailAdmin = User::factory()->create([
            'name' => 'Shubham Admin',
            'email' => 'shubhamthakurst007@gmail.com',
            'is_admin' => false,
        ]);
        for ($i = 1; $i <= 15; $i++) {
            CricketMatch::create([
                'user_id' => $emailAdmin->id,
                'team1_name' => "Old Admin Team {$i}",
                'team2_name' => "Old Opp Team {$i}",
                'match_date' => now()->subDays($i)->toDateString(),
                'status' => 'completed',
            ]);
        }
        CricketMatch::create([
            'user_id' => $organizerB->id,
            'team1_name' => 'Mumbai Indians',
            'team2_name' => 'Lucknow Super Giants',
            'tournament_name' => 'ipl',
            'match_date' => now()->toDateString(),
            'status' => 'live',
        ]);

        $emailAdminRes = $this->actingAs($emailAdmin)->get('/matches');
        $emailAdminRes->assertStatus(200);
        $emailAdminRes->assertSee('Mumbai Indians');
        $emailAdminRes->assertSee('Lucknow Super Giants');
        $emailAdminRes->assertSee('All Matches (Admin Record)');
    }

    public function test_broadcast_state_and_select_openers_sync_non_striker_without_syntax_errors(): void
    {
        $owner = User::factory()->create(['name' => 'Broadcaster']);
        $match = CricketMatch::create([
            'user_id' => $owner->id,
            'team1_name' => 'Acc Samath',
            'team2_name' => 'Love Brothers',
            'match_date' => now()->toDateString(),
            'status' => 'live',
            'total_overs' => 6,
        ]);

        $p1 = MatchPlayer::create(['match_id' => $match->id, 'team_number' => 1, 'team_name' => 'Acc Samath', 'player_name' => 'Batter One']);
        $p2 = MatchPlayer::create(['match_id' => $match->id, 'team_number' => 1, 'team_name' => 'Acc Samath', 'player_name' => 'Batter Two']);
        $bw = MatchPlayer::create(['match_id' => $match->id, 'team_number' => 2, 'team_name' => 'Love Brothers', 'player_name' => 'Bowler One']);

        $this->actingAs($owner)
            ->postJson(route('matches.ball-by-ball', $match), [
                'action' => 'select_openers',
                'striker_id' => $p1->id,
                'non_striker_id' => $p2->id,
                'bowler_id' => $bw->id,
            ])
            ->assertStatus(200)
            ->assertJsonPath('non_striker.id', $p2->id);

        $stateRes = $this->actingAs($owner)->getJson(route('matches.broadcast.state', $match));
        $stateRes->assertStatus(200)
            ->assertJsonPath('non_striker.player_name', 'Batter Two')
            ->assertJsonPath('nonStriker.player_name', 'Batter Two');

        $pageRes = $this->actingAs($owner)->get(route('matches.broadcast', $match));
        $pageRes->assertStatus(200);
        $pageRes->assertDontSee("'\"' + voiceTranscript", false);
        $pageRes->assertSee('Tap Shot Direction on Ground');
        $this->assertSame(1, substr_count($pageRes->getContent(), 'Tap Shot Direction on Ground'));

        $pageShow = $this->actingAs($owner)->get(route('matches.show', $match));
        $pageShow->assertStatus(200);
        $pageShow->assertSee('Tap Shot Direction on Ground');
        $this->assertSame(1, substr_count($pageShow->getContent(), 'Tap Shot Direction on Ground'));

        // Shot side selector drives commentary text and shot label
        $shotRes = $this->actingAs($owner)->postJson(route('matches.ball-by-ball', $match), [
            'action' => 'run',
            'runs' => 2,
            'shot' => 'fine_leg',
        ]);
        $shotRes->assertStatus(200);
        $commentary = $shotRes->json('state.commentary.0');
        $this->assertSame('Fine Leg', $commentary['shot']);
        $this->assertStringContainsString('fine leg', strtolower($commentary['text']));

        $scoopRes = $this->actingAs($owner)->postJson(route('matches.ball-by-ball', $match), [
            'action' => 'run',
            'runs' => 6,
            'shot' => 'scoop',
        ]);
        $scoopRes->assertStatus(200);
        $this->assertSame('Scoop / Behind', $scoopRes->json('state.commentary.0.shot'));
    }

    public function test_public_and_non_organizer_broadcast_hides_controls_and_youtube_embed_keeps_scoreboard_fullscreen(): void
    {
        $organizer = User::factory()->create(['name' => 'Organizer User', 'email' => 'org@example.com']);
        $otherUser = User::factory()->create(['name' => 'Shubham Fan', 'email' => 'shubhamfan@example.com', 'is_admin' => true]);

        $match = CricketMatch::create([
            'user_id' => $organizer->id,
            'team1_name' => 'Shimla Strikers',
            'team2_name' => 'Solan Titans',
            'match_date' => now()->toDateString(),
            'status' => 'live',
            'total_overs' => 20,
            'stream_url' => 'https://www.youtube.com/watch?v=dQw4w9WgXcQ',
        ]);

        // YouTube embed disables internal iframe fullscreen so container fullscreen keeps TV scoreboard visible
        $this->assertStringContainsString('fs=0', (string) $match->embed_stream_url);

        // 1. Guest viewer on public broadcast URL
        $guestView = $this->get(route('matches.broadcast', $match));
        $guestView->assertStatus(200);
        $guestView->assertDontSee('⚡ Update Score');
        $guestView->assertDontSee('🔗 Stream Link');
        $guestView->assertDontSee('Organizer Controls Active');
        $guestView->assertDontSee('✎ CHANGE');
        $guestView->assertDontSee('@click="openPlayerModal', false);
        $guestView->assertSee('isBroadcaster: false', false);
        $guestView->assertDontSee('allowfullscreen>', false);
        $guestView->assertSee('toggleFullscreen()');

        // 2. Non-organizer logged-in user (even with shubham/admin flag) cannot see or invoke scoring/player controls
        $otherView = $this->actingAs($otherUser)->get(route('matches.broadcast', $match));
        $otherView->assertStatus(200);
        $otherView->assertDontSee('⚡ Update Score');
        $otherView->assertDontSee('🔗 Stream Link');
        $otherView->assertDontSee('✎ CHANGE');
        $otherView->assertDontSee('@click="openPlayerModal', false);
        $otherView->assertSee('isBroadcaster: false', false);

        $otherScorecard = $this->actingAs($otherUser)->get(route('matches.show', $match));
        $otherScorecard->assertStatus(200);
        $otherScorecard->assertDontSee('Live Scoring Keypad');
        $otherScorecard->assertDontSee('Select Openers');

        // Backend authorization blocks unauthorized scoring, squad edits, and stream hijacking
        $this->actingAs($otherUser)
            ->postJson(route('matches.ball-by-ball', $match), ['action' => 'run', 'runs' => 6])
            ->assertStatus(403);
        $this->actingAs($otherUser)
            ->postJson(route('matches.players.store', $match), ['team_number' => 1, 'player_name' => 'Hacker'])
            ->assertStatus(403);
        $this->postJson("/api/matches/{$match->id}/players", ['team_number' => 1, 'player_name' => 'Anon Hacker'])
            ->assertStatus(403);
        $this->actingAs($otherUser)
            ->postJson(route('matches.stream-signal', $match), ['is_camera_live' => true])
            ->assertStatus(403);

        // 3. Organizer DOES see studio controls normally, and ?public=1 previews exact clean public view
        $ownerView = $this->actingAs($organizer)->get(route('matches.broadcast', $match));
        $ownerView->assertStatus(200);
        $ownerView->assertSee('⚡ Update Score');
        $ownerView->assertSee('🔗 Stream Link');
        $ownerView->assertSee('✎ CHANGE');
        $ownerView->assertSee('isBroadcaster: true', false);

        $ownerPreviewPublic = $this->actingAs($organizer)->get(route('matches.broadcast', [$match, 'public' => 1]));
        $ownerPreviewPublic->assertStatus(200);
        $ownerPreviewPublic->assertSee('Public Viewer Preview');
        $ownerPreviewPublic->assertDontSee('⚡ Update Score');
        $ownerPreviewPublic->assertDontSee('✎ CHANGE');
    }

    public function test_profile_video_post_renders_video_comments_and_view_in_feed_focuses_post(): void
    {
        $user = User::factory()->create(['name' => 'Tushar Thakur']);
        $reelPost = MatchPost::create([
            'match_id' => '147942',
            'user_id' => $user->id,
            'user_name' => $user->name,
            'avatar_color' => 'indigo',
            'content' => 'Bailapudi Yeswanth Reel https://www.cricapp.in/articles/test-article',
            'post_type' => 'video',
            'media_url' => 'https://ik.imagekit.io/demo/reel.mp4',
            'likes_count' => 1,
        ]);

        PostComment::create([
            'match_post_id' => $reelPost->id,
            'user_id' => $user->id,
            'user_name' => 'Tushar Fan',
            'avatar_color' => 'emerald',
            'comment' => 'Amazing leg spinner breakdown!',
        ]);

        // Create 26 newer posts so $reelPost drops outside the latest 25 window
        for ($i = 0; $i < 26; $i++) {
            MatchPost::create([
                'match_id' => '147942',
                'user_name' => 'Cricbuzz Editorial',
                'avatar_color' => 'emerald',
                'content' => 'Newer feed item #' . $i,
                'post_type' => 'news',
            ]);
        }

        Cache::forget('feed_latest_posts_v1');

        $profileRes = $this->actingAs($user)->get(route('profile.user', $user->id));
        $profileRes->assertStatus(200);
        $profileRes->assertSee('<div class="insta-profile-root" x-data="instaProfileApp()">', false);
        $profileRes->assertSee('https://ik.imagekit.io/demo/reel.mp4#t=0.5', false);
        $profileRes->assertDontSee('<img src="https://ik.imagekit.io/demo/reel.mp4"', false);
        $profileRes->assertSee('Amazing leg spinner breakdown!');
        $profileRes->assertSee('submitProfileComment()');
        $profileRes->assertSee('/feed?post=');

        $byIdsRes = $this->getJson('/api/posts/by-ids?ids=' . $reelPost->id);
        $byIdsRes->assertStatus(200)
            ->assertJsonPath('data.0.comments.0.comment', 'Amazing leg spinner breakdown!');

        // View in Feed with ?post= guarantees older target post is shown & anchored
        $feedRes = $this->actingAs($user)->get('/feed?post=' . $reelPost->id);
        $feedRes->assertStatus(200);
        $feedRes->assertSee('id="post-' . $reelPost->id . '"', false);
        $feedRes->assertSee('Bailapudi Yeswanth Reel');
    }

    public function test_near_miss_article_slug_redirects_301_instead_of_404(): void
    {
        $canonicalSlug = 'bbl-2026-27-opener-today-in-chennai-melbourne-renegades-vs-perth-scorchers-pitch-report-playing-xi-live-updates';
        Article::create([
            'title' => 'Why BBL 2026-27 Opener Today in Chennai',
            'slug' => $canonicalSlug,
            'category' => 'Tournament News',
            'excerpt' => 'Complete BBL Chennai opener details.',
            'content' => 'Full preview and squad updates.',
            'status' => 'published',
            'published_at' => now(),
        ]);

        // Near-miss shortened slug returns 301 redirect to canonical article instead of 404
        $nearMiss = 'bbl-2026-27-opener-today-chennai-melbourne-renegades-vs-perth-scorchers-pitch-report-playing-xi-live-updates';
        $res = $this->get('/articles/' . $nearMiss);
        $res->assertStatus(301);
        $res->assertRedirect(route('articles.show', $canonicalSlug));

        // Completely unrelated non-existent slug still returns 404
        $this->get('/articles/totally-unknown-random-topic-xyz-999999')->assertStatus(404);
    }

    public function test_health_endpoints_execute_zero_database_queries(): void
    {
        DB::enableQueryLog();
        $this->get('/up')->assertStatus(200);
        $this->get('/ping')->assertStatus(200)->assertSee('pong');
        $queries = DB::getQueryLog();
        DB::disableQueryLog();

        $this->assertCount(0, $queries);
    }

    public function test_broadcast_state_caches_queries_and_invalidates_on_ball(): void
    {
        $organizer = User::factory()->create();
        $match = CricketMatch::create([
            'user_id' => $organizer->id,
            'team1_name' => 'Shimla Strikers',
            'team2_name' => 'Kullu Kings',
            'match_date' => now()->toDateString(),
            'venue' => 'Shimla Ground',
            'total_overs' => 10,
            'status' => 'live',
        ]);

        Score::create([
            'match_id' => $match->id,
            'inning_number' => 1,
            'batting_team' => 'Shimla Strikers',
            'runs' => 0,
            'wickets' => 0,
            'overs' => '0.0',
            'status' => 'live',
        ]);

        $striker = MatchPlayer::create([
            'match_id' => $match->id,
            'team_number' => 1,
            'team_name' => 'Shimla Strikers',
            'player_name' => 'Aarav',
        ]);
        $nonStriker = MatchPlayer::create([
            'match_id' => $match->id,
            'team_number' => 1,
            'team_name' => 'Shimla Strikers',
            'player_name' => 'Rohan',
        ]);
        $bowler = MatchPlayer::create([
            'match_id' => $match->id,
            'team_number' => 2,
            'team_name' => 'Kullu Kings',
            'player_name' => 'Vikram',
        ]);

        $match->update([
            'live_state' => [
                'inning' => 1,
                'batting_team_number' => 1,
                'bowling_team_number' => 2,
                'striker_id' => $striker->id,
                'non_striker_id' => $nonStriker->id,
                'bowler_id' => $bowler->id,
                'this_over' => [],
                'history' => [],
            ],
        ]);

        // Warm broadcast state cache
        $this->getJson(route('matches.broadcast.state', $match))
            ->assertStatus(200)
            ->assertJsonPath('current_score.runs', 0);

        // Second request hits cache with ZERO DB queries
        DB::enableQueryLog();
        $this->getJson(route('matches.broadcast.state', $match))
            ->assertStatus(200)
            ->assertJsonPath('striker.player_name', 'Aarav');
        $cachedQueries = DB::getQueryLog();
        DB::disableQueryLog();
        $this->assertCount(0, $cachedQueries);

        // Recording a ball immediately invalidates broadcast state cache
        $this->actingAs($organizer)
            ->postJson(route('matches.ball-by-ball', $match), [
                'action' => 'run',
                'runs' => 4,
            ])
            ->assertStatus(200);

        $this->getJson(route('matches.broadcast.state', $match))
            ->assertStatus(200)
            ->assertJsonPath('current_score.runs', 4);
    }

    public function test_sync_live_command_skips_local_db_query_when_no_live_local_matches(): void
    {
        $organizer = User::factory()->create();
        CricketMatch::create([
            'user_id' => $organizer->id,
            'team1_name' => 'Team A',
            'team2_name' => 'Team B',
            'match_date' => now()->toDateString(),
            'venue' => 'Park',
            'status' => 'completed',
        ]);

        // Warm cached false state
        $this->assertFalse(CricketMatch::hasAnyLiveLocalMatch());

        $mockCricket = $this->createMock(\App\Services\CricketDataService::class);
        $mockCricket->method('getCurrentMatches')->willReturn([]);

        DB::enableQueryLog();
        $synced = (new \App\Console\Commands\SyncLiveCommentaryCommand())->syncActiveMatches($mockCricket);
        $queries = DB::getQueryLog();
        DB::disableQueryLog();

        $this->assertSame(0, $synced);
        $this->assertCount(0, $queries);

        // Creating a live match invalidates cached live check immediately
        CricketMatch::create([
            'user_id' => $organizer->id,
            'team1_name' => 'Team C',
            'team2_name' => 'Team D',
            'match_date' => now()->toDateString(),
            'venue' => 'Stadium',
            'status' => 'live',
        ]);

        $this->assertTrue(CricketMatch::hasAnyLiveLocalMatch());
    }

    public function test_cached_user_provider_caches_lookup_and_evicts_on_save(): void
    {
        $user = User::factory()->create(['name' => 'Original Name']);
        $provider = \Illuminate\Support\Facades\Auth::getProvider();

        $first = $provider->retrieveById($user->id);
        $this->assertSame('Original Name', $first?->name);

        DB::enableQueryLog();
        $second = $provider->retrieveById($user->id);
        $queries = DB::getQueryLog();
        DB::disableQueryLog();

        $this->assertSame('Original Name', $second?->name);
        $this->assertCount(0, $queries);

        $user->name = 'Updated Player Name';
        $user->save();

        $afterUpdate = $provider->retrieveById($user->id);
        $this->assertSame('Updated Player Name', $afterUpdate?->name);
    }

    public function test_articles_pagination_page_2_renders_articles_from_cache(): void
    {
        for ($i = 1; $i <= 14; $i++) {
            Article::create([
                'title' => "Pagination Story #{$i}",
                'slug' => "pagination-story-{$i}",
                'category' => 'Tournament News',
                'excerpt' => "Summary for story {$i}",
                'content' => "Body content for story {$i}",
                'author_name' => 'Shubham Thakur',
                'status' => 'published',
                'is_featured' => ($i === 14),
                'published_at' => now()->subMinutes(20 - $i),
            ]);
        }

        // First call populates plain-array cache, second call serves from cache
        $this->get('/articles?page=2')
            ->assertStatus(200)
            ->assertDontSee('No articles found in this category')
            ->assertSee('Pagination Story #');

        $this->get('/articles?page=2')
            ->assertStatus(200)
            ->assertDontSee('No articles found in this category')
            ->assertSee('Pagination Story #');
    }
}
