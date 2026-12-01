@extends('layouts.app')

@section('title', \App\Support\Community::open() ? 'Technician\'s Blog · Community' : 'Technician\'s Blog')
@section('body-class', 'plaza-ground')
{{-- "Blog" while the Community is closed (App\Support\Community, 2026-11-24). --}}
@section('page-title', \App\Support\Community::open() ? 'Community' : 'Blog')
@section('help-key', 'community-blog')
@section('page-subtitle', 'Technician\'s Blog')

@push('head')
@include('community.partials.plaza-css')
{{-- The article band itself, so Home draws the same one. --}}
@include('community.blog.partials.card-css')
<style>
    /* THE BLOG PAGE (2026-12-01, the owner: "can you make the blog page better? meaning looking better? right now i
       don't like how it looks"). A calm head card in the dashboard's own dress (the soft green drift and the quiet
       moving frame), the search as a field in it, the topics as one tidy row, and the articles as a grid that uses
       the whole width: the newest one large, the rest as cards (card-css). */

    /* While the Community is closed there is no rail beside the page, so the page takes the whole width. */
    @media (min-width:1024px) { .plaza-shell.is-solo { grid-template-columns:minmax(0, 1fr); } }

    .blog-hero { position:relative; isolation:isolate; overflow:hidden; display:grid; grid-template-columns:minmax(0, 1fr);
        gap:.95rem; margin-bottom:.9rem; padding:1.15rem 1.15rem 1.1rem; border-radius:1.35rem;
        background-image:linear-gradient(118deg, #f2f8ec, #e2f0d2 22%, #cfe6b6 46%, #e8f4dc 66%, #dceecb 84%, #f2f8ec);
        background-size:260% 100%; animation:gradSweep 14s ease-in-out infinite alternate, blogIn .5s cubic-bezier(.22,1,.36,1) backwards; }
    .blog-hero::after { content:''; position:absolute; inset:0; z-index:2; border-radius:inherit; padding:1.5px; pointer-events:none;
        background:linear-gradient(115deg, #cfe3b8, #f0dc9c, #d6e8cd, #f0dc9c, #cfe3b8); background-size:250% 250%;
        animation:blogFrameFlow 22s ease-in-out infinite alternate; opacity:.95;
        -webkit-mask:linear-gradient(#000 0 0) content-box, linear-gradient(#000 0 0); -webkit-mask-composite:xor;
        mask:linear-gradient(#000 0 0) content-box exclude, linear-gradient(#000 0 0); }
    @keyframes blogFrameFlow { to { background-position:300% 50%; } }
    @keyframes blogIn { from { opacity:0; transform:translateY(8px); } }
    @media (min-width:768px) {
        .blog-hero { grid-template-columns:minmax(0, 1fr) minmax(16rem, 23rem); align-items:center; gap:1.5rem; padding:1.4rem 1.5rem; }
    }
    .blog-hero-in { display:flex; align-items:center; gap:.9rem; min-width:0; }
    .blog-hero-mark { flex:none; width:3.2rem; height:3.2rem; border-radius:1rem; display:grid; place-items:center;
        color:#3d6823; background:rgb(255 255 255 / .75); box-shadow:0 10px 22px -16px rgb(40 70 15 / .7); }
    .blog-hero-mark svg { width:1.65rem; height:1.65rem; }
    .blog-hero h1 { font-family:var(--font-heading); font-size:1.35rem; font-weight:800; line-height:1.2; color:#1f3a10; }
    .blog-hero-line { margin-top:.15rem; font-size:.83rem; line-height:1.45; color:#4c6b33; }
    .blog-hero-facts { display:flex; flex-wrap:wrap; align-items:center; margin-top:.4rem; font-size:.72rem; font-weight:700; color:#5b7a44; }
    .blog-hero-facts > span + span::before { content:''; display:inline-block; width:3px; height:3px; margin:0 .5rem; vertical-align:middle;
        border-radius:999px; background:currentColor; opacity:.6; }
    .blog-hero-facts b { font-weight:800; color:#2d5016; }
    /* On a narrow phone the facts keep to one line: the topics are counted on their own row just under. */
    @media (max-width:479.98px) { .blog-hero-facts .bh-topics { display:none; } }
    /* The search, as a field: a tap opens the search window (the community's way for every errand). */
    .blog-find { display:flex; align-items:center; gap:.6rem; width:100%; min-height:2.85rem; padding:.4rem .5rem .4rem 1rem;
        border-radius:999px; text-align:left; font-size:.85rem; font-weight:600; color:var(--color-gray-500);
        background:rgb(255 255 255 / .88); border:1px solid rgb(255 255 255 / .95); box-shadow:0 10px 24px -18px rgb(30 60 10 / .7);
        transition:background-color .28s cubic-bezier(.22,1,.36,1), box-shadow .28s cubic-bezier(.22,1,.36,1), transform .28s cubic-bezier(.22,1,.36,1); }
    .blog-find:hover { background:#fff; box-shadow:0 14px 28px -18px rgb(30 60 10 / .75); }
    .blog-find:active { transform:scale(.985); }
    .blog-find > svg { width:1.05rem; height:1.05rem; flex:none; color:#4a7c2a; }
    .blog-find > span { flex:1 1 auto; min-width:0; overflow:hidden; text-overflow:ellipsis; white-space:nowrap; }
    .blog-find > b { flex:none; padding:.4rem .8rem; border-radius:999px; font-size:.75rem; font-weight:800; color:#fff; background:#4a7c2a; }
    html.dark .blog-hero { background-image:linear-gradient(118deg, #18200f, #22301a 22%, #2c3f21 46%, #24331b 66%, #1d2714 84%, #18200f); }
    html.dark .blog-hero::after { opacity:.3; }
    html.dark .blog-hero-mark { color:#cfe6b8; background:rgb(0 0 0 / .25); }
    html.dark .blog-hero h1 { color:#e8efe1; }
    html.dark .blog-hero-line, html.dark .blog-hero-facts { color:#a8bd93; }
    html.dark .blog-hero-facts b { color:#cfe6b8; }
    html.dark .blog-find { color:#a8bd93; background:rgb(0 0 0 / .28); border-color:#2b3a1c; box-shadow:none; }
    html.dark .blog-find:hover { background:rgb(0 0 0 / .4); }

    /* What is being searched for, only while there is a search: how many, and the words with a cross to clear them. */
    .blog-bar { display:flex; align-items:center; gap:.5rem; margin-bottom:.8rem; animation:blogIn .35s cubic-bezier(.22,1,.36,1) backwards; }
    .blog-bar:not(:has(.bb-filter:not(.hidden))) { display:none; }
    .bb-hint { font-size:.75rem; font-weight:700; color:var(--color-gray-500); }
    .bb-filter { display:inline-flex; align-items:center; gap:.35rem; flex-shrink:1; min-width:0;
        max-width:16rem; padding:.3rem .6rem; border-radius:999px; font-size:.74rem; font-weight:800;
        background:var(--color-brand-50); color:var(--color-brand-700); border:1px solid var(--color-brand-200); }
    .bb-filter b { min-width:0; overflow:hidden; text-overflow:ellipsis; white-space:nowrap; }
    .bb-filter.hidden { display:none; }
    html.dark .bb-filter { background:rgb(61 104 35 / .25); border-color:#3f5626; color:#bfe19a; }

    /* --- The topics (the public blog's categories, newest first). A row that slides under the thumb on a phone,
       edge to edge; from 640px one row of them with "More topics" to open the rest. --- */
    .blog-cats-wrap { margin-bottom:1rem; }
    .blog-cats { display:flex; gap:.4rem; overflow-x:auto; scrollbar-width:none; -webkit-overflow-scrolling:touch;
        margin:0 calc(var(--plaza-gutter, 1rem) * -1); padding:.1rem var(--plaza-gutter, 1rem) .2rem;
        scroll-padding-inline:var(--plaza-gutter, 1rem);
        -webkit-mask-image:linear-gradient(90deg, transparent 0, #000 .75rem, #000 calc(100% - 1.5rem), transparent 100%);
        mask-image:linear-gradient(90deg, transparent 0, #000 .75rem, #000 calc(100% - 1.5rem), transparent 100%); }
    .blog-cats::-webkit-scrollbar { display:none; }
    .blog-cats-more { display:none; }
    @media (min-width:640px) {
        .blog-cats-wrap { display:flex; align-items:flex-start; gap:.5rem; }
        .blog-cats { flex:1 1 auto; min-width:0; flex-wrap:wrap; overflow:hidden; margin:0; padding:.1rem .1rem .2rem;
            max-height:2.55rem; -webkit-mask-image:none; mask-image:none;
            transition:max-height .45s cubic-bezier(.22,1,.36,1); }
        .blog-cats-more { display:inline-flex; align-items:center; gap:.3rem; flex:none; min-height:2.15rem; margin-top:.1rem; padding:.3rem .5rem .3rem .8rem;
            border-radius:999px; font-size:.75rem; font-weight:800; white-space:nowrap; color:var(--color-brand-700);
            background:transparent; border:1px dashed var(--color-brand-300);
            transition:background-color .28s cubic-bezier(.22,1,.36,1), border-color .28s cubic-bezier(.22,1,.36,1); }
        .blog-cats-more:hover { background:var(--color-brand-50); border-style:solid; }
        .blog-cats-more[hidden] { display:none; }
        .blog-cats-more svg { width:.9rem; height:.9rem; transition:transform .35s cubic-bezier(.22,1,.36,1); }
        .blog-cats-more[aria-expanded="true"] svg { transform:rotate(180deg); }
        html.dark .blog-cats-more { color:#bfe19a; border-color:#3f5626; }
        html.dark .blog-cats-more:hover { background:rgb(61 104 35 / .2); }
    }
    .blog-cat { flex:none; display:inline-flex; align-items:center; gap:.35rem; min-height:2.15rem; padding:.3rem .45rem .3rem .8rem;
        border-radius:999px; font-size:.77rem; font-weight:700; line-height:1; white-space:nowrap; cursor:pointer;
        color:var(--color-gray-700); background:var(--color-white); border:1px solid var(--color-gray-200);
        transition:background-color .28s cubic-bezier(.22,1,.36,1), border-color .28s cubic-bezier(.22,1,.36,1),
            color .28s cubic-bezier(.22,1,.36,1), transform .28s cubic-bezier(.22,1,.36,1), box-shadow .28s cubic-bezier(.22,1,.36,1); }
    .blog-cat small { min-width:1.35rem; padding:.2rem .38rem; border-radius:999px; text-align:center; font-size:.66rem; font-weight:800;
        color:var(--color-gray-500); background:var(--color-gray-100);
        transition:background-color .28s cubic-bezier(.22,1,.36,1), color .28s cubic-bezier(.22,1,.36,1); }
    .blog-cat:hover { border-color:var(--color-brand-300); color:var(--color-brand-700); }
    .blog-cat:active { transform:scale(.96); }
    .blog-cat.is-on { color:#fff; background:var(--color-brand-600); border-color:var(--color-brand-600);
        box-shadow:0 8px 18px -12px rgb(61 104 35 / .9); }
    .blog-cat.is-on small { color:#fff; background:rgb(255 255 255 / .22); }
    html.dark .blog-cat { border-color:#2b3a1c; }
    html.dark .blog-cat.is-on { color:#fff; background:#4a7c2a; border-color:#4a7c2a; }

    /* The page's own grid: two to a row on a tablet, three on a desk, the newest large (card-css, .is-feature). */
    @media (min-width:640px) { #blogGrid { grid-template-columns:repeat(2, minmax(0, 1fr)); } }
    @media (min-width:1024px) { #blogGrid { grid-template-columns:repeat(3, minmax(0, 1fr)); gap:1.1rem; } }

    /* A new set of articles rises into place instead of snapping in. */
    .blog-grid { transition:opacity .28s cubic-bezier(.22,1,.36,1); }
    .blog-grid.is-loading { opacity:.45; }
    .blog-grid.is-fresh > .blog-card { animation:blogRise .42s cubic-bezier(.22,1,.36,1) backwards; }
    .blog-grid.is-fresh > .blog-card:nth-child(2) { animation-delay:.04s; }
    .blog-grid.is-fresh > .blog-card:nth-child(3) { animation-delay:.08s; }
    .blog-grid.is-fresh > .blog-card:nth-child(4) { animation-delay:.12s; }
    .blog-grid.is-fresh > .blog-card:nth-child(5) { animation-delay:.16s; }
    .blog-grid.is-fresh > .blog-card:nth-child(n+6) { animation-delay:.2s; }
    @keyframes blogRise { from { opacity:0; transform:translateY(10px); } }
    /* Cards that arrive while scrolling rise one after another (the delay is set on each by the script). */
    .blog-grid > .blog-card.is-new { animation:blogRise .45s cubic-bezier(.22,1,.36,1) backwards; }

    /* The strip under the cards: empty while waiting, a spinner, a retry, or the end. */
    .blog-more { display:flex; justify-content:center; min-height:1px; margin-top:1.25rem; text-align:center; }
    .blog-more[data-state="none"], .blog-more[data-state="idle"] { margin-top:0; }
    .blog-more > * { display:none; }
    .blog-more[data-state="loading"] .blog-more-load,
    .blog-more[data-state="error"] .blog-more-retry,
    .blog-more[data-state="end"] .blog-more-end { display:inline-flex; animation:blogMoreIn .35s cubic-bezier(.22,1,.36,1) both; }
    @keyframes blogMoreIn { from { opacity:0; transform:translateY(6px); } }
    .blog-more-load { align-items:center; gap:.6rem; padding:.55rem 1rem; border-radius:999px; font-size:.8rem; font-weight:700;
        color:var(--color-gray-500); background:var(--color-white); border:1px solid var(--color-gray-200); }
    .blog-more-spin { width:1.05rem; height:1.05rem; border-radius:999px; border:2.4px solid var(--color-brand-100);
        border-top-color:var(--color-brand-600); animation:blogSpin .8s linear infinite; }
    @keyframes blogSpin { to { transform:rotate(360deg); } }
    .blog-more-retry { align-items:center; min-height:2.5rem; padding:.5rem 1.1rem; border-radius:999px; font-size:.82rem; font-weight:800; cursor:pointer;
        color:#b45309; background:#fff8ec; border:1px solid #f3dcae; transition:transform .28s cubic-bezier(.22,1,.36,1); }
    .blog-more-retry:active { transform:scale(.97); }
    .blog-more-end { flex-direction:column; align-items:center; gap:.6rem; font-size:.8rem; font-weight:600; color:var(--color-gray-500); }
    .blog-more-top { display:inline-flex; align-items:center; gap:.4rem; min-height:2.4rem; padding:.45rem 1rem; border-radius:999px; font-size:.8rem; font-weight:800;
        cursor:pointer; color:var(--color-brand-700); background:var(--color-brand-50); border:1px solid var(--color-brand-100);
        transition:background-color .28s cubic-bezier(.22,1,.36,1), transform .28s cubic-bezier(.22,1,.36,1); }
    .blog-more-top:hover { background:var(--color-brand-100); }
    .blog-more-top:active { transform:scale(.97); }
    .blog-more-top svg { width:.95rem; height:.95rem; }
    html.dark .blog-more-load { color:#a8bd93; background:#151b12; border-color:#2b3a1c; }
    html.dark .blog-more-spin { border-color:#2f4420; border-top-color:#86b556; }
    html.dark .blog-more-retry { color:#f5c77a; background:#241d10; border-color:#5c4a24; }
    html.dark .blog-more-end { color:#93a684; }
    html.dark .blog-more-top { color:#bfe19a; background:rgb(61 104 35 / .25); border-color:#3f5626; }
    @media (prefers-reduced-motion: reduce) {
        .blog-grid > .blog-card.is-new, .blog-more > * { animation:none !important; }
        .blog-more-spin { animation-duration:2.4s; }
        .blog-more-retry, .blog-more-top { transition:none; }
    }
    @media (prefers-reduced-motion: reduce) {
        .blog-hero, .blog-hero::after, .blog-bar { animation:none; }
        .blog-cat, .blog-cat small, .blog-grid, .blog-find, .blog-cats, .blog-cats-more, .blog-cats-more svg { transition:none; }
        .blog-grid.is-fresh > .blog-card { animation:none; }
    }
    html.sm-still .blog-hero, html.sm-still .blog-hero::after { animation:none; }
</style>
@endpush

@push('scripts')
<script>
(() => {
    const grid = document.getElementById('blogGrid');
    const findEl = document.getElementById('blogFind');
    if (!grid || !findEl) return;
    const note = document.getElementById('blogFindNote');
    const none = document.getElementById('blogNone');
    const moreEl = document.getElementById('blogMore');
    const chip = document.getElementById('blogFilterChip');
    const cats = document.getElementById('blogCats');
    const hint = document.getElementById('blogBarHint');
    const URL_BASE = @json(route('community.blog'));
    let query = findEl.value.trim();
    let cat = cats?.querySelector('.blog-cat.is-on')?.dataset.cat || '';
    let asked = 0;
    // The list grows as the reader scrolls: the next page to ask for (null at the end), and how many came so far.
    let nextPage = parseInt(moreEl?.dataset.next || '', 10) || null;
    let pagesIn = 1;
    let busy = false;
    let total = @json($posts->total());
    const rowsUrl = (page) => URL_BASE + '?rows=1' + (page > 1 ? '&page=' + page : '')
        + (query ? '&q=' + encodeURIComponent(query) : '') + (cat ? '&cat=' + encodeURIComponent(cat) : '');
    function setMore(state) {
        if (!moreEl) return;
        if (state === 'end') {
            const end = document.getElementById('blogMoreEnd');
            if (end) end.textContent = query || cat
                ? 'That is all ' + total + ' ' + (total === 1 ? 'article' : 'articles') + ' here.'
                : 'That is every article, all ' + total + ' of them.';
        }
        moreEl.dataset.state = state;
    }

    function say(count, total) {
        if (note) {
            if (!query) { note.hidden = true; note.textContent = ''; }
            else {
                note.hidden = false;
                note.innerHTML = count
                    ? total + ' ' + (total === 1 ? 'article' : 'articles') + ' matching <b></b>.'
                    : 'Walang tugma sa <b></b>.';
                // Typed words go in as text, never as markup.
                note.querySelector('b').textContent = '\u201c' + query + '\u201d';
            }
        }
        if (chip) {
            chip.classList.toggle('hidden', !query);
            if (query) chip.querySelector('b').textContent = '\u201c' + query + '\u201d';
        }
    }

    // The words and the category travel together: a search inside Fertilizer stays in Fertilizer.
    async function load() {
        const mine = ++asked;
        try {
            const url = new window.URL(window.location.href);
            if (query) url.searchParams.set('q', query); else url.searchParams.delete('q');
            if (cat) url.searchParams.set('cat', cat); else url.searchParams.delete('cat');
            url.searchParams.delete('page');
            history.replaceState(null, '', url);
        } catch (_) { /* an address bar that will not be written is not a failure */ }
        grid.classList.add('is-loading');
        try {
            const res = await fetch(rowsUrl(1), {
                headers: { Accept: 'application/json' }, credentials: 'same-origin',
            });
            if (!res.ok) throw new Error('HTTP ' + res.status);
            const d = (await res.json()).data || {};
            if (mine !== asked) return;   // a newer tap already asked
            grid.classList.remove('is-fresh');
            grid.innerHTML = d.html || '';
            void grid.offsetWidth;        // so the rise starts over
            grid.classList.add('is-fresh');
            window.blogCovers?.();   // the fresh cards bring fresh sliders
            const count = grid.children.length;
            if (none) none.hidden = count > 0;
            // The scroll starts over with this answer: its own next page, its own end.
            total = d.total || 0;
            nextPage = d.nextPage || null;
            pagesIn = 1;
            setMore(nextPage ? 'idle' : 'none');
            if (hint) hint.textContent = total + ' ' + (total === 1 ? 'article' : 'articles');
            say(count, total);
        } catch (_) {
            window.toast?.('Could not load the articles just now.', 'error');
        } finally {
            if (mine === asked) { grid.classList.remove('is-loading'); requestAnimationFrame(nearEnd); }
        }
    }

    // The next twelve, added under the ones already there. A search or a topic tapped meanwhile wins: what this
    // brings back is dropped if the list has been asked for again since.
    function loadMore() {
        if (busy) return busy;            // one at a time; a second ask waits on the first
        if (!nextPage || !moreEl) return Promise.resolve();
        busy = bringMore().finally(() => { busy = false; requestAnimationFrame(nearEnd); });
        return busy;
    }
    async function bringMore() {
        const mine = asked;
        setMore('loading');
        try {
            const res = await fetch(rowsUrl(nextPage), { headers: { Accept: 'application/json' }, credentials: 'same-origin' });
            if (!res.ok) throw new Error('HTTP ' + res.status);
            const d = (await res.json()).data || {};
            if (mine !== asked) return;
            const tpl = document.createElement('template');
            tpl.innerHTML = d.html || '';
            const cards = [...tpl.content.children];
            cards.forEach((c, i) => { c.classList.add('is-new'); c.style.animationDelay = (Math.min(i, 6) * 0.05) + 's'; });
            grid.append(...cards);
            window.blogCovers?.();   // the new cards' cover sliders
            pagesIn++;
            total = d.total || total;
            nextPage = d.nextPage || null;
            setMore(nextPage ? 'idle' : (pagesIn > 1 ? 'end' : 'none'));
        } catch (_) {
            if (mine === asked) setMore('error');
        }
    }
    // Ask early, a screen or so before the end, so the reader rarely sees the spinner. Checked again after each
    // answer, because a tall screen can still be showing the strip when the new cards are in.
    function nearEnd() {
        if (!moreEl || moreEl.dataset.state !== 'idle' || !nextPage) return;
        if (moreEl.getBoundingClientRect().top < window.innerHeight + 700) loadMore();
    }
    if (moreEl) {
        if ('IntersectionObserver' in window) {
            new IntersectionObserver((entries) => { if (entries.some((en) => en.isIntersecting)) nearEnd(); },
                { rootMargin: '0px 0px 700px 0px' }).observe(moreEl);
        } else {
            window.addEventListener('scroll', nearEnd, { passive: true });
        }
        document.getElementById('blogMoreRetry')?.addEventListener('click', () => { setMore('idle'); loadMore(); });
        document.getElementById('blogMoreTop')?.addEventListener('click', () => {
            window.scrollTo({ top: 0, behavior: window.matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth' });
        });
        // An old link to ?page=3 shows that page and scrolls on from it; the address drops the number, so a reload
        // starts at the newest.
        try {
            const url = new window.URL(window.location.href);
            if (url.searchParams.has('page')) { url.searchParams.delete('page'); history.replaceState(null, '', url); }
        } catch (_) {}

        // Back from an article to the same place: opening one remembers how far down the list was, and coming back
        // within half an hour (same search, same topic) brings those cards back and scrolls to the spot.
        const KEEP = 'blogListAt';
        grid.addEventListener('click', (e) => {
            if (!e.target.closest('a.blog-card') || e.defaultPrevented) return;
            try { sessionStorage.setItem(KEEP, JSON.stringify({ q: query, cat, pages: pagesIn, y: Math.round(window.scrollY), t: Date.now() })); } catch (_) {}
        });
        (async () => {
            let s = null;
            try { s = JSON.parse(sessionStorage.getItem(KEEP) || 'null'); sessionStorage.removeItem(KEEP); } catch (_) {}
            if (!s || Date.now() - (s.t || 0) > 30 * 60 * 1000 || (s.q || '') !== query || (s.cat || '') !== cat) return;
            const want = Math.min(10, parseInt(s.pages, 10) || 1);
            for (let guard = 0; pagesIn < want && nextPage && guard < 12; guard++) {
                await loadMore();
                if (moreEl.dataset.state === 'error') break;
            }
            if (s.y > 0) window.scrollTo(0, s.y);
        })();
    }
    function search(q) { query = q; load(); }

    cats?.addEventListener('click', (e) => {
        const b = e.target.closest('.blog-cat');
        if (!b || (b.dataset.cat || '') === cat) return;
        cat = b.dataset.cat || '';
        cats.querySelectorAll('.blog-cat').forEach((x) => {
            const on = x === b;
            x.classList.toggle('is-on', on);
            x.setAttribute('aria-pressed', on ? 'true' : 'false');
        });
        b.scrollIntoView({ block: 'nearest', inline: 'nearest', behavior: window.matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth' });
        load();
    });

    window.plazaLiveSearch?.(findEl, search);

    // The topics fold to one row from 640px; "More topics" opens the rest and closes them again.
    (() => {
        const more = document.getElementById('blogCatsMore');
        if (!cats || !more) return;
        const wide = window.matchMedia('(min-width: 640px)');
        let open = false;
        const label = more.querySelector('span');
        const fit = () => {
            if (!wide.matches) { more.hidden = true; cats.style.maxHeight = ''; return; }
            if (open) { cats.style.maxHeight = cats.scrollHeight + 'px'; more.hidden = false; return; }
            cats.style.maxHeight = '';
            more.hidden = cats.scrollHeight <= cats.clientHeight + 4;
        };
        const set = (on) => {
            open = on;
            more.setAttribute('aria-expanded', on ? 'true' : 'false');
            if (label) label.textContent = on ? 'Fewer topics' : 'More topics';
            fit();
        };
        more.addEventListener('click', () => set(!open));
        // A topic picked from a folded row (a link with ?cat=) opens the rows so it can be seen.
        const on = cats.querySelector('.blog-cat.is-on');
        if (wide.matches && on && on.getBoundingClientRect().top - cats.getBoundingClientRect().top >= cats.clientHeight) {
            cats.style.transition = 'none';
            set(true);
            void cats.offsetHeight;
            cats.style.transition = '';
        } else {
            fit();
        }
        let t = null;
        window.addEventListener('resize', () => { clearTimeout(t); t = setTimeout(fit, 120); });
    })();
    document.getElementById('blogSearchBtn')?.addEventListener('click', () => {
        window.openSheet?.('blogSearchSheet');
        // No `always`: the phone keypad should wait for a tap on the field.
        window.smFocus?.(findEl, { delay: 140 });
    });
    chip?.addEventListener('click', () => {
        findEl.value = '';
        findEl.dispatchEvent(new Event('input', { bubbles: true }));
    });
    if (query) say(grid.children.length, grid.children.length);
})();

/* The covers drift and can be pushed.
 *
 * Each card with more than one cover crossfades through them on its own
 * randomly-set clock — the wall of cards never flips in unison — and a
 * horizontal drag slides to the next or previous one with the direction
 * the thumb gave it. A drag is not a tap: the card is a link, and the
 * click that ends a swipe is swallowed so the reader stays on the list. */
(function () {
    function bind(box) {
        if (box.__covers) return;
        box.__covers = true;
        const imgs = [...box.querySelectorAll('.bc-img')];
        if (imgs.length < 2) return;
        let idx = 0, timer = null, swiped = false;
        function show(next, dir) {
            if (next === idx) return;
            const cur = imgs[idx], nxt = imgs[next];
            imgs.forEach((im) => im.classList.remove('bc-out-l', 'bc-out-r', 'bc-prep-l', 'bc-prep-r'));
            if (dir) {
                nxt.classList.add(dir === 'l' ? 'bc-prep-r' : 'bc-prep-l');
                void nxt.offsetWidth;              // the start position must be seen
                cur.classList.add(dir === 'l' ? 'bc-out-l' : 'bc-out-r');
            }
            cur.classList.remove('is-on');
            nxt.classList.remove('bc-prep-l', 'bc-prep-r');
            nxt.classList.add('is-on');
            idx = next;
        }
        function arm() {
            clearTimeout(timer);
            timer = setTimeout(() => { show((idx + 1) % imgs.length); arm(); }, 4200 + Math.random() * 3600);
        }
        arm();
        let x0 = null, y0 = null;
        box.addEventListener('pointerdown', (e) => { x0 = e.clientX; y0 = e.clientY; });
        box.addEventListener('pointerup', (e) => {
            if (x0 === null) return;
            const dx = e.clientX - x0, dy = e.clientY - y0;
            x0 = null;
            if (Math.abs(dx) > 36 && Math.abs(dx) > Math.abs(dy) * 1.4) {
                swiped = true;
                show(dx < 0 ? (idx + 1) % imgs.length : (idx - 1 + imgs.length) % imgs.length, dx < 0 ? 'l' : 'r');
                arm();
            }
        });
        box.closest('a')?.addEventListener('click', (e) => {
            if (swiped) { e.preventDefault(); swiped = false; }
        });
    }
    window.blogCovers = () => document.querySelectorAll('.blog-cover[data-covers]').forEach(bind);
    window.blogCovers();
})();
</script>
@endpush

@section('content')
{{-- The Community's sections, only while it is open (App\Support\Community, closed for now since 2026-11-24). --}}
@if (\App\Support\Community::open())
@include('community.partials.nav', ['active' => 'blog'])
@endif

{{-- Two columns on a wide screen: the page, and its rail (the wall, your chats, the rooms). While the Community is
     closed there is no rail, and the page takes the whole width (.is-solo). --}}
@php
    $blogRail = \App\Support\WorkerContext::canUseCommunity() && \App\Support\Community::open();
    $blogLatest = $posts->first();
@endphp
<div class="plaza-shell{{ $blogRail ? '' : ' is-solo' }}">
<div class="plaza-center">
@include('partials.ad-slot', ['placement' => 'community'])

<header class="blog-hero">
    <div class="blog-hero-in">
        <span class="blog-hero-mark" aria-hidden="true">
            <svg fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24"><path d="M4 5.5A1.5 1.5 0 0 1 5.5 4H16a1.5 1.5 0 0 1 1.5 1.5V19a1.5 1.5 0 0 0 1.5 1.5H6A2 2 0 0 1 4 18.5z" fill="currentColor" fill-opacity=".14"/><path d="M17.5 8.5H19a1 1 0 0 1 1 1V19a1.5 1.5 0 0 1-3 0"/><path d="M7.5 8h6.5M7.5 11.5h6.5M7.5 15h4"/></svg>
        </span>
        <div class="min-w-0">
            <h1>Technician's Blog</h1>
            <p class="blog-hero-line">Guides, farm news and advice from the anee.io technicians.</p>
            @if ($posts->total())
                <p class="blog-hero-facts">
                    <span><b>{{ number_format($all ?? $posts->total()) }}</b>&nbsp;{{ \Illuminate\Support\Str::plural('article', $all ?? $posts->total()) }}</span>
                    @if (($cats ?? collect())->count() > 1)<span class="bh-topics"><b>{{ $cats->count() }}</b>&nbsp;topics</span>@endif
                    @if ($blogLatest && $blogLatest->publishedAt)<span>Latest {{ $blogLatest->publishedAt->diffForHumans() }}</span>@endif
                </p>
            @endif
        </div>
    </div>
    {{-- Looking for one particular article is an errand, so it opens the way every other errand in the community
         does: from the bottom, over what you were reading. --}}
    <button type="button" id="blogSearchBtn" class="blog-find" aria-label="Search the blog">
        <svg fill="none" stroke="currentColor" stroke-width="2.2" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M21 21l-4.35-4.35M17 11a6 6 0 11-12 0 6 6 0 0112 0z"/></svg>
        <span>Search articles, crops or problems</span>
        <b>Search</b>
    </button>
</header>

{{-- What is being searched for, only while there is a search. --}}
<div class="blog-bar">
    <span class="bb-hint" id="blogBarHint">{{ $posts->total() }} {{ \Illuminate\Support\Str::plural('article', $posts->total()) }}</span>
    <button type="button" class="bb-filter hidden" id="blogFilterChip" title="Clear the search">
        <b></b>
        <svg class="w-3 h-3" fill="none" stroke="currentColor" stroke-width="2.6" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M6 6l12 12M18 6L6 18"/></svg>
    </button>
</div>

@if (($cats ?? collect())->count() > 1)
    {{-- The public blog's categories, newest first; a tap narrows the list in place. --}}
    <div class="blog-cats-wrap">
        <div class="blog-cats" id="blogCats" role="group" aria-label="Show only">
            <button type="button" class="blog-cat {{ ($cat ?? '') === '' ? 'is-on' : '' }}" data-cat="" aria-pressed="{{ ($cat ?? '') === '' ? 'true' : 'false' }}">All<small>{{ number_format($all ?? $posts->total()) }}</small></button>
            @foreach ($cats as $c)
                <button type="button" class="blog-cat {{ ($cat ?? '') === $c['name'] ? 'is-on' : '' }}" data-cat="{{ $c['name'] }}" aria-pressed="{{ ($cat ?? '') === $c['name'] ? 'true' : 'false' }}">{{ $c['name'] }}<small>{{ number_format($c['n']) }}</small></button>
            @endforeach
        </div>
        <button type="button" class="blog-cats-more" id="blogCatsMore" aria-expanded="false" aria-controls="blogCats" hidden>
            <span>More topics</span>
            <svg fill="none" stroke="currentColor" stroke-width="2.4" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M6 9l6 6 6-6"/></svg>
        </button>
    </div>
@endif

<div class="sheet hidden" id="blogSearchSheet" style="--sheet-width:30rem">
    <div class="sheet-handle"></div>
    <div class="sheet-header">
        <h3 class="sheet-title">Search the blog</h3>
        <button type="button" data-sheet-close class="btn-ghost p-2 rounded-full" aria-label="Close">✕</button>
    </div>
    <div class="sheet-body" style="padding-bottom:1.1rem">
        @include('community.partials.live-search', [
            'id' => 'blogFind',
            'value' => $q ?? '',
            'placeholder' => 'Search articles…',
            'label' => 'Search the blog by title, words or author',
        ])
        <button type="button" class="btn btn-primary w-full" data-sheet-close>Show articles</button>
    </div>
</div>

@if ($posts->isEmpty() && ($q ?? '') === '')
    <div class="card p-8 text-center">
        <div class="empty-tile">📰</div>
        <p class="font-bold text-gray-900" style="font-family:var(--font-heading)">No articles yet</p>
        <p class="text-sm text-gray-500 mt-1">The team hasn't published anything yet. Check back soon.</p>
    </div>
@else
    <div class="blog-grid is-fresh" id="blogGrid">
        @include('community.blog.partials.cards', ['posts' => $posts, 'feature' => $posts->onFirstPage()])
    </div>

    <div class="card p-8 text-center" id="blogNone" hidden>
        <div class="empty-tile">🔎</div>
        <p class="font-bold text-gray-900" style="font-family:var(--font-heading)">Walang tugma</p>
        <p class="text-sm text-gray-500 mt-1">No article matches that title, text or author.</p>
    </div>

    {{-- No page numbers (2026-12-02, the owner: "instead of manual pagination can you have a scroll dynamic
         pagination"): the next twelve arrive as the reader nears the end of the list. One strip under the cards says
         what is happening: nothing while it waits, a spinner while it brings more, a retry if that failed, and a
         line at the very end. --}}
    @php $blogMoreState = $posts->hasMorePages() ? 'idle' : ($posts->currentPage() > 1 ? 'end' : 'none'); @endphp
    <div class="blog-more" id="blogMore" data-state="{{ $blogMoreState }}"
         data-next="{{ $posts->hasMorePages() ? $posts->currentPage() + 1 : '' }}" aria-live="polite">
        <span class="blog-more-load"><i class="blog-more-spin" aria-hidden="true"></i>Loading more articles</span>
        <button type="button" class="blog-more-retry" id="blogMoreRetry">Could not load more. Tap to try again</button>
        <span class="blog-more-end">
            <span id="blogMoreEnd">That is every article.</span>
            <button type="button" class="blog-more-top" id="blogMoreTop">
                <svg fill="none" stroke="currentColor" stroke-width="2.4" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M6 15l6-6 6 6"/></svg>
                Back to the top
            </button>
        </span>
    </div>
    {{-- Without scripts the numbered pages still work. --}}
    <noscript><div class="mt-6">{{ $posts->links('community.partials.blog-pagination') }}</div></noscript>
@endif
</div>{{-- /plaza-center --}}
@if ($blogRail)
    <aside class="plaza-side plaza-side-right">
        {{-- The rail is the reader's own chats and feed, which belong to their own account. --}}
        @include('community.partials.plaza-rail', ['rail' => ['posts', 'chats', 'discussions']])
    </aside>
@endif
</div>{{-- /plaza-shell --}}
@endsection
