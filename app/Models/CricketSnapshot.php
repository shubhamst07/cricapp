<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CricketSnapshot extends Model
{
    protected $fillable = [
        'snapshot_key',
        'kind',
        'match_id',
        'provider',
        'payload',
        'has_player_data',
        'source_signature',
        'fetched_at',
    ];

    protected $casts = [
        'payload' => 'array',
        'has_player_data' => 'boolean',
        'fetched_at' => 'datetime',
    ];

    public function isFresh(int $ttlSeconds): bool
    {
        if ($ttlSeconds <= 0 || !$this->fetched_at) {
            return false;
        }

        return $this->fetched_at->greaterThan(now()->subSeconds($ttlSeconds));
    }

    public static function getSnapshot(string $key): ?self
    {
        try {
            return static::where('snapshot_key', $key)->first();
        } catch (\Throwable $e) {
            return null;
        }
    }

    public static function saveSnapshot(
        string $key,
        string $kind,
        ?string $matchId,
        array $payload,
        ?string $provider = null,
        bool $hasPlayerData = false,
        ?string $signature = null
    ): ?self {
        try {
            $existing = static::where('snapshot_key', $key)->first();

            // Never overwrite a valid player-level scorecard with an empty/summary payload
            if ($kind === 'scorecard' && $existing && $existing->has_player_data && !$hasPlayerData) {
                return $existing;
            }

            // Never overwrite a populated match list or detail snapshot with an empty array
            if (in_array($kind, ['matches', 'match_detail'], true) && empty($payload) && $existing && !empty($existing->payload)) {
                return $existing;
            }

            return static::updateOrCreate(
                ['snapshot_key' => $key],
                [
                    'kind' => $kind,
                    'match_id' => $matchId,
                    'provider' => $provider,
                    'payload' => $payload,
                    'has_player_data' => $hasPlayerData,
                    'source_signature' => $signature ?? ($existing?->source_signature),
                    'fetched_at' => now(),
                ]
            );
        } catch (\Throwable $e) {
            return null;
        }
    }
}
