{{-- Choosing a plan (2026-12-15, the owner): the plan a farmer starts on, then each plan above it offered once as an
     upgrade with the tools it adds in a slider, then paying. No price table anywhere: one plan at a time.

     @include('partials.plan-wizard', [
         'pwStart'   => 'binhi',          // the plan offered first
         'pwMode'    => 'signup'|'member', // signup: the account form comes next (the page listens for anee:plan-chosen)
                                           // member: a pay step ends the wizard, to /checkout
         'pwCurrent' => 'none'|'binhi'..., // the member's plan now (member mode)
         'pwSkip'    => false,            // open on the first upgrade, the first plan already chosen (from /pricing)
     ])
     'teaser' mode (the public /pricing page) draws the first plan only, its button a link to the signup.

     Prices are what App\Support\Plans charges this visitor now. Both the offer and the regular price are drawn, and
     the regular ones show the moment the offer's clock runs out (the 'anee:offer-over' event). --}}
@php
    use App\Support\Plans;
    $pwLadder = Plans::ladder();
    $pwStart = in_array($pwStart ?? 'binhi', $pwLadder, true) ? $pwStart : $pwLadder[0];
    $pwMode = in_array($pwMode ?? 'member', ['signup', 'member', 'teaser'], true) ? $pwMode : 'member';
    $pwCurrent = $pwCurrent ?? 'none';
    $pwSteps = array_slice($pwLadder, array_search($pwStart, $pwLadder, true));
    if ($pwMode === 'teaser') {
        $pwSteps = [$pwStart];
    }
    $pwSkip = ! empty($pwSkip) && count($pwSteps) > 1;
    $pwFirst = $pwSkip ? 1 : 0;
    $pwOn = \App\Support\Offer::active();
    // A member who already pays the offer price for a plan keeps it: their prices are the offer's either way.
    $pwKeep = fn (string $t) => auth()->check() && Plans::keepsOffer(auth()->user(), $t);
    $pwBasic = Plans::basics();
    // How many tools each plan has in all, its own and the plans' below (2026-12-15, the owner: "in punla say Binhi
    // (x tools) + 6 New Tools"): the upgrade steps read as a sum.
    // Binhi's list holds what every plan has too (2026-12-15, the owner: "combine the list of features in the binhi"),
    // so the first plan's count starts with them.
    $pwCount = [];
    $pwRun = count($pwBasic);
    foreach ($pwLadder as $k) {
        $pwRun += count(Plans::adds($k));
        $pwCount[$k] = $pwRun;
    }
@endphp
<div class="pw {{ $pwOn ? '' : 'pw-over' }}" data-pw data-mode="{{ $pwMode }}" data-start="{{ $pwStart }}" data-skip="{{ $pwSkip ? 1 : 0 }}"
     data-checkout="{{ $pwMode === 'member' ? route('checkout') : '' }}">

    @foreach ($pwSteps as $i => $t)
        @php
            $prev = $i > 0 ? $pwSteps[$i - 1] : null;
            $offer = Plans::offer($t);
            $was = Plans::was($t);
            $keep = $pwKeep($t);
            $adds = Plans::adds($t);
            $below = $prev ? Plans::name($prev) : null;
            $moreOffer = $prev ? $offer - Plans::offer($prev) : 0;
            $moreWas = $prev ? $was - Plans::was($prev) : 0;
            $nameT = Plans::name($t);
        @endphp
        <section class="pw-step {{ $i === $pwFirst ? 'is-on' : '' }}" data-pw-step="{{ $t }}" data-name="{{ $nameT }}"
                 data-offer="{{ $offer }}" data-was="{{ $was }}" data-keep="{{ $keep ? 1 : 0 }}" @if ($i !== $pwFirst) hidden @endif
                 aria-labelledby="pwH_{{ $t }}">
            @if ($i === 0)
                <p class="pw-kick">{{ $pwMode === 'teaser' ? 'Where every successful farmer starts' : ($pwMode === 'signup' ? 'Your plan' : ($pwCurrent !== 'none' ? 'Upgrade your plan' : 'Choose your plan')) }}</p>
                <h2 class="pw-h" id="pwH_{{ $t }}">{{ $nameT }}</h2>
                <p class="pw-tag">{{ Plans::row($t)['tagline'] ?? '' }}</p>
            @else
                <p class="pw-kick pw-kick-up">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M12 19V5m-6 6l6-6 6 6"/></svg>
                    A one time offer before you pay
                </p>
                <h2 class="pw-h" id="pwH_{{ $t }}">
                    Upgrade to {{ $nameT }} for
                    <span class="pw-if-on">only {{ Plans::money($moreOffer) }} more</span><span class="pw-if-over">{{ Plans::money($moreWas) }} more</span>
                    a month
                </h2>
                {{-- The sum as three rows, one per line on every screen (2026-12-16, the owner: the one line version broke
                     onto the next line with the longer plan names "depending on where are you at in the upsells"). --}}
                <div class="pw-eq" role="img" aria-label="{{ $below }} with {{ $pwCount[$prev] }} tools, plus {{ count($adds) }} new tools, makes {{ $nameT }} with {{ $pwCount[$t] }} tools">
                    <div class="pw-eq-row pw-eq-a"><b class="pw-eq-op"></b><span class="pw-eq-n">{{ $below }}</span><span class="pw-eq-k">{{ $pwCount[$prev] }} tools</span></div>
                    <div class="pw-eq-row pw-eq-b"><b class="pw-eq-op">+</b><span class="pw-eq-n">New tools</span><span class="pw-eq-k">{{ count($adds) }} tools</span></div>
                    <div class="pw-eq-row pw-eq-c"><b class="pw-eq-op">=</b><span class="pw-eq-n">{{ $nameT }}</span><span class="pw-eq-k">{{ $pwCount[$t] }} tools</span></div>
                </div>
                <p class="pw-tag">{{ Plans::row($t)['tagline'] ?? '' }}</p>
            @endif

            <div class="pw-price">
                <div class="pw-price-row pw-if-on">
                    <s class="pw-was" aria-label="Regular price {{ Plans::money($was, true) }}">{{ Plans::money($was) }}</s>
                    <b class="pw-now">{{ Plans::money($offer) }}</b><small>a month</small>
                    <span class="pw-save">You save {{ Plans::money($was - $offer) }} every month</span>
                </div>
                @if ($keep)
                    <div class="pw-price-row pw-if-over">
                        <b class="pw-now">{{ Plans::money($offer) }}</b><small>a month, your price</small>
                    </div>
                @else
                    <div class="pw-price-row pw-if-over">
                        <b class="pw-now">{{ Plans::money($was) }}</b><small>a month</small>
                    </div>
                @endif
                <div class="pw-clock pw-if-on">@include('partials.offer-clock', ['label' => $i === 0 ? 'This price ends in' : 'This offer ends in'])</div>
            </div>

            @php
                // The step's slider: the plan's own tools. The first plan's holds what every plan has too, in one list
                // (2026-12-15, the owner: "combine the list of features in the binhi no need to put what every plan has").
                $pwCards = $i === 0 ? array_merge(array_values($adds), array_values($pwBasic)) : array_values($adds);
                $pwGroups = [[
                    'h' => $i === 0 ? 'What ' . $nameT . ' opens for you' : 'The ' . count($adds) . ' new tools in ' . $nameT,
                    'n' => $i === 0 ? count($pwCards) . ' tools and features' : 'swipe',
                    'cards' => $pwCards, 'label' => $nameT . ' tools',
                ]];
                $pwCredits = collect($pwGroups)->flatMap(fn ($g) => $g['cards'])->contains('credits', true);
            @endphp
            @foreach ($pwGroups as $g)
                <h3 class="pw-sub {{ $i === 0 ? 'pw-sub-wrap' : '' }}">{{ $g['h'] }} <span class="{{ $i === 0 ? 'pw-sub-n' : '' }}">{{ $g['n'] }}</span></h3>
                <div class="pw-slider" data-pw-slider>
                    <button type="button" class="pw-arrow pw-prev" data-pw-dir="-1" aria-label="Previous"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6"><path stroke-linecap="round" stroke-linejoin="round" d="M15 6l-6 6 6 6"/></svg></button>
                    <ul class="pw-track" data-pw-track tabindex="0" aria-label="{{ $g['label'] }}, swipe left or right">
                        @foreach ($g['cards'] as $n => $tool)
                            <li class="pw-card" style="--d: {{ $n }}">
                                <span class="pw-ico"><img src="{{ $tool['icon'] }}" alt="" loading="lazy" width="40" height="40"></span>
                                <b class="pw-card-t">{{ $tool['name'] }}</b>
                                <span class="pw-card-l">{{ $tool['line'] }}</span>
                            </li>
                        @endforeach
                    </ul>
                    <button type="button" class="pw-arrow pw-next" data-pw-dir="1" aria-label="Next"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6"><path stroke-linecap="round" stroke-linejoin="round" d="M9 6l6 6-6 6"/></svg></button>
                    <div class="pw-dots" aria-hidden="true">@foreach ($g['cards'] as $n => $tool)<i class="{{ $n === 0 ? 'is-on' : '' }}"></i>@endforeach</div>
                </div>
            @endforeach
            @if ($pwCredits)
                <p class="pw-crnote">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" aria-hidden="true"><circle cx="12" cy="12" r="8.5"/><path stroke-linecap="round" d="M12 7.5v9M9.5 10a2.5 2 0 012.5-1.5c1.4 0 2.5.7 2.5 1.7S13.4 11.8 12 12s-2.5.8-2.5 1.8 1.1 1.7 2.5 1.7a2.5 2 0 002.5-1.5"/></svg>
                    <span>{{ Plans::CREDITS_NOTE }}</span>
                </p>
            @endif

            <div class="pw-acts">
                @if ($pwMode === 'teaser')
                <a class="pw-go" href="{{ route('signup', ['to' => $t, 'from' => 'pricing']) }}">
                    Start with {{ $nameT }}
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M5 12h14m-6-6l6 6-6 6"/></svg>
                </a>
                @else
                <button type="button" class="pw-go" data-pw-pick="{{ $t }}">
                    {{ $i === 0 ? 'Continue with ' . $nameT : 'Yes, upgrade to ' . $nameT }}
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M5 12h14m-6-6l6 6-6 6"/></svg>
                </button>
                @endif
                @if ($i > 0)
                    <button type="button" class="pw-skip" data-pw-keep>No thanks, keep {{ $below }}</button>
                    <button type="button" class="pw-back" data-pw-back>Back</button>
                @endif
            </div>
            @include('partials.pay-trust')
        </section>
    @endforeach

    @if ($pwMode === 'member')
        <section class="pw-step" data-pw-step="pay" hidden aria-labelledby="pwH_pay">
            <p class="pw-kick">Last step · Pay</p>
            <h2 class="pw-h" id="pwH_pay">Your plan: <span data-pw-name></span></h2>
            <div class="pw-price">
                <div class="pw-price-row"><b class="pw-now" data-pw-price></b><small>a month</small></div>
                <div class="pw-clock pw-if-on">@include('partials.offer-clock', ['label' => 'Pay before'])</div>
            </div>
            <p class="pw-tag">Pay by QR with any bank or wallet app, or by bank transfer. Your farm opens as soon as your payment is confirmed, and everything you saved is waiting.</p>
            <div class="pw-acts">
                <a class="pw-go" data-pw-pay href="{{ route('checkout') }}">
                    Go to payment
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M5 12h14m-6-6l6 6-6 6"/></svg>
                </a>
                <button type="button" class="pw-back" data-pw-back>Change my plan</button>
            </div>
            @include('partials.pay-trust')
        </section>
    @endif
</div>
{{-- Real farmers' words under the card, below the payment chips (partials.farmer-stories; drawn only when the owner has written some). --}}
@include('partials.farmer-stories')

@once
<style>
    .pw { position: relative; }
    .pw-step { background: #fff; border-radius: 1.25rem; padding: 1.4rem 1.25rem 1.25rem; box-shadow: 0 1px 2px rgba(20, 33, 12, .06), 0 10px 30px rgba(20, 33, 12, .08); border: 1px solid #e7eadf; }
    .pw-step.is-in { animation: pwIn .42s cubic-bezier(.22, 1, .36, 1) both; }
    .pw-step.is-in.is-back { animation-name: pwInBack; }
    @keyframes pwIn { from { opacity: 0; transform: translateX(28px) scale(.98); } to { opacity: 1; transform: none; } }
    @keyframes pwInBack { from { opacity: 0; transform: translateX(-28px) scale(.98); } to { opacity: 1; transform: none; } }
    .pw-kick { display: inline-flex; align-items: center; gap: .35rem; font-size: .74rem; font-weight: 800; letter-spacing: .06em; text-transform: uppercase; color: #4a7c2a; margin: 0 0 .35rem; text-wrap: balance; }
    .pw-kick svg { width: .95rem; height: .95rem; }
    .pw-kick-up { color: #9a6a00; background: #fff4d6; padding: .25rem .6rem; border-radius: 999px; }
    .pw-h { font-family: var(--font-heading, inherit); font-size: 1.6rem; line-height: 1.2; font-weight: 800; color: #14210c; margin: .2rem 0 .3rem; }
    .pw-tag { color: #4b5563; font-size: .95rem; line-height: 1.5; margin: 0 0 1rem; }
    .pw-price { display: flex; flex-wrap: wrap; align-items: center; gap: .6rem 1rem; padding: .9rem 1rem; border-radius: 1rem; background: #f6f9f1; border: 1px solid #e2ebd5; margin-bottom: 1.1rem; }
    .pw-price-row { flex: 1 1 11rem; display: flex; flex-wrap: wrap; align-items: baseline; gap: .2rem .5rem; }
    .pw-was { color: #9ca3af; font-size: 1.05rem; font-weight: 700; }
    .pw-now { font-size: 2rem; font-weight: 900; color: #14210c; line-height: 1; }
    .pw-price small { color: #6b7280; font-weight: 600; }
    .pw-save { flex-basis: 100%; font-size: .8rem; font-weight: 800; color: #2f6b12; }
    .pw-clock { flex: none; margin-left: auto; }
    @media (max-width: 479.98px) { .pw-clock { margin: 0 auto; } }
    .pw.pw-over .pw-if-on { display: none !important; }
    .pw:not(.pw-over) .pw-if-over { display: none !important; }
    .pw-sub { display: flex; align-items: center; justify-content: space-between; font-size: 1rem; font-weight: 800; color: #14210c; margin: 0 0 .6rem; }
    /* The count pill drops under the heading when both do not fit (the plan names grew 2026-12-16), never squeezing it. */
    .pw-sub { gap: .35rem .6rem; text-wrap: balance; }
    .pw-sub-wrap { flex-wrap: wrap; }
    .pw-sub span { flex: none; white-space: nowrap; font-size: .75rem; font-weight: 700; color: #6b7280; }
    .pw-sub .pw-sub-n { color: #2f6b12; background: #eef6e6; padding: .2rem .55rem; border-radius: 999px; }
    .pw-slider { position: relative; margin: 0 -1.25rem 1rem; }
    .pw-track { display: flex; gap: .75rem; overflow-x: auto; scroll-snap-type: x mandatory; scroll-padding: 0 1.25rem; padding: .25rem 1.25rem .6rem; margin: 0; list-style: none; scrollbar-width: none; -webkit-overflow-scrolling: touch; cursor: grab; }
    .pw-track::-webkit-scrollbar { display: none; }
    .pw-track.is-drag { cursor: grabbing; scroll-snap-type: none; }
    .pw-track:focus-visible { outline: 3px solid #f5c518; outline-offset: 2px; border-radius: .75rem; }
    .pw-card { flex: 0 0 78%; max-width: 16rem; scroll-snap-align: start; display: flex; flex-direction: column; gap: .45rem; padding: 1rem; border-radius: 1rem; background: #fff; border: 1px solid #e5e7eb; box-shadow: 0 4px 14px rgba(20, 33, 12, .06); user-select: none;
        animation: pwCard .4s cubic-bezier(.22, 1, .36, 1) both; animation-delay: calc(var(--d, 0) * 45ms); }
    @keyframes pwCard { from { opacity: 0; transform: translateY(8px); } to { opacity: 1; transform: none; } }
    .pw-ico { width: 2.75rem; height: 2.75rem; border-radius: .8rem; background: #f1f6ea; display: grid; place-items: center; }
    .pw-ico img { width: 1.8rem; height: 1.8rem; object-fit: contain; pointer-events: none; }
    .pw-card-t { font-size: .98rem; color: #14210c; line-height: 1.25; }
    .pw-card-l { font-size: .85rem; color: #4b5563; line-height: 1.45; }
    /* Full width like the price box under it, and every count in a chip of the same width so the column lines up. */
    .pw-eq { display: flex; flex-direction: column; gap: .2rem; margin: .5rem 0 .65rem; padding: .3rem; border-radius: 1rem; background: #f6f9f1; box-shadow: inset 0 0 0 1px #e1ead5; font-size: .92rem; font-weight: 800; }
    .pw-eq-row { display: grid; grid-template-columns: 1.1rem minmax(0, 1fr) auto; align-items: center; gap: .55rem; padding: .48rem .75rem; border-radius: .75rem; line-height: 1.25; animation: pwCard .4s cubic-bezier(.22, 1, .36, 1) both; }
    .pw-eq-op { color: #9ca3af; font-size: 1.1rem; line-height: 1; text-align: center; }
    .pw-eq-n { min-width: 0; overflow-wrap: anywhere; }
    .pw-eq-k { box-sizing: border-box; min-width: 5rem; padding: .18rem .55rem; border-radius: 999px; white-space: nowrap; font-size: .82rem; font-weight: 800; font-variant-numeric: tabular-nums; text-align: center; }
    .pw-eq-a { color: #2d5016; }
    .pw-eq-a .pw-eq-k { color: #5b6b4c; }
    .pw-eq-b { color: #3b2f00; animation-delay: 90ms; }
    .pw-eq-b .pw-eq-k { background: #f5c518; color: #3b2f00; box-shadow: 0 3px 10px rgba(245, 197, 24, .35); }
    .pw-eq-c { background: #14210c; color: #fff; animation-delay: 180ms; }
    .pw-eq-c .pw-eq-op { color: #f5c518; }
    .pw-eq-c .pw-eq-k { color: #d9e8c8; }
    /* Small phones: tighter rows so "Successful Farmer" stays on one line beside its count. */
    @media (max-width: 360px) {
        .pw-eq { font-size: .86rem; }
        .pw-eq-row { grid-template-columns: .9rem minmax(0, 1fr) auto; gap: .4rem; padding: .45rem .55rem; }
        .pw-eq-k { min-width: 4.4rem; padding: .15rem .4rem; font-size: .76rem; }
    }
    .pw-crnote { display: flex; gap: .5rem; align-items: flex-start; margin: -.25rem 0 1rem; padding: .6rem .8rem; border-radius: .8rem; background: #fffaeb; border: 1px solid #f5e3a6; color: #5c4400; font-size: .84rem; line-height: 1.45; animation: pwCard .4s cubic-bezier(.22, 1, .36, 1) both; }
    .pw-crnote svg { flex: none; width: 1.1rem; height: 1.1rem; margin-top: .1rem; color: #b07d00; }
    .pw-arrow { position: absolute; top: calc(50% - 1.4rem); z-index: 2; width: 2.3rem; height: 2.3rem; border-radius: 999px; display: grid; place-items: center; background: #fff; color: #14210c; border: 1px solid #e5e7eb; box-shadow: 0 4px 12px rgba(0, 0, 0, .1); cursor: pointer; transition: opacity .2s ease, transform .2s ease; }
    .pw-arrow svg { width: 1.1rem; height: 1.1rem; }
    .pw-arrow:hover { transform: scale(1.06); }
    .pw-arrow[disabled] { opacity: 0; pointer-events: none; }
    .pw-prev { left: .35rem; } .pw-next { right: .35rem; }
    .pw-dots { display: flex; justify-content: center; gap: .35rem; }
    .pw-dots i { width: .45rem; height: .45rem; border-radius: 999px; background: #d1d5db; transition: width .25s ease, background .25s ease; }
    .pw-dots i.is-on { width: 1.2rem; background: #4a7c2a; }
    .pw-acts { display: flex; flex-direction: column; align-items: stretch; gap: .55rem; }
    .pw-go { display: inline-flex; align-items: center; justify-content: center; gap: .5rem; min-height: 3.2rem; padding: .8rem 1.2rem; border-radius: .9rem; border: 0; background: #f5c518; color: #3b2f00; font-weight: 900; font-size: 1.05rem; text-decoration: none; cursor: pointer; box-shadow: 0 6px 18px rgba(245, 197, 24, .4); transition: background .2s ease, transform .2s ease; }
    .pw-go:hover { background: #ffd23f; transform: translateY(-1px); color: #3b2f00; }
    .pw-go svg { width: 1.15rem; height: 1.15rem; animation: pwNudge 1.6s ease-in-out infinite; }
    @keyframes pwNudge { 0%, 100% { transform: none; } 50% { transform: translateX(4px); } }
    .pw-skip { background: none; border: 0; color: #4b5563; font-weight: 700; font-size: .92rem; text-decoration: underline; text-underline-offset: 3px; cursor: pointer; padding: .5rem; }
    .pw-back { align-self: center; background: none; border: 0; color: #6b7280; font-size: .82rem; cursor: pointer; padding: .25rem .5rem; }
    @media (min-width: 640px) { .pw-step { padding: 1.8rem 1.75rem 1.5rem; } .pw-slider { margin: 0 -1.75rem 1rem; } .pw-track { padding: .25rem 1.75rem .6rem; scroll-padding: 0 1.75rem; } .pw-card { flex-basis: 15rem; } .pw-h { font-size: 1.8rem; } }
    html.dark .pw-step { background: #111827; border-color: #1f2937; }
    html.dark .pw-sub .pw-sub-n { background: #16240d; color: #a8cc7e; }
    html.dark .pw-h, html.dark .pw-sub, html.dark .pw-now, html.dark .pw-card-t { color: #f3f4f6; }
    html.dark .pw-tag, html.dark .pw-card-l { color: #cbd5e1; }
    html.dark .pw-price { background: #0f1a0a; border-color: #23361a; }
    html.dark .pw-card, html.dark .pw-arrow { background: #1f2937; border-color: #374151; color: #f3f4f6; }
    html.dark .pw-eq { background: #16240d; box-shadow: inset 0 0 0 1px #2e4a1b; }
    html.dark .pw-eq-a, html.dark .pw-eq-a .pw-eq-k { color: #c5e1a5; }
    html.dark .pw-eq-b { color: #fde68a; }
    html.dark .pw-eq-c { background: #f3f4f6; color: #14210c; }
    html.dark .pw-eq-c .pw-eq-op { color: #8a6d00; }
    html.dark .pw-eq-c .pw-eq-k { color: #2d5016; }
    html.dark .pw-crnote { background: #231c05; border-color: #4a3b0c; color: #f1dfa4; }
    @media (prefers-reduced-motion: reduce) { .pw-step.is-in, .pw-card, .pw-go svg, .pw-eq-row { animation: none; } }
</style>
<script>
(function () {
    function wire(pw) {
        var steps = [].slice.call(pw.querySelectorAll('[data-pw-step]'));
        var trail = pw.dataset.skip === '1' ? [pw.dataset.start] : [];
        var chosen = pw.dataset.start;

        function show(name, back) {
            var now = pw.querySelector('[data-pw-step]:not([hidden])');
            var to = pw.querySelector('[data-pw-step="' + name + '"]');
            if (!to || to === now) return;
            if (now) { now.hidden = true; now.classList.remove('is-on', 'is-in', 'is-back'); }
            to.hidden = false;
            to.classList.add('is-on', 'is-in');
            to.classList.toggle('is-back', !!back);
            var top = pw.getBoundingClientRect().top + window.scrollY - 90;
            if (window.scrollY > top) window.scrollTo({ top: top, behavior: 'smooth' });
            var h = to.querySelector('.pw-h');
            if (h) { h.setAttribute('tabindex', '-1'); h.focus({ preventScroll: true }); }
            sync(to);
        }
        function stepOf(t) { return pw.querySelector('[data-pw-step="' + t + '"]'); }
        function priceOf(t) {
            var s = stepOf(t);
            if (!s) return 0;
            var over = pw.classList.contains('pw-over') && s.dataset.keep !== '1';
            return parseInt(over ? s.dataset.was : s.dataset.offer, 10);
        }
        function finish() {
            var s = stepOf(chosen);
            var detail = { tier: chosen, name: s ? s.dataset.name : chosen, price: priceOf(chosen) };
            if (pw.dataset.mode === 'member') {
                var pay = stepOf('pay');
                pay.querySelector('[data-pw-name]').textContent = detail.name;
                pay.querySelector('[data-pw-price]').textContent = '₱' + detail.price.toLocaleString();
                pay.querySelector('[data-pw-pay]').href = pw.dataset.checkout + '?item=' + encodeURIComponent(chosen + ':month');
                trail.push(currentName());
                show('pay');
            }
            pw.dispatchEvent(new CustomEvent('anee:plan-chosen', { bubbles: true, detail: detail }));
        }
        function currentName() { var c = pw.querySelector('[data-pw-step]:not([hidden])'); return c ? c.dataset.pwStep : null; }
        function nextAfter(t) {
            var i = steps.indexOf(stepOf(t));
            var n = steps[i + 1];
            return n && n.dataset.pwStep !== 'pay' ? n.dataset.pwStep : null;
        }

        pw.addEventListener('click', function (e) {
            var pick = e.target.closest('[data-pw-pick]');
            if (pick) {
                chosen = pick.dataset.pwPick;
                var up = nextAfter(chosen);
                if (up) { trail.push(currentName()); show(up); } else { finish(); }
                return;
            }
            if (e.target.closest('[data-pw-keep]')) {
                // Keep the plan below this offer.
                var i = steps.indexOf(e.target.closest('[data-pw-step]'));
                chosen = steps[Math.max(0, i - 1)].dataset.pwStep;
                finish();
                return;
            }
            if (e.target.closest('[data-pw-back]')) {
                var prev = trail.pop();
                if (prev) {
                    show(prev, true);
                    var ps = stepOf(prev);
                    var j = steps.indexOf(ps);
                    chosen = j > 0 ? steps[j - 1].dataset.pwStep : pw.dataset.start;
                }
                return;
            }
            var arrow = e.target.closest('[data-pw-dir]');
            if (arrow) {
                var track = arrow.parentElement.querySelector('[data-pw-track]');
                var card = track.querySelector('.pw-card');
                track.scrollBy({ left: (card ? card.offsetWidth + 12 : 240) * parseInt(arrow.dataset.pwDir, 10), behavior: 'smooth' });
            }
        });
        // Let a page reopen the wizard (the signup's "Change plan").
        pw.addEventListener('anee:plan-reopen', function () { trail = []; chosen = pw.dataset.start; show(pw.dataset.start, true); });

        function sync(scope) {
            [].forEach.call((scope || pw).querySelectorAll('[data-pw-slider]'), function (sl) {
                var track = sl.querySelector('[data-pw-track]');
                var dots = sl.querySelectorAll('.pw-dots i');
                var max = track.scrollWidth - track.clientWidth - 4;
                sl.querySelector('.pw-prev').disabled = track.scrollLeft <= 4;
                sl.querySelector('.pw-next').disabled = track.scrollLeft >= max;
                var card = track.querySelector('.pw-card');
                var w = card ? card.offsetWidth + 12 : 1;
                var at = Math.round(track.scrollLeft / w);
                if (track.scrollLeft >= max) at = dots.length - 1;
                [].forEach.call(dots, function (d, k) { d.classList.toggle('is-on', k === at); });
            });
        }
        [].forEach.call(pw.querySelectorAll('[data-pw-track]'), function (track) {
            track.addEventListener('scroll', function () { sync(track.parentElement.parentElement); }, { passive: true });
            // A mouse drags the cards too; a finger swipes them natively.
            var down = false, x0 = 0, s0 = 0, moved = false;
            track.addEventListener('pointerdown', function (e) { if (e.pointerType !== 'mouse') return; down = true; moved = false; x0 = e.clientX; s0 = track.scrollLeft; });
            window.addEventListener('pointermove', function (e) { if (!down) return; var dx = e.clientX - x0; if (Math.abs(dx) > 4) { moved = true; track.classList.add('is-drag'); } track.scrollLeft = s0 - dx; });
            window.addEventListener('pointerup', function () { if (!down) return; down = false; track.classList.remove('is-drag'); });
            track.addEventListener('click', function (e) { if (moved) { e.preventDefault(); e.stopPropagation(); moved = false; } }, true);
            track.addEventListener('keydown', function (e) {
                if (e.key === 'ArrowRight' || e.key === 'ArrowLeft') { e.preventDefault(); track.scrollBy({ left: (e.key === 'ArrowRight' ? 1 : -1) * 240, behavior: 'smooth' }); }
            });
        });
        window.addEventListener('resize', function () { sync(); });
        document.addEventListener('anee:offer-over', function () { pw.classList.add('pw-over'); });
        sync();
    }
    function boot() { [].forEach.call(document.querySelectorAll('[data-pw]'), function (pw) { if (!pw.__pw) { pw.__pw = 1; wire(pw); } }); }
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', boot); else boot();
})();
</script>
@endonce
