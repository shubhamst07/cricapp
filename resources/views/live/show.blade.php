@php
    $isAdmin = auth()->check() && (
        str_contains(strtolower(auth()->user()->email), 'shubham') ||
        in_array(auth()->user()->email, ['shubhamthakurst0007@gmail.com', 'shubhamthakurst007@gmail.com', 'shubhamthakurst07@gmail.com', env('ADMIN_EMAIL')]) ||
        str_starts_with(auth()->user()->email, 'admin@') ||
        (auth()->user()->is_admin ?? false)
    );

    $scoreSnippet = '';
    $scoreParts = [];
    if (!empty($match['score']) && is_array($match['score'])) {
        foreach ($match['score'] as $s) {
            $t = $s['batting_team'] ?? $s['inning'] ?? '';
            $shortT = !empty($t) ? (strlen($t) > 5 ? preg_replace('/(\b\w)\w*\s*/', '$1', $t) : $t) : '';
            $rawSc = $s['display_score'] ?? (($s['r'] ?? $s['runs'] ?? 0) . '/' . ($s['w'] ?? $s['wickets'] ?? 0));
            $sc = \App\Services\CricketDataService::normalizeScoreString($rawSc);
            if ($sc && $sc !== '0/0') {
                $rawOv = \App\Services\CricketDataService::normalizeCricketOvers($s['overs'] ?? $s['o'] ?? null);
                $ov = !empty($rawOv) ? ' (' . $rawOv . ' ov)' : '';
                $scoreParts[] = trim(($shortT ? "$shortT " : "") . $sc . $ov);
            }
        }
    }

    if (empty($scoreParts) && !empty($scorecard['data']['innings'])) {
        foreach ($scorecard['data']['innings'] as $inn) {
            $t = $inn['short_name'] ?? $inn['team'] ?? '';
            $sc = \App\Services\CricketDataService::normalizeScoreString($inn['score'] ?? '');
            if ($sc && $sc !== '0/0') {
                $rawOv = \App\Services\CricketDataService::normalizeCricketOvers($inn['overs'] ?? null);
                $ov = !empty($rawOv) ? ' (' . $rawOv . ' ov)' : '';
                $scoreParts[] = trim(($t ? "$t " : "") . $sc . $ov);
            }
        }
    }

    // Place current / latest innings score FIRST so it is immediately visible in the browser tab
    if (count($scoreParts) > 1) {
        $currentInning = array_pop($scoreParts);
        array_unshift($scoreParts, $currentInning);
    }

    if (!empty($scoreParts)) {
        $scoreSnippet = implode(' & ', $scoreParts);
    }

    $teamNames = array_values(array_filter(array_map(
        fn ($team) => is_array($team) ? trim((string) ($team['name'] ?? $team['shortName'] ?? '')) : trim((string) $team),
        (array) ($match['teams'] ?? [])
    )));
    if (count($teamNames) < 2 && !empty($match['name'])) {
        $parts = preg_split('/\s+vs?\.?\s+/i', (string) $match['name'], 2);
        if (count($parts) === 2) $teamNames = array_map('trim', $parts);
    }
    $teamNames = array_slice($teamNames, 0, 2);
    if (count($teamNames) < 2) {
        $teamNames = [trim((string) ($match['team1_name'] ?? 'Cricket Team')), trim((string) ($match['team2_name'] ?? 'Opposition'))];
    }
    if (stripos($teamNames[0], 'India') === false && stripos($teamNames[1], 'India') !== false) {
        $teamNames = [$teamNames[1], $teamNames[0]];
    }
    [$team1Name, $team2Name] = $teamNames;
    $teamsName = "{$team1Name} vs {$team2Name}";

    $teamAliases = [];
    foreach ($teamNames as $teamName) {
        $words = preg_split('/\s+/', strtoupper($teamName)) ?: [];
        $initials = '';
        foreach ($words as $word) {
            if ($word !== '' && !in_array($word, ['WOMEN', 'WOMEN\'S', 'MEN', 'MEN\'S'], true)) {
                $initials .= $word[0];
            }
        }
        if ($initials !== '') $teamAliases[$initials] = $teamName;
    }
    $teamAliases = array_reverse($teamAliases, true);
    $resolveTeamName = static function ($raw) use ($teamAliases, $teamNames) {
        $raw = trim((string) $raw);
        foreach ($teamNames as $fullName) {
            if (strcasecmp($raw, $fullName) === 0 || str_starts_with(strtolower($raw), strtolower($fullName))) return $fullName;
        }
        $code = preg_replace('/[^A-Z]/', '', strtoupper($raw));
        foreach ($teamAliases as $alias => $fullName) {
            if ($code !== '' && str_starts_with($code, $alias)) return $fullName;
        }
        return $raw;
    };

    $rawSeriesCandidate = $match['series_name'] ?? $match['tournament_name'] ?? $match['series'] ?? '';
    if (is_array($rawSeriesCandidate)) {
        $rawSeriesCandidate = $rawSeriesCandidate['name'] ?? $rawSeriesCandidate['title'] ?? '';
    }
    $seriesName = trim((string) $rawSeriesCandidate);
    $seriesName = trim(preg_replace('/(?:,?\s*)\b' . preg_quote((string) (now('Asia/Kolkata')->year), '/') . '\b/i', '', $seriesName) ?? $seriesName);
    try {
        $matchYear = \Illuminate\Support\Carbon::parse($match['dateTimeGMT'] ?? $match['date'] ?? now())->timezone('Asia/Kolkata')->year;
    } catch (\Throwable $e) {
        $matchYear = now('Asia/Kolkata')->year;
    }
    $scoreParts = [];
    foreach (($match['score'] ?? []) as $score) {
        $rawTeam = $score['batting_team'] ?? $score['inning'] ?? '';
        $team = $resolveTeamName($rawTeam);
        $rawScore = $score['display_score'] ?? (($score['r'] ?? $score['runs'] ?? 0) . '/' . ($score['w'] ?? $score['wickets'] ?? 0));
        $normalizedScore = \App\Services\CricketDataService::normalizeScoreString((string) $rawScore);
        if (!$normalizedScore || $normalizedScore === '0/0') continue;
        $overs = \App\Services\CricketDataService::normalizeCricketOvers($score['overs'] ?? $score['o'] ?? null);
        $scoreParts[] = trim($team . ' ' . $normalizedScore . ($overs ? " ({$overs} ov)" : ''));
    }
    if (!$scoreParts) {
        foreach (($scorecard['data']['innings'] ?? []) as $inning) {
            $team = $resolveTeamName($inning['team'] ?? $inning['short_name'] ?? $inning['inning'] ?? '');
            $score = \App\Services\CricketDataService::normalizeScoreString((string) ($inning['score'] ?? ''));
            if (!$score || $score === '0/0') continue;
            $overs = \App\Services\CricketDataService::normalizeCricketOvers($inning['overs'] ?? null);
            $scoreParts[] = trim($team . ' ' . $score . ($overs ? " ({$overs} ov)" : ''));
        }
    }
    if (count($scoreParts) > 1) {
        $currentScore = array_pop($scoreParts);
        array_unshift($scoreParts, $currentScore);
    }
    $scoreSnippet = implode(', ', $scoreParts);

    $rawFormat = trim((string) ($match['match_desc'] ?? $match['matchType'] ?? 'Cricket'));
    $format = preg_match('/test/i', $rawFormat) ? 'Test'
        : (preg_match('/odi|one.?day/i', $rawFormat) ? 'ODI'
            : (preg_match('/t20/i', $rawFormat) ? 'T20' : \Illuminate\Support\Str::limit($rawFormat, 10, '')));
    $statusSummary = trim((string) ($match['status_text'] ?? $match['status'] ?? ''));
    $isEndedMatch = !empty($match['matchEnded']) || (bool) preg_match('/\b(won by|match tied|no result|abandoned|drawn|draw)\b/i', $statusSummary);

    // High-CTR SEO title: always include "Scorecard" + match intent (Live Score / Full Scorecard)
    $intentLabel = $isEndedMatch ? 'Scorecard & Result' : 'Live Score & Scorecard';
    $pageTitle = "{$team1Name} vs {$team2Name} {$intentLabel} ({$format} {$matchYear})";
    if (mb_strlen($pageTitle) > 64) {
        $pageTitle = str_replace([' Women', ' Men'], [' W', ' M'], $pageTitle);
    }
    if (mb_strlen($pageTitle) > 64) {
        $pageTitle = "{$team1Name} vs {$team2Name} Scorecard – {$format} {$matchYear}";
    }
    if (mb_strlen($pageTitle) > 64) {
        $pageTitle = preg_replace('/\s+\S*$/u', '', mb_substr($pageTitle, 0, 64)) ?: mb_substr($pageTitle, 0, 64);
    }

    $pageDesc = trim(implode(' ', array_filter([
        $scoreSnippet !== '' ? $scoreSnippet . '.' : null,
        $statusSummary !== '' ? rtrim($statusSummary, '. ') . '.' : null,
        "Check full {$teamsName} {$format} {$matchYear} match scorecard: batting, bowling, fall of wickets" . (!empty($match['venue']) ? " at {$match['venue']}" : '') . ' & live commentary.',
    ])));
    if (mb_strlen($pageDesc) > 158) {
        $pageDesc = mb_substr($pageDesc, 0, 155);
        $pageDesc = preg_replace('/\s+\S*$/u', '', $pageDesc) . '.';
    }
