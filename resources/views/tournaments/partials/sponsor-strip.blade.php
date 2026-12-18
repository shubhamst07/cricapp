@php
    $sponsorsList = collect($tournament?->sponsors ?? [])->filter(fn ($s) => !empty($s['name']))->values();
@endphp

@if($tournament && $sponsorsList->isNotEmpty())
    <div class="rounded-2xl bg-white dark:bg-[#131b2e] border border-amber-500/25 p-3.5 sm:p-4 shadow-sm">
        <div class="flex flex-wrap items-center justify-between gap-2 mb-2.5">
            <div class="flex items-center gap-2 text-[11px] font-black uppercase tracking-wider text-amber-500">
                <span>🤝 Official Tournament Sponsors</span>
            </div>
            <a href="{{ route('tournaments.show', $tournament) }}"
               class="text-[11px] font-bold text-indigo-500 hover:text-indigo-400 transition">
                🏆 {{ $tournament->name }} →
            </a>
        </div>

        <div class="flex flex-wrap items-center gap-2.5">
            @foreach($sponsorsList as $sp)
                @php
                    $spName = $sp['name'];
                    $spTier = $sp['tier'] ?? 'Sponsor';
                    $spLogo = $sp['logo_url'] ?? '';
                    $spLink = $sp['link_url'] ?? '';
                @endphp
                @if(!empty($spLink))
                    <a href="{{ $spLink }}" target="_blank" rel="noopener noreferrer"
                       class="flex items-center gap-2.5 px-3 py-2 rounded-xl bg-slate-50 hover:bg-slate-100 dark:bg-white/5 dark:hover:bg-white/10 border border-slate-200 dark:border-white/10 transition">
                @else
                    <div class="flex items-center gap-2.5 px-3 py-2 rounded-xl bg-slate-50 dark:bg-white/5 border border-slate-200 dark:border-white/10">
                @endif
                        @if(!empty($spLogo))
                            <img src="{{ $spLogo }}" alt="{{ $spName }}" class="w-8 h-8 rounded-lg object-contain bg-white p-0.5 shrink-0">
                        @else
                            <div class="w-8 h-8 rounded-lg bg-gradient-to-tr from-amber-500 to-orange-500 text-slate-950 font-black text-xs flex items-center justify-center shrink-0">
                                {{ strtoupper(substr($spName, 0, 2)) }}
                            </div>
                        @endif
                        <div class="min-w-0 leading-tight">
                            <div class="text-[10px] font-black uppercase tracking-wider text-amber-500">{{ $spTier }}</div>
                            <div class="text-xs font-black text-slate-900 dark:text-white truncate max-w-[160px]">{{ $spName }}</div>
                        </div>
                @if(!empty($spLink))
                    </a>
                @else
                    </div>
                @endif
            @endforeach
        </div>
    </div>
@endif
