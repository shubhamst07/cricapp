<?php

namespace App\Http\Controllers;

use App\Models\CricketMatch;
use App\Models\Score;
use App\Models\Tournament;
use App\Models\TournamentFixture;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\View\View;

class TournamentController extends Controller
{
    /**
     * List all tournaments (organizer's tournaments + public tournaments).
     */
    public function index(): View
    {
        $this->ensureTablesExist();

        $user = Auth::user();
        $tournaments = Tournament::withCount('fixtures')
            ->latest()
            ->paginate(12);

        return view('tournaments.index', compact('tournaments', 'user'));
    }

    /**
     * Show the interactive Tournament & Fixture Builder form.
     */
    public function create(): View
    {
        $this->ensureTablesExist();

        return view('tournaments.create');
    }

    /**
     * Store a new tournament and auto-generate timed fixtures & pools.
     */
    public function store(Request $request): RedirectResponse
    {
        $this->ensureTablesExist();

        $validated = $request->validate([
            'name' => 'required|string|max:140',
            'format' => 'required|string|in:ipl_style,groups_knockout,round_robin,knockout',
            'overs' => 'required|integer|min:1|max:50',
            'ball_type' => 'required|string|max:50',
            'venue' => 'nullable|string|max:150',
            'start_date' => 'required|date',
            'daily_start_time' => 'required|string|max:10',
            'matches_per_day' => 'required|integer|min:1|max:20',
            'match_duration_mins' => 'nullable|integer|min:15|max:600',
            'break_mins' => 'nullable|integer|min:0|max:180',
            'teams_text' => 'required|string|max:4000',
            'rules_notes' => 'nullable|string|max:2000',
            'awards_title' => 'nullable|array',
            'awards_title.*' => 'nullable|string|max:100',
            'awards_prize' => 'nullable|array',
            'awards_prize.*' => 'nullable|string|max:120',
            'sponsors_name' => 'nullable|array',
            'sponsors_name.*' => 'nullable|string|max:120',
            'sponsors_tier' => 'nullable|array',
            'sponsors_tier.*' => 'nullable|string|max:80',
            'sponsors_logo' => 'nullable|array',
            'sponsors_logo.*' => 'nullable|string|max:500',
            'sponsors_link' => 'nullable|array',
            'sponsors_link.*' => 'nullable|string|max:500',
        ]);

        // Parse unique team names (supports newline or comma separated)
        $rawTeams = preg_split('/[\r\n,]+/', $validated['teams_text']);
        $teamNames = collect($rawTeams)
            ->map(fn ($t) => trim((string) $t))
            ->filter()
            ->unique(fn ($t) => strtolower($t))
            ->values();

        if ($teamNames->count() < 2) {
            return back()->withInput()->withErrors([
                'teams_text' => 'Please enter at least 2 distinct teams to generate tournament fixtures.',
            ]);
        }

        if ($teamNames->count() > 24) {
            $teamNames = $teamNames->take(24);
        }

        $overs = (int) $validated['overs'];
        // Smart default match duration from overs (~8 mins per over for 2 innings + 10 mins break, min 45 mins)
        $matchDuration = !empty($validated['match_duration_mins'])
            ? (int) $validated['match_duration_mins']
            : max(45, ($overs * 8) + 10);
        $breakMins = isset($validated['break_mins']) ? (int) $validated['break_mins'] : 15;

        // Assign pools for groups_knockout (or single pool label for others)
        $teamsMeta = [];
        foreach ($teamNames as $idx => $tName) {
            $pool = ($validated['format'] === 'groups_knockout')
                ? ($idx % 2 === 0 ? 'Group A' : 'Group B')
                : 'League';
            $short = strtoupper(substr(preg_replace('/[^A-Za-z0-9]/', '', $tName), 0, 3) ?: 'TM');
            $teamsMeta[] = [
                'name' => $tName,
                'short' => $short,
                'pool' => $pool,
            ];
        }

        // Parse custom tournament awards & prizes
        $awards = [];
        $titles = $validated['awards_title'] ?? [];
        $prizes = $validated['awards_prize'] ?? [];
        foreach ($titles as $i => $aTitle) {
            $cleanTitle = trim((string) $aTitle);
            if ($cleanTitle === '') {
                continue;
            }
            $awards[] = [
                'title' => $cleanTitle,
                'prize' => trim((string) ($prizes[$i] ?? '')) ?: 'Trophy & Certificate',
                'winner' => '',
            ];
        }
        if (empty($awards)) {
            $awards = [
                ['title' => 'Man of the Match (Every Match)', 'prize' => 'Trophy + Medal', 'winner' => 'Per Match'],
                ['title' => 'Winner Trophy', 'prize' => 'Championship Cup', 'winner' => ''],
                ['title' => 'Man of the Series', 'prize' => 'MVP Trophy', 'winner' => ''],
                ['title' => 'Best Batsman', 'prize' => 'Orange Cap', 'winner' => ''],
                ['title' => 'Best Bowler', 'prize' => 'Purple Cap', 'winner' => ''],
                ['title' => 'Best Fielder', 'prize' => 'Golden Gloves', 'winner' => ''],
            ];
        }

        $sponsors = $this->parseSponsorsFromRequest($request);

        $baseSlug = Str::slug($validated['name']) ?: 'cricket-tournament';
        $slug = $baseSlug . '-' . Str::lower(Str::random(5));

        $tournament = Tournament::create([
            'user_id' => Auth::id(),
            'name' => trim($validated['name']),
            'slug' => $slug,
            'format' => $validated['format'],
            'overs' => $overs,
            'ball_type' => $validated['ball_type'],
            'venue' => !empty($validated['venue']) ? trim($validated['venue']) : null,
            'start_date' => $validated['start_date'],
            'daily_start_time' => $validated['daily_start_time'],
            'matches_per_day' => (int) $validated['matches_per_day'],
            'match_duration_mins' => $matchDuration,
            'break_mins' => $breakMins,
            'teams' => $teamsMeta,
            'awards' => $awards,
            'sponsors' => $sponsors,
            'status' => 'upcoming',
            'rules_notes' => $validated['rules_notes'] ?? null,
        ]);

        $this->generateFixtures($tournament, $teamsMeta);

        return redirect()->route('tournaments.show', $tournament)
            ->with('status', '🏆 Tournament created with full timed fixture schedule!');
    }

