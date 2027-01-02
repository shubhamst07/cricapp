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

        $aliases = [
            'cut' => 'point',
            'square_cut' => 'point',
            'backward_point' => 'point',
            'pull' => 'midwicket',
            'flick' => 'midwicket',
            'hook' => 'deep_square',
            'square_leg' => 'deep_square',
            'sweep' => 'fine_leg',
            'glance' => 'fine_leg',
            'edge' => 'third_man',
            'upper_cut' => 'third_man',
            'slip' => 'third_man',
            'drive' => 'straight',
            'straight_drive' => 'straight',
            'cover_drive' => 'cover',
            'extra_cover' => 'cover',
            'mid_off' => 'long_off',
            'mid_on' => 'long_on',
            'ramp' => 'scoop',
            'keeper' => 'scoop',
        ];

        return $aliases[$raw] ?? null;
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
}
