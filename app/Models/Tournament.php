<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Tournament extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id',
        'name',
        'slug',
        'format',
        'overs',
        'ball_type',
        'venue',
        'start_date',
        'daily_start_time',
        'matches_per_day',
        'match_duration_mins',
        'break_mins',
        'teams',
        'awards',
        'sponsors',
        'status',
        'rules_notes',
    ];

    protected function casts(): array
    {
        return [
            'start_date' => 'date',
            'overs' => 'integer',
            'matches_per_day' => 'integer',
            'match_duration_mins' => 'integer',
            'break_mins' => 'integer',
            'teams' => 'array',
            'awards' => 'array',
            'sponsors' => 'array',
        ];
    }

    public function getRouteKeyName(): string
    {
        return 'slug';
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function fixtures(): HasMany
    {
        return $this->hasMany(TournamentFixture::class)->orderBy('match_number');
    }

    /**
     * Compute standings grouped by pool (or 'League Table' for single-table formats).
     */
    public function computeStandings(): array
    {
        $teams = collect($this->teams ?? []);
        $tables = [];

        foreach ($teams as $t) {
            $name = trim((string) ($t['name'] ?? ''));
            if ($name === '') {
                continue;
            }
            $pool = ($this->format === 'groups_knockout') ? ($t['pool'] ?? 'Group A') : 'League Standings';
            $tables[$pool][$name] = [
                'team' => $name,
                'short' => $t['short'] ?? strtoupper(substr(preg_replace('/[^A-Za-z0-9]/', '', $name), 0, 3) ?: 'TM'),
                'played' => 0,
                'won' => 0,
                'lost' => 0,
                'tied' => 0,
                'points' => 0,
                'runs_for' => 0,
                'overs_for' => 0.0,
                'runs_against' => 0,
                'overs_against' => 0.0,
                'nrr' => 0.0,
            ];
        }

        $leagueFixtures = $this->fixtures->filter(function ($fx) {
            return !in_array($fx->round_name, ['Qualifier 1', 'Eliminator', 'Qualifier 2', 'Semi-Final 1', 'Semi-Final 2', 'Final'], true);
        });

        foreach ($leagueFixtures as $fx) {
            if ($fx->status !== 'completed') {
                continue;
            }
            $pool = ($this->format === 'groups_knockout') ? ($fx->pool_name ?: 'Group A') : 'League Standings';
            if (!isset($tables[$pool][$fx->team1_name], $tables[$pool][$fx->team2_name])) {
                continue;
            }

            $tables[$pool][$fx->team1_name]['played']++;
            $tables[$pool][$fx->team2_name]['played']++;

            if ($fx->winner_name === $fx->team1_name) {
                $tables[$pool][$fx->team1_name]['won']++;
                $tables[$pool][$fx->team1_name]['points'] += 2;
                $tables[$pool][$fx->team2_name]['lost']++;
            } elseif ($fx->winner_name === $fx->team2_name) {
                $tables[$pool][$fx->team2_name]['won']++;
                $tables[$pool][$fx->team2_name]['points'] += 2;
                $tables[$pool][$fx->team1_name]['lost']++;
            } else {
                $tables[$pool][$fx->team1_name]['tied']++;
                $tables[$pool][$fx->team2_name]['tied']++;
                $tables[$pool][$fx->team1_name]['points'] += 1;
                $tables[$pool][$fx->team2_name]['points'] += 1;
            }

            if ($fx->team1_runs !== null && $fx->team2_runs !== null) {
                $ov1 = $this->oversToFloat($fx->team1_overs) ?: (float) $this->overs;
                $ov2 = $this->oversToFloat($fx->team2_overs) ?: (float) $this->overs;
                $tables[$pool][$fx->team1_name]['runs_for'] += (int) $fx->team1_runs;
                $tables[$pool][$fx->team1_name]['overs_for'] += $ov1;
                $tables[$pool][$fx->team1_name]['runs_against'] += (int) $fx->team2_runs;
                $tables[$pool][$fx->team1_name]['overs_against'] += $ov2;

                $tables[$pool][$fx->team2_name]['runs_for'] += (int) $fx->team2_runs;
                $tables[$pool][$fx->team2_name]['overs_for'] += $ov2;
                $tables[$pool][$fx->team2_name]['runs_against'] += (int) $fx->team1_runs;
                $tables[$pool][$fx->team2_name]['overs_against'] += $ov1;
            }
        }

        foreach ($tables as $pool => &$rows) {
            foreach ($rows as &$row) {
                $forRate = $row['overs_for'] > 0 ? ($row['runs_for'] / $row['overs_for']) : 0.0;
                $againstRate = $row['overs_against'] > 0 ? ($row['runs_against'] / $row['overs_against']) : 0.0;
                $row['nrr'] = round($forRate - $againstRate, 3);
            }
            unset($row);

            usort($rows, function ($a, $b) {
                if ($a['points'] !== $b['points']) {
                    return $b['points'] <=> $a['points'];
                }
                if ($a['nrr'] !== $b['nrr']) {
                    return $b['nrr'] <=> $a['nrr'];
                }
                return $b['won'] <=> $a['won'];
            });
        }
        unset($rows);

        return $tables;
    }

    protected function oversToFloat(?string $overs): float
    {
        if (empty($overs)) {
            return 0.0;
        }
        $parts = explode('.', (string) $overs);
        $full = (int) ($parts[0] ?? 0);
        $balls = (int) ($parts[1] ?? 0);
        return $full + ($balls / 6.0);
    }

    /**
     * Compute Cricbuzz-style tournament player leaderboards (Most Runs, Most Wickets, Average, Strike Rate, Economy, Boundaries).
     */
    public function computePlayerStats(): array
    {
        $fixtureMatchIds = $this->fixtures()
            ->whereNotNull('cricket_match_id')
            ->pluck('cricket_match_id')
            ->all();

        $directMatchIds = CricketMatch::where('tournament_id', $this->id)
            ->pluck('id')
            ->all();

        $matchIds = array_values(array_unique(array_filter(array_merge($fixtureMatchIds, $directMatchIds))));

        $empty = [
            'most_runs' => [],
            'most_wickets' => [],
            'best_average' => [],
            'best_strike_rate' => [],
            'best_economy' => [],
            'most_sixes' => [],
        ];

        if (empty($matchIds)) {
            return $empty;
        }

        $performances = MatchPlayer::whereIn('match_id', $matchIds)->get();
        if ($performances->isEmpty()) {
            return $empty;
        }

        $players = [];
        foreach ($performances as $p) {
            $cleanName = trim((string) $p->player_name);
            if ($cleanName === '') {
                continue;
            }
            $teamName = trim((string) $p->team_name);
            $key = $p->user_id
                ? ('u_' . (int) $p->user_id)
                : ('n_' . strtolower($cleanName) . '|' . strtolower($teamName));

            if (!isset($players[$key])) {
                $players[$key] = [
                    'player_name' => $cleanName,
                    'team_name' => $teamName,
                    'user_id' => $p->user_id ? (int) $p->user_id : null,
                    'match_ids' => [],
                    'innings' => 0,
                    'outs' => 0,
                    'not_outs' => 0,
                    'runs' => 0,
                    'balls' => 0,
                    'fours' => 0,
                    'sixes' => 0,
                    'highest' => 0,
                    'highest_not_out' => false,
                    'fifties' => 0,
                    'hundreds' => 0,
                    'bowling_innings' => 0,
                    'legal_balls' => 0,
                    'maidens' => 0,
                    'runs_conceded' => 0,
                    'wickets' => 0,
                    'best_wkts' => 0,
                    'best_runs' => 0,
                ];
            }

            $players[$key]['match_ids'][$p->match_id] = true;
            if (!$players[$key]['user_id'] && $p->user_id) {
                $players[$key]['user_id'] = (int) $p->user_id;
            }

            $runs = (int) $p->runs_scored;
            $balls = (int) $p->balls_faced;
            $dismissal = strtolower(trim((string) ($p->dismissal ?? '')));
            $didBat = $balls > 0 || $runs > 0 || ($dismissal !== '' && !in_array($dismissal, ['yet to bat', 'dnb'], true));
            $isOut = $didBat && $dismissal !== '' && !in_array($dismissal, ['not out', 'dnb', 'yet to bat'], true);

            if ($didBat) {
                $players[$key]['innings']++;
                if ($isOut) {
                    $players[$key]['outs']++;
                } else {
                    $players[$key]['not_outs']++;
                }
            }

            $players[$key]['runs'] += $runs;
            $players[$key]['balls'] += $balls;
            $players[$key]['fours'] += (int) $p->fours;
            $players[$key]['sixes'] += (int) $p->sixes;
            if ($runs >= 100) {
                $players[$key]['hundreds']++;
            } elseif ($runs >= 50) {
                $players[$key]['fifties']++;
            }
            if ($runs > $players[$key]['highest'] || ($runs === $players[$key]['highest'] && !$isOut && $runs > 0)) {
                $players[$key]['highest'] = $runs;
                $players[$key]['highest_not_out'] = !$isOut && $didBat;
            }

            $ovParts = explode('.', (string) ($p->overs_bowled ?? '0.0'));
            $ovFull = (int) ($ovParts[0] ?? 0);
            $ovBalls = (int) ($ovParts[1] ?? 0);
            $legal = ($ovFull * 6) + $ovBalls;
            $wkts = (int) $p->wickets_taken;
            $rc = (int) $p->runs_conceded;

            if ($legal > 0 || $wkts > 0 || $rc > 0) {
                $players[$key]['bowling_innings']++;
                $players[$key]['legal_balls'] += $legal;
                $players[$key]['maidens'] += (int) $p->maidens;
                $players[$key]['runs_conceded'] += $rc;
                $players[$key]['wickets'] += $wkts;

                if ($wkts > $players[$key]['best_wkts'] || ($wkts === $players[$key]['best_wkts'] && $wkts > 0 && $rc < $players[$key]['best_runs'])) {
                    $players[$key]['best_wkts'] = $wkts;
                    $players[$key]['best_runs'] = $rc;
                }
            }
        }

        $enriched = array_values(array_map(function ($row) {
            $row['matches'] = count($row['match_ids']);
            unset($row['match_ids']);

            $row['batting_avg'] = $row['outs'] > 0
                ? round($row['runs'] / $row['outs'], 2)
                : ($row['innings'] > 0 ? round((float) $row['runs'], 2) : 0.0);
            $row['strike_rate'] = $row['balls'] > 0
                ? round(($row['runs'] / $row['balls']) * 100, 2)
                : 0.0;
            $row['highest_str'] = $row['highest'] . ($row['highest_not_out'] && $row['highest'] > 0 ? '*' : '');

            $row['overs_bowled'] = floor($row['legal_balls'] / 6) . '.' . ($row['legal_balls'] % 6);
            $row['economy'] = $row['legal_balls'] > 0
                ? round(($row['runs_conceded'] / $row['legal_balls']) * 6, 2)
                : 0.0;
            $row['bowling_avg'] = $row['wickets'] > 0
                ? round($row['runs_conceded'] / $row['wickets'], 2)
                : 0.0;
            $row['best_bowling'] = $row['best_wkts'] > 0
                ? ($row['best_wkts'] . '/' . $row['best_runs'])
                : ($row['bowling_innings'] > 0 ? ('0/' . $row['runs_conceded']) : '0/0');

            return $row;
        }, $players));

        $sortBy = function (array $items, callable $filter, callable $cmp): array {
            $filtered = array_values(array_filter($items, $filter));
            usort($filtered, $cmp);
            return array_slice($filtered, 0, 15);
        };

        $mostRuns = $sortBy(
            $enriched,
            fn ($r) => $r['runs'] > 0 || $r['balls'] > 0,
            fn ($a, $b) => ($b['runs'] <=> $a['runs']) ?: ($b['strike_rate'] <=> $a['strike_rate'])
        );

        $bestAverage = $sortBy(
            $enriched,
            fn ($r) => $r['innings'] > 0 && $r['runs'] > 0,
            fn ($a, $b) => ($b['batting_avg'] <=> $a['batting_avg']) ?: ($b['runs'] <=> $a['runs'])
        );

        $bestStrikeRate = $sortBy(
            $enriched,
            fn ($r) => $r['balls'] > 0 && $r['runs'] > 0,
            fn ($a, $b) => ($b['strike_rate'] <=> $a['strike_rate']) ?: ($b['runs'] <=> $a['runs'])
        );

        $mostWickets = $sortBy(
            $enriched,
            fn ($r) => $r['wickets'] > 0 || $r['legal_balls'] > 0,
            fn ($a, $b) => ($b['wickets'] <=> $a['wickets']) ?: ($a['economy'] <=> $b['economy'])
        );

        $bestEconomy = $sortBy(
            $enriched,
            fn ($r) => $r['legal_balls'] > 0,
            fn ($a, $b) => ($a['economy'] <=> $b['economy']) ?: ($b['wickets'] <=> $a['wickets'])
        );

        $mostSixes = $sortBy(
            $enriched,
            fn ($r) => $r['sixes'] > 0 || $r['fours'] > 0,
            fn ($a, $b) => ($b['sixes'] <=> $a['sixes']) ?: ($b['fours'] <=> $a['fours']) ?: ($b['runs'] <=> $a['runs'])
        );

        return [
            'most_runs' => $mostRuns,
            'most_wickets' => $mostWickets,
            'best_average' => $bestAverage,
            'best_strike_rate' => $bestStrikeRate,
            'best_economy' => $bestEconomy,
            'most_sixes' => $mostSixes,
        ];
    }

    /**
     * Aggregate team squads & tournament stats per player for the Cricbuzz-style Squads tab.
     */
    public function computeSquads(): array
    {
        $fixtureMatchIds = $this->fixtures()
            ->whereNotNull('cricket_match_id')
            ->pluck('cricket_match_id')
            ->all();

        $directMatchIds = CricketMatch::where('tournament_id', $this->id)
            ->pluck('id')
            ->all();

        $matchIds = array_values(array_unique(array_filter(array_merge($fixtureMatchIds, $directMatchIds))));

        $squadsByTeam = [];
        foreach (($this->teams ?? []) as $t) {
            $name = trim((string) ($t['name'] ?? ''));
            if ($name === '') {
                continue;
            }
            $squadsByTeam[$name] = [
                'team' => $name,
                'short' => $t['short'] ?? strtoupper(substr(preg_replace('/[^A-Za-z0-9]/', '', $name), 0, 3) ?: 'TM'),
                'pool' => $t['pool'] ?? 'League',
                'players' => [],
            ];
        }

        if (!empty($matchIds)) {
            $performances = MatchPlayer::whereIn('match_id', $matchIds)->get();
            foreach ($performances as $p) {
                $teamName = trim((string) $p->team_name);
                $playerName = trim((string) $p->player_name);
                if ($teamName === '' || $playerName === '') {
                    continue;
                }
                if (!isset($squadsByTeam[$teamName])) {
                    $squadsByTeam[$teamName] = [
                        'team' => $teamName,
                        'short' => strtoupper(substr(preg_replace('/[^A-Za-z0-9]/', '', $teamName), 0, 3) ?: 'TM'),
                        'pool' => 'League',
                        'players' => [],
                    ];
                }
                $pKey = $p->user_id ? ('u_' . (int) $p->user_id) : ('n_' . strtolower($playerName));
                if (!isset($squadsByTeam[$teamName]['players'][$pKey])) {
                    $squadsByTeam[$teamName]['players'][$pKey] = [
                        'player_name' => $playerName,
                        'player_role' => $p->player_role ?: 'All-Rounder',
                        'user_id' => $p->user_id ? (int) $p->user_id : null,
                        'is_captain' => (bool) $p->is_captain,
                        'is_wicketkeeper' => (bool) $p->is_wicketkeeper,
                        'match_ids' => [],
                        'runs' => 0,
                        'wickets' => 0,
                    ];
                }
                $squadsByTeam[$teamName]['players'][$pKey]['match_ids'][$p->match_id] = true;
                $squadsByTeam[$teamName]['players'][$pKey]['runs'] += (int) $p->runs_scored;
                $squadsByTeam[$teamName]['players'][$pKey]['wickets'] += (int) $p->wickets_taken;
                if ($p->is_captain) {
                    $squadsByTeam[$teamName]['players'][$pKey]['is_captain'] = true;
                }
                if ($p->is_wicketkeeper) {
                    $squadsByTeam[$teamName]['players'][$pKey]['is_wicketkeeper'] = true;
                }
            }
        }

        foreach ($squadsByTeam as &$teamData) {
            $teamData['players'] = array_values(array_map(function ($pl) {
                $pl['matches'] = count($pl['match_ids']);
                unset($pl['match_ids']);
                return $pl;
            }, $teamData['players']));

            usort($teamData['players'], function ($a, $b) {
                return ($b['runs'] + $b['wickets'] * 20) <=> ($a['runs'] + $a['wickets'] * 20);
            });
        }
        unset($teamData);

        return array_values($squadsByTeam);
    }

    /**
     * Aggregate tournament venues with scheduled/completed match counts.
     */
    public function computeVenues(): array
    {
        $venues = [];
        foreach ($this->fixtures as $fx) {
            $vName = trim((string) ($fx->venue ?: ($this->venue ?: 'Tournament Ground')));
            if (!isset($venues[$vName])) {
                $venues[$vName] = [
                    'name' => $vName,
                    'total_matches' => 0,
                    'completed_matches' => 0,
                    'upcoming_matches' => 0,
                ];
            }
            $venues[$vName]['total_matches']++;
            if ($fx->status === 'completed') {
                $venues[$vName]['completed_matches']++;
            } elseif ($fx->status === 'scheduled') {
                $venues[$vName]['upcoming_matches']++;
            }
        }
        return array_values($venues);
    }
}