    /**
     * Public shareable Tournament Hub (Schedule, Points Table, Teams, Awards).
     */
    public function show(Request $request, Tournament $tournament): View
    {
        $this->ensureTablesExist();

        $tournament->load(['fixtures.cricketMatch', 'user']);
        $standings = $tournament->computeStandings();
        $playerStats = $tournament->computePlayerStats();
        $squads = $tournament->computeSquads();
        $venues = $tournament->computeVenues();
        $allowedTabs = ['home', 'fixtures', 'table', 'stats', 'squads', 'venues', 'awards'];
        $requestedTab = (string) $request->query('tab', 'fixtures');
        $initialTab = in_array($requestedTab, $allowedTabs, true) ? $requestedTab : 'fixtures';

        $isOrganizer = Auth::check() && (
            (int) Auth::id() === (int) $tournament->user_id ||
            (bool) (Auth::user()->is_admin ?? false)
        );

        return view('tournaments.show', compact(
            'tournament',
            'standings',
            'playerStats',
            'squads',
            'venues',
            'initialTab',
            'isOrganizer'
        ));
    }

    /**
     * Clean printable / Save-as-PDF official Tournament Fixture Sheet.
     */
    public function fixturePdf(Tournament $tournament): View
    {
        $this->ensureTablesExist();

        $tournament->load('fixtures');
        $standings = $tournament->computeStandings();

        return view('tournaments.pdf', compact('tournament', 'standings'));
    }

