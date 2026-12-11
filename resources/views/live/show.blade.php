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

    $teamsName = $match['name'] ?? trim(($match['team1_name'] ?? '') . ' vs ' . ($match['team2_name'] ?? ''));
    $seriesName = trim((string) ($match['series_name'] ?? $match['tournament_name'] ?? $match['series'] ?? ''));
    try {
        $matchYear = \Illuminate\Support\Carbon::parse($match['dateTimeGMT'] ?? $match['date'] ?? now())->timezone('Asia/Kolkata')->year;
    } catch (\Throwable $e) {
        $matchYear = now('Asia/Kolkata')->year;
    }
    $pageTitle = trim(($teamsName ?: 'Cricket Match') . ' Live Score, Scorecard & Commentary'
        . ($seriesName ? ' – ' . $seriesName : '') . ' ' . $matchYear . ' | CricApp.in');

    $pageDesc = trim(
        ($teamsName ?: 'Cricket Match') . ' live score' .
        ($scoreSnippet ? " ({$scoreSnippet})" : '') .
        (!empty($match['status_text']) ? ' - ' . $match['status_text'] . '.' : '.') .
        ($seriesName ? " in {$seriesName}" : '') . ' ' . $matchYear .
        '. Full scorecard, ball-by-ball commentary, squad stats, and match updates on CricApp.in.'
    );
@endphp

@extends('layouts.app')

@section('title', $pageTitle)
@section('meta_description', \Illuminate\Support\Str::limit($pageDesc, 160))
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
        '@graph' => [$eventNode, $matchBreadcrumb, [
            '@type' => 'FAQPage',
            'mainEntity' => [
                [
                    '@type' => 'Question',
                    'name' => 'Who won ' . $teamsName . '?',
                    'acceptedAnswer' => ['@type' => 'Answer', 'text' => $match['status_text'] ?? ($match['match_result'] ?? 'Match in progress')],
                ],
                [
                    '@type' => 'Question',
                    'name' => 'What is the current score of ' . $teamsName . '?',
                    'acceptedAnswer' => ['@type' => 'Answer', 'text' => $scoreSnippet ?: 'Score updating live.'],
                ],
                [
                    '@type' => 'Question',
                    'name' => 'When and where is ' . $teamsName . ' played?',
                    'acceptedAnswer' => ['@type' => 'Answer', 'text' => trim(($match['venue'] ?? 'Venue TBD') . '. ' . ($seriesName ?: 'Live cricket match') . ' ' . $matchYear . '.')],
                ],
            ],
        ]],
    ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) !!}</script>
@endsection

@section('content')
    <div id="match-detail-root"
         data-match='@json($match)'
         data-scorecard='@json($scorecard)'
         data-commentary='@json($commentary ?? [])'
         data-match-id='{{ $match["id"] ?? "" }}'
         data-is-admin='{{ $isAdmin ? "true" : "false" }}'>
        {{-- Crawlable match summary remains useful before the interactive scorecard hydrates. --}}
        <section class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 pt-8" aria-labelledby="match-seo-heading">
            <div class="rounded-2xl border border-slate-200 dark:border-white/10 bg-white dark:bg-slate-900/70 p-5 sm:p-7">
                <p class="text-xs font-bold uppercase tracking-wider text-indigo-600 dark:text-indigo-300">{{ $seriesName ?: 'Live Cricket Score' }} · {{ $matchYear }}</p>
                <h1 id="match-seo-heading" class="mt-2 text-2xl sm:text-3xl font-black text-slate-900 dark:text-white">{{ $teamsName }} Live Score, Scorecard &amp; Commentary</h1>
                <p class="mt-2 text-sm text-slate-600 dark:text-slate-300">
                    {{ $teamsName }}{{ $seriesName ? ' in ' . $seriesName : '' }} — {{ $match['status_text'] ?? $match['status'] ?? 'Match updates' }}.
                    @if(!empty($match['venue'])) Venue: {{ $match['venue'] }}. @endif
                    Score page checked {{ now('Asia/Kolkata')->format('d M Y, h:i A') }} IST.
                </p>
                @if($scoreSnippet)
                    <p class="mt-4 text-lg font-black text-slate-900 dark:text-white">Current score: {{ $scoreSnippet }}</p>
                @endif
                @if(!empty($scorecard['data']['innings']) && is_array($scorecard['data']['innings']))
                    <ul class="mt-3 space-y-1 text-sm text-slate-700 dark:text-slate-200">
                        @foreach($scorecard['data']['innings'] as $inning)
                            @php $inningTeam = $inning['team'] ?? $inning['short_name'] ?? $inning['inning'] ?? 'Innings'; @endphp
                            @if(!empty($inning['score']))
                                <li><strong>{{ $inningTeam }}:</strong> {{ \App\Services\CricketDataService::normalizeScoreString($inning['score']) }}{{ !empty($inning['overs']) ? ' (' . \App\Services\CricketDataService::normalizeCricketOvers($inning['overs']) . ' overs)' : '' }}</li>
                            @endif
                        @endforeach
                    </ul>
                @endif
            </div>
        </section>
        {{-- Animated Bat & Ball Loader while React mounts --}}
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-12">
            <x-cricket-loader inline="true" label="Loading live match scorecard & ball-by-ball commentary..." />
        </div>
    </div>
@endsection
