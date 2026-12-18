@extends('layouts.app')

@section('title', 'Cricket Tournaments & Fixture Generator | CricApp.in')

@section('header')
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
            <h2 class="text-xl sm:text-2xl font-black text-slate-900 dark:text-white flex items-center gap-2">
                <span>🏆 Cricket Tournaments & Fixtures</span>
            </h2>
            <p class="text-xs text-slate-500 dark:text-slate-400 mt-0.5">Create IPL-style leagues, pool fixtures, auto time-slots, points tables & printable PDF schedules</p>
        </div>

        <div class="flex items-center gap-2">
            @auth
                <a href="{{ route('tournaments.create') }}"
                   class="px-4 py-2.5 rounded-xl bg-gradient-to-r from-amber-500 to-orange-600 hover:from-amber-400 hover:to-orange-500 text-slate-950 font-black text-xs shadow-lg shadow-amber-500/20 transition flex items-center gap-1.5">
                    <span>+ Create Tournament</span>
                </a>
            @else
                <a href="{{ route('login') }}"
                   class="px-4 py-2.5 rounded-xl bg-indigo-600 hover:bg-indigo-500 text-white font-bold text-xs transition">
                    Sign In to Create Tournament
                </a>
            @endauth
        </div>
    </div>
@endsection

@section('content')
<div class="py-6 sm:py-8 max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 space-y-6">
    @if(session('status'))
        <div class="p-4 rounded-xl bg-emerald-500/10 border border-emerald-500/20 text-emerald-700 dark:text-emerald-300 text-sm font-bold">
            {{ session('status') }}
        </div>
    @endif

    @if($tournaments->isEmpty())
        <div class="p-12 rounded-3xl bg-white dark:bg-[#131b2e] border border-slate-200 dark:border-white/10 text-center space-y-4">
            <div class="text-5xl">🏆</div>
            <h3 class="text-lg font-black text-slate-900 dark:text-white">No Tournaments Created Yet</h3>
            <p class="text-xs sm:text-sm text-slate-500 dark:text-slate-400 max-w-md mx-auto">
                Host your own 5-over, 10-over, or 20-over tournament with automatic pools, match timings, custom prizes (Best Fielder, Best Bowler, MOTM), and shareable PDF fixtures.
            </p>
            @auth
                <a href="{{ route('tournaments.create') }}"
                   class="inline-flex items-center gap-2 px-5 py-3 rounded-xl bg-gradient-to-r from-amber-500 to-orange-600 text-slate-950 font-black text-xs shadow-lg">
                    <span>+ Create Your First Tournament</span>
                </a>
            @endauth
        </div>
    @else
        <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-5">
            @foreach($tournaments as $t)
                <div class="rounded-2xl bg-white dark:bg-[#131b2e] border border-slate-200 dark:border-white/10 p-5 shadow-sm flex flex-col justify-between gap-4 hover:border-amber-500/40 transition">
                    <div class="space-y-3">
                        <div class="flex items-start justify-between gap-2">
                            <span class="px-2.5 py-0.5 rounded-full text-[10px] font-black uppercase tracking-wider bg-amber-500/15 text-amber-600 dark:text-amber-300 border border-amber-500/30">
                                {{ str_replace('_', ' ', $t->format) }}
                            </span>
                            <span class="px-2 py-0.5 rounded-md text-[10px] font-bold uppercase {{ $t->status === 'live' ? 'bg-rose-500/20 text-rose-500' : ($t->status === 'completed' ? 'bg-emerald-500/20 text-emerald-500' : 'bg-indigo-500/15 text-indigo-400') }}">
                                {{ $t->status }}
                            </span>
                        </div>

                        <div>
                            <h3 class="text-base sm:text-lg font-black text-slate-900 dark:text-white leading-snug">{{ $t->name }}</h3>
                            <p class="text-xs text-slate-500 dark:text-slate-400 mt-1">
                                📍 {{ $t->venue ?: 'Tournament Ground' }} • 📅 Starts {{ $t->start_date->format('d M Y') }}
                            </p>
                        </div>

                        <div class="grid grid-cols-3 gap-2 pt-2 border-t border-slate-100 dark:border-white/5 text-center text-xs">
                            <div class="p-2 rounded-xl bg-slate-50 dark:bg-white/5">
                                <div class="font-black text-slate-900 dark:text-white">{{ count($t->teams ?? []) }}</div>
                                <div class="text-[10px] text-slate-500">Teams</div>
                            </div>
                            <div class="p-2 rounded-xl bg-slate-50 dark:bg-white/5">
                                <div class="font-black text-slate-900 dark:text-white">{{ $t->overs }} Ov</div>
                                <div class="text-[10px] text-slate-500">{{ $t->ball_type }}</div>
                            </div>
                            <div class="p-2 rounded-xl bg-slate-50 dark:bg-white/5">
                                <div class="font-black text-slate-900 dark:text-white">{{ $t->fixtures_count }}</div>
                                <div class="text-[10px] text-slate-500">Matches</div>
                            </div>
                        </div>
                    </div>

                    <div class="flex items-center gap-2 pt-2">
                        <a href="{{ route('tournaments.show', $t) }}"
                           class="flex-1 text-center py-2.5 px-3 rounded-xl bg-indigo-600 hover:bg-indigo-500 text-white font-bold text-xs transition">
                            View Fixtures & Table →
                        </a>
                        <a href="{{ route('tournaments.pdf', $t) }}" target="_blank"
                           class="py-2.5 px-3 rounded-xl bg-slate-100 hover:bg-slate-200 dark:bg-white/10 dark:hover:bg-white/20 text-slate-800 dark:text-white font-bold text-xs transition"
                           title="Printable PDF Fixture">
                            📄 PDF
                        </a>
                    </div>
                </div>
            @endforeach
        </div>

        <div class="pt-4">
            {{ $tournaments->links() }}
        </div>
    @endif
</div>
@endsection