    /**
     * Launch or link a real live CricketMatch scorer from a tournament fixture.
     */
    public function startFixtureMatch(Tournament $tournament, TournamentFixture $fixture): RedirectResponse
    {
        $this->authorizeOrganizer($tournament);
        if ($fixture->tournament_id !== $tournament->id) {
            abort(404);
        }

        if ($fixture->cricket_match_id && $fixture->cricketMatch) {
            return redirect()->route('matches.show', $fixture->cricketMatch);
        }

        $match = CricketMatch::create([
            'user_id' => Auth::id(),
            'tournament_id' => $tournament->id,
            'team1_name' => $fixture->team1_name,
            'team2_name' => $fixture->team2_name,
            'match_date' => $fixture->scheduled_date ? $fixture->scheduled_date->toDateString() : now()->toDateString(),
            'venue' => $fixture->venue ?: ($tournament->venue ?: 'Tournament Ground'),
            'tournament_name' => $tournament->name . ' (' . $fixture->round_name . ')',
            'match_type' => $tournament->overs . ' Overs',
            'total_overs' => $tournament->overs,
            'ball_type' => $tournament->ball_type,
            'status' => 'live',
        ]);

        Score::create([
            'match_id' => $match->id,
            'inning_number' => 1,
            'batting_team' => $fixture->team1_name,
            'runs' => 0,
            'wickets' => 0,
            'overs' => '0.0',
            'status' => 'live',
        ]);

        $fixture->update([
            'cricket_match_id' => $match->id,
            'status' => 'live',
        ]);

        if ($tournament->status === 'upcoming') {
            $tournament->update(['status' => 'live']);
        }

        return redirect()->route('matches.show', $match)
            ->with('status', "🏏 Match #{$fixture->match_number} launched in Live Scorer!");
    }

    /**
     * Update a fixture's result, scoreline, and Man of the Match.
     */
    public function updateFixtureResult(Request $request, Tournament $tournament, TournamentFixture $fixture): RedirectResponse
    {
        $this->authorizeOrganizer($tournament);
        if ($fixture->tournament_id !== $tournament->id) {
            abort(404);
        }

        $validated = $request->validate([
            'status' => 'required|in:scheduled,live,completed',
            'winner_name' => 'nullable|string|max:120',
            'result_summary' => 'nullable|string|max:200',
            'man_of_the_match' => 'nullable|string|max:120',
            'team1_runs' => 'nullable|integer|min:0|max:999',
            'team1_wickets' => 'nullable|integer|min:0|max:10',
            'team1_overs' => 'nullable|string|max:15',
            'team2_runs' => 'nullable|integer|min:0|max:999',
            'team2_wickets' => 'nullable|integer|min:0|max:10',
            'team2_overs' => 'nullable|string|max:15',
        ]);

        $fixture->update($validated);

        return redirect()->route('tournaments.show', $tournament)
            ->with('status', "✅ Match #{$fixture->match_number} result & Man of the Match updated!");
    }

    /**
     * Update custom tournament awards & prize winners.
     */
    public function updateAwards(Request $request, Tournament $tournament): RedirectResponse
    {
        $this->authorizeOrganizer($tournament);

        $validated = $request->validate([
            'awards_title' => 'required|array',
            'awards_title.*' => 'nullable|string|max:100',
            'awards_prize' => 'nullable|array',
            'awards_prize.*' => 'nullable|string|max:120',
            'awards_winner' => 'nullable|array',
            'awards_winner.*' => 'nullable|string|max:120',
        ]);

        $awards = [];
        foreach ($validated['awards_title'] as $i => $title) {
            $cleanTitle = trim((string) $title);
            if ($cleanTitle === '') {
                continue;
            }
            $awards[] = [
                'title' => $cleanTitle,
                'prize' => trim((string) ($validated['awards_prize'][$i] ?? '')) ?: 'Trophy',
                'winner' => trim((string) ($validated['awards_winner'][$i] ?? '')),
            ];
        }

        $tournament->update(['awards' => $awards]);

        return redirect()->route('tournaments.show', $tournament)
            ->with('status', '🏆 Tournament prizes & winners updated!');
    }

