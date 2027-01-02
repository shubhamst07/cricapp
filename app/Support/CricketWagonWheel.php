<?php

namespace App\Support;

class CricketWagonWheel
{
    /**
     * Canonical 10 cricket ground wagon-wheel zones (RHB clockwise from behind wicketkeeper at 0 deg).
     */
    public static function zones(): array
    {
        return [
            'scoop' => [
                'key' => 'scoop',
                'label' => 'Scoop / Behind',
                'short' => 'Scoop',
                'start' => -18,
                'end' => 18,
                'angle' => 0,
                'lx' => 160,
                'ly' => 42,
                'side' => 'straight',
                'phrase' => 'over the wicketkeeper',
            ],
            'fine_leg' => [
                'key' => 'fine_leg',
                'label' => 'Fine Leg',
                'short' => 'Fine Leg',
                'start' => 18,
                'end' => 54,
                'angle' => 36,
                'lx' => 228,
                'ly' => 64,
                'side' => 'leg',
                'phrase' => 'down to fine leg',
            ],
            'deep_square' => [
                'key' => 'deep_square',
                'label' => 'Square Leg',
                'short' => 'Sq. Leg',
                'start' => 54,
                'end' => 90,
                'angle' => 72,
                'lx' => 270,
                'ly' => 122,
                'side' => 'leg',
                'phrase' => 'towards deep square leg',
            ],
            'midwicket' => [
                'key' => 'midwicket',
                'label' => 'Mid-Wicket',
                'short' => 'Mid-Wkt',
                'start' => 90,
                'end' => 126,
                'angle' => 108,
                'lx' => 270,
                'ly' => 196,
                'side' => 'leg',
                'phrase' => 'through deep mid-wicket',
            ],
            'long_on' => [
                'key' => 'long_on',
                'label' => 'Long-On',
                'short' => 'Long-On',
                'start' => 126,
                'end' => 162,
                'angle' => 144,
                'lx' => 226,
                'ly' => 256,
                'side' => 'leg',
                'phrase' => 'towards long-on',
            ],
            'straight' => [
                'key' => 'straight',
                'label' => 'Straight',
                'short' => 'Straight',
                'start' => 162,
                'end' => 198,
                'angle' => 180,
                'lx' => 160,
                'ly' => 280,
                'side' => 'straight',
                'phrase' => 'straight down the ground',
            ],
            'long_off' => [
                'key' => 'long_off',
                'label' => 'Long-Off',
                'short' => 'Long-Off',
                'start' => 198,
                'end' => 234,
                'angle' => 216,
                'lx' => 94,
                'ly' => 256,
                'side' => 'off',
                'phrase' => 'down towards long-off',
            ],
            'cover' => [
                'key' => 'cover',
                'label' => 'Covers',
                'short' => 'Covers',
                'start' => 234,
                'end' => 270,
                'angle' => 252,
                'lx' => 50,
                'ly' => 196,
                'side' => 'off',
                'phrase' => 'through extra cover',
            ],
            'point' => [
                'key' => 'point',
                'label' => 'Point',
                'short' => 'Point',
                'start' => 270,
                'end' => 306,
                'angle' => 288,
                'lx' => 50,
                'ly' => 122,
                'side' => 'off',
                'phrase' => 'past backward point',
            ],
            'third_man' => [
                'key' => 'third_man',
                'label' => 'Third Man',
                'short' => '3rd Man',
                'start' => 306,
                'end' => 342,
                'angle' => 324,
                'lx' => 92,
                'ly' => 64,
                'side' => 'off',
                'phrase' => 'down towards third man',
            ],
        ];
    }

