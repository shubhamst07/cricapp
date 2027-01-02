<?php

namespace Tests\Feature;

use App\Http\Controllers\Api\BroadcastRoomController;
use App\Models\Article;
use App\Models\CricketMatch;
use App\Models\MatchPlayer;
use App\Models\MatchPost;
use App\Models\Score;
use App\Models\User;
use App\Services\ArticleFeedGeneratorService;
use App\Services\RtmpBroadcastService;
use App\Support\CricketWagonWheel;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LiveBroadcastWagonArticleFeedTest extends TestCase
{
    use RefreshDatabase;

    public function test_wagon_wheel_zone_normalization_and_lhb_mirroring(): void
    {
        $this->assertSame('point', CricketWagonWheel::normalizeZone('cut'));
        $this->assertSame('midwicket', CricketWagonWheel::normalizeZone('pull'));
        $this->assertSame('third_man', CricketWagonWheel::normalizeZone('edge'));
        $this->assertNull(CricketWagonWheel::normalizeZone('unknown_zone'));

        $rhbCover = CricketWagonWheel::zoneMeta('cover', 'RHB');
        $lhbCover = CricketWagonWheel::zoneMeta('cover', 'LHB');
        $this->assertSame(252, $rhbCover['visual_angle']);
        $this->assertSame(108, $lhbCover['visual_angle']);
    }

    public function test_record_ball_generates_accurate_zone_commentary_and_wagon_wheel(): void
    {
        $organizer = User::factory()->create();
        $match = CricketMatch::create([
            'user_id' => $organizer->id,
            'team1_name' => 'Delhi Strikers',
            'team2_name' => 'Mumbai Warriors',
            'match_date' => now()->toDateString(),
            'venue' => 'Arun Jaitley Stadium',
            'total_overs' => 20,
            'status' => 'live',
        ]);

        Score::create([
            'match_id' => $match->id,
            'inning_number' => 1,
            'batting_team' => 'Delhi Strikers',
            'runs' => 0,
            'wickets' => 0,
            'overs' => '0.0',
            'status' => 'live',
        ]);

        $striker = MatchPlayer::create([
            'match_id' => $match->id,
            'team_number' => 1,
            'team_name' => 'Delhi Strikers',
            'player_name' => 'Rishabh Pant',
        ]);
        $nonStriker = MatchPlayer::create([
            'match_id' => $match->id,
            'team_number' => 1,
            'team_name' => 'Delhi Strikers',
            'player_name' => 'Shreyas Iyer',
        ]);
        $bowler = MatchPlayer::create([
            'match_id' => $match->id,
            'team_number' => 2,
            'team_name' => 'Mumbai Warriors',
            'player_name' => 'Jasprit Bumrah',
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

        // 1. Cover drive 4 by LHB
        $res1 = $this->actingAs($organizer)->postJson(route('matches.ball-by-ball', $match), [
            'action' => 'run',
            'runs' => 4,
            'shot' => 'cover',
            'batting_hand' => 'LHB',
        ])->assertStatus(200);

        $comm1 = $res1->json('state.commentary.0');
        $this->assertSame('Covers', $comm1['shot']);
        $this->assertSame('cover', $comm1['shot_zone']);
        $this->assertSame('LHB', $comm1['batting_hand']);
        $this->assertStringContainsString('extra cover', strtolower($comm1['text']));
        $this->assertCount(1, $res1->json('state.wagon_wheel'));

        // 2. No Ball + 4 runs through mid-wicket
        $res2 = $this->actingAs($organizer)->postJson(route('matches.ball-by-ball', $match), [
            'action' => 'no_ball',
            'runs' => 5,
            'bat_runs' => 4,
            'shot' => 'midwicket',
        ])->assertStatus(200);

        $comm2 = $res2->json('state.commentary.0');
        $this->assertSame('NB+4', $comm2['badge']);
        $this->assertStringContainsString('NO BALL & FOUR', $comm2['heading']);
        $this->assertStringContainsString('mid-wicket', strtolower($comm2['text']));
        $this->assertSame(9, $res2->json('score.runs'));

        // 3. Caught at Long-On
        $res3 = $this->actingAs($organizer)->postJson(route('matches.ball-by-ball', $match), [
            'action' => 'wicket',
            'how_out' => 'caught',
            'shot' => 'long_on',
            'next_batsman_id' => $nonStriker->id,
        ])->assertStatus(200);

        $comm3 = $res3->json('state.commentary.0');
        $this->assertStringContainsString('Long-On', $comm3['text']);
    }

    public function test_rtmp_url_builder_and_broadcast_room_youtube_facebook_controls(): void
    {
        $this->assertSame(
            'rtmp://a.rtmp.youtube.com/live2/abcd-1234',
            RtmpBroadcastService::buildRtmpUrl('youtube', 'abcd-1234')
        );
        $this->assertSame(
            'rtmps://live-api-s.facebook.com:443/rtmp/FB-999',
            RtmpBroadcastService::buildRtmpUrl('facebook', 'FB-999')
        );
        $this->assertSame(
            'rtmps://custom.example.com/app/key',
            RtmpBroadcastService::buildRtmpUrl('youtube', 'rtmps://custom.example.com/app/key')
        );

        $ytParsed = BroadcastRoomController::parseExternalStreamEmbed('https://www.youtube.com/watch?v=dQw4w9WgXcQ');
        $this->assertSame('youtube', $ytParsed['platform']);
        $this->assertStringContainsString('youtube-nocookie.com/embed/dQw4w9WgXcQ', $ytParsed['embedUrl']);

        $fbParsed = BroadcastRoomController::parseExternalStreamEmbed('https://www.facebook.com/cricapp/videos/123456789/');
        $this->assertSame('facebook', $fbParsed['platform']);
        $this->assertStringContainsString('facebook.com/plugins/video.php', $fbParsed['embedUrl']);

        $roomId = 'match-99';
        $directorToken = BroadcastRoomController::directorToken($roomId);

        // Unauthorized externalStream graphics update fails
        $this->postJson("/api/broadcast-rooms/{$roomId}/graphics", [
            'overlayPanel' => 'wagon_wheel',
        ])->assertStatus(403);

        // Authorized director update sets wagon_wheel + externalStream
        $this->withHeaders(['X-Broadcast-Token' => $directorToken])
            ->postJson("/api/broadcast-rooms/{$roomId}/graphics", [
                'overlayPanel' => 'wagon_wheel',
                'externalStream' => [
                    'url' => 'https://www.youtube.com/watch?v=dQw4w9WgXcQ',
                    'active' => true,
                ],
            ])
            ->assertStatus(200)
            ->assertJsonPath('graphics.overlayPanel', 'wagon_wheel')
            ->assertJsonPath('graphics.externalStream.platform', 'youtube')
            ->assertJsonPath('graphics.externalStream.active', true);

        // Unauthorized RTMP start rejected (reset persisted test header)
        $this->withHeaders(['X-Broadcast-Token' => 'invalid-token'])
            ->postJson("/api/broadcast-rooms/{$roomId}/rtmp/start", [
                'youtube_stream_key' => 'abc',
            ])->assertStatus(403);

        // Authorized RTMP start without any key returns 422 validation error
        $this->withHeaders(['X-Broadcast-Token' => $directorToken])
            ->postJson("/api/broadcast-rooms/{$roomId}/rtmp/start", [])
            ->assertStatus(422);
    }

    public function test_publishing_article_auto_generates_five_varied_feed_posts(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);

        $this->actingAs($admin)->post(route('articles.store'), [
            'title' => 'India vs Australia Test Strategy Breakdown',
            'category' => 'Opinion & Analysis',
            'excerpt' => 'How India pace attack can dominate early mornings.',
            'content' => "### Tactical Shift\nJasprit Bumrah's seam position creates huge problems for top order batters in the first hour. Aggressive slip catching will decide the first innings.\n\n### Batting Depth\nLower order runs have tilted recent series heavily in India's favor.",
            'tags' => 'India,Australia,Bumrah,TestCricket',
            'status' => 'published',
            'auto_generate_feed_posts' => '1',
        ])->assertRedirect();

        $article = Article::where('title', 'India vs Australia Test Strategy Breakdown')->firstOrFail();
        $posts = MatchPost::where('match_id', 'article_' . $article->id)->get();

        $this->assertCount(5, $posts);
        $this->assertTrue($posts->contains('post_type', 'meme'));
        $this->assertTrue($posts->contains('post_type', 'highlight'));
        $this->assertTrue($posts->contains('post_type', 'news'));
        $this->assertGreaterThanOrEqual(4, $posts->pluck('user_name')->unique()->count());

        // Calling generateForArticle again without forceRegenerate must not duplicate
        $secondRun = app(ArticleFeedGeneratorService::class)->generateForArticle($article, false);
        $this->assertCount(0, $secondRun);
        $this->assertSame(5, MatchPost::where('match_id', 'article_' . $article->id)->count());

        // Explicit admin regenerate button refreshes cleanly to 5 posts
        $this->actingAs($admin)
            ->post(route('articles.generate-feed-posts', $article))
            ->assertRedirect(route('articles.show', $article->slug));

        $this->assertSame(5, MatchPost::where('match_id', 'article_' . $article->id)->count());

        // Verify article show, edit, create and feed views render cleanly
        $this->actingAs($admin)->get(route('articles.show', $article->slug))->assertOk()->assertSee('Generate 5 Feed Posts');
        $this->actingAs($admin)->get(route('articles.edit', $article))->assertOk()->assertSee('Generate 5 Feed Posts');
        $this->actingAs($admin)->get(route('articles.create'))->assertOk()->assertSee('auto_generate_feed_posts');
        $this->get(route('feed'))->assertOk()->assertSee('CricApp Story');
    }

    public function test_match_broadcast_director_and_live_views_render_cleanly(): void
    {
        $organizer = User::factory()->create();
        $match = CricketMatch::create([
            'user_id' => $organizer->id,
            'team1_name' => 'Chennai Kings',
            'team2_name' => 'Bangalore Royals',
            'match_date' => now()->toDateString(),
            'venue' => 'Chepauk',
            'total_overs' => 20,
            'status' => 'live',
        ]);

        $this->actingAs($organizer)->get(route('matches.show', $match))->assertOk()->assertSee('Live Wagon-Wheel Analytics');
        $this->actingAs($organizer)->get(route('matches.broadcast', $match))->assertOk()->assertSee('Go Live YT/FB');
        $this->actingAs($organizer)->get(route('broadcast.director', ['roomId' => 'match-' . $match->id]))->assertOk()->assertSee('YouTube / Facebook Live');
        $this->get(route('broadcast.live', ['roomId' => 'match-' . $match->id]))->assertOk()->assertSee('WAGON-WHEEL ANALYTICS');
    }

    public function test_updating_dismissed_match_date_to_today_revives_it_to_local_live(): void
    {
        $organizer = User::factory()->create();
        $match = CricketMatch::create([
            'user_id' => $organizer->id,
            'team1_name' => 'ACC Samath',
            'team2_name' => 'Love brothers',
            'match_date' => now()->subDays(4)->toDateString(),
            'venue' => 'Green park stadium',
            'total_overs' => 6,
            'status' => 'live',
        ]);

        // Auto-dismissal moves old match to abandoned / Match Dismissed
        $initial = collect(CricketMatch::getAllFormattedForLiveCenter())->firstWhere('local_id', $match->id);
        $this->assertNotNull($initial);
        $this->assertSame('completed', $initial['status']);
        $this->assertSame('abandoned', $match->fresh()->status);

        // Organizer updates date to today without touching abandoned dropdown
        $this->actingAs($organizer)->put(route('matches.update', $match), [
            'team1_name' => 'ACC Samath',
            'team2_name' => 'Love brothers',
            'match_date' => now()->toDateString(),
            'status' => 'abandoned',
        ])->assertRedirect(route('matches.index'));

        $revived = $match->fresh();
        $this->assertSame('live', $revived->status);
        $this->assertNull($revived->match_result);

        $liveItem = collect(CricketMatch::getAllFormattedForLiveCenter())->firstWhere('local_id', $match->id);
        $this->assertSame('live', $liveItem['status']);
        $this->assertNotSame('Match Dismissed', $liveItem['status_text']);

        // Also guard direct stale 'Match Dismissed' when status is already 'live' within active window
        $match->update(['status' => 'live', 'match_result' => 'Match Dismissed']);
        CricketMatch::forgetLocalCenterCache((int) $match->id);
        $guardedItem = collect(CricketMatch::getAllFormattedForLiveCenter())->firstWhere('local_id', $match->id);
        $this->assertSame('live', $guardedItem['status']);
        $this->assertNull($match->fresh()->match_result);
    }

    public function test_second_innings_batter_selection_and_newest_first_commentary_ordering(): void
    {
        $organizer = User::factory()->create();
        $match = CricketMatch::create([
            'user_id' => $organizer->id,
            'team1_name' => 'ACC Samath',
            'team2_name' => 'Love brothers',
            'match_date' => now()->toDateString(),
            'total_overs' => 6,
            'status' => 'live',
            'live_state' => [
                'inning' => 1,
                'batting_team_number' => 1,
                'bowling_team_number' => 2,
                'commentary' => [
                    [
                        'id' => 'inn1_56',
                        'ball' => '5.6',
                        'inning' => 1,
                        'badge' => '2',
                        'badge_type' => 'run',
                        'heading' => 'ab to e, 2 runs',
                        'text' => 'Old 1st innings delivery',
                        'team_score' => '83/4',
                        'time' => '09:51 AM',
                    ],
                ],
            ],
        ]);
        Score::create([
            'match_id' => $match->id,
            'inning_number' => 1,
            'batting_team' => 'ACC Samath',
            'runs' => 83,
            'wickets' => 4,
            'overs' => '6.0',
            'status' => 'completed',
        ]);

        $t1Bowler = MatchPlayer::create([
            'match_id' => $match->id,
            'team_number' => 1,
            'team_name' => 'ACC Samath',
            'player_name' => 'Bowler One',
            'player_role' => 'Bowler',
        ]);
        $t2Open1 = MatchPlayer::create([
            'match_id' => $match->id,
            'team_number' => 2,
            'team_name' => 'Love brothers',
            'player_name' => 'Vinay',
            'player_role' => 'Batsman',
        ]);
        $t2Open2 = MatchPlayer::create([
            'match_id' => $match->id,
            'team_number' => 2,
            'team_name' => 'Love brothers',
            'player_name' => 'Adi',
            'player_role' => 'Batsman',
        ]);
        $t2Sub = MatchPlayer::create([
            'match_id' => $match->id,
            'team_number' => 2,
            'team_name' => 'Love brothers',
            'player_name' => 'Rohit',
            'player_role' => 'Batsman',
        ]);

        // Switch to 2nd innings explicitly
        $this->actingAs($organizer)->postJson(route('matches.ball-by-ball', $match), [
            'action' => 'switch_innings',
            'target_inning' => 2,
        ])->assertOk()->assertJsonPath('active_inning', 2);

        // Select individual Team 2 striker / non-striker / Team 1 bowler
        $this->actingAs($organizer)->postJson(route('matches.ball-by-ball', $match), [
            'action' => 'change_striker',
            'striker_id' => $t2Sub->id,
        ])->assertOk()->assertJsonPath('striker.id', $t2Sub->id);

        $this->actingAs($organizer)->postJson(route('matches.ball-by-ball', $match), [
            'action' => 'change_non_striker',
            'non_striker_id' => $t2Open2->id,
        ])->assertOk()->assertJsonPath('non_striker.id', $t2Open2->id);

        $this->actingAs($organizer)->postJson(route('matches.ball-by-ball', $match), [
            'action' => 'select_bowler',
            'bowler_id' => $t1Bowler->id,
        ])->assertOk()->assertJsonPath('bowler.id', $t1Bowler->id);

        // Record 0.1 and 0.2 in 2nd innings
        $this->actingAs($organizer)->postJson(route('matches.ball-by-ball', $match), [
            'action' => 'run',
            'runs' => 4,
            'shot' => 'cover',
        ])->assertOk();

        $resp = $this->actingAs($organizer)->postJson(route('matches.ball-by-ball', $match), [
            'action' => 'run',
            'runs' => 6,
            'shot' => 'long_on',
        ])->assertOk()->json();

        // Latest over/ball of 2nd innings must be first, followed by 0.1, then 1st innings 5.6
        $comm = $resp['state']['commentary'] ?? [];
        $this->assertGreaterThanOrEqual(3, count($comm));
        $this->assertSame(2, (int) $comm[0]['inning']);
        $this->assertSame('0.2', $comm[0]['ball']);
        $this->assertSame('0.1', $comm[1]['ball']);
        $this->assertSame(1, (int) $comm[2]['inning']);
        $this->assertSame('5.6', $comm[2]['ball']);

        $ww = $resp['state']['wagon_wheel'] ?? [];
        $this->assertCount(2, $ww);
        $this->assertSame(2, (int) $ww[0]['inning']);
        $this->assertSame('Rohit', $ww[0]['striker']);
    }

    public function test_legacy_commentary_shots_backfill_wagon_wheel_on_show(): void
    {
        $organizer = User::factory()->create();
        $match = CricketMatch::create([
            'user_id' => $organizer->id,
            'team1_name' => 'Alpha XI',
            'team2_name' => 'Beta XI',
            'match_date' => now()->toDateString(),
            'total_overs' => 10,
            'status' => 'live',
            'live_state' => [
                'inning' => 2,
                'batting_team_number' => 2,
                'bowling_team_number' => 1,
                'wagon_wheel' => [],
                'commentary' => [
                    [
                        'id' => 'legacy_2_1',
                        'ball' => '0.2',
                        'badge' => '4',
                        'badge_type' => 'four',
                        'shot' => 'Cover Drive',
                        'heading' => 'Bowler to Rohit, FOUR!',
                        'text' => 'Cracking cover drive',
                    ],
                    [
                        'id' => 'legacy_1_1',
                        'ball' => '4.6',
                        'badge' => '6',
                        'badge_type' => 'six',
                        'shot' => 'Pull Shot',
                        'heading' => 'Old to Viraj, SIX!',
                        'text' => 'Pulled for six',
                    ],
                ],
            ],
        ]);

        $this->actingAs($organizer)->get(route('matches.show', $match))->assertOk();

        $freshState = $match->fresh()->live_state;
        $this->assertCount(2, $freshState['wagon_wheel']);
        $this->assertSame('cover', $freshState['wagon_wheel'][0]['shot_zone']);
        $this->assertSame(2, $freshState['wagon_wheel'][0]['inning']);
        $this->assertSame('Rohit', $freshState['wagon_wheel'][0]['striker']);
        $this->assertSame('midwicket', $freshState['wagon_wheel'][1]['shot_zone']);
        $this->assertSame(1, $freshState['wagon_wheel'][1]['inning']);
    }
}
