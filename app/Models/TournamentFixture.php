<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TournamentFixture extends Model
{
    use HasFactory;

    protected $fillable = [
        'tournament_id',
        'cricket_match_id',
        'match_number',
        'round_name',
        'pool_name',
        'team1_name',
        'team2_name',
        'scheduled_date',
        'scheduled_time',
        'venue',
        'status',
        'winner_name',
        'result_summary',
        'man_of_the_match',
        'team1_runs',
        'team1_wickets',
        'team1_overs',
        'team2_runs',
        'team2_wickets',
        'team2_overs',
    ];

    protected function casts(): array
    {
        return [
            'scheduled_date' => 'date',
            'match_number' => 'integer',
            'team1_runs' => 'integer',
            'team1_wickets' => 'integer',
            'team2_runs' => 'integer',
            'team2_wickets' => 'integer',
        ];
    }

    public function tournament(): BelongsTo
    {
        return $this->belongsTo(Tournament::class);
    }

    public function cricketMatch(): BelongsTo
    {
        return $this->belongsTo(CricketMatch::class, 'cricket_match_id');
    }
}