    /**
     * Normalize legacy or alias shot keys to one of the 10 canonical wagon-wheel zone keys.
     */
    public static function normalizeZone(?string $shot): ?string
    {
        $raw = strtolower(trim((string) $shot));
        if ($raw === '') {
            return null;
        }

        $zones = self::zones();
        if (isset($zones[$raw])) {
            return $raw;
        }

        // Match canonical label or short name directly (e.g. "Scoop / Behind", "Mid-Wicket")
        foreach ($zones as $key => $meta) {
            if (strtolower($meta['label']) === $raw || strtolower($meta['short']) === $raw) {
                return $key;
            }
        }

        $snake = preg_replace('/[\s\-\/]+/', '_', $raw);
        $snake = trim((string) $snake, '_');
        if (isset($zones[$snake])) {
            return $snake;
        }

        $aliases = [
            'cut' => 'point',
            'square_cut' => 'point',
            'backward_point' => 'point',
            'pull' => 'midwicket',
            'pull_shot' => 'midwicket',
            'flick' => 'midwicket',
            'mid_wicket' => 'midwicket',
            'mid_wkt' => 'midwicket',
            'hook' => 'deep_square',
            'square_leg' => 'deep_square',
            'sq_leg' => 'deep_square',
            'sweep' => 'fine_leg',
            'glance' => 'fine_leg',
            'edge' => 'third_man',
            'edge_cut' => 'third_man',
            'upper_cut' => 'third_man',
            'slip' => 'third_man',
            'drive' => 'straight',
            'straight_drive' => 'straight',
            'cover_drive' => 'cover',
            'extra_cover' => 'cover',
            'covers' => 'cover',
            'mid_off' => 'long_off',
            'mid_on' => 'long_on',
            'ramp' => 'scoop',
            'keeper' => 'scoop',
            'scoop_behind' => 'scoop',
        ];

        return $aliases[$snake] ?? ($aliases[$raw] ?? null);
    }

    public static function zoneMeta(?string $shot, string $battingHand = 'RHB'): ?array
    {
        $key = self::normalizeZone($shot);
        if ($key === null) {
            return null;
        }
        $zone = self::zones()[$key];
        $hand = strtoupper(trim($battingHand)) === 'LHB' ? 'LHB' : 'RHB';
        $angle = (int) $zone['angle'];
        // For Left-Handed Batter, plot the visual ground angle mirrored symmetrically
        $visualAngle = ($hand === 'LHB' && $angle !== 0 && $angle !== 180) ? (360 - $angle) : $angle;
        $zone['visual_angle'] = $visualAngle;
        $zone['batting_hand'] = $hand;

        return $zone;
    }

    public static function defaultDistanceForRuns(int $runs, string $action = 'run'): float
    {
        if ($action === 'wicket') {
            return 0.68;
        }
        return match (true) {
            $runs >= 6 => 0.96,
            $runs === 4 => 0.91,
            $runs === 3 => 0.76,
            $runs === 2 => 0.64,
            $runs === 1 => 0.48,
            default => 0.34,
        };
    }

    public static function sanitizeAngle(mixed $angle, ?string $zoneKey, string $battingHand = 'RHB'): ?float
    {
        if (is_numeric($angle)) {
            $val = fmod((float) $angle, 360.0);
            if ($val < 0) {
                $val += 360.0;
            }
            return round($val, 1);
        }
        $meta = self::zoneMeta($zoneKey, $battingHand);
        return $meta ? (float) $meta['visual_angle'] : null;
    }

    public static function sanitizeDistance(mixed $distance, int $runs, string $action = 'run'): float
    {
        if (is_numeric($distance)) {
            $d = (float) $distance;
            if ($d >= 0.15 && $d <= 1.0) {
                return round($d, 2);
            }
        }
        return self::defaultDistanceForRuns($runs, $action);
    }

    /**
     * Normalize & sort commentary balls newest-first (Inning DESC -> Over.Ball DESC).
     */
    public static function normalizeCommentary(array $commentary, ?int $activeInning = null): array
    {
        if (empty($commentary)) {
            return [];
        }

        // First infer missing legacy `inning` values by scanning prepended order (newest -> oldest)
        $inferredInning = $activeInning;
        $prevBallWeight = null;
        $withInning = [];

        foreach (array_values($commentary) as $idx => $entry) {
            if (!is_array($entry)) {
                continue;
            }
            $ballStr = trim((string) ($entry['ball'] ?? '0.0'));
            $ballWeight = self::ballWeight($ballStr);

            if (isset($entry['inning']) && is_numeric($entry['inning'])) {
                $inn = max(1, (int) $entry['inning']);
                $inferredInning = $inn;
            } else {
                // When iterating newest-to-oldest during 2nd innings, a sharp upward jump in over/ball
                // (e.g. 0.1 -> 5.6) marks the transition back to 1st innings.
                if ($inferredInning === 2 && $prevBallWeight !== null && $ballWeight > ($prevBallWeight + 6)) {
                    $inferredInning = 1;
                }
                $inn = $inferredInning ?: 1;
            }

            $entry['inning'] = $inn;
            $entry['_orig_idx'] = $idx;
            $entry['_ball_weight'] = $ballWeight;
            $prevBallWeight = $ballWeight;
            $withInning[] = $entry;
        }

        usort($withInning, function (array $a, array $b) {
            $innCmp = ((int) $b['inning']) <=> ((int) $a['inning']);
            if ($innCmp !== 0) {
                return $innCmp;
            }
            $ballCmp = ((int) $b['_ball_weight']) <=> ((int) $a['_ball_weight']);
            if ($ballCmp !== 0) {
                return $ballCmp;
            }
            return ((int) $a['_orig_idx']) <=> ((int) $b['_orig_idx']);
        });

        return array_values(array_map(function (array $item) {
            unset($item['_orig_idx'], $item['_ball_weight']);
            return $item;
        }, $withInning));
    }

