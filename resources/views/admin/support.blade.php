@extends('layouts.admin')

@section('title', 'Support')
@section('subtitle', 'Answer the help requests clients send')

{{-- The sticky header's own row for this page. Two rooms on one page --
     the tickets, and the shelf of canned answers a reply can start from --
     and, while the tickets are showing, their search and status chips. All
     of it stays at the top of the screen however far the list scrolls. --}}
@section('bar')
    <div class="ad-seg" id="tkSeg" data-on="0" role="tablist" aria-label="Support rooms">
        <span class="ad-seg-thumb" aria-hidden="true"></span>
        <button type="button" class="is-on" id="tabBtnTickets" role="tab" aria-selected="true">Tickets</button>
        <button type="button" id="tabBtnCanned" role="tab" aria-selected="false">Saved replies</button>
    </div>
    <div class="ad-fold" id="tkTools">
        <div class="space-y-2">
            <label class="ad-search">
                <svg fill="none" stroke="currentColor" stroke-width="2.2" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M21 21l-4.35-4.35M10.5 18a7.5 7.5 0 100-15 7.5 7.5 0 000 15z"/></svg>
                <input type="search" id="tkSearch" class="form-input" placeholder="Subject, ticket # or client…" autocomplete="off" aria-label="Search tickets">
            </label>
            <div class="ad-chips" id="tkChips">
                <button type="button" class="chip is-selected" data-status="">All</button>
                <button type="button" class="chip" data-status="open">Open <span id="cntOpen"></span></button>
                <button type="button" class="chip" data-status="answered">Answered <span id="cntAnswered"></span></button>
                <button type="button" class="chip" data-status="closed">Closed <span id="cntClosed"></span></button>
                <button type="button" class="chip hidden" id="tkClientChip" title="Show every client again">One client ✕</button>
            </div>
        </div>
    </div>
@endsection

