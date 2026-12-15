{{-- How a buyer can pay, and that it is safe (2026-12-15, the owner: "add some things like secured purchase icon, gcash
     logo, and PayPal logo, and bank accepted"), with the refund guarantee under Secure payment. Under the plan wizard's buttons and on the checkout's first step.
     The GCash QR is a QR Ph code, so any bank app that scans QR pays it too. The PayPal logo always shows (the owner,
     same day: "add PayPal and remove the any qr wallet"); until PayPal is set up, the checkout shows it locked.
     @include('partials.pay-trust') --}}
<div class="ptr">
    <p class="ptr-sec">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linejoin="round" d="M12 2.8l7.5 3v5.6c0 4.6-3.1 8.4-7.5 9.8-4.4-1.4-7.5-5.2-7.5-9.8V5.8z"/><rect x="9" y="10.6" width="6" height="5" rx="1.1"/><path stroke-linecap="round" d="M10.3 10.6V9.3a1.7 1.7 0 013.4 0v1.3"/></svg>
        <span><b>Secure payment</b> Every payment is checked by our team, and your details stay private.</span>
    </p>
    {{-- The refund guarantee (2026-12-15, the owner: "below the secure payment add a refund guarantee"), in the words of
         the Terms' Refunds section (legal/terms#refunds): money back when the plan cannot be turned on, or a problem
         on our side stops it. Never a no questions asked promise unless the Terms say so. --}}
    <p class="ptr-sec ptr-ref">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M4.2 13.5A8 8 0 1 0 6 6.4"/><path stroke-linecap="round" stroke-linejoin="round" d="M5.6 2.8v3.9h3.9"/><path stroke-linecap="round" stroke-linejoin="round" d="M9 12.4l2.1 2.1 4-4.2"/></svg>
        <span><b>Refund guarantee</b> Money back if we cannot turn on your plan, or a problem on our side stops it. <a href="{{ url('/legal/terms') }}#refunds">How refunds work</a></span>
    </p>
    <ul class="ptr-row" aria-label="Ways to pay">
        <li class="ptr-logo"><img src="{{ asset('images/pay/gcash.svg') }}" alt="GCash" width="88" height="21" loading="lazy"></li>
        <li class="ptr-logo"><img src="{{ asset('images/pay/paypal.svg') }}" alt="PayPal" width="79" height="21" loading="lazy"></li>
        <li class="ptr-chip">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M3 9.5L12 4l9 5.5M5 10v7m4.7-7v7m4.6-7v7M19 10v7M3.5 20h17"/></svg>
            Banks accepted
        </li>
    </ul>
</div>
@once
<style>
    .ptr { margin-top: .9rem; padding-top: .85rem; border-top: 1px dashed #e2e6da; display: grid; gap: .6rem; justify-items: center; text-align: center; }
    .ptr-sec { display: flex; align-items: flex-start; gap: .5rem; margin: 0; max-width: 26rem; font-size: .8rem; line-height: 1.4; color: #4b5563; text-align: left; }
    .ptr-sec svg { flex: none; width: 1.5rem; height: 1.5rem; color: #2f6b12; padding: .18rem; border-radius: .5rem; background: #e9f5df; }
    .ptr-sec b { display: block; color: #14210c; font-size: .85rem; }
    .ptr-ref { margin-top: -.15rem; }
    .ptr-sec a { color: #2f6b12; font-weight: 700; text-decoration: underline; text-underline-offset: 2px; }
    .ptr-sec a:hover { color: #14210c; }
    .ptr-row { display: flex; flex-wrap: wrap; justify-content: center; align-items: center; gap: .45rem; margin: 0; padding: 0; list-style: none; }
    .ptr-row li { display: inline-flex; align-items: center; gap: .35rem; height: 2.2rem; padding: 0 .75rem; border-radius: .65rem; background: #fff; border: 1px solid #e5e7eb; box-shadow: 0 1px 2px rgba(20, 33, 12, .05); transition: transform .2s ease, box-shadow .2s ease; }
    .ptr-row li:hover { transform: translateY(-1px); box-shadow: 0 4px 10px rgba(20, 33, 12, .08); }
    .ptr-logo img { display: block; height: 1.1rem; width: auto; aspect-ratio: 88 / 21; object-fit: contain; }
    .ptr-logo img[alt="PayPal"] { aspect-ratio: 79 / 21; }
    .ptr-chip { font-size: .78rem; font-weight: 800; color: #1f3a12; }
    .ptr-chip svg { width: 1.05rem; height: 1.05rem; color: #4a7c2a; }
    html.dark .ptr { border-top-color: #2a3a22; }
    html.dark .ptr-sec { color: #cbd5c0; }
    html.dark .ptr-sec b { color: #f3f4f6; }
    html.dark .ptr-sec svg { background: #16240d; color: #a8cc7e; }
    html.dark .ptr-sec a { color: #a8cc7e; }
    html.dark .ptr-sec a:hover { color: #fff; }
    html.dark .ptr-chip { background: #1f2937; border-color: #374151; color: #e5e7eb; }
    html.dark .ptr-chip svg { color: #a8cc7e; }
    @media (prefers-reduced-motion: reduce) { .ptr-row li { transition: none; } }
</style>
@endonce