    /**
     * Update tournament sponsors list.
     */
    public function updateSponsors(Request $request, Tournament $tournament): RedirectResponse
    {
        $this->authorizeOrganizer($tournament);

        $request->validate([
            'sponsors_name' => 'nullable|array',
            'sponsors_name.*' => 'nullable|string|max:120',
            'sponsors_tier' => 'nullable|array',
            'sponsors_tier.*' => 'nullable|string|max:80',
            'sponsors_logo' => 'nullable|array',
            'sponsors_logo.*' => 'nullable|string|max:500',
            'sponsors_link' => 'nullable|array',
            'sponsors_link.*' => 'nullable|string|max:500',
        ]);

        $tournament->update(['sponsors' => $this->parseSponsorsFromRequest($request)]);

        return redirect()->route('tournaments.show', $tournament)
            ->with('status', '🤝 Tournament sponsors updated!');
    }

    protected function parseSponsorsFromRequest(Request $request): array
    {
        $names = $request->input('sponsors_name', []);
        $tiers = $request->input('sponsors_tier', []);
        $logos = $request->input('sponsors_logo', []);
        $links = $request->input('sponsors_link', []);

        $sponsors = [];
        foreach ((array) $names as $i => $rawName) {
            $name = trim((string) $rawName);
            if ($name === '') {
                continue;
            }
            $logo = trim((string) ($logos[$i] ?? ''));
            $link = trim((string) ($links[$i] ?? ''));
            if ($link !== '' && !preg_match('#^https?://#i', $link)) {
                $link = 'https://' . $link;
            }
            $sponsors[] = [
                'name' => $name,
                'tier' => trim((string) ($tiers[$i] ?? '')) ?: 'Title Sponsor',
                'logo_url' => $logo,
                'link_url' => $link,
            ];
        }
        return $sponsors;
    }

