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
}
