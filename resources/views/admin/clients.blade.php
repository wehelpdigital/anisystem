@extends('layouts.admin')

@section('title', 'Clients')
@section('subtitle', 'Every account, and the tools to help each one')

@push('head')
<style>
    /* The card that ends an account wears the warning, so it is never mistaken
       for the ones above it at a glance down the sheet. */
    .ad-danger { border: 1.5px solid #fecaca; background: #fef2f2; }
    html.dark .ad-danger { border-color: rgb(153 27 27 / .55); background: rgb(69 10 10 / .35); }
    /* The picture itself. Line-height zero so a rotated glyph cannot push the
       row about, and no user-select: there is nothing in there to copy anyway,
       but a drag that highlights half a captcha looks like a bug. */
    .ad-cap { display: inline-flex; align-items: center; justify-content: center;
        flex: 0 0 auto; line-height: 0; border-radius: .6rem; overflow: hidden;
        user-select: none; -webkit-user-select: none; }
    .ad-cap svg { display: block; }
    /* Typed back in the shape it was read: spaced capitals in the same serif,
       so a lowercase keyboard and a serif picture do not read as a mismatch. */
    .ad-cap-in { text-transform: uppercase; letter-spacing: .35em; font-weight: 700;
        font-family: Georgia, serif; text-align: center; }
</style>
@endpush

{{-- The search rides in the sticky header, so it stays at the top of the
     screen however far down the list goes. --}}
@section('bar')
    <label class="ad-search">
        <svg fill="none" stroke="currentColor" stroke-width="2.2" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M21 21l-4.35-4.35M10.5 18a7.5 7.5 0 100-15 7.5 7.5 0 000 15z"/></svg>
        <input type="search" id="clSearch" class="form-input" placeholder="Search by name or email…" autocomplete="off" aria-label="Search clients">
    </label>
@endsection

@section('content')
    <div class="card !p-0 overflow-hidden">
        <div id="clList"></div>
        <div id="clEmpty" class="hidden text-center py-10">
            <p class="font-bold text-gray-900">Nobody matches</p>
            <p class="text-sm text-gray-400">Try fewer letters.</p>
        </div>
    </div>
    <div class="ad-more" id="clMore" hidden><span class="ad-spin"></span> Loading more…</div>
@endsection

@push('sheets')
{{-- ONE CLIENT, EVERYTHING AN ADMIN DOES FOR THEM. One sheet, sections in the
     order support calls actually go: who they are, then the thing they rang
     about. --}}
<div class="sheet hidden" id="clSheet" style="--sheet-width:34rem">
    <div class="sheet-handle"></div>
    <div class="sheet-header">
        <h3 class="sheet-title" id="clTitle">Client</h3>
        <button type="button" data-sheet-close class="btn-ghost p-2 rounded-full" aria-label="Close">✕</button>
    </div>
    <div class="sheet-body space-y-4" id="clBody">
        <div class="ad-skel h-24 w-full"></div>
        <div class="ad-skel h-40 w-full"></div>
    </div>
</div>
@endpush

@push('scripts')
<script>
(() => {
    const $id = (x) => document.getElementById(x);
    const esc = window.adminEsc;
    const U = {
        list: '{{ route('admin.data.clients') }}',
        one: (id) => '{{ url('/admin/data/client') }}/' + id,
        info: (id) => '{{ url('/admin/client') }}/' + id + '/info',
        pwLink: (id) => '{{ url('/admin/client') }}/' + id + '/password-link',
        pwSet: (id) => '{{ url('/admin/client') }}/' + id + '/password',
        suspend: (id) => '{{ url('/admin/client') }}/' + id + '/community-suspend',
        credits: (id) => '{{ url('/admin/client') }}/' + id + '/credits',
        loginAs: (id) => '{{ url('/admin/client') }}/' + id + '/impersonate',
        admin: (id) => '{{ url('/admin/client') }}/' + id + '/admin',
        tier: (id) => '{{ url('/admin/client') }}/' + id + '/tier',
        delCaptcha: (id) => '{{ url('/admin/client') }}/' + id + '/delete-captcha',
        destroy: (id) => '{{ url('/admin/client') }}/' + id,
        views: (id) => '{{ url('/admin/data/client') }}/' + id + '/views',
        doing: (id) => '{{ url('/admin/data/client') }}/' + id + '/activity',
    };

    /* ---------------- the list ---------------- */
    const row = (c) => `
        <button type="button" class="ad-row" data-client="${c.id}">
            <span class="ad-face">${esc((c.name || '?').slice(0, 1).toUpperCase())}</span>
            <span class="ad-mid">
                <span class="ad-namerow">
                    <span class="ad-name">${esc(c.name)}</span>
                    ${c.isAdmin ? '<span class="ad-badge is-admin">admin</span>' : ''}
                    ${c.role ? `<span class="ad-badge is-role">${esc(c.role)}</span>` : ''}
                    ${c.suspendedSays ? `<span class="ad-badge is-susp">suspended</span>` : ''}
                    ${c.unfinished ? '<span class="ad-badge is-open" title="Signed up, email not confirmed yet">not complete</span>' : ''}
                </span>
                <span class="ad-meta is-split"><span class="ad-give">${esc(c.email)}</span><span class="ad-keep">· joined ${esc(c.registered || '')}</span></span>
            </span>
            <span class="ad-end">${c.online ? '<span class="ad-dot" title="Online now"></span>' : ''}</span>
        </button>`;

    const feed = adminFeed({
        url: U.list,
        listId: 'clList',
        moreId: 'clMore',
        params: () => ({ search: $id('clSearch').value.trim() }),
        render: (rows) => { $id('clList').insertAdjacentHTML('beforeend', rows.map(row).join('')); $id('clEmpty').classList.add('hidden'); },
        empty: () => $id('clEmpty').classList.remove('hidden'),
    });

    let t = null;
    $id('clSearch').addEventListener('input', () => { clearTimeout(t); t = setTimeout(() => feed.reset(), 350); });

    /* ---------------- the sheet ---------------- */
    let CUR = null;

    async function openClient(id) {
        openSheet('clSheet');
        $id('clTitle').textContent = 'Client';
        $id('clBody').innerHTML = '<div class="ad-skel h-24 w-full"></div><div class="ad-skel h-40 w-full mt-3"></div>';
        try {
            const res = await api(U.one(id), { method: 'GET' });
            CUR = res.data;
            paint();
        } catch (err) { toast(err.message, 'error'); closeSheet('clSheet'); }
    }
    document.addEventListener('click', (e) => {
        const b = e.target.closest('[data-client]');
        if (b) openClient(b.getAttribute('data-client'));
    });
    // /admin/clients?client=12 opens that client straight away (the Interests report links here).
    const wanted = new URLSearchParams(location.search).get('client');
    if (wanted && /^\d+$/.test(wanted)) {
        if (window.api && window.openSheet) openClient(wanted);
        else window.addEventListener('load', () => openClient(wanted), { once: true });
    }

    /* The pages they opened before signing up (App\Support\VisitorJourney, 2026-11-16): where they
       came from, the first page, and every page after it in order, a new visit after half an hour away. */
    const JOURNEY_SHOWN = 12;
    function journeyCard(j) {
        if (!j) {
            return `<div class="card p-3.5 space-y-1.5">
                <p class="font-bold text-sm text-gray-900">How they found anee.io</p>
                <p class="text-xs text-gray-400">No record of the pages they read before signing up. It is kept for signups from Nov 16, 2026 on, on browsers that keep cookies.</p>
            </div>`;
        }
        const u = j.utm || {};
        const ad = [u.source, u.medium, u.campaign].filter(Boolean).join(' · ');
        const chip = (t, cls = 'badge-gray') => `<span class="badge ${cls}">${esc(t)}</span>`;
        const choice = { read: 'went back to the guide', dashboard: 'went to the dashboard', home: 'went to the home page' }[j.choice];
        const steps = j.steps || [];
        let lastVisit = 1;
        const line = (s, i) => {
            // Past the first dozen, folded behind the button.
            const fold = `data-jstep ${i >= JOURNEY_SHOWN ? 'hidden' : ''}`;
            let head = '';
            if (s.visit !== lastVisit) { lastVisit = s.visit; head = `<li ${fold} class="pt-2 text-[11px] font-extrabold uppercase tracking-wider text-gray-400">Visit ${s.visit}</li>`; }
            if (s.event === 'signup') {
                return head + `<li ${fold} class="flex gap-2 items-baseline rounded-lg bg-green-50 dark:bg-green-900/20 px-2 py-1.5">
                    <span class="shrink-0 w-24 text-[11px] text-gray-500">${esc(s.at)}</span>
                    <span class="text-xs font-bold text-green-800 dark:text-green-300">✓ ${esc(s.title || 'Signed up')}</span></li>`;
            }
            return head + `<li ${fold} class="flex gap-2 items-baseline ${s.after ? 'opacity-60' : ''}">
                <span class="shrink-0 w-24 text-[11px] text-gray-400">${esc(s.at)}</span>
                <span class="min-w-0">
                    <span class="block text-xs font-semibold text-gray-900 break-words">${esc(s.title || s.path || '')}</span>
                    <span class="block text-[11px] text-gray-400 break-all">${esc(s.path || '')}${s.from ? ` · from ${esc(s.from)}` : ''}${s.after ? ' · after signing up' : ''}</span>
                </span></li>`;
        };
        const list = steps.map(line).join('');
        return `<div class="card p-3.5 space-y-2.5">
            <p class="font-bold text-sm text-gray-900">How they found anee.io</p>
            <div class="flex flex-wrap gap-1.5 text-xs">
                ${chip('first visit ' + (j.firstAt || ''))}
                ${chip(j.referrer ? 'came from ' + j.referrer : 'typed it or came from a bookmark')}
                ${ad ? chip('ad: ' + ad, 'badge-blue') : ''}
                ${j.device ? chip(j.device) : ''}
                ${chip(j.views + ' page' + (j.views === 1 ? '' : 's') + ' in ' + j.visits + ' visit' + (j.visits === 1 ? '' : 's'))}
                ${j.took ? chip('signed up ' + j.took + ' after the first page', 'badge-green') : ''}
                ${j.method ? chip('with ' + (j.method === 'google' ? 'Google' : 'email')) : ''}
                ${j.confirmedAt ? chip('email confirmed ' + j.confirmedAt, 'badge-green') : (j.signedUpAt ? chip('email not confirmed yet', 'badge-yellow') : '')}
                ${choice ? chip('then ' + choice) : ''}
            </div>
            <p class="text-xs text-gray-500">First page: <b class="text-gray-900 break-all">${esc(j.landing || '')}</b></p>
            <ol class="space-y-1.5 border-l-2 border-gray-100 dark:border-gray-700 pl-2.5">${list}</ol>
            ${steps.length > JOURNEY_SHOWN ? `<button type="button" class="btn btn-white btn-sm w-full" data-jmore>Show all ${steps.length} steps</button>` : ''}
        </div>`;
    }
    document.addEventListener('click', (e) => {
        const b = e.target.closest('[data-jmore]');
        if (!b) return;
        b.closest('.card').querySelectorAll('[data-jstep][hidden]').forEach((x) => { x.hidden = false; });
        b.remove();
    });

    /* Every page they opened, newest first, and what that says they care about (App\Support\PageViews,
       2026-11-23): the sections they read most, the app tools they use most, the crops they read about. */
    const viewLine = (v) => `
        <li class="flex gap-2 items-baseline ${v.before ? 'opacity-60' : ''}">
            <span class="shrink-0 w-24 text-[11px] text-gray-400">${esc(v.at)}</span>
            <span class="min-w-0">
                <span class="block text-xs font-semibold text-gray-900 break-words">${esc(v.title)}</span>
                <span class="block text-[11px] text-gray-400 break-all">${esc(v.what)}${v.crop ? ' · ' + esc(v.crop) : ''} · ${esc(v.path)}${v.from ? ' · from ' + esc(v.from) : ''}${v.before ? ' · before signing up' : ''}</span>
            </span></li>`;
    function interestsCard(p) {
        if (!p || !p.total) {
            return `<div class="card p-3.5 space-y-1.5">
                <p class="font-bold text-sm text-gray-900">What they open</p>
                <p class="text-xs text-gray-400">No pages on record yet. Pages are counted from Nov 23, 2026 on, inside the app and on the website.</p>
            </div>`;
        }
        const chips = (list, cls) => list.map((x) => `<span class="badge ${cls}">${esc(x.label)} · ${x.n}</span>`).join(' ');
        const group = (title, list, cls) => list && list.length ? `<div><p class="text-[11px] font-extrabold uppercase tracking-wider text-gray-400 mb-1">${title}</p><div class="flex flex-wrap gap-1.5">${chips(list, cls)}</div></div>` : '';
        const rec = p.recent || { rows: [] };
        return `<div class="card p-3.5 space-y-2.5" id="ceViews">
            <p class="font-bold text-sm text-gray-900">What they open</p>
            <div class="flex flex-wrap gap-1.5 text-xs">
                <span class="badge badge-gray">${p.views90} page${p.views90 === 1 ? '' : 's'} in the last 90 days</span>
                <span class="badge badge-gray">on ${p.days90} day${p.days90 === 1 ? '' : 's'}</span>
                ${p.lastAt ? `<span class="badge badge-green">last seen ${esc(p.lastAt)}</span>` : ''}
                <span class="badge badge-gray">${p.total} in all since ${esc(p.firstAt || '')}</span>
            </div>
            ${group('Reads most', p.kinds, 'badge-blue')}
            ${group('Uses most in the app', p.tools, 'badge-green')}
            ${group('Crops they read about', p.crops, 'badge-yellow')}
            <ol class="space-y-1.5 border-l-2 border-gray-100 dark:border-gray-700 pl-2.5" id="ceViewList">${rec.rows.map(viewLine).join('')}</ol>
            ${rec.nextCursor ? `<button type="button" class="btn btn-white btn-sm w-full" id="ceViewMore" data-cursor="${rec.nextCursor}">Show older pages</button>` : ''}
        </div>`;
    }
    document.addEventListener('click', async (e) => {
        const b = e.target.closest('#ceViewMore');
        if (!b || !CUR || b.disabled) return;
        b.disabled = true;
        b.textContent = 'Loading…';
        try {
            const res = await api(U.views(CUR.id) + '?cursor=' + encodeURIComponent(b.dataset.cursor), { method: 'GET' });
            const page = res.data || { rows: [] };
            $id('ceViewList').insertAdjacentHTML('beforeend', page.rows.map(viewLine).join(''));
            if (page.nextCursor) { b.dataset.cursor = page.nextCursor; b.disabled = false; b.textContent = 'Show older pages'; }
            else b.remove();
        } catch (err) { toast(err.message, 'error'); b.disabled = false; b.textContent = 'Show older pages'; }
    });

    /* WHAT THEY DO (App\Support\UserActions, 2026-11-26): their pages and their deeds in one line, newest first,
       split into visits where they were away half an hour or more. A dot says what kind of line it is. */
    const DO_DOT = { view: '#cbd5e1', did: '#4a7c2a', refused: '#ea7a1a', locked: '#e6b800', opened: '#3b82f6', failed: '#dc2626' };
    const DO_SAY = { did: '', refused: 'refused', locked: 'locked door', opened: 'opened', failed: 'broke' };
    let doLast = null;
    const doLine = (r) => {
        let head = '';
        if (!doLast || doLast.day !== r.day) head = `<li class="pt-2 text-[11px] font-extrabold uppercase tracking-wider text-gray-400">${esc(r.day)}</li>`;
        else if (doLast.ts - r.ts > 1800) head = '<li class="pt-1.5"><span class="block border-t border-dashed border-gray-200 dark:border-gray-700"></span></li>';
        doLast = r;
        const tag = DO_SAY[r.t] ? ` <span class="text-[10px] font-extrabold uppercase tracking-wider" style="color:${DO_DOT[r.t]}">${DO_SAY[r.t]}</span>` : '';
        const sub = [r.sub, r.path, r.detail, r.before ? 'before signing up' : '', r.rec ? 'from their records' : ''].filter(Boolean).map(esc).join(' · ');
        return head + `<li class="flex gap-2 items-baseline ${r.before ? 'opacity-60' : ''}">
            <span class="shrink-0 w-14 text-[11px] text-gray-400">${esc(r.time)}</span>
            <span class="shrink-0 w-2 h-2 rounded-full" style="background:${DO_DOT[r.t] || DO_DOT.view};transform:translateY(-.05rem)" aria-hidden="true"></span>
            <span class="min-w-0">
                <span class="block text-xs ${r.t === 'view' ? 'text-gray-600 dark:text-gray-300' : 'font-semibold text-gray-900'} break-words">${esc(r.label || '')}${tag}</span>
                ${sub ? `<span class="block text-[11px] text-gray-400 break-all">${sub}</span>` : ''}
            </span></li>`;
    };
    function doingCard(d) {
        const p = d.profile || {};
        const tl = d.timeline || { rows: [] };
        doLast = null;
        const chip = (t, cls = 'badge-gray') => `<span class="badge ${cls}">${esc(t)}</span>`;
        const group = (title, list, cls) => list && list.length ? `<div><p class="text-[11px] font-extrabold uppercase tracking-wider text-gray-400 mb-1">${title}</p><div class="flex flex-wrap gap-1.5">${list.map((x) => `<span class="badge ${cls}">${esc(x.label)} · ${x.n}</span>`).join(' ')}</div></div>` : '';
        // On their account, all time (UserActions::records, 2026-11-29): the seasons, lots and tasks themselves, so a
        // season made before the counting began is never "0 things done".
        const rec = p.records || {};
        const cnt = (n, one, many) => n + ' ' + (n === 1 ? one : many);
        const recBlock = rec.ready ? `<div>
                <p class="text-[11px] font-extrabold uppercase tracking-wider text-gray-400 mb-1">On their account</p>
                <div class="flex flex-wrap gap-1.5 text-xs">
                    ${chip(cnt(rec.seasons, 'season', 'seasons'), rec.seasons ? 'badge-green' : 'badge-gray')}
                    ${chip(cnt(rec.seasonLots, 'lot in a season', 'lots in seasons'), rec.seasonLots ? 'badge-green' : 'badge-gray')}
                    ${chip(cnt(rec.tasks, 'task', 'tasks') + (rec.tasks ? ', ' + rec.tasksDone + ' done' : ''), rec.tasks ? 'badge-green' : 'badge-gray')}
                    ${rec.farmLots ? chip(cnt(rec.farmLots, 'farm lot', 'farm lots'), 'badge-green') : ''}
                    ${rec.notes ? chip(cnt(rec.notes, 'note', 'notes'), 'badge-green') : ''}
                    ${rec.workers ? chip(cnt(rec.workers, 'worker', 'workers'), 'badge-green') : ''}
                    ${chip(rec.anee ? 'Used Anee ' + cnt(rec.anee, 'time', 'times') : 'Never used Anee', rec.anee ? 'badge-green' : 'badge-gray')}
                    ${chip(rec.paid ? 'Paid' : 'Not paid yet', rec.paid ? 'badge-green' : 'badge-gray')}
                </div>
                ${(rec.list || []).map((x) => `<p class="text-xs text-gray-600 dark:text-gray-300 mt-1.5"><b class="text-gray-900">${esc(x.title)}</b> · made ${esc(x.made)} · ${x.lots ? cnt(x.lots, 'lot', 'lots') : 'no lots yet'} · ${x.tasks ? cnt(x.tasks, 'task', 'tasks') + ', ' + x.done + ' done' : 'no tasks yet'}</p>`).join('')}
            </div>` : '';
        const deeds = p.ready ? p.did + p.opened + p.locked + p.refused + p.failed : 0;
        const body = tl.rows.length
            ? `<ol class="space-y-1.5 border-l-2 border-gray-100 dark:border-gray-700 pl-2.5" id="ceDoList">${tl.rows.map(doLine).join('')}</ol>
               ${tl.next ? `<button type="button" class="btn btn-white btn-sm w-full" id="ceDoMore" data-offset="${tl.next}">Show older</button>` : ''}`
            : '<p class="text-xs text-gray-400">Nothing on record yet. Pages are kept from Nov 23, 2026, and what they do from Nov 26.</p>';
        return `<p class="font-bold text-sm text-gray-900">What they do</p>
            ${recBlock}
            ${p.ready ? `<p class="text-[11px] font-extrabold uppercase tracking-wider text-gray-400 -mb-1">Taps and saves, counted from ${esc(p.countedFrom || 'Nov 26')}</p>
            ${deeds ? '' : `<p class="text-xs text-gray-400">Nothing saved or tapped since ${esc(p.countedFrom || 'Nov 26')}.</p>`}
            ${deeds ? `<div class="flex flex-wrap gap-1.5 text-xs">
                ${chip(p.did + ' thing' + (p.did === 1 ? '' : 's') + ' done', p.did ? 'badge-green' : 'badge-gray')}
                ${p.lastDid ? chip('last ' + p.lastDid) : ''}
                ${p.opened ? chip(p.opened + ' window' + (p.opened === 1 ? '' : 's') + ' opened', 'badge-blue') : ''}
                ${p.locked ? chip(p.locked + ' locked door' + (p.locked === 1 ? '' : 's'), 'badge-yellow') : ''}
                ${p.refused + p.failed ? chip((p.refused + p.failed) + ' stuck', 'badge-red') : ''}
            </div>` : ''}
            ${group('Does most', p.top, 'badge-green')}
            ${group('Wanted, but locked', p.locks, 'badge-yellow')}
            ${group('Got stuck on', p.stuck, 'badge-red')}` : ''}
            ${body}`;
    }
    async function loadDoing(id) {
        const box = $id('ceDo');
        if (!box) return;
        try {
            const res = await api(U.doing(id), { method: 'GET' });
            if (!CUR || String(CUR.id) !== String(id) || !$id('ceDo')) return;
            box.innerHTML = doingCard(res.data || {});
            window.adminRise?.(box);
        } catch (err) {
            box.innerHTML = `<p class="font-bold text-sm text-gray-900">What they do</p><p class="text-xs text-gray-400">${esc(err.message)}</p>`;
        }
    }
    document.addEventListener('click', async (e) => {
        const b = e.target.closest('#ceDoMore');
        if (!b || !CUR || b.disabled) return;
        b.disabled = true;
        b.textContent = 'Loading…';
        try {
            const res = await api(U.doing(CUR.id) + '?offset=' + encodeURIComponent(b.dataset.offset), { method: 'GET' });
            const tl = (res.data || {}).timeline || { rows: [] };
            $id('ceDoList').insertAdjacentHTML('beforeend', tl.rows.map(doLine).join(''));
            if (tl.next) { b.dataset.offset = tl.next; b.disabled = false; b.textContent = 'Show older'; }
            else b.remove();
        } catch (err) { toast(err.message, 'error'); b.disabled = false; b.textContent = 'Show older'; }
    });

    function paint() {
        const c = CUR;
        $id('clTitle').textContent = c.name;
        $id('clBody').innerHTML = `
            <div class="flex flex-wrap gap-1.5 text-xs">
                ${c.isAdmin ? '<span class="ad-badge is-admin">admin</span>' : ''}
                ${c.role ? `<span class="ad-badge is-role">${esc(c.role)}</span>` : ''}
                ${c.suspendedSays ? `<span class="ad-badge is-susp">community suspended · ${esc(c.suspendedSays)}</span>` : ''}
                ${c.unfinished ? '<span class="ad-badge is-open">registration not complete · email not confirmed</span>' : ''}
                ${c.occupation ? `<span class="badge badge-gray">${esc(c.occupation)}</span>` : ''}
                <span class="badge badge-gray">${c.registered ? 'joined ' + esc(c.registered) : 'join date unknown'}</span>
                <span class="badge badge-gray">${c.schedules} season${c.schedules === 1 ? '' : 's'}</span>
                <a class="badge badge-gray" href="{{ route('admin.support') }}?client=${c.id}" title="Open this client's tickets">${c.tickets} ticket${c.tickets === 1 ? '' : 's'} ↗</a>
                <span class="badge badge-green">${Number(c.creditBalance).toLocaleString()} credits</span>
            </div>

            <div class="card p-3.5 space-y-3">
                <p class="font-bold text-sm text-gray-900">Who they are</p>
                <div class="grid grid-cols-2 gap-2.5">
                    <div><label class="form-label !mb-1 text-xs!">First name</label><input id="ceFirst" class="form-input" value="${esc(c.firstName || '')}"></div>
                    <div><label class="form-label !mb-1 text-xs!">Last name</label><input id="ceLast" class="form-input" value="${esc(c.lastName || '')}"></div>
                </div>
                <div><label class="form-label !mb-1 text-xs!">Email</label><input id="ceEmail" type="email" class="form-input" value="${esc(c.email || '')}"></div>
                <div><label class="form-label !mb-1 text-xs!">Phone</label><input id="cePhone" class="form-input" value="${esc(c.phone || '')}" placeholder="Not set"></div>
                <button type="button" class="btn btn-primary btn-sm w-full" id="ceSave">Save details</button>
            </div>

            <div class="card p-3.5 space-y-2.5">
                <p class="font-bold text-sm text-gray-900">Password</p>
                <p class="text-xs text-gray-400 -mt-1.5">Email them a link so they set a new one, or set a new one yourself right here.</p>
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-2">
                    <button type="button" class="btn btn-white btn-sm" id="cePwLink">✉️ Email a reset link</button>
                    <button type="button" class="btn btn-white btn-sm" id="cePwManualBtn">⌨️ Set it manually</button>
                </div>
                <div id="cePwManual" class="hidden space-y-2 rounded-xl border border-dashed border-gray-300 p-3">
                    <div class="flex gap-2">
                        <input id="cePwInput" class="form-input font-mono" placeholder="New password (at least 8 characters)" autocomplete="off">
                        <button type="button" class="btn btn-white btn-sm shrink-0" id="cePwGen" title="Generate a strong one">🎲</button>
                    </div>
                    <button type="button" class="btn btn-primary btn-sm w-full" id="cePwSet">Change the password</button>
                    <p class="text-xs text-amber-700 dark:text-amber-400">It is not emailed. Tell it to the client before you close this.</p>
                </div>
            </div>

            <div class="card p-3.5 space-y-2.5">
                <p class="font-bold text-sm text-gray-900">Plan and subscription</p>
                <div class="flex flex-wrap items-center gap-1.5 text-xs">
                    <span class="ad-badge is-role">plan: ${esc(c.tierName || c.tier || 'No plan')}</span>
                    ${c.tierExpires ? `<span class="badge badge-gray">until ${esc(c.tierExpires)}</span>` : ''}
                    ${c.storageCapGb !== null ? `<span class="badge badge-gray">storage ${Number(c.storageUsedGb).toLocaleString()} / ${c.storageCapGb} GB</span>` : `<span class="badge badge-gray">storage ${Number(c.storageUsedGb).toLocaleString()} GB</span>`}
                </div>
                ${c.subscription ? `
                    <p class="text-xs text-gray-400">${esc(c.subscription.planName || 'Plan')} · ${esc(c.subscription.status)} · ${esc(c.subscription.startsAt || 'no start date')} → ${esc(c.subscription.expiresAt || 'no end date')} · ₱${Number(c.subscription.price).toLocaleString()}</p>`
                    : '<p class="text-xs text-gray-400">No subscriptions yet. This account has no plan yet.</p>'}
                {{-- The testing lever: hand-assign a tier and its expiry. A
                     manual row is just another subscription to planTier's
                     eyes; No plan cancels the active rows instead. --}}
                <div class="grid grid-cols-2 gap-2">
                    <div><label class="form-label !mb-1 text-xs!">Choose a plan</label>
                        <select id="ceTierSel" class="form-input">
                            <option value="none" ${c.tier === 'none' ? 'selected' : ''}>No plan</option>
                            <option value="binhi" ${c.tier === 'binhi' ? 'selected' : ''}>{{ \App\Support\Plans::name('binhi') }}</option>
                            <option value="punla" ${c.tier === 'punla' ? 'selected' : ''}>{{ \App\Support\Plans::name('punla') }}</option>
                            <option value="uhay" ${c.tier === 'uhay' ? 'selected' : ''}>{{ \App\Support\Plans::name('uhay') }}</option>
                            <option value="ani" ${c.tier === 'ani' ? 'selected' : ''}>{{ \App\Support\Plans::name('ani') }}</option>
                        </select></div>
                    <div><label class="form-label !mb-1 text-xs!">Ends on (paid plans)</label>
                        <input id="ceTierExp" type="date" class="form-input" value="${esc(c.tierExpires || '')}"></div>
                </div>
                <button type="button" class="btn btn-primary btn-sm w-full" id="ceTierSet">Set plan</button>
                <p class="text-xs text-gray-400">Setting a plan gives no credits: credits are sold separately. No plan cancels the active plan. Leave the date empty to set it for 10 years.</p>
            </div>

            ${journeyCard(c.journey)}

            <div class="card p-3.5 space-y-2.5" id="ceDo"><p class="font-bold text-sm text-gray-900">What they do</p><div class="ad-skel h-24 w-full"></div></div>

            ${interestsCard(c.interests)}

            <div class="card p-3.5 space-y-2.5">
                <p class="font-bold text-sm text-gray-900">Community</p>
                ${c.suspendedSays ? `
                    <p class="text-sm text-red-700 dark:text-red-400">Suspended until <b>${esc(c.suspendedSays)}</b>. The Community will not open for them.</p>
                    <button type="button" class="btn btn-white btn-sm w-full" id="ceLift">Lift the suspension now</button>`
                : `
                    <p class="text-xs text-gray-400 -mt-1.5">Blocks them from the whole Community until the day you pick. The rest of the app still works.</p>
                    <div class="flex gap-2">
                        <input type="date" id="ceSuspDate" class="form-input" min="${new Date(Date.now() + 86400000).toISOString().slice(0, 10)}">
                        <button type="button" class="btn btn-danger btn-sm shrink-0" id="ceSuspend">Suspend</button>
                    </div>`}
            </div>

            <div class="card p-3.5 space-y-2.5">
                <p class="font-bold text-sm text-gray-900">AI credits</p>
                <p class="text-xs text-gray-400 -mt-1.5">Balance: <b>${Number(c.creditBalance).toLocaleString()}</b>. A positive number adds credits, a negative number takes them back. The client sees the reason in their credits history.</p>
                ${(c.workerFarms && c.workerFarms.length) ? `
                    <div>
                        <label class="form-label !mb-1 text-xs!">Whose credits get this</label>
                        <select id="ceCredTarget" class="form-select">
                            <option value="${c.id}">Their own account</option>
                            ${c.workerFarms.map((f) => `<option value="${f.bossId}">The farm they work at: ${esc(f.bossName)} (owner's balance)</option>`).join('')}
                        </select>
                        <p class="text-xs text-gray-400 mt-1">A worker's questions are paid from the farm owner's credits. Pick where these credits go.</p>
                    </div>` : ''}
                <div class="grid grid-cols-[6.5rem_1fr] gap-2">
                    <input type="number" step="any" id="ceCredAmt" class="form-input" placeholder="+10">
                    <input type="text" id="ceCredWhy" class="form-input" maxlength="150" placeholder="Reason, e.g. Goodwill for the outage">
                </div>
                <button type="button" class="btn btn-primary btn-sm w-full" id="ceCredGo">Update their credits</button>
            </div>

            <div class="card p-3.5 space-y-2">
                <p class="font-bold text-sm text-gray-900">See what they see</p>
                <p class="text-xs text-gray-400 -mt-1">Opens the app logged in as them. A bar at the top brings you back here.</p>
                <button type="button" class="btn btn-white btn-sm w-full" id="ceLoginAs">👁 Log in as ${esc(c.firstName || c.name)}</button>
            </div>

            <div class="card p-3.5 space-y-2">
                <p class="font-bold text-sm text-gray-900">Admin access</p>
                ${c.isAdmin ? `
                    <p class="text-xs text-gray-400 -mt-1">This account can open the admin panel. Everything you can do here, they can do too.</p>
                    <button type="button" class="btn btn-white btn-sm w-full" id="ceAdminOff">Remove admin access</button>`
                : `
                    <p class="text-xs text-gray-400 -mt-1">Gives them the whole panel: clients, credits, support, and logging in as any client. Give it with care.</p>
                    <button type="button" class="btn btn-white btn-sm w-full" id="ceAdminOn">🛡 Make ${esc(c.firstName || c.name)} an admin</button>`}
            </div>

            <div class="card p-3.5 space-y-2.5 ad-danger">
                <p class="font-bold text-sm text-red-700 dark:text-red-400">Delete this client</p>
                ${c.isAdmin ? `
                    <p class="text-xs text-gray-400 -mt-1.5">This account is an admin. Remove its admin access first, then you can delete it.</p>`
                : `
                    <p class="text-xs text-gray-400 -mt-1.5">Removes ${esc(c.firstName || c.name)} from the app. Their farms, their work and their login all stop working, and there is no button here to bring them back.</p>
                    <button type="button" class="btn btn-danger btn-sm w-full" id="ceDelStart">Delete ${esc(c.firstName || c.name)}</button>
                    <div id="ceDelBox" class="hidden space-y-2">
                        <p class="text-xs text-gray-500 dark:text-gray-400">Read the characters and type them. They last two minutes, and each picture is good for one try.</p>
                        <div class="flex items-center gap-2">
                            <span id="ceDelCap" class="ad-cap"></span>
                            <button type="button" class="btn btn-white btn-sm shrink-0" id="ceDelNew" title="Show me another">&#8635;</button>
                        </div>
                        <input type="text" id="ceDelAns" class="form-input ad-cap-in" maxlength="8"
                               autocomplete="off" autocapitalize="characters" autocorrect="off" spellcheck="false"
                               placeholder="Type them here">
                        <div class="flex gap-2">
                            <button type="button" class="btn btn-white btn-sm grow" id="ceDelCancel">Cancel</button>
                            <button type="button" class="btn btn-danger btn-sm grow" id="ceDelGo">Delete for good</button>
                        </div>
                    </div>`}
            </div>`;
        wire();
        loadDoing(c.id);
    }

    function wire() {
        const c = CUR;
        const busyable = (btn, fn) => async () => {
            btn.disabled = true;
            try { await fn(); } catch (err) { toast(err.message, 'error'); }
            finally { btn.disabled = false; }
        };

        /* ---- deleting a client ----------------------------------------
         * The button does not delete. It fetches a picture, and the picture
         * is what deleting needs — five characters that only exist as shapes,
         * so this cannot be reached by a mis-tap, a stale tab or somebody
         * clicking through a dialog they have seen a hundred times.
         *
         * A wrong answer comes back with a fresh picture attached to the
         * refusal, because the server spends a challenge whether it was right
         * or not: one look, one try. */
        if ($id('ceDelStart')) {
            const box = $id('ceDelBox');
            const start = $id('ceDelStart');
            const showPicture = (svg) => { $id('ceDelCap').innerHTML = svg; $id('ceDelAns').value = ''; };
            const freshPicture = async () => {
                const res = await api(U.delCaptcha(c.id));
                showPicture(res.data.svg);
            };

            start.onclick = busyable(start, async () => {
                await freshPicture();
                box.classList.remove('hidden');
                start.classList.add('hidden');
                $id('ceDelAns').focus();
            });
            $id('ceDelNew').onclick = busyable($id('ceDelNew'), freshPicture);
            $id('ceDelCancel').onclick = () => {
                box.classList.add('hidden');
                start.classList.remove('hidden');
                $id('ceDelAns').value = '';
            };
            $id('ceDelGo').onclick = busyable($id('ceDelGo'), async () => {
                const typed = ($id('ceDelAns').value || '').trim();
                if (!typed) { toast('Type the characters first.', 'error'); return; }
                try {
                    const res = await api(U.destroy(c.id), { method: 'DELETE', body: { captcha: typed } });
                    toast(res.message);
                    closeSheet('clSheet');
                    feed.reset();
                } catch (err) {
                    // The refusal carries the next picture with it.
                    if (err.data && err.data.svg) showPicture(err.data.svg);
                    $id('ceDelAns')?.focus();
                    throw err;
                }
            });
        }

        $id('ceSave').onclick = busyable($id('ceSave'), async () => {
            const res = await api(U.info(c.id), { method: 'PUT', body: {
                firstName: $id('ceFirst').value.trim(),
                lastName: $id('ceLast').value.trim(),
                email: $id('ceEmail').value.trim(),
                phone: $id('cePhone').value.trim(),
            } });
            toast(res.message);
            feed.reset();
        });

        $id('cePwLink').onclick = busyable($id('cePwLink'), async () => {
            const res = await api(U.pwLink(c.id), { method: 'POST', body: {} });
            toast(res.message);
        });

        // The tier lever: assign and re-read, so the sheet shows the truth.
        $id('ceTierSet').onclick = busyable($id('ceTierSet'), async () => {
            const res = await api(U.tier(c.id), { method: 'POST', body: {
                tier: $id('ceTierSel').value,
                expiresAt: $id('ceTierExp').value || null,
            } });
            toast(res.message);
            const fresh = await api(U.one(c.id), { method: 'GET' });
            CUR = fresh.data;
            paint();
        });

        $id('cePwManualBtn').onclick = () => $id('cePwManual').classList.toggle('hidden');
        $id('cePwGen').onclick = () => {
            /* Pronounceable-ish and unambiguous: no 0/O, no 1/l/I — a password
               read over the phone must survive the phone. */
            const abc = 'abcdefghjkmnpqrstuvwxyzABCDEFGHJKMNPQRSTUVWXYZ23456789';
            const buf = new Uint32Array(12);
            crypto.getRandomValues(buf);
            $id('cePwInput').value = [...buf].map((n) => abc[n % abc.length]).join('');
        };
        $id('cePwSet').onclick = busyable($id('cePwSet'), async () => {
            const pw = $id('cePwInput').value;
            if (pw.length < 8) { toast('The password needs at least 8 characters.', 'error'); return; }
            const res = await api(U.pwSet(c.id), { method: 'PUT', body: { password: pw } });
            toast(res.message);
        });

        const lift = $id('ceLift');
        if (lift) lift.onclick = busyable(lift, async () => {
            const res = await api(U.suspend(c.id), { method: 'PUT', body: { until: null } });
            toast(res.message);
            CUR.suspendedSays = null; CUR.suspendedUntil = null;
            paint(); feed.reset();
        });
        const susp = $id('ceSuspend');
        if (susp) susp.onclick = busyable(susp, async () => {
            const until = $id('ceSuspDate').value;
            if (!until) { toast('Pick the day it ends.', 'error'); return; }
            const res = await api(U.suspend(c.id), { method: 'PUT', body: { until } });
            toast(res.message);
            CUR.suspendedSays = res.data.suspendedSays; CUR.suspendedUntil = res.data.suspendedUntil;
            paint(); feed.reset();
        });

        $id('ceCredGo').onclick = busyable($id('ceCredGo'), async () => {
            const amt = Number($id('ceCredAmt').value || 0);
            if (!amt) { toast('How many credits? A positive number adds, a negative number takes back.', 'error'); return; }
            const target = $id('ceCredTarget') ? Number($id('ceCredTarget').value) : c.id;
            const res = await api(U.credits(c.id), { method: 'POST', body: {
                credits: amt, reason: $id('ceCredWhy').value.trim(), target,
            } });
            toast(res.message);
            // The sheet's own number only moves when the grant landed HERE.
            if (target === c.id) CUR.creditBalance = Number(CUR.creditBalance) + amt;
            paint();
        });

        const admOn = $id('ceAdminOn');
        if (admOn) admOn.onclick = busyable(admOn, async () => {
            const ok = window.confirmAction
                ? await confirmAction({ title: 'Make them an admin?', message: 'This account gets the whole panel: clients, credits, and logging in as any client.', confirmText: 'Make admin', danger: true })
                : confirm('Make this account an admin?');
            if (!ok) return;
            const res = await api(U.admin(c.id), { method: 'PUT', body: { admin: true } });
            toast(res.message);
            CUR.isAdmin = true;
            paint(); feed.reset();
        });
        const admOff = $id('ceAdminOff');
        if (admOff) admOff.onclick = busyable(admOff, async () => {
            const ok = window.confirmAction
                ? await confirmAction({ title: 'Remove admin access?', message: 'They keep their account but can no longer open this panel.', confirmText: 'Remove', danger: true })
                : confirm('Remove admin access?');
            if (!ok) return;
            const res = await api(U.admin(c.id), { method: 'PUT', body: { admin: false } });
            toast(res.message);
            CUR.isAdmin = false;
            paint(); feed.reset();
        });

        $id('ceLoginAs').onclick = busyable($id('ceLoginAs'), async () => {
            const res = await api(U.loginAs(c.id), { method: 'POST', body: {} });
            toast(res.message);
            window.location.href = res.data.redirect;
        });
    }
})();
</script>
@endpush
