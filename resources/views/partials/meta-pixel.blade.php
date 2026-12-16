{{-- Meta's Pixel (App\Support\MetaAds, 2026-12-16): the browser half of telling Meta's ads who came and who bought.

     A PageView on every public page an ad can bring someone to, and on the one page after a signup step the step itself
     (Lead after the account form, CompleteRegistration when the account is finished), each with the same event id the
     server sends, so Meta counts it once. The purchase is told from the server only (MetaAds::purchased).

     Like the analytics container, the Pixel's script loads a moment late (first touch or scroll, just after the page has
     loaded, or 3.5 seconds): it is a large script and a slow phone should not wait on it. What is asked before it
     arrives waits in fbq's queue, so nothing is lost.

     $inApp: a page behind the login (the layout includes this only when a signup step is owed). --}}
@php
    $mpIn = (bool) ($inApp ?? false);
    $mpEvents = \App\Support\MetaAds::flashEvents();
@endphp
@if (\App\Support\MetaAds::browserOn($mpIn) && (! $mpIn || $mpEvents))
<script>
!function(f){if(f.fbq)return;var n=f.fbq=function(){n.callMethod?n.callMethod.apply(n,arguments):n.queue.push(arguments)};if(!f._fbq)f._fbq=n;n.push=n;n.loaded=!0;n.version='2.0';n.queue=[];}(window);
fbq('init', '{{ \App\Support\MetaAds::pixel() }}');
fbq('track', 'PageView');
@foreach ($mpEvents as [$mpName, $mpId])
fbq('track', '{{ $mpName }}', {}, { eventID: '{{ $mpId }}' });
@endforeach
(function () {
    var done = false;
    function load() {
        if (done) return;
        done = true;
        var s = document.createElement('script');
        s.async = true;
        s.src = 'https://connect.facebook.net/en_US/fbevents.js';
        document.head.appendChild(s);
    }
    ['scroll', 'touchstart', 'pointerdown', 'keydown'].forEach(function (e) { addEventListener(e, load, { once: true, passive: true }); });
    addEventListener('load', function () { setTimeout(load, 300); }, { once: true });
    setTimeout(load, 3500);
})();
</script>
<noscript><img height="1" width="1" style="display:none" alt="" src="https://www.facebook.com/tr?id={{ \App\Support\MetaAds::pixel() }}&ev=PageView&noscript=1"></noscript>
@endif