    /**
     * Generate balanced fixtures with pools, playoffs, and exact match date/time slots.
     */
    protected function generateFixtures(Tournament $tournament, array $teamsMeta): void
    {
        $rawPairs = [];

        if ($tournament->format === 'groups_knockout') {
            $groupA = array_values(array_map(fn ($t) => $t['name'], array_filter($teamsMeta, fn ($t) => ($t['pool'] ?? '') === 'Group A')));
            $groupB = array_values(array_map(fn ($t) => $t['name'], array_filter($teamsMeta, fn ($t) => ($t['pool'] ?? '') === 'Group B')));

            $pairsA = $this->roundRobinPairs($groupA);
            $pairsB = $this->roundRobinPairs($groupB);

            // Interleave Group A and Group B matches cleanly
            $max = max(count($pairsA), count($pairsB));
            for ($i = 0; $i < $max; $i++) {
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
        } elseif ($tournament->format === 'knockout') {
            $names = array_map(fn ($t) => $t['name'], $teamsMeta);
            $count = count($names);
            $roundName = $count > 8 ? 'Round of 16' : ($count > 4 ? 'Quarter-Final' : ($count > 2 ? 'Semi-Final' : 'Final'));
            for ($i = 0; $i + 1 < $count; $i += 2) {
                $rawPairs[] = ['round' => $roundName, 'pool' => 'Knockout', 't1' => $names[$i], 't2' => $names[$i + 1]];
            }
            if ($count > 4) {
                $rawPairs[] = ['round' => 'Semi-Final 1', 'pool' => 'Knockout', 't1' => 'Winner Match 1', 't2' => 'Winner Match 2'];
                $rawPairs[] = ['round' => 'Semi-Final 2', 'pool' => 'Knockout', 't1' => 'Winner Match 3', 't2' => 'Winner Match 4'];
            }
            if ($count > 2) {
                $rawPairs[] = ['round' => 'Final', 'pool' => 'Final', 't1' => 'Winner SF 1', 't2' => 'Winner SF 2'];
            }
        } else {
            // ipl_style or round_robin
            $names = array_map(fn ($t) => $t['name'], $teamsMeta);
            foreach ($this->roundRobinPairs($names) as $idx => $pair) {
                $rawPairs[] = ['round' => 'League Match', 'pool' => 'League', 't1' => $pair[0], 't2' => $pair[1]];
            }

            if ($tournament->format === 'ipl_style' && count($names) >= 4) {
                $rawPairs[] = ['round' => 'Qualifier 1', 'pool' => 'Playoffs', 't1' => '1st Place', 't2' => '2nd Place'];
                $rawPairs[] = ['round' => 'Eliminator', 'pool' => 'Playoffs', 't1' => '3rd Place', 't2' => '4th Place'];
                $rawPairs[] = ['round' => 'Qualifier 2', 'pool' => 'Playoffs', 't1' => 'Loser Q1', 't2' => 'Winner Eliminator'];
                $rawPairs[] = ['round' => 'Final', 'pool' => 'Final', 't1' => 'Winner Q1', 't2' => 'Winner Q2'];
            } else {
                $rawPairs[] = ['round' => 'Final', 'pool' => 'Final', 't1' => '1st Place', 't2' => '2nd Place'];
            }
        }

        // Schedule exact dates and times based on overs/duration, break_mins, and matches_per_day
        $baseDate = Carbon::parse($tournament->start_date)->startOfDay();
        [$startHour, $startMin] = array_pad(explode(':', (string) $tournament->daily_start_time), 2, 0);
        $slotMinutes = $tournament->match_duration_mins + $tournament->break_mins;
        $perDay = max(1, (int) $tournament->matches_per_day);

        foreach ($rawPairs as $idx => $p) {
            $dayOffset = intdiv($idx, $perDay);
            $slotInDay = $idx % $perDay;

            $matchDateTime = $baseDate->copy()
                ->addDays($dayOffset)
                ->setTime((int) $startHour, (int) $startMin)
                ->addMinutes($slotInDay * $slotMinutes);

            TournamentFixture::create([
                'tournament_id' => $tournament->id,
                'match_number' => $idx + 1,
                'round_name' => $p['round'],
                'pool_name' => $p['pool'],
                'team1_name' => $p['t1'],
                'team2_name' => $p['t2'],
                'scheduled_date' => $matchDateTime->toDateString(),
                'scheduled_time' => $matchDateTime->format('h:i A'),
                'venue' => $tournament->venue ?: 'Main Ground',
                'status' => 'scheduled',
            ]);
        }
    }

    /**
     * Circle-method round-robin generator so teams don't play consecutive rounds back-to-back.
     */
    protected function roundRobinPairs(array $teams): array
    {
        $list = array_values($teams);
        if (count($list) < 2) {
            return [];
        }
        if (count($list) % 2 !== 0) {
            $list[] = null; // BYE
        }

        $n = count($list);
        $rounds = $n - 1;
        $half = $n / 2;
        $pairs = [];

        for ($r = 0; $r < $rounds; $r++) {
            for ($i = 0; $i < $half; $i++) {
                $t1 = $list[$i];
                $t2 = $list[$n - 1 - $i];
                if ($t1 !== null && $t2 !== null) {
                    $pairs[] = ($r % 2 === 0) ? [$t1, $t2] : [$t2, $t1];
                }
            }
            // Rotate all except index 0
            $last = array_pop($list);
            array_splice($list, 1, 0, [$last]);
        }

        return $pairs;
    }

    protected function authorizeOrganizer(Tournament $tournament): void
    {
        $user = Auth::user();
        if (!$user || ((int) $user->id !== (int) $tournament->user_id && !($user->is_admin ?? false))) {
            abort(403, 'Only the tournament organizer can perform this action.');
        }
    }

    protected function ensureTablesExist(): void
    {
        try {
            Cache::remember('tournaments_tables_ready_v2', 86400, function () {
                if (
                    !Schema::hasTable('tournaments') ||
                    !Schema::hasTable('tournament_fixtures') ||
                    !Schema::hasColumn('tournaments', 'sponsors') ||
                    !Schema::hasColumn('matches', 'tournament_id')
                ) {
                    Artisan::call('migrate', ['--force' => true]);
                }
                return true;
            });
        } catch (\Throwable $e) {
            // ignore
        }
    }
}
