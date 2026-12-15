{{-- The members' gate's card. Needs $title and $here (the path a new member comes back to), and may take $lead, $tl
     (Tagalog) and $cardId. Styles in content-gate-assets.

     Since 2026-12-15 (the owner: no free plan) the card sells the plan that opens the page: "read this for only
     PHP 195 a month", the regular price beside it while the visitor's offer clock runs (App\Support\Offer), and the
     tools that come with it, each with what it does. Four readers:
       a guest: the offer, then the signup with the page waiting (?read=);
       signed in, the email not confirmed: the link again;
       signed in with no plan: the same offer, to the plans page;
       on a plan that does not open this page (the Nutrient guides are Punla's): the upgrade to that plan. --}}
@php
    use App\Support\Plans;
    $tl = $tl ?? false;
    $cardId = $cardId ?? 'spGateCard';
    $G = \App\Support\ContentGate::class;
    $unconfirmed = $G::unconfirmed();
    $preview = $G::previewing();
    // The plan this page needs: the first plan, or the one above the member's (ContentGate::needsTier).
    $need = $G::needsTier($gateSection ?? null);
    $upgrade = ! $preview && $G::member() && $need !== Plans::ladder()[0];
    $noPlan = ! $preview && ! $unconfirmed && auth()->check() && ! $G::member();
    $offer = Plans::offer($need);
    $was = Plans::was($need);
    $on = \App\Support\Offer::active() || (auth()->check() && Plans::keepsOffer(auth()->user(), $need));
    $now = $on ? $offer : $was;
    $tools = Plans::adds($need);
    if ($unconfirmed) {
        $title = $tl ? 'Kumpirmahin ang email mo para mabasa ang buong pahina' : 'Confirm your email to read the whole page';
    }
    $go = $upgrade || $noPlan
        ? route('plans.choose', ['to' => $need])
        : route('signup') . '?read=' . urlencode($here) . ($need !== Plans::ladder()[0] ? '&to=' . $need : '');
@endphp
<div class="sp-gate-card" @if ($cardId) id="{{ $cardId }}" @endif data-gate-card
     data-track-section="content_gate" data-track-view="content_gate_view" data-track-gate_for="{{ $upgrade ? 'member' : ($unconfirmed ? 'unconfirmed' : ($noPlan ? 'no_plan' : 'guest')) }}">
    @if ($preview)
        <div class="sp-gate-as">{{ $tl ? 'Ganito ito nakikita ng bisita.' : 'This is what a guest sees.' }}
            <a href="{{ url($here) }}">{{ $tl ? 'Bumalik sa buong pahina ›' : 'Back to the full page ›' }}</a></div>
    @endif
    <div class="sp-gate-lock" aria-hidden="true"><svg fill="none" stroke="currentColor" stroke-width="2.2" viewBox="0 0 24 24"><rect x="5" y="11" width="14" height="10" rx="2"/><path stroke-linecap="round" d="M8 11V8a4 4 0 018 0v3"/></svg></div>
    <h2>{{ $title }}</h2>

    @if ($unconfirmed)
        <p>{{ $tl
            ? 'Hindi pa tapos ang pag-register mo hangga\'t hindi mo napipindot ang link na ipapadala namin sa email mo. Pindutin ito, piliin ang plan mo, at bubukas ang pahina.'
            : 'Your registration is not complete until you tap the link we email you. Tap it, choose your plan, and the page opens.' }}</p>
        <div class="sp-gate-acts">
            <form method="POST" action="{{ route('verify.mine') }}">
                @csrf
                <input type="hidden" name="read" value="{{ $here }}">
                <button type="submit" class="btn btn-accent">{{ $tl ? 'Ipadala ang link' : 'Send me the link' }}</button>
            </form>
        </div>
        <p class="sp-gate-free" aria-live="polite">{{ session('gate.sent') ?: (($tl ? 'Ipapadala sa ' : 'It goes to ') . auth()->user()->email . '.') }}</p>
    @else
        @if (! empty($lead))<p>{{ $lead }}</p>@endif
        <div class="sp-gate-price">
            <p class="sp-gate-price-t">
                @if ($upgrade)
                    {{ $tl ? 'Buksan ito sa ' . Plans::name($need) . ', ' . Plans::money($now) . ' lang kada buwan' : 'Open it with ' . Plans::name($need) . ' for only ' . Plans::money($now) . ' a month' }}
                @else
                    {{ $tl ? 'Basahin lahat sa ' . Plans::money($now) . ' lang kada buwan' : 'Read it all for only ' . Plans::money($now) . ' a month' }}
                @endif
            </p>
            @if ($on && $was > $offer)
                <p class="sp-gate-price-was">
                    <s>{{ Plans::money($was) }}</s> {{ $tl ? 'ang dating presyo' : 'regular price' }}
                    @include('partials.offer-clock', ['label' => $tl ? 'Matatapos sa' : 'Ends in'])
                </p>
            @endif
        </div>
        <p class="sp-gate-plus">{{ $upgrade
            ? ($tl ? 'Kasama ang lahat ng tool na ito:' : 'With every one of these tools:')
            : ($tl ? 'Kasama na ang mga tool na ito na tutulong sa pagplano ng iyong taniman ngayon din:' : 'Plus these tools that help you plan your cropping season right away:') }}</p>
        <ul class="sp-gate-tools">
            @foreach ($tools as $tool)
                <li>
                    <span class="sp-gate-ti"><img src="{{ $tool['icon'] }}" alt="" loading="lazy" width="28" height="28"></span>
                    <span><b>{{ $tool['name'] }}</b>@if ($tool['credits']) <em class="sp-gate-cr">{{ $tl ? 'Gumagamit ng credits' : 'Uses credits' }}</em>@endif {{ $tool['line'] }}</span>
                </li>
            @endforeach
        </ul>
        @if (collect($tools)->contains('credits', true))
            <p class="sp-gate-crnote">{{ $tl
                ? 'Hiwalay ang bayad sa credits. Ang mga tool na gumagamit ng credits ay tumatakbo sa AI credits na binibili mo kapag kailangan mo lang.'
                : Plans::CREDITS_NOTE }}</p>
        @endif
        <div class="sp-gate-acts">
            {{-- nofollow (2026-11-18): every guide's card links its own /signup?read= and /login?read= address, and
                 robots.txt shuts both, so a crawler that followed them logged thousands of "blocked" pages. --}}
            <a href="{{ $go }}" rel="nofollow" class="btn btn-accent sp-gate-go">{{ $upgrade
                ? ($tl ? 'Mag-upgrade sa ' . Plans::name($need) : 'Upgrade to ' . Plans::name($need))
                : ($tl ? 'Buksan sa ' . Plans::money($now) : 'Unlock for ' . Plans::money($now)) }}</a>
            @guest
                <a href="{{ route('login') }}?read={{ urlencode($here) }}" rel="nofollow" class="btn btn-outline">{{ $tl ? 'May account na ako' : 'I have an account' }}</a>
            @endguest
        </div>
        <p class="sp-gate-free">{{ $tl ? 'Kada buwan ang bayad, puwedeng ihinto kahit kailan. Gumagana sa kahit anong phone.' : 'Paid by the month, stop any month. Works on any phone.' }}</p>
    @endif
</div>
@once
<style>
    .sp-gate-price { margin: .9rem auto 0; display: inline-flex; flex-direction: column; align-items: center; gap: .35rem; padding: .7rem 1.1rem; border-radius: 1rem; background: #fff8e1; border: 1px solid #f5d76e; }
    .sp-gate-price-t { margin: 0 !important; font-weight: 900; font-size: 1.05rem; color: #3b2f00; }
    .sp-gate-price-was { margin: 0 !important; display: flex; flex-wrap: wrap; align-items: center; justify-content: center; gap: .45rem; font-size: .82rem; color: #6b5b2a; }
    .sp-gate-plus { margin: 1rem auto .5rem !important; font-weight: 800; color: #14210c !important; font-size: .95rem !important; }
    .sp-gate-tools { list-style: none; margin: 0 auto; padding: 0; max-width: 34rem; display: grid; gap: .5rem; text-align: left; }
    .sp-gate-tools li { display: flex; gap: .65rem; align-items: flex-start; padding: .55rem .7rem; border-radius: .85rem; background: #f6f9f1; border: 1px solid #e2ebd5; font-size: .86rem; line-height: 1.45; color: #374151; animation: spGateTool .4s cubic-bezier(.22, 1, .36, 1) both; }
    .sp-gate-tools li:nth-child(2) { animation-delay: .05s; } .sp-gate-tools li:nth-child(3) { animation-delay: .1s; } .sp-gate-tools li:nth-child(4) { animation-delay: .15s; }
    .sp-gate-tools li:nth-child(5) { animation-delay: .2s; } .sp-gate-tools li:nth-child(6) { animation-delay: .25s; } .sp-gate-tools li:nth-child(n+7) { animation-delay: .3s; }
    @keyframes spGateTool { from { opacity: 0; transform: translateY(6px); } to { opacity: 1; transform: none; } }
    .sp-gate-tools b { color: #14210c; }
    .sp-gate-ti { flex: none; width: 2rem; height: 2rem; border-radius: .6rem; background: #fff; display: grid; place-items: center; }
    .sp-gate-ti img { width: 1.3rem; height: 1.3rem; object-fit: contain; }
    .sp-gate-cr { display: inline-block; margin: 0 .2rem; font-style: normal; font-size: .68rem; font-weight: 800; color: #8a5a00; background: #fff4d6; border: 1px solid #f5dc8a; padding: 0 .45rem; border-radius: 999px; vertical-align: .1em; }
    .sp-gate-crnote { max-width: 34rem; margin: .6rem auto 0 !important; font-size: .8rem !important; color: #6b5b2a !important; line-height: 1.45; }
    .sp-gate-go { background: #f5c518 !important; color: #3b2f00 !important; border-color: #f5c518 !important; font-weight: 900; }
    .sp-gate-go:hover { background: #ffd23f !important; }
    html.dark .sp-gate-tools li { background: #0f1a0a; border-color: #23361a; color: #cbd5e1; }
    html.dark .sp-gate-cr { background: #3a2e05; border-color: #6b5410; color: #f5d77a; }
    html.dark .sp-gate-crnote { color: #e8d79c !important; }
    html.dark .sp-gate-tools b, html.dark .sp-gate-plus { color: #f3f4f6 !important; }
    html.dark .sp-gate-price { background: rgba(245, 197, 24, .12); border-color: rgba(245, 197, 24, .4); }
    html.dark .sp-gate-price-t { color: #ffe08a; }
    @media (prefers-reduced-motion: reduce) { .sp-gate-tools li { animation: none; } }
</style>
@endonce
