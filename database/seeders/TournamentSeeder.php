<?php

namespace Database\Seeders;

use App\Models\CricketMatch;
use App\Models\MatchPlayer;
use App\Models\Score;
use App\Models\Tournament;
use App\Models\TournamentFixture;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Schema;

class TournamentSeeder extends Seeder
{
    /**
     * Seed a sample complete CricApp tournament with fixtures, scores, sponsors, awards, and player stats.
     */
    public function run(): void
    {
        if (!Schema::hasTable('tournaments') || !Schema::hasTable('tournament_fixtures')) {
            return;
        }

        $slug = 'himalayan-premier-league-2026';
        if (Tournament::where('slug', $slug)->exists()) {
            return;
        }

        $organizer = User::where('email', 'shubhamthakurst0007@gmail.com')->first()
            ?? User::where('email', 'shubhamthakurst07@gmail.com')->first()
            ?? User::where('is_admin', true)->first()
            ?? User::first();

        if (!$organizer) {
            return;
        }

        $teamsMeta = [
            ['name' => 'Shimla Strikers', 'short' => 'SHI', 'pool' => 'Group A'],
            ['name' => 'Solan Titans', 'short' => 'SOL', 'pool' => 'Group A'],
            ['name' => 'Mandi Mavericks', 'short' => 'MAN', 'pool' => 'Group A'],
            ['name' => 'Kullu Kings', 'short' => 'KUL', 'pool' => 'Group A'],
            ['name' => 'Dharamshala Daredevils', 'short' => 'DHA', 'pool' => 'Group B'],
            ['name' => 'Kangra Royals', 'short' => 'KAN', 'pool' => 'Group B'],
            ['name' => 'Hamirpur Hawks', 'short' => 'HAM', 'pool' => 'Group B'],
            ['name' => 'Una United', 'short' => 'UNA', 'pool' => 'Group B'],
        ];

        $awards = [
            ['title' => 'Man of the Series', 'prize' => '🏆 Champion Trophy + ₹11,000', 'winner' => ''],
            ['title' => 'Orange Cap (Most Runs)', 'prize' => '🧡 Cap + Pro Cricket Bat', 'winner' => ''],
            ['title' => 'Purple Cap (Most Wickets)', 'prize' => '💜 Cap + Bowling Spikes', 'winner' => ''],
            ['title' => 'Best Fielder', 'prize' => '🧤 Trophy + Cash Prize', 'winner' => ''],
            ['title' => 'Man of the Final', 'prize' => '⭐ Final MVP Trophy', 'winner' => ''],
        ];

        $sponsors = [
            [
                'name' => 'CricApp Official',
                'tier' => 'Title Sponsor',
                'logo_url' => '',
                'link_url' => 'https://www.cricapp.in',
            ],
            [
                'name' => 'Himalayan Sports Hub',
                'tier' => 'Powered By',
                'logo_url' => '',
                'link_url' => 'https://www.cricapp.in/grounds',
            ],
        ];

        $startDate = now()->subDay()->toDateString();

        $tournament = Tournament::create([
            'user_id' => $organizer->id,
            'name' => 'Himalayan Premier League 2026',
            'slug' => $slug,
            'format' => 'groups_knockout',
            'overs' => 10,
            'ball_type' => 'Tennis Ball',
            'venue' => 'Shimla Cricket Ground',
            'start_date' => $startDate,
            'daily_start_time' => '09:30',
            'matches_per_day' => 4,
            'match_duration_mins' => 60,
            'break_mins' => 15,
            'teams' => $teamsMeta,
            'awards' => $awards,
            'sponsors' => $sponsors,
            'status' => 'live',
            'rules_notes' => "10 overs per side | Max 2 overs per bowler | Super Over in case of tie | Fair play & umpire decision is final.",
        ]);

        // Group round-robin pairs interleaved across Group A & Group B
        $groupA = ['Shimla Strikers', 'Solan Titans', 'Mandi Mavericks', 'Kullu Kings'];
        $groupB = ['Dharamshala Daredevils', 'Kangra Royals', 'Hamirpur Hawks', 'Una United'];

        $pairsA = $this->roundRobinPairs($groupA);
        $pairsB = $this->roundRobinPairs($groupB);

        $rawPairs = [];
        $maxPairs = max(count($pairsA), count($pairsB));
        for ($i = 0; $i < $maxPairs; $i++) {
            if (isset($pairsA[$i])) {
                $rawPairs[] = ['round' => 'Group A', 'pool' => 'Group A', 't1' => $pairsA[$i][0], 't2' => $pairsA[$i][1]];
            }
            if (isset($pairsB[$i])) {
                $rawPairs[] = ['round' => 'Group B', 'pool' => 'Group B', 't1' => $pairsB[$i][0], 't2' => $pairsB[$i][1]];
            }
        }

        $rawPairs[] = ['round' => 'Semi-Final 1', 'pool' => 'Knockout', 't1' => 'Group A #1', 't2' => 'Group B #2'];
        $rawPairs[] = ['round' => 'Semi-Final 2', 'pool' => 'Knockout', 't1' => 'Group B #1', 't2' => 'Group A #2'];
        $rawPairs[] = ['round' => 'Final', 'pool' => 'Final', 't1' => 'Winner SF 1', 't2' => 'Winner SF 2'];

        $completedConfigs = [
            0 => [
                'status' => 'completed',
                'winner' => $pairsA[0][0],
                'summary' => "{$pairsA[0][0]} won by 18 runs",
                'motm' => 'Aarav Thakur',
                't1_score' => [118, 4, '10.0'],
                't2_score' => [100, 7, '10.0'],
                't1_players' => [
                    ['name' => 'Aarav Thakur', 'role' => 'Batter', 'runs' => 58, 'balls' => 26, 'fours' => 5, 'sixes' => 4, 'dismissal' => 'not out', 'overs' => '0.0', 'maidens' => 0, 'rc' => 0, 'wkts' => 0],
                    ['name' => 'Vikram Chauhan', 'role' => 'All-Rounder', 'runs' => 34, 'balls' => 19, 'fours' => 4, 'sixes' => 1, 'dismissal' => 'caught', 'overs' => '2.0', 'maidens' => 0, 'rc' => 14, 'wkts' => 3],
                    ['name' => 'Sahil Verma', 'role' => 'Bowler', 'runs' => 12, 'balls' => 8, 'fours' => 1, 'sixes' => 0, 'dismissal' => 'not out', 'overs' => '2.0', 'maidens' => 1, 'rc' => 9, 'wkts' => 2],
                ],
                't2_players' => [
                    ['name' => 'Rohan Kashyap', 'role' => 'Batter', 'runs' => 42, 'balls' => 24, 'fours' => 4, 'sixes' => 2, 'dismissal' => 'bowled', 'overs' => '2.0', 'maidens' => 0, 'rc' => 21, 'wkts' => 1],
                    ['name' => 'Nitin Sharma', 'role' => 'Bowler', 'runs' => 19, 'balls' => 14, 'fours' => 2, 'sixes' => 0, 'dismissal' => 'caught', 'overs' => '2.0', 'maidens' => 0, 'rc' => 18, 'wkts' => 2],
                ],
            ],
            1 => [
                'status' => 'completed',
                'winner' => $pairsB[0][0],
                'summary' => "{$pairsB[0][0]} won by 5 wickets",
                'motm' => 'Karan Negi',
                't1_score' => [96, 6, '10.0'],
                't2_score' => [99, 5, '9.2'],
                't1_players' => [
                    ['name' => 'Karan Negi', 'role' => 'All-Rounder', 'runs' => 49, 'balls' => 25, 'fours' => 4, 'sixes' => 3, 'dismissal' => 'caught', 'overs' => '2.0', 'maidens' => 0, 'rc' => 16, 'wkts' => 2],
                    ['name' => 'Harsh Rana', 'role' => 'Bowler', 'runs' => 18, 'balls' => 12, 'fours' => 2, 'sixes' => 0, 'dismissal' => 'bowled', 'overs' => '2.0', 'maidens' => 0, 'rc' => 15, 'wkts' => 3],
                ],
                't2_players' => [
                    ['name' => 'Deepak Katoch', 'role' => 'Batter', 'runs' => 46, 'balls' => 22, 'fours' => 3, 'sixes' => 3, 'dismissal' => 'not out', 'overs' => '0.0', 'maidens' => 0, 'rc' => 0, 'wkts' => 0],
                    ['name' => 'Ankit Dogra', 'role' => 'Bowler', 'runs' => 21, 'balls' => 15, 'fours' => 2, 'sixes' => 1, 'dismissal' => 'lbw', 'overs' => '2.0', 'maidens' => 0, 'rc' => 19, 'wkts' => 2],
                ],
            ],
            4 => [
                'status' => 'completed',
                'winner' => $pairsA[2][0],
                'summary' => "{$pairsA[2][0]} won by 24 runs",
                'motm' => 'Aarav Thakur',
                't1_score' => [124, 3, '10.0'],
                't2_score' => [100, 8, '10.0'],
                't1_players' => [
                    ['name' => 'Aarav Thakur', 'role' => 'Batter', 'runs' => 47, 'balls' => 20, 'fours' => 4, 'sixes' => 3, 'dismissal' => 'caught', 'overs' => '0.0', 'maidens' => 0, 'rc' => 0, 'wkts' => 0],
                    ['name' => 'Vikram Chauhan', 'role' => 'All-Rounder', 'runs' => 39, 'balls' => 18, 'fours' => 3, 'sixes' => 2, 'dismissal' => 'not out', 'overs' => '2.0', 'maidens' => 0, 'rc' => 12, 'wkts' => 2],
                    ['name' => 'Sahil Verma', 'role' => 'Bowler', 'runs' => 10, 'balls' => 6, 'fours' => 1, 'sixes' => 0, 'dismissal' => 'not out', 'overs' => '2.0', 'maidens' => 0, 'rc' => 11, 'wkts' => 3],
                ],
                't2_players' => [
                    ['name' => 'Manish Thakur', 'role' => 'Batter', 'runs' => 36, 'balls' => 21, 'fours' => 3, 'sixes' => 2, 'dismissal' => 'bowled', 'overs' => '2.0', 'maidens' => 0, 'rc' => 22, 'wkts' => 1],
                ],
            ],
        ];

        $baseDate = Carbon::parse($startDate)->startOfDay();
        $slotMinutes = $tournament->match_duration_mins + $tournament->break_mins;

        foreach ($rawPairs as $idx => $p) {
            $dayOffset = intdiv($idx, 4);
            $slotInDay = $idx % 4;
            $matchDateTime = $baseDate->copy()
                ->addDays($dayOffset)
                ->setTime(9, 30)
                ->addMinutes($slotInDay * $slotMinutes);

            $cfg = $completedConfigs[$idx] ?? null;
            $cricketMatchId = null;

            if ($cfg) {
                $match = CricketMatch::create([
                    'user_id' => $organizer->id,
                    'tournament_id' => $tournament->id,
                    'team1_name' => $p['t1'],
                    'team2_name' => $p['t2'],
                    'match_date' => $matchDateTime->toDateString(),
                    'venue' => $tournament->venue,
                    'tournament_name' => $tournament->name . ' (' . $p['round'] . ')',
                    'match_type' => '10 Overs',
                    'total_overs' => 10,
                    'ball_type' => 'Tennis Ball',
                    'status' => 'completed',
                    'match_result' => $cfg['summary'],
                    'player_of_match' => $cfg['motm'],
                ]);
                $cricketMatchId = $match->id;

                Score::create([
                    'match_id' => $match->id,
                    'inning_number' => 1,
                    'batting_team' => $p['t1'],
                    'runs' => $cfg['t1_score'][0],
                    'wickets' => $cfg['t1_score'][1],
                    'overs' => $cfg['t1_score'][2],
                    'status' => 'completed',
                ]);
                Score::create([
                    'match_id' => $match->id,
                    'inning_number' => 2,
                    'batting_team' => $p['t2'],
                    'runs' => $cfg['t2_score'][0],
                    'wickets' => $cfg['t2_score'][1],
                    'overs' => $cfg['t2_score'][2],
                    'status' => 'completed',
                ]);

                foreach ($cfg['t1_players'] as $pl) {
                    MatchPlayer::create([
                        'match_id' => $match->id,
                        'team_number' => 1,
                        'team_name' => $p['t1'],
                        'player_name' => $pl['name'],
                        'player_role' => $pl['role'],
                        'runs_scored' => $pl['runs'],
                        'balls_faced' => $pl['balls'],
                        'fours' => $pl['fours'],
                        'sixes' => $pl['sixes'],
                        'dismissal' => $pl['dismissal'],
                        'overs_bowled' => $pl['overs'],
                        'maidens' => $pl['maidens'],
                        'runs_conceded' => $pl['rc'],
                        'wickets_taken' => $pl['wkts'],
                    ]);
                }

                foreach ($cfg['t2_players'] as $pl) {
                    MatchPlayer::create([
                        'match_id' => $match->id,
                        'team_number' => 2,
                        'team_name' => $p['t2'],
                        'player_name' => $pl['name'],
                        'player_role' => $pl['role'],
                        'runs_scored' => $pl['runs'],
                        'balls_faced' => $pl['balls'],
                        'fours' => $pl['fours'],
                        'sixes' => $pl['sixes'],
                        'dismissal' => $pl['dismissal'],
                        'overs_bowled' => $pl['overs'],
                        'maidens' => $pl['maidens'],
                        'runs_conceded' => $pl['rc'],
                        'wickets_taken' => $pl['wkts'],
                    ]);
                }
            }

            TournamentFixture::create([
                'tournament_id' => $tournament->id,
                'cricket_match_id' => $cricketMatchId,
                'match_number' => $idx + 1,
                'round_name' => $p['round'],
                'pool_name' => $p['pool'],
                'team1_name' => $p['t1'],
                'team2_name' => $p['t2'],
                'scheduled_date' => $matchDateTime->toDateString(),
                'scheduled_time' => $matchDateTime->format('h:i A'),
                'venue' => $tournament->venue,
                'status' => $cfg ? 'completed' : 'scheduled',
                'winner_name' => $cfg['winner'] ?? null,
                'result_summary' => $cfg['summary'] ?? null,
                'man_of_the_match' => $cfg['motm'] ?? null,
                'team1_runs' => $cfg['t1_score'][0] ?? null,
                'team1_wickets' => $cfg['t1_score'][1] ?? null,
                'team1_overs' => $cfg['t1_score'][2] ?? null,
                'team2_runs' => $cfg['t2_score'][0] ?? null,
                'team2_wickets' => $cfg['t2_score'][1] ?? null,
                'team2_overs' => $cfg['t2_score'][2] ?? null,
            ]);
        }
    }

    /**
     * Circle-method round-robin pairs generator.
     */
    protected function roundRobinPairs(array $teams): array
    {
        $n = count($teams);
        if ($n < 2) {
            return [];
        }
        $list = array_values($teams);
        if ($n % 2 === 1) {
            $list[] = null;
            $n++;
        }

        $pairs = [];
        $rounds = $n - 1;
        for ($r = 0; $r < $rounds; $r++) {
            for ($i = 0; $i < $n / 2; $i++) {
                $t1 = $list[$i];
                $t2 = $list[$n - 1 - $i];
                if ($t1 !== null && $t2 !== null) {
                    $pairs[] = [$t1, $t2];
                }
            }
            $fixed = array_shift($list);
            $last = array_pop($list);
            array_unshift($list, $last);
            array_unshift($list, $fixed);
        }

        return $pairs;
    }
}
