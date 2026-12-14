/*
 * THE NEWSLETTER MODULE'S SCREEN (2026-10-17). One file, two homes: anee.io's
 * admin panel and the mother app's AniSystem > Newsletter, each mounting it on
 * an element and pointing it at its own door to the same API:
 *
 *   NLK.mount(el, { api: '/admin/newsletter/api/', csrf: '...', userEmail: '...' })
 *
 * The screen: today's plan (which group gets which email), the three lines by
 * priority with drag to order, the block builder with a live preview, the one
 * design every email wears, the people on each list, and the history of what
 * went. Nothing here sends to subscribers: the scheduler does that.
 */
(function () {
    'use strict';
    if (window.NLK) return;
    const NLK = (window.NLK = {});

    let C = {};
    let root = null;
    /* The builder, the sheets, the menus and the toasts open in a box on the
       page body, not inside the host page (2026-10-16, the owner: "no back
       button" in the mother app). Inside it, the mother's fixed header and
       sidebar sat above the full screen builder and covered its top bar. */
    let portal = null;
    let openLayers = 0;
    const S = { boot: null, tab: 'high', scope: 'line', q: '', rows: [], loading: false, seq: 0, mode: 'funnel' };
    try { const m = localStorage.getItem('nlk.mode'); S.mode = m === 'emails' || m === 'onboard' ? m : 'funnel'; } catch (e) { /* private window */ }

    /* ================================================================ utils */

    const h = (s) => String(s == null ? '' : s).replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
    const strip = (s) => String(s || '').replace(/<[^>]*>/g, ' ').replace(/&nbsp;/g, ' ').replace(/&amp;/g, '&').replace(/\s+/g, ' ').trim();
    const $ = (sel, el) => (el || root).querySelector(sel);
    const $$ = (sel, el) => Array.from((el || root).querySelectorAll(sel));
    const uid = () => Math.random().toString(36).slice(2, 10);
    const clone = (o) => JSON.parse(JSON.stringify(o));
    const debounce = (fn, ms) => { let t; return (...a) => { clearTimeout(t); t = setTimeout(() => fn(...a), ms); }; };
    /* Each app's own dark switch: html.dark on anee.io, data-bs-theme on the mother app. */
    const appDark = () => document.documentElement.classList.contains('dark') || !!document.querySelector('[data-bs-theme="dark"]');
    function el(html) { const t = document.createElement('template'); t.innerHTML = html.trim(); return t.content.firstElementChild; }

    async function call(path, opts = {}) {
        const init = { method: opts.method || (opts.body || opts.form ? 'POST' : 'GET'), headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin' };
        if (C.csrf) init.headers['X-CSRF-TOKEN'] = C.csrf;
        if (opts.form) init.body = opts.form;
        else if (opts.body) { init.headers['Content-Type'] = 'application/json'; init.body = JSON.stringify(opts.body); }
        let res, data;
        try {
            res = await fetch(C.api + path, init);
        } catch (e) {
            throw new Error('The server could not be reached. Check the connection and try again.');
        }
        try { data = await res.json(); } catch (e) { data = null; }
        if (!res.ok || !data || data.success === false) {
            const msg = (data && (data.message || (data.errors && Object.values(data.errors)[0]))) || ('The server answered ' + res.status + '.');
            throw new Error(Array.isArray(msg) ? msg[0] : msg);
        }
        return data;
    }

    function toast(msg, bad) {
        let box = portal.querySelector('.nlk-toasts');
        if (!box) { box = el('<div class="nlk-toasts" aria-live="polite"></div>'); portal.appendChild(box); }
        const t = el('<div class="nlk-toast' + (bad ? ' is-bad' : '') + '"></div>');
        t.textContent = msg;
        box.appendChild(t);
        requestAnimationFrame(() => t.classList.add('is-in'));
        setTimeout(() => { t.classList.remove('is-in'); setTimeout(() => t.remove(), 320); }, bad ? 6500 : 3600);
    }

    async function busy(btn, job) {
        if (btn) btn.classList.add('is-busy');
        try { return await job(); } catch (e) { toast(e.message, true); return null; } finally { if (btn) btn.classList.remove('is-busy'); }
    }

    const MONTHS = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];
    const DAYS = ['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat'];
    function parseDay(s) { const m = String(s || '').match(/^(\d{4})-(\d{2})-(\d{2})/); return m ? new Date(+m[1], +m[2] - 1, +m[3]) : null; }
    function dayWords(s, withYear) { const d = parseDay(s); if (!d) return ''; return DAYS[d.getDay()] + ', ' + MONTHS[d.getMonth()] + ' ' + d.getDate() + (withYear ? ' ' + d.getFullYear() : ''); }
    function timeWords(s) { const m = String(s || '').match(/(\d{2}):(\d{2})/); if (!m) return ''; let hr = +m[1]; const ap = hr >= 12 ? 'PM' : 'AM'; hr = hr % 12 || 12; return hr + ':' + m[2] + ' ' + ap; }
    function whenWords(s) { return dayWords(s, true) + ' at ' + timeWords(String(s).slice(11)); }

    function loadSortable() {
        if (window.Sortable) return Promise.resolve(window.Sortable);
        if (NLK._sortable) return NLK._sortable;
        NLK._sortable = new Promise((ok, no) => {
            const s = document.createElement('script');
            s.src = 'https://cdnjs.cloudflare.com/ajax/libs/Sortable/1.15.2/Sortable.min.js';
            s.onload = () => ok(window.Sortable);
            s.onerror = () => no(new Error('The drag helper did not load.'));
            document.head.appendChild(s);
        });
        return NLK._sortable;
    }

    /* ================================================================ icons */

    const I = {
        mail: '<path d="M3 8l7.89 5.26a2 2 0 002.22 0L21 8M5 19h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z"/>',
        grip: '<path d="M9 5h.01M9 12h.01M9 19h.01M15 5h.01M15 12h.01M15 19h.01" stroke-width="3.2"/>',
        plus: '<path d="M12 5v14M5 12h14"/>',
        dots: '<path d="M5 12h.01M12 12h.01M19 12h.01" stroke-width="3.4"/>',
        send: '<path d="M22 2L11 13M22 2l-7 20-4-9-9-4 20-7z"/>',
        eye: '<path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7S2 12 2 12z"/><circle cx="12" cy="12" r="3"/>',
        copy: '<rect x="9" y="9" width="12" height="12" rx="2"/><path d="M5 15V5a2 2 0 012-2h10"/>',
        trash: '<path d="M4 7h16M10 11v6M14 11v6M5 7l1 12a2 2 0 002 2h8a2 2 0 002-2l1-12M9 7V4h6v3"/>',
        move: '<path d="M7 17L17 7M17 7H8M17 7v9"/>',
        back: '<path d="M15 19l-7-7 7-7"/>',
        close: '<path d="M6 6l12 12M18 6L6 18"/>',
        search: '<circle cx="11" cy="11" r="7"/><path d="M20 20l-3.5-3.5"/>',
        palette: '<path d="M12 3a9 9 0 100 18c1.1 0 1.6-.9 1.6-1.7 0-.6-.3-1-.6-1.4-.3-.4-.5-.7-.5-1.2 0-.9.8-1.7 1.7-1.7H16a5 5 0 005-5C21 6.4 17 3 12 3z"/><circle cx="7.5" cy="11" r="1.2"/><circle cx="10" cy="7" r="1.2"/><circle cx="15" cy="7" r="1.2"/>',
        people: '<path d="M17 20h5v-2a4 4 0 00-3-3.87M9 20H4v-2a4 4 0 013-3.87m6-1.13a4 4 0 10-4-4 4 4 0 004 4zm6 0a4 4 0 10-1.33-7.77"/>',
        clock: '<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>',
        gear: '<circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.7 1.7 0 00.3 1.8l.1.1a2 2 0 11-2.8 2.8l-.1-.1a1.7 1.7 0 00-1.8-.3 1.7 1.7 0 00-1 1.5V21a2 2 0 11-4 0v-.1a1.7 1.7 0 00-1.1-1.5 1.7 1.7 0 00-1.8.3l-.1.1a2 2 0 11-2.8-2.8l.1-.1a1.7 1.7 0 00.3-1.8 1.7 1.7 0 00-1.5-1H3a2 2 0 110-4h.1a1.7 1.7 0 001.5-1.1 1.7 1.7 0 00-.3-1.8l-.1-.1a2 2 0 112.8-2.8l.1.1a1.7 1.7 0 001.8.3H9a1.7 1.7 0 001-1.5V3a2 2 0 114 0v.1a1.7 1.7 0 001 1.5 1.7 1.7 0 001.8-.3l.1-.1a2 2 0 112.8 2.8l-.1.1a1.7 1.7 0 00-.3 1.8V9a1.7 1.7 0 001.5 1H21a2 2 0 110 4h-.1a1.7 1.7 0 00-1.5 1z"/>',
        more: '<path d="M4 6h16M4 12h16M4 18h10"/>',
        heading: '<path d="M6 4v16M18 4v16M6 12h12"/>',
        text: '<path d="M4 6h16M4 10h16M4 14h10M4 18h12"/>',
        image: '<rect x="3" y="4" width="18" height="16" rx="2"/><circle cx="9" cy="10" r="2"/><path d="M21 16l-5-5-9 9"/>',
        video: '<rect x="3" y="5" width="18" height="14" rx="3"/><path d="M10 9l5 3-5 3z"/>',
        button: '<rect x="3" y="8" width="18" height="8" rx="4"/><path d="M8 12h8"/>',
        callout: '<path d="M12 9v4M12 17h.01"/><rect x="3" y="4" width="18" height="16" rx="3"/>',
        anee: '<circle cx="12" cy="12" r="9"/><path d="M8.5 14.5s1.3 1.8 3.5 1.8 3.5-1.8 3.5-1.8M9 10h.01M15 10h.01" stroke-width="2.4"/>',
        story: '<rect x="3" y="3" width="18" height="10" rx="2"/><path d="M3 17h18M3 21h12"/>',
        pair: '<rect x="4" y="3" width="16" height="7" rx="2"/><path d="M4 12.5h16"/><rect x="4" y="15" width="16" height="6" rx="2"/>',
        quote: '<path d="M7 7h4v6H5v-2a4 4 0 012-4zM15 7h4v6h-6v-2a4 4 0 012-4zM7 13v4M15 13v4"/>',
        list: '<path d="M9 6h11M9 12h11M9 18h11M4.5 6l1 1 2-2M4.5 12l1 1 2-2M4.5 18l1 1 2-2"/>',
        divider: '<path d="M3 12h18"/><path d="M8 7h8M8 17h8" opacity=".4"/>',
        spacer: '<path d="M12 3v18M8 7l4-4 4 4M8 17l4 4 4-4"/>',
        social: '<circle cx="6" cy="12" r="2.5"/><circle cx="18" cy="6" r="2.5"/><circle cx="18" cy="18" r="2.5"/><path d="M8.2 10.9l7.6-3.8M8.2 13.1l7.6 3.8"/>',
        html: '<path d="M8 8l-4 4 4 4M16 8l4 4-4 4M14 5l-4 14"/>',
        phone: '<rect x="7" y="2" width="10" height="20" rx="2.5"/><path d="M11 18h2"/>',
        desk: '<rect x="2" y="4" width="20" height="13" rx="2"/><path d="M8 21h8M12 17v4"/>',
        down: '<path d="M6 9l6 6 6-6"/>',
        link: '<path d="M10 13a5 5 0 007.07 0l3-3a5 5 0 00-7.07-7.07l-1.5 1.5M14 11a5 5 0 00-7.07 0l-3 3a5 5 0 007.07 7.07l1.5-1.5"/>',
        upload: '<path d="M12 16V4M7 9l5-5 5 5M4 20h16"/>',
        bolt: '<path d="M13 2L4 14h7l-1 8 9-12h-7z"/>',
        news: '<path d="M4 5h13v14H6a2 2 0 01-2-2zM17 9h3v8a2 2 0 01-2 2M8 9h5M8 13h5"/>',
        cal: '<rect x="3" y="5" width="18" height="16" rx="2"/><path d="M16 3v4M8 3v4M3 11h18"/>',
        sun: '<circle cx="12" cy="12" r="4"/><path d="M12 2v2M12 20v2M4.9 4.9l1.4 1.4M17.7 17.7l1.4 1.4M2 12h2M20 12h2M4.9 19.1l1.4-1.4M17.7 6.3l1.4-1.4"/>',
        moon: '<path d="M21 12.8A9 9 0 1111.2 3a7 7 0 009.8 9.8z"/>',
        field: '<path d="M8 4c-2 0-3 1-3 3v2c0 1.5-1 3-2 3 1 0 2 1.5 2 3v2c0 2 1 3 3 3M16 4c2 0 3 1 3 3v2c0 1.5 1 3 2 3-1 0-2 1.5-2 3v2c0 2-1 3-3 3"/>',
        shield: '<path d="M12 3l8 3v6c0 4.5-3.4 8.3-8 9-4.6-.7-8-4.5-8-9V6z"/><path d="M9 12l2 2 4-4"/>',
    };
    const ic = (name, cls) => '<svg' + (cls ? ' class="' + cls + '"' : '') + ' viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' + (I[name] || '') + '</svg>';

    /* ============================================================ vocabulary */

    const PRI = {
        high: { name: 'High priority', short: 'High', line: 'Goes on the next daily send, first' },
        news: { name: 'Today\'s news', short: 'News', line: 'The farm news, only on its own day' },
        regular: { name: 'Regular', short: 'Regular', line: 'The library the funnel sends from' },
        onboard: { name: 'Old list email', short: 'Old list', line: 'Sent slowly to the old list, from its own sender' },
    };
    const STATUS = { draft: 'Draft', queued: 'In line', partial: 'Partly sent', sent: 'Sent', expired: 'Expired' };
    const SPAM_WORDS = { good: 'Looks good', fair: 'Worth a look', poor: 'Likely spam' };
    const SEG_COLOR = { all: '#64748b', nonusers: '#94a3b8', free: '#87B84C', libreplus: '#E8BE1C', solo: '#3d6b22', owner: '#2B3A1C', paid: '#7c3aed', credits: '#0891b2' };
    const TIERS = ['nonusers', 'free', 'libreplus', 'solo', 'owner'];
    const segName = (k) => ((S.boot && S.boot.segments.find((s) => s.key === k)) || { name: k }).name;
    const dot = (k) => '<span class="nlk-dot" style="background:' + (SEG_COLOR[k] || '#999') + '"></span>';

    /* ================================================================ mount */

    NLK.mount = function (target, cfg) {
        C = Object.assign({ api: '/admin/newsletter/api/', csrf: '', userEmail: '' }, cfg || {});
        if (!/\/$/.test(C.api)) C.api += '/';
        root = target;
        root.classList.add('nlk');
        portal = document.querySelector('.nlk-portal');
        if (!portal) {
            portal = document.createElement('div');
            portal.className = 'nlk nlk-portal';
            document.body.appendChild(portal);
        }
        // Link fields suggest Acumbamail's own links (filled once the boot answers).
        if (!document.getElementById('nlkLinkTags')) {
            const dl = document.createElement('datalist');
            dl.id = 'nlkLinkTags';
            portal.appendChild(dl);
        }
        if (C.framed) root.classList.add('nlk-framed');
        root.innerHTML = shell();
        wireShell();
        refresh(true);
        document.addEventListener('keydown', onKey);
        window.addEventListener('message', onFrameMessage);
    };

    function shell() {
        return '' +
            '<div class="nlk-top">' +
            '  <div class="nlk-brand"><span class="nlk-brand-ic">' + ic('mail') + '</span><div><b>Newsletter</b><small>The nurture funnel every new subscriber walks, and the email library</small></div></div>' +
            '  <span class="nlk-state" data-state></span>' +
            '  <div class="nlk-top-acts">' +
            '    <button type="button" class="nlk-btn" data-open="theme" title="The design every email wears">' + ic('palette') + '<span>Design</span></button>' +
            '    <button type="button" class="nlk-btn" data-open="people" title="Who is on each list">' + ic('people') + '<span>People</span></button>' +
            '    <button type="button" class="nlk-btn" data-open="history" title="What went out">' + ic('clock') + '<span>History</span></button>' +
            '    <button type="button" class="nlk-btn is-icon" data-open="settings" title="Settings">' + ic('gear') + '</button>' +
            '  </div>' +
            '</div>' +
            '<div class="nlk-modes" role="tablist"><span class="nlk-modes-thumb"></span><button type="button" role="tab" data-mode="funnel">' + ic('people') + '<b>Nurture funnel</b><small>Steps, people, opens and clicks</small></button><button type="button" role="tab" data-mode="emails">' + ic('mail') + '<b>Email library</b><small>Every email, the daily broadcast</small></button><button type="button" role="tab" data-mode="onboard" class="nlk-hide">' + ic('upload') + '<b>Onboard an old list</b><small>Slowly, from its own sender</small></button></div>' +
            '<div class="nlf" data-funnel></div>' +
            '<div class="nlf nlo nlk-hide" data-onboard></div>' +
            '<div data-emails-view>' +
            '<section class="nlk-today" data-today><div class="nlk-skel" style="height:220px;border-radius:0"></div></section>' +
            '<nav class="nlk-tabs" role="tablist">' +
            '  <span class="nlk-tab-thumb"></span>' +
            ['high', 'news', 'regular'].map((p) => '<button type="button" role="tab" class="nlk-tab" data-p="' + p + '"><b>' + PRI[p].short + ' <span class="nlk-n" data-n="' + p + '">0</span></b><small>' + PRI[p].line + '</small></button>').join('') +
            '</nav>' +
            '<div class="nlk-bar">' +
            '  <div class="nlk-seg" data-scope><button type="button" data-v="line" class="is-on">In line and drafts</button><button type="button" data-v="done">Sent and expired</button></div>' +
            '  <label class="nlk-search">' + ic('search') + '<input type="search" placeholder="Find an email" data-q autocomplete="off"></label>' +
            '  <button type="button" class="nlk-btn is-gold" data-new>' + ic('plus') + '<span>New email</span></button>' +
            '  <button type="button" class="nlk-btn is-icon" data-more title="More">' + ic('dots') + '</button>' +
            '</div>' +
            '<p class="nlk-hint" data-hint></p>' +
            '<div class="nlk-list" data-list></div>' +
            '</div>';
    }

    function wireShell() {
        $$('.nlk-tab').forEach((b) => b.addEventListener('click', () => setTab(b.dataset.p)));
        $$('[data-scope] button').forEach((b) => b.addEventListener('click', () => {
            S.scope = b.dataset.v;
            $$('[data-scope] button').forEach((x) => x.classList.toggle('is-on', x === b));
            loadList();
        }));
        $('[data-q]').addEventListener('input', debounce((e) => { S.q = e.target.value.trim(); loadList(); }, 300));
        $('[data-new]').addEventListener('click', () => openBuilder(null, S.tab));
        $('[data-more]').addEventListener('click', (e) => moreMenu(e.currentTarget));
        $$('[data-open]').forEach((b) => b.addEventListener('click', () => ({ theme: openTheme, people: openPeople, history: openHistory, settings: openSettings })[b.dataset.open]()));
        placeThumb();
        window.addEventListener('resize', debounce(() => { placeThumb(); placeModeThumb(); }, 100));
        $$('[data-mode]').forEach((b) => b.addEventListener('click', () => setMode(b.dataset.mode)));
        setMode(S.mode, true);
    }

    function setMode(m, first) {
        S.mode = m === 'emails' || m === 'onboard' ? m : 'funnel';
        try { localStorage.setItem('nlk.mode', S.mode); } catch (e) { /* private window */ }
        $('[data-funnel]').classList.toggle('nlk-hide', S.mode !== 'funnel');
        $('[data-emails-view]').classList.toggle('nlk-hide', S.mode !== 'emails');
        $('[data-onboard]').classList.toggle('nlk-hide', S.mode !== 'onboard');
        placeModeThumb();
        if (S.mode === 'funnel' && !first) loadFunnel(!!F.data);
        if (S.mode === 'emails') placeThumb();
        if (S.mode === 'onboard' && !first) loadOnboard(!!O.data);
    }

    function placeModeThumb() {
        const bs = $$('[data-mode]');
        const on = bs.find((b) => b.dataset.mode === S.mode) || bs[0];
        bs.forEach((b) => b.classList.toggle('is-on', b === on));
        const th = $('.nlk-modes-thumb');
        if (!on || !th) return;
        th.style.width = on.offsetWidth + 'px';
        th.style.transform = 'translateX(' + (on.offsetLeft - 5) + 'px)';
    }

    function setTab(p) {
        S.tab = p;
        placeThumb();
        loadList();
    }

    function placeThumb() {
        const tabs = $$('.nlk-tab');
        const on = tabs.find((t) => t.dataset.p === S.tab) || tabs[0];
        tabs.forEach((t) => t.classList.toggle('is-on', t === on));
        const th = $('.nlk-tab-thumb');
        if (!on || !th) return;
        th.style.width = on.offsetWidth + 'px';
        th.style.transform = 'translateX(' + (on.offsetLeft - 5) + 'px)';
    }

    async function refresh(withList) {
        try {
            const r = await call('boot');
            S.boot = r.data;
            const dl = document.getElementById('nlkLinkTags');
            if (dl) dl.innerHTML = (S.boot.mergeTags || []).filter((t) => t.kind === 'link').map((t) => '<option value="' + h(t.tag) + '">' + h(t.label) + '</option>').join('');
            paintTop();
            paintToday();
            // The old list's tab shows once its tables are there (the migration runs on deploy).
            const ob = $('[data-mode="onboard"]');
            if (ob) ob.classList.toggle('nlk-hide', !S.boot.onboard);
            if (!S.boot.onboard && S.mode === 'onboard') setMode('funnel', true);
            placeModeThumb();
            if (withList) loadList();
            if (withList && S.mode === 'funnel') loadFunnel(false);
            if (withList && S.mode === 'onboard') loadOnboard(false);
        } catch (e) {
            $('[data-today]').innerHTML = '<div class="nlk-errline" style="margin:12px">' + h(e.message) + '</div>';
        }
    }

    function paintTop() {
        const b = S.boot;
        const st = $('[data-state]');
        const on = b.settings.enabled;
        const fon = !!(b.funnel && b.funnel.enabled);
        st.className = 'nlk-state ' + (fon || on ? 'is-on' : 'is-off');
        st.innerHTML = '<i></i>' + (fon ? 'Funnel on · broadcast: holidays only' : (on ? 'Sending is on' : 'Sending is off'));
        st.title = fon ? 'Every new subscriber gets the funnel\'s emails; the daily broadcast sends only the emails bound to a day.' : (on ? 'The scheduler makes real campaigns at the daily send.' : 'Each day is planned and shown, nothing is sent. Turn it on in Settings.');
        ['high', 'news', 'regular'].forEach((p) => { const n = $('[data-n="' + p + '"]'); if (n) n.textContent = b.tabs[p] ? b.tabs[p].queued : 0; });
    }

    /* ================================================================ today */

    function paintToday() {
        const P = S.boot.plan;
        const t = P.today;
        const run = P.run;
        let chip;
        if (run && run.status === 'done') chip = ['', 'Sent today · ' + (run.campaigns || []).filter((c) => c.status === 'created').length + ' campaigns'];
        else if (run && run.status === 'failed') chip = ['is-bad', 'Did not go: ' + (run.error || 'see History')];
        else if (run && run.status === 'running') chip = ['is-warn', 'Sending now'];
        else if (run && run.status === 'dry') chip = ['is-warn', 'Planned only: sending is off'];
        else if (!P.enabled) chip = ['is-warn', 'Sending is off: this is the plan'];
        else if (!P.sendPassed) chip = ['', 'Goes at ' + P.sendAt];
        else chip = ['is-warn', 'Going out shortly'];

        const cells = TIERS.map((k) => {
            const n = t.counts[k] || 0;
            const c = t.cells[k];
            let what;
            if (n <= 0) what = '<span class="nlk-none">No one on this list yet</span>';
            else if (!c) what = '<span class="nlk-none">' + (t.taken.indexOf(k) >= 0 ? 'Already had today\'s email' : 'Nothing in line for this group') + '</span>';
            else what = '<button type="button" class="nlk-link" data-edit="' + c.emailId + '"><span class="nlk-pill pr-' + c.priority + '">' + PRI[c.priority].short + '</span><span class="nlk-t">' + h(c.title) + '</span>' + (c.via ? '<span class="nlk-pill">via ' + h(segName(c.via)) + '</span>' : '') + '</button>';
            return '<div class="nlk-cell"><div class="nlk-cell-who">' + dot(k) + '<b>' + h(segName(k)) + '</b><small>' + n + (n === 1 ? ' person' : ' people') + '</small></div><div class="nlk-cell-what">' + what + '</div></div>';
        }).join('');

        const timed = (P.timed || []).map((x) => '<span class="nlk-pill pr-high" title="' + h(x.audienceWords) + '">' + ic('clock') + h(timeWords(x.at.slice(11))) + ' ' + h(dayWords(x.at)) + '</span><button type="button" class="nlk-btn is-sm is-ghost" data-edit="' + x.id + '">' + h(x.title) + (x.status === 'draft' ? ' (draft)' : '') + '</button>').join('');
        const ahead = (P.ahead || []).map((d) => '<div class="nlk-day"><b>' + h(dayWords(d.date)) + '</b>' + (d.picks.length ? d.picks.map((p) => '<div><span class="nlk-pill pr-' + p.priority + '">' + PRI[p.priority].short + '</span><span title="' + h(p.title) + '">' + h(p.title) + '</span></div>').join('') : (d.rest ? '<em>Not a send day</em>' : '<em>Nothing in line yet</em>')) + '</div>').join('');
        const waiting = (t.waiting || []).length ? '<details class="nlk-waiting"><summary>' + t.waiting.length + ' waiting for another day</summary><ul>' + t.waiting.map((w) => '<li><b>' + h(w.title) + '</b>: ' + h(w.why) + '</li>').join('') + '</ul></details>' : '';
        const errs = run && run.campaigns ? run.campaigns.filter((c) => c.status === 'failed').map((c) => '<div class="nlk-errline">' + h(c.error || 'A campaign failed.') + '</div>').join('') : '';

        $('[data-today]').innerHTML =
            '<div class="nlk-today-head"><div class="nlk-grow"><b>Today, ' + h(dayWords(P.date)) + '</b><br><small>The daily send is at ' + h(P.sendAt) + '. Each group gets one email at most.</small></div><span class="nlk-chip-state ' + chip[0] + '">' + h(chip[1]) + '</span></div>' +
            '<div class="nlk-cells">' + cells + '</div>' +
            '<div class="nlk-today-foot">' + errs +
            (timed ? '<div class="nlk-timed"><b>At their own time</b>' + timed + '</div>' : '') +
            waiting +
            '<div><div class="nlk-timed" style="margin-bottom:6px"><b>The next days, as things stand</b></div><div class="nlk-ahead">' + ahead + '</div></div>' +
            '</div>';
        $$('[data-edit]', $('[data-today]')).forEach((b) => b.addEventListener('click', () => openBuilder(+b.dataset.edit)));
    }

    /* ================================================================= list */

    async function loadList() {
        const my = ++S.seq;
        const list = $('[data-list]');
        list.innerHTML = '<div class="nlk-skel"></div><div class="nlk-skel"></div><div class="nlk-skel"></div>';
        const hint = $('[data-hint]');
        if (S.tab === 'news' && S.boot && S.boot.settings && !S.boot.settings.newsEmails && S.scope !== 'done') {
            hint.textContent = 'The farm news is not emailed any more: the roundups go to the blog, and every funnel email shows the newest one in its news card. Turn news emails back on in the funnel\'s settings.';
        } else hint.textContent = S.scope === 'done' ? 'What already went, newest first.'
            : (S.q ? 'Showing what matches. Clear the search to drag the order.' : S.tab === 'regular' && S.boot && S.boot.funnel ? 'The regular emails are the library: the nurture funnel sends them person by person (its Steps say which day each goes). They are no longer broadcast to everyone; one bound to a date, like a holiday greeting, still goes to everyone on that date.' : PRI[S.tab].line + '. Drag the grip to change the order; a draft keeps its place but is skipped.');
        try {
            const r = await call('emails?priority=' + S.tab + '&scope=' + S.scope + '&q=' + encodeURIComponent(S.q));
            if (my !== S.seq) return;
            S.rows = r.data.rows;
            paintList();
        } catch (e) {
            if (my === S.seq) list.innerHTML = '<div class="nlk-errline">' + h(e.message) + '</div>';
        }
    }

    function paintList() {
        const list = $('[data-list]');
        if (!S.rows.length) {
            const say = S.scope === 'done' ? ['Nothing sent yet', 'Emails land here once the daily send has taken them.']
                : S.q ? ['No email matches', 'Try other words.']
                : { high: ['No high priority email', 'An important email for the next send, for everyone or for some groups only.'],
                    news: ['No news email yet', 'Each morning\'s farm news page becomes an email here by itself.'],
                    regular: ['The regular line is empty', 'Write a new one, or add the samples from the menu.'] }[S.tab];
            list.innerHTML = '<div class="nlk-empty nlk-rise"><b>' + h(say[0]) + '</b>' + h(say[1]) + (S.scope === 'line' && !S.q ? '<br><button type="button" class="nlk-btn is-gold" data-new2>' + ic('plus') + 'New email</button>' : '') + '</div>';
            const b = $('[data-new2]', list);
            if (b) b.addEventListener('click', () => openBuilder(null, S.tab));
            return;
        }
        let n = 0;
        list.innerHTML = S.rows.map((r) => rowHtml(r, ['queued', 'partial'].indexOf(r.status) >= 0 ? ++n : 0)).join('');
        list.classList.toggle('is-static', S.scope !== 'line' || !!S.q);
        $$('.nlk-row', list).forEach((row, i) => {
            row.style.animationDelay = Math.min(i, 12) * 22 + 'ms';
            row.classList.add('nlk-rise');
            wireRow(row);
        });
        checkRowsForSpam();
        if (S.scope === 'line' && !S.q) {
            loadSortable().then((Sortable) => {
                if (list._sortable) list._sortable.destroy();
                list._sortable = Sortable.create(list, {
                    handle: '.nlk-grip', animation: 220, easing: 'cubic-bezier(.22,1,.36,1)', ghostClass: 'nlk-ghost', chosenClass: 'nlk-chosen',
                    forceFallback: true, scroll: true, bubbleScroll: true,
                    onEnd: (ev) => { if (ev.oldIndex !== ev.newIndex) saveOrder(); },
                });
            }).catch((e) => toast(e.message, true));
        }
    }

    function rowHtml(r, order) {
        const live = ['queued', 'partial'].indexOf(r.status) >= 0;
        const meta = [];
        meta.push('<span class="nlk-pill st-' + r.status + '">' + STATUS[r.status] + '</span>');
        meta.push(spamPill(r));
        if (r.kind === 'acumba') meta.push('<span class="nlk-pill is-acumba" title="' + h(r.acumbaName || '') + '">Acumbamail template</span>');
        if (r.demo) meta.push('<span class="nlk-pill is-demo">Sample</span>');
        r.audience.forEach((k) => meta.push('<span class="nlk-pill">' + dot(k) + h(segName(k)) + '</span>'));
        if (r.sendAt) meta.push('<span class="nlk-pill is-date">' + ic('clock') + h(whenWords(r.sendAt)) + '</span>');
        else if (r.sendOn) meta.push('<span class="nlk-pill is-date">' + ic('cal') + 'Only on ' + h(dayWords(r.sendOn, true)) + '</span>');
        if (r.priority === 'news' && r.newsDate) meta.push('<span class="nlk-pill is-date">' + ic('news') + 'News of ' + h(dayWords(r.newsDate)) + '</span>');
        if (r.sentWords) meta.push('<span class="nlk-pill">Had it: ' + h(r.sentWords) + '</span>');
        if (r.lastSentAt && !live) meta.push('<span class="nlk-pill">' + h(dayWords(r.lastSentAt, true)) + '</span>');
        const canToggle = S.scope === 'line' && r.status !== 'sent';
        return '<div class="nlk-row' + (r.status === 'draft' ? ' is-draft' : '') + '" data-id="' + r.id + '">' +
            '<span class="nlk-grip" title="Drag to change the order">' + ic('grip') + '</span>' +
            '<span class="nlk-order' + (order ? '' : ' is-off') + '">' + (order ? order : '·') + '</span>' +
            '<div class="nlk-row-main" data-open-row>' +
            '  <div class="nlk-row-top"><span class="nlk-row-title">' + h(r.title) + '</span></div>' +
            '  <div class="nlk-row-sub">' + h(r.subject || 'No subject yet') + '</div>' +
            '  <div class="nlk-row-meta">' + meta.join('') + '</div>' +
            (r.note ? '<div class="nlk-row-note">' + h(r.note) + '</div>' : '') +
            '</div>' +
            '<div class="nlk-row-acts">' +
            (canToggle ? '<button type="button" class="nlk-switch' + (live ? ' is-on' : '') + '" data-toggle title="' + (live ? 'In line: tap to keep it as a draft' : 'Draft: tap to put it in the line') + '" aria-pressed="' + live + '"></button>' : '') +
            '<button type="button" class="nlk-btn is-sm" data-test title="Send a test to one address">' + ic('send') + '<span>Test</span></button>' +
            '<button type="button" class="nlk-btn is-sm is-icon" data-menu title="More">' + ic('dots') + '</button>' +
            '</div></div>';
    }

    function wireRow(row) {
        const id = +row.dataset.id;
        const r = () => S.rows.find((x) => x.id === id);
        $('[data-open-row]', row).addEventListener('click', () => openBuilder(id));
        const tg = $('[data-toggle]', row);
        if (tg) tg.addEventListener('click', async () => {
            const to = tg.classList.contains('is-on') ? 'draft' : 'queued';
            tg.classList.toggle('is-on', to === 'queued');
            try {
                const res = await call('email/' + id + '/status', { body: { status: to } });
                toast(res.message);
                await refresh(false);
                loadList();
            } catch (e) {
                tg.classList.toggle('is-on', to !== 'queued');
                toast(e.message, true);
            }
        });
        $('[data-test]', row).addEventListener('click', () => testDialog(r()));
        $('[data-menu]', row).addEventListener('click', (e) => rowMenu(e.currentTarget, r()));
        wireSpamPill($('[data-spam-pill]', row), id);
    }

    /* ============================================================ spam check
       Every email gets a spam check (the API's SpamCheck: Apache SpamAssassin's
       own score, Gmail's and Yahoo's rules for bulk senders, CAN-SPAM). The list
       shows each email's badge; emails not checked yet are checked one after
       another in the background, and the builder checks its words as they change. */

    function spamPill(r) {
        if (r.kind === 'acumba' && !r.spam) return '';
        if (!r.spam) return '<span class="nlk-pill sp-wait" data-spam-pill title="Checking this email for spam signs">' + ic('shield') + 'Checking</span>';
        const sc = r.spam.score == null ? '–' : (+r.spam.score).toFixed(1);
        return '<button type="button" class="nlk-pill sp-' + r.spam.level + '" data-spam-pill title="SpamAssassin score ' + sc + ' (5 or more is spam). Tap for the full check.">' + ic('shield') + 'Spam ' + sc + ' · ' + SPAM_WORDS[r.spam.level] + '</button>';
    }

    function wireSpamPill(pill, id) {
        if (!pill || pill.tagName !== 'BUTTON') return;
        pill.addEventListener('click', (e) => {
            e.stopPropagation();
            const r = S.rows.find((x) => x.id === id);
            busy(pill, async () => {
                const res = await call('spamcheck', { body: { id } });
                if (r) r.spam = res.data.badge;
                spamSheet(res.data.report, r ? r.title : '');
            });
        });
    }

    /* The first dozen rows without a badge are checked from here, so a new or
       changed email shows its badge soon; the newsletter's clock fills the rest. */
    let spamRun = 0;
    async function checkRowsForSpam() {
        const run = ++spamRun;
        const todo = S.rows.filter((r) => !r.spam && r.kind !== 'acumba').slice(0, 12).map((r) => r.id);
        for (const id of todo) {
            if (run !== spamRun) return; // a newer list took over
            let badge = null;
            try {
                badge = (await call('spamcheck', { body: { id } })).data.badge;
            } catch (e) {
                // The check is out of reach for now: say so instead of "Checking" forever.
                $$('[data-spam-pill].sp-wait').forEach((p) => { p.classList.replace('sp-wait', 'sp-off'); p.lastChild.textContent = 'Not checked'; p.title = e.message; });
                return;
            }
            if (run !== spamRun) return;
            const r = S.rows.find((x) => x.id === id);
            const old = $('.nlk-row[data-id="' + id + '"] [data-spam-pill]');
            if (!r || !badge || !old) continue;
            r.spam = badge;
            const pill = el(spamPill(r));
            old.replaceWith(pill);
            wireSpamPill(pill, id);
        }
    }

    function spamSheet(rep, title) {
        const sc = rep.score == null ? '–' : (+rep.score).toFixed(1);
        const top = rep.spamAt * 1.6;
        const fill = rep.score == null ? 0 : Math.min(100, Math.max(2, rep.score / top * 100));
        const mark = { ok: '&#10003;', warn: '!', fail: '&#10005;', info: 'i' };
        const row = (c) => '<div class="nlk-sc-row is-' + c.status + '"><span class="nlk-sc-ic" aria-hidden="true">' + mark[c.status] + '</span><div><b>' + h(c.label) + '</b><p>' + h(c.detail) + '</p><small>' + h(c.source) + '</small></div></div>';
        const A = rep.assassin;
        const rules = A.available
            ? (A.rules.length ? A.rules.map((x) => '<div class="nlk-sc-rule"><span class="nlk-sc-pts' + (x.points < 0 ? ' is-neg' : '') + '">' + (x.points > 0 ? '+' : '') + (+x.points).toFixed(1) + '</span><div><b>' + h(x.plain || x.says) + '</b>' + (x.fix ? '<p>' + h(x.fix) + '</p>' : '') + '<small>' + h(x.name) + (x.plain ? ' · ' + h(x.says) : '') + '</small></div></div>').join('')
                : '<div class="nlk-sc-none">No SpamAssassin rule added points to this email.</div>')
            : '<div class="nlk-sc-none">' + h(A.error || 'SpamAssassin could not be reached just now.') + '</div>';
        const toFix = rep.sender.filter((c) => c.status !== 'ok').length;
        const L = sheet('Spam check' + (title ? ': ' + title : ''),
            '<div class="nlk-sc-head is-' + rep.level + '"><div class="nlk-sc-score"><b>' + sc + '</b><small>of ' + rep.spamAt + '</small></div>' +
            '<div class="nlk-grow"><div class="nlk-sc-verdict">' + h(rep.levelWords) + '</div>' +
            '<div class="nlk-sc-gauge" title="SpamAssassin points"><i style="width:' + fill + '%"></i><span style="left:' + (rep.spamAt / top * 100) + '%"></span></div>' +
            '<small>SpamAssassin points; 5 or more is spam by its default. Checked ' + h(rep.checkedAt) + ' as sent from ' + h(rep.from) + '.</small></div></div>' +
            '<div class="nlk-box"><h4>SpamAssassin rules</h4>' + rules + '</div>' +
            '<div class="nlk-box"><h4>This email</h4>' + rep.content.map(row).join('') + '</div>' +
            '<div class="nlk-box"><h4>Sender setup, the same for every email' + (toFix ? ' · ' + toFix + ' to fix' : '') + '</h4>' + rep.sender.map(row).join('') + '</div>' +
            '<small class="nlk-hint" style="margin:0">How it is checked: the email, as an inbox receives it, is scored by Apache SpamAssassin through Postmark\'s free checker (its network blocklist lookups do not run there). The sender setup is read from the domain\'s DNS and held to Gmail\'s and Yahoo\'s rules for bulk senders (2024). The postal address is the US CAN-SPAM Act\'s rule.</small>',
            '<button type="button" class="nlk-btn" data-x2>Close</button>');
        $('[data-x2]', L).addEventListener('click', () => L._close());
        return L;
    }

    async function saveOrder() {
        const ids = $$('.nlk-row', $('[data-list]')).map((x) => +x.dataset.id);
        try {
            const res = await call('reorder', { body: { priority: S.tab, ids } });
            S.boot.plan = res.data.plan;
            paintToday();
            let n = 0;
            $$('.nlk-row', $('[data-list]')).forEach((row) => {
                const r = S.rows.find((x) => x.id === +row.dataset.id);
                const o = $('.nlk-order', row);
                const live = r && ['queued', 'partial'].indexOf(r.status) >= 0;
                o.textContent = live ? ++n : '·';
                o.classList.toggle('is-off', !live);
            });
            toast('Order saved. Today\'s plan follows it.');
        } catch (e) {
            toast(e.message, true);
            loadList();
        }
    }

    /* ================================================================ menus */

    function menu(anchor, items) {
        closeMenu();
        const m = el('<div class="nlk-menu" role="menu"></div>');
        items.forEach((it) => {
            if (it === '-') { m.appendChild(el('<hr>')); return; }
            if (it.label) { m.appendChild(el('<small>' + h(it.label) + '</small>')); return; }
            const b = el('<button type="button" role="menuitem"' + (it.danger ? ' class="is-danger"' : '') + '>' + ic(it.icon || 'move') + '<span>' + h(it.text) + '</span></button>');
            b.addEventListener('click', () => { closeMenu(); it.run(); });
            m.appendChild(b);
        });
        portal.appendChild(m);
        const r = anchor.getBoundingClientRect();
        const w = 240;
        m.style.top = Math.min(r.bottom + 6, window.innerHeight - m.offsetHeight - 10) + 'px';
        m.style.left = Math.max(10, Math.min(r.right - w, window.innerWidth - w - 10)) + 'px';
        m.style.width = w + 'px';
        requestAnimationFrame(() => m.classList.add('is-open'));
        setTimeout(() => document.addEventListener('click', closeMenu, { once: true }), 0);
        NLK._menu = m;
    }
    /* Merge fields (MergeTags): Acumbamail fills *|NAME|* and its kind in for
       each person when it sends; the preview and a test show a sample. */
    const LINK_WORDS = { '*|UNSUBSCRIBE_URL|*': 'Mag-unsubscribe', '*|BROWSER_VIEW|*': 'Buksan sa browser', '*|MODIFY_SUB_URL|*': 'I-update ang detalye mo' };
    function fieldMenu(anchor, kinds, onPick) {
        const tags = ((S.boot && S.boot.mergeTags) || []).filter((t) => kinds.indexOf(t.kind) >= 0);
        menu(anchor, [{ label: 'Acumbamail fills these in' }].concat(tags.map((t) => ({ text: t.label + '  ' + t.tag, icon: t.kind === 'link' ? 'link' : 'field', run: () => onPick(t) }))));
    }
    /** A field into a plain input at the cursor (the subject, the preview line). */
    function insertAt(input, text) {
        const a = input.selectionStart == null ? input.value.length : input.selectionStart;
        const b = input.selectionEnd == null ? a : input.selectionEnd;
        input.setRangeText(text, a, b, 'end');
        input.focus();
        input.dispatchEvent(new Event('input', { bubbles: true }));
    }

    function closeMenu() { if (NLK._menu) { const m = NLK._menu; NLK._menu = null; m.classList.remove('is-open'); setTimeout(() => m.remove(), 200); } }

    function rowMenu(anchor, r) {
        const others = ['high', 'news', 'regular'].filter((p) => p !== r.priority);
        menu(anchor, [
            { text: 'Open in the builder', icon: 'eye', run: () => openBuilder(r.id) },
            { text: 'Send a test', icon: 'send', run: () => testDialog(r) },
            { text: 'Duplicate as a draft', icon: 'copy', run: () => act(r.id, 'duplicate') },
            '-',
            { label: 'Move to' },
            ...others.map((p) => ({ text: PRI[p].name, icon: 'move', run: () => act(r.id, 'move', { priority: p }) })),
            '-',
            { text: 'Remove', icon: 'trash', danger: true, run: async () => { if (await confirmBox('Remove this email?', '"' + r.title + '" leaves the line and the lists here. Campaigns already made at Acumbamail stay there.', 'Remove', true)) act(r.id, 'delete'); } },
        ]);
    }

    function moreMenu(anchor) {
        menu(anchor, [
            { text: 'Make today\'s news email', icon: 'news', run: () => runAction('news-now') },
            { text: 'Add the sample emails', icon: 'plus', run: () => runAction('demo') },
        ]);
    }

    async function runAction(path, ask) {
        if (ask && !(await confirmBox('Are you sure?', ask, 'Go'))) return;
        try {
            const r = await call(path, { body: {} });
            toast(r.message);
            await refresh(false);
            loadList();
        } catch (e) { toast(e.message, true); }
    }

    async function act(id, what, body) {
        try {
            const r = await call('email/' + id + '/' + what, { body: body || {} });
            toast(r.message);
            await refresh(false);
            loadList();
        } catch (e) { toast(e.message, true); }
    }

    /* ============================================================== dialogs */

    function layer(cls, inner) {
        const L = el('<div class="nlk-layer ' + cls + '">' + inner + '</div>');
        portal.appendChild(L);
        // The page under a sheet or the builder stays still.
        if (openLayers++ === 0) { NLK._overflow = document.body.style.overflow; document.body.style.overflow = 'hidden'; }
        requestAnimationFrame(() => requestAnimationFrame(() => L.classList.add('is-open')));
        let closed = false;
        L._close = () => {
            if (closed) return;
            closed = true;
            L.classList.remove('is-open');
            if (--openLayers === 0) document.body.style.overflow = NLK._overflow || '';
            setTimeout(() => L.remove(), 300);
        };
        return L;
    }

    function confirmBox(title, text, ok, danger) {
        return new Promise((res) => {
            const L = layer('is-center', '<div class="nlk-dialog" role="dialog" aria-modal="true"><h3>' + h(title) + '</h3><p>' + h(text) + '</p><div class="nlk-dialog-acts"><button type="button" class="nlk-btn" data-no>Cancel</button><button type="button" class="nlk-btn ' + (danger ? 'is-dark is-danger' : 'is-gold') + '" data-yes>' + h(ok || 'OK') + '</button></div></div>');
            if (danger) $('[data-yes]', L).style.cssText = 'background:#b42318;border-color:#b42318;color:#fff';
            const done = (v) => { L._close(); res(v); };
            $('[data-no]', L).addEventListener('click', () => done(false));
            $('[data-yes]', L).addEventListener('click', () => done(true));
            L.addEventListener('click', (e) => { if (e.target === L) done(false); });
            L._esc = () => done(false);
            setTimeout(() => $('[data-yes]', L).focus(), 60);
        });
    }

    function askText(title, label, value, placeholder) {
        return new Promise((res) => {
            const L = layer('is-center', '<div class="nlk-dialog" role="dialog" aria-modal="true"><h3>' + h(title) + '</h3><label class="nlk-field"><span>' + h(label) + '</span><input class="nlk-in" data-v value="' + h(value || '') + '" placeholder="' + h(placeholder || '') + '"></label><div class="nlk-dialog-acts"><button type="button" class="nlk-btn" data-no>Cancel</button><button type="button" class="nlk-btn is-gold" data-yes>OK</button></div></div>');
            const inp = $('[data-v]', L);
            const done = (v) => { L._close(); res(v); };
            $('[data-no]', L).addEventListener('click', () => done(null));
            $('[data-yes]', L).addEventListener('click', () => done(inp.value.trim()));
            inp.addEventListener('keydown', (e) => { if (e.key === 'Enter') done(inp.value.trim()); });
            L._esc = () => done(null);
            setTimeout(() => { inp.focus(); inp.select(); }, 60);
        });
    }

    function testDialog(r, getContent) {
        if (!r || !r.id) { toast('Save the email first, then send a test.', true); return; }
        const to = (S.boot && S.boot.settings.testTo) || C.userEmail || '';
        const viaAcumba = r.kind === 'acumba';
        const L = layer('is-center', '<div class="nlk-dialog" role="dialog" aria-modal="true"><h3>Send a test</h3>' +
            '<p>' + (viaAcumba ? 'This is an Acumbamail template, so the test goes through Acumbamail, to a test list that holds only this address.' : 'The email exactly as it would look, marked [Test], to one address.') + '</p>' +
            '<label class="nlk-field" style="margin-top:12px"><span>Send it to</span><input class="nlk-in" type="email" data-v value="' + h(to) + '" placeholder="you@example.com"></label>' +
            '<div class="nlk-dialog-acts"><button type="button" class="nlk-btn" data-no>Cancel</button><button type="button" class="nlk-btn is-gold" data-yes>' + ic('send') + 'Send the test</button></div></div>');
        const inp = $('[data-v]', L);
        $('[data-no]', L).addEventListener('click', () => L._close());
        L._esc = () => L._close();
        const go = async () => {
            const btn = $('[data-yes]', L);
            await busy(btn, async () => {
                const body = { to: inp.value.trim() };
                if (getContent) body.content = getContent();
                const res = await call('email/' + r.id + '/test', { body });
                toast(res.message);
                L._close();
            });
        };
        $('[data-yes]', L).addEventListener('click', go);
        inp.addEventListener('keydown', (e) => { if (e.key === 'Enter') go(); });
        setTimeout(() => inp.focus(), 60);
    }

    function onKey(e) {
        const layers = portal ? $$('.nlk-layer.is-open', portal) : [];
        const top = layers[layers.length - 1];
        if (e.key === 'Escape' && top) {
            e.preventDefault();
            if (top._esc) top._esc(); else top._close();
        }
        if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 's' && top && top._save) {
            e.preventDefault();
            top._save();
        }
    }

    function onFrameMessage(e) {
        const d = e.data || {};
        if (d.nlb && NLK._bld) NLK._bld.pick(d.nlb, true);
    }

    /* ============================================================== builder */

    const BLOCKS = {
        heading: { name: 'Heading', make: () => ({ text: 'Isang malinaw na pamagat', size: 'lg', align: 'left' }), sum: (b) => b.text },
        text: { name: 'Text', make: () => ({ html: '<p>Isulat dito ang gusto mong sabihin, kasama.</p>', align: 'left', size: 'md' }), sum: (b) => strip(b.html) },
        image: { name: 'Picture', make: () => ({ src: '', alt: '', link: '', caption: '', width: 'full' }), sum: (b) => b.caption || b.alt || (b.src ? 'A picture' : 'No picture yet') },
        video: { name: 'Video', make: () => ({ url: '', thumb: '', caption: '', label: 'Panoorin ang video' }), sum: (b) => b.url || 'No link yet' },
        button: { name: 'Button', make: () => ({ label: 'Buksan ang anee.io', url: 'https://anee.io/app', align: 'left', style: 'solid' }), sum: (b) => b.label },
        callout: { name: 'Callout', make: () => ({ title: 'Tip', html: '<p>Isang bagay na dapat tandaan.</p>', tone: 'gold' }), sum: (b) => b.title || strip(b.html) },
        anee: { name: 'Tip ni Anee', make: () => ({ face: 'idea', html: '<p>Isang maliit na tip na pwede mong gawin ngayong araw.</p>' }), sum: (b) => strip(b.html) },
        story: { name: 'Story card', make: () => ({ src: '', title: 'Pamagat ng kwento', html: '<p>Maikling kwento.</p>', source: '', url: '', label: 'Basahin' }), sum: (b) => b.title },
        pair: { name: 'Two stories', make: () => ({ items: [{ src: '', title: 'Unang kwento', html: '', url: '', label: '' }, { src: '', title: 'Pangalawang kwento', html: '', url: '', label: '' }] }), sum: (b) => b.items.map((x) => x.title).filter(Boolean).join(' · ') },
        quote: { name: 'Quote', make: () => ({ html: 'Ang magaling na magsasaka, nagtatanong muna.', by: '' }), sum: (b) => strip(b.html) },
        list: { name: 'Checklist', make: () => ({ style: 'check', items: ['Unang hakbang', 'Pangalawang hakbang'] }), sum: (b) => b.items.length + ' lines' },
        divider: { name: 'Divider', make: () => ({ style: 'line' }), sum: (b) => b.style },
        spacer: { name: 'Space', make: () => ({ size: 20 }), sum: (b) => b.size + ' px' },
        social: { name: 'Social links', make: () => ({ title: '' }), sum: () => 'From the design' },
        html: { name: 'HTML', make: () => ({ html: '' }), sum: (b) => b.html ? strip(b.html).slice(0, 60) || 'HTML' : 'Empty' },
    };
    const ALIGN = [['left', 'Left'], ['center', 'Center']];
    const FORMS = {
        heading: [['text', 'text', 'Words'], ['seg', 'size', 'Size', [['lg', 'Big'], ['md', 'Medium']]], ['seg', 'align', 'Align', ALIGN]],
        text: [['rich', 'html', 'Words'], ['seg', 'size', 'Size', [['sm', 'Small'], ['md', 'Normal'], ['lg', 'Large']]], ['seg', 'align', 'Align', ALIGN]],
        image: [['img', 'src', 'Picture'], ['text', 'alt', 'Describe it', 'Shown when an inbox blocks pictures'], ['text', 'link', 'Opens this link when tapped', 'https://'], ['text', 'caption', 'Caption under it'], ['seg', 'width', 'Width', [['full', 'Full'], ['wide', 'Wide'], ['half', 'Half']]]],
        video: [['text', 'url', 'Video link', 'A YouTube or Facebook link, or any page'], ['img', 'thumb', 'Picture to show', 'A YouTube link fills it by itself'], ['text', 'label', 'Words on the bar'], ['text', 'caption', 'A line under them']],
        button: [['text', 'label', 'Words on the button'], ['text', 'url', 'Link', 'https://'], ['seg', 'style', 'Look', [['solid', 'Gold'], ['outline', 'Outline']]], ['seg', 'align', 'Align', ALIGN]],
        callout: [['seg', 'tone', 'Color', [['leaf', 'Green'], ['gold', 'Gold'], ['alert', 'Red']]], ['text', 'title', 'Title'], ['rich', 'html', 'Words']],
        anee: [['face', 'face', 'Her face'], ['rich', 'html', 'What she says']],
        story: [['img', 'src', 'Picture'], ['text', 'source', 'Small label on top', 'A source or a place'], ['text', 'title', 'Title'], ['rich', 'html', 'Words'], ['text', 'meansTitle', 'Green box title', 'Optional, like Anong epekto nito sayo'], ['rich', 'means', 'Green box words (optional, in a light green box under the words)'], ['text', 'url', 'Link', 'https://'], ['text', 'label', 'Link words']],
        pair: [['pair']],
        quote: [['rich1', 'html', 'The quote'], ['text', 'by', 'Who said it']],
        list: [['seg', 'style', 'Marks', [['check', 'Checks'], ['number', 'Numbers'], ['dot', 'Dots']]], ['items', 'items', 'Lines']],
        divider: [['seg', 'style', 'Look', [['line', 'Line'], ['dots', 'Dots'], ['leaf', 'Leaf']]]],
        spacer: [['range', 'size', 'Height', 8, 64]],
        social: [['text', 'title', 'A line above them', 'Optional'], ['note', 'The links come from the Design: Facebook, YouTube, TikTok and the website.']],
        html: [['code', 'html', 'HTML', 'For experts. Scripts and forms are taken out.']],
    };

    function newContent() {
        return { kicker: '', headline: '', face: 'happy', hero: { src: '', alt: '', link: '' }, blocks: [Object.assign({ id: uid(), type: 'text' }, BLOCKS.text.make())] };
    }

    async function openBuilder(id, priority, opts) {
        let email;
        if (id) {
            try { email = (await call('email/' + id)).data.email; } catch (e) { toast(e.message, true); return; }
        } else {
            const today = S.boot ? S.boot.today : '';
            email = { id: null, priority: priority || 'regular', kind: 'builder', title: '', subject: '', preheader: '', audience: ['all'], sendOn: null, sendAt: null, newsDate: priority === 'news' ? today : null, status: 'draft', note: '', content: newContent() };
        }
        Builder(email, opts || {});
    }

    function Builder(email, opts) {
        opts = opts || {};
        const E = clone(email);
        if (!E.content || !Array.isArray(E.content.blocks)) E.content = newContent();
        E.content.hero = E.content.hero || { src: '', alt: '', link: '' };
        E.content.blocks.forEach((b) => { if (!b.id) b.id = uid(); });
        let dirty = false;
        let sel = null;
        let side = 'blocks';
        let phone = false;
        let textView = false;
        let scheme = appDark() ? 'dark' : 'light';
        const isAcumba = E.kind === 'acumba';
        const locked = !!(E.sendAt && E.status === 'sent');
        // An email of the old list's onboarding (2026-12-14): the same editor, its own sender and footer, never in the line.
        const onb = E.priority === 'onboard';
        const ctx = onb ? 'onboard' : undefined;

        const L = layer('is-full', '<div class="nlk-bld" role="dialog" aria-modal="true">' +
            '<div class="nlk-bld-top">' +
            '  <button type="button" class="nlk-btn is-icon" data-back title="Back">' + ic('back') + '</button>' +
            '  <div class="nlk-bld-title"><input data-title placeholder="Name this email (only you see it)" value="' + h(E.title) + '"><small data-sub></small></div>' +
            '  <div class="nlk-seg nlk-mob-switch" data-mob><button type="button" data-v="edit" class="is-on">Edit</button><button type="button" data-v="view">Preview</button></div>' +
            '  <label class="nlk-line' + (onb ? ' nlk-hide' : '') + '" style="gap:8px;font-weight:800;font-size:13px" title="In line: the scheduler can send it. Draft: kept out."><button type="button" class="nlk-switch' + (['queued', 'partial'].indexOf(E.status) >= 0 ? ' is-on' : '') + '" data-inline></button><span class="nlk-hide-sm" data-inline-words></span></label>' +
            '  <button type="button" class="nlk-btn" data-test>' + ic('send') + '<span class="nlk-hide-sm">Test</span></button>' +
            '  <button type="button" class="nlk-btn is-gold" data-save>Save</button>' +
            '</div>' +
            '<div class="nlk-bld-body" data-show="edit">' +
            '  <aside class="nlk-bld-side">' +
            '    <div class="nlk-side-tabs"><button type="button" data-side="blocks" class="is-on">' + (isAcumba ? 'The email' : 'Blocks') + '</button><button type="button" data-side="settings">' + (onb ? 'Subject' : 'Who and when') + '</button></div>' +
            '    <div class="nlk-side-pane" data-pane="blocks"></div>' +
            '    <div class="nlk-side-pane nlk-hide" data-pane="settings"></div>' +
            '  </aside>' +
            '  <main class="nlk-bld-view">' +
            '    <div class="nlk-view-bar"><span class="nlk-grow" data-viewnote>Live preview: tap a part of the email to edit it.</span>' +
            '      <button type="button" class="nlk-spam is-wait" data-spam title="Spam check: tap for the full report"><span class="nlk-spam-ic">' + ic('shield') + '</span><b data-spam-score>…</b><span data-spam-words>Checking</span></button>' +
            '      <div class="nlk-seg" data-dev><button type="button" data-v="desk" class="is-on" title="Desktop">' + ic('desk', '') + '</button><button type="button" data-v="phone" title="Phone">' + ic('phone') + '</button></div>' +
            '      <div class="nlk-seg" data-sch><button type="button" data-v="light"' + (scheme === 'light' ? ' class="is-on"' : '') + ' title="A light inbox">' + ic('sun') + '</button><button type="button" data-v="dark"' + (scheme === 'dark' ? ' class="is-on"' : '') + ' title="A dark inbox (phones in dark mode)">' + ic('moon') + '</button></div>' +
            '      <div class="nlk-seg" data-tv><button type="button" data-v="html" class="is-on">Email</button><button type="button" data-v="text">Text</button></div>' +
            '    </div>' +
            '    <div class="nlk-frame-wrap" data-wrap><iframe class="nlk-frame" title="Email preview" data-frame></iframe></div>' +
            '    <pre class="nlk-textv nlk-hide" data-textv></pre>' +
            '  </main>' +
            '</div></div>');

        $$('[data-dev] svg, [data-sch] svg', L).forEach((s) => { s.style.width = '16px'; s.style.height = '16px'; });
        const pane = $('[data-pane="blocks"]', L);
        const setPane = $('[data-pane="settings"]', L);
        const frame = $('[data-frame]', L);

        const mark = () => { dirty = true; $('[data-save]', L).textContent = 'Save'; $('[data-save]', L).classList.add('is-gold'); };
        const sub = () => {
            const s = $('[data-sub]', L);
            s.textContent = onb ? 'Old list email · goes one by one from the old list\'s own sender' + (E.id ? '' : ' · not saved yet')
                : PRI[E.priority].name + ' · ' + STATUS[E.status] + (E.id ? '' : ' · not saved yet') + (locked ? ' · with Acumbamail for its time, locked' : '');
            const live = $('[data-inline]', L).classList.contains('is-on');
            $('[data-inline-words]', L).textContent = live ? 'In line' : 'Draft';
        };
        sub();

        /* ------------------------------------------------ spam check */
        let sv = 0;
        let spamRep = null;
        const spamChip = $('[data-spam]', L);
        const spamLive = debounce(async () => {
            const my = ++sv;
            spamChip.classList.add('is-wait');
            try {
                const r = await call('spamcheck', { body: { email: { subject: E.subject, preheader: E.preheader, content: E.content, kind: E.kind }, context: ctx } });
                if (my !== sv) return;
                spamRep = r.data.report;
                spamChip.dataset.level = spamRep.level;
                $('[data-spam-score]', spamChip).textContent = spamRep.score == null ? '–' : (+spamRep.score).toFixed(1);
                $('[data-spam-words]', spamChip).textContent = SPAM_WORDS[spamRep.level];
            } catch (e) {
                if (my !== sv) return;
                spamRep = null;
                spamChip.dataset.level = 'off';
                $('[data-spam-score]', spamChip).textContent = '–';
                $('[data-spam-words]', spamChip).textContent = 'Not checked';
                spamChip.title = e.message;
            } finally {
                if (my === sv) spamChip.classList.remove('is-wait');
            }
        }, 1800);
        spamChip.addEventListener('click', () => {
            if (spamRep) spamSheet(spamRep, E.title);
            else toast(spamChip.classList.contains('is-wait') ? 'Still checking. A moment.' : (spamChip.title || 'The spam check could not run.'), !spamChip.classList.contains('is-wait'));
        });

        /* ------------------------------------------------ preview */
        let pv = 0;
        const preview = debounce(async () => {
            spamLive();
            if (isAcumba) return;
            const my = ++pv;
            try {
                const r = await call('preview', { body: { email: { subject: E.subject, preheader: E.preheader, content: E.content }, withText: textView, scheme, context: ctx } });
                if (my !== pv) return;
                if (textView) { $('[data-textv]', L).textContent = r.data.text || ''; return; }
                let y = 0;
                try { y = frame.contentWindow ? frame.contentWindow.scrollY : 0; } catch (e) { y = 0; }
                frame.onload = () => {
                    try { frame.contentWindow.scrollTo(0, y); } catch (e) { /* cross origin */ }
                    if (sel) frame.contentWindow.postMessage({ nlbOn: sel, scroll: false }, '*');
                };
                frame.srcdoc = r.data.html;
            } catch (e) {
                $('[data-viewnote]', L).textContent = e.message;
            }
        }, 450);

        /* ------------------------------------------------ blocks pane */
        function paintBlocks() {
            if (isAcumba) {
                pane.innerHTML = '<div class="nlk-acumba" style="margin:0"><b>An Acumbamail template</b><p>Its words were written and live in Acumbamail (' + h(E.acumbaName || ('template ' + E.acumbaTemplateId)) + '). Acumbamail sends it by its id; anee.io cannot read or change its words.</p><p>Change the words in Acumbamail. Here you set its subject, who gets it and when, and send a test.</p>' + (E.note ? '<div class="nlk-row-note">' + h(E.note) + '</div>' : '') + '</div>';
                $('[data-wrap]', L).innerHTML = '<div class="nlk-acumba"><b>No preview here</b><p>Acumbamail keeps this email\'s words. Send a test to see it in an inbox: the test goes through Acumbamail to a list that holds only your address.</p><button type="button" class="nlk-btn is-gold" data-test2>' + ic('send') + 'Send a test</button></div>';
                $('[data-test2]', L).addEventListener('click', () => testDialog(E));
                $('[data-dev]', L).classList.add('nlk-hide');
                $('[data-sch]', L).classList.add('nlk-hide');
                $('[data-tv]', L).classList.add('nlk-hide');
                $('[data-viewnote]', L).textContent = 'Acumbamail template #' + E.acumbaTemplateId;
                return;
            }
            const c = E.content;
            const V = S.boot.voice || { rules: [] };
            let vOpen = false;
            try { vOpen = localStorage.getItem('nlk.voice') === '1'; } catch (e) { vOpen = false; }
            pane.innerHTML =
                '<details class="nlk-voice"' + (vOpen ? ' open' : '') + '><summary><span class="nlk-voice-ic">' + ic('anee') + '</span><b>How ' + h(V.name || 'John') + ' writes</b><small>' + h(V.style || 'Every email is in this voice') + '</small></summary>' +
                '<ol>' + V.rules.map((r) => '<li><b>' + h(r.rule) + '</b><em>' + h(r.example).replace(/\n/g, '<br>') + '</em></li>').join('') + '</ol></details>' +
                '<div class="nlk-head-card" data-headcard><b>The top of the email</b>' +
                '  <label class="nlk-field"><span>Small line above the title</span><input class="nlk-in" data-h="kicker" value="' + h(c.kicker) + '" placeholder="Bago sa anee.io"></label>' +
                '  <label class="nlk-field"><span>Title</span><input class="nlk-in" data-h="headline" value="' + h(c.headline) + '" placeholder="Ang malaking balita"></label>' +
                '  <div class="nlk-field"><span>Anee\'s face beside the title</span><div class="nlk-faces" data-hface></div></div>' +
                '  <div class="nlk-field"><span>Wide photo under the top <em>(optional)</em></span><div data-hhero></div></div>' +
                '</div>' +
                '<div class="nlk-box" style="padding:10px"><h4>Add a block (tap, or drag it into place)</h4><div class="nlk-palette" data-palette>' +
                Object.keys(BLOCKS).map((t) => '<div class="nlk-pal" data-type="' + t + '" title="' + h(BLOCKS[t].name) + '">' + ic(t) + '<span>' + h(BLOCKS[t].name) + '</span></div>').join('') +
                '</div></div>' +
                '<div class="nlk-blocks" data-blocks></div>';
            $$('[data-h]', pane).forEach((i) => i.addEventListener('input', () => { c[i.dataset.h] = i.value; mark(); preview(); }));
            const vd = $('.nlk-voice', pane);
            if (vd) vd.addEventListener('toggle', () => { try { localStorage.setItem('nlk.voice', vd.open ? '1' : '0'); } catch (e) { /* private window */ } });
            faces($('[data-hface]', pane), c.face, true, (f) => { c.face = f; mark(); preview(); });
            const heroBox = $('[data-hhero]', pane);
            heroBox.appendChild(imgPicker(c.hero.src, (u) => { c.hero.src = u; mark(); preview(); }));
            const hx = el('<div class="nlk-row2" style="margin-top:6px"><input class="nlk-in" placeholder="Describe the photo" value="' + h(c.hero.alt) + '"><input class="nlk-in" placeholder="Link when tapped (optional)" value="' + h(c.hero.link) + '"></div>');
            hx.children[0].addEventListener('input', (e) => { c.hero.alt = e.target.value; mark(); preview(); });
            hx.children[1].addEventListener('input', (e) => { c.hero.link = e.target.value; mark(); preview(); });
            heroBox.appendChild(hx);

            $$('.nlk-pal', pane).forEach((p) => p.addEventListener('click', () => addBlock(p.dataset.type)));
            paintList2();
            loadSortable().then((Sortable) => {
                Sortable.create($('[data-palette]', pane), { group: { name: 'nlb', pull: 'clone', put: false }, sort: false, animation: 180, forceFallback: true, fallbackTolerance: 4 });
                Sortable.create($('[data-blocks]', pane), {
                    group: { name: 'nlb', pull: false, put: true }, handle: '.nlk-grip', animation: 220, easing: 'cubic-bezier(.22,1,.36,1)', ghostClass: 'nlk-ghost',
                    forceFallback: true, scroll: true, bubbleScroll: true,
                    onAdd: (ev) => { const t = ev.item.dataset.type; const at = ev.newIndex; ev.item.remove(); addBlock(t, at); },
                    onUpdate: () => {
                        const order = $$('.nlk-b', $('[data-blocks]', pane)).map((x) => x.dataset.bid);
                        c.blocks.sort((a, b) => order.indexOf(a.id) - order.indexOf(b.id));
                        mark(); preview();
                    },
                });
            }).catch((e) => toast(e.message, true));
        }

        function paintList2() {
            const box = $('[data-blocks]', pane);
            box.innerHTML = '';
            E.content.blocks.forEach((b) => box.appendChild(blockCard(b)));
        }

        function addBlock(type, at) {
            const b = Object.assign({ id: uid(), type }, BLOCKS[type].make());
            const list = E.content.blocks;
            let idx = typeof at === 'number' ? at : list.length;
            if (typeof at !== 'number' && sel) {
                const i = list.findIndex((x) => x.id === sel);
                if (i >= 0) idx = i + 1;
            }
            list.splice(idx, 0, b);
            paintList2();
            mark();
            pick(b.id, false, true);
            preview();
        }

        function blockCard(b) {
            const card = el('<div class="nlk-b" data-bid="' + b.id + '">' +
                '<div class="nlk-b-head"><span class="nlk-grip" title="Drag to move">' + ic('grip') + '</span><span class="nlk-b-ic">' + ic(b.type) + '</span>' +
                '<span class="nlk-b-name"><b>' + h(BLOCKS[b.type].name) + '</b><small data-sum>' + h(BLOCKS[b.type].sum(b) || '') + '</small></span>' +
                '<button type="button" class="nlk-btn is-sm is-icon is-ghost" data-dup title="Duplicate">' + ic('copy') + '</button>' +
                '<button type="button" class="nlk-btn is-sm is-icon is-ghost is-danger" data-del title="Remove">' + ic('trash') + '</button></div>' +
                '<div class="nlk-b-form"><div><div data-form></div></div></div></div>');
            const refreshSum = () => { $('[data-sum]', card).textContent = BLOCKS[b.type].sum(b) || ''; };
            const changed = () => { refreshSum(); mark(); preview(); };
            buildForm($('[data-form]', card), b, changed);
            $('.nlk-b-head', card).addEventListener('click', (e) => { if (e.target.closest('button') || e.target.closest('.nlk-grip')) return; pick(b.id, false, true, true); });
            $('[data-dup]', card).addEventListener('click', () => {
                const copy = Object.assign(clone(b), { id: uid() });
                const list = E.content.blocks;
                list.splice(list.indexOf(b) + 1, 0, copy);
                paintList2(); mark(); pick(copy.id, false, true); preview();
            });
            $('[data-del]', card).addEventListener('click', () => {
                const list = E.content.blocks;
                const i = list.indexOf(b);
                card.style.transition = 'opacity .2s, transform .2s';
                card.style.opacity = '0';
                card.style.transform = 'translateX(-8px)';
                setTimeout(() => {
                    list.splice(i, 1);
                    if (sel === b.id) sel = null;
                    paintList2(); mark(); preview();
                    toast('Block removed.');
                }, 180);
            });
            return card;
        }

        function pick(id, fromFrame, open, toggle) {
            if (id === 'head' || id === 'hero') {
                sel = null;
                $$('.nlk-b', pane).forEach((x) => x.classList.remove('is-on', 'is-open'));
                const hc = $('[data-headcard]', pane);
                if (hc) hc.scrollIntoView({ behavior: 'smooth', block: 'start' });
                if (side !== 'blocks') showSide('blocks');
                showMob('edit');
                return;
            }
            const card = $('.nlk-b[data-bid="' + id + '"]', pane);
            if (!card) return;
            const wasOpen = card.classList.contains('is-open');
            $$('.nlk-b', pane).forEach((x) => { if (x !== card) x.classList.remove('is-on', 'is-open'); });
            card.classList.add('is-on');
            if (toggle && wasOpen && sel === id) card.classList.remove('is-open'); else if (open !== false) card.classList.add('is-open');
            sel = id;
            try { frame.contentWindow.postMessage({ nlbOn: id, scroll: !fromFrame }, '*'); } catch (e) { /* not loaded */ }
            if (fromFrame) {
                if (side !== 'blocks') showSide('blocks');
                showMob('edit');
                setTimeout(() => card.scrollIntoView({ behavior: 'smooth', block: 'nearest' }), 60);
            }
        }

        /* ------------------------------------------------ forms */
        function buildForm(box, b, changed) {
            const grid = el('<div style="display:grid;gap:10px"></div>');
            (FORMS[b.type] || []).forEach((f) => {
                const [kind, key, label, extra] = f;
                if (kind === 'text') {
                    const linky = key === 'url' || key === 'link';
                    const w = el('<label class="nlk-field"><span>' + h(label) + '</span><input class="nlk-in" value="' + h(b[key] || '') + '" placeholder="' + h(extra || '') + '"' + (linky ? ' list="nlkLinkTags"' : '') + '></label>');
                    $('input', w).addEventListener('input', (e) => { b[key] = e.target.value; changed(); });
                    grid.appendChild(w);
                } else if (kind === 'seg') {
                    const w = el('<div class="nlk-field"><span>' + h(label) + '</span><div class="nlk-seg">' + extra.map(([v, t]) => '<button type="button" data-v="' + v + '"' + (b[key] === v ? ' class="is-on"' : '') + '>' + h(t) + '</button>').join('') + '</div></div>');
                    $$('button', w).forEach((x) => x.addEventListener('click', () => { b[key] = x.dataset.v; $$('button', w).forEach((y) => y.classList.toggle('is-on', y === x)); changed(); }));
                    grid.appendChild(w);
                } else if (kind === 'rich' || kind === 'rich1') {
                    const w = el('<div class="nlk-field"><span>' + h(label) + '</span></div>');
                    w.appendChild(richEditor(b[key] || '', kind === 'rich1', (v) => { b[key] = v; changed(); }));
                    grid.appendChild(w);
                } else if (kind === 'img') {
                    const w = el('<div class="nlk-field"><span>' + h(label) + (extra ? ' <em>(' + h(extra) + ')</em>' : '') + '</span></div>');
                    w.appendChild(imgPicker(b[key] || '', (u) => { b[key] = u; changed(); }));
                    grid.appendChild(w);
                } else if (kind === 'face') {
                    const w = el('<div class="nlk-field"><span>' + h(label) + '</span><div class="nlk-faces"></div></div>');
                    faces($('.nlk-faces', w), b[key], false, (v) => { b[key] = v; changed(); });
                    grid.appendChild(w);
                } else if (kind === 'range') {
                    const w = el('<label class="nlk-field"><span>' + h(label) + ': <em data-rv>' + b[key] + ' px</em></span><input type="range" min="' + extra + '" max="' + f[4] + '" value="' + b[key] + '"></label>');
                    $('input', w).addEventListener('input', (e) => { b[key] = +e.target.value; $('[data-rv]', w).textContent = b[key] + ' px'; changed(); });
                    grid.appendChild(w);
                } else if (kind === 'code') {
                    const w = el('<label class="nlk-field"><span>' + h(label) + '</span><textarea class="nlk-in" rows="8" style="font-family:ui-monospace,Menlo,Consolas,monospace;font-size:12.5px" placeholder="' + h(extra || '') + '"></textarea></label>');
                    $('textarea', w).value = b[key] || '';
                    $('textarea', w).addEventListener('input', (e) => { b[key] = e.target.value; changed(); });
                    grid.appendChild(w);
                } else if (kind === 'note') {
                    grid.appendChild(el('<p class="nlk-hint" style="margin:0">' + h(key) + '</p>'));
                } else if (kind === 'items') {
                    grid.appendChild(itemsEditor(b, changed));
                } else if (kind === 'pair') {
                    b.items.forEach((it, i) => {
                        const w = el('<div class="nlk-box" style="padding:10px;gap:8px"><h4>' + (i ? 'Second story (under the first, a line between)' : 'First story') + '</h4></div>');
                        w.appendChild(imgPicker(it.src || '', (u) => { it.src = u; changed(); }));
                        const t = el('<input class="nlk-in" placeholder="Title" value="' + h(it.title || '') + '">');
                        t.addEventListener('input', (e) => { it.title = e.target.value; changed(); });
                        w.appendChild(t);
                        w.appendChild(richEditor(it.html || '', true, (v) => { it.html = v; changed(); }));
                        const l = el('<div class="nlk-row2"><input class="nlk-in" placeholder="Link" value="' + h(it.url || '') + '"><input class="nlk-in" placeholder="Link words" value="' + h(it.label || '') + '"></div>');
                        l.children[0].addEventListener('input', (e) => { it.url = e.target.value; changed(); });
                        l.children[1].addEventListener('input', (e) => { it.label = e.target.value; changed(); });
                        w.appendChild(l);
                        grid.appendChild(w);
                    });
                }
            });
            box.appendChild(grid);
        }

        function itemsEditor(b, changed) {
            const w = el('<div class="nlk-field"><span>Lines</span><div class="nlk-items"></div><button type="button" class="nlk-btn is-sm" style="justify-self:start">' + ic('plus') + 'Add a line</button></div>');
            const box = $('.nlk-items', w);
            const paint = (focusAt) => {
                box.innerHTML = '';
                b.items.forEach((txt, i) => {
                    const row = el('<div class="nlk-line"><div class="nlk-grow"></div><button type="button" class="nlk-btn is-sm is-icon is-ghost is-danger" title="Remove">' + ic('close') + '</button></div>');
                    const ed = richEditor(txt, true, (v) => { b.items[i] = v; changed(); }, () => { b.items.splice(i + 1, 0, ''); paint(i + 1); changed(); });
                    $('.nlk-grow', row).appendChild(ed);
                    $('button', row).addEventListener('click', () => { b.items.splice(i, 1); paint(); changed(); });
                    box.appendChild(row);
                    if (focusAt === i) setTimeout(() => $('.nlk-rt-ed', ed).focus(), 30);
                });
            };
            paint();
            w.lastElementChild.addEventListener('click', () => { b.items.push(''); paint(b.items.length - 1); changed(); });
            return w;
        }

        /* ------------------------------------------------ settings pane */
        function paintSettings() {
            if (onb) { paintOnboardSettings(); return; }
            const segs = S.boot.segments;
            const tiers = segs.filter((s) => s.group === 'tier');
            const flags = segs.filter((s) => s.group === 'flag');
            const aud = E.audience || ['all'];
            const isAll = aud.indexOf('all') >= 0;
            const chip = (s, on) => '<button type="button" class="nlk-chipb' + (on ? ' is-on' : '') + '" data-seg="' + s.key + '" title="' + h(s.line) + '">' + dot(s.key) + h(s.name) + ' <small>' + s.count + '</small></button>';
            setPane.innerHTML =
                '<div class="nlk-box"><h4>The inbox line</h4>' +
                '  <div class="nlk-field"><span>Subject <em data-cnt></em></span><div class="nlk-line"><input class="nlk-in nlk-grow" data-f="subject" value="' + h(E.subject) + '" placeholder="What the inbox shows first"><button type="button" class="nlk-btn is-sm" data-ins="subject" title="Insert a field Acumbamail fills in">' + ic('field') + 'Field</button></div></div>' +
                '  <div class="nlk-field"><span>Preview line <em>(the grey words after the subject)</em></span><div class="nlk-line"><input class="nlk-in nlk-grow" data-f="preheader" value="' + h(E.preheader || '') + '" placeholder="One more sentence to make them open it"><button type="button" class="nlk-btn is-sm" data-ins="preheader" title="Insert a field Acumbamail fills in">' + ic('field') + 'Field</button></div></div>' +
                '  <small class="nlk-hint" style="margin:0">A field like <b>*|GREET|*</b> becomes each person\'s first name (or "kaibigan") when Acumbamail sends. The preview and tests show a sample.</small>' +
                '</div>' +
                '<div class="nlk-box"><h4>Priority</h4><div class="nlk-seg" data-pri style="justify-self:start">' + ['high', 'news', 'regular'].map((p) => '<button type="button" data-v="' + p + '"' + (E.priority === p ? ' class="is-on"' : '') + '>' + PRI[p].short + '</button>').join('') + '</div><small class="nlk-hint" style="margin:0" data-prihint></small></div>' +
                '<div class="nlk-box"><h4>Who gets it</h4>' +
                '  <div class="nlk-chips">' + chip(segs.find((s) => s.key === 'all'), isAll) + '</div>' +
                '  <div class="nlk-field"><span>Or by plan</span><div class="nlk-chips">' + tiers.map((s) => chip(s, !isAll && aud.indexOf(s.key) >= 0)).join('') + '</div></div>' +
                '  <div class="nlk-field"><span>Or by what they bought</span><div class="nlk-chips">' + flags.map((s) => chip(s, !isAll && aud.indexOf(s.key) >= 0)).join('') + '</div><small>An email for these goes on a day when every plan group is free, since a buyer can be on any plan.</small></div>' +
                '</div>' +
                '<div class="nlk-box" data-when><h4>When</h4></div>' +
                '<div class="nlk-box"><h4>A note for the team</h4><textarea class="nlk-in" data-f="note" rows="3" placeholder="Only you see this">' + h(E.note || '') + '</textarea></div>' +
                (E.id && E.campaigns && E.campaigns.length ? '<div class="nlk-box"><h4>Campaigns made</h4><div class="nlk-camps">' + E.campaigns.map((c) => '<div><span class="nlk-pill ' + (c.status === 'created' ? 'st-queued' : 'st-expired') + '">' + (c.status === 'created' ? 'Made' : 'Failed') + '</span><b>' + h(dayWords(c.at, true)) + '</b> ' + h(c.cells) + (c.campaignId ? ' · Acumbamail #' + c.campaignId : '') + (c.error ? ' · ' + h(c.error) : '') + '</div>').join('') + '</div></div>' : '') +
                (E.id ? '<div class="nlk-box"><h4>Remove</h4><button type="button" class="nlk-btn is-danger" data-del style="justify-self:start">' + ic('trash') + 'Remove this email</button></div>' : '');

            $$('[data-ins]', setPane).forEach((b) => b.addEventListener('click', () => {
                const input = $('[data-f="' + b.dataset.ins + '"]', setPane);
                fieldMenu(b, ['text'], (t) => insertAt(input, t.tag));
            }));
            const cnt = () => { $('[data-cnt]', setPane).textContent = '(' + (E.subject || '').length + ' letters' + ((E.subject || '').length > 60 ? ', long for a phone' : '') + ')'; };
            cnt();
            $$('[data-f]', setPane).forEach((i) => i.addEventListener('input', () => { E[i.dataset.f] = i.value; if (i.dataset.f === 'subject') cnt(); mark(); if (i.dataset.f !== 'note') preview(); }));
            const priHint = () => { $('[data-prihint]', setPane).textContent = PRI[E.priority].line + '.'; };
            priHint();
            $$('[data-pri] button', setPane).forEach((b) => b.addEventListener('click', () => {
                E.priority = b.dataset.v;
                $$('[data-pri] button', setPane).forEach((x) => x.classList.toggle('is-on', x === b));
                if (E.priority === 'news' && !E.newsDate) E.newsDate = S.boot.today;
                priHint(); paintWhen(); sub(); mark();
            }));
            $$('[data-seg]', setPane).forEach((b) => b.addEventListener('click', () => {
                const k = b.dataset.seg;
                let a = (E.audience || []).filter((x) => x !== 'all');
                if (k === 'all') a = ['all'];
                else if (k === 'paid' || k === 'credits') a = a.indexOf(k) >= 0 ? [] : [k];
                else { a = a.filter((x) => x !== 'paid' && x !== 'credits'); a = a.indexOf(k) >= 0 ? a.filter((x) => x !== k) : a.concat(k); }
                if (!a.length || TIERS.every((t) => a.indexOf(t) >= 0)) a = ['all'];
                E.audience = a;
                $$('[data-seg]', setPane).forEach((x) => x.classList.toggle('is-on', a.indexOf(x.dataset.seg) >= 0));
                mark();
            }));
            if ($('[data-del]', setPane)) $('[data-del]', setPane).addEventListener('click', async () => {
                if (!(await confirmBox('Remove this email?', 'It leaves the line. Campaigns already made at Acumbamail stay there.', 'Remove', true))) return;
                try { await call('email/' + E.id + '/delete', { body: {} }); dirty = false; toast('Removed.'); close(true); } catch (e) { toast(e.message, true); }
            });
            paintWhen();
        }

        /* The old list's email: only its inbox line and a note. Who gets it and when is the Old list tab's. */
        function paintOnboardSettings() {
            setPane.innerHTML =
                '<div class="nlk-box"><h4>The inbox line</h4>' +
                '  <div class="nlk-field"><span>Subject <em data-cnt></em></span><div class="nlk-line"><input class="nlk-in nlk-grow" data-f="subject" value="' + h(E.subject) + '" placeholder="What the inbox shows first"><button type="button" class="nlk-btn is-sm" data-ins="subject" title="Insert a field">' + ic('field') + 'Field</button></div></div>' +
                '  <div class="nlk-field"><span>Preview line <em>(the grey words after the subject)</em></span><div class="nlk-line"><input class="nlk-in nlk-grow" data-f="preheader" value="' + h(E.preheader || '') + '" placeholder="One more sentence to make them open it"><button type="button" class="nlk-btn is-sm" data-ins="preheader" title="Insert a field">' + ic('field') + 'Field</button></div></div>' +
                '  <small class="nlk-hint" style="margin:0">A field like <b>*|GREET|*</b> becomes each person\'s first name (or "kaibigan"). The preview and tests show a sample.</small>' +
                '</div>' +
                '<div class="nlk-box"><h4>Who gets it, and when</h4><small class="nlk-hint" style="margin:0">The old list, one person at a time, from the old list\'s own sender, in the order and with the waits set on the <b>Onboard an old list</b> tab. The footer says why they got it, with your postal address, and the line above it says a click joins the newsletter. Change those words in that tab\'s Settings.</small></div>' +
                '<div class="nlk-box"><h4>A note for the team</h4><textarea class="nlk-in" data-f="note" rows="3" placeholder="Only you see this">' + h(E.note || '') + '</textarea></div>';
            $$('[data-ins]', setPane).forEach((b) => b.addEventListener('click', () => {
                const input = $('[data-f="' + b.dataset.ins + '"]', setPane);
                fieldMenu(b, ['text'], (t) => insertAt(input, t.tag));
            }));
            const cnt = () => { $('[data-cnt]', setPane).textContent = '(' + (E.subject || '').length + ' letters' + ((E.subject || '').length > 60 ? ', long for a phone' : '') + ')'; };
            cnt();
            $$('[data-f]', setPane).forEach((i) => i.addEventListener('input', () => { E[i.dataset.f] = i.value; if (i.dataset.f === 'subject') cnt(); mark(); if (i.dataset.f !== 'note') preview(); }));
        }

        function paintWhen() {
            const box = $('[data-when]', setPane);
            const today = S.boot.today;
            let html = '<h4>When</h4>';
            if (E.priority === 'news') {
                html += '<label class="nlk-field"><span>The news of</span><input type="date" class="nlk-in" data-w="newsDate" value="' + h(E.newsDate || today) + '"></label><small>News goes only on its own day and is gone after it, even if a high priority email took the day.</small>';
            } else if (E.priority === 'regular') {
                html += '<label class="nlk-line" style="font-weight:800;font-size:13.5px"><button type="button" class="nlk-switch' + (E.sendOn ? ' is-on' : '') + '" data-day></button><span>Only on a certain day</span></label>' +
                    '<label class="nlk-field' + (E.sendOn ? '' : ' nlk-hide') + '" data-dayf><span>The day</span><input type="date" class="nlk-in" data-w="sendOn" min="' + today + '" value="' + h(E.sendOn || '') + '"></label>' +
                    '<small>Without a day, it waits its turn in the line. With one, it goes that day ahead of the line (a holiday greeting), and is gone if the day passes.</small>';
            } else {
                const mode = E.sendAt ? 'at' : (E.sendOn ? 'on' : 'next');
                html += '<div class="nlk-seg" data-mode style="justify-self:start;flex-wrap:wrap">' +
                    [['next', 'Next daily send'], ['on', 'On a day'], ['at', 'At an exact time']].map(([v, t]) => '<button type="button" data-v="' + v + '"' + (mode === v ? ' class="is-on"' : '') + '>' + t + '</button>').join('') + '</div>' +
                    '<label class="nlk-field' + (mode === 'on' ? '' : ' nlk-hide') + '" data-mf="on"><span>The day</span><input type="date" class="nlk-in" data-w="sendOn" min="' + today + '" value="' + h(E.sendOn || '') + '"></label>' +
                    '<label class="nlk-field' + (mode === 'at' ? '' : ' nlk-hide') + '" data-mf="at"><span>Date and time (Philippine time)</span><input type="datetime-local" class="nlk-in" data-w="sendAt" value="' + h(E.sendAt ? E.sendAt.replace(' ', 'T').slice(0, 16) : '') + '"></label>' +
                    '<small data-modehint></small>';
            }
            box.innerHTML = html;
            $$('[data-w]', box).forEach((i) => i.addEventListener('change', () => { E[i.dataset.w] = i.value ? i.value.replace('T', ' ') : null; mark(); }));
            const day = $('[data-day]', box);
            if (day) day.addEventListener('click', () => {
                const on = !day.classList.contains('is-on');
                day.classList.toggle('is-on', on);
                $('[data-dayf]', box).classList.toggle('nlk-hide', !on);
                if (!on) E.sendOn = null;
                mark();
            });
            const hint = $('[data-modehint]', box);
            const say = (m) => {
                if (!hint) return;
                hint.textContent = { next: 'Goes on the next daily send (' + S.boot.plan.sendAt + '), ahead of everything else.', on: 'Goes with that day\'s daily send, ahead of everything else, and is gone if the day passes.', at: 'Goes at that exact time as its own campaign, beside the day\'s email: the one case where someone gets two emails in a day.' }[m];
            };
            say(E.sendAt ? 'at' : (E.sendOn ? 'on' : 'next'));
            $$('[data-mode] button', box).forEach((b) => b.addEventListener('click', () => {
                const m = b.dataset.v;
                $$('[data-mode] button', box).forEach((x) => x.classList.toggle('is-on', x === b));
                $$('[data-mf]', box).forEach((f) => f.classList.toggle('nlk-hide', f.dataset.mf !== m));
                if (m !== 'on') E.sendOn = null;
                if (m !== 'at') E.sendAt = null;
                if (m === 'on') E.sendOn = $('[data-mf="on"] input', box).value || null;
                if (m === 'at') { const v = $('[data-mf="at"] input', box).value; E.sendAt = v ? v.replace('T', ' ') : null; }
                say(m);
                mark();
            }));
        }

        /* ------------------------------------------------ chrome */
        function showSide(which) {
            side = which;
            $$('[data-side]', L).forEach((b) => b.classList.toggle('is-on', b.dataset.side === which));
            pane.classList.toggle('nlk-hide', which !== 'blocks');
            setPane.classList.toggle('nlk-hide', which !== 'settings');
        }
        function showMob(which) {
            $('.nlk-bld-body', L).dataset.show = which;
            $$('[data-mob] button', L).forEach((b) => b.classList.toggle('is-on', b.dataset.v === which));
        }
        $$('[data-side]', L).forEach((b) => b.addEventListener('click', () => showSide(b.dataset.side)));
        $$('[data-mob] button', L).forEach((b) => b.addEventListener('click', () => showMob(b.dataset.v)));
        $$('[data-dev] button', L).forEach((b) => b.addEventListener('click', () => {
            phone = b.dataset.v === 'phone';
            $$('[data-dev] button', L).forEach((x) => x.classList.toggle('is-on', x === b));
            $('[data-wrap]', L).classList.toggle('is-phone', phone);
        }));
        $$('[data-sch] button', L).forEach((b) => b.addEventListener('click', () => {
            scheme = b.dataset.v;
            $$('[data-sch] button', L).forEach((x) => x.classList.toggle('is-on', x === b));
            preview();
        }));
        $$('[data-tv] button', L).forEach((b) => b.addEventListener('click', () => {
            textView = b.dataset.v === 'text';
            $$('[data-tv] button', L).forEach((x) => x.classList.toggle('is-on', x === b));
            $('[data-wrap]', L).classList.toggle('nlk-hide', textView);
            $('[data-textv]', L).classList.toggle('nlk-hide', !textView);
            preview();
        }));
        $('[data-title]', L).addEventListener('input', (e) => { E.title = e.target.value; mark(); });
        $('[data-inline]', L).addEventListener('click', (e) => { e.currentTarget.classList.toggle('is-on'); sub(); mark(); });

        async function save(silent) {
            if (locked) { toast('This one is already with Acumbamail for its time, so it can no longer change.', true); return false; }
            const btn = $('[data-save]', L);
            const status = !onb && $('[data-inline]', L).classList.contains('is-on') ? 'queued' : 'draft';
            const body = { email: Object.assign({}, E, { status, content: isAcumba ? undefined : E.content, campaigns: undefined }) };
            const ok = await busy(btn, async () => {
                const r = await call('email', { body });
                const fresh = r.data.email;
                E.id = fresh.id; E.status = fresh.status; E.position = fresh.position; E.sentCells = fresh.sentCells;
                dirty = false;
                btn.textContent = 'Saved';
                btn.classList.remove('is-gold');
                sub();
                if (!silent) toast(r.message);
                refresh(false);
                if (S.tab === E.priority || !silent) loadList();
                if (opts.onSaved) { try { opts.onSaved(fresh); } catch (x) { /* the caller's own trouble */ } }
                return true;
            });
            return !!ok;
        }
        L._save = () => save(false);
        $('[data-save]', L).addEventListener('click', () => save(false));
        $('[data-test]', L).addEventListener('click', async () => {
            if (!E.id || dirty) { if (!(await save(true))) return; }
            testDialog(E, isAcumba ? null : () => E.content);
        });

        async function close(force) {
            if (!force && dirty && !(await confirmBox('Leave without saving?', 'Your changes to this email will be lost.', 'Leave', true))) return;
            NLK._bld = null;
            L._close();
        }
        $('[data-back]', L).addEventListener('click', () => close(false));
        L._esc = () => close(false);

        NLK._bld = { pick: (id, fromFrame) => pick(id, fromFrame, true) };
        paintBlocks();
        paintSettings();
        if (isAcumba) showSide('settings');
        if (locked) toast('This one is already with Acumbamail for its time: you can look, not change.', true);
        preview();
    }

    /* ------------------------------------------------------- shared inputs */

    function richEditor(html, inline, onChange, onEnter) {
        const w = el('<div class="nlk-rt"><div class="nlk-rt-bar">' +
            '<button type="button" data-c="bold" title="Bold"><b>B</b></button>' +
            '<button type="button" data-c="italic" title="Italic"><i>I</i></button>' +
            '<button type="button" data-c="underline" title="Underline"><u>U</u></button>' +
            '<button type="button" data-c="link" title="Link">' + ic('link') + '</button>' +
            (inline ? '' : '<button type="button" data-c="insertUnorderedList" title="Bullets">&bull;</button><button type="button" data-c="insertOrderedList" title="Numbers">1.</button>') +
            '<button type="button" data-c="removeFormat" title="Plain">&times;</button>' +
            '<button type="button" data-c="field" title="Insert a field Acumbamail fills in (a first name, a link)">' + ic('field') + '</button>' +
            '</div><div class="nlk-rt-ed' + (inline ? ' is-one' : '') + '" contenteditable="true" data-ph="Type here"></div></div>');
        const ed = $('.nlk-rt-ed', w);
        ed.innerHTML = html || '';
        const emit = () => {
            let v = ed.innerHTML.replace(/<span[^>]*>|<\/span>/gi, '').replace(/<(\/?)div>/gi, '<$1p>').replace(/&nbsp;/g, ' ');
            if (inline) v = v.replace(/<\/?p>/gi, ' ').replace(/<br\s*\/?>\s*$/i, '').trim();
            if (!strip(v)) v = '';
            onChange(v);
        };
        ed.addEventListener('input', emit);
        ed.addEventListener('paste', (e) => {
            e.preventDefault();
            const t = (e.clipboardData || window.clipboardData).getData('text/plain');
            document.execCommand('insertText', false, t);
        });
        ed.addEventListener('keydown', (e) => {
            if (e.key === 'Enter' && inline) { e.preventDefault(); if (onEnter) onEnter(); }
        });
        $$('[data-c]', w).forEach((b) => {
            b.addEventListener('mousedown', (e) => e.preventDefault());
            b.addEventListener('click', async () => {
                ed.focus();
                const c = b.dataset.c;
                if (c === 'field') {
                    // Where the cursor was in this editor (or its end), since the menu takes the focus.
                    const sel0 = window.getSelection();
                    const range = sel0.rangeCount && ed.contains(sel0.getRangeAt(0).commonAncestorContainer) ? sel0.getRangeAt(0).cloneRange() : null;
                    fieldMenu(b, ['text', 'link'], (t) => {
                        ed.focus();
                        const sel = window.getSelection();
                        sel.removeAllRanges();
                        if (range) sel.addRange(range);
                        else { const r = document.createRange(); r.selectNodeContents(ed); r.collapse(false); sel.addRange(r); }
                        if (t.kind === 'link') {
                            if (range && !range.collapsed) document.execCommand('createLink', false, t.tag);
                            else document.execCommand('insertHTML', false, '<a href="' + t.tag + '">' + h(LINK_WORDS[t.tag] || t.label) + '</a>');
                        } else {
                            document.execCommand('insertText', false, t.tag);
                        }
                        emit();
                    });
                    return;
                }
                if (c === 'link') {
                    const range = window.getSelection().rangeCount ? window.getSelection().getRangeAt(0).cloneRange() : null;
                    const url = await askText('Add a link', 'The address', 'https://', 'https://anee.io/...');
                    ed.focus();
                    if (range) { const s = window.getSelection(); s.removeAllRanges(); s.addRange(range); }
                    if (url) {
                        if (range && range.collapsed) document.execCommand('insertHTML', false, '<a href="' + h(url) + '">' + h(url) + '</a>');
                        else document.execCommand('createLink', false, url);
                    }
                } else {
                    document.execCommand(c, false, null);
                }
                emit();
            });
        });
        return w;
    }

    function imgPicker(value, onChange) {
        const w = el('<div class="nlk-imgpick"><span class="nlk-thumb"></span><input class="nlk-in" placeholder="Paste a picture link, or upload" style="flex:1;min-width:0"><button type="button" class="nlk-btn is-sm" title="Upload a picture">' + ic('upload') + '<span>Upload</span></button><input type="file" accept="image/jpeg,image/png,image/gif" hidden></div>');
        const thumb = $('.nlk-thumb', w);
        const inp = $('.nlk-in', w);
        const file = $('input[type=file]', w);
        const set = (u, emit) => { inp.value = u || ''; thumb.style.backgroundImage = u ? 'url("' + String(u).replace(/"/g, '%22') + '")' : ''; if (emit) onChange(u || ''); };
        set(value, false);
        inp.addEventListener('input', debounce(() => set(inp.value.trim(), true), 350));
        $('button', w).addEventListener('click', () => file.click());
        file.addEventListener('change', async () => {
            const f = file.files[0];
            if (!f) return;
            const fd = new FormData();
            fd.append('file', f);
            await busy($('button', w), async () => {
                const r = await call('upload', { form: fd });
                set(r.data.url, true);
                toast('Picture uploaded.');
            });
            file.value = '';
        });
        return w;
    }

    function faces(box, value, allowNone, onPick) {
        const list = (S.boot && S.boot.faces) || ['happy'];
        const base = (S.boot && S.boot.faceBase) || 'https://anee.io/images/anee/emoji/';
        box.innerHTML = (allowNone ? '<button type="button" class="nlk-face is-none' + (!value ? ' is-on' : '') + '" data-f="">None</button>' : '') +
            list.map((f) => '<button type="button" class="nlk-face' + (value === f ? ' is-on' : '') + '" data-f="' + f + '" title="' + f + '"><img src="' + base + f + '.png" alt="' + f + '" loading="lazy"></button>').join('');
        $$('.nlk-face', box).forEach((b) => b.addEventListener('click', () => {
            $$('.nlk-face', box).forEach((x) => x.classList.toggle('is-on', x === b));
            onPick(b.dataset.f);
        }));
    }

    /* ================================================================ theme */

    const SAMPLE = {
        kicker: 'Kwentong bukid', headline: 'Ganito ang itsura ng bawat email', face: 'happy', hero: { src: 'https://anee.io/images/site/fields-aerial.jpg', alt: 'Palayan', link: '' },
        blocks: [
            { id: 's1', type: 'text', html: '<p>Magandang araw, kasama! Ang kulay, ang letra at ang hugis dito ay para sa <b>lahat</b> ng email na hindi pa naipapadala.</p>' },
            { id: 's2', type: 'heading', text: 'Isang pamagat sa gitna', size: 'md' },
            { id: 's3', type: 'list', style: 'check', items: ['Isang hakbang', 'Isa pang hakbang'] },
            { id: 's4', type: 'callout', tone: 'leaf', title: 'Tip', html: '<p>Ang panel na ito ay sumusunod sa kulay ng panel.</p>' },
            { id: 's5', type: 'anee', face: 'idea', html: '<p>Ako ito, si Anee.</p>' },
            { id: 's6', type: 'button', label: 'Buksan ang anee.io', url: 'https://anee.io', align: 'left', style: 'solid' },
            { id: 's7', type: 'divider', style: 'leaf' },
            { id: 's8', type: 'social', title: 'Sumama sa amin' },
        ],
    };
    const PRESETS = [
        ['anee.io', null],
        ['Palay gold', { header: '#5a4410', headerTo: '#8a6a1a', accent: '#f2c230', accentTo: '#e8a317', buttonText: '#3b2c06', link: '#8a5a00', panel: '#fdf6dc', paper: '#f7f2e4' }],
        ['Sky and field', { header: '#16425b', headerTo: '#2f6690', accent: '#9fd356', accentTo: '#3a7d44', buttonText: '#0f2a3a', link: '#2f6690', panel: '#eaf4ee', paper: '#eef3f6' }],
        ['Night field', { header: '#0f150b', headerTo: '#2B3A1C', accent: '#87B84C', accentTo: '#E8BE1C', buttonText: '#0f150b', link: '#3d6b22', panel: '#eef5e4', paper: '#e6ebe0' }],
    ];
    const COLORS = [['header', 'Top band'], ['headerTo', 'Top band fades to'], ['accent', 'Buttons and stripe'], ['accentTo', 'Stripe fades to'], ['buttonText', 'Button words'], ['link', 'Links'], ['text', 'Words'], ['muted', 'Small words'], ['paper', 'Around the email'], ['card', 'The email'], ['panel', 'Panels'], ['line', 'Lines']];

    function openTheme() {
        const T = clone(S.boot.theme);
        let dirty = false;
        const L = layer('is-full', '<div class="nlk-bld" role="dialog" aria-modal="true">' +
            '<div class="nlk-bld-top"><button type="button" class="nlk-btn is-icon" data-back title="Back">' + ic('back') + '</button>' +
            '<div class="nlk-bld-title"><input value="The design" readonly tabindex="-1"><small>One design for every email not sent yet: colors, letters, logo and footer.</small></div>' +
            '<div class="nlk-seg nlk-mob-switch" data-mob><button type="button" data-v="edit" class="is-on">Edit</button><button type="button" data-v="view">Preview</button></div>' +
            '<button type="button" class="nlk-btn" data-reset>Back to the anee.io look</button><button type="button" class="nlk-btn is-gold" data-save>Save the design</button></div>' +
            '<div class="nlk-bld-body" data-show="edit"><aside class="nlk-bld-side"><div class="nlk-side-pane" data-form></div></aside>' +
            '<main class="nlk-bld-view"><div class="nlk-view-bar"><span class="nlk-grow">A sample email in this design</span><div class="nlk-seg" data-sch><button type="button" data-v="light"' + (appDark() ? '' : ' class="is-on"') + '>Light inbox</button><button type="button" data-v="dark"' + (appDark() ? ' class="is-on"' : '') + '>Dark inbox</button></div><div class="nlk-seg" data-dev><button type="button" data-v="desk" class="is-on">Desktop</button><button type="button" data-v="phone">Phone</button></div></div>' +
            '<div class="nlk-frame-wrap" data-wrap><iframe class="nlk-frame" title="Design preview" data-frame></iframe></div></main></div></div>');
        const form = $('[data-form]', L);
        const frame = $('[data-frame]', L);
        const mark = () => { dirty = true; };
        let pv = 0;
        let scheme = appDark() ? 'dark' : 'light';
        const preview = debounce(async () => {
            const my = ++pv;
            try {
                const r = await call('preview', { body: { email: { subject: 'Sample', preheader: '', content: SAMPLE }, theme: T, scheme } });
                if (my === pv) frame.srcdoc = r.data.html;
            } catch (e) { toast(e.message, true); }
        }, 300);

        function paint() {
            const fonts = S.boot.fonts;
            form.innerHTML =
                '<div class="nlk-box"><h4>Ready made looks</h4><div class="nlk-presets">' + PRESETS.map(([n, p], i) => {
                    const c = Object.assign({}, S.boot.themeDefaults, p || {});
                    return '<button type="button" class="nlk-preset" data-preset="' + i + '"><i><span style="background:' + c.header + '"></span><span style="background:' + c.accent + '"></span><span style="background:' + c.accentTo + '"></span></i>' + h(n) + '</button>';
                }).join('') + '</div></div>' +
                '<div class="nlk-box"><h4>Colors</h4><div class="nlk-colors">' + COLORS.map(([k, n]) => '<label class="nlk-color"><input type="color" data-c="' + k + '" value="' + h(T[k] || '#ffffff') + '"><div><b>' + h(n) + '</b><input type="text" data-ct="' + k + '" value="' + h(T[k] || '') + '" maxlength="7"></div></label>').join('') + '</div>' +
                '<label class="nlk-line" style="font-size:13px;font-weight:700"><button type="button" class="nlk-switch' + (T.headerTo ? ' is-on' : '') + '" data-grad></button>The top band fades from one color to the other</label></div>' +
                '<div class="nlk-box"><h4>Letters and shape</h4>' +
                '<label class="nlk-field"><span>Letters</span><select class="nlk-in" data-t="font">' + Object.keys(fonts).map((k) => '<option value="' + k + '"' + (T.font === k ? ' selected' : '') + '>' + h(fonts[k]) + '</option>').join('') + '</select></label>' +
                '<label class="nlk-field"><span>Corner roundness: <em data-rv="radius">' + T.radius + ' px</em></span><input type="range" min="0" max="32" data-t="radius" value="' + T.radius + '"></label>' +
                '<label class="nlk-field"><span>Button roundness: <em data-rv="buttonRadius">' + (T.buttonRadius >= 99 ? 'pill' : T.buttonRadius + ' px') + '</em></span><input type="range" min="0" max="40" data-t="buttonRadius" value="' + Math.min(40, T.buttonRadius) + '"></label></div>' +
                '<div class="nlk-box"><h4>Brand</h4><div class="nlk-field"><span>Logo on the top band <em>(white on dark works best)</em></span><div data-logo></div></div>' +
                '<label class="nlk-field"><span>Logo width: <em data-rv="logoWidth">' + T.logoWidth + ' px</em></span><input type="range" min="60" max="260" data-t="logoWidth" value="' + T.logoWidth + '"></label>' +
                '<label class="nlk-field"><span>The line beside anee.io at the bottom</span><input class="nlk-in" data-t="tagline" value="' + h(T.tagline) + '"></label>' +
                '<label class="nlk-field"><span>Sign off under every email <em>(optional)</em></span><textarea class="nlk-in" rows="2" data-t="signature" placeholder="Kasama mo sa bukid,&#10;John">' + h(T.signature) + '</textarea></label>' +
                '<label class="nlk-field"><span>Why they get it (footer)</span><textarea class="nlk-in" rows="2" data-t="footer">' + h(T.footer) + '</textarea></label></div>' +
                '<div class="nlk-box"><h4>Links in the footer and the Social block</h4>' +
                ['website', 'facebook', 'youtube', 'tiktok'].map((k) => '<label class="nlk-field"><span>' + ({ website: 'Website', facebook: 'Facebook page', youtube: 'YouTube channel', tiktok: 'TikTok' })[k] + '</span><input class="nlk-in" data-t="' + k + '" value="' + h(T[k]) + '" placeholder="https://"></label>').join('') + '</div>';

            $$('[data-c]', form).forEach((i) => i.addEventListener('input', () => { T[i.dataset.c] = i.value; $('[data-ct="' + i.dataset.c + '"]', form).value = i.value; if (i.dataset.c === 'headerTo') $('[data-grad]', form).classList.add('is-on'); mark(); preview(); }));
            $$('[data-ct]', form).forEach((i) => i.addEventListener('input', () => { if (/^#[0-9a-f]{6}$/i.test(i.value)) { T[i.dataset.ct] = i.value.toLowerCase(); $('[data-c="' + i.dataset.ct + '"]', form).value = i.value; mark(); preview(); } }));
            $('[data-grad]', form).addEventListener('click', (e) => {
                const on = !e.currentTarget.classList.contains('is-on');
                e.currentTarget.classList.toggle('is-on', on);
                T.headerTo = on ? ($('[data-c="headerTo"]', form).value || '#44632a') : '';
                mark(); preview();
            });
            $$('[data-t]', form).forEach((i) => i.addEventListener('input', () => {
                const k = i.dataset.t;
                T[k] = i.type === 'range' ? +i.value : i.value;
                if (k === 'buttonRadius' && +i.value >= 40) T[k] = 999;
                const rv = $('[data-rv="' + k + '"]', form);
                if (rv) rv.textContent = k === 'buttonRadius' && T[k] >= 99 ? 'pill' : T[k] + ' px';
                mark(); preview();
            }));
            $('[data-logo]', form).appendChild(imgPicker(T.logo, (u) => { T.logo = u; mark(); preview(); }));
            $$('[data-preset]', form).forEach((b) => b.addEventListener('click', () => {
                const p = PRESETS[+b.dataset.preset][1];
                Object.assign(T, S.boot.themeDefaults && p === null ? pick(S.boot.themeDefaults, COLORS.map((c) => c[0])) : p);
                paint(); mark(); preview();
            }));
        }
        const pick = (o, keys) => keys.reduce((a, k) => { a[k] = o[k]; return a; }, {});
        paint();
        preview();

        $$('[data-mob] button', L).forEach((b) => b.addEventListener('click', () => { $('.nlk-bld-body', L).dataset.show = b.dataset.v; $$('[data-mob] button', L).forEach((x) => x.classList.toggle('is-on', x === b)); }));
        $$('[data-dev] button', L).forEach((b) => b.addEventListener('click', () => { $$('[data-dev] button', L).forEach((x) => x.classList.toggle('is-on', x === b)); $('[data-wrap]', L).classList.toggle('is-phone', b.dataset.v === 'phone'); }));
        $$('[data-sch] button', L).forEach((b) => b.addEventListener('click', () => { scheme = b.dataset.v; $$('[data-sch] button', L).forEach((x) => x.classList.toggle('is-on', x === b)); preview(); }));
        const save = async () => {
            await busy($('[data-save]', L), async () => {
                const r = await call('theme', { body: { theme: T } });
                S.boot.theme = r.data.theme;
                dirty = false;
                toast(r.message);
            });
        };
        L._save = save;
        $('[data-save]', L).addEventListener('click', save);
        $('[data-reset]', L).addEventListener('click', async () => {
            if (!(await confirmBox('Back to the anee.io look?', 'Every color, the letters, the logo and the footer go back to how anee.io ships them. It applies when you save.', 'Use it'))) return;
            Object.assign(T, clone(S.boot.themeDefaults));
            paint(); mark(); preview();
        });
        const close = async () => {
            if (dirty && !(await confirmBox('Leave without saving?', 'Your design changes will be lost.', 'Leave', true))) return;
            L._close();
        };
        $('[data-back]', L).addEventListener('click', close);
        L._esc = close;
    }


    /* ====================================================== the nurture funnel */
    /* 2026-12-03, the owner: "all new subscribers will undergo a general nurture
       funnel ... graphics showing how many per email step and who are the users
       who got the email, open rate", then "like keap or infusion where you can
       create drag drop with arrows and connect them". The view: the switch and
       the numbers on top, then the flow builder (blocks dragged from the bar,
       arrows drawn from a block's dot to another block, a panel for the block
       you tap, saved as a draft as you go, live only when published), then the
       thirty days, how far people get, the live feed and the people. */

    Object.assign(I, {
        split: '<circle cx="6" cy="5" r="2.2"/><circle cx="6" cy="19" r="2.2"/><circle cx="18" cy="12" r="2.2"/><path d="M8 6.5c4 1 3 5.5 7.8 5.5M8 17.5c4-1 3-5.5 7.8-5.5"/>',
        flag: '<path d="M5 21V4M5 4h11l-2 4 2 4H5"/>',
        stop: '<circle cx="12" cy="12" r="9"/><rect x="9" y="9" width="6" height="6" rx="1"/>',
        play: '<circle cx="12" cy="12" r="9"/><path d="M10 8.5l6 3.5-6 3.5z"/>',
        zin: '<circle cx="11" cy="11" r="7"/><path d="M20 20l-3.5-3.5M8 11h6M11 8v6"/>',
        zout: '<circle cx="11" cy="11" r="7"/><path d="M20 20l-3.5-3.5M8 11h6"/>',
        fit: '<path d="M4 9V5a1 1 0 011-1h4M15 4h4a1 1 0 011 1v4M20 15v4a1 1 0 01-1 1h-4M9 20H5a1 1 0 01-1-1v-4"/>',
        expand: '<path d="M15 3h6v6M9 21H3v-6M21 3l-7 7M3 21l7-7"/>',
        shrink: '<path d="M4 14h6v6M20 10h-6V4M14 10l7-7M3 21l7-7"/>',
        undo: '<path d="M9 14L4 9l5-5"/><path d="M4 9h10.5a5.5 5.5 0 010 11H11"/>',
        redo: '<path d="M15 14l5-5-5-5"/><path d="M20 9H9.5a5.5 5.5 0 000 11H13"/>',
        tree: '<rect x="3" y="9" width="6" height="6" rx="1.5"/><rect x="15" y="3" width="6" height="6" rx="1.5"/><rect x="15" y="15" width="6" height="6" rx="1.5"/><path d="M9 12h3M12 6v12M12 6h3M12 18h3"/>',
        dup: '<rect x="8" y="8" width="13" height="13" rx="2"/><path d="M16 8V5a2 2 0 00-2-2H5a2 2 0 00-2 2v9a2 2 0 002 2h3"/>',
        warn: '<path d="M12 9v4M12 17h.01"/><path d="M10.3 3.9L1.8 18a2 2 0 001.7 3h17a2 2 0 001.7-3L13.7 3.9a2 2 0 00-3.4 0z"/>',
    });

    const F = { data: null, open: {}, people: { q: '', status: '', page: 1 }, timer: null, seq: 0 };
    const nf = (n) => (n == null ? '–' : Number(n).toLocaleString('en-US'));
    const pct = (a, b) => (b ? Math.round((1000 * a) / b) / 10 : null);
    const pctWords = (v) => (v == null ? '–' : (v % 1 === 0 ? v.toFixed(0) : v.toFixed(1)) + '%');
    const P_STATUS = { active: ['is-ok', 'In the funnel'], done: ['is-gold', 'Finished'], unsubscribed: ['is-bad', 'Unsubscribed'], stopped: ['is-bad', 'Stopped'] };
    const WHO_WORDS = { everyone: 'Everyone who subscribes', members: 'Members only', leads: 'Visitors without an account' };
    const PLAN_WORDS = { nonusers: 'Not a member', free: 'Libre', libreplus: 'Libre + Anee', solo: 'Solo Farmer', owner: 'Farm Owner' };
    function ago(s) {
        if (!s) return '';
        const d = Math.round((Date.now() - new Date(String(s).replace(' ', 'T') + '+08:00').getTime()) / 1000);
        if (d < 60) return 'just now';
        if (d < 3600) return Math.round(d / 60) + 'm ago';
        if (d < 86400) return Math.round(d / 3600) + 'h ago';
        return Math.round(d / 86400) + 'd ago';
    }
    function until(s) {
        if (!s) return '';
        const d = Math.round((new Date(String(s).replace(' ', 'T') + '+08:00').getTime() - Date.now()) / 1000);
        if (d <= 60) return 'due now';
        if (d < 3600) return 'in ' + Math.round(d / 60) + 'm';
        if (d < 86400) return 'in ' + Math.round(d / 3600) + 'h';
        return 'in ' + Math.round(d / 86400) + 'd';
    }
    const initials = (s) => String(s || '?').replace(/@.*/, '').split(/[\s._-]+/).filter(Boolean).slice(0, 2).map((x) => x[0].toUpperCase()).join('') || '?';

    async function loadFunnel(quiet) {
        const box = $('[data-funnel]');
        if (!box) return;
        const my = ++F.seq;
        if (!quiet && !F.data) box.innerHTML = '<div class="nlk-skel" style="height:150px"></div><div class="nlk-skel" style="height:560px"></div>';
        try {
            const r = await call('funnel');
            if (my !== F.seq) return;
            const first = !F.data || !box.querySelector('[data-fb]');
            F.data = r.data;
            if (first || !quiet) paintFunnel(!quiet || first);
            else refreshFunnel();
        } catch (e) {
            if (my === F.seq && !F.data) box.innerHTML = '<div class="nlk-errline" style="margin:12px 0">' + h(e.message) + '</div>';
        }
        clearTimeout(F.timer);
        F.timer = setTimeout(function tick() {
            if (S.mode === 'funnel' && document.visibilityState === 'visible' && !openLayers && !FB.busy()) loadFunnel(true);
            else F.timer = setTimeout(tick, 30000);
        }, 60000);
    }

    function spark(series, key, color) {
        const v = series.map((x) => x[key] || 0);
        const max = Math.max(1, ...v);
        const pts = v.map((y, i) => (i * (100 / Math.max(1, v.length - 1))).toFixed(2) + ',' + (30 - (y / max) * 26 - 2).toFixed(2)).join(' ');
        return '<svg class="nlf-spark" viewBox="0 0 100 30" preserveAspectRatio="none" aria-hidden="true"><polyline points="0,30 ' + pts + ' 100,30" fill="' + color + '" fill-opacity=".14" stroke="none"/><polyline points="' + pts + '" fill="none" stroke="' + color + '" stroke-width="2" vector-effect="non-scaling-stroke" stroke-linejoin="round" stroke-linecap="round"/></svg>';
    }
    const ring = (v, color) => '<span class="nlf-ring" style="--deg:' + Math.max(0, Math.min(100, v || 0)) * 3.6 + 'deg;--c:' + color + '"><i></i></span>';

    function heroHtml() {
        const d = F.data, st = d.settings, on = st.enabled, fl = d.flow;
        const emails = fl.draft.nodes.reduce((a, n) => a + (n.type === 'email' ? 1 : n.type === 'sequence' ? n.items.filter((i) => i.active).length : 0), 0);
        return '<section class="nlf-hero ' + (on ? 'is-on' : 'is-off') + '">' +
            '  <div class="nlf-hero-l"><span class="nlf-state"><i></i>' + (on ? 'The funnel is sending' : 'The funnel is off') + '</span>' +
            '    <h2>Every new subscriber walks your flow, on their own clock.</h2>' +
            '    <p>They enter at Start the moment they join and follow the arrows: emails, sequences, waits, and branches on what they open, click or buy. One email a day at most, never at night, each ending with the newest <b>Latest in Agriculture</b> story linked into the app.' + (on ? '' : ' Switch it on to start; nothing goes until then.') + (st.startedAt ? ' Counting new subscribers since ' + h(dayWords(st.startedAt, true)) + '.' : '') + '</p>' +
            '    <div class="nlf-hero-tags"><span>' + ic('mail') + nf(emails) + ' emails in the flow</span><span>' + ic('people') + h(WHO_WORDS[st.who] || '') + '</span><span>' + ic('clock') + 'Sends from ' + h(timeWords(st.sendTime)) + '</span><span>' + ic('news') + (st.newsEmails ? 'News is also emailed' : 'News rides in each email') + '</span></div></div>' +
            '  <div class="nlf-hero-r"><button type="button" class="nlf-power' + (on ? ' is-on' : '') + '" data-fpower title="Switch the funnel on or off"><span class="nlf-power-knob"></span><b>' + (on ? 'ON' : 'OFF') + '</b></button>' +
            '    <div class="nlf-hero-acts"><button type="button" class="nlk-btn is-sm" data-fset>' + ic('gear') + '<span>Funnel settings</span></button>' +
            (d.outside ? '<button type="button" class="nlk-btn is-sm" data-fexisting title="People already on the lists are not in the funnel">' + ic('plus') + '<span>Add the ' + nf(d.outside) + ' already subscribed</span></button>' : '') +
            (on ? '<button type="button" class="nlk-btn is-sm is-ghost" data-frun title="Move whoever is due now, instead of waiting for the next ten minute pass">' + ic('bolt') + '<span>Send what is due</span></button>' : '') + '</div></div></section>';
    }

    function kpisHtml(animate) {
        const k = F.data.kpi, series = F.data.series || [];
        return [
            ['people', 'In the funnel now', nf(k.active), (k.dueToday ? nf(k.dueToday) + ' due today' : 'Nobody due today'), spark(series, 'joined', '#5b8def')],
            ['send', 'Emails sent', nf(k.sent), (k.failed ? nf(k.failed) + ' failed' : 'None failed'), spark(series, 'sent', '#87B84C')],
            ['eye', 'Open rate', pctWords(k.openRate), nf(k.opened) + ' opened', ring(k.openRate, '#3d6b22')],
            ['link', 'Click rate', pctWords(k.clickRate), nf(k.clicked) + ' clicked', ring(k.clickRate, '#E8BE1C')],
            ['close', 'Unsubscribed', nf(k.unsubscribed), pctWords(k.unsubRate) + ' of sends', ring(k.unsubRate, '#b42318')],
            ['shield', 'Finished the flow', nf(k.done), nf(k.enrolled) + ' ever in', ring(pct(k.done, k.enrolled), '#2B3A1C')],
        ].map((x, i) => '<div class="nlf-kpi' + (animate ? ' nlk-rise' : '') + '" style="animation-delay:' + i * 40 + 'ms"><div class="nlf-kpi-top"><span class="nlf-kpi-ic">' + ic(x[0]) + '</span><span class="nlf-kpi-label">' + h(x[1]) + '</span></div><div class="nlf-kpi-mid"><b class="nlf-count" data-count="' + h(String(x[2]).replace(/[^0-9.]/g, '')) + '" data-suffix="' + (String(x[2]).includes('%') ? '%' : '') + '">' + h(x[2]) + '</b>' + x[4] + '</div><small>' + h(x[3]) + '</small></div>').join('');
    }

    function paintFunnel(animate) {
        const box = $('[data-funnel]');
        box.innerHTML = heroHtml() +
            '<div class="nlf-kpis" data-fkpis>' + kpisHtml(animate) + '</div>' +
            '<section class="nlf-card nlfb-card"><div class="nlf-card-head"><div><b>The flow</b><small>Drag blocks from the bar onto the board, then draw an arrow from a block\'s dot to the block that comes next. Tap a block to set it up and see who is there. Changes save as a draft and go live when you publish.</small></div></div><div class="nlfb" data-fb></div></section>' +
            '<div class="nlf-row">' +
            '  <section class="nlf-card"><div class="nlf-card-head"><div><b>The last 30 days</b><small>Every day\'s emails, how many were opened and clicked, and the new people</small></div><div class="nlf-legend"><span><i style="background:#cfe3b4"></i>Sent</span><span><i style="background:#3d6b22"></i>Opened</span><span><i style="background:#E8BE1C;border-radius:50%"></i>Clicked</span><span><i style="background:#5b8def;height:3px"></i>Joined</span></div></div><div class="nlf-chart" data-fchart></div></section>' +
            '  <section class="nlf-card"><div class="nlf-card-head"><div><b>How far people get</b><small>Out of everyone who ever walked in</small></div></div><div class="nlf-stages" data-fstages></div></section>' +
            '</div>' +
            '<div class="nlf-row nlf-row-wide">' +
            '  <section class="nlf-card"><div class="nlf-card-head"><div><b>The people</b><small>Everyone in the funnel, where they stand, and what they did</small></div>' +
            '    <div class="nlf-steps-acts"><label class="nlk-search">' + ic('search') + '<input type="search" placeholder="Find a person" data-fpq value="' + h(F.people.q) + '"></label>' +
            '    <div class="nlk-seg" data-fps>' + [['', 'All'], ['active', 'In'], ['done', 'Finished'], ['unsubscribed', 'Left'], ['stopped', 'Stopped']].map((x) => '<button type="button" data-v="' + x[0] + '"' + (F.people.status === x[0] ? ' class="is-on"' : '') + '>' + x[1] + '</button>').join('') + '</div></div></div>' +
            '    <div data-fpeople><div class="nlk-skel"></div></div></section>' +
            '  <aside class="nlf-side">' +
            '    <section class="nlf-card"><div class="nlf-card-head"><div><b>Live</b><small>What just happened</small></div><span class="nlf-live"><i></i>Every minute</span></div><div class="nlf-feed" data-ffeed></div></section>' +
            '    <section class="nlf-card"><div class="nlf-card-head"><div><b>The news card</b><small>At the bottom of every email, the newest roundup at send time</small></div></div><div data-fnews></div></section>' +
            '  </aside></div>';

        mountFlow($('[data-fb]', box), F.data.flow, animate);
        paintChart(F.data.series || [], animate);
        paintStages(F.data.stages, animate);
        paintFeed(F.data.activity || []);
        paintNews(F.data.news);
        loadPeople();
        if (animate) countUp($('[data-fkpis]', box));
        wireHero(box);
        $('[data-fpq]', box).addEventListener('input', debounce((e) => { F.people.q = e.target.value.trim(); F.people.page = 1; loadPeople(); }, 300));
        $$('[data-fps] button', box).forEach((b) => b.addEventListener('click', () => { F.people.status = b.dataset.v; F.people.page = 1; $$('[data-fps] button', box).forEach((x) => x.classList.toggle('is-on', x === b)); loadPeople(); }));
    }

    /** The minute's refresh: numbers, charts, feed and the counts on the blocks; the board and its panel stay as they are. */
    function refreshFunnel() {
        const box = $('[data-funnel]');
        const hero = $('.nlf-hero', box);
        if (hero) { hero.outerHTML = heroHtml(); wireHero(box); }
        $('[data-fkpis]', box).innerHTML = kpisHtml(false);
        paintChart(F.data.series || [], false);
        paintStages(F.data.stages, false);
        paintFeed(F.data.activity || []);
        FB.stats = F.data.flow.stats || FB.stats;
        if (!FB.busy()) FB.renderAll(false);
        if (!$('[data-fpq]', box).matches(':focus')) loadPeople();
    }

    function wireHero(box) {
        $('[data-fpower]', box).addEventListener('click', (e) => togglePower(e.currentTarget));
        $('[data-fset]', box).addEventListener('click', openFunnelSettings);
        const ex = $('[data-fexisting]', box);
        if (ex) ex.addEventListener('click', (e) => enrollExisting(e.currentTarget));
        const run = $('[data-frun]', box);
        if (run) run.addEventListener('click', (e) => busy(e.currentTarget, async () => { const r = await call('funnel/run', { body: {} }); toast(r.message + ' ' + (r.data.run.sent || 0) + ' sent.'); F.data = r.data.dashboard; refreshFunnel(); }));
    }

    function countUp(box) {
        $$('.nlf-count', box).forEach((b) => {
            const end = parseFloat(b.dataset.count);
            if (!isFinite(end) || end <= 0) return;
            const suf = b.dataset.suffix || '', dec = String(b.dataset.count).includes('.') ? 1 : 0, t0 = performance.now();
            const step = (now) => { const p = Math.min(1, (now - t0) / 900), v = end * (1 - Math.pow(1 - p, 3)); b.textContent = (dec ? v.toFixed(1) : Math.round(v).toLocaleString('en-US')) + suf; if (p < 1) requestAnimationFrame(step); };
            requestAnimationFrame(step);
        });
    }

    function paintChart(series, animate) {
        const box = $('[data-fchart]');
        if (!box) return;
        const max = Math.max(1, ...series.map((x) => Math.max(x.sent, x.opened, x.joined)));
        const any = series.some((x) => x.sent || x.joined);
        const cols = series.map((x, i) => {
            const d = parseDay(x.date);
            const lab = d && (i % 5 === 0 || i === series.length - 1) ? MONTHS[d.getMonth()] + ' ' + d.getDate() : '';
            return '<div class="nlf-col" data-tip="' + h(dayWords(x.date) + ' · ' + x.sent + ' sent · ' + x.opened + ' opened · ' + x.clicked + ' clicked · ' + x.joined + ' joined') + '">' +
                '<div class="nlf-bars"><span class="nlf-b-sent" style="--h:' + (x.sent / max) * 100 + '%"></span><span class="nlf-b-open" style="--h:' + (Math.min(x.opened, x.sent || x.opened) / max) * 100 + '%"></span>' +
                (x.clicked ? '<span class="nlf-b-click" style="--h:' + (Math.min(x.clicked, x.sent || x.clicked) / max) * 100 + '%"></span>' : '') +
                (x.joined ? '<span class="nlf-b-join" style="--h:' + (x.joined / max) * 100 + '%"></span>' : '') + '</div><small>' + lab + '</small></div>';
        }).join('');
        box.innerHTML = '<div class="nlf-yax"><span>' + nf(max) + '</span><span>' + nf(Math.round(max / 2)) + '</span><span>0</span></div><div class="nlf-cols' + (animate ? ' is-growing' : '') + '">' + cols + '</div>' +
            (any ? '' : '<div class="nlf-chart-empty">' + ic('send') + '<b>No emails yet</b><span>The first sends show up here the day the funnel is on.</span></div>') + '<div class="nlf-tip" data-ftip></div>';
        if (animate) requestAnimationFrame(() => requestAnimationFrame(() => { const c = $('.nlf-cols', box); if (c) c.classList.remove('is-growing'); }));
        const tip = $('[data-ftip]', box);
        $$('.nlf-col', box).forEach((c) => {
            c.addEventListener('mouseenter', () => { tip.textContent = c.dataset.tip; tip.classList.add('is-on'); });
            c.addEventListener('mousemove', (e) => { const r = box.getBoundingClientRect(); tip.style.left = Math.min(r.width - tip.offsetWidth - 4, Math.max(4, e.clientX - r.left - tip.offsetWidth / 2)) + 'px'; tip.style.top = (e.clientY - r.top - 44) + 'px'; });
            c.addEventListener('mouseleave', () => tip.classList.remove('is-on'));
        });
    }

    function paintStages(stages, animate) {
        const box = $('[data-fstages]');
        if (!box) return;
        const top = Math.max(1, stages[0] ? stages[0].n : 1);
        box.innerHTML = stages.map((s, i) => {
            const w = (s.n / top) * 100, prev = i ? stages[i - 1].n : null;
            const drop = prev ? Math.round(100 - (100 * s.n) / Math.max(1, prev)) : null;
            return '<div class="nlf-stage" style="--w:' + (animate ? 0 : w) + '%" data-w="' + w + '"><div class="nlf-stage-bar"><span></span></div><div class="nlf-stage-words"><b>' + h(s.label) + '</b><span>' + nf(s.n) + (i ? ' · ' + pctWords(pct(s.n, top)) : '') + '</span></div>' + (drop && drop > 0 && i > 0 ? '<em>' + drop + '% fewer</em>' : '') + '</div>';
        }).join('') + (stages[0] && stages[0].n ? '' : '<p class="nlf-muted">Nobody is in the funnel yet. New subscribers walk in by themselves once it is on, and you can add the people already on the lists.</p>');
        if (animate) requestAnimationFrame(() => requestAnimationFrame(() => $$('.nlf-stage', box).forEach((x, i) => setTimeout(() => x.style.setProperty('--w', x.dataset.w + '%'), i * 70))));
    }

    function paintFeed(ev) {
        const box = $('[data-ffeed]');
        if (!box) return;
        const KIND = { sent: ['send', 'got', 'is-sent'], opened: ['eye', 'opened', 'is-open'], clicked: ['link', 'clicked a link in', 'is-click'], left: ['close', 'unsubscribed after', 'is-left'], failed: ['close', 'did not get', 'is-fail'] };
        box.innerHTML = ev.length ? ev.map((x) => {
            const k = KIND[x.kind] || KIND.sent;
            const blk = x.nodeId ? FB.label(x.nodeId) : '';
            return '<button type="button" class="nlf-ev ' + k[2] + '"' + (x.personId ? ' data-person="' + x.personId + '"' : '') + '><span class="nlf-ev-ic">' + ic(k[0]) + '</span><span class="nlf-ev-w"><b>' + h(x.person) + '</b> ' + k[1] + ' <em>' + h(x.subject || '') + '</em>' + (blk ? ' <span class="nlf-ev-day">' + h(blk) + '</span>' : '') + '</span><small>' + h(ago(x.at)) + '</small></button>';
        }).join('') : '<div class="nlk-empty"><b>Quiet so far</b>Sends, opens and clicks appear here as they happen.</div>';
        $$('[data-person]', box).forEach((b) => b.addEventListener('click', () => openPerson(+b.dataset.person)));
    }

    function paintNews(n) {
        const box = $('[data-fnews]');
        if (!box) return;
        if (!n) { box.innerHTML = '<div class="nlk-empty"><b>No farm news page yet</b>The card shows the newest roundup once one is written.</div>'; return; }
        box.innerHTML = '<a class="nlf-news" href="' + h(n.url) + '" target="_blank" rel="noopener">' + (n.picture ? '<img src="' + h(n.picture) + '" alt="" loading="lazy" referrerpolicy="no-referrer">' : '') +
            '<div><small>' + ic('news') + ' Latest in Agriculture · ' + h(n.date) + '</small><b>' + h(n.title) + '</b>' + (n.stories || []).map((s, i) => '<span>' + (i + 1) + '. ' + h(s.title) + '</span>').join('') +
            '<em>' + (n.inApp ? 'Opens the article in the app (login first)' : 'Opens the app\'s blog (login first)') + '</em></div></a>';
    }

    async function loadPeople(nodeId, into) {
        const box = into || $('[data-fpeople]');
        if (!box) return;
        try {
            const p = F.people;
            const r = await call('funnel/people?q=' + encodeURIComponent(into ? '' : p.q) + '&status=' + (into ? '' : p.status) + '&page=' + (into ? 1 : p.page) + (nodeId ? '&node=' + encodeURIComponent(nodeId) : ''));
            const d = r.data;
            if (!d.rows.length) { box.innerHTML = '<div class="nlk-empty"><b>Nobody here' + (p.q || p.status ? ' with that' : ' yet') + '</b>' + (p.q || p.status ? 'Clear the search or the filter.' : 'New subscribers appear the moment they walk in.') + '</div>'; return; }
            box.innerHTML = '<div class="nlf-table"><div class="nlf-tr nlf-th"><span>Person</span><span>Joined</span><span>Where they are</span><span>Next</span><span>Opened</span><span>Status</span></div>' +
                d.rows.map((x) => {
                    const stt = P_STATUS[x.status] || ['', x.status];
                    return '<button type="button" class="nlf-tr" data-person="' + x.id + '"><span class="nlf-who"><i class="nlf-av">' + h(initials(x.name || x.email)) + '</i><span><b>' + h(x.name || x.email) + '</b><small>' + h(x.email) + (x.member ? '' : ' · not a member') + '</small></span></span>' +
                        '<span><b>' + h(dayWords(x.joinedAt)) + '</b><small>day ' + x.daysIn + ' of theirs</small></span>' +
                        '<span><b>' + h(x.where || (x.status === 'done' ? 'Finished' : '–')) + '</b><small>' + nf(x.sent) + ' emails</small></span>' +
                        '<span>' + (x.status === 'active' && x.nextAt ? '<b>' + h(until(x.nextAt)) + '</b><small>' + h(dayWords(x.nextAt) + ' ' + timeWords(x.nextAt.slice(11))) + '</small>' : '<small>None</small>') + '</span>' +
                        '<span><b>' + nf(x.opened) + ' / ' + nf(x.sent) + '</b><small>' + nf(x.clicked) + ' clicked</small></span>' +
                        '<span><span class="nlf-st ' + stt[0] + '">' + h(stt[1]) + '</span>' + (x.note ? '<small class="nlk-bad" title="' + h(x.note) + '">' + h(x.note) + '</small>' : '') + '</span></button>';
                }).join('') + '</div>' +
                (!into && d.pages > 1 ? '<div class="nlf-pager"><button type="button" class="nlk-btn is-sm" data-pp' + (d.page <= 1 ? ' disabled' : '') + '>Newer</button><small>Page ' + d.page + ' of ' + d.pages + ' · ' + nf(d.total) + ' people</small><button type="button" class="nlk-btn is-sm" data-pn' + (d.page >= d.pages ? ' disabled' : '') + '>Older</button></div>' : '<small class="nlf-muted">' + nf(d.total) + (d.total === 1 ? ' person' : ' people') + '</small>');
            $$('[data-person]', box).forEach((b) => b.addEventListener('click', () => openPerson(+b.dataset.person)));
            const pp = $('[data-pp]', box), pn = $('[data-pn]', box);
            if (pp) pp.addEventListener('click', () => { F.people.page--; loadPeople(); });
            if (pn) pn.addEventListener('click', () => { F.people.page++; loadPeople(); });
        } catch (e) { box.innerHTML = '<div class="nlk-errline">' + h(e.message) + '</div>'; }
    }

    async function togglePower(btn) {
        const on = !F.data.settings.enabled;
        if (on) {
            if (FB.dirty && !(await confirmBox('The flow has changes that are not published', 'People walk the live flow, not your draft. Switch on anyway? You can publish the draft any time.', 'Switch on anyway'))) return;
            if (!(await confirmBox('Switch the funnel on?', 'From now on, everyone who subscribes enters at the Start block and follows the live flow. The daily broadcast keeps only announcements and holiday greetings. The people already on the lists are added only if you choose to.', 'Switch it on'))) return;
        } else if (!(await confirmBox('Switch the funnel off?', 'Nobody gets a funnel email while it is off. Each person keeps their place and continues when it is back on.', 'Switch it off', true))) return;
        await busy(btn, async () => {
            const r = await call('funnel/settings', { body: { settings: { enabled: on } } });
            toast(r.message);
            F.data = r.data.dashboard;
            refreshFunnel();
            refresh(false);
        });
    }

    async function enrollExisting(btn) {
        const n = F.data.outside;
        if (!(await confirmBox('Add the people already subscribed?', n + ' people are on the lists but not in the funnel. They enter at the Start block today' + (F.data.settings.enabled ? ' and the first email goes within the next ten minutes (in the day).' : '; nothing goes until the funnel is on.'), 'Add ' + n + ' people'))) return;
        await busy(btn, async () => { const r = await call('funnel/enroll-existing', { body: {} }); toast(r.message); F.data = r.data.dashboard; refreshFunnel(); });
    }

    function openFunnelSettings() {
        const st = Object.assign({}, F.data.settings);
        const L = sheet('Funnel settings',
            '<div class="nlk-box"><h4>When the emails go</h4><label class="nlk-field"><span>Send time (Philippine time)</span><input type="time" class="nlk-in" data-v="sendTime" value="' + h(st.sendTime) + '"></label>' +
            '<small>An email block sends the moment someone reaches it, in the day. A sequence\'s emails and a wait in days go at this time. One email a day at most, never after 9 PM.</small></div>' +
            '<div class="nlk-box"><h4>Who walks in</h4><div style="font-size:14px"><b>' + h(WHO_WORDS[st.who] || '') + '</b></div><small>Set it on the Start block of the flow.</small></div>' +
            '<div class="nlk-box"><h4>The farm news</h4><div class="nlk-line"><div class="nlk-grow"><b>Also email the farm news by itself</b><br><small>Off, as asked: the roundups keep going to the blog, and each funnel email carries the newest one in its card.</small></div><button type="button" class="nlk-switch' + (st.newsEmails ? ' is-on' : '') + '" data-news></button></div></div>' +
            '<div class="nlk-box"><h4>Who it is from</h4><div style="font-size:14px">' + h(st.fromName) + ' &lt;' + h(st.fromEmail) + '&gt;</div><small>Change it in the newsletter\'s Settings. Each person\'s email goes by itself through anee.io\'s mail service, with their own unsubscribe link.</small></div>',
            '<button type="button" class="nlk-btn" data-x2>Close</button><button type="button" class="nlk-btn is-gold" data-save>Save</button>');
        $('[data-x2]', L).addEventListener('click', () => L._close());
        $('[data-news]', L).addEventListener('click', (e) => { e.currentTarget.classList.toggle('is-on'); st.newsEmails = e.currentTarget.classList.contains('is-on'); });
        const save = () => busy($('[data-save]', L), async () => {
            st.sendTime = $('[data-v="sendTime"]', L).value || st.sendTime;
            const r = await call('funnel/settings', { body: { settings: { sendTime: st.sendTime } } });
            if (st.newsEmails !== F.data.settings.newsEmails) await call('settings', { body: { settings: { newsEmails: st.newsEmails } } });
            toast(r.message);
            L._close();
            F.data = r.data.dashboard;
            refreshFunnel();
            refresh(false);
        });
        L._save = save;
        $('[data-save]', L).addEventListener('click', save);
    }

    function previewSheet(title, html) {
        const L = layer('nlf-drawer-layer', '<div class="nlf-drawer is-wide" role="dialog" aria-modal="true"><div class="nlf-drawer-head"><div class="nlk-grow"><b>' + h(title) + '</b><small>As a subscriber sees it</small></div><div class="nlk-seg" data-pw><button type="button" data-v="desk" class="is-on">' + ic('desk') + '</button><button type="button" data-v="phone">' + ic('phone') + '</button></div><button type="button" class="nlk-btn is-icon is-ghost" data-x title="Close">' + ic('close') + '</button></div><div class="nlf-preview"><iframe title="Preview" data-frame></iframe></div></div>');
        const f = $('[data-frame]', L);
        f.srcdoc = html;
        $$('[data-pw] button', L).forEach((b) => b.addEventListener('click', () => { $$('[data-pw] button', L).forEach((x) => x.classList.toggle('is-on', x === b)); f.classList.toggle('is-phone', b.dataset.v === 'phone'); }));
        const close = () => L._close();
        $('[data-x]', L).addEventListener('click', close);
        L.addEventListener('click', (e) => { if (e.target === L) close(); });
        L._esc = close;
    }

    async function previewEmail(emailId, withNews, title) {
        try { const r = await call('funnel/preview', { body: { emailId, withNews } }); previewSheet(title || 'Preview', r.data.html); } catch (e) { toast(e.message, true); }
    }

    async function testEmail(emailId, withNews) {
        const to = await askText('Send a test', 'Send it to', (S.boot.settings && S.boot.settings.testTo) || C.userEmail || '', 'you@example.com');
        if (!to) return;
        try { const r = await call('funnel/test', { body: { emailId, withNews, to } }); toast(r.message); } catch (e) { toast(e.message, true); }
    }

    /** The library: pick an email (or write a new one) for a block. */
    function pickEmail(title, onPick) {
        const L = sheet(title,
            '<div class="nlk-line"><label class="nlk-search nlk-grow">' + ic('search') + '<input type="search" placeholder="Find an email in the library" data-q></label><div class="nlk-seg" data-pr><button type="button" data-v="regular" class="is-on">Regular</button><button type="button" data-v="high">High</button></div></div>' +
            '<button type="button" class="nlk-btn is-gold" data-new style="justify-self:start">' + ic('plus') + '<span>Write a new email</span></button>' +
            '<div class="nlf-picks" data-picks><div class="nlk-skel"></div><div class="nlk-skel"></div></div>');
        let pr = 'regular';
        const used = FB.usedEmails();
        const load = async () => {
            try {
                const q = encodeURIComponent($('[data-q]', L).value.trim());
                const [a, b] = await Promise.all([call('emails?priority=' + pr + '&scope=line&q=' + q), call('emails?priority=' + pr + '&scope=done&q=' + q)]);
                const rows = a.data.rows.concat(b.data.rows).filter((e) => e.kind === 'builder');
                $('[data-picks]', L).innerHTML = rows.length ? rows.slice(0, 150).map((e) => '<div class="nlf-pick' + (used.has(e.id) ? ' is-used' : '') + '"><div class="nlk-grow"><b>' + h(e.title) + '</b><small>' + h(e.subject || '') + '</small>' + (used.has(e.id) ? '<small class="nlf-used">Already in the flow</small>' : '') + '</div><button type="button" class="nlk-btn is-sm" data-pv="' + e.id + '" title="Preview">' + ic('eye') + '</button><button type="button" class="nlk-btn is-sm is-dark" data-use="' + e.id + '">Use it</button></div>').join('')
                    : '<div class="nlk-empty"><b>Nothing matches</b>Try other words, or write a new email.</div>';
                $$('[data-use]', L).forEach((b) => b.addEventListener('click', () => { const e = rows.find((x) => x.id === +b.dataset.use); L._close(); onPick({ id: e.id, title: e.title, subject: e.subject }); }));
                $$('[data-pv]', L).forEach((b) => b.addEventListener('click', () => { const e = rows.find((x) => x.id === +b.dataset.pv); previewEmail(e.id, true, e.title); }));
            } catch (e) { toast(e.message, true); }
        };
        $('[data-q]', L).addEventListener('input', debounce(load, 300));
        $$('[data-pr] button', L).forEach((b) => b.addEventListener('click', () => { pr = b.dataset.v; $$('[data-pr] button', L).forEach((x) => x.classList.toggle('is-on', x === b)); load(); }));
        $('[data-new]', L).addEventListener('click', () => {
            L._close();
            let done = false;
            openBuilder(null, 'regular', { onSaved: (email) => { if (done || !email || !email.id) return; done = true; onPick({ id: email.id, title: email.title, subject: email.subject }); } });
        });
        load();
    }

    /* ======================================================== the flow builder */

    const NT = {
        start: { name: 'Start', ic: 'play', c: '#3d6b22', line: 'Where new subscribers enter' },
        email: { name: 'Email', ic: 'mail', c: '#1d63c9', line: 'One email, when they reach it' },
        sequence: { name: 'Sequence', ic: 'list', c: '#7c3aed', line: 'Several emails, each on its day' },
        wait: { name: 'Wait', ic: 'clock', c: '#b7791f', line: 'Hold them for days or hours' },
        condition: { name: 'If / else', ic: 'split', c: '#0891b2', line: 'Yes or no: opened, clicked, plan' },
        goal: { name: 'Wait until', ic: 'flag', c: '#c2410c', line: 'Until they click, join or pay' },
        end: { name: 'End', ic: 'stop', c: '#64748b', line: 'They leave the funnel' },
    };
    const PORTS = { condition: ['yes', 'no'], goal: ['yes', 'no'], end: [] };
    const portsOf = (t) => PORTS[t] || ['out'];
    const PORT_WORDS = { condition: { yes: 'Yes', no: 'No' }, goal: { yes: 'Did it', no: 'Timed out' } };
    const NODE_W = 236;

    const FB = {
        g: null, stats: { nodes: {}, items: {}, edges: {} }, emails: {}, checks: {}, goals: {}, problems: { blocking: [], warnings: [] },
        dirty: false, version: 0, publishedAt: null, publishedBy: null,
        sel: null, selEdge: null, view: null, undo: [], redo: [], saveT: null, saving: false, el: null, drag: null, full: false,
        busy() { return !!(this.drag || this.saving || this.saveT || (this.el && this.el.querySelector('.nlfb-panel :focus'))); },
        node(id) { return this.g ? this.g.nodes.find((n) => n.id === id) : null; },
        label(id) { const n = this.node(id); return n ? nodeWords(n)[0] : ''; },
        usedEmails() { const s = new Set(); (this.g ? this.g.nodes : []).forEach((n) => { if (n.type === 'email' && n.emailId) s.add(n.emailId); (n.items || []).forEach((i) => s.add(i.emailId)); }); return s; },
        renderAll() {},
    };

    function nodeWords(n) {
        const em = (id) => FB.emails[id];
        switch (n.type) {
            case 'start': return ['When someone subscribes', WHO_WORDS[n.who] || ''];
            case 'email': { const e = em(n.emailId); return [e ? e.title : 'Pick an email', e ? (e.gone ? 'Removed from the library' : e.subject) : 'Tap to choose one from the library']; }
            case 'sequence': { const on = (n.items || []).filter((i) => i.active); const last = on.length ? on[on.length - 1].day : 0; return [n.title || 'Sequence', on.length ? on.length + (on.length === 1 ? ' email' : ' emails') + ' over ' + (last + 1) + (last === 0 ? ' day' : ' days') : 'No emails yet: tap to add']; }
            case 'wait': return [n.amount === 0 ? 'No wait' : 'Wait ' + n.amount + ' ' + (n.unit === 'hours' ? (n.amount === 1 ? 'hour' : 'hours') : (n.amount === 1 ? 'day' : 'days')), n.unit === 'days' && n.amount > 0 ? 'then at ' + timeWords((F.data && F.data.settings.sendTime) || '06:00') : ''];
            case 'condition': return [(n.title || 'If ' + (FB.checks[n.check] || '').replace(/^./, (c) => c.toLowerCase())), n.check === 'plan' ? (n.plans || []).map((p) => PLAN_WORDS[p]).join(', ') || 'No plan ticked' : ''];
            case 'goal': return [n.title || 'Until they ' + (FB.goals[n.check] || '').replace(/^./, (c) => c.toLowerCase()), 'Up to ' + n.days + (n.days === 1 ? ' day' : ' days') + (n.check === 'plan' ? ' · ' + (n.plans || []).map((p) => PLAN_WORDS[p]).join(', ') : '')];
            case 'end': return ['They leave the funnel', ''];
        }
        return [n.type, ''];
    }

    function mountFlow(el, flow, animate) {
        const keepView = FB.view;
        FB.el = el;
        FB.g = clone(flow.draft);
        FB.stats = flow.stats || FB.stats;
        FB.emails = Object.assign({}, FB.emails, flow.emails || {});
        FB.checks = flow.checks || {};
        FB.goals = flow.goals || {};
        FB.problems = flow.problems || FB.problems;
        FB.dirty = !!flow.dirty;
        FB.version = flow.version;
        FB.publishedAt = flow.publishedAt;
        FB.publishedBy = flow.publishedBy;
        if (FB.sel && !FB.node(FB.sel)) FB.sel = null;
        FB.selEdge = null;
        el.classList.toggle('is-full', FB.full);
        el.innerHTML =
            '<div class="nlfb-bar">' +
            '  <div class="nlfb-palette" data-fbpal>' + ['email', 'sequence', 'wait', 'condition', 'goal', 'end'].map((t) => '<button type="button" class="nlfb-pal" data-add="' + t + '" style="--c:' + NT[t].c + '" title="' + h(NT[t].line) + ': drag it onto the board, or tap to add"><span>' + ic(NT[t].ic) + '</span><b>' + h(NT[t].name) + '</b></button>').join('') + '</div>' +
            '  <div class="nlfb-tools">' +
            '    <button type="button" class="nlk-btn is-icon is-sm is-ghost" data-fbt="undo" title="Undo (Ctrl+Z)">' + ic('undo') + '</button><button type="button" class="nlk-btn is-icon is-sm is-ghost" data-fbt="redo" title="Redo (Ctrl+Y)">' + ic('redo') + '</button><i class="nlfb-sep"></i>' +
            '    <button type="button" class="nlk-btn is-icon is-sm is-ghost" data-fbt="zout" title="Zoom out">' + ic('zout') + '</button><b class="nlfb-zoom" data-fbzoom>100%</b><button type="button" class="nlk-btn is-icon is-sm is-ghost" data-fbt="zin" title="Zoom in">' + ic('zin') + '</button>' +
            '    <button type="button" class="nlk-btn is-icon is-sm is-ghost" data-fbt="fit" title="Fit the whole flow">' + ic('fit') + '</button><button type="button" class="nlk-btn is-icon is-sm is-ghost" data-fbt="arrange" title="Tidy up: lay the blocks out left to right">' + ic('tree') + '</button>' +
            '    <button type="button" class="nlk-btn is-icon is-sm is-ghost" data-fbt="full" title="Full screen">' + ic(FB.full ? 'shrink' : 'expand') + '</button>' +
            '  </div>' +
            '  <div class="nlfb-pub"><span class="nlfb-status" data-fbstatus></span><button type="button" class="nlk-btn is-sm is-ghost" data-fbt="discard" title="Throw away the changes and go back to the live flow">Discard</button><button type="button" class="nlk-btn is-sm" data-fbt="publish">' + ic('send') + '<span>Publish</span></button></div>' +
            '</div>' +
            '<div class="nlfb-main">' +
            '  <div class="nlfb-view" data-fbview tabindex="0" aria-label="The flow board">' +
            '    <div class="nlfb-world" data-fbworld>' +
            '      <svg class="nlfb-edges" width="1" height="1" aria-hidden="true"><defs>' +
            '        <marker id="nlfbArrow" viewBox="0 0 10 10" refX="8.5" refY="5" markerWidth="8" markerHeight="8" orient="auto-start-reverse"><path d="M0 0L10 5L0 10z" class="nlfb-head"/></marker>' +
            '        <marker id="nlfbArrowOn" viewBox="0 0 10 10" refX="8.5" refY="5" markerWidth="8" markerHeight="8" orient="auto-start-reverse"><path d="M0 0L10 5L0 10z" class="nlfb-head is-on"/></marker>' +
            '      </defs><g data-fbe></g><path class="nlfb-tmp" data-fbtmp d=""/></svg>' +
            '      <div data-fbnodes></div><div data-fblabels></div>' +
            '    </div>' +
            '    <div class="nlfb-probs" data-fbprobs></div>' +
            '    <div class="nlfb-help' + (helpSeen() ? ' is-gone' : '') + '" data-fbhelp><b>How it works</b><span>Drag a block from the bar onto the board.</span><span>Draw an arrow from a block\'s dot (right side) to the next block. Let go on empty space to add a block there.</span><span>Tap a block to set it up. Tap an arrow to remove it.</span><span>Scroll to zoom, drag the empty space to move.</span></div>' +
            '  </div>' +
            '  <aside class="nlfb-panel" data-fbpanel></aside>' +
            '</div>';

        const view = $('[data-fbview]', el);
        FB.view = keepView || null;
        FB.renderAll = renderAll;
        renderAll(animate);
        if (!FB.view) requestAnimationFrame(() => fitView());
        else applyView();
        paintStatus();
        paintPanel();
        wireBoard(view);
        wireBar(el);
    }

    function helpSeen() { try { return localStorage.getItem('nlfb.help') === 'seen'; } catch (e) { return false; } }
    function hideHelp() { const hp = FB.el && FB.el.querySelector('[data-fbhelp]'); if (hp) hp.classList.add('is-gone'); try { localStorage.setItem('nlfb.help', 'seen'); } catch (e) { /* private window */ } }

    function applyView() {
        const v = FB.view;
        const w = $('[data-fbworld]', FB.el);
        if (!v || !w) return;
        w.style.transform = 'translate(' + v.x + 'px,' + v.y + 'px) scale(' + v.z + ')';
        const view = $('[data-fbview]', FB.el);
        view.style.backgroundSize = (22 * v.z) + 'px ' + (22 * v.z) + 'px';
        view.style.backgroundPosition = v.x + 'px ' + v.y + 'px';
        const z = $('[data-fbzoom]', FB.el);
        if (z) z.textContent = Math.round(v.z * 100) + '%';
    }

    function fitView() {
        const view = $('[data-fbview]', FB.el);
        if (!view || !FB.g.nodes.length) { FB.view = { x: 40, y: 40, z: 1 }; applyView(); return; }
        let x1 = Infinity, y1 = Infinity, x2 = -Infinity, y2 = -Infinity;
        FB.g.nodes.forEach((n) => {
            const el = view.querySelector('[data-node="' + n.id + '"]');
            const hgt = el ? el.offsetHeight : 120;
            x1 = Math.min(x1, n.x); y1 = Math.min(y1, n.y); x2 = Math.max(x2, n.x + NODE_W); y2 = Math.max(y2, n.y + hgt);
        });
        const vw = view.clientWidth, vh = view.clientHeight;
        const z = Math.max(0.3, Math.min(1.05, (vw - 100) / (x2 - x1), (vh - 100) / (y2 - y1)));
        FB.view = { x: (vw - (x2 - x1) * z) / 2 - x1 * z, y: (vh - (y2 - y1) * z) / 2 - y1 * z, z };
        applyView();
    }

    function zoomAt(sx, sy, factor) {
        const v = FB.view;
        const z = Math.max(0.25, Math.min(1.8, v.z * factor));
        const wx = (sx - v.x) / v.z, wy = (sy - v.y) / v.z;
        FB.view = { x: sx - wx * z, y: sy - wy * z, z };
        applyView();
    }

    function statLine(n) {
        if (n.type !== 'email' && n.type !== 'sequence') return '';
        const st = (FB.stats.nodes || {})[n.id] || {};
        const sent = st.sent || 0;
        return '<span><b>' + nf(sent) + '</b>sent</span><span><b>' + pctWords(pct(st.opened || 0, sent)) + '</b>opened</span><span><b>' + pctWords(pct(st.clicked || 0, sent)) + '</b>clicked</span>';
    }

    function nodeHtml(n, animate, i) {
        const t = NT[n.type], st = (FB.stats.nodes || {})[n.id] || {};
        const [title, sub] = nodeWords(n);
        const ports = portsOf(n.type);
        const warn = (n.type === 'email' && !n.emailId) || (n.type === 'email' && FB.emails[n.emailId] && FB.emails[n.emailId].gone) || ((n.type === 'condition' || n.type === 'goal') && n.check === 'plan' && !(n.plans || []).length);
        return '<div class="fbn t-' + n.type + (FB.sel === n.id ? ' is-sel' : '') + (warn ? ' is-warn' : '') + (animate ? ' is-in' : '') + '" data-node="' + n.id + '" style="left:' + n.x + 'px;top:' + n.y + 'px;--c:' + t.c + ';animation-delay:' + (i || 0) * 35 + 'ms">' +
            (n.type !== 'start' ? '<span class="fbn-in" title="Arrows come in here"></span>' : '') +
            '<div class="fbn-head"><span class="fbn-ic">' + ic(t.ic) + '</span><b>' + h(t.name) + '</b>' + (warn ? '<span class="fbn-warn" title="Needs setting up">' + ic('warn') + '</span>' : '') + (st.here ? '<span class="fbn-here" title="People standing here right now">' + ic('people') + nf(st.here) + '</span>' : '') + '</div>' +
            '<div class="fbn-body"><b>' + h(title) + '</b>' + (sub ? '<small>' + h(sub) + '</small>' : '') + '</div>' +
            (statLine(n) ? '<div class="fbn-stats">' + statLine(n) + '</div>' : '') +
            ports.map((p) => '<span class="fbn-out p-' + p + '" data-port="' + p + '" title="Drag from here to the next block"><i></i>' + (ports.length > 1 ? '<em>' + h(PORT_WORDS[n.type][p]) + '</em>' : '') + '</span>').join('') +
            '</div>';
    }

    function renderAll(animate) {
        if (!FB.el) return;
        $('[data-fbnodes]', FB.el).innerHTML = FB.g.nodes.map((n, i) => nodeHtml(n, animate, i)).join('');
        renderEdges();
    }

    function renderNode(id) {
        const n = FB.node(id);
        const old = FB.el.querySelector('[data-node="' + id + '"]');
        if (!n || !old) { renderAll(false); return; }
        const t = document.createElement('template');
        t.innerHTML = nodeHtml(n, false, 0);
        old.replaceWith(t.content.firstElementChild);
        renderEdges();
    }

    function portPoint(id, port) {
        const n = FB.node(id), el = FB.el.querySelector('[data-node="' + id + '"]');
        const p = el && el.querySelector(port === 'in' ? '.fbn-in' : '[data-port="' + port + '"]');
        if (!n) return { x: 0, y: 0 };
        if (!p) return { x: n.x + (port === 'in' ? 0 : NODE_W), y: n.y + 40 };
        return { x: n.x + p.offsetLeft + p.offsetWidth / 2, y: n.y + p.offsetTop + p.offsetHeight / 2 };
    }

    function curve(a, b) {
        const back = b.x < a.x + 30;
        const dx = back ? 110 + Math.min(220, Math.abs(b.x - a.x) * 0.18 + Math.abs(b.y - a.y) * 0.25) : Math.max(50, Math.abs(b.x - a.x) * 0.5);
        const c1 = { x: a.x + dx, y: a.y }, c2 = { x: b.x - dx, y: b.y };
        const mid = { x: (a.x + 3 * c1.x + 3 * c2.x + b.x) / 8, y: (a.y + 3 * c1.y + 3 * c2.y + b.y) / 8 };
        return { d: 'M' + a.x + ',' + a.y + ' C' + c1.x + ',' + c1.y + ' ' + c2.x + ',' + c2.y + ' ' + b.x + ',' + b.y, mid };
    }

    function renderEdges() {
        const g = $('[data-fbe]', FB.el), labels = $('[data-fblabels]', FB.el);
        if (!g) return;
        let svg = '', lab = '';
        FB.g.edges.forEach((e) => {
            if (!FB.node(e.from) || !FB.node(e.to)) return;
            const a = portPoint(e.from, e.port), b = portPoint(e.to, 'in');
            b.x -= 2;
            const c = curve(a, b);
            const n = (FB.stats.edges || {})[e.from + ':' + e.port] || 0;
            const sel = FB.selEdge === e.id;
            svg += '<g class="fbe-g p-' + e.port + (sel ? ' is-sel' : '') + (n ? ' is-flow' : '') + '" data-edge="' + e.id + '"><path class="fbe-hit" d="' + c.d + '"/><path class="fbe" d="' + c.d + '" marker-end="url(#' + (sel ? 'nlfbArrowOn' : 'nlfbArrow') + ')"/></g>';
            if (n || sel) lab += '<div class="fbe-label' + (sel ? ' is-sel' : '') + '" style="left:' + c.mid.x + 'px;top:' + c.mid.y + 'px" data-elabel="' + e.id + '">' + (n ? '<span title="People who went this way">' + ic('people') + nf(n) + '</span>' : '') + (sel ? '<button type="button" data-edel="' + e.id + '" title="Remove this arrow">' + ic('close') + '</button>' : '') + '</div>';
        });
        g.innerHTML = svg;
        labels.innerHTML = lab;
        $$('[data-edel]', labels).forEach((b) => b.addEventListener('pointerdown', (ev) => { ev.stopPropagation(); }));
        $$('[data-edel]', labels).forEach((b) => b.addEventListener('click', (ev) => { ev.stopPropagation(); removeEdge(b.dataset.edel); }));
    }

    /* ----------------------------------------------------------- changes */

    function snapshot() { FB.undo.push(JSON.stringify(FB.g)); if (FB.undo.length > 80) FB.undo.shift(); FB.redo = []; }
    function changed(renderId) {
        if (renderId === true) renderAll(false); else if (renderId) renderNode(renderId);
        scheduleSave();
        paintStatus(true);
    }
    function scheduleSave() {
        clearTimeout(FB.saveT);
        FB.saveT = setTimeout(saveDraft, 800);
    }
    async function saveDraft() {
        FB.saveT = null;
        if (FB.saving) { scheduleSave(); return; }
        FB.saving = true;
        paintStatus(true);
        try {
            const r = await call('funnel/flow', { body: { graph: FB.g } });
            FB.problems = r.data.problems;
            FB.dirty = r.data.dirty;
            // The server may have tidied ids or dropped an arrow it does not allow: keep its copy for those.
            const keepSel = FB.sel;
            if (JSON.stringify(r.data.draft.edges) !== JSON.stringify(FB.g.edges) || r.data.draft.nodes.length !== FB.g.nodes.length) { FB.g = r.data.draft; FB.sel = FB.node(keepSel) ? keepSel : null; renderAll(false); paintPanel(); }
        } catch (e) { toast(e.message, true); }
        FB.saving = false;
        paintStatus(false);
    }

    function paintStatus(saving) {
        const s = $('[data-fbstatus]', FB.el);
        if (!s) return;
        const pb = $('[data-fbt="publish"]', FB.el), dc = $('[data-fbt="discard"]', FB.el);
        const p = FB.problems || { blocking: [], warnings: [] };
        if (saving || FB.saving || FB.saveT) s.innerHTML = '<span class="is-saving"><i></i>Saving the draft</span>';
        else if (FB.dirty) s.innerHTML = '<span class="is-dirty"><i></i>Draft: not live yet</span>';
        else s.innerHTML = '<span class="is-live"><i></i>' + (FB.version ? 'Live · version ' + FB.version + (FB.publishedAt ? ' · ' + h(dayWords(FB.publishedAt)) : '') : 'Never published') + '</span>';
        pb.classList.toggle('is-gold', FB.dirty);
        pb.disabled = !FB.dirty || !!p.blocking.length;
        pb.title = p.blocking.length ? 'Fix first: ' + p.blocking[0] : (FB.dirty ? 'Make this draft the live flow' : 'Nothing new to publish');
        dc.classList.toggle('nlk-hide', !FB.dirty);
        const box = $('[data-fbprobs]', FB.el);
        const all = p.blocking.map((x) => ['is-bad', x]).concat(p.warnings.map((x) => ['', x]));
        box.innerHTML = all.length ? '<details' + (p.blocking.length ? ' open' : '') + '><summary>' + ic('warn') + (p.blocking.length ? p.blocking.length + ' to fix' : '') + (p.blocking.length && p.warnings.length ? ' · ' : '') + (p.warnings.length ? p.warnings.length + (p.warnings.length === 1 ? ' note' : ' notes') : '') + '</summary><ul>' + all.map((x) => '<li class="' + x[0] + '">' + h(x[1]) + '</li>').join('') + '</ul></details>' : '';
    }

    function addNode(type, x, y, from) {
        snapshot();
        const id = 'n' + uid();
        const base = { id, type, x: Math.round(x / 10) * 10, y: Math.round(y / 10) * 10 };
        const props = { email: { emailId: 0, withNews: true }, sequence: { title: 'New sequence', items: [] }, wait: { amount: 1, unit: 'days' }, condition: { check: 'opened_last', plans: [] }, goal: { check: 'clicked_any', plans: [], days: 7 }, end: {} }[type] || {};
        FB.g.nodes.push(Object.assign(base, props));
        if (from) {
            FB.g.edges = FB.g.edges.filter((e) => !(e.from === from.id && e.port === from.port));
            FB.g.edges.push({ id: 'e' + uid(), from: from.id, port: from.port, to: id });
        }
        FB.sel = id;
        FB.selEdge = null;
        changed(true);
        paintPanel();
        hideHelp();
        return id;
    }

    function removeNode(id) {
        const n = FB.node(id);
        if (!n || n.type === 'start') return;
        snapshot();
        FB.g.nodes = FB.g.nodes.filter((x) => x.id !== id);
        FB.g.edges = FB.g.edges.filter((e) => e.from !== id && e.to !== id);
        if (FB.sel === id) FB.sel = null;
        changed(true);
        paintPanel();
    }

    function duplicateNode(id) {
        const n = FB.node(id);
        if (!n || n.type === 'start') return;
        snapshot();
        const c = clone(n);
        c.id = 'n' + uid();
        c.x += 40; c.y += 60;
        if (c.items) c.items = c.items.map((i) => Object.assign({}, i, { id: 'i' + uid() }));
        FB.g.nodes.push(c);
        FB.sel = c.id;
        changed(true);
        paintPanel();
    }

    function addEdge(from, port, to) {
        if (from === to) return;
        const t = FB.node(to);
        if (!t || t.type === 'start') return;
        snapshot();
        FB.g.edges = FB.g.edges.filter((e) => !(e.from === from && e.port === port));
        FB.g.edges.push({ id: 'e' + uid(), from, port, to });
        changed(true);
    }

    function removeEdge(id) {
        snapshot();
        FB.g.edges = FB.g.edges.filter((e) => e.id !== id);
        if (FB.selEdge === id) FB.selEdge = null;
        changed(true);
    }

    function undoRedo(redo) {
        const from = redo ? FB.redo : FB.undo, to = redo ? FB.undo : FB.redo;
        if (!from.length) return;
        to.push(JSON.stringify(FB.g));
        FB.g = JSON.parse(from.pop());
        if (FB.sel && !FB.node(FB.sel)) FB.sel = null;
        FB.selEdge = null;
        changed(true);
        paintPanel();
    }

    /** Lay the blocks out left to right, yes above no, the way people walk. */
    function arrange() {
        snapshot();
        const out = {};
        FB.g.edges.forEach((e) => { (out[e.from] = out[e.from] || []).push(e); });
        Object.values(out).forEach((l) => l.sort((a, b) => (a.port === 'no') - (b.port === 'no')));
        const col = {}, order = [];
        const start = FB.g.nodes.find((n) => n.type === 'start');
        const walk = (id, c, path) => {
            if (path.has(id) || c > 80) return;
            if (col[id] == null) order.push(id);
            if (col[id] != null && col[id] >= c) return;
            col[id] = c;
            const p2 = new Set(path); p2.add(id);
            (out[id] || []).forEach((e) => walk(e.to, c + 1, p2));
        };
        if (start) walk(start.id, 0, new Set());
        const byCol = {};
        order.forEach((id) => { (byCol[col[id]] = byCol[col[id]] || []).push(id); });
        const tallest = Math.max(1, ...Object.values(byCol).map((l) => l.length));
        Object.keys(byCol).forEach((c) => {
            const l = byCol[c];
            l.forEach((id, i) => { const n = FB.node(id); n.x = 40 + c * 300; n.y = 60 + (tallest - l.length) * 95 + i * 190; });
        });
        let k = 0;
        const maxY = 60 + tallest * 190 + 60;
        FB.g.nodes.forEach((n) => { if (col[n.id] == null) { n.x = 40 + (k % 6) * 300; n.y = maxY + Math.floor(k / 6) * 190; k++; } });
        changed(true);
        requestAnimationFrame(fitView);
    }

    /* ----------------------------------------------------------- pointer */

    function worldAt(ev) {
        const r = $('[data-fbview]', FB.el).getBoundingClientRect(), v = FB.view;
        return { x: (ev.clientX - r.left - v.x) / v.z, y: (ev.clientY - r.top - v.y) / v.z, sx: ev.clientX - r.left, sy: ev.clientY - r.top };
    }

    function wireBoard(view) {
        view.addEventListener('wheel', (e) => {
            e.preventDefault();
            const r = view.getBoundingClientRect();
            if (e.ctrlKey || Math.abs(e.deltaY) >= Math.abs(e.deltaX)) zoomAt(e.clientX - r.left, e.clientY - r.top, Math.exp(-e.deltaY * (e.ctrlKey ? 0.01 : 0.0016)));
            else { FB.view.x -= e.deltaX; applyView(); }
        }, { passive: false });

        view.addEventListener('pointerdown', (e) => {
            if (e.button !== 0) return;
            if (e.target.closest('.fbe-label')) return;
            const port = e.target.closest('.fbn-out');
            const nodeEl = e.target.closest('.fbn');
            const edge = e.target.closest('[data-edge]');
            view.focus({ preventScroll: true });
            closeQuick();
            hideHelp();
            if (port && nodeEl) { startConnect(e, nodeEl.dataset.node, port.dataset.port); return; }
            if (nodeEl) { startDrag(e, nodeEl.dataset.node); return; }
            if (edge) { FB.selEdge = edge.dataset.edge; FB.sel = null; renderEdges(); paintPanel(); return; }
            startPan(e);
        });

        view.addEventListener('keydown', (e) => {
            if (e.target.closest('input,textarea,select')) return;
            if ((e.key === 'Delete' || e.key === 'Backspace') && (FB.sel || FB.selEdge)) { e.preventDefault(); if (FB.selEdge) removeEdge(FB.selEdge); else removeNode(FB.sel); }
            else if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 'z') { e.preventDefault(); undoRedo(e.shiftKey); }
            else if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 'y') { e.preventDefault(); undoRedo(true); }
            else if (e.key === 'Escape') { if (FB.sel || FB.selEdge) { FB.sel = null; FB.selEdge = null; renderAll(false); paintPanel(); } else if (FB.full) toggleFull(); }
        });
    }

    function startPan(e) {
        const v0 = Object.assign({}, FB.view), x0 = e.clientX, y0 = e.clientY;
        let moved = false;
        const view = $('[data-fbview]', FB.el);
        view.classList.add('is-panning');
        const move = (ev) => { const dx = ev.clientX - x0, dy = ev.clientY - y0; if (Math.abs(dx) + Math.abs(dy) > 3) moved = true; FB.view.x = v0.x + dx; FB.view.y = v0.y + dy; applyView(); };
        const up = () => {
            document.removeEventListener('pointermove', move); document.removeEventListener('pointerup', up);
            view.classList.remove('is-panning');
            if (!moved && (FB.sel || FB.selEdge)) { FB.sel = null; FB.selEdge = null; renderAll(false); paintPanel(); }
        };
        document.addEventListener('pointermove', move); document.addEventListener('pointerup', up);
    }

    function startDrag(e, id) {
        const n = FB.node(id);
        const el = FB.el.querySelector('[data-node="' + id + '"]');
        const x0 = e.clientX, y0 = e.clientY, nx = n.x, ny = n.y;
        const before = JSON.stringify(FB.g);
        let moved = false, raf = 0;
        if (FB.sel !== id) { FB.sel = id; FB.selEdge = null; $$('.fbn.is-sel', FB.el).forEach((x) => x.classList.remove('is-sel')); el.classList.add('is-sel'); renderEdges(); paintPanel(); }
        FB.drag = { id };
        const move = (ev) => {
            const dx = (ev.clientX - x0) / FB.view.z, dy = (ev.clientY - y0) / FB.view.z;
            if (!moved && Math.abs(dx) + Math.abs(dy) < 3) return;
            if (!moved) { moved = true; el.classList.add('is-drag'); }
            n.x = Math.round(nx + dx); n.y = Math.round(ny + dy);
            el.style.left = n.x + 'px'; el.style.top = n.y + 'px';
            if (!raf) raf = requestAnimationFrame(() => { raf = 0; renderEdges(); });
        };
        const up = () => {
            document.removeEventListener('pointermove', move); document.removeEventListener('pointerup', up);
            FB.drag = null;
            el.classList.remove('is-drag');
            if (moved) {
                n.x = Math.round(n.x / 10) * 10; n.y = Math.round(n.y / 10) * 10;
                el.style.left = n.x + 'px'; el.style.top = n.y + 'px';
                FB.undo.push(before); FB.redo = [];
                renderEdges();
                changed(false);
            }
        };
        document.addEventListener('pointermove', move); document.addEventListener('pointerup', up);
    }

    function startConnect(e, from, port) {
        const tmp = $('[data-fbtmp]', FB.el);
        const a = portPoint(from, port);
        let target = null;
        FB.drag = { connect: true };
        FB.el.classList.add('is-connecting');
        const move = (ev) => {
            const w = worldAt(ev);
            tmp.setAttribute('d', curve(a, { x: w.x, y: w.y }).d);
            const hit = document.elementFromPoint(ev.clientX, ev.clientY);
            const t = hit && hit.closest('.fbn');
            const ok = t && t.dataset.node !== from && FB.node(t.dataset.node).type !== 'start' ? t : null;
            if (ok !== target) { if (target) target.classList.remove('is-target'); target = ok; if (target) target.classList.add('is-target'); }
        };
        const up = (ev) => {
            document.removeEventListener('pointermove', move); document.removeEventListener('pointerup', up);
            FB.drag = null;
            FB.el.classList.remove('is-connecting');
            tmp.setAttribute('d', '');
            if (target) { target.classList.remove('is-target'); addEdge(from, port, target.dataset.node); return; }
            const w = worldAt(ev);
            const view = $('[data-fbview]', FB.el).getBoundingClientRect();
            if (ev.clientX >= view.left && ev.clientX <= view.right && ev.clientY >= view.top && ev.clientY <= view.bottom && Math.hypot(w.x - a.x, w.y - a.y) > 30) {
                quickAdd(w, { id: from, port });
            }
        };
        document.addEventListener('pointermove', move); document.addEventListener('pointerup', up);
        move(e);
    }

    /** Let go of an arrow on empty space: pick the block that goes there, already connected. */
    function quickAdd(w, from) {
        closeQuick();
        const v = FB.view;
        const m = el('<div class="nlfb-quick" data-fbquick style="left:' + (w.x * v.z + v.x) + 'px;top:' + (w.y * v.z + v.y) + 'px"><small>Add a block here</small>' + ['email', 'sequence', 'wait', 'condition', 'goal', 'end'].map((t) => '<button type="button" data-q="' + t + '" style="--c:' + NT[t].c + '"><span>' + ic(NT[t].ic) + '</span>' + h(NT[t].name) + '</button>').join('') + '</div>');
        $('[data-fbview]', FB.el).appendChild(m);
        $$('[data-q]', m).forEach((b) => b.addEventListener('click', () => { closeQuick(); addNode(b.dataset.q, w.x + 6, w.y - 40, from); }));
        m.addEventListener('pointerdown', (e) => e.stopPropagation());
    }
    function closeQuick() { const m = FB.el && FB.el.querySelector('[data-fbquick]'); if (m) m.remove(); }

    function wireBar(root0) {
        $$('[data-fbt]', root0).forEach((b) => b.addEventListener('click', () => {
            const view = $('[data-fbview]', FB.el);
            ({
                undo: () => undoRedo(false), redo: () => undoRedo(true),
                zin: () => zoomAt(view.clientWidth / 2, view.clientHeight / 2, 1.2), zout: () => zoomAt(view.clientWidth / 2, view.clientHeight / 2, 1 / 1.2),
                fit: fitView, arrange, full: toggleFull, publish: () => publishFlow(b), discard: () => discardFlow(b),
            })[b.dataset.fbt]();
        }));
        // The palette: drag a block onto the board, or tap it to drop it in the middle.
        $$('[data-add]', root0).forEach((b) => b.addEventListener('pointerdown', (e) => {
            if (e.button !== 0) return;
            e.preventDefault();
            const type = b.dataset.add;
            const x0 = e.clientX, y0 = e.clientY;
            let ghost = null;
            const move = (ev) => {
                if (!ghost && Math.hypot(ev.clientX - x0, ev.clientY - y0) > 5) {
                    ghost = el('<div class="nlfb-ghost" style="--c:' + NT[type].c + '"><span>' + ic(NT[type].ic) + '</span><b>' + h(NT[type].name) + '</b></div>');
                    portal.appendChild(ghost);
                }
                if (ghost) { ghost.style.left = ev.clientX + 'px'; ghost.style.top = ev.clientY + 'px'; }
            };
            const up = (ev) => {
                document.removeEventListener('pointermove', move); document.removeEventListener('pointerup', up);
                const view = $('[data-fbview]', FB.el);
                const r = view.getBoundingClientRect();
                if (ghost) {
                    ghost.remove();
                    if (ev.clientX >= r.left && ev.clientX <= r.right && ev.clientY >= r.top && ev.clientY <= r.bottom) { const w = worldAt(ev); addNode(type, w.x - NODE_W / 2, w.y - 30); }
                } else {
                    // A tap: in the middle of what is on screen, a little lower each time so blocks do not stack.
                    const v = FB.view, k = FB.g.nodes.length % 5;
                    addNode(type, (view.clientWidth / 2 - v.x) / v.z - NODE_W / 2 + k * 24, (view.clientHeight / 2 - v.y) / v.z - 50 + k * 24);
                }
            };
            document.addEventListener('pointermove', move); document.addEventListener('pointerup', up);
        }));
    }

    function toggleFull() {
        FB.full = !FB.full;
        FB.el.classList.toggle('is-full', FB.full);
        document.body.style.overflow = FB.full ? 'hidden' : (openLayers ? 'hidden' : '');
        const b = $('[data-fbt="full"]', FB.el);
        b.innerHTML = ic(FB.full ? 'shrink' : 'expand');
        b.title = FB.full ? 'Leave full screen (Esc)' : 'Full screen';
        requestAnimationFrame(() => { renderEdges(); fitView(); $('[data-fbview]', FB.el).focus({ preventScroll: true }); });
    }

    async function publishFlow(btn) {
        if (FB.saveT || FB.saving) { clearTimeout(FB.saveT); await saveDraft(); }
        const p = FB.problems || { blocking: [], warnings: [] };
        if (p.blocking.length) { toast('Fix first: ' + p.blocking[0], true); return; }
        const notes = p.warnings.length ? ' Notes: ' + p.warnings.join(' ') : '';
        if (!(await confirmBox('Publish this flow?', 'It becomes the live flow. People already in the funnel continue from where they stand; anyone on a block you removed moves on to the next block.' + notes, 'Publish'))) return;
        await busy(btn, async () => {
            const r = await call('funnel/flow/publish', { body: {} });
            toast(r.message);
            F.data = r.data.dashboard;
            const keep = FB.sel;
            mountFlow(FB.el, F.data.flow, false);
            FB.sel = keep && FB.node(keep) ? keep : null;
            renderAll(false); paintPanel();
            refreshFunnel();
        });
    }

    async function discardFlow(btn) {
        if (!(await confirmBox('Throw away the changes?', 'The draft goes back to the live flow (version ' + FB.version + '). Your changes since then are lost.', 'Throw them away', true))) return;
        clearTimeout(FB.saveT); FB.saveT = null;
        await busy(btn, async () => {
            const r = await call('funnel/flow/discard', { body: {} });
            toast(r.message);
            F.data = r.data.dashboard;
            FB.undo = []; FB.redo = [];
            mountFlow(FB.el, F.data.flow, false);
        });
    }

    /* ------------------------------------------------------------ the panel */

    function paintPanel() {
        const box = $('[data-fbpanel]', FB.el);
        if (!box) return;
        const main = $('.nlfb-main', FB.el);
        const n = FB.sel ? FB.node(FB.sel) : null;
        const e = !n && FB.selEdge ? FB.g.edges.find((x) => x.id === FB.selEdge) : null;
        main.classList.toggle('has-panel', !!(n || e));
        if (!n && !e) { box.innerHTML = ''; return; }
        if (e) {
            const cnt = (FB.stats.edges || {})[e.from + ':' + e.port] || 0;
            const fromN = FB.node(e.from), toN = FB.node(e.to);
            box.innerHTML = '<div class="nlfb-ph"><span class="fbn-ic" style="--c:#64748b">' + ic('move') + '</span><div class="nlk-grow"><b>An arrow</b><small>' + h(nodeWords(fromN)[0]) + (portsOf(fromN.type).length > 1 ? ' (' + PORT_WORDS[fromN.type][e.port] + ')' : '') + ' → ' + h(nodeWords(toN)[0]) + '</small></div><button type="button" class="nlk-btn is-icon is-sm is-ghost" data-pclose>' + ic('close') + '</button></div>' +
                '<div class="nlfb-pb"><div class="nlf-mini-kpis"><div><small>People who went this way</small><b>' + nf(cnt) + '</b></div></div><button type="button" class="nlk-btn is-danger" data-edel2>' + ic('trash') + '<span>Remove the arrow</span></button><small class="nlf-muted">Without it, people who take this way out leave the funnel there.</small></div>';
            $('[data-pclose]', box).addEventListener('click', () => { FB.selEdge = null; renderEdges(); paintPanel(); });
            $('[data-edel2]', box).addEventListener('click', () => removeEdge(e.id));
            return;
        }
        const t = NT[n.type], st = (FB.stats.nodes || {})[n.id] || {};
        const sent = st.sent || 0;
        const stats = [['Here now', nf(st.here || 0)]];
        if (n.type === 'email' || n.type === 'sequence') stats.push(['Sent', nf(sent)], ['Opened', pctWords(pct(st.opened || 0, sent)) + ' · ' + nf(st.opened || 0)], ['Clicked', pctWords(pct(st.clicked || 0, sent)) + ' · ' + nf(st.clicked || 0)], ['Left after', nf(st.unsub || 0)]);
        portsOf(n.type).forEach((p) => { if (portsOf(n.type).length > 1) stats.push([PORT_WORDS[n.type][p], nf((FB.stats.edges || {})[n.id + ':' + p] || 0)]); });
        if (n.type === 'start' || n.type === 'wait' || n.type === 'end') { const out = (FB.stats.edges || {})[n.id + ':out']; if (out != null) stats.push(['Passed through', nf(out)]); }
        box.innerHTML = '<div class="nlfb-ph"><span class="fbn-ic" style="--c:' + t.c + '">' + ic(t.ic) + '</span><div class="nlk-grow"><b>' + h(t.name) + '</b><small>' + h(t.line) + '</small></div><button type="button" class="nlk-btn is-icon is-sm is-ghost" data-pclose title="Close">' + ic('close') + '</button></div>' +
            '<div class="nlfb-pb">' +
            '<div class="nlf-mini-kpis">' + stats.map((x) => '<div><small>' + h(x[0]) + '</small><b>' + h(x[1]) + '</b></div>').join('') + '</div>' +
            '<div class="nlk-box" data-pset>' + panelFields(n) + '</div>' +
            '<div class="nlk-box"><div class="nlk-line"><h4 class="nlk-grow">The people</h4><div class="nlk-seg" data-pwho><button type="button" data-v="here" class="is-on">Here now</button>' + (n.type === 'email' || n.type === 'sequence' ? '<button type="button" data-v="got">Got it</button><button type="button" data-v="opened">Opened</button><button type="button" data-v="clicked">Clicked</button>' : '') + '</div></div><div data-ppeople><div class="nlk-skel"></div></div></div>' +
            (n.type !== 'start' ? '<div class="nlk-line" style="gap:6px"><button type="button" class="nlk-btn is-sm" data-pdup>' + ic('dup') + '<span>Duplicate</span></button><button type="button" class="nlk-btn is-sm is-ghost is-danger" data-pdel>' + ic('trash') + '<span>Delete the block</span></button></div>' : '') +
            '</div>';
        $('[data-pclose]', box).addEventListener('click', () => { FB.sel = null; renderAll(false); paintPanel(); });
        const dup = $('[data-pdup]', box), del = $('[data-pdel]', box);
        if (dup) dup.addEventListener('click', () => duplicateNode(n.id));
        if (del) del.addEventListener('click', async () => { if (await confirmBox('Delete this block?', 'Its arrows go with it. People standing on it move on to the next block when you publish.', 'Delete', true)) removeNode(n.id); });
        wireFields(n, $('[data-pset]', box));
        let who = 'here';
        const loadWho = async () => {
            const pb = $('[data-ppeople]', box);
            if (!pb) return;
            try {
                const r = await call('funnel/node/' + encodeURIComponent(n.id) + '/people' + (who === 'opened' || who === 'clicked' ? '?filter=' + who : ''));
                const d = r.data;
                const list = who === 'here' ? d.here.map((x) => ({ id: x.personId, name: x.name || x.email, sub: 'since ' + dayWords(x.since) + (x.next ? ' · next ' + until(x.next) : '') }))
                    : d.rows.map((x) => ({ id: x.personId, name: x.name || x.email, sub: (x.status === 'failed' ? 'did not get it' : dayWords(x.sentAt || '') + (x.openedAt ? ' · opened' : '') + (x.clickedAt ? ' · clicked' : '')) + (n.type === 'sequence' ? ' · ' + (x.subject || '') : '') }));
                pb.innerHTML = list.length ? list.slice(0, 60).map((x) => '<button type="button" class="nlf-wait" data-person="' + x.id + '"><i class="nlf-av">' + h(initials(x.name)) + '</i><span><b>' + h(x.name) + '</b><small>' + h(x.sub) + '</small></span></button>').join('') + (list.length > 60 ? '<small class="nlf-muted">And ' + nf(list.length - 60) + ' more.</small>' : '')
                    : '<small class="nlf-muted">' + (who === 'here' ? 'Nobody is standing on this block right now.' : 'Nobody yet.') + '</small>';
                $$('[data-person]', pb).forEach((b) => b.addEventListener('click', () => { if (+b.dataset.person) openPerson(+b.dataset.person); }));
            } catch (x) { pb.innerHTML = '<div class="nlk-errline">' + h(x.message) + '</div>'; }
        };
        $$('[data-pwho] button', box).forEach((b) => b.addEventListener('click', () => { who = b.dataset.v === 'got' ? 'got' : b.dataset.v; $$('[data-pwho] button', box).forEach((x) => x.classList.toggle('is-on', x === b)); loadWho(); }));
        loadWho();
    }

    function radioList(name, opts, cur) {
        return '<div class="nlf-radios" data-radio="' + name + '">' + opts.map((o) => '<button type="button" class="nlf-radio' + (cur === o[0] ? ' is-on' : '') + '" data-v="' + o[0] + '"><i></i><span><b>' + h(o[1]) + '</b>' + (o[2] ? '<small>' + h(o[2]) + '</small>' : '') + '</span></button>').join('') + '</div>';
    }
    const planBoxes = (n) => '<div class="nlfb-plans" data-plans' + (n.check === 'plan' ? '' : ' hidden') + '>' + Object.keys(PLAN_WORDS).map((p) => '<label class="nlfb-chk"><input type="checkbox" value="' + p + '"' + ((n.plans || []).includes(p) ? ' checked' : '') + '><span>' + h(PLAN_WORDS[p]) + '</span></label>').join('') + '</div>';

    function panelFields(n) {
        const sendTime = timeWords((F.data && F.data.settings.sendTime) || '06:00');
        switch (n.type) {
            case 'start':
                return '<h4>Who enters here</h4>' + radioList('who', [['everyone', 'Everyone who subscribes', 'Members who confirmed their email, and visitors who asked Anee on the site'], ['members', 'Members only', 'People with an anee.io account'], ['leads', 'Visitors without an account', 'People who asked Anee on the public site']], n.who) +
                    '<small class="nlf-muted">They enter the moment they join, and go straight to the block this one points to.</small>';
            case 'email': {
                const e = FB.emails[n.emailId];
                return '<h4>The email</h4>' + (n.emailId && e ? '<div class="nlfb-mail"><b>' + h(e.title) + '</b><small>' + h(e.gone ? 'Removed from the library: pick another' : e.subject) + '</small></div>' : '<div class="nlfb-mail is-empty"><b>No email yet</b><small>Pick one from the library, or write a new one.</small></div>') +
                    '<div class="nlk-line" style="flex-wrap:wrap;gap:6px"><button type="button" class="nlk-btn is-sm ' + (n.emailId ? '' : 'is-gold') + '" data-pick>' + ic('mail') + '<span>' + (n.emailId ? 'Change the email' : 'Pick an email') + '</span></button>' +
                    (n.emailId ? '<button type="button" class="nlk-btn is-sm" data-edit>' + ic('text') + '<span>Edit it</span></button><button type="button" class="nlk-btn is-sm" data-prev>' + ic('eye') + '<span>Preview</span></button><button type="button" class="nlk-btn is-sm" data-test>' + ic('send') + '<span>Test</span></button>' : '') + '</div>' +
                    '<div class="nlk-line"><div class="nlk-grow"><b style="font-size:13.5px">News card at the bottom</b><br><small class="nlf-muted">The newest Latest in Agriculture story</small></div><button type="button" class="nlk-switch' + (n.withNews ? ' is-on' : '') + '" data-news></button></div>' +
                    '<small class="nlf-muted">It goes the moment someone reaches this block (in the day, one email a day at most).</small>';
            }
            case 'sequence': {
                const items = n.items || [];
                const ist = FB.stats.items || {};
                // Each email opens in the full editor (2026-12-14, the owner: "in the sequences i can't edit the emails"),
                // and the emails can be dragged into another order: they trade places, the days stay where they are.
                return '<label class="nlk-field"><span>Name</span><input class="nlk-in" data-title value="' + h(n.title || '') + '" placeholder="Week 1"></label>' +
                    '<div class="nlk-line" style="flex-wrap:wrap;gap:6px"><h4 class="nlk-grow">' + items.length + (items.length === 1 ? ' email' : ' emails') + '</h4><button type="button" class="nlk-btn is-sm" data-inew>' + ic('pen') + '<span>Write a new one</span></button><button type="button" class="nlk-btn is-sm is-gold" data-iadd>' + ic('plus') + '<span>Add from the library</span></button></div>' +
                    '<small class="nlf-muted">Day 0 goes when someone enters this block; day 3 goes three days later at ' + h(sendTime) + '. One email a day at most. Tap an email to edit it' + (items.length > 1 ? '; drag ' + ic('grip', 'nlfb-inline-ic') + ' to change the order' : '') + '.</small>' +
                    '<div class="nlfb-items" data-ilist>' + (items.length ? items.map((it, i) => {
                        const e = FB.emails[it.emailId] || {}, s = ist[it.id] || {};
                        return '<div class="nlfb-item' + (it.active ? '' : ' is-off') + '" data-i="' + i + '"><span class="nlfb-grip" title="Drag to change the order">' + ic('grip') + '</span><label class="nlfb-day"><small>Day</small><input type="number" min="0" max="3650" value="' + it.day + '" data-iday></label>' +
                            '<div class="nlfb-item-main"><button type="button" class="nlfb-item-t" data-iedit title="Edit this email"><b>' + h(e.title || ('Email #' + it.emailId)) + '</b><small>' + (s.sent ? nf(s.sent) + ' sent · ' + pctWords(pct(s.opened || 0, s.sent)) + ' opened' : h(e.gone ? 'Removed from the library' : e.subject || '')) + '</small></button>' +
                            '<div class="nlfb-item-acts"><button type="button" data-iedit>' + ic('pen') + 'Edit</button><button type="button" data-iprev title="Preview" aria-label="Preview">' + ic('eye') + '</button><button type="button" data-itest title="Send a test" aria-label="Send a test">' + ic('send') + '</button>' +
                            '<button type="button" class="nlf-chip' + (it.withNews ? ' is-on' : '') + '" data-inews title="News card at the bottom">' + ic('news') + '</button>' +
                            '<button type="button" class="nlk-switch' + (it.active ? ' is-on' : '') + '" data-ion title="' + (it.active ? 'On' : 'Off: skipped') + '"></button>' +
                            '<button type="button" class="nlk-btn is-icon is-sm is-ghost" data-idel title="Take it out">' + ic('close') + '</button></div></div></div>';
                    }).join('') : '<div class="nlk-empty"><b>No emails yet</b>Write one, or add one from the library: the first goes on day 0.</div>') + '</div>';
            }
            case 'wait':
                return '<h4>How long</h4><div class="nlk-line" style="gap:8px"><input type="number" class="nlk-in" style="width:96px" min="0" max="' + (n.unit === 'hours' ? 720 : 365) + '" value="' + n.amount + '" data-amount><div class="nlk-seg" data-unit><button type="button" data-v="days"' + (n.unit === 'days' ? ' class="is-on"' : '') + '>Days</button><button type="button" data-v="hours"' + (n.unit === 'hours' ? ' class="is-on"' : '') + '>Hours</button></div></div>' +
                    '<small class="nlf-muted">' + (n.unit === 'days' ? 'Days: they move on that many days later, at ' + h(sendTime) + '.' : 'Hours: they move on that many hours after reaching this block.') + '</small>';
            case 'condition':
                return '<h4>The question</h4>' + radioList('check', Object.keys(FB.checks).map((k) => [k, FB.checks[k]]), n.check) + planBoxes(n) +
                    '<small class="nlf-muted">Asked the moment someone reaches it: Yes goes out the top dot, No out the bottom one. "The last email" is the last funnel email they got.</small>';
            case 'goal':
                return '<h4>Wait until they</h4>' + radioList('check', Object.keys(FB.goals).map((k) => [k, FB.goals[k]]), n.check) + planBoxes(n) +
                    '<label class="nlk-field"><span>For up to (days)</span><input type="number" class="nlk-in" style="width:110px" min="1" max="365" value="' + n.days + '" data-days></label>' +
                    '<small class="nlf-muted">"Did it" goes out the moment it happens (a click counts after they reached this block). "Timed out" goes out at ' + h(sendTime) + ' after the last day.</small>';
            case 'end':
                return '<h4>The end</h4><small class="nlf-muted">People who reach this block finish the funnel. A way out with no arrow ends the funnel too.</small>';
        }
        return '';
    }

    function wireFields(n, box) {
        const set = (fn, renderIt = true) => { snapshot(); fn(); changed(renderIt ? n.id : false); };
        $$('[data-radio] .nlf-radio', box).forEach((b) => b.addEventListener('click', () => {
            const key = b.closest('[data-radio]').dataset.radio;
            set(() => { n[key] = b.dataset.v; });
            $$('.nlf-radio', b.parentNode).forEach((x) => x.classList.toggle('is-on', x === b));
            const pl = $('[data-plans]', box);
            if (pl) pl.hidden = n.check !== 'plan';
        }));
        $$('[data-plans] input', box).forEach((c) => c.addEventListener('change', () => set(() => { n.plans = $$('[data-plans] input', box).filter((x) => x.checked).map((x) => x.value); })));
        const on = (sel, ev, fn) => { const x = $(sel, box); if (x) x.addEventListener(ev, fn); };
        on('[data-pick]', 'click', () => pickEmail(n.emailId ? 'Change the email' : 'Pick an email', (e) => { FB.emails[e.id] = { title: e.title, subject: e.subject }; set(() => { n.emailId = e.id; }); paintPanel(); }));
        on('[data-edit]', 'click', () => openBuilder(n.emailId, null, { onSaved: (e) => { FB.emails[e.id] = { title: e.title, subject: e.subject }; renderNode(n.id); paintPanel(); } }));
        on('[data-prev]', 'click', () => previewEmail(n.emailId, n.withNews, (FB.emails[n.emailId] || {}).title));
        on('[data-test]', 'click', () => testEmail(n.emailId, n.withNews));
        on('[data-news]', 'click', (e) => { set(() => { n.withNews = !n.withNews; }); e.currentTarget.classList.toggle('is-on', n.withNews); });
        on('[data-title]', 'change', (e) => set(() => { n.title = e.target.value.trim().slice(0, 80); }));
        on('[data-amount]', 'change', (e) => set(() => { n.amount = Math.max(0, Math.min(n.unit === 'hours' ? 720 : 365, parseInt(e.target.value, 10) || 0)); }));
        $$('[data-unit] button', box).forEach((b) => b.addEventListener('click', () => { set(() => { n.unit = b.dataset.v; n.amount = Math.min(n.amount, n.unit === 'hours' ? 720 : 365); }); paintPanel(); }));
        on('[data-days]', 'change', (e) => set(() => { n.days = Math.max(1, Math.min(365, parseInt(e.target.value, 10) || 1)); }));
        // A sequence's emails.
        const addItem = (e) => {
            FB.emails[e.id] = { title: e.title, subject: e.subject };
            const last = (n.items || []).reduce((m, i) => Math.max(m, i.day), -1);
            set(() => { n.items = (n.items || []).concat([{ id: 'i' + uid(), emailId: e.id, day: last + 1, withNews: true, active: true }]); });
            paintPanel();
        };
        on('[data-iadd]', 'click', () => pickEmail('Add an email to "' + (n.title || 'the sequence') + '"', addItem));
        on('[data-inew]', 'click', () => {
            let done = false;
            openBuilder(null, 'regular', { onSaved: (e) => { if (done || !e || !e.id) return; done = true; addItem({ id: e.id, title: e.title, subject: e.subject }); } });
        });
        // Dragged into another order: the emails take the days in the order they now stand.
        const list = $('[data-ilist]', box);
        if (list && (n.items || []).length > 1) {
            loadSortable().then((Sortable) => {
                if (!list.isConnected) return;
                Sortable.create(list, {
                    handle: '.nlfb-grip', animation: 160, ghostClass: 'nlk-ghost',
                    onEnd: (ev) => {
                        if (ev.oldIndex === ev.newIndex) return;
                        const days = n.items.map((x) => x.day);
                        const moved = n.items.slice();
                        moved.splice(ev.newIndex, 0, moved.splice(ev.oldIndex, 1)[0]);
                        set(() => { n.items = moved.map((x, k) => Object.assign(x, { day: days[k] })); });
                        paintPanel();
                    },
                });
            }).catch(() => { /* no dragging without the helper; the day numbers still order them */ });
        }
        $$('[data-i]', box).forEach((row) => {
            const it = n.items[+row.dataset.i];
            $('[data-iday]', row).addEventListener('change', (e) => { set(() => { it.day = Math.max(0, Math.min(3650, parseInt(e.target.value, 10) || 0)); n.items.sort((a, b) => a.day - b.day); }); paintPanel(); });
            $$('[data-iedit]', row).forEach((b) => b.addEventListener('click', () => {
                if ((FB.emails[it.emailId] || {}).gone) { toast('This email was removed from the library. Take it out and add another.', true); return; }
                openBuilder(it.emailId, null, { onSaved: (e) => { FB.emails[e.id] = { title: e.title, subject: e.subject }; renderNode(n.id); paintPanel(); } });
            }));
            $('[data-iprev]', row).addEventListener('click', () => previewEmail(it.emailId, it.withNews, (FB.emails[it.emailId] || {}).title));
            $('[data-itest]', row).addEventListener('click', () => testEmail(it.emailId, it.withNews));
            $('[data-inews]', row).addEventListener('click', (e) => { set(() => { it.withNews = !it.withNews; }); e.currentTarget.classList.toggle('is-on', it.withNews); });
            $('[data-ion]', row).addEventListener('click', (e) => { set(() => { it.active = !it.active; }); e.currentTarget.classList.toggle('is-on', it.active); row.classList.toggle('is-off', !it.active); });
            $('[data-idel]', row).addEventListener('click', () => { set(() => { n.items = n.items.filter((x) => x !== it); }); paintPanel(); });
        });
    }

    /* ----------------------------------------------------- one person */

    async function openPerson(id) {
        const L = layer('nlf-drawer-layer', '<div class="nlf-drawer" role="dialog" aria-modal="true"><div class="nlf-drawer-head" data-ph><div class="nlk-grow"><div class="nlk-skel" style="height:40px;width:60%"></div></div><button type="button" class="nlk-btn is-icon is-ghost" data-x title="Close">' + ic('close') + '</button></div><div class="nlf-drawer-body" data-pb><div class="nlk-skel"></div><div class="nlk-skel"></div></div></div>');
        const close = () => L._close();
        L.addEventListener('click', (e) => { if (e.target === L || e.target.closest('[data-x]')) close(); });
        L._esc = close;
        try {
            const d = (await call('funnel/person/' + id)).data;
            const p = d.person;
            const stt = P_STATUS[p.status] || ['', p.status];
            $('[data-ph]', L).innerHTML = '<i class="nlf-av is-big">' + h(initials(p.name || p.email)) + '</i><div class="nlk-grow"><b>' + h(p.name || p.email) + '</b><small>' + h(p.email) + (p.member ? ' · member' : ' · not a member') + ' · joined ' + h(dayWords(p.joinedAt, true)) + (p.source === 'existing' ? ' (added by hand)' : '') + '</small></div><span class="nlf-st ' + stt[0] + '">' + h(stt[1]) + '</span><button type="button" class="nlk-btn is-icon is-ghost" data-x title="Close">' + ic('close') + '</button>';
            const tl = d.events.map((s) => s.kind === 'branch'
                ? '<div class="nlf-tl is-branch"><span class="nlf-tl-dot"></span><div><b>' + h(s.block) + ': ' + (s.port === 'yes' ? 'yes' : 'no') + '</b><small>' + h(dayWords(s.at) + ' ' + timeWords(s.at.slice(11, 16))) + '</small></div></div>'
                : '<div class="nlf-tl ' + (s.status === 'failed' ? 'is-fail' : s.clickedAt ? 'is-click' : s.openedAt ? 'is-open' : '') + '"><span class="nlf-tl-dot"></span><div><div class="nlk-line"><b class="nlk-grow">' + h(s.subject || '') + '</b>' + (s.block ? '<span class="nlf-ev-day">' + h(s.block) + '</span>' : '') + '</div>' +
                    '<small>' + (s.status === 'failed' ? '<span class="nlk-bad">Did not go: ' + h(s.error || '') + '</span>' : 'Sent ' + h(dayWords(s.sentAt) + ' ' + timeWords((s.sentAt || '').slice(11)))) +
                    (s.openedAt ? ' · opened ' + h(dayWords(s.openedAt) + ' ' + timeWords(s.openedAt.slice(11))) + (s.opens > 1 ? ' (' + s.opens + ' times)' : '') : (s.status === 'sent' ? ' · not opened yet' : '')) +
                    (s.clickedAt ? ' · clicked ' + s.clicks + (s.clicks === 1 ? ' time' : ' times') : '') + (s.unsubscribedAt ? ' · <span class="nlk-bad">unsubscribed here</span>' : '') + '</small>' +
                    (s.links && s.links.length ? '<div class="nlf-links">' + s.links.map((l) => '<a href="' + h(l.url) + '" target="_blank" rel="noopener" title="' + h(l.url) + '">' + ic('link') + h(l.url.replace(/^https?:\/\//, '').slice(0, 60)) + '</a>').join('') + '</div>' : '') + '</div></div>').join('');
            const now = p.status === 'active' ? '<div class="nlf-tl is-next"><span class="nlf-tl-dot"></span><div><b>Now at: ' + h(p.where || 'Start') + '</b><small>' + (p.nextAt ? 'Next look ' + h(dayWords(p.nextAt) + ' ' + timeWords(p.nextAt.slice(11))) + ' · ' + h(until(p.nextAt)) : '') + '</small></div></div>' : '';
            $('[data-pb]', L).innerHTML = '<div class="nlf-mini-kpis">' + [['Emails', nf(p.sent)], ['Opened', nf(p.opened) + ' · ' + pctWords(pct(p.opened, p.sent))], ['Clicked', nf(p.clicked) + ' · ' + pctWords(pct(p.clicked, p.sent))]].map((x) => '<div><small>' + x[0] + '</small><b>' + x[1] + '</b></div>').join('') + '</div>' +
                (p.note ? '<div class="nlk-errline">' + h(p.note) + '</div>' : '') +
                '<div class="nlk-box"><h4>Their path through the flow</h4><div class="nlf-timeline">' + (tl || '<small class="nlf-muted">No email yet.</small>') + now + '</div></div>';
        } catch (e) { $('[data-pb]', L).innerHTML = '<div class="nlk-errline">' + h(e.message) + '</div>'; }
    }

    /* ======================================================= the old list
       Onboard an old list (2026-12-14, the owner: "i have an old email list of
       farmers ... we can't blast them an email all at once since this is a new
       email account"). Imported people get a short sequence of the kit's own
       emails, one person at a time from the old list's own sender: a few on the
       first day, a few more each sending day, at random minutes in the day. A
       click joins them to the newsletter; a reply, an unsubscribe, a bounce or a
       spam mark ends their emails; too many of those pause it by itself. */

    Object.assign(I, {
        pen: '<path d="M12 20h9"/><path d="M16.5 3.5a2.12 2.12 0 013 3L7 19l-4 1 1-4z"/>',
        reply: '<path d="M9 17l-5-5 5-5"/><path d="M4 12h11a5 5 0 015 5v2"/>',
        pause: '<circle cx="12" cy="12" r="9"/><path d="M10 9v6M14 9v6"/>',
    });

    const O = { data: null, people: { q: '', status: '', page: 1 }, seq: 0, timer: null };
    const O_TONE = { waiting: '', active: 'is-ok', done: 'is-gold', joined: 'is-ok', replied: 'is-ok', unsubscribed: 'is-bad', bounced: 'is-bad', complained: 'is-bad', stopped: 'is-bad', skipped: '' };
    const O_OPEN = ['waiting', 'active', 'done'];

    /** Someone is typing on the tab: the minute's refresh waits. */
    const onbTyping = () => { const a = document.activeElement, b = $('[data-onboard]'); return !!(a && b && b.contains(a) && /^(INPUT|TEXTAREA|SELECT)$/.test(a.tagName)); };

    async function loadOnboard(quiet) {
        const box = $('[data-onboard]');
        if (!box) return;
        const my = ++O.seq;
        if (!quiet && !O.data) box.innerHTML = '<div class="nlk-skel" style="height:150px"></div><div class="nlk-skel" style="height:420px"></div>';
        try {
            const r = await call('onboard');
            if (my !== O.seq) return;
            O.data = r.data;
            paintOnboard(!quiet);
        } catch (e) {
            if (my === O.seq && !O.data) box.innerHTML = '<div class="nlk-errline" style="margin:12px 0">' + h(e.message) + '</div>';
        }
        clearTimeout(O.timer);
        O.timer = setTimeout(function tick() {
            if (S.mode === 'onboard' && document.visibilityState === 'visible' && !openLayers && !onbTyping()) loadOnboard(true);
            else O.timer = setTimeout(tick, 30000);
        }, 60000);
    }

    /** After a change: the server's fresh page. */
    function onbFresh(r) {
        if (r && r.data && r.data.dashboard) { O.data = r.data.dashboard; paintOnboard(false); }
    }

    const hoursWords = (s) => timeWords(s.hoursFrom) + ' to ' + timeWords(s.hoursTo);
    const limitRing = (rate, max) => ring(Math.min(100, max ? (100 * (rate || 0)) / max : 0), (rate || 0) >= max ? '#b42318' : (rate || 0) >= max / 2 ? '#E8BE1C' : '#87B84C');

    function onbHeroHtml() {
        const d = O.data, s = d.settings, on = d.state === 'on', paused = d.state === 'paused';
        const nSteps = d.steps.filter((x) => x.active && !x.missing).length;
        const state = on ? 'Sending slowly' : paused ? 'Paused' : 'Off';
        return '<section class="nlf-hero ' + (on ? 'is-on' : 'is-off') + '">' +
            '  <div class="nlf-hero-l"><span class="nlf-state"><i></i>' + state + '</span>' +
            '    <h2>Bring an old list in slowly, so the new address stays out of spam.</h2>' +
            '    <p>Each person gets a short set of your emails, one person at a time' + (s.fromEmail ? ', from <b>' + h(s.fromEmail) + '</b>' : '') + '. It starts with ' + nf(s.startPerDay) + ' emails on the first day and adds about ' + nf(s.growPct) + '% each sending day, up to ' + nf(s.dailyCap) + ' a day, only from ' + h(hoursWords(s)) + (s.weekdaysOnly ? ', Monday to Friday' : '') + '. A click on a link joins them to the newsletter. A reply, an unsubscribe, a bounce or a spam mark ends their emails, and too many of those pause it by itself.</p>' +
            '    <div class="nlf-hero-tags"><span>' + ic('people') + nf(d.people) + (d.people === 1 ? ' person' : ' people') + ' imported</span><span>' + ic('mail') + nf(nSteps) + (nSteps === 1 ? ' email' : ' emails') + ' each</span><span>' + ic('clock') + h(hoursWords(s)) + '</span><span>' + ic('send') + 'Through ' + h(d.provider.name) + ', not the newsletter\'s lists</span></div></div>' +
            '  <div class="nlf-hero-r"><button type="button" class="nlf-power' + (on ? ' is-on' : '') + '" data-opower title="Start or pause the sending"><span class="nlf-power-knob"></span><b>' + (on ? 'ON' : 'OFF') + '</b></button>' +
            '    <div class="nlf-hero-acts"><button type="button" class="nlk-btn is-sm" data-oset>' + ic('gear') + '<span>Settings</span></button>' +
            '<button type="button" class="nlk-btn is-sm" data-oimport>' + ic('upload') + '<span>Import people</span></button>' +
            (on ? '<button type="button" class="nlk-btn is-sm is-ghost" data-orun title="Send whoever is due now, instead of waiting for the next ten minute pass">' + ic('bolt') + '<span>Send what is due</span></button>' : '') + '</div></div></section>';
    }

    function onbAlertsHtml() {
        const d = O.data, s = d.settings;
        let out = '';
        if (d.state === 'paused' && s.pausedReason) {
            out += '<div class="nlo-alert is-bad">' + ic('pause') + '<div><b>' + (/^Paused by itself/i.test(s.pausedReason) ? 'It paused by itself' : 'Paused') + (s.pausedAt ? ' on ' + h(whenWords(s.pausedAt)) : '') + '</b><p>' + h(s.pausedReason.replace(/^Paused by itself:\s*/i, '')) + '</p><small>Everyone keeps their place. Start it again with the switch when you are ready.</small></div></div>';
        }
        if (d.problems.length) {
            out += '<div class="nlo-alert is-warn">' + ic('warn') + '<div><b>' + (d.state === 'on' ? 'Fix this, or it pauses itself at the next pass' : 'Before it can start') + '</b><ul>' + d.problems.map((p) => '<li>' + h(p) + '</li>').join('') + '</ul></div></div>';
        }
        if (d.warnings.length) {
            out += '<div class="nlo-alert">' + ic('shield') + '<div><b>Worth a look</b><ul>' + d.warnings.map((p) => '<li>' + h(p) + '</li>').join('') + '</ul></div></div>';
        }
        return out;
    }

    function onbKpisHtml(animate) {
        const d = O.data, t = d.totals, c = d.counts, s = d.settings, r = d.rates;
        const reached = d.people - c.waiting - c.skipped;
        return [
            ['people', 'Still to get emails', nf(d.peopleLeft), nf(d.people) + ' imported · ' + nf(c.skipped) + ' skipped', ring(pct(Math.max(0, reached), Math.max(1, d.people - c.skipped)), '#5b8def')],
            ['send', 'Emails sent', nf(t.sent), nf(d.left) + ' left' + (d.finish ? ' · done about ' + d.finish.words : ''), ring(pct(t.sent, t.sent + d.left), '#87B84C')],
            ['eye', 'Opened', pctWords(r.opened), nf(t.opened) + ' opened', ring(r.opened, '#3d6b22')],
            ['link', 'Clicked', pctWords(r.clicked), nf(c.joined) + ' joined the newsletter', ring(r.clicked, '#E8BE1C')],
            ['reply', 'Replied', nf(c.replied), 'Marked by you', ring(pct(c.replied, Math.max(1, reached)), '#2B3A1C')],
            ['close', 'Unsubscribed', pctWords(r.unsub), nf(t.unsub) + ' · pauses at ' + s.unsubMax + '%', limitRing(r.unsub, s.unsubMax)],
            ['warn', 'Bounced', pctWords(r.bounced), nf(t.bounced) + ' · pauses at ' + s.bounceMax + '%', limitRing(r.bounced, s.bounceMax)],
            ['shield', 'Marked as spam', pctWords(r.complained), nf(t.complained) + ' · pauses at ' + s.complaintMax + '%', limitRing(r.complained, s.complaintMax)],
        ].map((x, i) => '<div class="nlf-kpi' + (animate ? ' nlk-rise' : '') + '" style="animation-delay:' + i * 40 + 'ms"><div class="nlf-kpi-top"><span class="nlf-kpi-ic">' + ic(x[0]) + '</span><span class="nlf-kpi-label">' + h(x[1]) + '</span></div><div class="nlf-kpi-mid"><b class="nlf-count" data-count="' + h(String(x[2]).replace(/[^0-9.]/g, '')) + '" data-suffix="' + (String(x[2]).includes('%') ? '%' : '') + '">' + h(x[2]) + '</b>' + x[4] + '</div><small title="' + h(x[3]) + '">' + h(x[3]) + '</small></div>').join('');
    }

    function onbPaceHtml() {
        const d = O.data, s = d.settings, t = d.today, on = d.state === 'on';
        let line;
        if (!on) line = 'Nothing goes while it is ' + (d.state === 'paused' ? 'paused' : 'off') + '.';
        else if (!t.sendDay) line = 'Not a sending day. It goes on from the next weekday at ' + h(timeWords(s.hoursFrom)) + '.';
        else if (t.before) line = 'Starts at ' + h(timeWords(s.hoursFrom)) + (t.nextWords ? '; the first one about ' + h(t.nextWords) : '') + '.';
        else if (t.over || (t.sent >= t.quota && !t.due)) line = 'Done for today. More tomorrow' + (s.weekdaysOnly ? ' (or the next weekday)' : '') + '.';
        else line = t.due ? nf(t.due) + ' due now: they go within ten minutes.' : (t.nextWords ? 'The next one about ' + h(t.nextWords) + '.' : 'The rest of today\'s go as their minutes come.');
        const cap = Math.max(1, ...d.ramp.map((x) => x.quota));
        const bars = d.ramp.map((x) => {
            const dd = parseDay(x.date);
            return '<div class="nlo-rbar" title="' + h(dayWords(x.date) + ': up to ' + x.quota) + '"><b>' + nf(x.quota) + '</b><span style="--h:' + Math.max(4, (100 * x.quota) / cap) + '%"></span><small>' + (dd ? DAYS[dd.getDay()] : '') + '</small></div>';
        }).join('');
        const share = t.quota ? Math.min(100, (100 * t.sent) / t.quota) : 0;
        return '<section class="nlf-card"><div class="nlf-card-head"><div><b>The pace</b><small>A few more each sending day, at random minutes, the way a person writes</small></div><span class="nlf-st">Day ' + nf(t.rampDay) + ' of sending</span></div>' +
            '<div class="nlo-today"><div class="nlo-today-top"><b>' + nf(t.sent) + '</b><span>' + (t.sent > t.quota ? 'sent today (the limit is now ' + nf(t.quota) + ')' : 'of ' + nf(t.quota) + ' today') + '</span></div><div class="nlo-meter"><span style="width:' + share + '%"></span></div><small>' + line + '</small></div>' +
            '<div class="nlo-ramp-head"><small>The next sending days</small><small>Most in a day: ' + nf(s.dailyCap) + '</small></div><div class="nlo-ramp">' + bars + '</div>' +
            '<p class="nlo-finish">' + (d.finish ? ic('cal') + '<span>At this pace the last email goes about <b>' + h(d.finish.words) + '</b> (in ' + nf(d.finish.days) + (d.finish.days === 1 ? ' day' : ' days') + '), counting the waits between the emails.</span>' : ic('cal') + '<span>' + (d.people ? 'Nothing left to send.' : 'Import people to see when it would be done.') + '</span>') + '</p></section>';
    }

    function onbSafetyHtml() {
        const d = O.data, s = d.settings, t = d.totals, r = d.rates;
        const meter = (label, rate, n, max, min, what) => {
            const share = Math.min(100, max ? (100 * (rate || 0)) / max : 0);
            const tone = (rate || 0) >= max ? 'is-bad' : share >= 50 ? 'is-warn' : 'is-ok';
            return '<div class="nlo-limit ' + tone + '"><div class="nlo-limit-top"><b>' + h(label) + '</b><span>' + pctWords(rate || 0) + ' <small>of ' + max + '%</small></span></div><div class="nlo-meter"><span style="width:' + Math.max(share, rate ? 3 : 0) + '%"></span></div><small>' + nf(n) + ' ' + h(what) + '. Pauses past ' + max + '% once at least ' + min + ' ' + (min === 1 ? 'has' : 'have') + ' happened.</small></div>';
        };
        return '<section class="nlf-card"><div class="nlf-card-head"><div><b>The safety limits</b><small>Mail services judge a new address by these. Past a limit it pauses by itself and says why.</small></div></div>' +
            '<div class="nlo-limits">' + meter('Bounced', r.bounced, t.bounced, s.bounceMax, 3, t.bounced === 1 ? 'address did not exist' : 'addresses did not exist') +
            meter('Marked as spam', r.complained, t.complained, s.complaintMax, 1, t.complained === 1 ? 'person pressed spam' : 'people pressed spam') +
            meter('Unsubscribed', r.unsub, t.unsub, s.unsubMax, 5, t.unsub === 1 ? 'person left' : 'people left') + '</div>' +
            (t.failed ? '<small class="nlk-bad">' + nf(t.failed) + ' refused by the mail service (see Just sent).</small>' : '') + '</section>';
    }

    function onbStepsHtml() {
        const d = O.data, st = d.steps;
        const rows = st.map((x, i) => {
            const stats = x.sent ? nf(x.sent) + ' sent · ' + pctWords(pct(x.opened, x.sent)) + ' opened · ' + nf(x.clicked) + ' clicked' : 'Not sent yet';
            return '<div class="nlo-step' + (x.active ? '' : ' is-off') + (x.missing ? ' is-missing' : '') + '" data-sid="' + x.id + '">' +
                '<span class="nlfb-grip" title="Drag to change the order">' + ic('grip') + '</span>' +
                '<span class="nlo-step-day"><small>Day</small><b>' + (x.active ? nf(x.day) : '–') + '</b></span>' +
                '<div class="nlo-step-main"><button type="button" class="nlo-step-t" data-oedit title="Edit this email"><b>' + h(x.title) + '</b><small>' + h(x.missing ? 'This email was deleted. Take it out of the list.' : (x.subject || 'No subject yet')) + '</small></button>' +
                '<div class="nlo-step-meta">' + (x.missing ? '' : x.spam ? spamPill({ kind: 'builder', spam: x.spam }).replace('data-spam-pill', 'data-ospam') : '<button type="button" class="nlk-pill sp-wait" data-ospam title="Check this email for spam signs">' + ic('shield') + 'Check for spam</button>') + '<span>' + h(stats) + '</span></div></div>' +
                (i === 0 ? '<span class="nlo-wait is-first"><small>First email</small><b>right away</b></span>' : '<label class="nlo-wait"><small>Wait</small><span><input type="number" min="1" max="60" value="' + x.waitDays + '" data-owait> days</span></label>') +
                '<div class="nlo-step-acts"><button type="button" class="nlk-btn is-icon is-sm is-ghost" data-oedit title="Edit">' + ic('pen') + '</button><button type="button" class="nlk-btn is-icon is-sm is-ghost" data-oprev title="Preview"' + (x.missing ? ' disabled' : '') + '>' + ic('eye') + '</button><button type="button" class="nlk-btn is-icon is-sm is-ghost" data-otest title="Send a test"' + (x.missing ? ' disabled' : '') + '>' + ic('send') + '</button>' +
                '<button type="button" class="nlk-switch' + (x.active ? ' is-on' : '') + '" data-oon title="' + (x.active ? 'On' : 'Off: skipped') + '"></button><button type="button" class="nlk-btn is-icon is-sm is-ghost" data-odel title="Take it out">' + ic('trash') + '</button></div></div>';
        }).join('');
        return '<section class="nlf-card"><div class="nlf-card-head"><div><b>The emails</b><small>Everyone gets these in this order. Each wait counts from the email before. Tap an email to open it in the full editor' + (st.length > 1 ? '; drag ' + ic('grip', 'nlfb-inline-ic') + ' to change the order' : '') + '.</small></div>' +
            '<div class="nlf-steps-acts">' + (st.length < 3 ? '<button type="button" class="nlk-btn is-sm" data-otpl>' + ic('plus') + '<span>Add the starter emails</span></button>' : '') + '<button type="button" class="nlk-btn is-sm is-gold" data-onew>' + ic('pen') + '<span>Write a new one</span></button></div></div>' +
            (st.length ? '<div class="nlo-steps" data-osteps>' + rows + '</div>' : '<div class="nlk-empty"><b>No emails yet</b>Add the three starter emails (Taglish, ready to change) or write your own.<br><button type="button" class="nlk-btn is-gold" data-otpl>' + ic('plus') + '<span>Add the starter emails</span></button></div>') + '</section>';
    }

    function onbPeopleHtml() {
        const d = O.data, c = d.counts, P = O.people;
        const opts = [['', 'Everyone (' + nf(d.people) + ')']].concat(Object.keys(c).map((k) => [k, ({ waiting: 'Not started', active: 'Getting the emails', done: 'Got every email', joined: 'Joined the newsletter', replied: 'Replied', unsubscribed: 'Unsubscribed', bounced: 'Bounced', complained: 'Marked as spam', stopped: 'Stopped', skipped: 'Skipped' })[k] + ' (' + nf(c[k]) + ')']));
        return '<section class="nlf-card"><div class="nlf-card-head"><div><b>The people</b><small>Everyone imported, where they stand, and why some were skipped</small></div>' +
            '<div class="nlf-steps-acts"><label class="nlk-search">' + ic('search') + '<input type="search" placeholder="Find a person, farm or place" data-opq value="' + h(P.q) + '"></label>' +
            '<select class="nlk-in nlo-sel" data-ops>' + opts.map((o) => '<option value="' + o[0] + '"' + (P.status === o[0] ? ' selected' : '') + '>' + h(o[1]) + '</option>').join('') + '</select></div></div>' +
            '<div class="nlo-tools"><button type="button" class="nlk-btn is-sm" data-oimport>' + ic('upload') + '<span>Import people</span></button><button type="button" class="nlk-btn is-sm" data-oreplied>' + ic('reply') + '<span>Who replied</span></button>' +
            ((c.waiting || c.skipped) ? '<button type="button" class="nlk-btn is-sm is-ghost is-danger" data-oremove>' + ic('trash') + '<span>Take out the ones not started</span></button>' : '') + '</div>' +
            '<div data-opeople><div class="nlk-skel"></div></div></section>';
    }

    function onbSideHtml() {
        const d = O.data, p = d.provider;
        const EV = { opened: 'opened', clicked: 'clicked a link', unsubscribed: 'unsubscribed', bounced: 'bounced', complained: 'marked it as spam' };
        const recent = d.recent.length ? d.recent.map((x) => {
            const bad = x.status === 'failed' || x.event === 'bounced' || x.event === 'complained' || x.event === 'unsubscribed';
            const what = x.status === 'failed' ? 'was not sent' + (x.error ? ': ' + x.error : '') : x.status === 'sending' ? 'is being sent' : (x.event ? EV[x.event] : 'got it');
            return '<div class="nlf-ev ' + (bad ? 'is-fail' : x.event === 'clicked' ? 'is-click' : x.event === 'opened' ? 'is-open' : 'is-sent') + '"><span class="nlf-ev-ic">' + ic(bad ? 'close' : x.event === 'clicked' ? 'link' : x.event === 'opened' ? 'eye' : 'send') + '</span><span class="nlf-ev-w"><b>' + h(x.email) + '</b> ' + h(what) + ' <em>' + h(x.subject || '') + '</em></span><small>' + h(ago(x.at)) + '</small></div>';
        }).join('') : '<div class="nlk-empty"><b>Nothing sent yet</b>Each email shows here as it goes.</div>';
        return '<aside class="nlf-side">' +
            '<section class="nlf-card"><div class="nlf-card-head"><div><b>Just sent</b><small>The last twelve, newest first</small></div></div><div class="nlf-feed">' + recent + '</div></section>' +
            '<section class="nlf-card"><div class="nlf-card-head"><div><b>How it sends</b><small>Separate from the daily newsletter</small></div></div><div class="nlo-how">' +
            '<div><span>From</span><b>' + (p.from ? h(p.from) : '<em class="nlk-bad">Not set yet (Settings)</em>') + '</b></div>' +
            '<div><span>Replies go to</span><b>' + (p.replyTo ? h(p.replyTo) : '–') + '</b></div>' +
            '<div><span>Mail service</span><b>' + h(p.name) + (p.ready ? '' : ' <em class="nlk-bad">(no key on the server)</em>') + '</b></div>' +
            '<div><span>The clock</span><b>' + (d.tickAlive ? 'Running, every ten minutes' : '<em class="nlk-bad">Not seen in the last 25 minutes</em>') + '</b></div>' +
            '<small>One email per person, each with its own unsubscribe link, the unsubscribe headers Gmail and Yahoo ask for, a plain text copy, and your postal address. The newsletter\'s Acumbamail lists are not used, so their good name is not at risk.</small></div></section>' +
            '</aside>';
    }

    function paintOnboard(animate) {
        const box = $('[data-onboard]');
        if (!box || !O.data) return;
        box.innerHTML = onbHeroHtml() + onbAlertsHtml() +
            '<div class="nlf-kpis nlo-kpis" data-okpis>' + onbKpisHtml(animate) + '</div>' +
            '<div class="nlf-row nlo-row">' + onbPaceHtml() + onbSafetyHtml() + '</div>' +
            onbStepsHtml() +
            '<div class="nlf-row nlf-row-wide">' + onbPeopleHtml() + onbSideHtml() + '</div>';
        if (animate) countUp($('[data-okpis]', box));
        wireOnboard(box);
        loadOnbPeople();
    }

    function wireOnboard(box) {
        const on = (sel, ev, fn) => $$(sel, box).forEach((b) => b.addEventListener(ev, fn));
        on('[data-opower]', 'click', (e) => onbPower(e.currentTarget));
        on('[data-oset]', 'click', openOnbSettings);
        on('[data-oimport]', 'click', openOnbImport);
        on('[data-oreplied]', 'click', openOnbReplied);
        on('[data-orun]', 'click', (e) => busy(e.currentTarget, async () => { const r = await call('onboard/run', { body: {} }); toast(r.message); onbFresh(r); }));
        on('[data-otpl]', 'click', (e) => busy(e.currentTarget, async () => { const r = await call('onboard/templates', { body: {} }); toast(r.message); onbFresh(r); }));
        on('[data-onew]', 'click', (e) => busy(e.currentTarget, async () => {
            const r = await call('onboard/step', { body: { waitDays: 3 } });
            onbFresh(r);
            openBuilder(r.data.emailId, null, { onSaved: () => loadOnboard(true) });
        }));
        on('[data-oremove]', 'click', async (e) => {
            const n = (O.data.counts.waiting || 0) + (O.data.counts.skipped || 0);
            if (!(await confirmBox('Take out the ones not started?', 'The ' + n + ' people who have had no email yet (not started or skipped) leave the list, to undo an import. Nobody who got an email is touched.', 'Take them out', true))) return;
            busy(e.currentTarget, async () => { const r = await call('onboard/remove', { body: { which: 'both' } }); toast(r.message); onbFresh(r); });
        });

        // The emails: order, waits, switches, edit, preview, test, take out.
        const saveSteps = (rows) => call('onboard/steps', { body: { steps: rows } }).then((r) => { toast(r.message); onbFresh(r); }).catch((err) => { toast(err.message, true); loadOnboard(true); });
        const order = () => $$('[data-sid]', box).map((row) => ({ id: +row.dataset.sid }));
        $$('[data-sid]', box).forEach((row) => {
            const st = O.data.steps.find((x) => x.id === +row.dataset.sid);
            if (!st) return;
            $$('[data-oedit]', row).forEach((b) => b.addEventListener('click', () => {
                if (st.missing) { toast('This email was deleted. Take it out of the list and add another.', true); return; }
                openBuilder(st.emailId, null, { onSaved: () => loadOnboard(true) });
            }));
            $('[data-oprev]', row).addEventListener('click', (e) => busy(e.currentTarget, async () => { const r = await call('onboard/preview', { body: { emailId: st.emailId } }); previewSheet(st.title, r.data.html); }));
            $('[data-otest]', row).addEventListener('click', async () => {
                const to = await askText('Send a test', 'Send it to', (S.boot && S.boot.settings.testTo) || C.userEmail || '', 'you@example.com');
                if (!to) return;
                try { const r = await call('onboard/test', { body: { emailId: st.emailId, to } }); toast(r.message); } catch (err) { toast(err.message, true); }
            });
            const wait = $('[data-owait]', row);
            if (wait) wait.addEventListener('change', () => {
                const v = Math.max(1, Math.min(60, parseInt(wait.value, 10) || 1));
                wait.value = v;
                saveSteps(order().map((x) => (x.id === st.id ? Object.assign(x, { waitDays: v }) : x)));
            });
            $('[data-oon]', row).addEventListener('click', () => saveSteps(order().map((x) => (x.id === st.id ? Object.assign(x, { active: !st.active }) : x))));
            $('[data-odel]', row).addEventListener('click', async (e) => {
                if (!(await confirmBox('Take this email out?', '"' + st.title + '" leaves the list. People who already got it keep it in their inbox; the others will not get it.', 'Take it out', true))) return;
                busy(e.currentTarget, async () => { const r = await call('onboard/step/' + st.id + '/delete', { body: {} }); toast(r.message); onbFresh(r); });
            });
            const pill = $('[data-ospam]', row);
            if (pill && pill.tagName === 'BUTTON') pill.addEventListener('click', () => busy(pill, async () => { const r = await call('spamcheck', { body: { id: st.emailId } }); spamSheet(r.data.report, st.title); if (!st.spam) loadOnboard(true); }));
        });
        const list = $('[data-osteps]', box);
        if (list && O.data.steps.length > 1) {
            loadSortable().then((Sortable) => {
                if (!list.isConnected) return;
                Sortable.create(list, { handle: '.nlfb-grip', animation: 160, ghostClass: 'nlk-ghost', onEnd: (ev) => { if (ev.oldIndex !== ev.newIndex) saveSteps(order()); } });
            }).catch(() => { /* no dragging without the helper */ });
        }

        const q = $('[data-opq]', box);
        q.addEventListener('input', debounce(() => { O.people.q = q.value.trim(); O.people.page = 1; loadOnbPeople(); }, 300));
        $('[data-ops]', box).addEventListener('change', (e) => { O.people.status = e.target.value; O.people.page = 1; loadOnbPeople(); });
    }

    async function loadOnbPeople() {
        const box = $('[data-opeople]');
        if (!box) return;
        const P = O.people;
        try {
            const r = await call('onboard/people?q=' + encodeURIComponent(P.q) + '&status=' + encodeURIComponent(P.status) + '&page=' + P.page);
            const d = r.data;
            if (!d.rows.length) {
                box.innerHTML = '<div class="nlk-empty"><b>Nobody here' + (P.q || P.status ? ' with that' : ' yet') + '</b>' + (P.q || P.status ? 'Clear the search or the filter.' : 'Import the old list: paste it or pick a CSV file.') + (P.q || P.status ? '' : '<br><button type="button" class="nlk-btn is-gold" data-oimp2>' + ic('upload') + '<span>Import people</span></button>') + '</div>';
                const b = $('[data-oimp2]', box);
                if (b) b.addEventListener('click', openOnbImport);
                return;
            }
            box.innerHTML = '<div class="nlo-table"><div class="nlo-tr nlo-th"><span>Person</span><span>Farm</span><span>Emails</span><span>Status</span><span></span></div>' +
                d.rows.map((x) => {
                    const farm = [x.farm, x.crop, x.location].filter(Boolean);
                    const next = x.status === 'active' && x.nextAt ? 'next ' + until(x.nextAt) : x.lastSentAt ? 'last ' + ago(x.lastSentAt) : '';
                    const did = [x.openedAt ? 'opened' : '', x.clickedAt ? 'clicked' : ''].filter(Boolean).join(', ');
                    const why = x.reason || x.checkNote;
                    return '<div class="nlo-tr" data-pid="' + x.id + '"><span class="nlf-who"><i class="nlf-av">' + h(initials(x.name || x.email)) + '</i><span><b>' + h(x.name || x.email) + '</b><small>' + h(x.email) + '</small></span></span>' +
                        '<span><b>' + h(farm[0] || '–') + '</b><small>' + h(farm.slice(1).join(' · ')) + '</small></span>' +
                        '<span><b>' + nf(x.sent) + (did ? ' · ' + h(did) : '') + '</b><small>' + h(next) + '</small></span>' +
                        '<span><span class="nlf-st ' + (O_TONE[x.status] || '') + '">' + h(x.statusWords) + '</span>' + (why ? '<small title="' + h(why) + '">' + h(why) + '</small>' : '') + '</span>' +
                        '<span class="nlo-acts">' + (O_OPEN.includes(x.status) ? '<button type="button" class="nlk-btn is-sm is-ghost" data-prep title="They wrote back: no more emails from here">' + ic('reply') + '<span>Replied</span></button><button type="button" class="nlk-btn is-sm is-ghost" data-pstop title="No more emails for this person">' + ic('stop') + '<span>Stop</span></button>' : '') + '</span></div>';
                }).join('') + '</div>' +
                (d.pages > 1 ? '<div class="nlf-pager"><button type="button" class="nlk-btn is-sm" data-pp' + (d.page <= 1 ? ' disabled' : '') + '>Back</button><small>Page ' + d.page + ' of ' + d.pages + ' · ' + nf(d.total) + ' people</small><button type="button" class="nlk-btn is-sm" data-pn' + (d.page >= d.pages ? ' disabled' : '') + '>Next</button></div>' : '<small class="nlf-muted">' + nf(d.total) + (d.total === 1 ? ' person' : ' people') + '</small>');
            $$('[data-pid]', box).forEach((row) => {
                const id = +row.dataset.pid, x = d.rows.find((y) => y.id === id);
                const rep = $('[data-prep]', row), stop = $('[data-pstop]', row);
                if (rep) rep.addEventListener('click', (e) => busy(e.currentTarget, async () => { const r = await call('onboard/person/' + id + '/replied', { body: {} }); toast(r.message); onbFresh(r); }));
                if (stop) stop.addEventListener('click', async (e) => {
                    if (!(await confirmBox('Stop the emails for ' + (x.name || x.email) + '?', 'They get nothing more from this list. They stay on it, marked Stopped.', 'Stop', true))) return;
                    busy(e.currentTarget, async () => { const r = await call('onboard/person/' + id + '/stop', { body: {} }); toast(r.message); onbFresh(r); });
                });
            });
            const pp = $('[data-pp]', box), pn = $('[data-pn]', box);
            if (pp) pp.addEventListener('click', () => { O.people.page--; loadOnbPeople(); });
            if (pn) pn.addEventListener('click', () => { O.people.page++; loadOnbPeople(); });
        } catch (e) { box.innerHTML = '<div class="nlk-errline">' + h(e.message) + '</div>'; }
    }

    async function onbPower(btn) {
        const d = O.data, s = d.settings;
        if (d.state !== 'on') {
            if (d.problems.length) { toast('Not yet: ' + d.problems[0], true); return; }
            if (!(await confirmBox('Start sending to the old list?', 'The first emails go from ' + (s.fromEmail || 'the sender') + ', ' + s.startPerDay + ' on the first sending day, spread from ' + hoursWords(s) + '. A few more go each day after. It pauses by itself if too many bounce, unsubscribe or mark it as spam.', 'Start'))) return;
            await busy(btn, async () => { const r = await call('onboard/start', { body: {} }); toast(r.message); onbFresh(r); });
        } else {
            if (!(await confirmBox('Pause the sending?', 'Nobody gets an email while it is paused. Everyone keeps their place and goes on when you start it again.', 'Pause', true))) return;
            await busy(btn, async () => { const r = await call('onboard/pause', { body: {} }); toast(r.message); onbFresh(r); });
        }
    }

    /** The settings: who it is from, the pace, the limits, the footer. */
    function openOnbSettings() {
        const d = O.data, st = clone(d.settings);
        const num = (k, label, min, max, step, unit) => '<label class="nlk-field"><span>' + h(label) + '</span><span class="nlo-num"><input type="number" class="nlk-in" data-n="' + k + '" min="' + min + '" max="' + max + '" step="' + (step || 1) + '" value="' + h(st[k]) + '"><em>' + h(unit || '') + '</em></span></label>';
        const L = sheet('Old list settings',
            '<div class="nlk-box"><h4>Who it is from</h4><div class="nlk-row2"><label class="nlk-field"><span>Name</span><input class="nlk-in" data-s="fromName" value="' + h(st.fromName) + '" maxlength="80"></label>' +
            '<label class="nlk-field"><span>Email</span><input type="email" class="nlk-in" data-s="fromEmail" value="' + h(st.fromEmail) + '" placeholder="hello@mail.anee.io"></label></div>' +
            '<label class="nlk-field"><span>Replies go to <em>(empty: the email above)</em></span><input type="email" class="nlk-in" data-s="replyTo" value="' + h(st.replyTo) + '" placeholder="A mailbox you read"></label>' +
            '<small>Use an address on a domain set up in Resend (anee.io\'s mail service), best its own, like hello@mail.anee.io, so a bad day here does not touch the newsletter. Not a Gmail or Yahoo address: those are refused.</small></div>' +
            '<div class="nlk-box"><h4>The pace</h4><div class="nlo-grid3">' + num('startPerDay', 'First day', 1, 500, 1, 'emails') + num('growPct', 'More each sending day', 0, 100, 1, '%') + num('dailyCap', 'Never more than', 1, 2000, 1, 'a day') + '</div>' +
            '<small class="nlo-preview" data-ramp></small>' +
            '<div class="nlk-row2"><label class="nlk-field"><span>From (Philippine time)</span><input type="time" class="nlk-in" data-s="hoursFrom" value="' + h(st.hoursFrom) + '"></label><label class="nlk-field"><span>Until</span><input type="time" class="nlk-in" data-s="hoursTo" value="' + h(st.hoursTo) + '"></label></div>' +
            '<div class="nlk-line"><div class="nlk-grow"><b>Weekdays only</b><br><small>Monday to Friday, when people read work mail</small></div><button type="button" class="nlk-switch' + (st.weekdaysOnly ? ' is-on' : '') + '" data-sw="weekdaysOnly"></button></div>' +
            '<small>New addresses are trusted slowly. Start with 10 to 20 a day and grow 10 to 20% a day. Each email goes at a random minute inside these hours, one at a time.</small></div>' +
            '<div class="nlk-box"><h4>The safety limits</h4><div class="nlo-grid3">' + num('bounceMax', 'Bounced', 0.5, 20, 0.1, '%') + num('complaintMax', 'Marked as spam', 0.01, 5, 0.01, '%') + num('unsubMax', 'Unsubscribed', 0.5, 50, 0.5, '%') + '</div>' +
            '<small>Out of the emails sent. Past one of these it pauses by itself and says why. Gmail and Yahoo start sending mail to spam when spam marks pass 0.3%, so keep that one low.</small></div>' +
            '<div class="nlk-box"><h4>Check addresses first</h4>' + (d.verifyAvailable
                ? '<div class="nlk-line"><div class="nlk-grow"><b>Check each address before its first email</b><br><small>With the email checker anee.io already uses. It costs a check per person, and an old list has many dead boxes, so it is worth it.</small></div><button type="button" class="nlk-switch' + (st.verify ? ' is-on' : '') + '" data-sw="verify"></button></div>'
                : '<small>The email checker is not set up on anee.io, so each address is checked only for spelling, role boxes (info@, admin@), throwaway domains, and whether its domain takes mail.</small>') + '</div>' +
            '<div class="nlk-box"><h4>The footer</h4>' +
            '<label class="nlk-field"><span>Why they got it</span><textarea class="nlk-in" rows="3" data-s="footer" maxlength="400">' + h(st.footer) + '</textarea></label>' +
            '<label class="nlk-field"><span>Postal address <em>(the law asks for it)</em></span><textarea class="nlk-in" rows="2" data-s="address" maxlength="300" placeholder="Street or P.O. box, town, province, Philippines">' + h(st.address) + '</textarea></label>' +
            '<label class="nlk-field"><span>The line about joining <em>(above the footer)</em></span><textarea class="nlk-in" rows="3" data-s="consent" maxlength="400">' + h(st.consent) + '</textarea></label>' +
            '<small>Every email also gets an Unsubscribe link and a link to see it on the web. Say it the way you would to a farmer who forgot they signed up.</small></div>',
            '<button type="button" class="nlk-btn" data-x2>Close</button><button type="button" class="nlk-btn is-gold" data-save>Save settings</button>');
        $('[data-x2]', L).addEventListener('click', () => L._close());
        $$('[data-sw]', L).forEach((b) => b.addEventListener('click', () => { const on = !b.classList.contains('is-on'); b.classList.toggle('is-on', on); st[b.dataset.sw] = on; }));
        const ramp = () => {
            const a = Math.max(1, parseInt($('[data-n="startPerDay"]', L).value, 10) || 1), g = Math.max(0, parseInt($('[data-n="growPct"]', L).value, 10) || 0) / 100, cap = Math.max(1, parseInt($('[data-n="dailyCap"]', L).value, 10) || 1);
            const q = (day) => Math.max(1, Math.min(cap, Math.round(a * Math.pow(1 + g, day - 1))));
            let top = 0;
            for (let i = 1; i <= 400; i++) { if (q(i) >= cap) { top = i; break; } }
            $('[data-ramp]', L).textContent = 'Day 1: ' + q(1) + ', day 2: ' + q(2) + ', day 3: ' + q(3) + ', day 5: ' + q(5) + ', day 10: ' + q(10) + '. ' + (top ? 'Reaches ' + cap + ' a day on sending day ' + top + '.' : 'Stays under ' + cap + ' a day.');
        };
        $$('[data-n]', L).forEach((i) => i.addEventListener('input', ramp));
        ramp();
        const save = () => busy($('[data-save]', L), async () => {
            const out = {};
            $$('[data-s]', L).forEach((i) => { out[i.dataset.s] = i.value.trim(); });
            $$('[data-n]', L).forEach((i) => { out[i.dataset.n] = parseFloat(i.value); });
            out.weekdaysOnly = !!st.weekdaysOnly;
            if (d.verifyAvailable) out.verify = !!st.verify;
            const r = await call('onboard/settings', { body: { settings: out } });
            toast(r.message);
            L._close();
            onbFresh(r);
        });
        L._save = save;
        $('[data-save]', L).addEventListener('click', save);
    }

    /** Bring the old list in: pasted, or a CSV / text file read here and sent as text. */
    function openOnbImport() {
        let fileText = '', fileName = '';
        const L = sheet('Import people',
            '<div class="nlk-box"><h4>Paste the list, or pick a file</h4>' +
            '<textarea class="nlk-in nlo-paste" rows="9" data-itext placeholder="Name, Email, Farm, Crop, Location&#10;Juan Dela Cruz, juan@gmail.com, Bukid ni Juan, palay, Nueva Ecija&#10;maria.santos@yahoo.com"></textarea>' +
            '<div class="nlk-line" style="flex-wrap:wrap;gap:8px"><label class="nlk-btn is-sm" style="cursor:pointer">' + ic('upload') + '<span>Pick a CSV or text file</span><input type="file" accept=".csv,.txt,.tsv,text/csv,text/plain" data-ifile hidden></label><small data-iname></small></div>' +
            '<small>One person a line. A spreadsheet saved as CSV works best, with a top row naming the columns: Name, Email, and if you have them Farm, Crop and Location (Pangalan, Tanim and Probinsya work too). Up to 20,000 people at a time.</small></div>' +
            '<div class="nlk-box"><h4>What is checked</h4><small>Each address is checked before it is added: written right, a person\'s own box (not info@ or noreply@), not a throwaway or misspelled domain, a domain that takes mail, and not already a member, a subscriber, or someone who unsubscribed. Repeats are added once. Nobody gets an email until you start the sending.</small></div>' +
            '<div data-ires></div>',
            '<button type="button" class="nlk-btn" data-x2>Close</button><button type="button" class="nlk-btn is-gold" data-igo>' + ic('upload') + '<span>Check and add</span></button>');
        $('[data-x2]', L).addEventListener('click', () => L._close());
        $('[data-ifile]', L).addEventListener('change', (e) => {
            const f = e.target.files && e.target.files[0];
            if (!f) return;
            if (f.size > 3 * 1024 * 1024) { toast('That file is over 3 MB. Split it into smaller files, or keep only the name and email columns.', true); e.target.value = ''; return; }
            const rd = new FileReader();
            rd.onload = () => { fileText = String(rd.result || ''); fileName = f.name; $('[data-iname]', L).textContent = f.name + ' · ' + nf(fileText.split(/\r?\n/).filter((x) => x.trim()).length) + ' lines'; $('[data-itext]', L).value = ''; $('[data-itext]', L).placeholder = 'Using ' + f.name + '. Paste here instead to use pasted text.'; };
            rd.onerror = () => toast('That file could not be read.', true);
            rd.readAsText(f);
        });
        $('[data-itext]', L).addEventListener('input', () => { if ($('[data-itext]', L).value.trim() && fileText) { fileText = ''; fileName = ''; $('[data-iname]', L).textContent = ''; } });
        $('[data-igo]', L).addEventListener('click', (e) => busy(e.currentTarget, async () => {
            const text = $('[data-itext]', L).value.trim() || fileText;
            if (!text.trim()) { toast('Paste the list or pick a file first.', true); return; }
            $('[data-ires]', L).innerHTML = '<div class="nlk-skel"></div><small class="nlk-hint">Checking each address' + (fileName ? ' in ' + h(fileName) : '') + '. A big list takes up to a minute.</small>';
            let r;
            try { r = await call('onboard/import', { body: { text } }); } catch (err) { $('[data-ires]', L).innerHTML = '<div class="nlk-errline">' + h(err.message) + '</div>'; return; }
            toast(r.message);
            onbFresh(r);
            const x = r.data.import, words = x.reasonWords || {};
            const reasons = Object.keys(x.reasons || {}).filter((k) => x.reasons[k]).map((k) => '<div class="nlo-reason"><b>' + nf(x.reasons[k]) + '</b><div><span>' + h(words[k] || k) + '</span>' + ((x.examples || {})[k] || []).map((m) => '<small>' + h(m) + '</small>').join('') + '</div></div>').join('');
            $('[data-ires]', L).innerHTML = '<div class="nlk-box nlo-result"><h4>Done</h4><div class="nlo-res">' +
                '<div class="is-ok"><b>' + nf(x.added) + '</b><small>ready for the emails</small></div><div><b>' + nf(x.skipped) + '</b><small>skipped</small></div><div><b>' + nf(x.duplicates) + '</b><small>repeated in the list</small></div><div><b>' + nf(x.already) + '</b><small>imported before</small></div></div>' +
                (reasons ? '<div class="nlo-reasons">' + reasons + '</div>' : '') +
                (x.unchecked ? '<small>' + nf(x.unchecked) + ' domains could not be checked in time; their people were added and a bounce will tell.</small>' : '') +
                '<small>Skipped people stay on the list (filter: Skipped) with the reason, and never get an email.</small></div>';
            $('[data-itext]', L).value = '';
            fileText = '';
        }));
    }

    /** Replies land in the sender's inbox, not here: paste who wrote back and they get nothing more. */
    function openOnbReplied() {
        const L = sheet('Who replied',
            '<div class="nlk-box"><h4>Paste their addresses</h4><textarea class="nlk-in" rows="8" data-rtext placeholder="juan@gmail.com&#10;maria.santos@yahoo.com"></textarea>' +
            '<small>Replies go to ' + h(O.data.provider.replyTo || 'the sender\'s inbox') + '. Copy the addresses of the people who wrote back (or whole emails: the addresses are picked out) and they get no more emails from this list. Answer them yourself; a reply is the best sign there is.</small></div>',
            '<button type="button" class="nlk-btn" data-x2>Close</button><button type="button" class="nlk-btn is-gold" data-rgo>' + ic('reply') + '<span>Mark as replied</span></button>');
        $('[data-x2]', L).addEventListener('click', () => L._close());
        $('[data-rgo]', L).addEventListener('click', (e) => busy(e.currentTarget, async () => {
            const text = $('[data-rtext]', L).value.trim();
            if (!text) { toast('Paste at least one address.', true); return; }
            const r = await call('onboard/replied', { body: { text } });
            toast(r.message);
            L._close();
            onbFresh(r);
        }));
    }

    /* ============================================================== sheets */

    function sheet(title, body, foot) {
        const L = layer('', '<div class="nlk-sheet" role="dialog" aria-modal="true"><div class="nlk-sheet-head"><h3>' + h(title) + '</h3><button type="button" class="nlk-btn is-icon is-ghost" data-x title="Close">' + ic('close') + '</button></div><div class="nlk-sheet-body">' + body + '</div>' + (foot ? '<div class="nlk-sheet-foot">' + foot + '</div>' : '') + '</div>');
        $('[data-x]', L).addEventListener('click', () => L._close());
        L.addEventListener('click', (e) => { if (e.target === L) L._close(); });
        return L;
    }

    function openSettings() {
        const st = clone(S.boot.settings);
        const b = S.boot;
        const tickWords = b.tick ? (b.tickAlive ? 'Running (last pass ' + h(b.tick.slice(11, 16)) + ')' : 'Not seen since ' + h(b.tick)) : 'Never seen yet';
        const L = sheet('Settings',
            '<div class="nlk-box"><div class="nlk-line"><div class="nlk-grow"><b style="font-size:15px">Sending</b><br><small class="nlk-hint" style="margin:0">' + (st.enabled ? 'On: the scheduler makes real Acumbamail campaigns at the daily send.' : 'Off: every day is planned and shown, nothing goes to anyone.') + '</small></div><button type="button" class="nlk-switch is-big' + (st.enabled ? ' is-on' : '') + '" data-en></button></div></div>' +
            '<div class="nlk-box"><h4>The daily send</h4><div class="nlk-row2"><label class="nlk-field"><span>Time (Philippine time)</span><input type="time" class="nlk-in" data-s="sendTime" value="' + h(st.sendTime) + '"></label>' +
            '<label class="nlk-field"><span>Email the farm news</span><span class="nlk-line" style="min-height:40px"><button type="button" class="nlk-switch' + (st.newsEmails ? ' is-on' : '') + '" data-news></button><small>Off: it rides in each funnel email</small></span></label></div>' +
            '<div class="nlk-field" style="margin-top:10px"><span>Send days</span><div class="nlk-line" style="flex-wrap:wrap;gap:6px" data-days>' + ['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'].map((d, i) => '<button type="button" class="nlk-btn' + ((st.sendDays || []).includes(i + 1) ? ' is-gold' : '') + '" style="min-width:52px;padding:6px 10px" data-day="' + (i + 1) + '" aria-pressed="' + ((st.sendDays || []).includes(i + 1) ? 'true' : 'false') + '">' + d + '</button>').join('') + '</div></div>' +
            '<small>Only on these days. The farm news of the days between is gathered into the next send, and an email bound to a day (a holiday greeting) still goes on its day. The send waits for the morning\'s farm news (written at 5:00 AM).</small></div>' +
            '<div class="nlk-box"><h4>Who it is from</h4><div class="nlk-row2"><label class="nlk-field"><span>Name</span><input class="nlk-in" data-s="fromName" value="' + h(st.fromName) + '"></label>' +
            '<label class="nlk-field"><span>Email</span><input type="email" class="nlk-in" data-s="fromEmail" value="' + h(st.fromEmail) + '"></label></div><small>The address must be one your Acumbamail account accepts as a sender.</small></div>' +
            '<div class="nlk-box"><h4>Tests</h4><label class="nlk-field"><span>Send tests to</span><input type="email" class="nlk-in" data-s="testTo" value="' + h(st.testTo) + '" placeholder="' + h(C.userEmail || 'you@example.com') + '"></label></div>' +
            '<details class="nlk-box"><summary style="font-weight:800;cursor:pointer">Acumbamail list numbers</summary><div style="display:grid;gap:8px;margin-top:10px">' +
            b.segments.map((s) => '<label class="nlk-line"><span class="nlk-grow" style="font-size:13px;font-weight:700">' + dot(s.key) + ' ' + h(s.name) + '</span><input class="nlk-in" style="width:130px" data-l="' + s.key + '" value="' + h(s.listId || '') + '"></label>').join('') + '</div></details>' +
            '<div class="nlk-box"><h4>Health</h4><div style="display:grid;gap:4px;font-size:13px"><div>Scheduler: <b>' + tickWords + '</b></div><div>Acumbamail key: <b>' + (b.acumbamail ? 'present' : 'missing') + '</b></div><div>Lists last checked: <b>' + h(b.syncedAt || 'not yet') + '</b></div></div></div>',
            '<button type="button" class="nlk-btn" data-x2>Close</button><button type="button" class="nlk-btn is-gold" data-save>Save settings</button>');
        $('[data-x2]', L).addEventListener('click', () => L._close());
        const en = $('[data-en]', L);
        en.addEventListener('click', async () => {
            const on = !en.classList.contains('is-on');
            if (on) {
                const people = b.segments.find((s) => s.key === 'all');
                if (!(await confirmBox('Turn sending on?', 'From the next daily send at ' + st.sendTime + ', real campaigns go to the lists (' + (people ? people.count : 0) + ' people on "Everyone" right now). Save the settings to make it happen.', 'Turn it on'))) return;
            }
            en.classList.toggle('is-on', on);
            st.enabled = on;
        });
        $('[data-news]', L).addEventListener('click', (e) => { e.currentTarget.classList.toggle('is-on'); st.newsEmails = e.currentTarget.classList.contains('is-on'); });
        $$('[data-day]', L).forEach((b) => b.addEventListener('click', () => {
            const d = Number(b.dataset.day), on = !b.classList.contains('is-gold');
            const days = new Set(st.sendDays || []);
            if (!on && days.size <= 1) { toast('Keep at least one send day.', true); return; }
            if (on) days.add(d); else days.delete(d);
            st.sendDays = [...days].sort((a, c) => a - c);
            b.classList.toggle('is-gold', on);
            b.setAttribute('aria-pressed', on ? 'true' : 'false');
        }));
        const save = async () => {
            $$('[data-s]', L).forEach((i) => { st[i.dataset.s] = i.value.trim(); });
            st.lists = {};
            $$('[data-l]', L).forEach((i) => { st.lists[i.dataset.l] = i.value.trim(); });
            await busy($('[data-save]', L), async () => {
                const r = await call('settings', { body: { settings: st } });
                toast(r.message);
                L._close();
                refresh(false);
            });
        };
        L._save = save;
        $('[data-save]', L).addEventListener('click', save);
    }

    function openPeople() {
        const L = sheet('People on the lists', '<div class="nlk-segs" data-counts></div><div class="nlk-line"><label class="nlk-search nlk-grow">' + ic('search') + '<input type="search" placeholder="Find a person" data-pq></label><button type="button" class="nlk-btn" data-sync>Check the lists now</button></div><small class="nlk-hint" style="margin:0" data-pnote></small><div style="display:grid;gap:6px" data-people><div class="nlk-skel"></div></div>');
        let seg = '';
        const load = async () => {
            try {
                const r = await call('audience?q=' + encodeURIComponent($('[data-pq]', L).value.trim()) + '&seg=' + seg);
                const d = r.data;
                $('[data-counts]', L).innerHTML = S.boot.segments.map((s) => '<button type="button" class="nlk-segc' + (seg === s.key ? ' is-on' : '') + '" data-sg="' + s.key + '" style="text-align:left;' + (seg === s.key ? 'border-color:#87B84C;box-shadow:0 0 0 3px rgba(135,184,76,.18)' : '') + '"><span>' + dot(s.key) + h(s.name) + '</span><b>' + (d.counts[s.key] || 0) + '</b><small>' + h(s.line) + '</small></button>').join('');
                $$('[data-sg]', L).forEach((b) => b.addEventListener('click', () => { seg = seg === b.dataset.sg ? '' : b.dataset.sg; load(); }));
                $('[data-pnote]', L).textContent = d.total + ' addresses known, ' + d.unsubscribed + ' unsubscribed' + (d.withErrors ? ', ' + d.withErrors + ' with a problem' : '') + '. Lists last checked ' + (d.syncedAt || 'never') + '. The lists follow plans and payments by themselves; unsubscribes are read back from Acumbamail.';
                $('[data-people]', L).innerHTML = d.rows.length ? d.rows.map((p) => '<div class="nlk-person nlk-rise"><div><b>' + h(p.name || p.email) + '</b><small>' + h(p.email) + (p.member ? '' : ' · not a member') + '</small><small>' + (p.unsubscribed ? '<span class="nlk-bad">Unsubscribed</span>' : h(p.cells || 'On no list yet')) + '</small>' + (p.error && !p.unsubscribed ? '<small class="nlk-bad">' + h(p.error) + '</small>' : '') + '</div></div>').join('') : '<div class="nlk-empty"><b>Nobody here yet</b>People appear once the lists are checked.</div>';
            } catch (e) { toast(e.message, true); }
        };
        $('[data-pq]', L).addEventListener('input', debounce(load, 300));
        $('[data-sync]', L).addEventListener('click', (e) => busy(e.currentTarget, async () => { const r = await call('audience/sync', { body: {} }); toast(r.message); load(); refresh(false); }));
        load();
    }

    function openHistory() {
        const L = sheet('What went out', '<div class="nlk-history" data-runs><div class="nlk-skel"></div><div class="nlk-skel"></div></div><button type="button" class="nlk-btn nlk-hide" data-moreruns>Show older</button>');
        let cursor = 0;
        const box = $('[data-runs]', L);
        const KIND = { daily: 'Daily send', timed: 'At its own time' };
        const ST = { done: ['st-sent', 'Done'], dry: ['st-draft', 'Planned only'], failed: ['st-expired', 'Failed'], running: ['st-partial', 'Running'] };
        const load = async (more) => {
            try {
                const r = await call('runs' + (cursor ? '?cursor=' + cursor : ''));
                if (!more) box.innerHTML = '';
                r.data.rows.forEach((x) => {
                    const st = ST[x.status] || ['', x.status];
                    const list = x.campaigns.length ? x.campaigns.map((c) => '<div><span class="nlk-pill ' + (c.status === 'created' ? 'st-queued' : 'st-expired') + '">' + (c.status === 'created' ? 'Made' : 'Failed') + '</span><b>' + h(c.title) + '</b> to ' + h(c.cells) + (c.campaignId ? ' · #' + c.campaignId : '') + (c.error ? '<span style="color:var(--red)"> · ' + h(c.error) + '</span>' : '') + '</div>').join('')
                        : (x.picks.length ? x.picks.map((p) => '<div><span class="nlk-pill pr-' + (p.priority || 'regular') + '">' + h((PRI[p.priority] || PRI.regular).short) + '</span><b>' + h(p.title) + '</b> to ' + h(p.cells) + (p.people != null ? ' (' + p.people + ')' : '') + '</div>').join('') : '<div style="color:var(--faint)">Nothing was in line.</div>');
                    box.appendChild(el('<div class="nlk-box nlk-rise"><div class="nlk-line"><b class="nlk-grow">' + h(dayWords(x.date, true)) + ' · ' + h(KIND[x.kind] || x.kind) + '</b><span class="nlk-pill ' + st[0] + '">' + h(st[1]) + '</span></div><div class="nlk-camps">' + list + '</div>' + (x.error ? '<small class="nlk-hint" style="margin:0">' + h(x.error) + '</small>' : '') + '</div>'));
                });
                if (!box.children.length) box.innerHTML = '<div class="nlk-empty"><b>Nothing yet</b>Each day\'s send is written here, planned or made.</div>';
                cursor = r.data.nextCursor || 0;
                $('[data-moreruns]', L).classList.toggle('nlk-hide', !cursor);
            } catch (e) { toast(e.message, true); }
        };
        $('[data-moreruns]', L).addEventListener('click', () => load(true));
        load(false);
    }
})();
