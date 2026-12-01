{{-- The way back to the public website for somebody signed in, above a page's head card (2026-12-01, the owner:
     "above the hero image maybe have a button that says to go back to the website so that logged in users can easily
     go back to the public site"). On the dashboard only (the owner, 2026-12-01: "the back to the website should only
     be in the dashboard"). --}}
@once
<style>
    .back-site-row { display:flex; margin:0 0 .6rem; }
    .back-site { display:inline-flex; align-items:center; gap:.45rem; min-height:2.1rem; padding:.3rem .85rem .3rem .4rem; border-radius:999px;
        font-size:.76rem; font-weight:800; line-height:1; text-decoration:none; color:var(--color-gray-600);
        background:var(--color-white); border:1px solid var(--color-gray-200); box-shadow:0 8px 18px -16px rgb(16 24 8 / .7);
        animation:backSiteIn .45s cubic-bezier(.22,1,.36,1) backwards;
        transition:color .28s cubic-bezier(.22,1,.36,1), border-color .28s cubic-bezier(.22,1,.36,1), box-shadow .28s cubic-bezier(.22,1,.36,1); }
    .back-site:hover { color:var(--color-brand-700); border-color:var(--color-brand-300); box-shadow:0 10px 22px -16px rgb(16 24 8 / .75); }
    .back-site-ic { width:1.45rem; height:1.45rem; flex:none; display:grid; place-items:center; border-radius:999px;
        color:var(--color-brand-700); background:var(--color-brand-50);
        transition:transform .3s cubic-bezier(.22,1,.36,1); }
    .back-site-ic svg { width:.85rem; height:.85rem; }
    .back-site:hover .back-site-ic { transform:translateX(-2px); }
    .back-site-globe { width:.95rem; height:.95rem; flex:none; opacity:.55; }
    html.dark .back-site { border-color:#2b3a1c; box-shadow:none; }
    html.dark .back-site-ic { color:#bfe19a; background:rgb(61 104 35 / .25); }
    @keyframes backSiteIn { from { opacity:0; transform:translateY(-4px); } }
    @media (prefers-reduced-motion: reduce) { .back-site, .back-site-ic { animation:none; transition:none; } }
</style>
@endonce
<div class="back-site-row">
    <a href="{{ url('/') }}" class="back-site">
        <span class="back-site-ic" aria-hidden="true"><svg fill="none" stroke="currentColor" stroke-width="2.6" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M15 18l-6-6 6-6"/></svg></span>
        Back to the website
        <svg class="back-site-globe" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path stroke-linecap="round" d="M3 12h18M12 3c2.5 2.6 3.8 5.6 3.8 9s-1.3 6.4-3.8 9c-2.5-2.6-3.8-5.6-3.8-9S9.5 5.6 12 3z"/></svg>
    </a>
</div>
