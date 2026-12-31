<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class CommunityCreatorService
{
    /**
     * Curated directory of official CricApp community fan clubs, meme hubs, reels & tactics desks.
     */
    public static function curatedProfiles(): array
    {
        return [
            [
                'name' => 'Cricket Memes Hub 😂',
                'username' => 'cricket-memes-hub',
                'favorite_team' => 'India',
                'bio' => 'Daily cricket memes, chai-samosa match reactions & viral stadium banter from every series.',
            ],
            [
                'name' => 'Red Ball Memes Hub 😂',
                'username' => 'red-ball-memes-hub',
                'favorite_team' => 'Test Cricket',
                'bio' => 'Dedicated to Test cricket humor, marathon sessions, highway pitch jokes & new-ball drama.',
            ],
            [
                'name' => 'T20 Trolls & Memes 😂',
                'username' => 't20-trolls-memes',
                'favorite_team' => 'IPL T20',
                'bio' => 'Death-over heartbreak, super-over chaos & nonstop T20 banter.',
            ],
            [
                'name' => 'Viral Cricket Reels 🎬',
                'username' => 'viral-cricket-reels',
                'favorite_team' => 'CricApp',
                'bio' => 'Top catches, big sixes, crowd reactions & match highlight reels across international cricket.',
            ],
            [
                'name' => 'Pitch & Tactics Desk 📊',
                'username' => 'pitch-tactics-desk',
                'favorite_team' => 'Analytics',
                'bio' => 'Session-by-session tactical analysis, bowling plans, field placements & pitch reports.',
            ],
            [
                'name' => 'Powerplay Analytics 📊',
                'username' => 'powerplay-analytics',
                'favorite_team' => 'T20 Stats',
                'bio' => 'Strike-rate breakdowns, matchup numbers & boundary percentages in white-ball cricket.',
            ],
            [
                'name' => 'Bharat Army Official 🇮🇳',
                'username' => 'bharat-army-official',
                'favorite_team' => 'India',
                'bio' => 'Bleed Blue! Following Team India home and away across Tests, ODIs & T20Is.',
            ],
            [
                'name' => 'Aussie Cricket Corner 🦘',
                'username' => 'aussie-cricket-corner',
                'favorite_team' => 'Australia',
                'bio' => 'Baggy Green updates, Australian Test cricket debates & Big Bash highlights.',
            ],
            [
                'name' => '@cricketaustralia Moments 🎬',
                'username' => 'cricketaustralia-moments',
                'favorite_team' => 'Australia',
                'bio' => 'Classic cover drives, lethal pace spells & viral Australian match moments.',
            ],
            [
                'name' => '@indiancricketteam Moments 🎬',
                'username' => 'indiancricketteam-moments',
                'favorite_team' => 'India',
                'bio' => 'Iconic Team India boundaries, bowling spells & dressing room moments.',
            ],
            [
                'name' => 'Proteas South Fanclub 🇿🇦',
                'username' => 'proteas-south-fanclub',
                'favorite_team' => 'South Africa',
                'bio' => 'Proteas Fire! Cheer squads, match takes & SA20/Test cricket chatter.',
            ],
            [
                'name' => 'Kiwi Cricket Brigade 🥝',
                'username' => 'kiwi-cricket-brigade',
                'favorite_team' => 'New Zealand',
                'bio' => 'BlackCaps supporters hub tracking New Zealand tours, swing bowling & World Test Championship.',
            ],
            [
                'name' => 'Pak Cricket Fans Club 🇵🇰',
                'username' => 'pak-cricket-fans-club',
                'favorite_team' => 'Pakistan',
                'bio' => 'Jazba Junoon — pace bowling love, dramatic chases & Pakistan cricket fan takes.',
            ],
            [
                'name' => 'Sri Lanka Papare Band 🇱🇰',
                'username' => 'sri-lanka-papare-band',
                'favorite_team' => 'Sri Lanka',
                'bio' => 'Lions Pride! Bringing Papare stadium energy to every Sri Lanka fixture.',
            ],
            [
                'name' => 'Mumbai Royals Fan Club',
                'username' => 'mumbai-royals-fan-club',
                'favorite_team' => 'Mumbai',
                'bio' => 'Dedicated Mumbai cricket supporters sharing scores, memes & domestic star watch.',
            ],
            [
                'name' => 'Rajasthani Yodhas Fan Club',
                'username' => 'rajasthani-yodhas-fan-club',
                'favorite_team' => 'Rajasthan',
                'bio' => 'Halla Bol! Rajasthan cricket fans tracking every big hit and match turn.',
            ],
            [
                'name' => 'Boland Fans United',
                'username' => 'boland-fans-united',
                'favorite_team' => 'Boland',
                'bio' => 'Grassroots and domestic cricket supporters celebrating Boland match moments.',
            ],
            [
                'name' => 'CKT Fans United',
                'username' => 'ckt-fans-united',
                'favorite_team' => 'Cricket',
                'bio' => 'Uniting cricket fans across international, league & local ground matches.',
            ],
            [
                'name' => 'India Women Fan Club',
                'username' => 'india-women-fan-club',
                'favorite_team' => 'India Women',
                'bio' => 'Supporting Women in Blue across ICC tournaments, WPL & bilateral series.',
            ],
            [
                'name' => 'Cricbuzz Editorial',
                'username' => 'cricapp-editorial',
                'favorite_team' => 'Cricket News',
                'bio' => 'Breaking cricket headlines, squad updates & match dispatches curated on CricApp.in.',
            ],
        ];
    }

    /**
     * Ensure all curated community creators exist in the users table.
     */
    public static function ensureCuratedCreatorsExist(): void
    {
        foreach (self::curatedProfiles() as $profile) {
            self::findOrCreateByProfileData($profile);
        }
    }

    /**
     * Normalize a raw display name / URL slug into a clean URL-safe username.
     */
    public static function toUsernameSlug(string $rawName): string
    {
        $clean = html_entity_decode(trim(urldecode($rawName)), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $clean = ltrim($clean, '@');
        $clean = str_replace(['&', '+'], ' ', $clean);
        // Strip emojis / pictographs while keeping ASCII & Unicode letters/numbers
        $ascii = preg_replace('/[^\p{L}\p{N}\s\-_]+/u', ' ', $clean) ?? $clean;
        $slug = Str::slug(trim($ascii));

        return $slug !== '' ? substr($slug, 0, 60) : 'cricket-fan-' . substr(md5($rawName), 0, 8);
    }

    /**
     * Find an existing User or create a real community creator User account for a given display name.
     */
    public static function resolveOrCreateForName(string $rawName, ?string $favoriteTeam = null): User
    {
        $displayName = trim(html_entity_decode($rawName, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        if ($displayName === '') {
            $displayName = 'CKT Fans United';
        }

        // Check curated match first (by exact name or slug)
        $targetSlug = self::toUsernameSlug($displayName);
        foreach (self::curatedProfiles() as $profile) {
            if (strcasecmp($profile['name'], $displayName) === 0 || $profile['username'] === $targetSlug) {
                return self::findOrCreateByProfileData($profile);
            }
        }

        return self::findOrCreateByProfileData([
            'name' => $displayName,
            'username' => $targetSlug,
            'favorite_team' => $favoriteTeam ?: 'Cricket',
            'bio' => "Official cricket community creator page for {$displayName} on CricApp.in.",
        ]);
    }

    protected static function findOrCreateByProfileData(array $profile): User
    {
        $name = trim((string) ($profile['name'] ?? 'Cricket Fan Hub'));
        $slug = trim((string) ($profile['username'] ?? self::toUsernameSlug($name)));
        $email = "{$slug}@community.cricapp.in";

        $existing = User::where('username', $slug)
            ->orWhereRaw('LOWER(name) = ?', [strtolower($name)])
            ->orWhere('email', $email)
            ->first();

        if ($existing) {
            $dirty = false;
            if (empty($existing->username)) {
                $existing->username = $slug;
                $dirty = true;
            }
            if (empty($existing->bio) && !empty($profile['bio'])) {
                $existing->bio = $profile['bio'];
                $dirty = true;
            }
            if (empty($existing->favorite_team) && !empty($profile['favorite_team'])) {
                $existing->favorite_team = $profile['favorite_team'];
                $dirty = true;
            }
            if ($dirty) {
                $existing->save();
            }

            return $existing;
        }

        return User::create([
            'name' => $name,
            'username' => $slug,
            'email' => $email,
            'password' => Hash::make(Str::random(40)),
            'bio' => $profile['bio'] ?? "Cricket creator & fan community on CricApp.in.",
            'favorite_team' => $profile['favorite_team'] ?? 'Cricket',
        ]);
    }
}
