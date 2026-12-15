{{-- How to pay, on a dark hero (2026-12-15, the owner: "below the paid by the month, tagalog and english, etc. add the
     icons of gcash, bank, paypal, secured payment"). One row under the hero's ticks: the GCash and PayPal logos on white
     and Banks accepted; under them Secure payment and Refund guarantee side by side (the owner, same day: "move the
     secure payment beside the refund guarantee, and remove this - Money back if we cannot turn on your plan. How refunds
     work"). The full refund rule stays in the Terms (legal/terms#refunds) and on the checkout (partials.pay-trust, the
     light version for cards).
     @include('partials.pay-trust-hero', ['delay' => '.28s']) --}}
<div class="ptx animate-fade-up" style="animation-delay: {{ $delay ?? '.28s' }}">
    <ul class="ptx-row" aria-label="Ways to pay">
        <li class="ptx-logo"><img src="{{ asset('images/pay/gcash.svg') }}" alt="GCash" width="88" height="21" loading="lazy"></li>
        <li class="ptx-logo"><img src="{{ asset('images/pay/paypal.svg') }}" alt="PayPal" width="79" height="21" loading="lazy"></li>
        <li class="ptx-chip">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M3 9.5L12 4l9 5.5M5 10v7m4.7-7v7m4.6-7v7M19 10v7M3.5 20h17"/></svg>
            Banks accepted
        </li>
    </ul>
    <ul class="ptx-safe" aria-label="Your payment is safe">
        <li>
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linejoin="round" d="M12 2.8l7.5 3v5.6c0 4.6-3.1 8.4-7.5 9.8-4.4-1.4-7.5-5.2-7.5-9.8V5.8z"/><path stroke-linecap="round" stroke-linejoin="round" d="M8.8 12.2l2.2 2.2 4.2-4.4"/></svg>
            Secure payment
        </li>
        <li>
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M4.2 13.5A8 8 0 1 0 6 6.4"/><path stroke-linecap="round" stroke-linejoin="round" d="M5.6 2.8v3.9h3.9"/><path stroke-linecap="round" stroke-linejoin="round" d="M9 12.4l2.1 2.1 4-4.2"/></svg>
            Refund guarantee
        </li>
    </ul>
</div>
@once
<style>
    .ptx { display: flex; flex-direction: column; align-items: flex-start; gap: .75rem; margin-top: 1rem; }
    .ptx-row, .ptx-safe { display: flex; flex-wrap: wrap; align-items: center; margin: 0; padding: 0; list-style: none; }
    .ptx-row { gap: .5rem; }
    .ptx-row li { display: inline-flex; align-items: center; gap: .4rem; height: 2.1rem; padding: 0 .75rem; border-radius: .7rem;
        transition: transform .2s ease, box-shadow .2s ease, background .2s ease; }
    .ptx-chip { font-size: .8rem; font-weight: 800; color: #eef5e6; background: rgb(255 255 255 / .1); box-shadow: inset 0 0 0 1px rgb(255 255 255 / .22); backdrop-filter: blur(6px); }
    .ptx-chip svg { width: 1.05rem; height: 1.05rem; color: #a8cc7e; }
    .ptx-logo { background: #fff; box-shadow: 0 8px 18px -10px rgb(0 0 0 / .6); }
    .ptx-logo img { display: block; height: 1.05rem; width: auto; aspect-ratio: 88 / 21; object-fit: contain; }
    .ptx-logo img[alt="PayPal"] { aspect-ratio: 79 / 21; }
    .ptx-row li:hover { transform: translateY(-1px); }
    .ptx-logo:hover { box-shadow: 0 10px 22px -10px rgb(0 0 0 / .7); }
    .ptx-chip:hover { background: rgb(255 255 255 / .16); }
    /* Secure payment and Refund guarantee: plain words with their marks, no box, so the chips above read as the ways
       to pay and this line as the promise. */
    .ptx-safe { gap: .4rem 1.2rem; margin-top: .35rem; }
    .ptx-safe li { display: inline-flex; align-items: center; gap: .42rem; font-size: .86rem; font-weight: 800; line-height: 1.2; color: #eef5e6; white-space: nowrap; }
    .ptx-safe svg { flex: none; width: 1.25rem; height: 1.25rem; color: #a8cc7e; }
    .has-center .ptx, .ptx.is-center { align-items: center; }
    .has-center .ptx-row, .has-center .ptx-safe, .ptx.is-center .ptx-row, .ptx.is-center .ptx-safe { justify-content: center; }
    @media (max-width: 420px) { .ptx-safe { column-gap: .95rem; } .ptx-safe li { font-size: .82rem; } }
    @media (prefers-reduced-motion: reduce) { .ptx-row li { transition: none; } }
</style>
@endonce
