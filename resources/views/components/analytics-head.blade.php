@php
    $gaMeasurementId = config('services.google.analytics_id');
@endphp
@if(!empty($gaMeasurementId))
    <!-- Google Analytics 4 (gtag.js) -->
    <script async src="https://www.googletagmanager.com/gtag/js?id={{ $gaMeasurementId }}"></script>
    <script>
        window.dataLayer = window.dataLayer || [];
        function gtag(){dataLayer.push(arguments);}
        gtag('js', new Date());
        gtag('config', @json($gaMeasurementId));
        @php($gaEvent = session()->pull('ga_event'))
        @if(in_array($gaEvent, ['login', 'sign_up'], true))
            gtag('event', @json($gaEvent), { method: 'email' });
        @endif
    </script>
@endif
