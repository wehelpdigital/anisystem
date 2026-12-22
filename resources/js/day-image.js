/*
 * SAVE AS IMAGE: a day of the season board, or one task, drawn as a picture
 * the farmer sends to a worker (the owner, 2026-12-22: "save that day and
 * tasks inside as an image so that i can easily send it to my worker").
 *
 * Drawn by hand on a canvas from what the board already shows: no service, no
 * request, so it works without signal, and nothing is left of a photo of the
 * screen (buttons, folds, dark colours). MONEY IS NEVER IN IT: no prices, no
 * pay, no expenses, because the picture leaves the farm's hands. Neither are
 * tasks hidden from presentations, the same rule "Email this day" follows.
 *
 * A messenger shrinks a very tall picture until nobody can read it, so a long
 * day becomes two or more pictures, cut between lines and never through one.
 *
 * A plain script (vite.config.js, PLAIN), loaded by board.js at the first tap.
 */
(() => {
    if (window.aneeDayImage) return;

    const $id = (id) => document.getElementById(id);
    const qsa = (sel, el) => [...(el || document).querySelectorAll(sel)];

    /* ================= 1. READING THE BOARD ================= */

    const clean = (s) => String(s || '').replace(/[\s\u00a0]+/g, ' ').trim();
    const bare = (html) => clean(String(html || '').replace(/<[^>]*>/g, ' ').replace(/&nbsp;/g, ' '));
    /** An element's words without some of its parts (prices, flags). */
    const words = (el, drop) => {
        if (!el) return '';
        const c = el.cloneNode(true);
        if (drop) c.querySelectorAll(drop).forEach((n) => n.remove());
        return clean(c.textContent);
    };
    const dateOf = (iso) => { const m = /^(\d{4})-(\d{2})-(\d{2})$/.exec(iso || ''); return m ? new Date(+m[1], m[2] - 1, +m[3]) : null; };
    const say = (d, o) => d.toLocaleDateString('en-US', o);

    function readCard(card) {
        const lots = qsa('.lot-tag', card).map((el) => ({
            name: el.dataset.lotName || clean(el.textContent),
            day: qsa('.lot-tag-das', el).map((d) => words(d).replace(/●/g, '·')).join(' '),
            color: el.style.background || el.style.backgroundColor || '#4a7c2c',
        }));
        const chips = [];
        const pill = card.querySelector('.activity-card-badges .pill');
        if (pill?.classList.contains('pill-critical')) chips.push({ t: 'Critical', bg: '#b42318', fg: '#ffffff' });
        else if (pill?.classList.contains('pill-high')) chips.push({ t: 'High priority', bg: '#fde7c8', fg: '#8a4b08' });
        qsa('.activity-card-badges > .badge', card).forEach((b) => {
            if (b.matches('.hide-activity-tag, .range-badge')) return;
            const t = words(b, '.item-tag-price, svg');
            if (!t) return;
            const blue = b.matches('.water-task-badge'), sun = b.matches('.day-zero-badge, .transplant-badge');
            chips.push({ t, bg: blue ? '#dcecfa' : (sun ? '#fff0c2' : '#e6f2d9'), fg: blue ? '#1c5d94' : (sun ? '#7a5200' : '#33591a') });
        });
        const from = dateOf(card.dataset.targetDate), to = dateOf(card.dataset.targetEndDate);
        if (from && to && to > from) {
            chips.push({ t: 'Until ' + say(to, { month: 'short', day: 'numeric' }) + ' (' + (Math.round((to - from) / 864e5) + 1) + ' days)', bg: '#ebe9e4', fg: '#44403a' });
        }
        const time = words(card.querySelector('.meta-time'));
        if (time && !/no set time/i.test(time)) chips.push({ t: time, bg: '#ebe9e4', fg: '#44403a' });

        let workers = qsa('.act-inline-meta .worker-tag', card).map((w) => words(w, '.w-forced'));
        if (!workers.length) workers = qsa('.act-check-row:not(.is-out) .act-check-name', card).map((w) => words(w, '.w-forced'));

        return {
            title: clean(card.querySelector('.activity-card-title')?.textContent) || 'Task',
            lots,
            chips,
            done: card.dataset.isDone === '1',
            variety: qsa('.lot-meta-tag', card).map((v) => clean(v.textContent)).filter(Boolean),
            desc: card.querySelector('.activity-description-content')?.innerHTML || '',
            items: qsa('.activity-meta .material-tag', card).map((m) => {
                const t = words(m, '.item-tag-price');
                const q = /^(.*\S)\s*×\s*(\d[\d.,]*.*)$/.exec(t);
                // No amount in the plan reads "0 kg" on the board; nobody is told to bring none.
                return q ? { n: q[1], q: parseFloat(q[2].replace(/,/g, '')) > 0 ? q[2] : '' } : { n: t, q: '' };
            }).filter((i) => i.n),
            workers: workers.filter(Boolean),
            checks: qsa('.act-rem-row', card).map((r) => ({ t: words(r.querySelector('.act-rem-name')), done: !!r.querySelector('input')?.checked })).filter((r) => r.t),
            photos: qsa('.activity-card-images > img', card).map((i) => i.currentSrc || i.src).filter(Boolean),
        };
    }

    function readDay(date) {
        const group = document.querySelector(`#activitiesList .date-group[data-date="${date}"]`);
        const parts = [];
        if (!group) return parts;
        // In the order they stand on the board, notes where they were placed.
        qsa('.activity-card[data-id], .inline-note, .date-note-block', group).forEach((el) => {
            if (el.matches('.activity-card')) {
                if (el.dataset.isHidden === '1' || el.classList.contains('filter-hidden')) return;
                parts.push({ task: readCard(el) });
                return;
            }
            if (el.style.display === 'none') return;
            const body = el.querySelector('.inline-note-body, .date-note-inner');
            const title = clean(el.dataset.title);
            if (clean(body?.textContent) || title) parts.push({ note: { title, html: body ? body.innerHTML : '' } });
        });
        return parts;
    }

    /* ================= 2. WORDS INTO LINES ================= */

    const BODY = '"Nunito Sans", ui-sans-serif, system-ui, -apple-system, "Segoe UI", Roboto, sans-serif, "Apple Color Emoji", "Segoe UI Emoji", "Noto Color Emoji"';
    const HEAD = '"Instrument Sans", ' + BODY;
    const font = (size, weight, o) => `${o?.i ? 'italic ' : ''}${weight} ${size}px ${o?.head ? HEAD : BODY}`;
    const ruler = document.createElement('canvas').getContext('2d');
    const wide = (t, f) => { ruler.font = f; return ruler.measureText(t).width; };

    /** Rich text (the editor's html) as paragraphs of runs: { runs:[{t,b,i,u}], depth, mark, tight }. */
    function paragraphs(html) {
        const doc = new DOMParser().parseFromString('<body>' + (html || '') + '</body>', 'text/html');
        const out = [];
        let cur = null;
        const end = () => { if (cur && cur.runs.some((r) => r.t.trim())) out.push(cur); cur = null; };
        const add = (t, st) => {
            if (!cur) { if (!t.trim()) return; cur = { runs: [], depth: st.depth, mark: '', tight: !!st.tight }; }
            if (!cur.runs.length) t = t.replace(/^\s+/, '');
            if (t) cur.runs.push({ t, b: st.b, i: st.i, u: st.u });
        };
        const walk = (node, given) => {
            let st = given;
            node.childNodes.forEach((n) => {
                if (n.nodeType === 3) { add(n.nodeValue.replace(/[\s\u00a0\u200b\ufeff]+/g, ' '), st); return; }
                if (n.nodeType !== 1) return;
                const tag = n.tagName;
                if (/^(IMG|VIDEO|AUDIO|IFRAME|SCRIPT|STYLE|BUTTON|SVG)$/i.test(tag)) return;
                if (tag === 'BR') { end(); st = { ...st, tight: true }; return; }
                if (tag === 'UL' || tag === 'OL') {
                    end();
                    let no = parseInt(n.getAttribute('start') || '1', 10) || 1;
                    [...n.children].forEach((li) => {
                        end();
                        const inside = { ...st, depth: st.depth + 1, tight: true };
                        if (li.tagName === 'LI') cur = { runs: [], depth: inside.depth, mark: tag === 'OL' ? (no++) + '.' : '•', tight: true };
                        walk(li, inside);
                        end();
                    });
                    return;
                }
                if (/^(TD|TH)$/.test(tag)) { if (cur && cur.runs.length) add(' · ', st); walk(n, { ...st, b: st.b || tag === 'TH' }); return; }
                const fw = n.style ? n.style.fontWeight : '';
                const inner = {
                    ...st,
                    b: st.b || /^(B|STRONG|H[1-6])$/.test(tag) || fw === 'bold' || parseInt(fw, 10) >= 600,
                    i: st.i || /^(I|EM)$/.test(tag),
                    u: st.u || tag === 'U',
                };
                const block = /^(P|DIV|H[1-6]|BLOCKQUOTE|PRE|TABLE|TBODY|THEAD|TR|FIGURE|FIGCAPTION|SECTION|ARTICLE|HR)$/.test(tag);
                // The first block of a list item is the item itself, not a line under its dot.
                if (block && !(cur && cur.mark && !cur.runs.length)) end();
                walk(n, inner);
                if (block) end();
            });
        };
        walk(doc.body, { depth: 0 });
        end();
        return out;
    }

    /** Runs of words into lines no wider than max: [{ segs:[{t,f,x,w,u}], w }]. */
    function lines(runs, max, size, o = {}) {
        const all = [];
        let word = null;
        runs.forEach((r) => {
            const f = font(size, r.b ? (o.bold || 800) : (o.weight || 500), { i: r.i, head: o.head });
            r.t.split(/(\s+)/).forEach((p) => {
                if (!p) return;
                if (/^\s+$/.test(p)) { word = null; all.push({ gap: wide(' ', f) }); return; }
                if (!word) all.push(word = { segs: [], w: 0 });
                const w = wide(p, f);
                word.segs.push({ t: p, f, w, u: r.u });
                word.w += w;
            });
        });
        const out = [];
        let line = { segs: [], w: 0 }, gap = 0;
        const put = (segs) => segs.forEach((s) => { line.segs.push({ ...s, x: line.w }); line.w += s.w; });
        const next = () => { if (line.segs.length) out.push(line); line = { segs: [], w: 0 }; gap = 0; };
        all.forEach((a) => {
            if (a.gap !== undefined) { if (line.segs.length) gap = a.gap; return; }
            if (line.segs.length && line.w + gap + a.w > max) next();
            if (a.w <= max) { line.w += gap; gap = 0; put(a.segs); return; }
            // One word longer than the line (a web address): cut by the letter.
            a.segs.forEach((s) => {
                let bit = '';
                const drop = () => { if (bit) put([{ t: bit, f: s.f, w: wide(bit, s.f), u: s.u }]); bit = ''; };
                for (const ch of s.t) {
                    if (bit && line.w + wide(bit + ch, s.f) > max) { drop(); next(); }
                    bit += ch;
                }
                drop();
            });
        });
        next();
        return out;
    }

    /* ================= 3. ROWS, PAGES, PAINT ================= */

    const W = 1080, EDGE = 40, PAD = 44;               // the picture, its margin, a card's own margin
    const X = EDGE + PAD, TEXT_W = W - 2 * (EDGE + PAD);
    const INK = '#1f2a16', SOFT = '#5c6b4f', LINE = '#e4eadc', PAPER = '#eef3e7';

    const box = (g, x, y, w, h, r) => {
        r = Math.min(r, w / 2, h / 2);
        g.beginPath(); g.moveTo(x + r, y);
        g.arcTo(x + w, y, x + w, y + h, r); g.arcTo(x + w, y + h, x, y + h, r);
        g.arcTo(x, y + h, x, y, r); g.arcTo(x, y, x + w, y, r); g.closePath();
    };
    const write = (g, line, x, y, color) => line.segs.forEach((s) => {
        g.font = s.f; g.fillStyle = color;
        g.fillText(s.t, x + s.x, y);
        if (s.u) g.fillRect(x + s.x, y + 5, s.w, 2.5);
    });
    const cut = (t, f, max) => {
        if (wide(t, f) <= max) return t;
        let s = t;
        while (s.length > 1 && wide(s + '…', f) > max) s = s.slice(0, -1);
        return s.trimEnd() + '…';
    };

    /** What the picture says, as a list of rows: { h, card, keep, gap, draw(g, y) }. */
    function rowsOf(parts, show, photos) {
        const rows = [];
        const many = parts.filter((p) => p.task).length > 1;
        let no = 0;
        const gap = (card, h, keep) => rows.push({ h, card, keep, gap: true, draw() {} });
        const text = (card, runs, size, o = {}) => {
            const lh = Math.round(size * (o.lh || 1.42)), x = X + (o.x || 0);
            // A short paragraph stays in one piece (whole); a long one may be cut between its lines.
            lines(runs, TEXT_W - (o.x || 0), size, o).forEach((ln, i, all) => rows.push({
                h: lh, card, keep: o.keep || (all.length < 6 && i < all.length - 1),
                draw: (g, y) => {
                    if (!i && o.mark) { g.font = font(size, 700); g.fillStyle = card.accent; g.fillText(o.mark, x - o.markW, y + lh * .74); }
                    write(g, ln, x, y + lh * .74, o.color || INK);
                },
            }));
        };
        const rich = (card, html, color) => paragraphs(html).forEach((p, i, all) => {
            // "Spray mixed per knapsack:" belongs with the list under it.
            const heads = (q) => !!q && (/:\s*$/.test(q.runs.map((r) => r.t).join('')) || q.runs.every((r) => r.b || !r.t.trim()));
            if (i) gap(card, p.tight ? 6 : 18, heads(all[i - 1]));
            text(card, p.runs, 36, { x: p.depth * 42, mark: p.mark, markW: p.mark.length > 1 ? 20 + p.mark.length * 9 : 28, color, keep: i < all.length - 1 && heads(p) });
        });
        const label = (card, t) => {
            gap(card, 26, true);
            text(card, [{ t }], 29, { weight: 800, color: card.accent, keep: true, lh: 1.5 });
            gap(card, 4, true);
        };
        const chipRow = (card, chips, size, high, round) => {
            const f = font(size, 800);
            let x = 0, row = [];
            const out = () => {
                if (!row.length) return;
                const r = row;
                row = []; x = 0;
                rows.push({ h: high + 10, card, keep: true, draw: (g, y) => r.forEach((c) => {
                    g.fillStyle = c.bg; box(g, X + c.x, y, c.w, high, round); g.fill();
                    g.font = f; g.fillStyle = c.fg; g.fillText(c.t, X + c.x + size * .62, y + high / 2 + size * .35);
                }) });
            };
            chips.forEach((c) => {
                const t = cut(c.t, f, TEXT_W - size * 1.24), w = wide(t, f) + size * 1.24;
                if (x && x + w > TEXT_W) out();
                row.push({ ...c, t, x, w });
                x += w + 10;
            });
            out();
        };

        parts.forEach((p) => {
            if (p.note) {
                if (!show.notes) return;
                const card = { accent: '#8a6500', bg: '#fff6d6', bar: '#f0c33c' };
                if (rows.length) gap(null, 26);
                gap(card, 28, true);
                text(card, [{ t: p.note.title || 'Note' }], 32, { weight: 800, color: card.accent, keep: true });
                if (bare(p.note.html)) { gap(card, 4, true); rich(card, p.note.html, '#3f3512'); }
                gap(card, 32);
                return;
            }

            const t = p.task, card = { accent: '#4a7c2c', bg: '#ffffff', bar: t.lots[0]?.color || '#9aa88c' };
            no += 1;
            if (rows.length) gap(null, 26);
            gap(card, 36, true);
            const top = [];
            if (many) top.push({ t: String(no), bg: INK, fg: '#ffffff' });
            t.lots.forEach((l) => top.push({ t: l.name + (l.day ? ' · ' + l.day : ''), bg: l.color, fg: '#ffffff' }));
            if (t.done) top.push({ t: 'Done ✓', bg: '#2f7d32', fg: '#ffffff' });
            if (top.length) { chipRow(card, top, 30, 54, 16); gap(card, 8, true); }
            text(card, [{ t: t.title }], 48, { weight: 700, head: true, lh: 1.26, keep: true });
            const under = t.chips.concat(t.variety.map((v) => ({ t: v, bg: '#f0f0ec', fg: '#5b594f' })));
            if (under.length) { gap(card, 14, true); chipRow(card, under, 27, 48, 24); }

            if (show.details && bare(t.desc)) { gap(card, 16, true); rich(card, t.desc); }

            t.checks.forEach((c, i) => {
                gap(card, i ? 8 : 20);
                const lh = 52;
                lines([{ t: c.t }], TEXT_W - 58, 36).forEach((ln, k) => rows.push({ h: lh, card, draw: (g, y) => {
                    if (!k) {
                        g.lineWidth = 3.5; g.strokeStyle = c.done ? '#2f7d32' : '#a9b59c'; g.fillStyle = c.done ? '#2f7d32' : '#ffffff';
                        box(g, X + 2, y + 8, 36, 36, 9); g.fill(); g.stroke();
                        if (c.done) {
                            g.strokeStyle = '#ffffff'; g.lineWidth = 5;
                            g.beginPath(); g.moveTo(X + 11, y + 27); g.lineTo(X + 18, y + 34); g.lineTo(X + 30, y + 19); g.stroke();
                        }
                    }
                    write(g, ln, X + 58, y + lh * .72, c.done ? SOFT : INK);
                } }));
            });

            if (show.items && t.items.length) {
                label(card, 'Bring');
                const qf = font(34, 800);
                t.items.forEach((it, i) => {
                    const q = it.q ? cut(it.q, qf, TEXT_W * .5) : '', qw = q ? wide(q, qf) + 30 : 0;
                    const ls = lines([{ t: it.n }], TEXT_W - qw, 34, { weight: 600 });
                    ls.forEach((ln, k) => rows.push({ h: 46 + (k ? 0 : 8) + (k === ls.length - 1 ? 12 : 0), card, draw: (g, y) => {
                        const base = y + (k ? 0 : 8) + 36;
                        if (!k && i) { g.fillStyle = LINE; g.fillRect(X, y - 2, TEXT_W, 2); }
                        write(g, ln, X, base, INK);
                        if (!k && q) { g.font = qf; g.fillStyle = INK; g.textAlign = 'right'; g.fillText(q, X + TEXT_W, base); g.textAlign = 'left'; }
                    } }));
                });
            }

            if (show.workers && t.workers.length) {
                label(card, t.workers.length > 1 ? 'Workers' : 'Worker');
                chipRow(card, t.workers.map((w) => ({ t: w, bg: '#eef1ea', fg: '#33402a' })), 31, 56, 28);
            }

            const pics = show.photos ? t.photos.map((u) => photos.get(u)).filter(Boolean) : [];
            if (pics.length) {
                gap(card, 22);
                const two = pics.length > 1, pw = two ? (TEXT_W - 16) / 2 : TEXT_W;
                for (let i = 0; i < pics.length; i += two ? 2 : 1) {
                    const pair = pics.slice(i, i + (two ? 2 : 1));
                    const h = two ? Math.round(pw * .78) : Math.min(1100, Math.round(pw * pair[0].naturalHeight / pair[0].naturalWidth));
                    rows.push({ h: h + 14, card, draw: (g, y) => pair.forEach((im, k) => {
                        const x = X + k * (pw + 16), s = Math.max(pw / im.naturalWidth, h / im.naturalHeight);
                        const sw = pw / s, sh = h / s;
                        g.save(); box(g, x, y, pw, h, 20); g.clip();
                        g.drawImage(im, (im.naturalWidth - sw) / 2, (im.naturalHeight - sh) / 2, sw, sh, x, y, pw, h);
                        g.restore();
                    }) });
                }
            }
            gap(card, 38);
        });
        return rows;
    }

    const ONE = 2750, SEVERAL = 2150;   // the tallest single picture, and about how tall each of several is
    const sum = (rows) => rows.reduce((s, r) => s + r.h, 0);
    function pagesOf(rows) {
        const total = sum(rows);
        if (total <= ONE) return [rows];
        const limit = total / Math.ceil(total / SEVERAL) + 150;
        const blank = (card, h) => ({ h, card, gap: true, draw() {} });
        const pages = [];
        let page = [];
        rows.forEach((r) => {
            if (page.some((x) => !x.gap) && sum(page) + r.h > limit) {
                // A heading never stands at the foot of a picture without what it heads.
                const over = [];
                while (page.length && page[page.length - 1].keep) over.unshift(page.pop());
                if (!page.some((x) => !x.gap)) page.push(...over.splice(0));
                while (page.length && !page[page.length - 1].card) page.pop();
                const last = page[page.length - 1], first = over[0] || r;
                const through = !!first.card && last.card === first.card;
                if (through) page.push(blank(last.card, 30));
                pages.push(page);
                page = through ? [{ ...blank(first.card, 32), carried: true }] : [];
                while (through && over[0]?.gap) over.shift();
                page.push(...over);
            }
            if (!page.length && !r.card) return;    // no empty space at the top
            if (r.gap && page.length === 1 && page[0].carried) return;
            page.push(r);
        });
        if (page.some((r) => !r.gap)) pages.push(page);
        return pages;
    }

    function paint(page, at, of, head) {
        const headH = at ? 92 : 214 + (head.titleLines.length - 1) * 70;
        const H = Math.ceil(EDGE + headH + 28 + sum(page) + 96);
        const c = document.createElement('canvas');
        c.width = W; c.height = H;
        const g = c.getContext('2d');
        g.textBaseline = 'alphabetic';
        g.fillStyle = PAPER; g.fillRect(0, 0, W, H);

        // The day it is for, said once and large.
        const grad = g.createLinearGradient(0, EDGE, W, EDGE + headH);
        grad.addColorStop(0, '#28521a'); grad.addColorStop(1, '#5a8f34');
        g.fillStyle = grad; box(g, EDGE, EDGE, W - 2 * EDGE, headH, 32); g.fill();
        if (at) {
            const f = font(36, 700, { head: true });
            g.fillStyle = '#ffffff'; g.font = f; g.fillText(cut(head.short, f, TEXT_W - 150), X, EDGE + 58);
            g.textAlign = 'right'; g.font = font(30, 700); g.fillStyle = '#dcebcb'; g.fillText(`${at + 1} of ${of}`, X + TEXT_W, EDGE + 57); g.textAlign = 'left';
        } else {
            const f = font(31, 700), low = EDGE + 130 + (head.titleLines.length - 1) * 70;
            g.fillStyle = '#dcebcb'; g.font = f; g.fillText(cut(head.season, f, TEXT_W), X, EDGE + 62);
            head.titleLines.forEach((ln, i) => write(g, ln, X, EDGE + 130 + i * 70, '#ffffff'));
            g.fillStyle = '#ffe08a'; g.font = font(31, 800); g.fillText(head.sub + (of > 1 ? ` · 1 of ${of}` : ''), X, low + 52);
        }

        // Each card's paper first, then what stands on it.
        let y = EDGE + headH + 28;
        for (let i = 0; i < page.length;) {
            const card = page[i].card;
            let h = 0, j = i;
            while (j < page.length && page[j].card === card) h += page[j++].h;
            if (card) {
                g.save(); g.shadowColor = 'rgba(40,60,20,.13)'; g.shadowBlur = 16; g.shadowOffsetY = 4;
                g.fillStyle = card.bg; box(g, EDGE, y, W - 2 * EDGE, h, 28); g.fill(); g.restore();
                g.save(); box(g, EDGE, y, W - 2 * EDGE, h, 28); g.clip(); g.fillStyle = card.bar; g.fillRect(EDGE, y, 13, h); g.restore();
            }
            for (let ry = y; i < j; i++) { page[i].draw(g, ry); ry += page[i].h; }
            y += h;
        }
        g.font = font(27, 700); g.fillStyle = '#6d7c5e'; g.textAlign = 'center';
        g.fillText('Farm plan made with anee.io', W / 2, H - 40);
        return c;
    }

    /* ================= 4. THE SHEET ================= */

    const PARTS = [['details', 'Details'], ['items', 'What to bring'], ['workers', 'Workers'], ['notes', 'Notes'], ['photos', 'Photos']];
    const KEY = 'dayImageParts';
    const kept = () => { try { return JSON.parse(localStorage.getItem(KEY) || '{}') || {}; } catch (_) { return {}; } };
    let job = null;     // { parts, head, has, show, photos, files, urls }
    let turn = 0;       // of two drawings under way, only the later one is shown

    const loadPhoto = (src) => new Promise((ok) => {
        const im = new Image();
        const t = setTimeout(() => ok(null), 9000);
        im.crossOrigin = 'anonymous';   // a photo without leave to be read would lock the whole canvas
        im.onload = () => { clearTimeout(t); ok(im.naturalWidth ? im : null); };
        im.onerror = () => { clearTimeout(t); ok(null); };
        im.src = src;
    });

    async function draw() {
        const j = job, no = ++turn, stage = $id('dayImageStage');
        stage.classList.add('is-working');
        busy(true);
        try {
            await Promise.all([font(36, 500), font(36, 700), font(36, 800), font(48, 700, { head: true })].map((f) => document.fonts?.load?.(f)?.catch(() => null)));
            if (j.show.photos && j.has.photos && !j.asked) {
                j.asked = true;
                const urls = [...new Set(j.parts.flatMap((p) => (p.task ? p.task.photos : [])))];
                (await Promise.all(urls.map(loadPhoto))).forEach((im, i) => { if (im) j.photos.set(urls[i], im); });
                j.missed = urls.length - j.photos.size;
            }
            if (no !== turn) return;
            // The date on one line where a little smaller does it; a long task name keeps its size and wraps.
            const big = [60, 56, 52].find((s) => wide(j.head.title, font(s, 700, { head: true })) <= TEXT_W) || 60;
            j.head.titleLines = lines([{ t: j.head.title }], TEXT_W, big, { weight: 700, head: true });
            const pages = pagesOf(rowsOf(j.parts, j.show, j.photos));
            const kind = j.show.photos && j.photos.size ? ['image/jpeg', 'jpg'] : ['image/png', 'png'];
            const files = [];
            for (let i = 0; i < pages.length; i++) {
                const c = paint(pages[i], i, pages.length, j.head);
                const blob = await new Promise((ok) => c.toBlob(ok, kind[0], .92));
                if (!blob) throw new Error('no picture');
                files.push(new File([blob], j.head.file + (pages.length > 1 ? ' ' + (i + 1) : '') + '.' + kind[1], { type: kind[0] }));
                c.width = 0; c.height = 0;      // an iPhone holds on to a canvas until it is told
            }
            if (no !== turn) return;
            (j.urls || []).forEach((u) => URL.revokeObjectURL(u));
            j.files = files;
            j.urls = files.map((f) => URL.createObjectURL(f));
            stage.innerHTML = j.urls.map((u, i) => `<figure class="di-pic"><img src="${u}" alt="Picture ${i + 1} of ${files.length}">${files.length > 1 ? `<figcaption>${i + 1} of ${files.length}</figcaption>` : ''}</figure>`).join('');
            const bits = [];
            if (files.length > 1) bits.push(`This is long, so it is ${files.length} pictures. That keeps the words big enough to read.`);
            if (j.show.photos && j.missed) bits.push(j.missed === 1 ? 'One photo could not be added.' : `${j.missed} photos could not be added.`);
            bits.push('Prices and pay are left out.');
            $id('dayImageSay').textContent = bits.join(' ');
            busy(false);
        } catch (err) {
            if (no !== turn) return;
            j.files = null;
            stage.innerHTML = '<p class="di-none">The picture could not be made. Please close this and try again.</p>';
            $id('dayImageSay').textContent = '';
        } finally {
            if (no === turn) stage.classList.remove('is-working');
        }
    }

    /* A phone hands the picture to its own list of chats. A computer's share
       box has none of them, so there it is saved, or copied and pasted (the
       clipboard holds one picture at a time). */
    const onPhone = () => matchMedia('(pointer: coarse)').matches;
    const canShare = () => { try { return onPhone() && !!navigator.canShare?.({ files: job.files }); } catch (_) { return false; } };
    const canCopy = () => !!(!onPhone() && window.ClipboardItem && navigator.clipboard?.write && job.files.length === 1 && job.files[0].type === 'image/png');

    function busy(on) {
        const send = $id('dayImageSend'), save = $id('dayImageSave'), copy = $id('dayImageCopy');
        [send, save, copy].forEach((b) => { b.disabled = on; });
        if (on) return;
        const s = canShare();
        send.classList.toggle('hidden', !s);
        copy.classList.toggle('hidden', !canCopy());
        save.classList.toggle('btn-primary', !s);
        save.classList.toggle('btn-white', s);
        save.textContent = job.files.length > 1 ? 'Save images' : 'Save image';
    }

    async function save() {
        const { files, urls } = job;
        for (let i = 0; i < files.length; i++) {
            const a = document.createElement('a');
            a.href = urls[i]; a.download = files[i].name;
            document.body.appendChild(a); a.click(); a.remove();
            if (i < files.length - 1) await new Promise((r) => setTimeout(r, 450));   // a phone drops a second download that comes too soon
        }
        window.toast?.(files.length > 1 ? files.length + ' images saved.' : 'Image saved.');
    }

    document.addEventListener('click', async (e) => {
        const at = e.target.closest?.('#dayImageSheet [data-di-part], #dayImageSend, #dayImageSave, #dayImageCopy');
        if (!at || !job || at.disabled) return;
        const part = at.getAttribute('data-di-part');
        if (part) {
            job.show[part] = !job.show[part];
            at.setAttribute('aria-pressed', String(job.show[part]));
            try { localStorage.setItem(KEY, JSON.stringify({ ...kept(), [part]: job.show[part] })); } catch (_) { /* private mode */ }
            draw();
            return;
        }
        if (!job.files) return;
        if (at.id === 'dayImageSave') { save(); return; }
        if (at.id === 'dayImageCopy') {
            try {
                await navigator.clipboard.write([new ClipboardItem({ 'image/png': job.files[0] })]);
                window.toast?.('Image copied. Paste it in your chat.');
            } catch (_) { window.toast?.('Your browser did not allow copying. Save the image instead.', 'error'); }
            return;
        }
        try { await navigator.share({ files: job.files }); } catch (err) { if (err?.name !== 'AbortError') save(); }
    });

    /**
     * @param {{date?: string, id?: string|number, season: string}} what  a day of the board, or one task
     * @returns {boolean} false when there is nothing to draw
     */
    function open(what) {
        let parts, iso = what.date;
        if (what.id) {
            const card = document.querySelector(`#activitiesList .activity-card[data-id="${what.id}"]`);
            if (!card) return false;
            parts = [{ task: readCard(card) }];
            iso = card.dataset.targetDate || '';
        } else {
            parts = readDay(iso);
            if (!parts.length) return false;
        }
        const tasks = parts.filter((p) => p.task).map((p) => p.task);
        const d = dateOf(iso);
        const has = {
            details: tasks.some((t) => bare(t.desc)),
            items: tasks.some((t) => t.items.length),
            workers: tasks.some((t) => t.workers.length),
            notes: tasks.length > 0 && parts.some((p) => p.note),
            photos: tasks.some((t) => t.photos.length),
        };
        const was = kept(), show = {};
        PARTS.forEach(([k]) => { show[k] = was[k] !== false; });
        if (!tasks.length) show.notes = true;     // a day of notes alone is a picture of its notes
        (job?.urls || []).forEach((u) => URL.revokeObjectURL(u));
        const plain = (s) => clean(String(s || '').replace(/[\\/:*?"<>|#%.]+/g, ' ')).slice(0, 50).trim();
        const day = (o) => (d ? say(d, o) : 'No date yet');
        job = {
            parts, has, show, photos: new Map(), files: null, urls: null,
            head: {
                season: clean(what.season) || 'Farm plan',
                title: day({ weekday: 'long', month: 'long', day: 'numeric', year: 'numeric' }),
                short: day({ weekday: 'short', month: 'short', day: 'numeric', year: 'numeric' }),
                sub: !tasks.length ? 'Notes for the day' : (what.id ? 'Task details' : tasks.length + (tasks.length > 1 ? ' tasks' : ' task')),
                file: [d ? day({ month: 'short', day: 'numeric', year: 'numeric' }).replace(',', '') : '', plain(what.id ? tasks[0].title : what.season)].filter(Boolean).join(' '),
            },
        };
        const row = $id('dayImageParts');
        row.innerHTML = PARTS.filter(([k]) => has[k]).map(([k, t]) => `<button type="button" class="di-part" data-di-part="${k}" aria-pressed="${show[k]}"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>${t}</button>`).join('');
        row.hidden = !row.children.length;
        $id('dayImageStage').innerHTML = '<div class="di-wait" aria-hidden="true"></div>';
        $id('dayImageSay').textContent = 'Making the picture…';
        window.openSheet('dayImageSheet');
        draw();
        return true;
    }

    window.aneeDayImage = { open };
})();
