@php
    $gaMeasurementId = config('services.google.analytics_id');
@endphp
@if(!empty($gaMeasurementId))
    <!-- Google Analytics 4 (gtag.js) - deferred until idle or first interaction to reduce unused JS -->
    <script>
        window.dataLayer = window.dataLayer || [];
        function gtag(){dataLayer.push(arguments);}
        gtag('js', new Date());
        gtag('config', @json($gaMeasurementId));
        @php($gaEvent = session()->pull('ga_event'))
        @if(in_array($gaEvent, ['login', 'sign_up'], true))
            gtag('event', @json($gaEvent), { method: 'email' });
        @endif
        (function () {
            var loaded = false;
            var events = ['scroll', 'pointerdown', 'keydown', 'touchstart'];
            function loadGa() {
                if (loaded) return;
                loaded = true;
                events.forEach(function (ev) { window.removeEventListener(ev, loadGa); });
                var s = document.createElement('script');
                s.async = true;
                s.src = 'https://www.googletagmanager.com/gtag/js?id=' + encodeURIComponent(@json($gaMeasurementId));
                document.head.appendChild(s);
            }
            events.forEach(function (ev) { window.addEventListener(ev, loadGa, { once: true, passive: true }); });
            window.addEventListener('load', function () {
                if ('requestIdleCallback' in window) {
                    requestIdleCallback(function () { setTimeout(loadGa, 2000); }, { timeout: 4000 });
                } else {
                    setTimeout(loadGa, 3000);
                }
            }, { once: true });
        })();
    </script>
@endif