@endphp

@extends('layouts.app')

@section('title', $pageTitle)
@section('meta_description', $pageDesc)
@section('canonical', route('live-scores.show', $match['id'] ?? ''))
@section('schema')
    @php
        $schemaService = app(\App\Services\StructuredDataService::class);
        $matchUrl = route('live-scores.show', $match['id'] ?? '');
        $eventNode = $schemaService->buildSportsEventForLiveMatch(
            $match,
            $teamsName ?: 'Live Cricket Match',
            $pageDesc,
            $matchUrl
        );
        $matchBreadcrumb = $schemaService->buildBreadcrumbList([
            ['name' => 'Home', 'url' => url('/')],
            ['name' => 'Live Cricket Scores', 'url' => route('live-scores.index')],
            ['name' => $teamsName ?: 'Match Scorecard', 'url' => $matchUrl],
        ]);
    @endphp
    <script type="application/ld+json">{!! json_encode([
        '@context' => 'https://schema.org',
        '@graph' => [$eventNode, $matchBreadcrumb],
    ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) !!}</script>
@endsection

@section('content')
    {{-- Keep useful match data in the original HTML; the interactive app mounts separately below. --}}
    <main id="match-server-rendered-scorecard" class="max-w-7xl mx-auto w-full px-4 sm:px-6 lg:px-8 py-8 space-y-6" aria-labelledby="match-seo-heading">
        <section class="rounded-2xl border border-slate-200 dark:border-white/10 bg-white dark:bg-slate-900/70 p-5 sm:p-7">
            <p class="text-xs font-bold uppercase tracking-wider text-indigo-600 dark:text-indigo-300">{{ $seriesName ?: $format }} · {{ $matchYear }}</p>
            <h1 id="match-seo-heading" class="mt-2 text-2xl sm:text-3xl font-black text-slate-900 dark:text-white">{{ $teamsName }} Live Score, Scorecard &amp; Commentary</h1>
            <p class="mt-2 text-sm text-slate-600 dark:text-slate-300">{{ $statusSummary ?: 'Match updates' }}@if(!empty($match['venue'])) · {{ $match['venue'] }}@endif</p>
            @if($scoreSnippet)
                <p class="mt-4 text-lg font-black text-slate-900 dark:text-white">{{ $scoreSnippet }}</p>
            @endif
        </section>

        @if(!empty($scorecard['data']['innings']) && is_array($scorecard['data']['innings']))
            @foreach($scorecard['data']['innings'] as $inning)
                @php
                    $inningTeam = $resolveTeamName($inning['team'] ?? $inning['short_name'] ?? $inning['inning'] ?? 'Innings');
                    $batters = is_array($inning['batting'] ?? null) ? $inning['batting'] : [];
                    $bowlers = is_array($inning['bowling'] ?? null) ? $inning['bowling'] : [];
                    $fallOfWickets = is_array($inning['fall_of_wickets'] ?? null) ? $inning['fall_of_wickets'] : [];
                @endphp
                <section class="overflow-hidden rounded-2xl border border-slate-200 dark:border-white/10 bg-white dark:bg-slate-900/70" aria-label="{{ $inningTeam }} scorecard">
                    <div class="flex flex-wrap items-center justify-between gap-2 border-b border-slate-200 dark:border-white/10 px-4 py-3 sm:px-6">
                        <h2 class="font-black text-slate-900 dark:text-white">{{ $inningTeam }} batting</h2>
                        <p class="font-mono font-black text-indigo-700 dark:text-indigo-300">{{ \App\Services\CricketDataService::normalizeScoreString((string) ($inning['score'] ?? '')) }}{{ !empty($inning['overs']) ? ' (' . \App\Services\CricketDataService::normalizeCricketOvers($inning['overs']) . ' ov)' : '' }}</p>
                    </div>
                    @if($batters)
                        <div class="overflow-x-auto">
                            <table class="min-w-full text-left text-xs sm:text-sm">
                                <thead class="bg-slate-50 text-[10px] uppercase tracking-wider text-slate-500 dark:bg-white/5 dark:text-slate-400"><tr><th class="px-4 py-2">Batter</th><th class="px-3 py-2 text-right">R</th><th class="px-3 py-2 text-right">B</th><th class="px-3 py-2 text-right">4s</th><th class="px-3 py-2 text-right">6s</th><th class="px-3 py-2 text-right">SR</th></tr></thead>
                                <tbody class="divide-y divide-slate-100 dark:divide-white/5">
                                    @foreach($batters as $batter)
                                        <tr><td class="px-4 py-2"><strong class="text-slate-900 dark:text-white">{{ $batter['name'] ?? $batter['batter'] ?? 'Batter' }}</strong>@if(!empty($batter['out']))<span class="block text-[11px] text-slate-500">{{ $batter['out'] }}</span>@endif</td><td class="px-3 py-2 text-right font-bold">{{ $batter['runs'] ?? 0 }}</td><td class="px-3 py-2 text-right">{{ $batter['balls'] ?? 0 }}</td><td class="px-3 py-2 text-right">{{ $batter['fours'] ?? 0 }}</td><td class="px-3 py-2 text-right">{{ $batter['sixes'] ?? 0 }}</td><td class="px-3 py-2 text-right">{{ $batter['strikeRate'] ?? $batter['sr'] ?? '—' }}</td></tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    @endif
                    @if($bowlers)
                        <h3 class="border-t border-slate-200 px-4 py-3 text-sm font-bold text-slate-900 dark:border-white/10 dark:text-white">Bowling</h3>
                        <div class="overflow-x-auto">
                            <table class="min-w-full text-left text-xs sm:text-sm">
                                <thead class="bg-slate-50 text-[10px] uppercase tracking-wider text-slate-500 dark:bg-white/5 dark:text-slate-400"><tr><th class="px-4 py-2">Bowler</th><th class="px-3 py-2 text-right">O</th><th class="px-3 py-2 text-right">M</th><th class="px-3 py-2 text-right">R</th><th class="px-3 py-2 text-right">W</th><th class="px-3 py-2 text-right">Econ</th></tr></thead>
                                <tbody class="divide-y divide-slate-100 dark:divide-white/5">
                                    @foreach($bowlers as $bowler)
                                        <tr><td class="px-4 py-2 font-semibold text-slate-900 dark:text-white">{{ $bowler['name'] ?? $bowler['bowler'] ?? 'Bowler' }}</td><td class="px-3 py-2 text-right">{{ \App\Services\CricketDataService::normalizeCricketOvers($bowler['overs'] ?? null, true) }}</td><td class="px-3 py-2 text-right">{{ $bowler['maidens'] ?? 0 }}</td><td class="px-3 py-2 text-right">{{ $bowler['runs'] ?? 0 }}</td><td class="px-3 py-2 text-right font-bold">{{ $bowler['wickets'] ?? 0 }}</td><td class="px-3 py-2 text-right">{{ $bowler['economy'] ?? $bowler['econ'] ?? '—' }}</td></tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    @endif
                    @if($fallOfWickets)
                        <div class="border-t border-slate-200 px-4 py-3 text-xs text-slate-600 dark:border-white/10 dark:text-slate-300">
                            <h3 class="mb-1 font-bold text-slate-900 dark:text-white">Fall of wickets</h3>
                            <p>{{ collect($fallOfWickets)->map(fn ($w) => ($w['score'] ?? $w['runs'] ?? '?') . '/' . ($w['wkt_nbr'] ?? $w['wicket'] ?? '?') . ' (' . ($w['batsman'] ?? $w['player'] ?? 'Wicket') . ', ' . ($w['over'] ?? '?') . ' ov)')->implode(' · ') }}</p>
                        </div>
                    @endif
                </section>
            @endforeach
        @endif

        @if(!empty($serverCommentary))
            <section class="rounded-2xl border border-slate-200 dark:border-white/10 bg-white dark:bg-slate-900/70 p-5 sm:p-7" aria-labelledby="recent-deliveries-heading">
                <h2 id="recent-deliveries-heading" class="text-lg font-black text-slate-900 dark:text-white">Latest ball-by-ball updates</h2>
                <ol class="mt-3 divide-y divide-slate-200 dark:divide-white/10">
                    @foreach($serverCommentary as $delivery)
                        <li class="flex gap-3 py-3">
                            <span class="min-w-12 rounded-lg bg-slate-100 px-2 py-1 text-center font-mono text-xs font-black text-slate-800 dark:bg-white/10 dark:text-white">{{ $delivery['over'] ?? $delivery['ballMetric'] ?? '' }}</span>
                            <div><p class="text-sm font-bold text-slate-900 dark:text-white">{{ $delivery['title'] ?? 'Delivery' }}</p><p class="text-sm text-slate-600 dark:text-slate-300">{{ $delivery['desc'] ?? 'Delivery recorded.' }}</p></div>
                        </li>
                    @endforeach
                </ol>
            </section>
        @endif
    </main>

    <div id="match-detail-root"
         data-match='@json($match)'
         data-scorecard='@json($scorecard)'
         data-commentary='@json($inlineCommentary ?? [])'
         data-match-id='{{ $match["id"] ?? "" }}'
         data-is-admin='{{ $isAdmin ? "true" : "false" }}'>
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-12">
            <x-cricket-loader inline="true" label="Loading interactive match center..." />
        </div>
    </div>
@endsection
