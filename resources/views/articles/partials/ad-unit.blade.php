@php
    $clientId = config('services.adsense.client_id');
    $adSlot = $slot ?? null;
    $adPlacement = $placement ?? 'display';
    $useFluid = (bool) ($isFluid ?? false);
@endphp

@if($clientId && $adSlot)
    @php
        $minHeightClass = $useFluid ? 'min-h-[250px]' : 'min-h-[100px] sm:min-h-[110px]';
        $insMinHeight = $useFluid ? '220px' : '72px';
    @endphp
    <div class="my-6 overflow-hidden text-center rounded-2xl bg-slate-100/60 dark:bg-white/[0.02] border border-slate-200/70 dark:border-white/5 px-2 py-3 {{ $minHeightClass }}"
         data-ad-placement="{{ $adPlacement }}">
        <span class="block text-[9px] uppercase tracking-wider text-slate-500 dark:text-slate-400 font-bold mb-1.5">Advertisement</span>
        @if($useFluid)
            <ins class="adsbygoogle block"
                 style="display:block; text-align:center; min-height:{{ $insMinHeight }};"
                 data-ad-layout="in-article"
                 data-ad-format="fluid"
                 data-ad-client="{{ $clientId }}"
                 data-ad-slot="{{ $adSlot }}"></ins>
        @else
            <ins class="adsbygoogle block"
                 style="display:block; min-height:{{ $insMinHeight }};"
                 data-ad-client="{{ $clientId }}"
                 data-ad-slot="{{ $adSlot }}"
                 data-ad-format="auto"
                 data-full-width-responsive="true"></ins>
        @endif
        <script>(adsbygoogle = window.adsbygoogle || []).push({});</script>
    </div>
@endif
