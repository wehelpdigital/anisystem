{{-- The offer under every call to action (2026-12-15, the owner: "put all the timers, and stuff for all CTAs in all
     sections"). The same things the heroes carry under Start now, in one stack: the slashed regular price, PROMO and the
     offer price with the clock while this visitor's offer runs (partials.promo-price), then how to pay (Secure payment,
     the GCash and PayPal logos, Banks accepted) and the refund guarantee in the words of the Terms' Refunds section.

     Its colors follow the section it sits in: inside .on-dark, on a dark background, or under light text it turns to the
     dark version by itself (ctoTone below, run as it is drawn and again when the site's dark mode changes). Say it
     outright with 'ctoTone' => 'dark'|'light'. It lines up the way the text around it does (centered under a centered
     call, on the left under a left one, and again when a phone turns); 'ctoLeft' => true or 'ctoAlign' => 'center'
     fixes it. Where the price and its clock already stand just above the button (the price box of a price section, the
     pricing hero), 'ctoPrice' => false leaves them out and keeps how to pay and the refund. Tagalog on a Tagalog page ($tl).
     @include('partials.cta-offer', ['ctoTone' => 'auto'|'dark'|'light', 'ctoLeft' => false, 'ctoAlign' => 'auto'|'center', 'ctoPrice' => true]) --}}
@php
    $coTone = in_array($ctoTone ?? 'auto', ['dark', 'light'], true) ? $ctoTone : 'auto';
    $coTl = ($tl ?? null) === true;
    $coLeft = ! empty($ctoLeft);
    $coAlignAuto = ! $coLeft && ($ctoAlign ?? 'auto') !== 'center';
    $coPrice = $ctoPrice ?? true;
@endphp
@once
<style>
    .cto { display: flex; flex-direction: column; align-items: center; gap: .8rem; margin-top: .45rem; text-align: center; }
    .cto .ppr, .cto .ppr-on { align-items: center; }
    .cto .ppr-line { justify-content: center; }
    .cto.is-left, .is-left > .cto { align-items: flex-start; text-align: left; }
    .cto.is-left .ppr, .cto.is-left .ppr-on, .is-left > .cto .ppr, .is-left > .cto .ppr-on { align-items: flex-start; }
    .cto.is-left .ppr-line, .is-left > .cto .ppr-line { justify-content: flex-start; }
    .cto.is-left .cto-pay, .is-left > .cto .cto-pay { justify-content: flex-start; }
    .cto-pay { display: flex; flex-wrap: wrap; justify-content: center; align-items: center; gap: .45rem; margin: 0; padding: 0; list-style: none; }
    .cto-pay li { display: inline-flex; align-items: center; gap: .38rem; height: 2.1rem; padding: 0 .72rem; border-radius: .7rem; background: #fff; border: 1px solid #e3e8dc;
        box-shadow: 0 1px 2px rgb(20 33 12 / .05); font-size: .78rem; font-weight: 800; color: #1f3a12; white-space: nowrap; transition: transform .2s ease, box-shadow .2s ease, background .2s ease; }
    .cto-pay li:hover { transform: translateY(-1px); box-shadow: 0 6px 14px -6px rgb(20 33 12 / .18); }
    .cto-pay svg { flex: none; width: 1.08rem; height: 1.08rem; color: #2f6b12; }
    .cto-pay .cto-sec { padding-left: .55rem; }
    .cto-pay .cto-sec svg { width: 1.2rem; height: 1.2rem; }
    /* The logo's shape is set before it loads (they load lazily), so the chip never shows empty. */
    .cto-logo img { display: block; height: 1.05rem; width: auto; aspect-ratio: 88 / 21; }
    .cto-logo img[alt="PayPal"] { aspect-ratio: 79 / 21; }
    .cto .cto-ref { position: static; display: flex; align-items: flex-start; gap: .42rem; margin: 0; max-width: 34rem; font-size: .8rem; line-height: 1.45; color: #4b5563; text-align: left; }
    .cto .cto-ref svg { flex: none; width: 1.15rem; height: 1.15rem; margin-top: -.02rem; color: #2f6b12; }
    .cto .cto-ref b { color: #14210c; font-weight: 800; }
    .cto .cto-ref a { color: #2f6b12; font-weight: 700; text-decoration: underline; text-underline-offset: 2px; white-space: nowrap; }
    .cto .cto-ref a:hover { color: #14210c; }
    /* Its own shape inside boxes that style every p, b and img they hold (a guide's call box, its side cards). */
    .cto .ppr-line { position: static; display: flex; margin: 0; font-size: 1.05rem; line-height: 1.3; color: inherit; }
    .cto .ppr-off { margin: 0; font-size: 1rem; line-height: 1.4; color: inherit; }
    .cto .ppr-now b, .cto .cto-ref b, .cto .cto-ref span { display: inline; position: static; margin: 0; font-family: inherit; line-height: inherit; }
    .cto .ppr-now b { font-size: 1.55rem; line-height: 1.1; }
    .cto .cto-ref b, .cto .cto-ref span { font-size: inherit; }
    .cto .ofc-u b { display: block; position: relative; margin: 0; font-family: inherit; font-size: 1.7rem; line-height: 1; color: #fff; }
    .cto .ofc-dark .ofc-u b { color: #3b2f00; }
    .cto .cto-logo img { width: auto; height: 1.05rem; margin: 0; border-radius: 0; object-fit: contain; box-shadow: none; }
    .cto .cto-logo img[alt="GCash"] { aspect-ratio: 88 / 21; }
    .cto .cto-logo img[alt="PayPal"] { aspect-ratio: 79 / 21; }
    .cto.is-dark .cto-pay li:not(.cto-logo) { color: #eef5e6; background: rgb(255 255 255 / .1); border-color: rgb(255 255 255 / .24); box-shadow: none; backdrop-filter: blur(6px); }
    .cto.is-dark .cto-pay li:not(.cto-logo):hover { background: rgb(255 255 255 / .16); }
    .cto.is-dark .cto-pay svg { color: #a8cc7e; }
    .cto.is-dark .cto-logo { border-color: transparent; box-shadow: 0 8px 18px -10px rgb(0 0 0 / .6); }
    .cto.is-dark .cto-ref { color: #dfe8d5; }
    .cto.is-dark .cto-ref svg { color: #a8cc7e; }
    .cto.is-dark .cto-ref b { color: #fff; }
    .cto.is-dark .cto-ref a { color: #f5c518; }
    .cto.is-dark .cto-ref a:hover { color: #ffd23f; }
    .cto.is-dark .ppr-line { color: #fff; }
    html.dark .cto:not(.is-dark) .cto-pay li:not(.cto-logo) { background: #1f2937; border-color: #374151; color: #e5e7eb; }
    html.dark .cto:not(.is-dark) .cto-pay svg, html.dark .cto:not(.is-dark) .cto-ref svg { color: #a8cc7e; }
    html.dark .cto:not(.is-dark) .cto-ref { color: #cbd5c0; }
    html.dark .cto:not(.is-dark) .cto-ref b { color: #f3f4f6; }
    html.dark .cto:not(.is-dark) .cto-ref a { color: #a8cc7e; }
    @media (max-width: 420px) { .cto-pay li { height: 2rem; padding: 0 .6rem; font-size: .74rem; } }
    @media (max-width: 380px) { .cto .ofc-u b { font-size: 1.45rem; } }
    @media (prefers-reduced-motion: reduce) { .cto-pay li { transition: none; } }
</style>
<script>
(function () {
    // Colors come back as rgb(), oklch() or color(): one pixel on a canvas turns any of them into red, green, blue, alpha.
    var px;
    function rgba(c) {
        px = px || document.createElement('canvas').getContext('2d', { willReadFrequently: true });
        px.clearRect(0, 0, 1, 1); px.fillStyle = 'rgba(0,0,0,0)'; px.fillStyle = c; px.fillRect(0, 0, 1, 1);
        return px.getImageData(0, 0, 1, 1).data;
    }
    function lum(c) { var d = rgba(c); return (.2126 * d[0] + .7152 * d[1] + .0722 * d[2]) / 255; }
    function alpha(c) { return rgba(c)[3] / 255; }
    // Which version a stack wears: the section's own word (.on-dark) first, then the first solid background behind it;
    // on a picture or a gradient (a CSS one, or a photo drawn as an <img> under the section) the color of the words
    // the design put there, its heading first.
    function lightText(scope, fallback) {
        var t = scope.querySelector('h1, h2, h3, .hp-p, p');
        if (t && t.closest('.cto')) { t = null; }
        return lum(getComputedStyle(t || fallback).color) > .6;
    }
    function darkAt(el) {
        if (el.closest('.on-dark')) { return true; }
        var sec = el.closest('section') || document.body;
        for (var n = el.parentElement; n; n = n.parentElement) {
            var cs = getComputedStyle(n);
            if (alpha(cs.backgroundColor) > .5) { return lum(cs.backgroundColor) < .45; }
            if (cs.backgroundImage && cs.backgroundImage !== 'none') { return lum(cs.color) > .6 || lightText(n, n); }
            if (n === sec) { return lightText(sec, el.parentElement || el); }
        }
        return lightText(document.body, el.parentElement || el);
    }
    window.ctoTone = function (el) {
        if (!el) { return; }
        if (el.hasAttribute('data-cto-auto')) {
            var dark = darkAt(el);
            el.classList.toggle('is-dark', dark);
            el.querySelectorAll('.ppr').forEach(function (p) { p.classList.toggle('ppr-dark', dark); p.classList.toggle('ppr-light', !dark); });
            el.querySelectorAll('.ofc').forEach(function (o) { o.classList.toggle('ofc-dark', dark); });
        }
        if (el.hasAttribute('data-cto-align')) {
            el.classList.toggle('is-left', !/center/.test(getComputedStyle(el.parentElement || el).textAlign));
        }
    };
    function all() { document.querySelectorAll('.cto[data-cto-auto], .cto[data-cto-align]').forEach(window.ctoTone); }
    document.addEventListener('DOMContentLoaded', all);
    var wait;
    window.addEventListener('resize', function () { clearTimeout(wait); wait = setTimeout(all, 150); });
    if ('MutationObserver' in window) {
        new MutationObserver(all).observe(document.documentElement, { attributes: true, attributeFilter: ['class'] });
    }
})();
</script>
@endonce
<div class="cto {{ $coTone === 'dark' ? 'is-dark' : '' }} {{ $coLeft ? 'is-left' : '' }}" @if ($coTone === 'auto') data-cto-auto @endif @if ($coAlignAuto) data-cto-align @endif>
    @if ($coPrice)
        @include('partials.promo-price', ['tone' => $coTone === 'dark' ? 'dark' : 'light'])
    @endif
    <ul class="cto-pay" aria-label="{{ $coTl ? 'Paraan ng pagbayad' : 'Ways to pay' }}">
        <li class="cto-sec">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linejoin="round" d="M12 2.8l7.5 3v5.6c0 4.6-3.1 8.4-7.5 9.8-4.4-1.4-7.5-5.2-7.5-9.8V5.8z"/><path stroke-linecap="round" stroke-linejoin="round" d="M8.8 12.2l2.2 2.2 4.2-4.4"/></svg>
            {{ $coTl ? 'Ligtas na bayad' : 'Secure payment' }}
        </li>
        <li class="cto-logo"><img src="{{ asset('images/pay/gcash.svg') }}" alt="GCash" width="88" height="21" loading="lazy"></li>
        <li class="cto-logo"><img src="{{ asset('images/pay/paypal.svg') }}" alt="PayPal" width="79" height="21" loading="lazy"></li>
        <li>
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M3 9.5L12 4l9 5.5M5 10v7m4.7-7v7m4.6-7v7M19 10v7M3.5 20h17"/></svg>
            {{ $coTl ? 'Tinatanggap ang bangko' : 'Banks accepted' }}
        </li>
    </ul>
    <p class="cto-ref">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M4.2 13.5A8 8 0 1 0 6 6.4"/><path stroke-linecap="round" stroke-linejoin="round" d="M5.6 2.8v3.9h3.9"/><path stroke-linecap="round" stroke-linejoin="round" d="M9 12.4l2.1 2.1 4-4.2"/></svg>
        @if ($coTl)
            <span><b>Garantiyang refund.</b> Ibabalik ang bayad kung hindi namin mabuksan ang iyong plan. <a href="{{ url('/legal/terms') }}#refunds">Paano ang refund</a></span>
        @else
            <span><b>Refund guarantee.</b> Money back if we cannot turn on your plan. <a href="{{ url('/legal/terms') }}#refunds">How refunds work</a></span>
        @endif
    </p>
</div>
@if ($coTone === 'auto' || $coAlignAuto)<script>window.ctoTone(document.currentScript.previousElementSibling)</script>@endif