@section('content')
    <div id="tabTickets">
        {{-- Grouped by the person: a client's row, their tickets folded under it. --}}
        <div class="card !p-0 overflow-hidden">
            <div id="tkList"></div>
            <div id="tkEmpty" class="hidden text-center py-10">
                <p class="font-bold text-gray-900">No tickets here</p>
                <p class="text-sm text-gray-400">When a client asks for help, the ticket shows here.</p>
            </div>
        </div>
        <div class="ad-more" id="tkMore" hidden><span class="ad-spin"></span> Loading more…</div>

        {{-- Tick tickets on the list (their box on the left), then close them
             in one go. The Open count drops at once; a client who writes
             again on a closed ticket opens it again by themselves. --}}
        <div class="tk-bulk" id="tkBulk" hidden role="region" aria-label="Ticked tickets">
            <span><b id="tkBulkN">0</b> ticked</span>
            <button type="button" class="btn btn-white btn-sm" id="tkBulkAll">Tick all shown</button>
            <button type="button" class="btn btn-white btn-sm" id="tkBulkClear">Untick</button>
            <button type="button" class="btn btn-primary btn-sm" id="tkBulkClose">Close them</button>
        </div>
    </div>

    <div id="tabCanned" class="hidden">
        <div class="card p-3.5 mb-3 space-y-2">
            <p class="font-bold text-sm text-gray-900">Merge fields</p>
            <p class="text-xs text-gray-400 -mt-1.5">Put these in a saved reply or any reply. When it is sent, each one is swapped for the client's own details. Tap one to copy it.</p>
            <div class="flex flex-wrap gap-1.5" id="mfChips">
                <button type="button" class="chip" data-mf="{first_name}">{first_name}</button>
                <button type="button" class="chip" data-mf="{last_name}">{last_name}</button>
                <button type="button" class="chip" data-mf="{email}">{email}</button>
                <button type="button" class="chip" data-mf="{ticket_no}">{ticket_no}</button>
                <button type="button" class="chip" data-mf="{subject}">{subject}</button>
                <button type="button" class="chip" data-mf="{admin_name}">{admin_name}</button>
            </div>
        </div>

        <div class="card p-3.5 mb-3 space-y-2">
            <p class="font-bold text-sm text-gray-900" id="cnFormTitle">New saved reply</p>
            <input type="text" id="cnTitle" class="form-input" maxlength="120" placeholder="What this answer is for, e.g. Welcome and first steps">
            <div class="tk-toolbar" data-editor="cnBody">
                <button type="button" data-cmd="bold" title="Bold"><b>B</b></button>
                <button type="button" data-cmd="italic" title="Italic"><i>I</i></button>
                <button type="button" data-cmd="insertUnorderedList" title="Bullet list">•≡</button>
                <button type="button" data-cmd="link" title="Link">🔗</button>
            </div>
            <div class="tk-editor" id="cnBody" contenteditable="true" data-placeholder="Hi {first_name}, …"></div>
            <input type="hidden" id="cnId" value="">
            <div class="flex gap-2">
                <button type="button" class="btn btn-white btn-sm hidden" id="cnCancel">Cancel edit</button>
                <button type="button" class="btn btn-primary btn-sm flex-1" id="cnSave">Save reply</button>
            </div>
        </div>

        <div class="card !p-0 overflow-hidden">
            <div id="cnList"></div>
            <div id="cnEmpty" class="hidden text-center py-10">
                <p class="font-bold text-gray-900">No saved replies yet</p>
                <p class="text-sm text-gray-400">Write your first one above.</p>
            </div>
        </div>
    </div>
@endsection

@push('head')
<style>
    /* One client's tickets, folded under their name. */
    .tk-group { border-bottom: 1px solid var(--color-gray-100); }
    .tk-group:last-child { border-bottom: 0; }
    .tk-group-head .ad-face { font-size: .85rem; }
    /* Resting states only: the slide itself is the concertina's, in
       app.js (.tk-group is a row of its FOLDS table). */
    .tk-group-body { overflow: hidden;
        transition: max-height .28s cubic-bezier(.22,1,.36,1); }
    .tk-group.is-folded .tk-group-body { max-height: 0; }
    .tk-group-body > div { min-height: 0; }
    .tk-row { padding-left: 2rem; background: var(--color-gray-50); }
    .tk-row:hover { background: var(--color-gray-100); }
    /* A ticket's line: its tick box, the row that opens it, and its own
       Close. The box sits outside the row's button, never inside it. */
    .tk-line { display: flex; align-items: stretch; background: var(--color-gray-50);
        border-bottom: 1px solid var(--color-gray-100);
        transition: background-color .28s cubic-bezier(.22,1,.36,1); }
    .tk-line:last-child { border-bottom: 0; }
    .tk-line:hover, .tk-line.is-picked { background: var(--color-gray-100); }
    .tk-line > .tk-row { flex: 1 1 auto; min-width: 0; padding-left: .1rem; border-bottom: 0; background: transparent; }
    .tk-line > .tk-row:hover { background: transparent; }
    .tk-pick { flex: none; width: 2.6rem; display: flex; align-items: center; justify-content: center; cursor: pointer; }
    .tk-pick input { width: 1.05rem; height: 1.05rem; accent-color: var(--color-brand-600); cursor: pointer; }
    .tk-close-one { flex: none; align-self: center; margin-right: .7rem; }
    @media (max-width: 479px) { .tk-close-one { display: none; } }
    /* The ticked tickets' bar, over the bottom of the list. */
    .tk-bulk { position: fixed; z-index: 45; left: 50%; transform: translateX(-50%);
        bottom: calc(.9rem + env(safe-area-inset-bottom, 0px));
        display: flex; flex-wrap: wrap; align-items: center; justify-content: center; gap: .45rem;
        width: max-content; max-width: calc(100vw - 1.5rem); padding: .55rem .7rem; border-radius: 1rem;
        background: #111827; color: #fff; font-size: .85rem; box-shadow: 0 12px 32px rgb(0 0 0 / .28); }
    .tk-bulk[hidden] { display: none; }
    .tk-bulk b { font-weight: 800; }
    .tk-chev { width: 1rem; height: 1rem; color: var(--color-gray-400);
        transition: transform .28s cubic-bezier(.22,1,.36,1); }
    .tk-group.is-folded .tk-chev { transform: rotate(-90deg); }

    /* The ticket number is a thing you copy: it looks like a chip, it acts
       like a button, and it never opens the row under it. */
    .tk-copy { display: inline-flex; align-items: center; gap: .25rem; padding: 0 .4rem;
        border-radius: .4rem; font-weight: 700; font-family: var(--font-mono, monospace);
        font-size: .7rem; background: var(--color-gray-100); color: var(--color-gray-600); cursor: copy; }
    .tk-copy:hover { background: var(--color-brand-50); color: var(--color-brand-800); }

    /* The reply's small editor: a toolbar and an editable sheet of paper. */
    .tk-toolbar { display: flex; gap: .25rem; flex-wrap: wrap; align-items: center; }
    .tk-toolbar button { min-width: 2rem; height: 2rem; padding: 0 .45rem; border-radius: .5rem;
        font-size: .85rem; color: var(--color-gray-600); background: var(--color-gray-100); }
    .tk-toolbar button:hover { background: var(--color-brand-50); color: var(--color-brand-800); }
    .tk-toolbar select { flex: 1 1 8rem; min-width: 0; height: 2rem; border-radius: .5rem;
        border: 1px solid var(--color-gray-200); background: var(--color-white);
        font-size: .78rem; padding: 0 .4rem; color: var(--color-gray-700); }
    .tk-editor { min-height: 5.5rem; max-height: 14rem; overflow-y: auto; border-radius: .7rem;
        border: 1px solid var(--color-gray-200); background: var(--color-white);
        padding: .6rem .75rem; font-size: .875rem; color: var(--color-gray-900); }
    .tk-editor:focus { outline: 2px solid var(--color-brand-300); outline-offset: 1px; }
    .tk-editor:empty::before { content: attr(data-placeholder); color: var(--color-gray-400); }
    .tk-editor img { max-width: 100%; border-radius: .5rem; margin: .25rem 0; }
    .tk-editor a { color: var(--color-brand-700); text-decoration: underline; }
    .tk-editor ul { list-style: disc; padding-left: 1.2rem; }
    /* Night needs no second copy of these: every colour above is a token. */
    .tk-toolbar button { transition: background-color .28s cubic-bezier(.22,1,.36,1), color .28s cubic-bezier(.22,1,.36,1); }
    .tk-toolbar select { min-width: 9rem; }

    /* Rich message bodies inside the thread. */
    .tk-msg .tk-rich img { max-width: 100%; border-radius: .5rem; margin: .25rem 0; }
    .tk-msg .tk-rich a { text-decoration: underline; }
    .tk-msg .tk-rich ul { list-style: disc; padding-left: 1.2rem; }
    .tk-msg .tk-rich video { max-width: 100%; border-radius: .5rem; margin: .25rem 0; }
    /* A canned row's preview keeps to one quiet line. */
    .cn-prev { display: block; font-size: .73rem; color: var(--color-gray-400);
        overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
    html:not(.dark) .cn-prev { color: var(--color-gray-500); }
    /* The shelf's two buttons: a word and a bin, the same height. */
    .cn-bin { display: inline-flex; align-items: center; justify-content: center; }
    .cn-bin svg { width: 1rem; height: 1rem; }
    .cn-bin:hover { color: #dc2626; }
    @media (prefers-reduced-motion: reduce) { .tk-group-body, .tk-chev, .tk-toolbar button, .tk-line { transition: none; } }
</style>
@endpush

@push('sheets')
<div class="sheet hidden" id="tkSheet" style="--sheet-width:36rem">
    <div class="sheet-handle"></div>
    <div class="sheet-header">
        <div class="min-w-0">
            <h3 class="sheet-title truncate" id="tkTitle">Ticket</h3>
            <p class="text-xs text-gray-400" id="tkMeta"></p>
        </div>
        <button type="button" data-sheet-close class="btn-ghost p-2 rounded-full shrink-0" aria-label="Close">✕</button>
    </div>
    <div class="sheet-body space-y-3" id="tkBody"></div>
    <div class="sheet-footer !flex-col !items-stretch gap-2">
        <div class="tk-toolbar" data-editor="tkReply">
            <button type="button" data-cmd="bold" title="Bold"><b>B</b></button>
            <button type="button" data-cmd="italic" title="Italic"><i>I</i></button>
            <button type="button" data-cmd="insertUnorderedList" title="Bullet list">•≡</button>
            <button type="button" data-cmd="link" title="Link">🔗</button>
            <button type="button" id="tkAttachImg" title="Attach an image">🖼️</button>
            <button type="button" id="tkAttachVid" title="Attach a video">🎥</button>
            <select id="tkCanned" aria-label="Insert a saved reply">
                <option value="">Saved reply…</option>
            </select>
        </div>
        <div class="tk-editor" id="tkReply" contenteditable="true" data-placeholder="Write the reply. They get it in the app, as a notification, and by email. Merge fields like {first_name} become their own details."></div>
        <input type="file" id="tkFileImg" accept="image/*" hidden>
        <input type="file" id="tkFileVid" accept="video/*" hidden>
        <button type="button" class="btn btn-primary w-full" id="tkSend">Send reply</button>
        <button type="button" class="btn btn-white w-full" id="tkToggle">Close ticket</button>
    </div>
</div>
@endpush

@push('scripts')
<script>
(() => {
    const $id = (x) => document.getElementById(x);
    const esc = window.adminEsc;
    const U = {
        list: '{{ route('admin.data.tickets') }}',
        one: (id) => '{{ url('/admin/data/ticket') }}/' + id,
        reply: (id) => '{{ url('/admin/ticket') }}/' + id + '/reply',
        status: (id) => '{{ url('/admin/ticket') }}/' + id + '/status',
        closeMany: '{{ route('admin.tickets.close') }}',
        canned: '{{ route('admin.data.canned') }}',
        cannedSave: '{{ route('admin.canned.save') }}',
        cannedDel: (id) => '{{ url('/admin/canned') }}/' + id,
        media: '{{ route('admin.ticket.media') }}',
    };
    const BADGE = { open: 'is-open', answered: 'is-answered', closed: 'is-closed' };
    /* The tickets ticked on the list, by id. A new list (search, a chip, a
       reply) starts with none. */
    const picked = new Set();
    let status = '';
    let clientFilter = new URLSearchParams(location.search).get('client') || '';

    /* ---------------- the grouped list ---------------- */
    const ticketRow = (t) => `
        <div class="tk-line${picked.has(t.id) ? ' is-picked' : ''}" data-line="${t.id}">
        ${t.status !== 'closed'
            ? `<label class="tk-pick" title="Tick it to close it with others"><input type="checkbox" data-pick="${t.id}" aria-label="Tick ${esc(t.no)}"${picked.has(t.id) ? ' checked' : ''}></label>`
            : '<span class="tk-pick" aria-hidden="true"></span>'}
        <button type="button" class="ad-row tk-row" data-ticket="${t.id}">
            <span class="ad-mid">
                <span class="ad-name">${esc(t.subject)}</span>
                <span class="ad-meta is-split"><span class="tk-copy" role="button" tabindex="0" data-copy="${esc(t.no)}" title="Copy the ticket number">${esc(t.no)} ⧉</span><span class="ad-give">· ${esc(t.category)}</span><span class="ad-keep">· ${esc(t.last || '')}</span></span>
            </span>
            <span class="ad-end">
                <span class="ad-badge ${BADGE[t.status] || 'is-closed'}">${esc(t.status)}</span>
                ${t.messages ? `<span class="block text-xs text-gray-400 mt-0.5">${t.messages} message${t.messages === 1 ? '' : 's'}</span>` : ''}
            </span>
        </button>
        ${t.status !== 'closed' ? `<button type="button" class="btn btn-white btn-sm tk-close-one" data-close-one="${t.id}" data-no="${esc(t.no)}">Close</button>` : ''}
        </div>`;

    const groupRow = (g) => `
        <div class="tk-group" data-group="${g.clientId}">
            <button type="button" class="ad-row tk-group-head" data-toggle-group="${g.clientId}" aria-expanded="true">
                <span class="ad-face">${esc((g.clientName || '?').slice(0, 1).toUpperCase())}</span>
                <span class="ad-mid">
                    <span class="ad-name">${esc(g.clientName)}</span>
                    <span class="ad-meta">${esc(g.clientEmail)}</span>
                </span>
                <span class="ad-end flex items-center gap-2">
                    <span class="badge badge-gray">${g.count} ticket${g.count === 1 ? '' : 's'}</span>
                    <svg class="tk-chev" fill="none" stroke="currentColor" stroke-width="2.4" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M19 9l-7 7-7-7"/></svg>
                </span>
            </button>
            <div class="tk-group-body"><div>${g.tickets.map(ticketRow).join('')}</div></div>
        </div>`;

    const feed = adminFeed({
        url: U.list,
        listId: 'tkList',
        moreId: 'tkMore',
        params: () => ({ status, search: $id('tkSearch').value.trim(), client: clientFilter }),
        render: (rows, data) => {
            $id('tkList').insertAdjacentHTML('beforeend', rows.map(groupRow).join(''));
            $id('tkEmpty').classList.add('hidden');
            if (data.counts) {
                $id('cntOpen').textContent = data.counts.open ? `(${data.counts.open})` : '';
                $id('cntAnswered').textContent = data.counts.answered ? `(${data.counts.answered})` : '';
                $id('cntClosed').textContent = data.counts.closed ? `(${data.counts.closed})` : '';
            }
        },
        empty: () => $id('tkEmpty').classList.remove('hidden'),
    });
    const feedReset = feed.reset;
    feed.reset = () => { picked.clear(); syncBulk(); feedReset(); };

    /* ---------------- tick and close ---------------- */
    function syncBulk() {
        $id('tkBulkN').textContent = picked.size;
        $id('tkBulk').hidden = picked.size === 0;
        $id('tkBulkClose').textContent = picked.size === 1 ? 'Close it' : 'Close them';
    }
    $id('tkList').addEventListener('change', (e) => {
        const box = e.target.closest('[data-pick]');
        if (!box) return;
        const id = Number(box.getAttribute('data-pick'));
        if (box.checked) picked.add(id); else picked.delete(id);
        box.closest('.tk-line')?.classList.toggle('is-picked', box.checked);
        syncBulk();
    });
    $id('tkBulkAll').addEventListener('click', () => {
        document.querySelectorAll('#tkList [data-pick]').forEach((box) => {
            box.checked = true;
            picked.add(Number(box.getAttribute('data-pick')));
            box.closest('.tk-line')?.classList.add('is-picked');
        });
        syncBulk();
    });
    $id('tkBulkClear').addEventListener('click', () => {
        picked.clear();
        document.querySelectorAll('#tkList [data-pick]').forEach((box) => {
            box.checked = false;
            box.closest('.tk-line')?.classList.remove('is-picked');
        });
        syncBulk();
    });

    async function closeTickets(ids, what, btn) {
        const ok = await confirmAction({
            title: ids.length === 1 ? `Close ${what}?` : `Close ${ids.length} tickets?`,
            message: (ids.length === 1 ? 'It moves to Closed' : 'They move to Closed') + ' and leave the Open count.',
            detail: 'If the client writes again on a closed ticket, it opens again by itself.',
            confirmText: ids.length === 1 ? 'Close it' : 'Close them',
            confirmClass: 'btn-primary',
        });
        if (!ok) return;
        if (btn) btn.disabled = true;
        try {
            const res = await api(U.closeMany, { method: 'POST', body: { ids } });
            toast(res.message);
            if (CUR && ids.includes(CUR.id)) { CUR.status = 'closed'; paint(); }
            feed.reset();
        } catch (err) { toast(err.message, 'error'); }
        finally { if (btn) btn.disabled = false; }
    }
    $id('tkBulkClose').addEventListener('click', (e) => {
        if (!picked.size) return;
        closeTickets([...picked], 'this ticket', e.currentTarget);
    });
    $id('tkList').addEventListener('click', (e) => {
        const b = e.target.closest('[data-close-one]');
        if (!b) return;
        closeTickets([Number(b.getAttribute('data-close-one'))], 'ticket ' + b.getAttribute('data-no'), b);
    });

    $id('tkClientChip').classList.toggle('hidden', !clientFilter);
    $id('tkClientChip').addEventListener('click', () => {
        clientFilter = '';
        history.replaceState(null, '', location.pathname);
        $id('tkClientChip').classList.add('hidden');
        feed.reset();
    });

    let t = null;
    $id('tkSearch').addEventListener('input', () => { clearTimeout(t); t = setTimeout(() => feed.reset(), 350); });
    $id('tkChips').addEventListener('click', (e) => {
        const chip = e.target.closest('[data-status]');
        if (!chip) return;
        status = chip.getAttribute('data-status');
        document.querySelectorAll('#tkChips .chip[data-status]').forEach((c) => c.classList.toggle('is-selected', c === chip));
        feed.reset();
    });

    document.addEventListener('click', (e) => {
        const head = e.target.closest('[data-toggle-group]');
        if (!head) return;
        const g = head.closest('.tk-group');
        const folded = g.classList.toggle('is-folded');
        head.setAttribute('aria-expanded', folded ? 'false' : 'true');
    });

    /* The ticket number copies itself and swallows the click under it. */
    document.addEventListener('click', async (e) => {
        const cp = e.target.closest('[data-copy]');
        if (!cp) return;
        e.preventDefault();
        e.stopPropagation();
        const no = cp.getAttribute('data-copy');
        try {
            await navigator.clipboard.writeText(no);
            toast('Copied ' + no + '.');
        } catch (_) {
            // A quieter clipboard: select-and-copy through a scratch input.
            const inp = document.createElement('input');
            inp.value = no;
            document.body.appendChild(inp);
            inp.select();
            document.execCommand('copy');
            inp.remove();
            toast('Copied ' + no + '.');
        }
    }, true);

    /* ---------------- the small editor, shared ---------------- */
    document.addEventListener('click', (e) => {
        const b = e.target.closest('.tk-toolbar [data-cmd]');
        if (!b) return;
        const ed = $id(b.closest('.tk-toolbar').getAttribute('data-editor'));
        ed.focus();
        const cmd = b.getAttribute('data-cmd');
        if (cmd === 'link') {
            const url = prompt('Link to where? (https://…)');
            if (url && /^https?:\/\//i.test(url)) document.execCommand('createLink', false, url);
            return;
        }
        document.execCommand(cmd, false, null);
    });

    /* Turns .mp4/.webm/.mov links into players — a reply's video rides as a
       link because the purifier speaks HTML4, and the thread dresses it. */
    function dressVideos(host) {
        host.querySelectorAll('a[href]').forEach((a) => {
            if (!/\.(mp4|webm|mov)(\?|$)/i.test(a.getAttribute('href'))) return;
            const v = document.createElement('video');
            v.src = a.getAttribute('href');
            v.controls = true;
            v.playsInline = true;
            v.preload = 'metadata';
            a.replaceWith(v);
        });
    }

    /* ---------------- one ticket ---------------- */
    let CUR = null;

    document.addEventListener('click', async (e) => {
        const b = e.target.closest('[data-ticket]');
        if (!b) return;
        openSheet('tkSheet');
        $id('tkTitle').textContent = 'Ticket';
        $id('tkMeta').textContent = '';
        $id('tkBody').innerHTML = '<div class="ad-skel h-16 w-3/4"></div><div class="ad-skel h-16 w-3/4 ml-auto mt-2"></div>';
        $id('tkReply').innerHTML = '';
        try {
            const res = await api(U.one(b.getAttribute('data-ticket')), { method: 'GET' });
            CUR = res.data;
            paint();
        } catch (err) { toast(err.message, 'error'); closeSheet('tkSheet'); }
    });

    function paint() {
        const tk = CUR;
        $id('tkTitle').textContent = tk.subject;
        $id('tkMeta').innerHTML = `<span class="tk-copy" role="button" tabindex="0" data-copy="${esc(tk.no)}" title="Copy the ticket number">${esc(tk.no)} ⧉</span> · ${esc(tk.clientName)} · ${esc(tk.clientEmail)} · <span class="ad-badge ${BADGE[tk.status]}">${esc(tk.status)}</span>`;
        $id('tkBody').innerHTML = tk.messages.map((m) => `
            <div class="tk-msg ${m.mine ? 'is-admin' : ''}">
                <span class="tk-who">${esc(m.author)}</span>
                ${m.format === 'html'
                    ? `<span class="tk-rich">${m.body}</span>`
                    : `<span style="white-space:pre-wrap">${esc(m.body)}</span>`}
                <span class="tk-at">${esc(m.at || '')}</span>
            </div>`).join('');
        dressVideos($id('tkBody'));
        $id('tkToggle').textContent = tk.status === 'closed' ? 'Reopen ticket' : 'Close ticket';
        const body = $id('tkBody');
        requestAnimationFrame(() => { body.scrollTop = body.scrollHeight; });
    }

    /* ---------------- attachments ---------------- */
    async function upload(file) {
        const fd = new FormData();
        fd.append('file', file);
        const res = await fetch(U.media, {
            method: 'POST',
            headers: {
                'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content,
                'Accept': 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
            },
            body: fd,
        });
        const j = await res.json().catch(() => null);
        if (!res.ok || !j || !j.success) throw new Error((j && j.message) || 'The upload failed.');
        return j.data;
    }
    function wireAttach(btnId, fileId) {
        $id(btnId).addEventListener('click', () => $id(fileId).click());
        $id(fileId).addEventListener('change', async (e) => {
            const f = e.target.files[0];
            e.target.value = '';
            if (!f) return;
            toast('Uploading…');
            try {
                const d = await upload(f);
                const ed = $id('tkReply');
                ed.focus();
                if (d.kind === 'image') {
                    document.execCommand('insertHTML', false, `<img src="${d.url}" alt="">`);
                } else {
                    document.execCommand('insertHTML', false, `<p><a href="${d.url}">📹 Video attachment</a></p>`);
                }
                toast('Attached.');
            } catch (err) { toast(err.message, 'error'); }
        });
    }
    wireAttach('tkAttachImg', 'tkFileImg');
    wireAttach('tkAttachVid', 'tkFileVid');

    /* ---------------- canned, in the reply ---------------- */
    let CANNED = [];
    async function loadCanned() {
        try {
            const res = await api(U.canned, { method: 'GET' });
            CANNED = res.data.rows || [];
            $id('tkCanned').innerHTML = '<option value="">Saved reply…</option>'
                + CANNED.map((c) => `<option value="${c.id}">${esc(c.title)}</option>`).join('');
            paintCanned();
        } catch (_) { /* the shelf can wait */ }
    }
    $id('tkCanned').addEventListener('change', (e) => {
        const c = CANNED.find((x) => String(x.id) === e.target.value);
        e.target.value = '';
        if (!c) return;
        const ed = $id('tkReply');
        ed.innerHTML = (ed.innerHTML.trim() ? ed.innerHTML + '<p><br></p>' : '') + c.body;
        ed.focus();
    });

    /* ---------------- send / close ---------------- */
    $id('tkSend').addEventListener('click', async (e) => {
        const btn = e.currentTarget;
        const ed = $id('tkReply');
        if (!ed.textContent.trim() && !ed.querySelector('img,a')) { toast('Write the reply first.', 'error'); return; }
        btn.disabled = true;
        try {
            const res = await api(U.reply(CUR.id), { method: 'POST', body: { body: ed.innerHTML, format: 'html' } });
            toast(res.message);
            ed.innerHTML = '';
            const one = await api(U.one(CUR.id), { method: 'GET' });
            CUR = one.data;
            paint();
            feed.reset();
        } catch (err) { toast(err.message, 'error'); }
        finally { btn.disabled = false; }
    });

    $id('tkToggle').addEventListener('click', async (e) => {
        const btn = e.currentTarget;
        btn.disabled = true;
        try {
            const to = CUR.status === 'closed' ? 'open' : 'closed';
            const res = await api(U.status(CUR.id), { method: 'PUT', body: { status: to } });
            toast(res.message);
            CUR.status = to;
            paint();
            feed.reset();
        } catch (err) { toast(err.message, 'error'); }
        finally { btn.disabled = false; }
    });

    /* ---------------- the canned tab ---------------- */
    const showTab = (which) => {
        const tickets = which === 'tickets';
        const was = $id('tkSeg').getAttribute('data-on');
        if (was === (tickets ? '0' : '1')) return;
        $id('tkSeg').setAttribute('data-on', tickets ? '0' : '1');
        $id('tabBtnTickets').classList.toggle('is-on', tickets);
        $id('tabBtnCanned').classList.toggle('is-on', !tickets);
        $id('tabBtnTickets').setAttribute('aria-selected', tickets ? 'true' : 'false');
        $id('tabBtnCanned').setAttribute('aria-selected', tickets ? 'false' : 'true');
        // The search and status chips belong to the tickets only.
        adminFold($id('tkTools'), tickets);
        $id('tabTickets').classList.toggle('hidden', !tickets);
        $id('tabCanned').classList.toggle('hidden', tickets);
        adminRise($id(tickets ? 'tabTickets' : 'tabCanned'));
        window.scrollTo({ top: 0, behavior: 'smooth' });
    };
    $id('tabBtnTickets').addEventListener('click', () => showTab('tickets'));
    $id('tabBtnCanned').addEventListener('click', () => showTab('canned'));

    function paintCanned() {
        $id('cnList').innerHTML = CANNED.map((c) => `
            <div class="ad-row" style="cursor:default">
                <span class="ad-mid">
                    <span class="ad-name">${esc(c.title)}</span>
                    <span class="cn-prev">${esc(String(c.body).replace(/<[^>]+>/g, ' ').replace(/\s+/g, ' ').trim())}</span>
                </span>
                <span class="ad-end flex gap-1.5">
                    <button type="button" class="btn btn-white btn-sm" data-cn-edit="${c.id}">Edit</button>
                    <button type="button" class="btn btn-white btn-sm cn-bin" data-cn-del="${c.id}" title="Remove this saved reply" aria-label="Remove ${esc(c.title)}"><svg fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M3 6h18M19 6v14a2 2 0 01-2 2H7a2 2 0 01-2-2V6M8 6V4a2 2 0 012-2h4a2 2 0 012 2v2M10 11v6M14 11v6"/></svg></button>
                </span>
            </div>`).join('');
        $id('cnEmpty').classList.toggle('hidden', CANNED.length > 0);
    }

    $id('mfChips').addEventListener('click', async (e) => {
        const b = e.target.closest('[data-mf]');
        if (!b) return;
        try { await navigator.clipboard.writeText(b.getAttribute('data-mf')); toast('Copied. Paste it into the answer.'); }
        catch (_) { toast(b.getAttribute('data-mf'), 'success'); }
    });

    document.addEventListener('click', async (e) => {
        const ed = e.target.closest('[data-cn-edit]');
        if (ed) {
            const c = CANNED.find((x) => String(x.id) === ed.getAttribute('data-cn-edit'));
            if (!c) return;
            $id('cnId').value = c.id;
            $id('cnTitle').value = c.title;
            $id('cnBody').innerHTML = c.body;
            $id('cnFormTitle').textContent = 'Editing: ' + c.title;
            $id('cnCancel').classList.remove('hidden');
            $id('cnTitle').scrollIntoView({ block: 'center', behavior: 'smooth' });
            return;
        }
        const del = e.target.closest('[data-cn-del]');
        if (del) {
            const ok = window.confirmAction
                ? await confirmAction({ title: 'Remove this saved reply?', message: 'Replies already sent stay as they are.', confirmText: 'Remove', danger: true })
                : confirm('Remove this saved reply?');
            if (!ok) return;
            try {
                const res = await api(U.cannedDel(del.getAttribute('data-cn-del')), { method: 'DELETE' });
                toast(res.message);
                loadCanned();
            } catch (err) { toast(err.message, 'error'); }
        }
    });

    $id('cnCancel').addEventListener('click', () => {
        $id('cnId').value = '';
        $id('cnTitle').value = '';
        $id('cnBody').innerHTML = '';
        $id('cnFormTitle').textContent = 'New saved reply';
        $id('cnCancel').classList.add('hidden');
    });

    $id('cnSave').addEventListener('click', async (e) => {
        const btn = e.currentTarget;
        const title = $id('cnTitle').value.trim();
        const body = $id('cnBody').innerHTML;
        if (!title) { toast('Give the reply a name first.', 'error'); return; }
        if (!$id('cnBody').textContent.trim()) { toast('Write the answer itself.', 'error'); return; }
        btn.disabled = true;
        try {
            const res = await api(U.cannedSave, { method: 'POST', body: { id: $id('cnId').value || null, title, body } });
            toast(res.message);
            $id('cnCancel').click();
            loadCanned();
        } catch (err) { toast(err.message, 'error'); }
        finally { btn.disabled = false; }
    });

    if (window.api) loadCanned();
    else window.addEventListener('load', loadCanned, { once: true });
})();
</script>
@endpush
