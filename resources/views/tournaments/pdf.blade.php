<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $tournament->name }} — Official Fixture Schedule (PDF)</title>
    <style>
        * { box-sizing: border-box; }
        body {
            font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Arial, sans-serif;
            margin: 0;
            padding: 24px;
            background: #f1f5f9;
            color: #0f172a;
        }
        .sheet {
            max-width: 900px;
            margin: 0 auto;
            background: #ffffff;
            padding: 28px 32px;
            border-radius: 12px;
            box-shadow: 0 4px 20px rgba(15, 23, 42, 0.08);
        }
        .toolbar {
            max-width: 900px;
            margin: 0 auto 14px;
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 12px;
        }
        .btn {
            display: inline-block;
            padding: 10px 18px;
            border-radius: 8px;
            font-weight: 700;
            font-size: 13px;
            text-decoration: none;
            cursor: pointer;
            border: none;
        }
        .btn-primary { background: #dc2626; color: #ffffff; }
        .btn-secondary { background: #e2e8f0; color: #0f172a; }
        .header {
            border-bottom: 3px solid #0f172a;
            padding-bottom: 14px;
            margin-bottom: 20px;
            display: flex;
            justify-content: space-between;
            align-items: flex-end;
            gap: 16px;
        }
        .brand { font-size: 12px; font-weight: 800; color: #dc2626; letter-spacing: 0.08em; text-transform: uppercase; }
        h1 { margin: 4px 0 6px; font-size: 24px; font-weight: 900; }
        .meta { font-size: 12px; color: #475569; }
        h2 { font-size: 14px; font-weight: 800; text-transform: uppercase; letter-spacing: 0.05em; margin: 22px 0 10px; color: #1e293b; border-left: 4px solid #dc2626; padding-left: 8px; }
        table { width: 100%; border-collapse: collapse; font-size: 12px; }
        th, td { border: 1px solid #cbd5e1; padding: 8px 10px; text-align: left; }
        th { background: #f8fafc; font-weight: 800; color: #334155; font-size: 11px; text-transform: uppercase; }
        .pools-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(180px, 1fr)); gap: 10px; font-size: 12px; }
        .pool-box { border: 1px solid #cbd5e1; border-radius: 8px; padding: 10px; background: #f8fafc; }
        .awards-list { display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 8px; font-size: 12px; }
        .award-item { border: 1px solid #cbd5e1; border-radius: 6px; padding: 8px 10px; }
        @media print {
            body { background: #ffffff; padding: 0; }
            .toolbar { display: none; }
            .sheet { box-shadow: none; padding: 0; max-width: 100%; }
        }
    </style>
</head>
<body>
    <div class="toolbar">
        <a href="{{ route('tournaments.show', $tournament) }}" class="btn btn-secondary">← Back to Tournament</a>
        <button type="button" onclick="window.print()" class="btn btn-primary">🖨️ Download / Print Fixture PDF</button>
    </div>

    <div class="sheet">
        <div class="header">
            <div>
                <div class="brand">🏏 CricApp.in Official Tournament Fixture</div>
                <h1>{{ $tournament->name }}</h1>
                <div class="meta">
                    Format: <strong>{{ strtoupper(str_replace('_', ' ', $tournament->format)) }}</strong> •
                    Overs: <strong>{{ $tournament->overs }} Ov</strong> ({{ $tournament->ball_type }}) •
                    Venue: <strong>{{ $tournament->venue ?: 'Tournament Ground' }}</strong>
                </div>
            </div>
            <div class="meta" style="text-align:right;">
                <div>Start Date: <strong>{{ $tournament->start_date->format('d M Y') }}</strong></div>
                <div>Teams: <strong>{{ count($tournament->teams ?? []) }}</strong> • Matches: <strong>{{ $tournament->fixtures->count() }}</strong></div>
            </div>
        </div>

        <h2>📅 Official Match Schedule</h2>
        <table>
            <thead>
                <tr>
                    <th>#</th>
                    <th>Date & Time</th>
                    <th>Round / Pool</th>
                    <th>Match Fixture</th>
                    <th>Venue</th>
                    <th>Result / MOTM</th>
                </tr>
            </thead>
            <tbody>
                @foreach($tournament->fixtures as $fx)
                    <tr>
                        <td><strong>{{ $fx->match_number }}</strong></td>
                        <td>{{ $fx->scheduled_date->format('d M Y') }}<br><strong>{{ $fx->scheduled_time }}</strong></td>
                        <td>{{ $fx->round_name }}</td>
                        <td><strong>{{ $fx->team1_name }}</strong> vs <strong>{{ $fx->team2_name }}</strong></td>
                        <td>{{ $fx->venue ?: ($tournament->venue ?: 'Main Ground') }}</td>
                        <td>
                            {{ $fx->result_summary ?: ucfirst($fx->status) }}
                            @if($fx->man_of_the_match)
                                <br><em>MOTM: {{ $fx->man_of_the_match }}</em>
                            @endif
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>

        <h2>👥 Teams & Pools</h2>
        <div class="pools-grid">
            @php
                $groupedTeams = collect($tournament->teams ?? [])->groupBy(fn ($t) => $t['pool'] ?? 'League');
            @endphp
            @foreach($groupedTeams as $pool => $list)
                <div class="pool-box">
                    <strong>{{ $pool }}</strong>
                    <ol style="margin:6px 0 0; padding-left:18px;">
                        @foreach($list as $t)
                            <li>{{ $t['name'] }}</li>
                        @endforeach
                    </ol>
                </div>
            @endforeach
        </div>

        @if(!empty($tournament->awards))
            <h2>🏆 Prizes & Awards</h2>
            <div class="awards-list">
                @foreach($tournament->awards as $aw)
                    <div class="award-item">
                        <strong>{{ $aw['title'] ?? '' }}</strong><br>
                        <span>{{ $aw['prize'] ?? '' }}</span>
                        @if(!empty($aw['winner']))
                            <br><em>Winner: {{ $aw['winner'] }}</em>
                        @endif
                    </div>
                @endforeach
            </div>
        @endif

        @if(!empty($tournament->sponsors))
            <h2>🤝 Official Tournament Sponsors</h2>
            <div class="awards-list">
                @foreach($tournament->sponsors as $sp)
                    @if(!empty($sp['name']))
                        <div class="award-item">
                            <div style="font-size:10px; font-weight:800; color:#dc2626; text-transform:uppercase;">{{ $sp['tier'] ?? 'Sponsor' }}</div>
                            <strong>{{ $sp['name'] }}</strong>
                            @if(!empty($sp['link_url']))
                                <div style="font-size:11px; color:#475569;">{{ $sp['link_url'] }}</div>
                            @endif
                        </div>
                    @endif
                @endforeach
            </div>
        @endif

        @if(!empty($tournament->rules_notes))
            <h2>📜 Rules & Instructions</h2>
            <p style="font-size:12px; color:#334155; white-space:pre-line;">{{ $tournament->rules_notes }}</p>
        @endif

        <div class="meta" style="margin-top:24px; padding-top:10px; border-top:1px solid #cbd5e1; text-align:center;">
            Live Scores & Shareable Link: {{ route('tournaments.show', $tournament) }}
        </div>
    </div>
</body>
</html>
