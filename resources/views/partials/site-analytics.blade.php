{{-- Google Analytics (App\Support\SiteAnalytics says where it runs). The ids are set in the mother app, SEO Manager >
     Settings > Analytics and search verification (App\Support\SiteTags). Since 2026-12-29 the GA4 tag loads directly;
     the Google tag container only when no GA4 id is set. "The container" below means whichever of the two loads.

     The container sends the page views, scrolling, outbound clicks, downloads and form starts by itself. It is the
     place to set anything about them; what the site adds is in resources/js/site-events.js.

     $bare: the error pages, which may be drawing because the database is gone, so they ask nothing about the visitor.

     In this order, because each step needs the one before it:
     - the address is cleaned first, before Google can read it. The landing form sends the email to /signup in the
       query, and Google's rules forbid personal details in the address it keeps. And a utm tag on one of OUR OWN links
       (the signup links on Ask Anee, the landing form's) is for our signup report, which the server has already read
       (SignupSource): Google would take it as a new traffic source, and credit the signup to our own page instead of
       the ad or search that brought the visitor.
     - who this is goes in before gtag('js'), which is what sends the page view.

     The container itself loads late (2026-11-05 SEO audit): it is a 178 KB script, and on a slow phone it held the page
     back by about a second. Whatever is pushed before it arrives waits in dataLayer, so nothing is lost: it comes at the
     first touch or scroll, just after the page has loaded, or after 3.5 seconds, whichever is first. --}}
@if (! empty($bare))
    {{-- an error page: the ids from the database only through a connection already open (SiteTags::onlyIfConnected) --}}
    @php(\App\Support\SiteTags::onlyIfConnected())
@endif
@if (\App\Support\SiteAnalytics::on())
    @php($gaLoad = \App\Support\SiteAnalytics::loader())
    <script>
        (function () {
            try {
                var u = new URL(location.href), before = u.href;
                u.searchParams.delete('email');
                if (document.referrer && new URL(document.referrer).origin === location.origin) {
                    ['utm_source', 'utm_medium', 'utm_campaign', 'utm_term', 'utm_content', 'utm_id'].forEach(function (k) { u.searchParams.delete(k); });
                }
                if (u.href !== before) history.replaceState(history.state, '', u);
            } catch (e) { /* an old browser keeps the address, and the container's own filter hides the email */ }
        })();
    </script>
    {{-- Robots that run scripts get no container, so they never reach Google Analytics (2026-12-25, the mother's SEO
         plan "Find and remove robot or broken visits"). Only what no real visitor can be: a browser that says it is
         automated, a robot or test tool by its own name, a phone with no touch screen, a Windows or Mac computer with a
         phone sized screen (an iPhone asking for the desktop site says Macintosh, but it has touch), and an Android
         phone with the 800x600 screen of a headless browser or an iPhone's 375x812. Without the container nothing in
         dataLayer is sent. --}}
    <script>
        window.aneeRobot = (function () {
            try {
                // a phone's screen stands up; a computer zoomed far in still lies down, so it is never "small"
                var n = navigator, ua = n.userAgent || '', w = screen.width, h = screen.height, small = w < h && w < 500 && h < 950;
                if (n.webdriver === true) return true;
                if (/headless|lighthouse|pagespeed|gtmetrix|pingdom|phantomjs|puppeteer|playwright|selenium|crawler|spider|slurp|[a-z]bot\/|\bbot\b/i.test(ua)) return true;
                if (/iPhone|Android.+Mobile/.test(ua) && n.maxTouchPoints === 0) return true;
                if (/Windows NT/.test(ua) && !/Edg\/|UCBrowser|Mobile/.test(ua) && small) return true;
                if (/Macintosh/.test(ua) && n.maxTouchPoints === 0 && small) return true;
                if (/Android/.test(ua) && ((w === 800 && h === 600) || (w === 375 && h === 812))) return true;
            } catch (e) { /* an old browser counts as a person */ }
            return false;
        })();
    </script>
    <script>
        (function () {
            if (window.aneeRobot) return;
            var loaded = false;
            function load() {
                if (loaded) return;
                loaded = true;
                var s = document.createElement('script');
                s.async = true;
                s.src = @json($gaLoad['src']);
                document.head.appendChild(s);
            }
            ['scroll', 'touchstart', 'pointerdown', 'keydown'].forEach(function (e) { addEventListener(e, load, { once: true, passive: true }); });
            addEventListener('load', function () { setTimeout(load, 300); }, { once: true });
            setTimeout(load, 3500);
        })();
    </script>
    <script>
        window.dataLayer = window.dataLayer || [];
        function gtag(){dataLayer.push(arguments);}
        @empty($bare)
            gtag('set', 'user_properties', { member_status: '{{ \App\Support\SiteAnalytics::memberStatus() }}' });
            @if (\App\Support\SiteAnalytics::internal())
                gtag('set', 'traffic_type', 'internal');
            @endif
        @endempty
        gtag('js', new Date());
        {{-- The GA4 tag sends the page view when it is configured, so this stays ahead of every event. Never for a
             robot: the ads' tag on some pages would send it even though our own script is not loaded. --}}
        @if ($gaLoad['config'] !== '')
            if (!window.aneeRobot) gtag('config', @json($gaLoad['config']));
        @endif
        {{-- One page view long (RegisterController): the "check your inbox" page right after an account is made. --}}
        @if (empty($bare) && session('signup.fresh'))
            gtag('event', 'sign_up', { method: 'email', plan: 'libre' });
        @endif
    </script>
@endif
