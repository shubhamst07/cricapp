<?php

namespace Tests\Feature;

use App\Console\Commands\SyncLiveCommentaryCommand;
use App\Models\CricketSnapshot;
use App\Services\CricketDataService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class ScorecardDatabasePersistenceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Config::set('services.cricket.provider', 'cricapi');
        Config::set('services.cricket.api_key', 'test-cricapi-key');
        Config::set('services.cricket.allow_scorecard_api', true);
        Config::set('services.cricket.disable_scorecard_api', false);
        Config::set('services.cricket.ttl.current_matches', 900);
        Config::set('services.cricket.ttl.match_detail', 900);
        Config::set('services.cricket.ttl.scorecard', 900);
        Cache::flush();
    }

    public function test_15_minute_sync_saves_cricapi_batting_and_bowling_cards_to_database_and_serves_from_db(): void
    {
        $matchId = '5a984dfc-39ac-4833-9d0b-5b080533c12e';

        Http::fake([
            'https://api.cricapi.com/v1/currentMatches*' => Http::response([
                'status' => 'success',
                'info' => ['totalRows' => 1],
                'data' => [[
                    'id' => $matchId,
                    'name' => 'Australia vs New Zealand, 1st Test',
                    'matchType' => 'test',
                    'status' => 'Day 3: Australia lead by 87 runs',
                    'venue' => 'Perth Stadium',
                    'matchStarted' => true,
                    'matchEnded' => false,
                    'teams' => ['Australia', 'New Zealand'],
                    'score' => [
                        ['r' => 228, 'w' => 10, 'o' => 75.4, 'inning' => 'Australia Inning 1'],
                        ['r' => 374, 'w' => 10, 'o' => 145.2, 'inning' => 'New Zealand Inning 1'],
                        ['r' => 233, 'w' => 4, 'o' => 78, 'inning' => 'Australia Inning 2'],
                    ],
                ]],
            ], 200),
            'https://api.cricapi.com/v1/match_scorecard*' => Http::response([
                'status' => 'success',
                'data' => [
                    'id' => $matchId,
                    'matchEnded' => false,
                    'score' => [
                        ['r' => 228, 'w' => 10, 'o' => 75.4, 'inning' => 'Australia Inning 1'],
                        ['r' => 374, 'w' => 10, 'o' => 145.2, 'inning' => 'New Zealand Inning 1'],
                        ['r' => 233, 'w' => 4, 'o' => 78, 'inning' => 'Australia Inning 2'],
                    ],
                    'scorecard' => [
                        [
                            'inning' => 'Australia Inning 1',
                            'batting' => [
                                ['batsman' => ['id' => 'p1', 'name' => 'Usman Khawaja'], 'dismissal-text' => 'b Boult', 'r' => 45, 'b' => 88, '4s' => 6, '6s' => 0, 'sr' => '51.14'],
                            ],
                            'bowling' => [
                                ['bowler' => ['id' => 'b1', 'name' => 'Trent Boult'], 'o' => 20, 'm' => 4, 'r' => 62, 'w' => 3, 'eco' => '3.10'],
                            ],
                        ],
                        [
                            'inning' => 'New Zealand Inning 1',
                            'batting' => [
                                ['batsman' => ['id' => 'p2', 'name' => 'Kane Williamson'], 'dismissal-text' => 'c Carey b Cummins', 'r' => 112, 'b' => 210, '4s' => 11, '6s' => 1, 'sr' => '53.33'],
                            ],
                            'bowling' => [
                                ['bowler' => ['id' => 'b2', 'name' => 'Pat Cummins'], 'o' => 30, 'm' => 6, 'r' => 84, 'w' => 4, 'eco' => '2.80'],
                            ],
                        ],
                        [
                            'inning' => 'Australia Inning 2',
                            'batting' => [
                                ['batsman' => ['id' => 'p3', 'name' => 'Steve Smith'], 'dismissal-text' => 'not out', 'r' => 89, 'b' => 150, '4s' => 9, '6s' => 0, 'sr' => '59.33'],
                            ],
                            'bowling' => [
                                ['bowler' => ['id' => 'b3', 'name' => 'Tim Southee'], 'o' => 18, 'm' => 3, 'r' => 54, 'w' => 2, 'eco' => '3.00'],
                            ],
                        ],
                    ],
                ],
            ], 200),
        ]);

        // Run the same controller cron endpoint hit every 15 minutes
        $cronResp = $this->getJson('/api/cron/sync-live-matches');
        $cronResp->assertOk()->assertJsonPath('status', 'success');
        $this->assertGreaterThanOrEqual(1, $cronResp->json('synced_matches_count'));

        // Verify snapshots are persisted in DB
        $this->assertDatabaseHas('cricket_snapshots', ['snapshot_key' => 'matches:current', 'kind' => 'matches']);
        $this->assertDatabaseHas('cricket_snapshots', ['snapshot_key' => "match:{$matchId}", 'kind' => 'match_detail']);
        $this->assertDatabaseHas('cricket_snapshots', [
            'snapshot_key' => "scorecard:{$matchId}",
            'kind' => 'scorecard',
            'has_player_data' => 1,
        ]);

        // Simulate ephemeral container cache wipe + subsequent visitor API failures
        Cache::flush();
        Http::fake([
            '*' => Http::response(['status' => 'failure', 'reason' => 'Blocked hits today exceeded'], 200),
        ]);

        // Visitor reads scorecard via service & HTTP API -> served straight from DB!
        $service = app(CricketDataService::class);
        $cachedFromDb = $service->getCachedScorecard($matchId);
        $this->assertNotNull($cachedFromDb);
        $this->assertCount(3, $cachedFromDb['data']['innings']);
        $this->assertSame('Steve Smith', $cachedFromDb['data']['innings'][2]['batting'][0]['name']);
        $this->assertSame('Tim Southee', $cachedFromDb['data']['innings'][2]['bowling'][0]['name']);

        $apiResp = $this->getJson("/api/matches/{$matchId}/scorecard");
        $apiResp->assertOk()
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('data.innings.0.batting.0.name', 'Usman Khawaja')
            ->assertJsonPath('data.innings.2.batting.0.name', 'Steve Smith')
            ->assertJsonPath('data.innings.2.bowling.0.name', 'Tim Southee');
    }

    public function test_empty_scorecard_never_overwrites_existing_database_player_records(): void
    {
        $matchId = 'uuid-preserve-players-1';

        $validPayload = [
            'status' => 'success',
            'data' => [
                'innings' => [[
                    'team' => 'India',
                    'score' => '210/3',
                    'overs' => '20',
                    'batting' => [['name' => 'Virat Kohli', 'runs' => 82, 'balls' => 50]],
                    'bowling' => [['name' => 'Mitchell Starc', 'overs' => '4', 'wickets' => 1]],
                ]],
                'batting' => [['name' => 'Virat Kohli', 'runs' => 82, 'balls' => 50]],
                'bowling' => [['name' => 'Mitchell Starc', 'overs' => '4', 'wickets' => 1]],
            ],
        ];

        CricketSnapshot::saveSnapshot("scorecard:{$matchId}", 'scorecard', $matchId, $validPayload, 'cricapi', true, 'sig1');

        // Attempt to overwrite with summary-only payload
        CricketSnapshot::saveSnapshot("scorecard:{$matchId}", 'scorecard', $matchId, [
            'status' => 'success',
            'data' => ['innings' => [['team' => 'India', 'score' => '210/3', 'batting' => [], 'bowling' => []]], 'batting' => [], 'bowling' => []],
        ], 'cricapi', false, 'sig2');

        $stored = CricketSnapshot::getSnapshot("scorecard:{$matchId}");
        $this->assertTrue($stored->has_player_data);
        $this->assertSame('Virat Kohli', $stored->payload['data']['innings'][0]['batting'][0]['name']);

        // Simulate API returning error + cache miss -> must still return Virat Kohli from DB
        Cache::flush();
        Http::fake(['*' => Http::response(['status' => 'failure', 'reason' => 'Timeout'], 500)]);

        $service = app(CricketDataService::class);
        $result = $service->getMatchScorecard($matchId);
        $this->assertSame('Virat Kohli', $result['data']['innings'][0]['batting'][0]['name']);
    }

    public function test_fresh_database_snapshot_serves_requests_without_hitting_external_api(): void
    {
        $matchId = 'uuid-db-first-1';

        $validPayload = [
            'status' => 'success',
            'data' => [
                'innings' => [[
                    'team' => 'England',
                    'score' => '310/6',
                    'overs' => '50',
                    'batting' => [['name' => 'Joe Root', 'runs' => 104, 'balls' => 99]],
                    'bowling' => [['name' => 'Jasprit Bumrah', 'overs' => '10', 'wickets' => 3]],
                ]],
                'batting' => [['name' => 'Joe Root', 'runs' => 104, 'balls' => 99]],
                'bowling' => [['name' => 'Jasprit Bumrah', 'overs' => '10', 'wickets' => 3]],
            ],
        ];

        CricketSnapshot::saveSnapshot("scorecard:{$matchId}", 'scorecard', $matchId, $validPayload, 'cricapi', true, 'sig-fresh');

        Http::fake(); // Fail or record any outbound calls

        $service = app(CricketDataService::class);
        $result = $service->getMatchScorecard($matchId);

        $this->assertSame('Joe Root', $result['data']['batting'][0]['name']);
        Http::assertNothingSent();
    }
}
