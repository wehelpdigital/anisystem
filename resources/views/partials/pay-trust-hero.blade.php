{{-- How to pay, on a dark hero (2026-12-15, the owner: "below the paid by the month, tagalog and english, etc. add the
     icons of gcash, bank, paypal, secured payment"). One row under the hero's ticks: Secure payment, the GCash and
     PayPal logos on white, Banks accepted, and the refund guarantee under them. The light version for cards is partials/pay-trust.
     @include('partials.pay-trust-hero', ['delay' => '.28s']) --}}
<div class="ptx animate-fade-up" style="animation-delay: {{ $delay ?? '.28s' }}">
    <span class="ptx-sec">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linejoin="round" d="M12 2.8l7.5 3v5.6c0 4.6-3.1 8.4-7.5 9.8-4.4-1.4-7.5-5.2-7.5-9.8V5.8z"/><path stroke-linecap="round" stroke-linejoin="round" d="M8.8 12.2l2.2 2.2 4.2-4.4"/></svg>
        Secure payment
    </span>
    <ul class="ptx-row" aria-label="Ways to pay">
        <li class="ptx-logo"><img src="{{ asset('images/pay/gcash.svg') }}" alt="GCash" width="88" height="21" loading="lazy"></li>
        <li class="ptx-logo"><img src="{{ asset('images/pay/paypal.svg') }}" alt="PayPal" width="79" height="21" loading="lazy"></li>
        <li class="ptx-chip">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M3 9.5L12 4l9 5.5M5 10v7m4.7-7v7m4.6-7v7M19 10v7M3.5 20h17"/></svg>
            Banks accepted
        </li>
    </ul>
    {{-- The refund guarantee under them (the owner, same day: "below the secure payment add a refund guarantee"), in the
         words of the Terms' Refunds section. --}}
    <p class="ptx-ref">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M4.2 13.5A8 8 0 1 0 6 6.4"/><path stroke-linecap="round" stroke-linejoin="round" d="M5.6 2.8v3.9h3.9"/><path stroke-linecap="round" stroke-linejoin="round" d="M9 12.4l2.1 2.1 4-4.2"/></svg>
        <span><b>Refund guarantee.</b> Money back if we cannot turn on your plan. <a href="{{ url('/legal/terms') }}#refunds">How refunds work</a></span>
    </p>
</div>
@once
<style>
    .ptx { display: flex; flex-wrap: wrap; align-items: center; gap: .5rem; margin-top: 1rem; }
    .ptx-row { display: flex; flex-wrap: wrap; align-items: center; gap: .5rem; margin: 0; padding: 0; list-style: none; }
    .ptx-sec, .ptx-row li { display: inline-flex; align-items: center; gap: .4rem; height: 2.1rem; padding: 0 .75rem; border-radius: .7rem;
        transition: transform .2s ease, box-shadow .2s ease, background .2s ease; }
    .ptx-sec, .ptx-chip { font-size: .8rem; font-weight: 800; color: #eef5e6; background: rgb(255 255 255 / .1); box-shadow: inset 0 0 0 1px rgb(255 255 255 / .22); backdrop-filter: blur(6px); }
    .ptx-sec { padding-left: .55rem; }
    .ptx-sec svg { width: 1.2rem; height: 1.2rem; color: #a8cc7e; }
    .ptx-chip svg { width: 1.05rem; height: 1.05rem; color: #a8cc7e; }
    .ptx-logo { background: #fff; box-shadow: 0 8px 18px -10px rgb(0 0 0 / .6); }
    .ptx-logo img { display: block; height: 1.05rem; width: auto; aspect-ratio: 88 / 21; object-fit: contain; }
    .ptx-logo img[alt="PayPal"] { aspect-ratio: 79 / 21; }
    .ptx-row li:hover { transform: translateY(-1px); }
    .ptx-logo:hover { box-shadow: 0 10px 22px -10px rgb(0 0 0 / .7); }
    .ptx-chip:hover { background: rgb(255 255 255 / .16); }
    .ptx-ref { flex-basis: 100%; display: flex; align-items: flex-start; gap: .45rem; margin: .1rem 0 0; font-size: .82rem; line-height: 1.4; color: #dfe8d5; }
    .ptx-ref svg { flex: none; width: 1.2rem; height: 1.2rem; margin-top: -.05rem; color: #a8cc7e; }
    .ptx-ref b { color: #fff; font-weight: 800; }
    .ptx-ref a { color: #f5c518; font-weight: 700; text-decoration: underline; text-underline-offset: 2px; white-space: nowrap; }
    .ptx-ref a:hover { color: #ffd23f; }
    .has-center .ptx, .ptx.is-center { justify-content: center; }
    @media (prefers-reduced-motion: reduce) { .ptx-sec, .ptx-row li { transition: none; } }
</style>
@endonce
