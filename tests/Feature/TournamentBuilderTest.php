<?php

namespace Tests\Feature;

use App\Models\MatchPlayer;
use App\Models\Tournament;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TournamentBuilderTest extends TestCase
{
    use RefreshDatabase;

    public function test_ipl_style_10_team_tournament_generates_timed_fixtures_and_custom_awards(): void
    {
        $organizer = User::factory()->create();

        $teams10 = implode("\n", [
            'Mumbai Indians', 'Chennai Super Kings', 'RCB', 'KKR', 'SRH',
            'Delhi Capitals', 'Rajasthan Royals', 'Punjab Kings', 'Gujarat Titans', 'LSG',
        ]);

        $res = $this->actingAs($organizer)->post(route('tournaments.store'), [
            'name' => 'Gully IPL Cup 2027',
            'format' => 'ipl_style',
            'overs' => 5,
            'ball_type' => 'Tennis Ball',
            'venue' => 'Shimla Ground',
            'start_date' => '2026-12-20',
            'daily_start_time' => '09:00',
            'matches_per_day' => 4,
            'break_mins' => 10,
            'teams_text' => $teams10,
            'awards_title' => ['Man of the Match', 'Best Fielder', 'Best Bowler'],
            'awards_prize' => ['Trophy + Medal', '₹2,100 Cash', 'Purple Cap'],
        ]);

        $tournament = Tournament::first();
        $this->assertNotNull($tournament);
        $res->assertRedirect(route('tournaments.show', $tournament));

        // 10 teams single round robin = 45 league + 4 playoffs = 49 fixtures
        $this->assertSame(49, $tournament->fixtures()->count());
        // 5 overs => max(45, 5*8+10) = 50 mins + 10m break = 60m slots
        $first = $tournament->fixtures()->where('match_number', 1)->first();
        $second = $tournament->fixtures()->where('match_number', 2)->first();
        $fifth = $tournament->fixtures()->where('match_number', 5)->first();

        $this->assertSame('09:00 AM', $first->scheduled_time);
        $this->assertSame('10:00 AM', $second->scheduled_time);
        $this->assertSame('2026-12-20', $first->scheduled_date->toDateString());
        // 5th match rolls over to Day 2 at 09:00 AM because matches_per_day = 4
        $this->assertSame('2026-12-21', $fifth->scheduled_date->toDateString());
        $this->assertSame('09:00 AM', $fifth->scheduled_time);

        // Public link and PDF route work
        $this->get(route('tournaments.show', $tournament))
            ->assertStatus(200)
            ->assertSee('Best Fielder')
            ->assertSee('Best Bowler')
            ->assertSee('Qualifier 1');

        $this->get(route('tournaments.pdf', $tournament))
            ->assertStatus(200)
            ->assertSee('Download / Print Fixture PDF')
            ->assertSee('Best Fielder');
    }

    public function test_groups_knockout_splits_pools_updates_points_table_and_starts_live_match(): void
    {
        $organizer = User::factory()->create();

        $this->actingAs($organizer)->post(route('tournaments.store'), [
            'name' => 'Ten Team Pool Cup',
            'format' => 'groups_knockout',
            'overs' => 6,
            'ball_type' => 'Tape Ball',
            'start_date' => '2026-12-21',
            'daily_start_time' => '10:00',
            'matches_per_day' => 5,
            'break_mins' => 15,
            'teams_text' => "T1\nT2\nT3\nT4\nT5\nT6\nT7\nT8\nT9\nT10",
            'sponsors_name' => ['Himalayan Sports Co', 'Chai Junction'],
            'sponsors_tier' => ['Title Sponsor', 'Powered By'],
            'sponsors_link' => ['https://example.com/sponsor', 'instagram.com/chaijunction'],
        ])->assertRedirect();

        $tournament = Tournament::firstOrFail();
        // 5 teams per group => 10 + 10 pool matches + 2 SFs + 1 Final = 23 fixtures
        $this->assertSame(23, $tournament->fixtures()->count());
        $this->assertCount(2, $tournament->sponsors);

        $fx1 = $tournament->fixtures()->where('match_number', 1)->firstOrFail();

        // Update result + Man of the Match
        $this->actingAs($organizer)->post(route('tournaments.fixtures.result', [$tournament, $fx1]), [
            'status' => 'completed',
            'winner_name' => $fx1->team1_name,
            'result_summary' => "{$fx1->team1_name} won by 12 runs",
            'man_of_the_match' => 'Rohit Negi',
            'team1_runs' => 72,
            'team1_wickets' => 3,
            'team1_overs' => '6.0',
            'team2_runs' => 60,
            'team2_wickets' => 5,
            'team2_overs' => '6.0',
        ])->assertRedirect();

        $standings = $tournament->fresh()->computeStandings();
        $poolRows = collect($standings[$fx1->pool_name]);
        $winnerRow = $poolRows->firstWhere('team', $fx1->team1_name);
        $this->assertSame(1, $winnerRow['won']);
        $this->assertSame(2, $winnerRow['points']);
        $this->assertGreaterThan(0, $winnerRow['nrr']);

        // Launch another fixture into Live Scorer & verify sponsors display on match score page
        $fx2 = $tournament->fixtures()->where('match_number', 2)->firstOrFail();
        $startRes = $this->actingAs($organizer)->post(route('tournaments.fixtures.start-match', [$tournament, $fx2]));
        $startRes->assertRedirect();
        $linkedMatchId = $fx2->fresh()->cricket_match_id;
        $this->assertNotNull($linkedMatchId);
        $this->assertSame('live', $fx2->fresh()->status);

        $this->get(route('matches.show', $linkedMatchId))
            ->assertStatus(200)
            ->assertSee('Official Tournament Sponsors')
            ->assertSee('Himalayan Sports Co')
            ->assertSee('Chai Junction');

        $this->get(route('tournaments.pdf', $tournament))
            ->assertStatus(200)
            ->assertSee('Official Tournament Sponsors')
            ->assertSee('Himalayan Sports Co');

        // Record player stats in linked match & verify Cricbuzz-style Tournament Leaderboards
        MatchPlayer::create([
            'match_id' => $linkedMatchId,
            'team_number' => 1,
            'team_name' => $fx2->team1_name,
            'player_name' => 'Aarav Thakur',
            'runs_scored' => 64,
            'balls_faced' => 32,
            'fours' => 6,
            'sixes' => 4,
            'dismissal' => 'not out',
        ]);
        MatchPlayer::create([
            'match_id' => $linkedMatchId,
            'team_number' => 2,
            'team_name' => $fx2->team2_name,
            'player_name' => 'Rohan Verma',
            'overs_bowled' => '3.0',
            'maidens' => 1,
            'runs_conceded' => 14,
            'wickets_taken' => 3,
        ]);

        $stats = $tournament->fresh()->computePlayerStats();
        $this->assertSame('Aarav Thakur', $stats['most_runs'][0]['player_name']);
        $this->assertSame(64, $stats['most_runs'][0]['runs']);
        $this->assertSame(200.0, $stats['best_strike_rate'][0]['strike_rate']);
        $this->assertSame('Rohan Verma', $stats['most_wickets'][0]['player_name']);
        $this->assertSame(3, $stats['most_wickets'][0]['wickets']);

        $this->get(route('tournaments.show', $tournament))
            ->assertStatus(200)
            ->assertSee('Most Runs')
            ->assertSee('Most Wickets')
            ->assertSee('Batting Average')
            ->assertSee('Strike Rate')
            ->assertSee('Aarav Thakur')
            ->assertSee('Rohan Verma');
    }

    public function test_tournament_seeder_creates_full_sample_tournament_idempotently_and_matches_hide_cricheroes_arena(): void
    {
        $admin = User::factory()->create([
            'name' => 'Shubham Thakur',
            'email' => 'shubhamthakurst0007@gmail.com',
            'is_admin' => true,
        ]);

        (new \Database\Seeders\TournamentSeeder())->run();
        (new \Database\Seeders\TournamentSeeder())->run();

        $this->assertSame(1, Tournament::where('slug', 'himalayan-premier-league-2026')->count());

        $seeded = Tournament::where('slug', 'himalayan-premier-league-2026')->firstOrFail();
        $stats = $seeded->computePlayerStats();
        $this->assertSame('Aarav Thakur', $stats['most_runs'][0]['player_name']);
        $this->assertSame(105, $stats['most_runs'][0]['runs']);
        $this->assertSame('Sahil Verma', $stats['most_wickets'][0]['player_name']);
        $this->assertSame(5, $stats['most_wickets'][0]['wickets']);

        $this->get(route('tournaments.show', [$seeded, 'tab' => 'squads']))
            ->assertStatus(200)
            ->assertSee('Himalayan Premier League 2026')
            ->assertSee('105 Runs')
            ->assertSee('5 Wkts')
            ->assertSee('Shimla Strikers Squad')
            ->assertSee('Shimla Cricket Ground')
            ->assertSee('Overview');

        // Local Cricket Live Center merges Group A & B under one unified tournament series with tournament_url
        \Illuminate\Support\Facades\Cache::flush();
        $localFormatted = \App\Models\CricketMatch::getAllFormattedForLiveCenter($admin->id);
        $this->assertNotEmpty($localFormatted);
        $this->assertSame('Himalayan Premier League 2026', $localFormatted[0]['series']);
        $this->assertStringContainsString('/tournaments/himalayan-premier-league-2026', (string) $localFormatted[0]['tournament_url']);
        $this->assertStringContainsString('?from=local', (string) $localFormatted[0]['match_url']);

        $this->actingAs($admin)->get(route('matches.index'))
            ->assertStatus(200)
            ->assertDontSee('CricHeroes Match Arena')
            ->assertSee('CricApp Match Center');

        $firstLinkedMatchId = $seeded->fixtures()->whereNotNull('cricket_match_id')->value('cricket_match_id');
        $fan = User::factory()->create(['name' => 'Fan Viewer']);
        $this->actingAs($fan)->get(route('matches.show', $firstLinkedMatchId) . '?from=local')
            ->assertStatus(200)
            ->assertDontSee('CRICHEROES MATCH ARENA')
            ->assertSee('CRICAPP MATCH CENTER')
            ->assertSee('?tab=stats', false)
            ->assertSee('?tab=squads', false)
            ->assertSee('?tab=table', false);
    }
}