    /**
     * Backfill Wagon-Wheel items from commentary items containing a recorded shot/zone.
     */
    public static function backfillWagonWheel(array $wagonWheel, array $commentary, ?int $activeInning = 1): array
    {
        $byId = [];
        $list = [];

        foreach ($wagonWheel as $w) {
            if (!is_array($w)) {
                continue;
            }
            $zone = self::normalizeZone($w['shot_zone'] ?? ($w['shot'] ?? null));
            if ($zone === null) {
                continue;
            }
            $w['shot_zone'] = $zone;
            $w['inning'] = max(1, (int) ($w['inning'] ?? $activeInning ?? 1));
            $hand = strtoupper(trim((string) ($w['batting_hand'] ?? 'RHB'))) === 'LHB' ? 'LHB' : 'RHB';
            $w['shot_angle'] = self::sanitizeAngle($w['shot_angle'] ?? null, $zone, $hand);
            $w['shot_distance'] = self::sanitizeDistance($w['shot_distance'] ?? null, (int) ($w['runs'] ?? 0));
            $key = (string) ($w['id'] ?? (($w['inning']) . '_' . ($w['ball'] ?? '') . '_' . count($list)));
            if (!isset($byId[$key])) {
                $byId[$key] = true;
                $list[] = $w;
            }
        }

        foreach (self::normalizeCommentary($commentary, $activeInning) as $c) {
            $rawShot = $c['shot_zone'] ?? ($c['shot'] ?? null);
            $zone = self::normalizeZone(is_string($rawShot) ? $rawShot : null);
            if ($zone === null) {
                continue;
            }
            $inn = max(1, (int) ($c['inning'] ?? $activeInning ?? 1));
            $key = (string) ($c['id'] ?? ($inn . '_' . ($c['ball'] ?? '') . '_' . ($c['striker'] ?? '')));
            if (isset($byId[$key])) {
                continue;
            }
            $byId[$key] = true;

            $badge = (string) ($c['badge'] ?? '0');
            $badgeType = (string) ($c['badge_type'] ?? 'run');
            $runs = (int) ($c['bat_runs'] ?? $c['runs'] ?? (is_numeric($badge) ? (int) $badge : 0));
            $hand = strtoupper(trim((string) ($c['batting_hand'] ?? 'RHB'))) === 'LHB' ? 'LHB' : 'RHB';
            $meta = self::zoneMeta($zone, $hand);

            $list[] = [
                'id' => $key,
                'ball' => (string) ($c['ball'] ?? ''),
                'inning' => $inn,
                'striker_id' => $c['striker_id'] ?? null,
                'striker' => (string) ($c['striker'] ?? self::extractBatterNameFromHeading((string) ($c['heading'] ?? ''))),
                'bowler_id' => $c['bowler_id'] ?? null,
                'bowler' => (string) ($c['bowler'] ?? ''),
                'runs' => $runs,
                'badge' => $badge,
                'badge_type' => $badgeType,
                'shot_zone' => $zone,
                'shot' => (string) ($c['shot'] ?? ($meta['label'] ?? $zone)),
                'shot_angle' => self::sanitizeAngle($c['shot_angle'] ?? null, $zone, $hand),
                'shot_distance' => self::sanitizeDistance($c['shot_distance'] ?? null, $runs, $badgeType === 'wicket' ? 'wicket' : 'run'),
                'batting_hand' => $hand,
            ];
        }

        return array_values($list);
    }

    protected static function ballWeight(string $ball): int
    {
        if (preg_match('/^(\d+)(?:\.(\d+))?/', trim($ball), $m)) {
            $ov = (int) $m[1];
            $b = (int) ($m[2] ?? 0);
            return ($ov * 10) + $b;
        }
        return 0;
    }

    protected static function extractBatterNameFromHeading(string $heading): string
    {
        if (preg_match('/\bto\s+([^,]+)(?:,|$)/i', $heading, $m)) {
            return trim($m[1]);
        }
        return 'Batter';
    }
}
