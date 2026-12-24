/* The homepage hero's tool slides, drawn (2026-12-15, the owner: "instead of a screenshot for each feature, have a better
 * animated representation of each feature ... make it best").
 *
 * Every tool gets a small moving picture of what it does for the farm: a calendar that finds the safest week, a leaf
 * that gets its pest named, a price line that finds the best month. Each one builds in about three seconds when its
 * slide comes on and ends on the same yellow answer pill, then keeps a quiet loop going until the slide turns.
 *
 * A plain script (vite.config PLAIN): nothing imported, nothing exported. The page leaves an empty .hs-stage in each
 * slide; window.hsPaint(slide) draws it the first time it is needed (the slide on screen and the next one), and the
 * slide's 'hs:on' event starts its counters. Everything moves with CSS keyframes scoped to the slide that is on, so a
 * slide that turns away stops and a slide that comes back plays again. With less motion asked for, every drawing
 * shows its finished state and nothing counts. Endless loops rest off screen (calm.js). */
(() => {
    const INK = '#16240e', MUTE = '#6b7a5f', LINE = '#dfe6d6', SOFT = '#eef3e8', GREEN = '#4f9d33', LEAF = '#7cc35a',
        DEEP = '#2f6b2a', YEL = '#f5c518', YDK = '#3b2f00', SKY = '#5bb3f0', BLUE = '#2f80d1', RED = '#e5533d',
        ORG = '#f08c2e', PUR = '#8b67d6', SOIL = '#7a5230', WHITE = '#ffffff', DIM = 'rgba(255,255,255,.72)';
    const reduce = window.matchMedia('(prefers-reduced-motion: reduce)').matches;

    /* ---------- the pen ---------- */
    const esc = (s) => String(s).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
    const SEC = { d: 1, t: 1 }, PX = { fx: 1, fy: 1, tx: 1, ty: 1 };
    const sty = (o) => {
        if (!o) return '';
        const p = [];
        for (const k in o) {
            const v = o[k];
            if (v == null) continue;
            p.push('--' + k + ':' + (typeof v === 'number' ? (SEC[k] ? v + 's' : PX[k] ? v + 'px' : v) : v));
        }
        return p.length ? ' style="' + p.join(';') + '"' : '';
    };
    const at = (x, y, inner, extra = '') => `<g transform="translate(${x} ${y})${extra}">${inner}</g>`;
    const an = (cls, o, inner) => `<g class="${cls}"${sty(o)}>${inner}</g>`;
    const rc = (x, y, w, h, r, f, ex = '') => `<rect x="${x}" y="${y}" width="${w}" height="${h}" rx="${r}" fill="${f}"${ex}/>`;
    const ci = (cx, cy, r, f, ex = '') => `<circle cx="${cx}" cy="${cy}" r="${r}" fill="${f}"${ex}/>`;
    const pth = (d, f, ex = '') => `<path d="${d}" fill="${f}"${ex}/>`;
    const stk = (d, c, w = 2, ex = '') => `<path d="${d}" fill="none" stroke="${c}" stroke-width="${w}" stroke-linecap="round" stroke-linejoin="round"${ex}/>`;
    const ln = (x1, y1, x2, y2, c, w = 2, ex = '') => `<line x1="${x1}" y1="${y1}" x2="${x2}" y2="${y2}" stroke="${c}" stroke-width="${w}" stroke-linecap="round"${ex}/>`;
    // A line that draws itself.
    const drw = (d, c, w, o, ex = '') => `<path d="${d}" pathLength="1" class="k-dr" fill="none" stroke="${c}" stroke-width="${w}" stroke-linecap="round" stroke-linejoin="round"${sty(o)}${ex}/>`;
    const rr = (x, y, w, h, r) => `M${x + r} ${y}H${x + w - r}A${r} ${r} 0 0 1 ${x + w} ${y + r}V${y + h - r}A${r} ${r} 0 0 1 ${x + w - r} ${y + h}H${x + r}A${r} ${r} 0 0 1 ${x} ${y + h - r}V${y + r}A${r} ${r} 0 0 1 ${x + r} ${y}Z`;
    const tx = (x, y, s, o = {}) => `<text x="${x}" y="${y}" font-size="${o.z || 12}" font-weight="${o.w || 700}" fill="${o.c || INK}"${o.a ? ` text-anchor="${o.a}"` : ''}${o.ls ? ` letter-spacing="${o.ls}"` : ''}${o.cls ? ` class="${o.cls}"` : ''}${sty(o.o)}>${esc(s)}</text>`;
    const fmt = (v, f, pre, suf) => pre + Number(v).toLocaleString('en-US', { minimumFractionDigits: f, maximumFractionDigits: f }) + suf;
    // A number that counts up to itself when the slide comes on (from data-from, else from 0).
    const num = (x, y, v, o = {}) => {
        const f = o.f || 0, pre = o.pre || '', suf = o.suf || '';
        return `<text x="${x}" y="${y}" font-size="${o.z || 14}" font-weight="${o.w || 800}" fill="${o.c || INK}"${o.a ? ` text-anchor="${o.a}"` : ''} data-n="${v}" data-f="${f}" data-pre="${esc(pre)}" data-suf="${esc(suf)}" data-d="${o.d || 0}"${o.from != null ? ` data-from="${o.from}"` : ''}>${esc(fmt(v, f, pre, suf))}</text>`;
    };
    const tw = (s, z) => s.length * z * 0.6;
    const card = (x, y, w, h, o = {}) => rc(x, y + 4, w, h, o.r ?? 14, '#000', ' opacity=".22"') + rc(x, y, w, h, o.r ?? 14, o.f || WHITE, o.ex || '');
    const glass = (x, y, w, h, r = 16) => rc(x, y, w, h, r, 'rgba(255,255,255,.07)', ' stroke="rgba(255,255,255,.16)"');

    /* ---------- icons, drawn on a 24 grid ---------- */
    const I = {
        check: '<path d="M5 12.5l4.5 4.5L19 7.5"/>',
        x: '<path d="M6.5 6.5l11 11M17.5 6.5l-11 11"/>',
        sun: '<circle cx="12" cy="12" r="4.2"/><path d="M12 2.5v2.2M12 19.3v2.2M2.5 12h2.2M19.3 12h2.2M5.3 5.3l1.6 1.6M17.1 17.1l1.6 1.6M5.3 18.7l1.6-1.6M17.1 6.9l1.6-1.6"/>',
        cloud: '<path d="M7 18.5h10a4.2 4.2 0 0 0 .6-8.4A6 6 0 0 0 6.3 9.3 4.6 4.6 0 0 0 7 18.5z"/>',
        drop: '<path d="M12 3c3.6 4.4 6 7.6 6 10.6a6 6 0 0 1-12 0C6 10.6 8.4 7.4 12 3z"/>',
        leaf: '<path d="M5 19C5 10.5 11 5 20 4.5 20 13.5 14 19.5 5.5 19.5"/><path d="M5 19.5l8.5-8.5"/>',
        bug: '<path d="M12 7.5a4 4 0 0 1 4 4v3a4 4 0 0 1-8 0v-3a4 4 0 0 1 4-4zM12 7.5V5M9.5 4.5l1.3 1.8M14.5 4.5l-1.3 1.8M8 12H4.5M19.5 12H16M8.3 16.3l-3 2M15.7 16.3l3 2M8.5 9.5L6 7.5M15.5 9.5l2.5-2"/>',
        cal: '<path d="M4 6.5h16V20H4zM4 10.5h16M8 3.5v4M16 3.5v4"/>',
        clock: '<circle cx="12" cy="12" r="8.5"/><path d="M12 7.5V12l3 2"/>',
        peso: '<path d="M8.5 20V4.5H13a4 4 0 0 1 0 8H8.5M5.5 8h13M5.5 10.5h13"/>',
        user: '<circle cx="12" cy="8" r="4"/><path d="M4.5 20.5c0-4 3.4-6.8 7.5-6.8s7.5 2.8 7.5 6.8"/>',
        users: '<circle cx="9" cy="8.5" r="3.5"/><path d="M2.5 20c0-3.6 2.9-6 6.5-6s6.5 2.4 6.5 6"/><path d="M15.5 5.2a3.5 3.5 0 0 1 0 6.6M17.5 14.3c2.3.7 4 2.6 4 5.2"/>',
        camera: '<path d="M3 8.5h4l2-3h6l2 3h4V19H3z"/><circle cx="12" cy="13.5" r="3.4"/>',
        mic: '<path d="M12 3.5a3 3 0 0 1 3 3V12a3 3 0 0 1-6 0V6.5a3 3 0 0 1 3-3zM6 11.5a6 6 0 0 0 12 0M12 17.5v3"/>',
        pin: '<path d="M12 21s6.8-6 6.8-11.2A6.8 6.8 0 0 0 5.2 9.8C5.2 15 12 21 12 21z"/><circle cx="12" cy="9.8" r="2.4"/>',
        spray: '<path d="M8 10h7v10.5H8zM9.5 10V7h4v3M13.5 7H17l1.2 2"/><path d="M19.5 5.5l1.5-1M19.8 8.5h2M19.5 11.5l1.5 1"/>',
        sprout: '<path d="M12 21v-8M12 13c0-4-3-6.5-7-6.5 0 4 3 6.5 7 6.5zM12 11c0-4 3-6.5 7-6.5 0 4-3 6.5-7 6.5z"/>',
        sack: '<path d="M8.5 6h7L14 8.6c3.3 1.6 4.8 5 4.8 8.4A3 3 0 0 1 15.8 20H8.2a3 3 0 0 1-3-3c0-3.4 1.5-6.8 4.8-8.4z"/><path d="M9.5 6l1-2h3l1 2"/>',
        link: '<path d="M10 14a4 4 0 0 0 5.7 0l3-3a4 4 0 0 0-5.7-5.7l-1 1M14 10a4 4 0 0 0-5.7 0l-3 3a4 4 0 0 0 5.7 5.7l1-1"/>',
        lock: '<path d="M6 11h12v9.5H6zM8.5 11V8a3.5 3.5 0 0 1 7 0v3"/>',
        unlock: '<path d="M6 11h12v9.5H6zM8.5 11V8a3.5 3.5 0 0 1 6.8-1.2"/>',
        key: '<circle cx="8" cy="15" r="4"/><path d="M11 12l8.5-8.5M16.5 6.5l2.5 2.5M14.5 8.5l2 2"/>',
        trash: '<path d="M4.5 7h15M9.5 7V4.5h5V7M6.5 7l1 13h9l1-13"/>',
        tag: '<path d="M3.5 12.5V4.5h8l9 9-8 8z"/><circle cx="8" cy="9" r="1.6"/>',
        mail: '<path d="M3.5 6h17v12.5h-17zM3.5 7l8.5 6 8.5-6"/>',
        doc: '<path d="M6 3h8l4 4v14H6zM14 3v4h4M9 12h6M9 16h6"/>',
        img: '<path d="M3.5 5h17v14h-17zM3.5 16l5-5 4 4 3-3 5 5"/><circle cx="15.5" cy="9" r="1.5"/>',
        search: '<circle cx="11" cy="11" r="6.2"/><path d="M20 20l-4.6-4.6"/>',
        shield: '<path d="M12 3l7 3v6c0 4.4-3 7.6-7 9-4-1.4-7-4.6-7-9V6z"/><path d="M9 12l2.2 2.2L15.5 10"/>',
        warn: '<path d="M12 4l9 16H3z"/><path d="M12 10v4.5M12 17.4v.2"/>',
        bulb: '<path d="M9 18h6M10 21h4M12 3a6 6 0 0 0-3.6 10.8c.7.5 1.1 1.3 1.1 2.2h5c0-.9.4-1.7 1.1-2.2A6 6 0 0 0 12 3z"/>',
        sync: '<path d="M19.5 12a7.5 7.5 0 0 1-13 5.1M4.5 12a7.5 7.5 0 0 1 13-5.1"/><path d="M18 3.5v4h-4M6 20.5v-4h4"/>',
        undo: '<path d="M9 7.5L4.5 12 9 16.5"/><path d="M4.5 12h10a5 5 0 0 1 0 10H12"/>',
        cart: '<path d="M3 4.5h2.5l2.2 10.5h10.6l2.2-8H6.7"/><circle cx="9" cy="19" r="1.5"/><circle cx="17" cy="19" r="1.5"/>',
        eye: '<path d="M2.5 12s3.5-6.5 9.5-6.5 9.5 6.5 9.5 6.5-3.5 6.5-9.5 6.5S2.5 12 2.5 12z"/><circle cx="12" cy="12" r="2.8"/>',
        hand: '<path d="M8 13V6.5a1.5 1.5 0 0 1 3 0V12M11 11.5v-7a1.5 1.5 0 0 1 3 0v7M14 11.5V6a1.5 1.5 0 0 1 3 0v8c0 4-2.5 7-6.5 7-2.6 0-4.2-1.4-5.5-3.5l-2.2-3.6a1.5 1.5 0 0 1 2.6-1.5L8 15"/>',
        arrow: '<path d="M5 12h14M13 6l6 6-6 6"/>',
        star: '<path d="M12 3.5l2.6 5.4 5.9.8-4.3 4.1 1 5.8L12 16.8l-5.2 2.8 1-5.8-4.3-4.1 5.9-.8z"/>',
        signal: '<path d="M5 19v-3M10 19v-6M15 19V9M20 19V5"/>',
        ruler: '<path d="M3.5 15.5l12-12 5 5-12 12z"/><path d="M7.5 11.5l2 2M10.5 8.5l2 2M13.5 5.5l2 2"/>',
        layers: '<path d="M12 4l9 4.5-9 4.5-9-4.5z"/><path d="M3 13l9 4.5 9-4.5"/>',
        news: '<path d="M4 5h13v14H6a2 2 0 0 1-2-2z"/><path d="M17 9h3v8a2 2 0 0 1-2 2M7.5 9h6M7.5 12.5h6M7.5 16h4"/>',
        folder: '<path d="M3 6.5h6l2 2h10V19H3z"/>',
        play: '<path d="M8 5.5v13l10.5-6.5z"/>',
    };
    const ic = (n, x, y, z, c, sw = 2.2) => `<g transform="translate(${x} ${y}) scale(${(z / 24).toFixed(3)})" fill="none" stroke="${c}" stroke-width="${sw}" stroke-linecap="round" stroke-linejoin="round">${I[n] || ''}</g>`;
    // An icon in a round tile.
    const tile = (n, cx, cy, r, bg, c, sw = 2.4) => ci(cx, cy, r, bg) + ic(n, cx - r * 0.62, cy - r * 0.62, r * 1.24, c, sw);

    // A pill with words, centred on cx, cy.
    const chip = (cx, cy, s, o = {}) => {
        const z = o.z || 11, icw = o.ic ? z + 5 : 0, w = Math.round(tw(s, z) + 20 + icw), h = Math.round(z + 12), x0 = -w / 2;
        return at(cx, cy, rc(x0, -h / 2, w, h, h / 2, o.bg || WHITE, o.st ? ` stroke="${o.st}" stroke-width="1.6"` : '')
            + (o.ic ? ic(o.ic, x0 + 9, -(z + 2) / 2, z + 2, o.fg || INK, 2.6) : '')
            + `<text x="${x0 + 10 + icw + (w - 20 - icw) / 2}" y="${(z * 0.36).toFixed(1)}" font-size="${z}" font-weight="800" fill="${o.fg || INK}" text-anchor="middle">${esc(s)}</text>`);
    };
    // The answer every picture ends on: one yellow pill under it, with a ring that keeps breathing.
    const res = (s, d, o = {}) => {
        const z = 12.5, w = Math.round(tw(s, z) + 52), h = 32, x0 = -w / 2;
        const pill = rc(x0, -h / 2, w, h, 16, YEL) + ci(x0 + 18, 0, 10.5, YDK) + ic(o.ic || 'check', x0 + 10.5, -7.5, 15, YEL, 3.2)
            + `<text x="${x0 + 35}" y="4.5" font-size="${z}" font-weight="800" fill="${YDK}">${esc(s)}</text>`;
        return at(160, o.y || 256, an('k-rg', { d: d + 0.5 }, rc(x0, -h / 2, w, h, 16, 'none', ` stroke="${YEL}" stroke-width="2"`)) + an('k-p', { d }, pill));
    };
    const ok = (cx, cy, r, d, c = GREEN) => an('k-p', { d }, ci(cx, cy, r, c) + ic('check', cx - r * 0.6, cy - r * 0.6, r * 1.2, WHITE, 3.4));
    const av = (cx, cy, r, c, s) => ci(cx, cy, r, c) + `<text x="${cx}" y="${(cy + r * 0.36).toFixed(1)}" font-size="${(r * 1.05).toFixed(1)}" font-weight="900" fill="${WHITE}" text-anchor="middle">${esc(s)}</text>`;
    const bars = (x, y, ws, gap = 9, c = LINE, h = 5) => ws.map((w, i) => rc(x, y + i * gap, w, h, h / 2, c)).join('');
    const star = (cx, cy, r, f) => {
        let d = '';
        for (let i = 0; i < 10; i++) {
            const a = -Math.PI / 2 + i * Math.PI / 5, rr2 = i % 2 ? r * 0.45 : r;
            d += (i ? 'L' : 'M') + (cx + rr2 * Math.cos(a)).toFixed(1) + ' ' + (cy + rr2 * Math.sin(a)).toFixed(1);
        }
        return pth(d + 'Z', f);
    };
    const coin = (cx, cy, r) => ci(cx, cy + 2, r, '#b8860b') + ci(cx, cy, r, YEL) + ci(cx, cy, r * 0.72, 'none', ` stroke="#d9a400" stroke-width="1.5"`)
        + `<text x="${cx}" y="${(cy + r * 0.4).toFixed(1)}" font-size="${(r * 1.1).toFixed(1)}" font-weight="900" fill="${YDK}" text-anchor="middle">₱</text>`;
    const sunF = (cx, cy, r) => {
        let o = '';
        for (let i = 0; i < 8; i++) {
            const a = i * Math.PI / 4;
            o += ln((cx + Math.cos(a) * r * 1.35).toFixed(1), (cy + Math.sin(a) * r * 1.35).toFixed(1), (cx + Math.cos(a) * r * 1.75).toFixed(1), (cy + Math.sin(a) * r * 1.75).toFixed(1), YEL, r * 0.22);
        }
        return o + ci(cx, cy, r, YEL);
    };
    // A cloud on a 48 x 28 box, its top left at x, y.
    const cloudF = (x, y, s, f = WHITE, ex = '') => `<path transform="translate(${x} ${y}) scale(${s})" d="M11 28h26a9.5 9.5 0 0 0 1.2-18.9A13 13 0 0 0 13.4 6.6 10.8 10.8 0 0 0 11 28z" fill="${f}"${ex}/>`;
    // A rice clump standing on x, y, h tall.
    const rice = (x, y, h, c = LEAF, gold = false) => {
        const b = [[-0.55, 0.85], [-0.28, 1], [0, 1.05], [0.3, 0.98], [0.58, 0.82]];
        let o = b.map(([dx, k]) => stk(`M${x} ${y}Q${(x + dx * h * 0.15).toFixed(1)} ${(y - h * k * 0.55).toFixed(1)} ${(x + dx * h * 0.6).toFixed(1)} ${(y - h * k).toFixed(1)}`, c, Math.max(2, h * 0.07))).join('');
        if (gold) o += [-0.28, 0, 0.3].map((dx) => stk(`M${(x + dx * h * 0.45).toFixed(1)} ${(y - h * 0.8).toFixed(1)}q${(dx * h * 0.5 + 4).toFixed(1)} ${(-h * 0.12).toFixed(1)} ${(dx * h * 0.55 + 8).toFixed(1)} ${(h * 0.12).toFixed(1)}`, '#e2b33c', Math.max(2.4, h * 0.08))).join('');
        return o;
    };
    // A broad leaf lying along the x axis from 0 to len.
    const leafPath = (len, wd) => `M0 0C${len * 0.2} ${-wd} ${len * 0.72} ${-wd} ${len} 0C${len * 0.72} ${wd} ${len * 0.2} ${wd} 0 0Z`;
    const broadLeaf = (len, wd, f = '#6fb548', vein = '#4f8f33') => {
        let o = pth(leafPath(len, wd), f) + ln(len * 0.03, 0, len * 0.95, 0, vein, 2);
        for (let i = 1; i < 5; i++) {
            const x = len * i / 5.4;
            o += ln(x, 0, x + len * 0.1, -wd * 0.55, vein, 1.4) + ln(x, 0, x + len * 0.1, wd * 0.55, vein, 1.4);
        }
        return o;
    };
    const crop = (k, cx, cy, r) => {
        const s = (r / 17).toFixed(3);
        const g = (inner) => `<g transform="translate(${cx} ${cy}) scale(${s})">${inner}</g>`;
        let o = ci(cx, cy, r, '#f1f6ea');
        if (k === 'rice') o += g(rice(0, 11, 22, '#6aa83c', true));
        if (k === 'corn') {
            let d = '';
            for (let yy = -7; yy <= 7; yy += 3.5) for (let xx = -3; xx <= 3; xx += 3) d += ci(xx, yy, 1.1, '#d9a400');
            o += g(`<ellipse cx="0" cy="0" rx="6.4" ry="11" fill="${YEL}"/>` + d + stk('M-6 12C-10 3-9-3-5-9', '#4f9d33', 3.2) + stk('M6 12C10 3 9-3 5-9', '#4f9d33', 3.2));
        }
        if (k === 'tomato') o += g(ci(0, 2.5, 10.5, RED) + ci(-3.5, -1, 2.6, 'rgba(255,255,255,.45)') + pth('M0-8.5l2.6-3 .9 4 4.2 1-4.2 1.8L0-3.4l-3.5-1.3-4.2-1.8 4.2-1 .9-4z', '#3f8f3a'));
        if (k === 'onion') o += g(pth('M0-11C3 -6 9-3 9 3a9 9 0 0 1-18 0c0-6 6-9 9-14z', '#b0558a') + stk('M0-11v-3', '#4f9d33', 2.4));
        return o;
    };
    const sack = (x, y, w, h, c, s, sc = WHITE) => pth(`M${x + w * 0.22} ${y}h${w * 0.56}l${-w * 0.1} ${h * 0.16}c${w * 0.34} ${h * 0.12} ${w * 0.38} ${h * 0.5} ${w * 0.38} ${h * 0.66}a${w * 0.14} ${h * 0.14} 0 0 1 ${-w * 0.14} ${h * 0.18}H${x + w * 0.14}a${w * 0.14} ${h * 0.14} 0 0 1 ${-w * 0.14} ${-h * 0.18}c0 ${-h * 0.16} ${w * 0.04} ${-h * 0.54} ${w * 0.38} ${-h * 0.66}Z`, c)
        + (s ? `<text x="${x + w / 2}" y="${y + h * 0.7}" font-size="${(w * 0.3).toFixed(1)}" font-weight="900" fill="${sc}" text-anchor="middle">${esc(s)}</text>` : '');
    // A photo of a field: sky, hills, rows; v changes the light.
    const photo = (x, y, w, h, v = 0) => {
        const sky = ['#9fd3f5', '#f7c873', '#bfe3c6', '#cfe7f7', '#f4a86b', '#a8d8ef'][v % 6];
        const land = ['#5fae3e', '#7a9a3a', '#4f9d33', '#6fb548', '#8a8f3a', '#3f8f3a'][v % 6];
        let o = rc(x, y, w, h, 6, sky) + pth(`M${x} ${y + h * 0.62}Q${x + w * 0.3} ${y + h * 0.42} ${x + w * 0.62} ${y + h * 0.56}T${x + w} ${y + h * 0.5}V${y + h - 6}a6 6 0 0 1-6 6H${x + 6}a6 6 0 0 1-6-6Z`, land);
        for (let i = 1; i < 4; i++) o += ln(x + w * 0.5, y + h * 0.6, x + w * (i / 4) - w * 0.25 + (i - 2) * w * 0.2, y + h - 2, 'rgba(255,255,255,.28)', 1.2);
        if (v % 2 === 0) o += ci(x + w * 0.78, y + h * 0.24, h * 0.1, '#fff7c2');
        return o;
    };
    const bottle = (x, y, c) => rc(x + 13, y, 14, 8, 3, '#3a3a3a') + rc(x + 15, y + 7, 10, 7, 2, c) + rc(x, y + 13, 40, 54, 10, c) + rc(x + 6, y + 26, 28, 22, 4, 'rgba(255,255,255,.85)') + rc(x + 10, y + 31, 20, 3, 1.5, c) + rc(x + 10, y + 38, 14, 3, 1.5, LINE);
    const cursor = (c, name) => pth('M0 0L0 17L4.6 12.8L8.2 20L11 18.8L7.4 11.6L13.4 11.4Z', c, ` stroke="${WHITE}" stroke-width="1.5" stroke-linejoin="round"`)
        + rc(12, 16, name.length * 7 + 12, 17, 8.5, c) + `<text x="${18}" y="${28.5}" font-size="10.5" font-weight="800" fill="${WHITE}">${esc(name)}</text>`;

    /* ---------- the pictures ---------- */
    const SC = {};

    SC.when = { h: LEAF, f: () => {
        let o = card(34, 12, 252, 216) + ic('cal', 50, 25, 18, GREEN, 2.4) + tx(74, 40, 'June', { z: 15, w: 800 });
        o += at(0, 0, an('k-fl', {}, cloudF(224, 18, 0.82, '#cfe5fa') + [234, 246, 258].map((x, i) => an('k-fall', { d: i * 0.35 }, ln(x, 46, x - 2, 52, BLUE, 2.2))).join('')));
        'SMTWTFS'.split('').forEach((d, i) => { o += tx(64 + i * 32, 66, d, { z: 10, c: MUTE, a: 'middle' }); });
        let g = '';
        for (let r = 0; r < 4; r++) for (let c = 0; c < 7; c++) {
            const n = r * 7 + c + 1, x = 50 + c * 32, y = 76 + r * 34;
            const f = r === 0 && c >= 2 ? '#dbeafb' : r === 3 && c >= 1 && c <= 5 ? '#fde2dc' : SOFT;
            g += an('k-p', { d: 0.2 + (r * 7 + c) * 0.022 }, rc(x, y, 28, 28, 7, f) + tx(x + 14, y + 18, n, { z: 10.5, a: 'middle', c: r === 0 && c >= 2 ? BLUE : r === 3 && c >= 1 && c <= 5 ? RED : INK }));
        }
        o += g + an('k-sweep', { d: 0.9, t: 1.4, ty: 102 }, rc(46, 74, 228, 32, 9, 'rgba(245,197,24,.22)', ` stroke="${YEL}" stroke-width="2"`));
        for (let c = 0; c < 7; c++) o += an('k-p', { d: 2.25 + c * 0.06 }, rc(50 + c * 32, 110, 28, 28, 7, GREEN) + tx(64 + c * 32, 128, 8 + c, { z: 10.5, a: 'middle', c: WHITE, w: 800 }));
        o += drw(rr(45, 105, 230, 38, 10), YEL, 3, { d: 2.2, t: 0.8 });
        o += ci(58, 217, 4, BLUE) + tx(66, 220.5, 'Heavy rain', { z: 9.5, c: MUTE }) + ci(140, 217, 4, RED) + tx(148, 220.5, 'Typhoon risk', { z: 9.5, c: MUTE });
        return o + res('Best week: June 8 to 14', 2.9);
    } };

    SC.what = { h: YEL, f: () => {
        const rows = [['rice', 'Rice', '₱72,000 profit a ha', 92], ['corn', 'Corn', '₱51,000 profit a ha', 78], ['tomato', 'Tomato', '₱38,000 profit a ha', 61]];
        let o = tx(160, 26, 'Best crops for your farm', { z: 11.5, c: DIM, a: 'middle' });
        rows.forEach(([k, name, sub, sc], i) => {
            const y = 40 + i * 62, top = i === 0;
            let c = card(30, y, 260, 52, { ex: top ? ` stroke="${YEL}" stroke-width="3"` : '' }) + crop(k, 57, y + 26, 18)
                + tx(84, y + 23, name, { z: 14, w: 800 }) + tx(84, y + 39, sub, { z: 10, c: MUTE })
                + num(278, y + 25, sc, { suf: '%', z: 15, a: 'end', d: 1.1 + i * 0.2, c: top ? GREEN : INK })
                + rc(208, y + 33, 70, 7, 3.5, SOFT) + `<rect x="208" y="${y + 33}" width="${(70 * sc / 100).toFixed(1)}" height="7" rx="3.5" fill="${top ? GREEN : LEAF}" class="k-gx"${sty({ d: 1.1 + i * 0.2 })}/>`;
            o += an('k-mv', { d: 0.3 + i * 0.22, fx: 46 }, c);
        });
        o += an('k-p', { d: 2.1 }, ci(288, 40, 14, YEL) + star(288, 40, 8.5, YDK));
        return o + res('Rice pays best on your farm', 2.5);
    } };

    SC.npk = { h: '#9ad16b', f: () => {
        let o = card(40, 10, 240, 218) + tx(58, 36, 'Yield it can feed', { z: 11, c: MUTE }) + num(262, 38, 10, { suf: ' t/ha', z: 17, a: 'end', d: 1.5, c: GREEN });
        [['N', GREEN, 0.9, '120 kg'], ['P', ORG, 0.83, '40 kg'], ['K', PUR, 0.86, '60 kg']].forEach(([l, c, v, kg], i) => {
            const cx = 96 + i * 64, top = 56, h = 122;
            o += rc(cx - 20, top, 40, h, 14, SOFT) + `<rect x="${cx - 20}" y="${(top + h * (1 - v)).toFixed(1)}" width="40" height="${(h * v).toFixed(1)}" rx="14" fill="${c}" class="k-gy"${sty({ d: 0.4 + i * 0.25, t: 1.3 })}/>`;
            o += [0, 1].map((b) => an('k-bub', { d: 1.6 + i * 0.3 + b * 0.9 }, ci(cx - 6 + b * 11, top + h - 12, 2.6, 'rgba(255,255,255,.7)'))).join('');
            o += tx(cx, 198, l, { z: 16, w: 900, c, a: 'middle' }) + tx(cx, 214, kg, { z: 10, c: MUTE, a: 'middle' });
        });
        o += an('k-f', { d: 1.7 }, ln(66, 77, 238, 77, YDK, 1.6, ' stroke-dasharray="5 4" opacity=".55"') + tx(244, 81, 'Need', { z: 9.5, c: MUTE, w: 800 }));
        return o + res('Feeds a 10 ton harvest', 2.6);
    } };

    SC.pestFinder = { h: ORG, f: () => {
        let lf = broadLeaf(170, 46, '#7cbf4f', '#4f8f33');
        [[48, -8, 7], [84, 12, 6], [112, -14, 5.5], [128, 8, 4.5]].forEach(([x, y, r], i) => { lf += an('k-p', { d: 0.4 + i * 0.12 }, `<ellipse cx="${x}" cy="${y}" rx="${r}" ry="${r * 0.75}" fill="#14210c" stroke="#d6b25e" stroke-width="2"/>`); });
        lf += an('k-sh', { tx: 34, ty: -6, t: 2.6 }, [0, 1, 2, 3].map((i) => ci(64 + i * 7, -24 + (i % 2) * 2, 4.2, '#c5e88f')).join('') + ci(92, -23, 4.6, '#3c5a1e'));
        let o = at(16, 112, lf, ' rotate(-14)');
        o += an('k-sh', { tx: 72, ty: 18, t: 2.4, d: 0.3 }, at(66, 64, ci(0, 0, 22, 'rgba(255,255,255,.18)', ` stroke="${WHITE}" stroke-width="4"`) + ln(16, 16, 30, 30, WHITE, 6)));
        o += an('k-p', { d: 0.8 }, chip(252, 50, 'Rolled leaves', { bg: GREEN, fg: WHITE, ic: 'check', z: 10.5 }));
        o += an('k-p', { d: 1.15 }, chip(252, 80, 'White streaks', { bg: GREEN, fg: WHITE, ic: 'check', z: 10.5 }));
        o += an('k-u', { d: 1.8 }, card(28, 168, 264, 58) + tile('bug', 58, 197, 18, '#fde8d6', ORG, 2.2) + tx(86, 193, 'Rice leaf folder', { z: 14, w: 800 }) + tx(86, 210, 'What controls it, and when', { z: 10.5, c: MUTE }) + chip(256, 197, '94%', { bg: '#e6f4dc', fg: GREEN, z: 11 }));
        return o + res('Pest named, control ready', 2.5);
    } };

    SC.satellite = { h: SKY, f: () => {
        const weak = { '5,1': 1, '6,1': 1, '5,2': 1, '6,2': 1, '7,2': 1, '6,3': 1 };
        const G = ['#3f8f3a', '#4f9d33', '#5fae3e', '#6fb548', '#7cc35a'];
        let o = rc(36, 44, 248, 158, 14, '#1b2e15', ' stroke="rgba(255,255,255,.18)"');
        for (let r = 0; r < 5; r++) for (let c = 0; c < 8; c++) {
            const x = 42 + c * 29.6, y = 50 + r * 29.6, f = G[(r * 3 + c * 7) % 5];
            o += an('k-f', { d: 0.5 + r * 0.26, t: 0.4 }, rc(x.toFixed(1), y.toFixed(1), 26.5, 26.5, 5, f));
            if (weak[c + ',' + r]) o += an('k-f', { d: 2.2 + c * 0.05, t: 0.5 }, rc(x.toFixed(1), y.toFixed(1), 26.5, 26.5, 5, (c + r) % 2 ? ORG : '#e9b949'));
        }
        o += an('k-sweep', { d: 0.4, t: 1.6, ty: 150 }, rc(36, 42, 248, 12, 6, 'rgba(91,179,240,.55)') + ln(36, 48, 284, 48, WHITE, 2));
        o += an('k-sh', { tx: 150, t: 7, d: 0.2 }, cloudF(30, 120, 1.25, 'rgba(255,255,255,.5)'));
        o += drw(rr(187, 77, 92, 92, 10), YEL, 3, { d: 2.5, t: 0.8 });
        o += an('k-dn', { d: 2.8 }, at(222, 86, an('k-rc', { d: 3.2 }, ci(0, 0, 10, 'none', ` stroke="${YEL}" stroke-width="2.5"`)) + pth('M0 0s9.5-8.4 9.5-15.6A9.5 9.5 0 0 0-9.5-15.6C-9.5-8.4 0 0 0 0z', RED) + ci(0, -15.5, 3.6, WHITE)));
        o += an('k-fl', {}, at(254, 14, rc(-7, -7, 14, 14, 3, '#d7dde5') + rc(-27, -4, 18, 8, 1.5, BLUE) + rc(9, -4, 18, 8, 1.5, BLUE) + ln(0, 7, 0, 12, '#d7dde5', 2)));
        o += an('k-f', { d: 0.3 }, ln(254, 30, 230, 44, 'rgba(91,179,240,.8)', 2, ' stroke-dasharray="3 4"') + ln(254, 30, 278, 44, 'rgba(91,179,240,.8)', 2, ' stroke-dasharray="3 4"'));
        o += tx(36, 30, 'Lot 2 from space', { z: 11.5, c: DIM, w: 800 });
        return o + res('Weak spot found early', 3.0);
    } };

    SC.heatMap = { h: RED, f: () => {
        let o = card(22, 12, 276, 220) + tx(38, 38, 'Hours this week', { z: 12.5, w: 800 });
        o += at(270, 30, an('k-tn', { t: 12 }, sunF(0, 0, 7)));
        const C = ['#5fae3e', '#9ad16b', '#f5c518', ORG, RED];
        ['Mon', 'Tue', 'Wed', 'Thu', 'Fri'].forEach((d, r) => {
            o += tx(38, 70 + r * 28, d, { z: 10.5, c: MUTE, w: 800 });
            for (let c = 0; c < 12; c++) {
                const v = Math.min(4, [0, 0, 1, 2, 3, 3, 4, 4, 3, 2, 2, 1][c] + ((c >= 5 && c <= 8 && (r === 1 || r === 3)) ? 1 : 0));
                o += an('k-p', { d: 0.25 + c * 0.06 + r * 0.02 }, rc((72 + c * 18).toFixed(1), 54 + r * 28, 15.5, 22, 4, C[v]));
            }
        });
        [['12 PM', 6], ['5 PM', 11]].forEach(([s, c]) => { o += tx(80 + c * 18, 214, s, { z: 9.5, c: MUTE, a: 'middle', w: 800 }); });
        o += drw(rr(68, 50, 60, 144, 8), YEL, 3, { d: 1.6, t: 0.9 });
        o += an('k-p', { d: 2.1 }, chip(98, 211, '6 to 9 AM', { bg: YEL, fg: YDK, z: 9.5, ic: 'spray' }));
        return o + res('Spray from 6 to 9 AM', 2.5);
    } };

    SC.market = { h: YEL, f: () => {
        const P = [18, 17.5, 18.5, 19.5, 20.5, 22, 23, 24.5, 23, 20, 17, 17.5];
        const X = (i) => 48 + i * 20.6, Y = (p) => 196 - (p - 15) * 12.4;
        const line = P.map((p, i) => (i ? 'L' : 'M') + X(i).toFixed(1) + ' ' + Y(p).toFixed(1)).join('');
        let o = card(22, 12, 276, 220) + tx(38, 36, 'Palay price', { z: 13, w: 800 }) + tx(282, 36, '₱ a kilo', { z: 10, c: MUTE, a: 'end' });
        [80, 120, 160].forEach((y) => { o += ln(40, y, 284, y, '#edf1e8', 1); });
        o += '<defs><linearGradient id="hsMk" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#f5c518" stop-opacity=".45"/><stop offset="1" stop-color="#f5c518" stop-opacity="0"/></linearGradient></defs>';
        o += an('k-f', { d: 1.3, t: 0.8 }, pth(line + `L${X(11)} 198L${X(0)} 198Z`, 'url(#hsMk)'));
        o += drw(line, '#d9a400', 3.4, { d: 0.3, t: 1.6 });
        o += an('k-f', { d: 1.8 }, ln(X(7), Y(24.5) + 8, X(7), 198, '#d9a400', 1.6, ' stroke-dasharray="4 4"'));
        o += an('k-rc', { d: 2.3 }, ci(X(7), Y(24.5), 8, 'none', ` stroke="${YEL}" stroke-width="3"`));
        o += an('k-p', { d: 1.9 }, ci(X(7), Y(24.5), 6.5, YEL, ` stroke="${WHITE}" stroke-width="2.5"`));
        o += an('k-p', { d: 2.1 }, chip(X(7), 58, '₱24.50 a kilo', { bg: YEL, fg: YDK, z: 11 }));
        'JFMAMJJASOND'.split('').forEach((m, i) => { o += tx(X(i), 216, m, { z: 10, c: i === 7 ? '#b38900' : MUTE, a: 'middle', w: i === 7 ? 900 : 700 }); });
        return o + res('Sell in August, earn more', 2.5);
    } };

    SC.chat = { h: LEAF, f: () => {
        let o = glass(24, 6, 272, 226, 18);
        o += an('k-f', { d: 0.1 }, av(50, 30, 13, '#2c4a1f', 'A') + ci(50, 30, 13, 'none', ` stroke="${YEL}" stroke-width="2"`) + tx(71, 27, 'Anee', { z: 12.5, c: WHITE, w: 800 }) + tx(71, 41, 'Smart farm technician', { z: 9.5, c: DIM }) + ci(271, 30, 4, '#6fdc6f') + tx(262, 33.5, 'Online', { z: 9.5, c: DIM, a: 'end' }));
        o += ln(24, 52, 296, 52, 'rgba(255,255,255,.12)', 1);
        let me = rc(146, 62, 136, 64, 14, '#d9f2c4') + rc(154, 70, 54, 48, 8, '#a9d47e');
        me += at(156, 98, broadLeaf(50, 13, '#5fae3e', '#3f7f2b'), ' rotate(-24)');
        me += [[172, 88], [186, 82], [178, 100]].map(([x, y]) => `<ellipse cx="${x}" cy="${y}" rx="3.6" ry="2.2" fill="#8a5a2b" stroke="#e8d9a0" stroke-width="1"/>`).join('');
        me += an('k-sweep', { d: 0.9, t: 1, ty: 40 }, rc(154, 70, 54, 6, 3, 'rgba(91,179,240,.7)'));
        me += tx(216, 92, 'Ano po', { z: 12.5, w: 800 }) + tx(216, 108, 'ito?', { z: 12.5, w: 800 });
        o += an('k-mv', { d: 0.3, fx: 30 }, me);
        o += an('k-tmp', { d: 1.0, t: 1.3 }, rc(40, 136, 58, 28, 14, WHITE) + [0, 1, 2].map((i) => an('k-bl', { d: i * 0.18 }, ci(57 + i * 12, 150, 3.6, MUTE))).join(''));
        o += an('k-u', { d: 2.2 }, rc(38, 136, 226, 88, 14, WHITE) + tx(52, 157, 'Mukhang leaf blast po ito.', { z: 12.5, w: 800 })
            + an('k-f', { d: 2.6 }, ic('check', 50, 168, 15, GREEN, 3) + tx(70, 180, 'Spray in the early morning', { z: 11 }))
            + an('k-f', { d: 2.9 }, ic('check', 50, 190, 15, GREEN, 3) + tx(70, 202, 'Hold the extra urea for now', { z: 11 })));
        return o + res('Tagalog or English, any hour', 3.2);
    } };

    SC.globalLots = { h: '#9ad16b', f: () => {
        let o = glass(24, 10, 272, 170);
        for (let x = 48; x < 296; x += 24) o += ln(x, 11, x, 179, 'rgba(255,255,255,.05)', 1);
        for (let y = 34; y < 180; y += 24) o += ln(25, y, 295, y, 'rgba(255,255,255,.05)', 1);
        const P = [[70, 50], [204, 34], [244, 128], [96, 154]], d = 'M' + P.map((p) => p.join(' ')).join('L') + 'Z';
        o += an('k-f', { d: 1.3 }, pth(d, 'rgba(124,195,90,.42)'));
        o += drw(d, YEL, 3, { d: 0.3, t: 1.2 });
        P.forEach(([x, y], i) => { o += an('k-p', { d: 0.3 + i * 0.28 }, ci(x, y, 5.5, WHITE, ` stroke="${GREEN}" stroke-width="2.5"`)); });
        o += an('k-p', { d: 1.5 }, tx(154, 100, 'Lot 1', { z: 16, w: 900, c: WHITE, a: 'middle' }));
        o += an('k-p', { d: 1.7 }, chip(64, 202, '2.5 ha', { ic: 'ruler', z: 10.5 }));
        o += an('k-p', { d: 1.9 }, chip(152, 202, 'Clay loam', { ic: 'layers', z: 10.5 }));
        o += an('k-p', { d: 2.1 }, chip(249, 202, 'Irrigated', { ic: 'drop', z: 10.5, fg: BLUE }));
        return o + res('Saved once, read by every tool', 2.5);
    } };

    SC.variety = { h: LEAF, f: () => {
        let o = '';
        [['A', 8.8, '118 days', 1], ['B', 10, '110 days', 3], ['C', 9.3, '125 days', 2]].forEach(([n, y, dd, sh], i) => {
            const x = 22 + i * 94, cx = x + 44, win = i === 1, top = win ? 20 : 32;
            let c = card(x, top, 88, 178, { ex: win ? ` stroke="${YEL}" stroke-width="3"` : '' }) + tx(cx, top + 24, 'Variety ' + n, { z: 11.5, w: 800, a: 'middle' });
            c += num(cx, top + 60, y, { f: Number.isInteger(y) ? 0 : 1, suf: ' t', z: 21, w: 900, a: 'middle', d: 0.8 + i * 0.15, c: win ? GREEN : INK }) + tx(cx, top + 76, 'yield a ha', { z: 9.5, c: MUTE, a: 'middle' });
            c += ln(x + 12, top + 90, x + 76, top + 90, LINE, 1.5) + tx(cx, top + 108, 'Ready in', { z: 9.5, c: MUTE, a: 'middle' }) + tx(cx, top + 125, dd, { z: 12.5, w: 800, a: 'middle' });
            c += tx(cx, top + 148, 'Resists', { z: 9.5, c: MUTE, a: 'middle' });
            for (let s = 0; s < 3; s++) c += an('k-p', { d: 1.4 + i * 0.1 + s * 0.1 }, ic('shield', cx - 27 + s * 18, top + 152, 18, s < sh ? GREEN : LINE, 2.4));
            o += an('k-mv', { d: 0.2 + i * 0.18, fy: 30 }, c);
        });
        o += an('k-p', { d: 2.1 }, ci(200, 22, 14, YEL) + star(200, 22, 8.5, YDK));
        return o + res('Variety B wins for your area', 2.4);
    } };

    SC.varietyFinder = { h: SKY, f: () => {
        let o = '';
        [['Early', 67], ['High yield', 141], ['Resists blast', 236]].forEach(([s, cx], i) => {
            o += chip(cx, 22, s, { bg: 'rgba(255,255,255,.08)', st: 'rgba(255,255,255,.4)', fg: WHITE, z: 10.5 });
            o += an('k-p', { d: 0.4 + i * 0.3 }, chip(cx, 22, s, { bg: GREEN, fg: WHITE, z: 10.5 }));
        });
        o += card(26, 44, 268, 182);
        [['A', 105, 10, 1], ['B', 122, 9.4, 0], ['C', 108, 10, 1], ['D', 98, 8.1, 0], ['E', 110, 10, 1]].forEach(([n, dd, y, fit], r) => {
            const yy = 52 + r * 34;
            let row = tile('sprout', 50, yy + 14, 11, '#e9f4df', GREEN, 2.6) + tx(70, yy + 18, 'Variety ' + n, { z: 12, w: 800 }) + tx(160, yy + 18, dd + ' days', { z: 10.5, c: MUTE }) + tx(214, yy + 18, y + ' t/ha', { z: 10.5, c: MUTE });
            if (r < 4) row += ln(40, yy + 31, 280, yy + 31, '#eef2ea', 1);
            o += fit ? an('k-f', { d: 0.3 + r * 0.1 }, row) + ok(268, yy + 14, 9, 1.9 + r * 0.08) : an('k-f', { d: 0.3 + r * 0.1 }, an('k-dim', { d: 1.5, o: 0.28 }, row));
        });
        return o + res('3 varieties fit your farm', 2.4);
    } };

    SC.maps = { h: SKY, f: () => {
        let o = rc(18, 8, 284, 218, 16, '#2b4422');
        [[30, 20, 90, 60, '#36552a'], [130, 16, 70, 40, '#3e5f2e'], [214, 18, 80, 70, '#33502a'], [26, 150, 80, 66, '#3c5c2c'], [236, 150, 58, 68, '#36552a']].forEach(([x, y, w, h, f]) => { o += rc(x, y, w, h, 6, f); });
        o += stk('M18 186C90 176 190 204 302 182', '#c8b98f', 7) + stk('M120 8C126 60 112 120 140 226', '#4aa3df', 3.2);
        const P = [[86, 52], [216, 40], [250, 148], [104, 172]];
        o += an('k-f', { d: 1.9 }, pth('M' + P.map((p) => p.join(' ')).join('L') + 'Z', 'rgba(245,197,24,.26)'));
        P.forEach((p, i) => {
            const q = P[(i + 1) % 4];
            o += drw(`M${p[0]} ${p[1]}L${q[0]} ${q[1]}`, YEL, 3, { d: 0.5 + i * 0.32, t: 0.35 });
            o += an('k-p', { d: 0.3 + i * 0.32 }, ci(p[0], p[1], 5.5, WHITE, ` stroke="${YEL}" stroke-width="2.5"`));
        });
        o += an('k-p', { d: 2.0 }, chip(151, 37, '142 m', { bg: 'rgba(8,14,5,.78)', fg: WHITE, z: 9.5 }) + chip(258, 92, '128 m', { bg: 'rgba(8,14,5,.78)', fg: WHITE, z: 9.5 }));
        o += an('k-p', { d: 2.0 }, rc(124, 92, 86, 30, 15, WHITE) + num(167, 112, 1.84, { f: 2, suf: ' ha', z: 14, w: 900, a: 'middle', d: 2.0 }));
        o += an('k-dn', { d: 2.5 }, at(262, 176, pth('M0 0s9-8 9-15A9 9 0 0 0-9-15C-9-8 0 0 0 0z', BLUE) + ic('drop', -5, -21, 10, WHITE, 3)) + chip(262, 196, 'Pump', { z: 9.5 }));
        o += an('k-dn', { d: 2.75 }, at(150, 150, pth('M0 0s9-8 9-15A9 9 0 0 0-9-15C-9-8 0 0 0 0z', ORG) + ci(0, -15, 3.4, WHITE)) + chip(150, 168, 'Low spot', { z: 9.5 }));
        return o + res('Area and sides, measured', 2.9);
    } };

    SC.draw = { h: PUR, f: () => {
        let o = card(24, 8, 272, 224, { f: '#fbfcf9' });
        [PUR, ORG, BLUE, GREEN].forEach((c, i) => { o += ci(42, 34 + i * 22, 7, c); });
        o += drw('M74 44L252 38L258 160L70 166Z', INK, 2.6, { d: 0.2, t: 1.3 });
        for (let i = 0; i < 5; i++) o += drw(`M${88} ${62 + i * 22}L${238} ${58 + i * 22}`, LEAF, 4, { d: 1.2 + i * 0.12, t: 0.5 });
        o += drw('M64 198C100 186 120 210 160 198S220 184 246 196', BLUE, 3.2, { d: 2.0, t: 0.9 }) + drw('M236 188L247 196L236 205', BLUE, 3.2, { d: 2.8, t: 0.25 });
        o += an('k-f', { d: 2.6 }, tx(150, 222, 'water flow', { z: 10.5, c: BLUE, w: 800, a: 'middle' }));
        o += drw('M232 92m-13 0a13 13 0 1 0 26 0a13 13 0 1 0-26 0', RED, 3, { d: 2.5, t: 0.6 }) + an('k-f', { d: 2.9 }, tx(232, 124, 'pump', { z: 10.5, c: RED, w: 800, a: 'middle' }));
        o += an('k-sh', { tx: -44, ty: 34, t: 3.4 }, at(178, 74, cursor(PUR, 'Ana')));
        o += an('k-sh', { tx: 54, ty: -26, t: 2.8, d: 0.6 }, at(110, 150, cursor(ORG, 'Ben')));
        return o + res('Everyone follows one plan', 3.0);
    } };

    SC.stash = { h: ORG, f: () => {
        let o = rc(46, 10, 228, 32, 16, WHITE) + ic('search', 58, 16, 20, MUTE, 2.4) + tx(84, 31, 'rice yield', { z: 12.5, w: 700 });
        o += an('k-wipe', { d: 0.3, t: 1.1 }, rc(82, 16, 110, 20, 2, WHITE)) + an('k-bl', { d: 1.4 }, ln(157, 18, 157, 34, GREEN, 2));
        const cover = (c, v) => card(-42, -58, 84, 116, { r: 8 }) + rc(-42, -58, 84, 28, 8, c) + rc(-42, -38, 84, 8, 0, c) + rc(-32, -48, 46, 6, 3, 'rgba(255,255,255,.9)') + rc(-32, -38, 30, 4, 2, 'rgba(255,255,255,.6)')
            + photo(-34, -22, 68, 44, v) + bars(-32, 30, [56, 40], 9, LINE, 4.5);
        [[104, 146, -12, BLUE, 1], [216, 146, 12, PUR, 2], [160, 134, 0, ORG, 0]].forEach(([x, y, r, c, v], i) => {
            o += at(x, y, an('k-mv', { d: 0.6 + i * 0.22, fy: 50 }, an(i === 2 ? 'k-fl' : '', { d: 1.6 }, cover(c, v))), ` rotate(${r})`);
        });
        return o + res('Partner guides, searchable', 2.3);
    } };

    SC.protocol = { h: LEAF, f: () => {
        let o = card(24, 8, 272, 224) + tx(42, 33, 'Season plan', { z: 12.5, w: 800 }) + tx(280, 33, 'days after sowing', { z: 9.5, c: MUTE, a: 'end' });
        o += drw('M84 48V216', LINE, 3, { d: 0.2, t: 0.9 });
        [['Day 0', 'Basal fertilizer', '4 bags', GREEN, 'sack'], ['Day 14', 'Weed control', '1 liter', ORG, 'spray'], ['Day 25', 'Urea topdress', '2 bags', GREEN, 'sack'],
            ['Day 40', 'Scout for pests', 'walk it', RED, 'bug'], ['Day 55', 'Potash', '1 bag', PUR, 'sack']].forEach(([d, t, r, c, i2], i) => {
            const y = 58 + i * 38;
            o += an('k-f', { d: 0.5 + i * 0.3 }, tx(72, y + 4, d, { z: 10, c: MUTE, w: 800, a: 'end' }));
            o += an('k-p', { d: 0.5 + i * 0.3 }, ci(84, y, 6, c, ` stroke="${WHITE}" stroke-width="2"`));
            o += an('k-mv', { d: 0.55 + i * 0.3, fx: 34 }, rc(98, y - 14, 184, 28, 9, SOFT) + ic(i2, 105, y - 8, 16, c, 2.4) + tx(127, y + 4, t, { z: 11, w: 800 }) + tx(274, y + 4, r, { z: 9.5, c: MUTE, a: 'end' }));
        });
        return o + res('Every task on its day', 2.3);
    } };

    SC.inventory = { h: YEL, f: () => {
        let o = card(24, 10, 272, 206) + tx(42, 36, 'Your plan against your shed', { z: 12, w: 800 });
        o += rc(42, 46, 10, 10, 3, GREEN) + tx(57, 55, 'In the shed', { z: 9.5, c: MUTE }) + rc(130, 46, 10, 10, 3, YEL) + tx(145, 55, 'To buy', { z: 9.5, c: MUTE });
        [['Urea', 5, 8, 'bags'], ['Complete', 6, 6, 'bags'], ['Spray', 1, 4, 'liters']].forEach(([n, have, need, u], i) => {
            const y = 88 + i * 44, s = have / need, W = 160;
            o += tx(42, y + 5, n, { z: 12, w: 800 }) + rc(118, y - 7, W, 14, 7, SOFT);
            o += `<rect x="118" y="${y - 7}" width="${(W * s).toFixed(1)}" height="14" rx="7" fill="${GREEN}" class="k-gx"${sty({ d: 0.4 + i * 0.2 })}/>`;
            if (s < 1) {
                o += `<rect x="${(118 + W * s - 6).toFixed(1)}" y="${y - 7}" width="${(W * (1 - s) + 6).toFixed(1)}" height="14" rx="7" fill="${YEL}" class="k-gx"${sty({ d: 1.4 + i * 0.25 })}/>`;
                o += an('k-p', { d: 1.7 + i * 0.25 }, tx(278, y + 24, 'Buy ' + (need - have) + ' ' + u, { z: 10.5, c: '#a37c00', w: 900, a: 'end' }));
            } else o += an('k-p', { d: 1.6 }, tx(278, y + 24, 'Enough', { z: 10.5, c: GREEN, w: 900, a: 'end' }));
            o += tx(118, y + 24, have + ' of ' + need + ' ' + u, { z: 9.5, c: MUTE });
        });
        return o + res('Buy only what you lack', 2.4, { ic: 'cart' });
    } };

    SC.review = { h: RED, f: () => {
        let o = card(40, 8, 178, 224) + tx(56, 32, 'Season plan', { z: 12, w: 800 });
        for (let i = 0; i < 7; i++) o += tx(56, 58 + i * 24, 'Day ' + [0, 7, 14, 25, 40, 55, 70][i], { z: 9, c: MUTE, w: 800 }) + rc(96, 51 + i * 24, [100, 80, 92, 70, 96, 84, 66][i], 7, 3.5, LINE);
        o += an('k-sweep', { d: 0.3, t: 1.8, ty: 170 }, rc(40, 44, 178, 16, 4, 'rgba(91,179,240,.3)') + ln(40, 52, 218, 52, SKY, 2));
        [[1, 'Rate too high', RED, '#fde3dd', 1.0], [3, 'Rain that day', ORG, '#fdebd8', 1.5], [5, 'Potash missing', PUR, '#ece5fa', 2.0]].forEach(([r, s, c, bg, d]) => {
            const y = 54 + r * 24;
            o += an('k-p', { d }, rc(50, y - 9, 160, 18, 4, bg));
            o += an('k-mv', { d: d + 0.1, fx: -30 }, chip(236, y, s, { bg: c, fg: WHITE, ic: 'warn', z: 10 }));
        });
        return o + res('Plan checked by Anee', 2.6, { ic: 'shield' });
    } };

    SC.landprep = { h: '#c58a4a', f: () => {
        let o = rc(18, 168, 284, 46, 12, '#6b4a2a');
        o += `<g class="k-gxr"${sty({ d: 0.3, t: 3 })}>` + [178, 190, 202].map((y) => ln(26, y, 294, y, '#4b331c', 3)).join('') + '</g>';
        o += at(282, 168, ln(0, 0, 0, -78, WHITE, 3) + pth('M0-78h24l-6 8 6 8H0z', YEL) + tx(4, -88, 'June 20', { z: 10.5, c: WHITE, a: 'middle', w: 800 }) + tx(4, -102, 'Plant', { z: 9.5, c: DIM, a: 'middle', w: 800 }));
        [['Jun 17', 'Level', 222, 58], ['Jun 12', 'Harrow', 164, 98], ['Jun 3', 'Plow', 106, 58], ['May 28', 'Clear', 48, 98]].forEach(([d, s, x, y], i) => {
            o += an('k-p', { d: 0.9 + i * 0.78 }, ln(x, y + 17, x, 166, 'rgba(255,255,255,.35)', 1.6, ' stroke-dasharray="3 3"') + card(x - 32, y - 17, 64, 36, { r: 9 }) + tx(x, y - 2, s, { z: 11, w: 800, a: 'middle' }) + tx(x, y + 12, d, { z: 9.5, c: MUTE, a: 'middle' }));
        });
        const tractor = rc(-2, -30, 30, 16, 4, RED) + rc(8, -50, 20, 22, 3, RED) + rc(11, -46, 14, 10, 2, '#cfe5fa') + rc(-22, -22, 22, 10, 3, RED) + ln(-14, -30, -14, -42, '#3a3a3a', 3)
            + ci(18, -10, 13, '#2a2a2a') + ci(18, -10, 6, '#bbb') + ci(-14, -7, 8, '#2a2a2a') + ci(-14, -7, 3.5, '#bbb');
        o += at(48, 172, an('k-mvl', { d: 0.3, t: 3, fx: 222, fo: 1 }, tractor));
        return o + res('Every lot ready on time', 3.4);
    } };

    SC.seedCount = { h: LEAF, f: () => {
        let o = card(24, 8, 272, 150) + tx(42, 32, 'Your spacing', { z: 11.5, w: 800 });
        for (let r = 0; r < 4; r++) for (let c = 0; c < 9; c++) o += an('k-p', { d: 0.25 + r * 0.14 + c * 0.03 }, rice(72 + c * 25, 62 + r * 24, 15, '#5fae3e'));
        o += an('k-f', { d: 1.1 }, ln(72, 146, 97, 146, BLUE, 2) + ln(72, 141, 72, 151, BLUE, 2) + ln(97, 141, 97, 151, BLUE, 2) + tx(105, 150, '20 cm', { z: 10, c: BLUE, w: 900 }));
        o += an('k-f', { d: 1.3 }, ln(52, 62, 52, 86, BLUE, 2) + ln(47, 62, 57, 62, BLUE, 2) + ln(47, 86, 57, 86, BLUE, 2) + at(44, 74, tx(0, 0, '20 cm', { z: 10, c: BLUE, w: 900, a: 'middle' }), ' rotate(-90)'));
        o += drw('M160 166V184', 'rgba(255,255,255,.6)', 2.5, { d: 1.5, t: 0.3 });
        o += an('k-p', { d: 1.7 }, sack(92, 184, 42, 44, '#e7d3a8', 'SEED', '#7a5230'));
        o += num(150, 212, 40, { suf: ' kg', z: 24, w: 900, c: WHITE, d: 1.8 }) + an('k-f', { d: 2.0 }, tx(150, 228, 'of seed for 1 hectare', { z: 10.5, c: DIM }));
        return o + res('Buy just enough seed', 2.6);
    } };

    SC.howToPlant = { h: LEAF, f: () => {
        let o = card(22, 8, 186, 224);
        [['Prepare the soil', 'Plow, harrow, level'], ['Plant on time', 'In the safest week'], ['Feed and protect', 'On the right days'], ['Harvest at peak', 'For a higher yield']].forEach(([t, s], i) => {
            const y = 40 + i * 52;
            o += an('k-mv', { d: 0.3 + i * 0.45, fx: -24 }, ci(46, y, 13, GREEN) + tx(46, y + 4.5, i + 1, { z: 12.5, w: 900, c: WHITE, a: 'middle' }) + tx(68, y - 2, t, { z: 12, w: 800 }) + tx(68, y + 13, s, { z: 9.5, c: MUTE }));
            if (i < 3) o += an('k-f', { d: 0.5 + i * 0.45 }, ln(46, y + 17, 46, y + 35, LINE, 2.4, ' stroke-dasharray="3 4"'));
        });
        o += pth('M222 214Q260 196 298 214Z', '#6b4a2a');
        o += an('k-gy', { d: 0.4, t: 3 }, an('k-sw', {}, rice(260, 210, 120, LEAF) + an('k-p', { d: 2.8 }, rice(260, 210, 120, 'transparent', true))));
        return o + res('Step by step, higher yield', 3.1);
    } };

    SC.schedule = { h: SKY, f: () => {
        let o = card(16, 8, 288, 222) + tx(32, 33, 'Season board', { z: 12.5, w: 800 });
        for (let w = 0; w < 8; w++) o += tx(94 + w * 25, 54, 'W' + (w + 1), { z: 9, c: MUTE, a: 'middle', w: 800 }) + ln(82 + w * 25, 62, 82 + w * 25, 204, '#f0f3ec', 1);
        const R = [['Lot 1', [[0, 1.2, GREEN], [2, 0.7, ORG], [3.6, 1, BLUE], [6, 1.6, PUR]]], ['Lot 2', [[0.8, 1, GREEN], [2.6, 0.7, ORG], [4.4, 1.3, BLUE]]],
            ['Lot 3', [[1.6, 1.2, GREEN], [3.6, 0.7, ORG], [5.5, 1.4, BLUE]]]];
        R.forEach(([n, bs], r) => {
            const y = 80 + r * 36;
            o += tx(30, y + 4, n, { z: 11, w: 800 });
            bs.forEach(([s, l, c], k) => { o += `<rect x="${(82 + s * 25).toFixed(1)}" y="${y - 9}" width="${(l * 25 - 3).toFixed(1)}" height="18" rx="6" fill="${c}" class="k-gx"${sty({ d: 0.35 + r * 0.2 + k * 0.15 })}/>`; });
        });
        o += tx(30, 192, 'Payroll', { z: 11, w: 800 });
        [1, 3, 5, 7].forEach((w, k) => { o += an('k-p', { d: 1.2 + k * 0.12 }, coin(82 + w * 25 - 12, 188, 7.5)); });
        o += an('k-mv', { d: 2.0, fx: -70 }, ln(164, 62, 164, 206, YEL, 2.6) + chip(164, 214, 'Today', { bg: YEL, fg: YDK, z: 9.5 }));
        return o + res('Every lot on one board', 2.7);
    } };

    SC.lots = { h: '#9ad16b', f: () => {
        let o = '';
        [['rice', 'Lot 1', 12, 'Seedling'], ['corn', 'Lot 2', 34, 'Knee high'], ['tomato', 'Lot 3', 58, 'Flowering']].forEach(([k, n, d, s], i) => {
            const x = 20 + i * 96, cx = x + 44, f = (d / 110).toFixed(3);
            let c = card(x, 22, 88, 200) + crop(k, cx, 52, 17) + tx(cx, 90, n, { z: 12.5, w: 800, a: 'middle' });
            c += ci(cx, 138, 28, 'none', ` stroke="${SOFT}" stroke-width="7"`);
            c += `<circle cx="${cx}" cy="138" r="28" fill="none" stroke="${[GREEN, ORG, PUR][i]}" stroke-width="7" stroke-linecap="round" pathLength="1" stroke-dasharray="${f} 1" transform="rotate(-90 ${cx} 138)" class="k-arc"${sty({ d: 0.8 + i * 0.2, f })}/>`;
            c += tx(cx, 131, 'Day', { z: 9, c: MUTE, a: 'middle' }) + num(cx, 149, d, { z: 16, w: 900, a: 'middle', d: 0.8 + i * 0.2 });
            c += chip(cx, 194, s, { bg: '#eef6e7', fg: GREEN, z: 9.5 });
            o += an('k-mv', { d: 0.2 + i * 0.2, fy: 26 }, c);
        });
        return o + res('Each lot keeps its own count', 2.5);
    } };

    SC.workers = { h: YEL, f: () => {
        let o = card(20, 8, 280, 224) + tx(36, 33, 'This week', { z: 12.5, w: 800 });
        'MTWTFS'.split('').forEach((d, i) => { o += tx(150 + i * 25, 33, d, { z: 10, c: MUTE, a: 'middle', w: 800 }); });
        const A = [[1, 1, 1, 1, 1, 0], [1, 1, 0, 1, 1, 1], [1, 1, 1, 1, 0, 1], [0, 1, 1, 1, 1, 1]];
        [['Mang Ben', 'B', BLUE], ['Ana', 'A', PUR], ['Jun', 'J', ORG], ['Rosa', 'R', GREEN]].forEach(([n, s, c], r) => {
            const y = 58 + r * 32;
            o += av(46, y, 11, c, s) + tx(64, y + 4, n, { z: 11.5, w: 800 });
            A[r].forEach((p, d) => { o += p ? ok(150 + d * 25, y, 8.5, 0.35 + d * 0.16 + r * 0.04) : ci(150 + d * 25, y, 8, 'none', ` stroke="${LINE}" stroke-width="2"`); });
        });
        o += ln(36, 180, 284, 180, LINE, 1.5) + tx(36, 210, 'Payroll', { z: 12, w: 800, c: MUTE }) + num(284, 212, 12400, { pre: '₱', z: 20, w: 900, a: 'end', d: 1.6, c: GREEN });
        return o + res('Everyone paid right', 2.5, { ic: 'peso' });
    } };

    SC.globalWorkers = { h: PUR, f: () => {
        const crew = [['Ben', 'B', BLUE], ['Ana', 'A', PUR], ['Jun', 'J', ORG], ['Rosa', 'R', GREEN], ['Lito', 'L', RED]];
        let o = card(16, 10, 132, 216) + tx(32, 36, 'Your crew', { z: 12, w: 800 });
        crew.forEach(([n, s, c], i) => { o += av(42, 62 + i * 34, 12, c, s) + tx(62, 66 + i * 34, n, { z: 11.5, w: 800 }); });
        o += card(168, 14, 136, 96) + tx(182, 38, 'Dry season', { z: 11.5, w: 800 }) + card(168, 128, 136, 96) + tx(182, 152, 'Wet season', { z: 11.5, w: 800 });
        [0, 1, 2].forEach((s) => { o += ci(196 + s * 34, 76, 13, 'none', ` stroke="${LINE}" stroke-width="2" stroke-dasharray="3 3"`) + ci(196 + s * 34, 190, 13, 'none', ` stroke="${LINE}" stroke-width="2" stroke-dasharray="3 3"`); });
        [[0, 196, 76], [1, 230, 76], [3, 264, 76], [0, 196, 190], [2, 230, 190], [4, 264, 190]].forEach(([w, x, y], k) => {
            const [, s, c] = crew[w];
            o += an('k-mv', { d: 0.5 + k * 0.3, fx: 42 - x, fy: 62 + w * 34 - y, fo: 1, t: 0.8 }, av(x, y, 12.5, c, s));
        });
        return o + res('Add once, use every season', 2.6);
    } };

    SC.access = { h: SKY, f: () => {
        let o = card(28, 8, 264, 222) + av(64, 44, 20, BLUE, 'M') + tx(94, 41, 'Marco', { z: 15, w: 800 }) + tx(94, 57, 'Foreman', { z: 10.5, c: MUTE });
        o += an('k-p', { d: 0.3 }, chip(238, 44, 'Own login', { ic: 'key', z: 10, bg: '#eaf3fb', fg: BLUE }));
        [['See the season', 1], ['Tick tasks done', 1], ['Change the plan', 0], ['See costs', 0]].forEach(([s, on], i) => {
            const y = 96 + i * 34;
            o += tx(46, y + 4, s, { z: 12 }) + rc(232, y - 9, 36, 18, 9, LINE);
            if (on) {
                o += an('k-f', { d: 0.8 + i * 0.4, t: 0.3 }, rc(232, y - 9, 36, 18, 9, GREEN));
                o += an('k-mv', { d: 0.8 + i * 0.4, fx: -18, fo: 1, t: 0.4 }, ci(259, y, 7, WHITE));
            } else o += ci(241, y, 7, WHITE) + an('k-p', { d: 1.8 + i * 0.15 }, ic('lock', 208, y - 8, 15, MUTE, 2.4));
            if (i < 3) o += ln(46, y + 17, 274, y + 17, '#eef2ea', 1);
        });
        return o + res('Each person sees their part', 2.4, { ic: 'lock' });
    } };

    SC.morning = { h: YEL, f: () => {
        let o = an('k-mv', { d: 0.2, fy: 40, t: 1.6 }, sunF(84, 196, 18));
        o += pth('M14 232Q60 186 118 206T170 214V232Z', '#3f6b2a') + pth('M14 232Q80 206 150 222Q160 226 170 232Z', '#2f5520');
        o += ci(84, 84, 50, '#000', ' opacity=".22" transform="translate(0 4)"') + ci(84, 84, 50, WHITE);
        for (let i = 0; i < 12; i++) { const a = i * Math.PI / 6; o += ln((84 + Math.cos(a) * 42).toFixed(1), (84 + Math.sin(a) * 42).toFixed(1), (84 + Math.cos(a) * 46).toFixed(1), (84 + Math.sin(a) * 46).toFixed(1), i % 3 ? LINE : MUTE, 2.4); }
        o += an('k-rot', { d: 0.2, t: 1.6 }, ln(84, 84, 84, 50, INK, 3.4) + ln(84, 84, 84, 118, 'transparent', 3.4));
        o += an('k-rot2', { d: 0.2, t: 1.6 }, ln(84, 84, 84, 108, GREEN, 4.4) + ln(84, 84, 84, 60, 'transparent', 4.4));
        o += ci(84, 84, 4.5, INK) + an('k-p', { d: 1.6 }, tx(84, 156, '6:00 AM', { z: 15, w: 900, c: WHITE, a: 'middle' }));
        [['Ana', PUR], ['Ben', BLUE], ['Jun', ORG]].forEach(([n, c], i) => {
            const y = 34 + i * 58;
            o += an('k-mv', { d: 1.7 + i * 0.3, fx: 84 - 192, fy: 84 - (y + 18), fs: 0.6, t: 0.7 }, tile('mail', 192, y + 18, 12, YEL, YDK, 2.6));
            o += an('k-mv', { d: 2.0 + i * 0.3, fx: 30 }, card(170, y - 6, 130, 48, { r: 12 }) + tile('mail', 192, y + 18, 12, YEL, YDK, 2.6) + tx(212, y + 13, 'Today: ' + (4 - i % 2) + ' tasks', { z: 11, w: 800 }) + av(219, y + 29, 7, c, n[0]) + tx(231, y + 32, n + ', Lot ' + (i + 1), { z: 9.5, c: MUTE }));
        });
        return o + res('Sent by itself at 6 AM', 3.1, { ic: 'mail' });
    } };

    SC.share = { h: SKY, f: () => {
        const head = (x, y, w) => `<path d="M${x} ${y + 26}V${y + 12}a12 12 0 0 1 12-12H${x + w - 12}a12 12 0 0 1 12 12V${y + 26}Z" fill="${GREEN}"/>` + rc(x + 10, y + 10, w * 0.5, 7, 3.5, 'rgba(255,255,255,.85)');
        const rows = (x, y, w) => [0, 1, 2, 3].map((i) => rc(x + 10, y + 40 + i * 24, 12, 12, 3.5, i < 2 ? GREEN : LINE) + rc(x + 28, y + 43 + i * 24, w * (0.6 - i * 0.07), 6, 3, LINE)).join('');
        let o = an('k-mv', { d: 0.2, fx: -20 }, card(20, 34, 112, 150, { r: 12 }) + head(20, 34, 112) + rows(20, 34, 112));
        o += drw('M134 108H142', 'rgba(255,255,255,.7)', 2.5, { d: 0.9, t: 0.25 }) + drw('M186 108H200', 'rgba(255,255,255,.7)', 2.5, { d: 1.3, t: 0.25 });
        o += an('k-p', { d: 1.0 }, an('k-rc', { d: 1.6 }, ci(164, 108, 20, 'none', ` stroke="${YEL}" stroke-width="3"`)) + ci(164, 108, 20, YEL) + ic('link', 153, 97, 22, YDK, 2.8));
        o += rc(204, 6, 96, 216, 18, '#111a0c', ' stroke="rgba(255,255,255,.25)" stroke-width="2"') + rc(210, 14, 84, 200, 12, '#f6f8f2');
        o += an('k-f', { d: 1.5 }, head(210, 14, 84) + rows(210, 14, 84));
        o += an('k-p', { d: 2.0 }, chip(252, 192, 'No login', { ic: 'unlock', bg: GREEN, fg: WHITE, z: 10 }));
        return o + res('Anyone can open the link', 2.5, { ic: 'link' });
    } };

    SC.stock = { h: ORG, f: () => {
        let o = card(28, 12, 264, 58) + rc(44, 31, 22, 22, 6, WHITE, ` stroke="${LINE}" stroke-width="2"`);
        o += an('k-p', { d: 0.8 }, rc(44, 31, 22, 22, 6, GREEN)) + an('k-p', { d: 0.85 }, ic('check', 46, 33, 18, WHITE, 3.4));
        o += tx(78, 38, 'Apply urea, Lot 2', { z: 13, w: 800 }) + tx(78, 56, '2 bags', { z: 10.5, c: MUTE }) + drw('M76 34H206', 'rgba(22,36,14,.55)', 2, { d: 1.0, t: 0.4 });
        o += drw('M160 80V100', 'rgba(255,255,255,.6)', 2.5, { d: 1.2, t: 0.3 }) + an('k-p', { d: 1.4 }, stk('M153 94l7 7 7-7', 'rgba(255,255,255,.6)', 2.5));
        o += card(28, 108, 264, 120) + tx(46, 134, 'Urea in your shed', { z: 12, w: 800 }) + num(274, 136, 8, { from: 10, suf: ' bags', z: 16, w: 900, a: 'end', d: 1.7, c: GREEN });
        for (let k = 0; k < 10; k++) {
            const r = Math.floor(k / 5), c = k % 5, bag = sack(46 + c * 46, 148 + r * 38, 30, 32, '#e7d3a8', 'U', '#7a5230');
            o += k >= 8 ? an('k-out', { d: 1.7 + (k - 8) * 0.25 }, an('k-up', { d: 1.7 + (k - 8) * 0.25 }, bag)) : bag;
        }
        return o + res('The shed counts itself', 2.4);
    } };

    SC.growth = { h: LEAF, f: () => {
        let o = an('k-dn', { d: 0.2 }, card(26, 8, 268, 84) + tx(44, 30, 'Lot 2 today', { z: 10.5, c: MUTE }) + tx(44, 52, 'Day 34, Tillering', { z: 16, w: 900 })
            + ic('check', 42, 62, 15, GREEN, 3) + tx(60, 74, 'Second urea now', { z: 10.5, w: 800 }) + ic('eye', 168, 62, 15, ORG, 2.4) + tx(186, 74, 'Watch stem borer', { z: 10.5, w: 800 }));
        o += ln(36, 210, 284, 210, 'rgba(255,255,255,.35)', 2);
        [['Seedling', 18], ['Tillering', 36], ['Booting', 54], ['Flowering', 66], ['Ripening', 72]].forEach(([s, h], i) => {
            const x = 52 + i * 54, now = i === 1, plant = rice(x, 204, h, now ? '#8fd45e' : LEAF, i === 4);
            o += an('k-p', { d: 0.4 + i * 0.15 }, now ? plant : an('k-dim', { d: 1.6, o: 0.4 }, plant));
            o += ci(x, 210, now ? 5.5 : 4, now ? YEL : 'rgba(255,255,255,.5)') + tx(x, 228, s, { z: 9.5, c: now ? YEL : DIM, a: 'middle', w: now ? 900 : 700 });
        });
        o += an('k-dn', { d: 1.6 }, at(106, 150, an('k-rc', { d: 2.0 }, ci(0, 0, 9, 'none', ` stroke="${YEL}" stroke-width="2.5"`)) + pth('M0 0s9-8 9-15A9 9 0 0 0-9-15C-9-8 0 0 0 0z', YEL) + ci(0, -15, 3.4, YDK)));
        return o + res('Know what to do today', 2.5);
    } };

    SC.weather = { h: SKY, f: () => {
        let o = '';
        const D = [['Mon', 'sun', '32°', '10%'], ['Tue', 'rain', '29°', '85%'], ['Wed', 'cloud', '31°', '30%'], ['Thu', 'sun', '33°', '5%'], ['Fri', 'cloud', '31°', '20%']];
        D.forEach(([d, w, t, r], i) => {
            const x = 20 + i * 57, cx = x + 25;
            let c = card(x, 24, 50, 140, { r: 12 }) + tx(cx, 46, d, { z: 11, w: 800, a: 'middle' }) + tx(cx, 128, t, { z: 14, w: 900, a: 'middle' }) + tx(cx, 148, r, { z: 10, c: r === '85%' ? BLUE : MUTE, a: 'middle', w: 800 });
            if (w === 'sun') c += at(cx, 84, an('k-tn', { t: 14 }, sunF(0, 0, 9)));
            if (w === 'cloud') c += an('k-fl', { d: i * 0.3 }, cloudF(cx - 19, 70, 0.8, '#c9d6e3'));
            if (w === 'rain') c += cloudF(cx - 19, 64, 0.8, '#9fb4c9') + [-8, 0, 8].map((dx, k) => an('k-fall', { d: k * 0.3 }, ln(cx + dx, 92, cx + dx - 2, 99, BLUE, 2.4))).join('');
            o += an('k-mv', { d: 0.2 + i * 0.12, fy: 22 }, c);
        });
        o += drw(rr(74, 21, 56, 146, 13), RED, 3, { d: 1.3, t: 0.7 }) + an('k-p', { d: 1.7 }, chip(102, 186, 'No spray', { bg: RED, fg: WHITE, ic: 'x', z: 10.5 }));
        o += drw(rr(188, 21, 56, 146, 13), GREEN, 3, { d: 1.8, t: 0.7 }) + an('k-p', { d: 2.1 }, chip(216, 186, 'Spray', { bg: GREEN, fg: WHITE, ic: 'check', z: 10.5 }));
        return o + res('Spray Thursday, not Tuesday', 2.5);
    } };

    SC.skyWeather = { h: BLUE, f: () => {
        let o = rc(18, 8, 284, 222, 18, '#10304d');
        o += pth('M60 60C80 40 110 50 104 76S70 120 88 140 120 170 96 196C70 210 46 180 52 150S40 80 60 60Z', '#2f5a2c') + pth('M150 120c14-10 34-4 32 12s-22 30-36 22-8-26 4-34Z', '#2f5a2c') + pth('M128 186c10-6 24-2 22 8s-16 16-24 10-6-14 2-18Z', '#2f5a2c');
        [[96, 92, 34], [150, 140, 24]].forEach(([x, y, r], i) => {
            o += an('k-p', { d: 0.4 + i * 0.3 }, an('k-pl', { d: 1 + i * 0.4 }, `<ellipse cx="${x}" cy="${y}" rx="${r}" ry="${r * 0.7}" fill="rgba(60,207,110,.35)"/><ellipse cx="${x + 4}" cy="${y}" rx="${r * 0.62}" ry="${r * 0.44}" fill="rgba(245,197,24,.55)"/><ellipse cx="${x + 6}" cy="${y + 1}" rx="${r * 0.28}" ry="${r * 0.2}" fill="rgba(229,83,61,.8)"/>`));
        });
        o += an('k-f', { d: 0.3 }, stk('M290 210C260 180 240 150 214 120S170 70 150 50', 'rgba(255,255,255,.45)', 2, ' stroke-dasharray="2 6"'));
        const spiral = ci(0, 0, 7, 'none', ` stroke="${WHITE}" stroke-width="3"`) + stk('M0-7C14-12 22 0 26 12', WHITE, 4.4) + stk('M0 7C-14 12-22 0-26-12', WHITE, 4.4) + ci(0, 0, 3, '#10304d');
        o += at(214, 120, an('k-mvl', { d: 0.2, t: 5, fx: 60, fy: 72, fo: 1 }, an('k-tn', { t: 2.4 }, spiral)));
        o += at(104, 124, an('k-rc', { d: 0.6 }, ci(0, 0, 10, 'none', ` stroke="${YEL}" stroke-width="2.5"`)) + pth('M0 0s8-7 8-13.5A8 8 0 0 0-8-13.5C-8-7 0 0 0 0z', YEL) + ci(0, -13.5, 3, YDK));
        o += an('k-f', { d: 0.6 }, tx(116, 116, 'Your farm', { z: 10, w: 800, c: WHITE }));
        o += rc(40, 210, 240, 6, 3, 'rgba(255,255,255,.22)') + `<rect x="40" y="210" width="240" height="6" rx="3" fill="${YEL}" class="k-gxl"${sty({ d: 0.2, t: 5 })}/>`;
        o += tx(40, 202, '2 PM', { z: 9.5, c: DIM, w: 800 }) + tx(280, 202, '8 PM', { z: 9.5, c: DIM, w: 800, a: 'end' });
        return o + res('Watch it come, hour by hour', 2.2);
    } };

    SC.lcc = { h: '#9ad16b', f: () => {
        let o = card(36, 12, 248, 134);
        ['#cfdc72', '#9cc24f', '#5f9e34', '#2f6b22'].forEach((c, i) => { o += rc(56 + i * 54, 28, 46, 82, 8, c) + tx(79 + i * 54, 132, i + 2, { z: 13, w: 900, a: 'middle' }); });
        o += at(133, 68, an('k-mv', { d: 0.4, t: 1.4, fx: 150, fy: -10, fo: 1 }, pth('M0-64C7-42 9-6 6 44H-6C-9-6-7-42 0-64Z', '#a0c653', ' stroke="#7ea33a" stroke-width="1.5"') + ln(0, -58, 0, 40, '#86ad42', 1.5)), '');
        o += drw(rr(106, 22, 54, 94, 10), YEL, 3.2, { d: 1.8, t: 0.6 });
        o += an('k-u', { d: 2.1 }, card(36, 158, 248, 66) + sack(52, 170, 36, 42, '#f2f2f2', 'N', GREEN) + tx(100, 184, 'Leaf color 3', { z: 10.5, c: MUTE }) + tx(100, 204, 'Nitrogen is due now', { z: 14.5, w: 900 }));
        return o + res('Nitrogen at the right time', 2.6);
    } };

    SC.realign = { h: PUR, f: () => {
        let o = card(28, 10, 118, 124, { r: 12 }) + rc(28, 10, 118, 124, 12, '#cfe7f7') + rc(28, 94, 118, 40, 12, '#6b4a2a') + rc(28, 94, 118, 12, 0, '#6b4a2a');
        o += rice(70, 116, 70, '#5fae3e') + rice(108, 118, 64, '#6fb548');
        o += an('k-sweep', { d: 0.4, t: 1.4, ty: 112 }, rc(28, 10, 118, 10, 4, 'rgba(139,103,214,.55)') + ln(28, 15, 146, 15, WHITE, 2));
        o += an('k-mv', { d: 1.0, fx: -24 }, card(160, 18, 134, 108, { r: 12 }) + av(182, 42, 11, '#2c4a1f', 'A') + tx(200, 46, 'Anee sees', { z: 10.5, c: MUTE })
            + tx(176, 78, 'Booting', { z: 17, w: 900, c: PUR }) + tx(176, 98, 'Count said', { z: 9.5, c: MUTE }) + tx(176, 113, 'Tillering', { z: 11.5, w: 800, c: MUTE }) + ln(174, 109, 226, 109, MUTE, 1.6));
        o += ln(36, 186, 284, 186, 'rgba(255,255,255,.4)', 2.4);
        [30, 40, 50, 60].forEach((d) => { const x = 36 + (d - 30) * 8.27; o += ln(x, 180, x, 192, 'rgba(255,255,255,.4)', 2) + tx(x, 210, 'Day ' + d, { z: 9.5, c: DIM, a: 'middle', w: 800 }); });
        o += an('k-dim', { d: 2.2, o: 0.35 }, at(119, 180, pth('M0 0s8-7 8-13.5A8 8 0 0 0-8-13.5C-8-7 0 0 0 0z', '#9aa58f') + ci(0, -13.5, 3, WHITE)));
        o += at(169, 180, an('k-mv', { d: 1.8, fx: -50, fo: 1, t: 1 }, pth('M0 0s9-8 9-15A9 9 0 0 0-9-15C-9-8 0 0 0 0z', YEL) + ci(0, -15, 3.4, YDK)));
        o += an('k-p', { d: 2.6 }, chip(220, 156, 'Moved 6 days', { bg: GREEN, fg: WHITE, z: 10 }));
        return o + res('Your count matches the field', 2.8);
    } };

    SC.board = { h: LEAF, f: () => {
        let o = card(24, 8, 272, 224) + tx(42, 34, 'Today, Lot 2', { z: 13, w: 800 }) + chip(258, 29, 'Jun 12', { bg: SOFT, z: 9.5, fg: MUTE });
        [['Transplanting', 'crew'], ['Fertilizer, 2 bags', 'photo'], ['Weed check', 'voice'], ['Spray, Lot 3', '']].forEach(([t, x], i) => {
            const y = 66 + i * 42;
            o += rc(42, y - 11, 22, 22, 6, WHITE, ` stroke="${LINE}" stroke-width="2"`);
            if (i < 3) o += an('k-p', { d: 0.7 + i * 0.55 }, rc(42, y - 11, 22, 22, 6, GREEN) + ic('check', 44, y - 9, 18, WHITE, 3.4));
            o += tx(76, y - 1, t, { z: 12, w: 800 });
            if (x === 'crew') o += av(82, y + 14, 7, BLUE, 'B') + av(96, y + 14, 7, PUR, 'A') + tx(108, y + 17, '2 worked', { z: 9.5, c: MUTE });
            if (x === 'photo') o += an('k-p', { d: 1.5 }, photo(234, y - 14, 44, 30, 2));
            if (x === 'voice') o += an('k-p', { d: 2.0 }, rc(222, y - 11, 58, 22, 11, '#eef6e7') + [0, 1, 2, 3, 4, 5].map((k) => an('k-wv', { d: k * 0.12 }, rc(232 + k * 7, y - 6, 3.4, 12, 1.7, GREEN))).join(''));
            if (i < 3) o += ln(42, y + 24, 280, y + 24, '#eef2ea', 1);
        });
        return o + res('Work ticked as it happens', 2.5);
    } };

    SC.cash = { h: YEL, f: () => {
        let o = card(24, 8, 272, 72);
        'MTWTFSS'.split('').forEach((d, i) => { o += tx(51 + i * 36, 34, d, { z: 9.5, c: MUTE, a: 'middle', w: 800 }) + tx(51 + i * 36, 56, 8 + i, { z: 13, w: 800, a: 'middle' }); });
        o += `<rect x="36" y="20" width="138" height="48" rx="10" fill="rgba(245,197,24,.28)" stroke="${YEL}" stroke-width="2.5" class="k-gx"${sty({ d: 0.3, t: 1 })}/>`;
        o += card(24, 92, 272, 136);
        [['Wages', 'users', 9600, 0.53, BLUE], ['Materials', 'sack', 8650, 0.47, ORG]].forEach(([n, i2, v, f, c], i) => {
            const y = 120 + i * 34;
            o += ic(i2, 40, y - 10, 18, c, 2.4) + tx(64, y + 4, n, { z: 11.5, w: 800 });
            o += `<rect x="140" y="${y - 6}" width="${(76 * f / 0.53).toFixed(1)}" height="12" rx="6" fill="${c}" class="k-gx"${sty({ d: 1.1 + i * 0.2 })}/>`;
            o += num(280, y + 4, v, { pre: '₱', z: 12, a: 'end', d: 1.1 + i * 0.2 });
        });
        o += ln(40, 180, 280, 180, LINE, 1.5) + tx(40, 208, 'Cash needed', { z: 12.5, w: 800 }) + num(280, 210, 18250, { pre: '₱', z: 20, w: 900, a: 'end', d: 1.6, c: GREEN });
        return o + res('Cash ready before the work', 2.5, { ic: 'peso' });
    } };

    SC.daycount = { h: SKY, f: () => {
        const page = (x, d, w) => card(x, 70, 84, 92, { r: 12 }) + rc(x, 70, 84, 26, 12, GREEN) + rc(x, 84, 84, 12, 0, GREEN) + tx(x + 42, 88, 'JUNE', { z: 10, w: 900, c: WHITE, a: 'middle', ls: 1 }) + tx(x + 42, 134, d, { z: 32, w: 900, a: 'middle' }) + tx(x + 42, 152, w, { z: 10, c: MUTE, a: 'middle' });
        let o = an('k-mv', { d: 0.2, fx: -20 }, page(26, '3', 'Tuesday')) + an('k-mv', { d: 0.4, fx: 20 }, page(210, '24', 'Tuesday'));
        o += drw('M68 64C96 6 224 6 252 64', YEL, 3.4, { d: 0.7, t: 1.1 }) + an('k-p', { d: 1.7 }, stk('M244 56l8 8 3-11', YEL, 3.4));
        o += num(160, 92, 21, { suf: ' days', z: 22, w: 900, c: WHITE, a: 'middle', d: 1.0 }) + an('k-f', { d: 1.6 }, tx(160, 112, 'or 3 weeks', { z: 11.5, c: DIM, a: 'middle', w: 800 }));
        o += an('k-u', { d: 1.9 }, card(26, 180, 268, 44, { r: 12 }) + tile('sprout', 50, 202, 12, '#e9f4df', GREEN, 2.6) + tx(70, 207, 'Lot 1: Day 21 to Day 42', { z: 12.5, w: 800 }));
        return o + res('21 days between tasks', 2.4, { ic: 'cal' });
    } };

    SC.capture = { h: ORG, f: () => {
        let o = an('k-rc', { d: 0.2 }, ci(160, 108, 34, 'none', ` stroke="${RED}" stroke-width="3"`)) + an('k-rc', { d: 1.3 }, ci(160, 108, 34, 'none', ` stroke="${RED}" stroke-width="3"`));
        o += an('k-p', { d: 0.1 }, ci(160, 108, 34, RED) + ci(160, 108, 26, 'none', ` stroke="rgba(255,255,255,.6)" stroke-width="2"`) + ic('camera', 146, 94, 28, WHITE, 2.4));
        o += an('k-mv', { d: 0.7, fx: 90, fy: 40, fs: 0.4 }, card(22, 22, 96, 78, { r: 12 }) + photo(30, 30, 80, 50, 0) + tx(30, 94, 'Photo', { z: 10, w: 800 }));
        o += an('k-mv', { d: 1.1, fx: -90, fy: 40, fs: 0.4 }, card(204, 22, 94, 78, { r: 12 }) + ic('mic', 212, 30, 16, RED, 2.4) + tx(232, 43, 'Voice', { z: 10, w: 800 }) + [0, 1, 2, 3, 4, 5, 6, 7].map((k) => an('k-wv', { d: k * 0.1 }, rc(216 + k * 9, 56, 4.4, 30, 2.2, ORG))).join(''));
        o += an('k-mv', { d: 1.5, fx: 0, fy: -70, fs: 0.4 }, card(118, 150, 100, 62, { r: 12 }) + ic('doc', 126, 158, 16, GREEN, 2.4) + tx(146, 171, 'Note', { z: 10, w: 800 }) + bars(128, 182, [80, 62], 10, LINE, 5));
        o += an('k-p', { d: 2.1 }, chip(60, 190, 'Wet season', { ic: 'folder', z: 10, bg: YEL, fg: YDK }));
        return o + res('Saved with the season', 2.5);
    } };

    SC.tags = { h: PUR, f: () => {
        const item = (t, tag, c, i2) => card(0, 0, 124, 44, { r: 10 }) + ic(i2, 8, 8, 14, MUTE, 2.4) + tx(27, 19, t, { z: 10.5, w: 800 }) + chip(10 + tw(tag, 9) / 2 + 10, 32, tag, { bg: c, fg: WHITE, z: 9 });
        let o = an('k-p', { d: 0.2 }, an('k-pl', { d: 1.0 }, chip(160, 20, '#pump', { bg: PUR, fg: WHITE, z: 13, ic: 'tag' })));
        [['Weed Lot 3', '#weeds', LEAF, 'check', 22, 50], ['Week 6 photos', '#lot2', BLUE, 'img', 30, 112], ['Buy urea', '#buy', ORG, 'cart', 22, 174]].forEach(([t, g, c, i2, x, y]) => {
            o += at(x, y, an('k-dim', { d: 1.2, o: 0.3 }, item(t, g, c, i2)));
        });
        [['Fix the pump', 'check', 104, 80], ['Pump leaks', 'doc', 30, 140], ['Mang Ely', 'user', 120, 190]].forEach(([t, i2, sx, sy], k) => {
            const x = 172, y = 50 + k * 60;
            o += at(x, y, an('k-mv', { d: 1.3 + k * 0.2, fx: sx - x, fy: sy - y, fo: 1, t: 0.9 }, item(t, '#pump', PUR, i2) + ok(116, 4, 9, 1.8 + k * 0.2)));
        });
        return o + res('One tap finds it all', 2.6, { ic: 'tag' });
    } };

    SC.offline = { h: SKY, f: () => {
        let o = rc(96, 6, 128, 226, 22, '#111a0c', ` stroke="rgba(255,255,255,.25)" stroke-width="2"`) + rc(104, 14, 112, 210, 15, '#f6f8f2');
        o += an('k-out', { d: 2.4 }, ic('signal', 190, 20, 16, '#b9c2b0', 2.6) + ln(190, 36, 206, 20, RED, 2.6));
        o += an('k-p', { d: 2.5 }, ic('signal', 190, 20, 16, GREEN, 2.6));
        o += tx(116, 32, '9:41', { z: 10, w: 800 });
        [0, 1, 2].forEach((i) => {
            const y = 60 + i * 38;
            o += rc(114, y - 10, 20, 20, 6, WHITE, ` stroke="${LINE}" stroke-width="2"`) + an('k-p', { d: 0.6 + i * 0.4 }, rc(114, y - 10, 20, 20, 6, GREEN) + ic('check', 116, y - 8, 16, WHITE, 3.4)) + rc(142, y - 7, 62 - i * 8, 6, 3, LINE) + rc(142, y + 3, 42, 5, 2.5, '#eef2ea');
        });
        o += an('k-tmp', { d: 1.6, t: 1.4 }, chip(160, 186, 'Saved on phone', { bg: ORG, fg: WHITE, z: 10 }));
        o += an('k-p', { d: 3.0 }, chip(160, 186, 'Synced', { bg: GREEN, fg: WHITE, z: 10.5, ic: 'check' }));
        o += an('k-out', { d: 2.4 }, an('k-p', { d: 0.2 }, tile('x', 56, 70, 22, RED, WHITE, 3) + tx(56, 110, 'No signal', { z: 10.5, c: WHITE, w: 800, a: 'middle' })));
        o += an('k-p', { d: 2.6 }, at(266, 70, cloudF(-26, -18, 1.1, WHITE) + an('k-tn', { t: 2.4 }, ic('sync', -10, -8, 20, BLUE, 2.8))));
        return o + res('Works with no signal', 3.2);
    } };

    SC.trash = { h: RED, f: () => {
        let o = an('k-bin', { d: 0.4, t: 4 }, card(104, 20, 112, 62, { r: 12 }) + ic('doc', 114, 30, 16, GREEN, 2.4) + tx(134, 43, 'Lot 3 notes', { z: 11, w: 800 }) + bars(116, 54, [84, 64], 10, LINE, 5));
        o += rc(126, 150, 68, 76, 8, '#d9dfd2') + [140, 160, 180].map((x) => ln(x, 162, x, 214, '#aeb7a3', 3)).join('');
        o += an('k-lid', { d: 0.4, t: 4 }, rc(118, 138, 84, 10, 4, '#c2cab8') + rc(148, 130, 24, 10, 4, '#c2cab8'));
        o += an('k-tmp', { d: 1.7, t: 2.2 }, chip(160, 104, '30 days to restore', { bg: WHITE, ic: 'cal', z: 10.5 }));
        o += an('k-p', { d: 4.3 }, chip(264, 50, 'Restored', { bg: GREEN, fg: WHITE, ic: 'check', z: 10.5 }));
        return o + res('Undo a delete for 30 days', 4.5, { ic: 'undo' });
    } };

    SC.tip = { h: YEL, f: () => {
        let o = an('k-pl', { d: 0.6 }, ci(160, 58, 44, 'rgba(245,197,24,.18)')) + ci(160, 58, 30, 'rgba(245,197,24,.25)');
        o += an('k-p', { d: 0.2 }, pth('M160 26a22 22 0 0 0-13 39.7c2.6 2 4 4.6 4 7.8h18c0-3.2 1.4-5.8 4-7.8A22 22 0 0 0 160 26z', YEL) + rc(151, 76, 18, 6, 3, '#d7dde5') + rc(153, 84, 14, 5, 2.5, '#b9c2b0'));
        [[-1, -1], [1, -1], [-1.3, 0.1], [1.3, 0.1]].forEach(([dx, dy], i) => { o += an('k-p', { d: 0.5 + i * 0.08 }, ln(160 + dx * 34, 50 + dy * 22, 160 + dx * 44, 48 + dy * 30, YEL, 3)); });
        o += an('k-u', { d: 0.8 }, card(26, 108, 268, 120) + chip(86, 130, 'Tip for today', { bg: YEL, fg: YDK, z: 10, ic: 'bulb' }) + crop('rice', 262, 132, 16)
            + an('k-f', { d: 1.2 }, tx(44, 164, 'Drain the field a week', { z: 14, w: 800 })) + an('k-f', { d: 1.45 }, tx(44, 184, 'before harvest, for even', { z: 14, w: 800 })) + an('k-f', { d: 1.7 }, tx(44, 204, 'ripening and easy cutting.', { z: 14, w: 800 })));
        return o + res('One tip a day, for your stage', 2.4, { ic: 'bulb' });
    } };

    SC.news = { h: SKY, f: () => {
        let o = at(92, 78, an('k-mv', { d: 0.2, fy: 30 }, card(-66, -66, 132, 132, { r: 10 }) + tx(-54, -46, 'FARM NEWS', { z: 9.5, w: 900, c: RED, ls: 1 }) + rc(-54, -38, 108, 8, 4, INK) + rc(-54, -25, 80, 8, 4, INK)
            + photo(-54, -10, 108, 46, 4) + bars(-54, 44, [108, 90], 9, LINE, 4.5)), ' rotate(-5)');
        o += drw('M150 64C196 54 226 80 222 112', WHITE, 2.5, { d: 1.0, t: 0.6 }) + an('k-p', { d: 1.5 }, stk('M214 106l8 8 6-10', WHITE, 2.5));
        o += an('k-u', { d: 1.5 }, card(84, 128, 210, 98, { ex: ` stroke="${YEL}" stroke-width="3"` }) + tile('bulb', 106, 150, 11, YEL, YDK, 2.6) + tx(124, 154, 'What it means for you', { z: 10.5, w: 900, c: '#a37c00' })
            + an('k-f', { d: 2.0 }, tx(100, 180, 'Fertilizer may cost more', { z: 12, w: 800 })) + an('k-f', { d: 2.25 }, tx(100, 198, 'next month. Buy your', { z: 12, w: 800 })) + an('k-f', { d: 2.5 }, tx(100, 216, 'second dose early.', { z: 12, w: 800 })));
        return o + res('News made useful', 2.8, { ic: 'news' });
    } };

    SC.sofar = { h: PUR, f: () => {
        let o = ci(80, 84, 50, 'none', ` stroke="rgba(255,255,255,.14)" stroke-width="11"`);
        o += `<circle cx="80" cy="84" r="50" fill="none" stroke="${YEL}" stroke-width="11" stroke-linecap="round" pathLength="1" stroke-dasharray=".5 1" transform="rotate(-90 80 84)" class="k-arc"${sty({ d: 0.3, t: 1.4, f: 0.5 })}/>`;
        o += num(80, 86, 55, { pre: 'Day ', z: 17, w: 900, c: WHITE, a: 'middle', d: 0.3 }) + tx(80, 104, 'of 110', { z: 10.5, c: DIM, a: 'middle' });
        o += an('k-mv', { d: 0.9, fx: 30 }, card(148, 14, 150, 50, { r: 12 }) + tile('warn', 172, 39, 13, '#fdebd8', ORG, 2.4) + tx(192, 35, 'Rain at flowering', { z: 11, w: 800 }) + tx(192, 51, 'Next week', { z: 9.5, c: MUTE }));
        o += an('k-mv', { d: 1.2, fx: 30 }, card(148, 74, 150, 50, { r: 12 }) + tile('bug', 172, 99, 13, '#fde3dd', RED, 2.2) + tx(192, 95, 'Stem borer time', { z: 11, w: 800 }) + tx(192, 111, 'From day 60', { z: 9.5, c: MUTE }));
        o += an('k-u', { d: 1.6 }, card(22, 148, 276, 80) + tx(40, 172, 'Next steps', { z: 10.5, w: 900, c: GREEN })
            + an('k-p', { d: 2.0 }, ic('check', 38, 180, 15, GREEN, 3)) + tx(58, 192, 'Spray before Friday', { z: 11.5, w: 800 })
            + an('k-p', { d: 2.25 }, ic('check', 38, 200, 15, GREEN, 3)) + tx(58, 212, 'Potash on day 60', { z: 11.5, w: 800 }));
        return o + res('Risks ahead, steps ready', 2.6);
    } };

    SC.diseaseFinder = { h: PUR, f: () => {
        let lf = broadLeaf(190, 50, '#7cbf4f', '#4f8f33');
        [[44, -10], [76, 14], [104, -18], [124, 6], [150, -6], [66, -24]].forEach(([x, y], i) => {
            lf += an('k-p', { d: 0.3 + i * 0.14 }, `<ellipse cx="${x}" cy="${y}" rx="9" ry="3.8" fill="#8a5a2b" transform="rotate(-18 ${x} ${y})"/><ellipse cx="${x}" cy="${y}" rx="5" ry="1.8" fill="#d9dccb" transform="rotate(-18 ${x} ${y})"/>`);
        });
        let o = at(20, 100, lf, ' rotate(-12)');
        o += an('k-mv', { d: 1.0, fx: -90, fy: 20, t: 1.0 }, ci(222, 86, 46, '#000', ' opacity=".25" transform="translate(0 4)"') + ci(222, 86, 46, '#9fd06e')
            + `<ellipse cx="222" cy="86" rx="32" ry="13" fill="#8a5a2b" transform="rotate(-18 222 86)"/><ellipse cx="222" cy="86" rx="18" ry="6" fill="#d9dccb" transform="rotate(-18 222 86)"/>`
            + ci(222, 86, 46, 'none', ` stroke="${WHITE}" stroke-width="5"`) + ln(254, 120, 278, 146, WHITE, 8));
        o += an('k-p', { d: 1.8 }, chip(90, 190, 'Diamond spots', { bg: GREEN, fg: WHITE, ic: 'check', z: 10.5 }));
        o += an('k-p', { d: 2.0 }, chip(226, 190, 'Gray centers', { bg: GREEN, fg: WHITE, ic: 'check', z: 10.5 }));
        return o + res('Leaf blast, and what stops it', 2.5, { ic: 'shield' });
    } };

    SC.nutrientFinder = { h: YEL, f: () => {
        const leaf = (cx, kind) => {
            let o = pth(`M${cx} 22C${cx + 30} 54 ${cx + 30} 112 ${cx} 150C${cx - 30} 112 ${cx - 30} 54 ${cx} 22Z`, kind === 'N' ? '#d3d86a' : '#5fae3e') + ln(cx, 28, cx, 146, kind === 'N' ? '#b5b94a' : '#3f7f2b', 2);
            if (kind === 'K') o += stk(`M${cx} 22C${cx + 30} 54 ${cx + 30} 112 ${cx} 150C${cx - 30} 112 ${cx - 30} 54 ${cx} 22`, '#c9842e', 6) + [[-14, 70], [15, 96], [-12, 118]].map(([dx, dy]) => ci(cx + dx, dy, 3, '#8a5a2b')).join('');
            if (kind === 'Mg') for (let i = 0; i < 5; i++) { const y = 46 + i * 20; o += stk(`M${cx - 4} ${y + 6}L${cx - 16} ${y - 2}M${cx + 4} ${y + 6}L${cx + 16} ${y - 2}`, '#e5d65a', 5); }
            return o;
        };
        let o = '';
        [['N', 70], ['K', 160], ['Mg', 250]].forEach(([k, cx], i) => {
            const l = an('k-p', { d: 0.2 + i * 0.15 }, leaf(cx, k) + tx(cx, 172, k, { z: 13, w: 900, c: WHITE, a: 'middle' }));
            o += k === 'K' ? l : an('k-dim', { d: 2.0, o: 0.3 }, l);
        });
        o += at(160, 0, an('k-mv', { d: 0.7, t: 1.3, fx: -90, fo: 1 }, `<path d="${rr(-38, 14, 76, 168, 14)}" fill="none" stroke="${YEL}" stroke-width="3.4"/>`));
        o += an('k-u', { d: 2.2 }, card(40, 190, 240, 46, { r: 12 }) + ci(66, 213, 14, PUR) + tx(66, 218, 'K', { z: 14, w: 900, c: WHITE, a: 'middle' }) + tx(90, 210, 'Missing: potassium', { z: 13, w: 900 }) + tx(90, 226, 'Feed it with potash', { z: 10, c: MUTE }));
        return o + res('Missing nutrient found', 2.7, { y: 262 });
    } };

    SC.weedHelper = { h: LEAF, f: () => {
        let o = an('k-p', { d: 0.2 }, chip(90, 20, 'Crop age: Day 15', { ic: 'cal', z: 10.5 }));
        o += rc(18, 38, 284, 128, 16, '#4a3420');
        for (let r = 0; r < 3; r++) for (let c = 0; c < 7; c++) o += rice(44 + c * 40, 70 + r * 38, 22, '#7cc35a');
        [[64, 88], [146, 128], [222, 92], [264, 140], [104, 150], [186, 60]].forEach(([x, y], i) => {
            o += an('k-gone', { d: 2.5 + i * 0.08 }, an('k-p', { d: 0.4 + i * 0.1 }, pth(`M${x} ${y}c-10-2-14-10-10-14 6 0 10 6 10 14zm0 0c10-2 14-10 10-14-6 0-10 6-10 14zm0 0c-2-10 0-16 4-18 2 6 0 12-4 18z`, '#c0a33a')));
        });
        o += an('k-sh', { d: 1.6, t: 1.6, tx: 210 }, at(36, 38, ic('spray', -12, -6, 24, WHITE, 2.4) + [0, 1, 2].map((k) => an('k-fall', { d: k * 0.2, t: 0.8 }, ci(4 + k * 5, 24, 2, SKY))).join('')));
        o += an('k-u', { d: 1.2 }, card(20, 176, 136, 50, { r: 12, ex: ` stroke="${GREEN}" stroke-width="3"` }) + tile('spray', 44, 201, 13, '#e6f4dc', GREEN, 2.4) + tx(64, 197, 'Spray now', { z: 12, w: 900 }) + tx(64, 213, 'Best at this age', { z: 9.5, c: MUTE }));
        o += an('k-u', { d: 1.4 }, card(164, 176, 136, 50, { r: 12 }) + tile('hand', 188, 201, 13, SOFT, MUTE, 2.2) + tx(208, 197, 'Hand weed', { z: 12, w: 900 }) + tx(208, 213, 'Small patches', { z: 9.5, c: MUTE }));
        return o + res('Clean field, right timing', 3.0, { y: 262 });
    } };

    SC.compat = { h: SKY, f: () => {
        let o = '';
        [[46, BLUE, 1], [140, ORG, 2], [234, PUR, 3]].forEach(([x, c, n], i) => {
            o += an('k-dn', { d: 0.2 + i * 0.15 }, bottle(x, 14, c) + an('k-p', { d: 1.6 + i * 0.3 }, ci(x + 40, 22, 11, YEL) + tx(x + 40, 26.5, n, { z: 12.5, w: 900, c: YDK, a: 'middle' })));
            [0, 1].forEach((k) => { o += an('k-pour', { d: 0.9 + i * 0.35 + k * 0.5, tx: 160 - x - 20, ty: 46 }, ci(x + 20, 96, 4, c)); });
        });
        o += `<path d="M104 132h112l-8 86a10 10 0 0 1-10 9h-76a10 10 0 0 1-10-9z" fill="rgba(255,255,255,.1)" stroke="${WHITE}" stroke-width="3"/>`;
        o += `<path d="M107 150h106l-6.4 68a8 8 0 0 1-8 7h-77.2a8 8 0 0 1-8-7z" fill="${LEAF}" opacity=".8" class="k-gy"${sty({ d: 0.9, t: 2.2 })}/>`;
        o += an('k-p', { d: 2.6 }, chip(160, 188, 'Mixes well', { bg: WHITE, fg: GREEN, ic: 'check', z: 10.5 }));
        return o + res('Safe mix, right order', 2.9);
    } };

    SC.rangeEffect = { h: RED, f: () => {
        const X = (d) => 104 + (d - 30) * 3.6;
        let o = card(18, 8, 284, 206) + tx(34, 32, 'Protection by day', { z: 12, w: 800 });
        [30, 40, 50, 60, 70, 80].forEach((d) => { o += ln(X(d), 46, X(d), 176, '#f0f3ec', 1) + tx(X(d), 196, d, { z: 9.5, c: MUTE, a: 'middle', w: 800 }); });
        o += tx(34, 196, 'Day', { z: 9.5, c: MUTE, w: 800 });
        [['Spray 1', 30, 48, BLUE], ['Granules', 40, 52, GREEN], ['Spray 2', 58, 78, PUR]].forEach(([n, a, b, c], i) => {
            const y = 66 + i * 40;
            o += tx(34, y + 4, n, { z: 11, w: 800 }) + `<rect x="${X(a)}" y="${y - 10}" width="${X(b) - X(a)}" height="20" rx="8" fill="${c}" class="k-gx"${sty({ d: 0.4 + i * 0.3, t: 0.9 })}/>`;
        });
        o += an('k-f', { d: 1.6 }, an('k-pl', { d: 2.2 }, rc(X(52), 44, X(58) - X(52), 134, 4, 'rgba(229,83,61,.22)', ` stroke="${RED}" stroke-width="2" stroke-dasharray="4 3"`)));
        o += an('k-p', { d: 1.9 }, chip(X(55), 176, 'Gap: Day 52 to 58', { bg: RED, fg: WHITE, z: 10, ic: 'warn' }));
        return o + res('See the gap before pests do', 2.5);
    } };

    SC.guides = { h: ORG, f: () => {
        let o = '';
        [['Pests', 60, 1], ['Diseases', 150, 0], ['Weeds', 240, 0]].forEach(([s, cx, on]) => { o += chip(cx, 20, s, on ? { bg: WHITE, z: 11 } : { bg: 'rgba(255,255,255,.08)', st: 'rgba(255,255,255,.35)', fg: WHITE, z: 11 }); });
        [['bug', 'Stem borer', ORG, '#fdebd8'], ['leaf', 'Leaf blast', PUR, '#ece5fa'], ['sprout', 'Barnyard grass', GREEN, '#e6f4dc'], ['bug', 'Rice bug', RED, '#fde3dd'], ['drop', 'Sheath blight', BLUE, '#e3effb'], ['sprout', 'Nutsedge', '#8a8f3a', '#eef0dc']]
            .forEach(([i2, t, c, bg], k) => {
                const x = 22 + (k % 3) * 94, y = 40 + Math.floor(k / 3) * 94;
                o += an('k-flip', { d: 0.3 + k * 0.15 }, card(x, y, 88, 86, { r: 12 }) + tile(i2, x + 44, y + 32, 19, bg, c, 2.2) + tx(x + 44, y + 72, t, { z: 10, w: 800, a: 'middle' }));
            });
        return o + res('Every pest, disease and weed', 2.3);
    } };

    SC.observations = { h: '#c58a4a', f: () => {
        let o = an('k-p', { d: 0.2 }, an('k-sw', {}, [-18, -9, 0, 9, 18].map((dx) => stk(`M70 120Q${70 + dx * 0.4} 80 ${70 + dx} 40`, '#d9a400', 3)).join('') + [-18, 0, 18].map((dx) => `<ellipse cx="${70 + dx}" cy="38" rx="5" ry="9" fill="#e2b33c"/>`).join('') + rc(60, 92, 20, 8, 3, '#7a5230')));
        o += an('k-dn', { d: 0.5 }, sack(22, 180, 44, 48, '#e7d3a8', '', '')) + an('k-dn', { d: 0.7 }, sack(72, 180, 44, 48, '#e7d3a8', '', '')) + an('k-dn', { d: 0.95 }, sack(47, 136, 44, 48, '#ead9b4', '', ''));
        o += card(132, 8, 166, 224);
        [['Yield', '10 t/ha'], ['Moisture', '14%'], ['Price', '₱22 a kilo'], ['Buyer', 'Mang Ben']].forEach(([l, v], i) => {
            const y = 34 + i * 50;
            o += tx(148, y, l, { z: 9.5, c: MUTE, w: 800 }) + rc(148, y + 6, 134, 28, 8, SOFT) + an('k-f', { d: 1.0 + i * 0.35 }, tx(158, y + 25, v, { z: 13, w: 900 })) + ok(268, y + 20, 8, 1.2 + i * 0.35);
        });
        return o + res('Real numbers for next season', 2.6);
    } };

    SC.bilad = { h: YEL, f: () => {
        let o = an('k-mv', { d: 0.2, fy: 24 }, card(22, 34, 130, 168) + tile('drop', 50, 62, 14, '#e3effb', BLUE, 2.4) + tx(70, 66, 'Sell wet', { z: 12.5, w: 900 }) + tx(36, 108, 'You get', { z: 9.5, c: MUTE })
            + num(36, 132, 64000, { pre: '₱', z: 18, w: 900, d: 0.8 }) + tx(36, 160, 'Sold at the field,', { z: 9.5, c: MUTE }) + tx(36, 174, 'lower price', { z: 9.5, c: MUTE }));
        let dry = card(168, 24, 130, 178, { ex: ` stroke="${YEL}" stroke-width="3"` }) + at(196, 54, an('k-tn', { t: 12 }, sunF(0, 0, 8))) + tx(216, 58, 'Dry first', { z: 12.5, w: 900 }) + tx(182, 98, 'You get', { z: 9.5, c: MUTE })
            + num(182, 122, 72400, { pre: '₱', z: 18, w: 900, d: 1.0, c: GREEN }) + tx(182, 140, 'after ₱3,200 drying', { z: 9.5, c: MUTE }) + rc(180, 154, 106, 34, 6, '#f3ead2');
        for (let k = 0; k < 14; k++) dry += an('k-p', { d: 1.2 + k * 0.05 }, `<ellipse cx="${190 + (k % 7) * 14}" cy="${164 + Math.floor(k / 7) * 14}" rx="4.4" ry="2.6" fill="#e2b33c" transform="rotate(${(k * 37) % 60 - 30} ${190 + (k % 7) * 14} ${164 + Math.floor(k / 7) * 14})"/>`);
        o += an('k-mv', { d: 0.4, fy: 24 }, dry);
        o += an('k-p', { d: 2.0 }, ci(296, 24, 14, YEL) + star(296, 24, 8.5, YDK));
        return o + res('Dry first: ₱8,400 more', 2.5, { ic: 'sun' });
    } };

    SC.hatian = { h: PUR, f: () => {
        let o = ci(96, 112, 58, 'none', ` stroke="rgba(255,255,255,.12)" stroke-width="28"`);
        o += `<circle cx="96" cy="112" r="58" fill="none" stroke="${LEAF}" stroke-width="28" pathLength="1" stroke-dasharray=".9 1" transform="rotate(-90 96 112)" class="k-arc"${sty({ d: 0.3, t: 1.2, f: 0.9 })}/>`;
        o += `<circle cx="96" cy="112" r="58" fill="none" stroke="${YEL}" stroke-width="28" pathLength="1" stroke-dasharray=".1 1" transform="rotate(234 96 112)" class="k-arc"${sty({ d: 1.4, t: 0.5, f: 0.1 })}/>`;
        o += tx(96, 106, 'Harvest', { z: 10, c: DIM, a: 'middle', w: 800 }) + num(96, 126, 100000, { pre: '₱', z: 14, w: 900, c: WHITE, a: 'middle', d: 0.3 });
        o += an('k-mv', { d: 1.2, fx: 30 }, card(178, 40, 120, 66, { r: 12 }) + av(200, 62, 11, GREEN, 'Y') + tx(218, 66, 'You, 90%', { z: 10.5, w: 800 }) + num(192, 94, 90000, { pre: '₱', z: 16, w: 900, d: 1.3, c: GREEN }));
        o += an('k-mv', { d: 1.6, fx: 30 }, card(178, 124, 120, 66, { r: 12 }) + av(200, 146, 11, '#d9a400', 'M') + tx(218, 150, 'Manager, 10%', { z: 10.5, w: 800 }) + num(192, 178, 10000, { pre: '₱', z: 16, w: 900, d: 1.7 }));
        return o + res('A fair share, worked out', 2.4, { ic: 'users' });
    } };

    SC.contacts = { h: SKY, f: () => {
        let o = '';
        [['Mang Ben', 'B', BLUE, 'Buyer', GREEN], ['Ana Reyes', 'A', PUR, 'Worker', BLUE], ['Agri Supply', 'S', ORG, 'Supplier', ORG], ['Ely', 'E', RED, 'Mechanic', PUR]].forEach(([n, s, c, role, rcol], i) => {
            const y = 10 + i * 54;
            o += an('k-mv', { d: 0.2 + i * 0.2, fx: 40 }, card(24, y, 272, 46, { r: 12 }) + av(50, y + 23, 14, c, s) + tx(74, y + 21, n, { z: 12.5, w: 800 }) + tx(74, y + 36, '0917 555 01' + (20 + i * 7), { z: 9.5, c: MUTE })
                + an('k-p', { d: 1.1 + i * 0.15 }, chip(206, y + 23, role, { bg: rcol, fg: WHITE, z: 9.5 })) + (i === 0 ? an('k-pl', { d: 1.6 }, tile('user', 270, y + 23, 13, GREEN, WHITE, 2.4)) : tile('user', 270, y + 23, 13, SOFT, MUTE, 2.4)));
        });
        return o + res('Everyone in one list', 2.2, { ic: 'users' });
    } };

    SC.documentation = { h: '#c58a4a', f: () => {
        let o = pth('M56 108h64l12 14h132v100a8 8 0 0 1-8 8H64a8 8 0 0 1-8-8z', '#c47a2c');
        const receipt = rc(0, 0, 70, 86, 3, WHITE) + tx(10, 18, 'RECEIPT', { z: 8.5, w: 900, c: MUTE, ls: 1 }) + bars(10, 26, [48, 40, 50], 10, LINE, 4) + tx(10, 72, '₱4,250', { z: 11, w: 900 });
        const docp = rc(0, 0, 72, 92, 4, WHITE) + ic('doc', 8, 8, 16, BLUE, 2.4) + bars(10, 32, [52, 46, 52, 30], 10, LINE, 4);
        const contract = rc(0, 0, 72, 92, 4, '#fffbea') + tx(10, 18, 'AGREEMENT', { z: 8, w: 900, c: MUTE, ls: 1 }) + bars(10, 26, [52, 46, 52], 10, LINE, 4) + stk('M12 74c6-8 10 4 16-2s8 4 14-2', BLUE, 2);
        o += at(84, 82, an('k-mv', { d: 0.3, fx: -70, fy: -60 }, receipt), ' rotate(-8)') + at(166, 70, an('k-mv', { d: 0.6, fy: -70 }, docp), ' rotate(4)') + at(200, 90, an('k-mv', { d: 0.9, fx: 80, fy: -50 }, contract), ' rotate(10)');
        o += pth('M48 150h224l-10 72a8 8 0 0 1-8 8H66a8 8 0 0 1-8-8z', '#e0943f') + an('k-p', { d: 1.4 }, tx(160, 196, 'Wet season 2026', { z: 14, w: 900, c: WHITE, a: 'middle' }));
        return o + res('Every paper with its season', 2.2, { ic: 'folder' });
    } };

    SC.gallery = { h: SKY, f: () => {
        let o = an('k-p', { d: 0.1 }, chip(160, 18, 'Lot 2, week 6', { ic: 'img', z: 11 }));
        for (let k = 0; k < 9; k++) {
            const x = 22 + (k % 3) * 94, y = 38 + Math.floor(k / 3) * 64;
            let t = rc(x, y + 3, 88, 58, 8, '#000', ' opacity=".22"') + photo(x, y, 88, 58, k);
            if (k === 4) t += ci(x + 44, y + 29, 13, 'rgba(8,14,5,.6)') + ic('play', x + 36, y + 21, 17, WHITE, 2.4);
            if (k === 2 || k === 6) t += rice(x + 44, y + 54, 30, '#3f8f3a');
            o += an('k-p', { d: 0.3 + k * 0.1 }, t);
        }
        return o + res('Every field photo, kept', 2.2, { ic: 'img' });
    } };

    SC.labor = { h: ORG, f: () => {
        let o = card(20, 8, 280, 222) + tx(36, 32, 'Labor this season', { z: 10.5, c: MUTE }) + num(36, 58, 46800, { pre: '₱', z: 22, w: 900, d: 0.3 }) + tx(284, 56, '152 worker days', { z: 10, c: MUTE, a: 'end', w: 800 });
        const W = [[18, 0, 0], [26, 0, 0], [6, 18, 0], [0, 26, 0], [0, 14, 0], [0, 8, 0], [0, 0, 30], [0, 0, 40]];
        W.forEach((s, i) => {
            const x = 44 + i * 31;
            let y = 190, g = '';
            s.forEach((v, k) => { if (!v) return; const h = v * 2.6; y -= h; g += rc(x, y, 20, h, 4, [GREEN, ORG, YEL][k]); });
            o += an('k-gy', { d: 0.4 + i * 0.1 }, g) + tx(x + 10, 205, 'W' + (i + 1), { z: 8.5, c: MUTE, a: 'middle', w: 800 });
        });
        o += ln(36, 191, 290, 191, LINE, 1.5);
        [['Planting', GREEN, 40], ['Weeding', ORG, 120], ['Harvest', YEL, 198]].forEach(([s, c, x]) => { o += rc(x, 213, 9, 9, 2.5, c) + tx(x + 13, 221, s, { z: 9.5, c: MUTE, w: 800 }); });
        return o + res('Labor cost, added for you', 2.4, { ic: 'users', y: 262 });
    } };

    SC.expenses = { h: RED, f: () => {
        const S = [['Fertilizer', 0.34, LEAF, 33500], ['Labor', 0.28, SKY, 27600], ['Spray', 0.16, PUR, 15800], ['Seeds', 0.12, YEL, 11800], ['Others', 0.1, ORG, 9800]];
        let o = ci(92, 116, 62, 'none', ` stroke="rgba(255,255,255,.1)" stroke-width="26"`), a = 0;
        S.forEach(([n, f, c, v], i) => {
            o += `<circle cx="92" cy="116" r="62" fill="none" stroke="${c}" stroke-width="26" pathLength="1" stroke-dasharray="${(f - 0.006).toFixed(3)} 1" transform="rotate(${(-90 + a * 360).toFixed(1)} 92 116)" class="k-arc"${sty({ d: 0.3 + i * 0.25, t: 0.5, f: f.toFixed(3) })}/>`;
            a += f;
            o += an('k-mv', { d: 0.5 + i * 0.25, fx: 20 }, rc(182, 44 + i * 36, 12, 12, 3.5, c) + tx(200, 54 + i * 36, n, { z: 11.5, w: 800, c: WHITE }) + tx(200, 68 + i * 36, '₱' + v.toLocaleString('en-US'), { z: 10, c: DIM }));
        });
        o += tx(92, 110, 'Total', { z: 10, c: DIM, a: 'middle', w: 800 }) + num(92, 130, 98500, { pre: '₱', z: 15, w: 900, c: WHITE, a: 'middle', d: 0.3 });
        // The ring and its list together span about x 17 to 258: moved right so they sit on the middle line, x 160.
        return at(22, 0, o) + res('Every peso, accounted for', 2.4, { ic: 'peso' });
    } };

    SC.profit = { h: LEAF, f: () => {
        let o = card(30, 8, 260, 222);
        o += `<rect x="70" y="50" width="64" height="150" rx="10" fill="${GREEN}" class="k-gy"${sty({ d: 0.3, t: 1 })}/>`;
        o += `<rect x="186" y="120" width="64" height="80" rx="10" fill="${RED}" class="k-gy"${sty({ d: 0.7, t: 0.9 })}/>`;
        o += an('k-gy', { d: 1.5, t: 0.8 }, rc(186, 50, 64, 66, 10, 'rgba(245,197,24,.35)', ` stroke="#d9a400" stroke-width="2" stroke-dasharray="5 4"`));
        o += num(102, 42, 185000, { pre: '₱', z: 13, w: 900, a: 'middle', d: 0.3 }) + num(218, 166, 98500, { pre: '₱', z: 11.5, w: 900, a: 'middle', d: 0.7, c: WHITE });
        o += tx(102, 218, 'Sales', { z: 11.5, w: 800, a: 'middle' }) + tx(218, 218, 'Costs', { z: 11.5, w: 800, a: 'middle' }) + ln(48, 201, 272, 201, LINE, 1.5);
        o += an('k-p', { d: 2.0 }, rc(170, 66, 96, 34, 17, YEL) + tx(218, 80, 'Profit', { z: 9.5, w: 900, c: YDK, a: 'middle' }) + num(218, 94, 86500, { pre: '₱', z: 12.5, w: 900, c: YDK, a: 'middle', d: 2.0 }));
        return o + res('Your real profit, clear', 2.6, { ic: 'peso' });
    } };

    SC.season = { h: YEL, f: () => {
        let o = card(28, 8, 264, 224) + tx(46, 32, 'Wet season 2026', { z: 10, c: MUTE }) + tx(46, 54, 'Season report', { z: 16, w: 900 });
        for (let s = 0; s < 5; s++) o += an('k-p', { d: 0.3 + s * 0.12 }, star(196 + s * 19, 44, 8.5, s < 4 ? YEL : LINE));
        o += tx(46, 86, 'KEEP', { z: 10, w: 900, c: GREEN, ls: 1 }) + tx(46, 158, 'CHANGE', { z: 10, w: 900, c: ORG, ls: 1 });
        [['Transplanting on day 21', 104], ['Spraying at 6 AM', 128]].forEach(([s, y], i) => { o += an('k-mv', { d: 0.9 + i * 0.25, fx: -20 }, ok(54, y, 8, 0.9 + i * 0.25) + tx(70, y + 4, s, { z: 12, w: 800 })); });
        [['Plant one week earlier', 176], ['Less urea on Lot 3', 200]].forEach(([s, y], i) => { o += an('k-mv', { d: 1.5 + i * 0.25, fx: -20 }, ci(54, y, 8, ORG) + ic('arrow', 47, y - 7, 14, WHITE, 3.2) + tx(70, y + 4, s, { z: 12, w: 800 })); });
        return o + res('Do better next season', 2.4, { ic: 'star' });
    } };

    SC._ = { h: LEAF, f: () => card(60, 40, 200, 160) + an('k-p', { d: 0.3 }, tile('sprout', 160, 120, 40, '#e9f4df', GREEN, 2)) };

    /* ---------- the moves, scoped to the slide that is on ---------- */
    const CSS = `
.hs{position:absolute;inset:0;width:100%;height:100%;overflow:visible;font-family:inherit}
.hs-fit *{animation:none!important}
.hs .k-p,.hs .k-u,.hs .k-dn,.hs .k-gy,.hs .k-gx,.hs .k-gxl,.hs .k-gxr,.hs .k-mv,.hs .k-mvl,.hs .k-sweep,.hs .k-wipe,.hs .k-flip,.hs .k-rot,.hs .k-rot2,.hs .k-bin,.hs .k-lid,.hs .k-pl,.hs .k-rg,.hs .k-rc,.hs .k-fl,.hs .k-tn,.hs .k-sw,.hs .k-sh,.hs .k-wv,.hs .k-fall,.hs .k-bub,.hs .k-pour,.hs .k-gone,.hs .k-up{transform-box:fill-box;transform-origin:center}
.hs .k-gy,.hs .k-sw{transform-origin:50% 100%}
.hs .k-gx,.hs .k-gxl{transform-origin:0 50%}
.hs .k-gxr,.hs .k-wipe{transform-origin:100% 50%}
.hs .k-lid{transform-origin:0 100%}
.hs .k-dr{stroke-dasharray:1 1}
.hs .k-rg,.hs .k-rc,.hs .k-tmp,.hs .k-out,.hs .k-bub,.hs .k-pour,.hs .k-gone,.hs .k-wipe{opacity:0}
.hs .k-wipe{transform:scaleX(0)}
.hs .k-dim{opacity:var(--o,.3)}
.is-on>.hs-stage .k-p{animation:hsPop .6s cubic-bezier(.34,1.56,.64,1) var(--d,0s) both}
.is-on>.hs-stage .k-u{animation:hsUp .65s cubic-bezier(.22,1,.36,1) var(--d,0s) both}
.is-on>.hs-stage .k-dn{animation:hsDn .65s cubic-bezier(.22,1,.36,1) var(--d,0s) both}
.is-on>.hs-stage .k-f{animation:hsFade var(--t,.6s) ease var(--d,0s) both}
.is-on>.hs-stage .k-dr{animation:hsDraw var(--t,1.1s) cubic-bezier(.65,0,.35,1) var(--d,0s) both}
.is-on>.hs-stage .k-gy{animation:hsGy var(--t,.8s) cubic-bezier(.22,1,.36,1) var(--d,0s) both}
.is-on>.hs-stage .k-gx{animation:hsGx var(--t,.8s) cubic-bezier(.22,1,.36,1) var(--d,0s) both}
.is-on>.hs-stage .k-gxl,.is-on>.hs-stage .k-gxr{animation:hsGx var(--t,.8s) linear var(--d,0s) both}
.is-on>.hs-stage .k-mv{animation:hsMv var(--t,.9s) cubic-bezier(.22,1,.36,1) var(--d,0s) both}
.is-on>.hs-stage .k-mvl{animation:hsMv var(--t,.9s) linear var(--d,0s) both}
.is-on>.hs-stage .k-arc{animation:hsArc var(--t,1.2s) cubic-bezier(.65,0,.35,1) var(--d,0s) both}
.is-on>.hs-stage .k-tmp{animation:hsTmp var(--t,1.2s) ease var(--d,0s) both}
.is-on>.hs-stage .k-out{animation:hsOut .5s ease var(--d,0s) both}
.is-on>.hs-stage .k-up{animation:hsRise .6s ease var(--d,0s) both}
.is-on>.hs-stage .k-dim{animation:hsDim .6s ease var(--d,0s) both}
.is-on>.hs-stage .k-gone{animation:hsGone .6s ease var(--d,0s) both}
.is-on>.hs-stage .k-sweep{animation:hsSweep var(--t,1.4s) cubic-bezier(.45,0,.55,1) var(--d,0s) both}
.is-on>.hs-stage .k-wipe{animation:hsWipe var(--t,1s) steps(10,end) var(--d,0s) both}
.is-on>.hs-stage .k-flip{animation:hsFlip .6s cubic-bezier(.22,1,.36,1) var(--d,0s) both}
.is-on>.hs-stage .k-rot{animation:hsRot var(--t,1.6s) cubic-bezier(.22,1,.36,1) var(--d,0s) both}
.is-on>.hs-stage .k-rot2{animation:hsRot2 var(--t,1.6s) cubic-bezier(.22,1,.36,1) var(--d,0s) both}
.is-on>.hs-stage .k-bin{animation:hsBin var(--t,4s) ease-in-out var(--d,0s) both}
.is-on>.hs-stage .k-lid{animation:hsLid var(--t,4s) ease-in-out var(--d,0s) both}
.is-on>.hs-stage .k-pl{animation:hsPulse 1.8s ease-in-out var(--d,0s) infinite}
.is-on>.hs-stage .k-rg{animation:hsRing 2.2s ease-out var(--d,0s) infinite}
.is-on>.hs-stage .k-rc{animation:hsRingC 2.2s ease-out var(--d,0s) infinite}
.is-on>.hs-stage .k-fl{animation:hsFloat 3.2s ease-in-out var(--d,0s) infinite}
.is-on>.hs-stage .k-tn{animation:hsTurn var(--t,8s) linear infinite}
.is-on>.hs-stage .k-sw{animation:hsSway 2.6s ease-in-out var(--d,0s) infinite alternate}
.is-on>.hs-stage .k-bl{animation:hsBlink 1s ease-in-out var(--d,0s) infinite}
.is-on>.hs-stage .k-sh{animation:hsShuttle var(--t,3s) ease-in-out var(--d,0s) infinite alternate}
.is-on>.hs-stage .k-wv{animation:hsWave .5s ease-in-out var(--d,0s) infinite alternate}
.is-on>.hs-stage .k-fall{animation:hsFall var(--t,1.1s) linear var(--d,0s) infinite}
.is-on>.hs-stage .k-bub{animation:hsBub 2.2s ease-in var(--d,0s) infinite}
.is-on>.hs-stage .k-pour{animation:hsPour 1s ease-in var(--d,0s) infinite}
@keyframes hsPop{from{opacity:0;transform:scale(.4)}to{opacity:1;transform:none}}
@keyframes hsUp{from{opacity:0;transform:translateY(18px)}to{opacity:1;transform:none}}
@keyframes hsDn{from{opacity:0;transform:translateY(-22px)}to{opacity:1;transform:none}}
@keyframes hsFade{from{opacity:0}to{opacity:1}}
@keyframes hsDraw{from{stroke-dashoffset:1}to{stroke-dashoffset:0}}
@keyframes hsGy{from{transform:scaleY(0)}to{transform:none}}
@keyframes hsGx{from{transform:scaleX(0)}to{transform:none}}
@keyframes hsMv{from{opacity:var(--fo,0);transform:translate(var(--fx,0),var(--fy,0)) scale(var(--fs,1))}to{opacity:1;transform:none}}
@keyframes hsArc{from{stroke-dashoffset:var(--f,1)}to{stroke-dashoffset:0}}
@keyframes hsTmp{0%{opacity:0}15%{opacity:1}80%{opacity:1}100%{opacity:0}}
@keyframes hsOut{from{opacity:1}to{opacity:0}}
@keyframes hsRise{from{transform:none}to{transform:translateY(-14px)}}
@keyframes hsDim{from{opacity:1}to{opacity:var(--o,.3)}}
@keyframes hsGone{from{opacity:1;transform:none}to{opacity:0;transform:scale(.2)}}
@keyframes hsSweep{0%{opacity:0;transform:none}12%{opacity:1}88%{opacity:1}100%{opacity:0;transform:translate(var(--tx,0),var(--ty,0))}}
@keyframes hsWipe{from{opacity:1;transform:none}to{opacity:1;transform:scaleX(0)}}
@keyframes hsFlip{from{opacity:0;transform:scaleX(0)}to{opacity:1;transform:none}}
@keyframes hsRot{from{transform:rotate(-300deg)}to{transform:none}}
@keyframes hsRot2{from{transform:rotate(-60deg)}to{transform:none}}
@keyframes hsBin{0%{transform:none;opacity:1}28%{transform:translateY(108px) scale(.25);opacity:0}62%{transform:translateY(108px) scale(.25);opacity:0}86%{transform:translateY(-6px);opacity:1}100%{transform:none;opacity:1}}
@keyframes hsLid{0%,6%{transform:none}14%,26%{transform:rotate(-28deg)}34%,60%{transform:none}66%,78%{transform:rotate(-28deg)}86%,100%{transform:none}}
@keyframes hsPulse{0%,100%{transform:none}50%{transform:scale(1.1)}}
@keyframes hsRing{0%{opacity:.75;transform:none}100%{opacity:0;transform:scale(1.1,1.55)}}
@keyframes hsRingC{0%{opacity:.8;transform:none}100%{opacity:0;transform:scale(1.9)}}
@keyframes hsFloat{0%,100%{transform:none}50%{transform:translateY(-5px)}}
@keyframes hsTurn{to{transform:rotate(360deg)}}
@keyframes hsSway{from{transform:rotate(-3deg)}to{transform:rotate(3deg)}}
@keyframes hsBlink{0%,100%{opacity:.25}50%{opacity:1}}
@keyframes hsShuttle{from{transform:none}to{transform:translate(var(--tx,0),var(--ty,0))}}
@keyframes hsWave{from{transform:scaleY(.25)}to{transform:none}}
@keyframes hsFall{0%{opacity:0;transform:translateY(-6px)}25%{opacity:1}100%{opacity:0;transform:translateY(14px)}}
@keyframes hsBub{0%{opacity:0;transform:none}20%{opacity:.9}100%{opacity:0;transform:translateY(-70px)}}
@keyframes hsPour{0%{opacity:0;transform:none}15%{opacity:1}85%{opacity:1}100%{opacity:0;transform:translate(var(--tx,0),var(--ty,0))}}
@media (prefers-reduced-motion:reduce){.hs *{animation:none!important}}
`;

    /* ---------- painting ---------- */
    if (!document.getElementById('hs-css')) {
        const st = document.createElement('style');
        st.id = 'hs-css';
        st.textContent = CSS;
        document.head.appendChild(st);
    }
    const counters = new WeakMap();
    const count = (slide) => {
        if (reduce || !slide) return;
        slide.querySelectorAll('[data-n]').forEach((el) => {
            const to = parseFloat(el.dataset.n), from = parseFloat(el.dataset.from || '0'), f = +(el.dataset.f || 0), pre = el.dataset.pre || '', suf = el.dataset.suf || '';
            const t0 = performance.now() + parseFloat(el.dataset.d || '0') * 1000, dur = 1100, run = {};
            counters.set(el, run);
            el.textContent = fmt(from, f, pre, suf);
            const step = (now) => {
                if (counters.get(el) !== run) return;
                if (!slide.classList.contains('is-on')) { el.textContent = fmt(to, f, pre, suf); return; }
                const k = Math.min(1, Math.max(0, (now - t0) / dur)), e = 1 - Math.pow(1 - k, 3);
                el.textContent = fmt(from + (to - from) * e, f, pre, suf);
                if (k < 1) requestAnimationFrame(step);
            };
            requestAnimationFrame(step);
        });
    };
    const paint = (slide) => {
        if (!slide || slide.dataset.hsDone) return;
        const stage = slide.querySelector('.hs-stage');
        if (!stage) return;
        const sc = SC[slide.dataset.hs] || SC._;
        let body = '';
        try { body = sc.f(); } catch (_) { body = SC._.f(); }
        slide.style.setProperty('--hs-hue', sc.h);
        stage.innerHTML = `<svg class="hs hs-fit" viewBox="8 0 304 280" preserveAspectRatio="xMidYMid meet" aria-hidden="true" focusable="false">${body}</svg>`;
        // Fitted to what is drawn (each picture leaves a different margin), so it fills the slide's width: measured in
        // its finished state with the moves held, before the first frame shows anything.
        // Fitted the same distance either side of x 160, the line every picture is drawn on (its answer pill sits there),
        // so the picture stays in the middle of the phone even when a chip, a cloud or a part that fades out reaches
        // further on one side than the other (2026-12-15, the owner: "some slides are not centered in the phone").
        const svg = stage.firstElementChild;
        try {
            const b = svg.getBBox(), pad = 5, mid = 160;
            const half = Math.max(mid - b.x, b.x + b.width - mid) + pad;
            if (b.width > 60 && b.height > 60) {
                svg.setAttribute('viewBox', [mid - half, b.y - pad, half * 2, b.height + pad * 2].map((v) => v.toFixed(1)).join(' '));
                // The stage takes the picture's own shape, so the slide's words sit just under it with no empty band
                // between (2026-12-16, the owner: "there is a huge space padding on top and before the feature name").
                stage.style.aspectRatio = `${(half * 2).toFixed(1)} / ${(b.height + pad * 2).toFixed(1)}`;
            }
        } catch (_) { /* not drawn yet: the plain box stays */ }
        svg.classList.remove('hs-fit');
        slide.dataset.hsDone = '1';
        if (slide.classList.contains('is-on')) count(slide);
    };
    // Only the slide on and its two neighbours keep a drawing: a visitor who watches all 59 would otherwise carry
    // thousands of moving parts. A cleared slide is drawn again when its turn comes.
    const trim = (on) => {
        const all = [...on.parentElement.querySelectorAll('[data-hs]')], i = all.indexOf(on), n = all.length;
        all.forEach((s, k) => {
            const far = Math.min(Math.abs(k - i), n - Math.abs(k - i)) > 1;
            if (!far || !s.dataset.hsDone) return;
            const stage = s.querySelector('.hs-stage');
            if (stage) stage.innerHTML = '';
            delete s.dataset.hsDone;
        });
    };
    window.hsPaint = paint;
    window.hsScenes = Object.keys(SC).filter((k) => k !== '_');
    document.addEventListener('hs:on', (e) => { paint(e.target); count(e.target); trim(e.target); });
    // The first picture in a task of its own, after this file's own start (2026-12-24 PageSpeed: the two in one were
    // the home page's longest task while it loads).
    setTimeout(() => document.querySelectorAll('[data-hs][data-warm]').forEach(paint), 0);
})();
