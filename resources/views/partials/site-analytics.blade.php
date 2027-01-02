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
        @if (empty($bare) && \App\Support\SiteAnalytics::internal())
            window.aneeRobot = true; // our own staff are not visitors either
        @endif
        {{-- Screens that robots use but a few real people may too (2027-01-02: 1280x1200 on Windows, 96 visits in a week
             and 0 seconds; square screens; 375x812 iPhones; a 393x851 web view that names no app). They are counted from their first
             touch, scroll or key, which those robots never make, so no real visitor is lost. --}}
        window.aneeDoubt = !window.aneeRobot && (function () {
            try {
                var ua = navigator.userAgent || '', w = screen.width, h = screen.height;
                return w === h || (w === 1280 && h === 1200) || (/iPhone/.test(ua) && w === 375 && h === 812)
                    || (/; wv\)/.test(ua) && w === 393 && h === 851 && !/FBA[NV]|FB_IAB|Instagram|Messenger|Viber|TikTok|musical_ly|Line\/|GSA\//i.test(ua));
            } catch (e) { return false; }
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
            if (window.aneeDoubt) return;
            addEventListener('load', function () { setTimeout(load, 300); }, { once: true });
            setTimeout(load, 3500);
        })();
    </script>
    <script>
        window.dataLayer = window.dataLayer || [];
        function gtag(){dataLayer.push(arguments);}
        @empty($bare)
            gtag('set', 'user_properties', { member_status: '{{ \App\Support\SiteAnalytics::memberStatus() }}' });
        @endempty
        gtag('js', new Date());
        {{-- The GA4 tag sends the page view when it is configured, so this stays ahead of every event. Never for a
             robot: the ads' tag on some pages would send it even though our own script is not loaded. --}}
        @if ($gaLoad['config'] !== '')
            if (!window.aneeRobot) gtag('config', @json($gaLoad['config']));
            {{-- Back to a tab left for half an hour or more: Google starts a new visit there, and without a page view its
                 landing page read "(not set)" (29 visits in four weeks, 2027-01-02). So the page is told again first. --}}
            (function () {
                if (window.aneeRobot) return;
                var last = Date.now(), seen = function () {
                    if (Date.now() - last > 1800000) gtag('event', 'page_view', { page_title: document.title, page_location: location.href });
                    last = Date.now();
                };
                ['scroll', 'pointerdown', 'keydown'].forEach(function (e) { addEventListener(e, seen, { capture: true, passive: true }); });
                document.addEventListener('visibilitychange', function () { if (document.visibilityState === 'visible') seen(); }, true);
            })();
        @endif
        {{-- One page view long (RegisterController): the "check your inbox" page right after an account is made. --}}
        @if (empty($bare) && session('signup.fresh'))
            gtag('event', 'sign_up', { method: 'email', plan: 'libre' });
        @endif
    </script>
@endif
