// Runs INSIDE the print page (page.evaluate): reads what Chromium actually
// laid out for every slide and returns a flat, JSON-safe "scene" that
// pptx-map.mjs turns into native PowerPoint objects. Self-contained: no
// imports, no closures — Playwright serialises the function source.
//
// Units: page px relative to the slide's top-left. The slides print layout
// is exactly 7.5in (720px) tall, so px / 96 = inches and px * 0.75 = points.
// Computed lengths (font size, padding, borders) are canvas px and are
// multiplied by the slide's zoom k.
export function collectScene() {
    const def = window.__GENUI_PRINT__.payload.definition;
    const visible = (def.slides || []).filter((s) => !s.hidden);
    const out = [];
    let capN = 0;
    const cs = (el, pseudo) => getComputedStyle(el, pseudo || null);
    const alphaOf = (c) => {
        if (!c || c === 'transparent' || c === 'none') return 0;
        const m = c.match(/\/\s*([\d.]+%?)\s*\)$/) || c.match(/^rgba\([^)]*,\s*([\d.]+)\s*\)$/);
        if (!m) return 1;
        return m[1].endsWith('%') ? parseFloat(m[1]) / 100 : parseFloat(m[1]);
    };
    const mark = (el) => {
        if (!el.dataset.gxCap) el.dataset.gxCap = `c${++capN}`;
        return el.dataset.gxCap;
    };
    const ICON = /\bfa-[a-z]/;

    document.querySelectorAll('.gx-print-slide').forEach((frame, si) => {
        const slideEl = frame.querySelector('.gx-slide');
        const R = frame.getBoundingClientRect();
        const W = parseFloat(slideEl.style.width) || 1920;
        const k = R.width / W;
        const items = [];
        const box = (r) => ({ x: r.left - R.left, y: r.top - R.top, w: r.width, h: r.height });
        const len = (v) => (parseFloat(v) || 0) * k;
        const slideDef = visible[si] || {};
        const defOf = (id) => (slideDef.elements || []).find((e) => e.id === id) || null;

        const runStyle = (s, opacity) => ({
            color: s.color, opacity,
            size: len(s.fontSize),
            weight: parseInt(s.fontWeight, 10) || 400,
            bold: (parseInt(s.fontWeight, 10) || 400) >= 600,
            italic: s.fontStyle === 'italic',
            underline: s.textDecorationLine.includes('underline'),
            underlineColor: s.textDecorationLine.includes('underline') ? s.textDecorationColor : null,
            underlineHeavy: s.textDecorationLine.includes('underline') && parseFloat(s.textDecorationThickness) >= parseFloat(s.fontSize) * 0.08,
            font: s.fontFamily.split(',')[0].replace(/["']/g, '').trim(),
            spacing: s.letterSpacing === 'normal' ? 0 : len(s.letterSpacing),
        });
        const transform = (t, s) => (s.textTransform === 'uppercase' ? t.toUpperCase() : s.textTransform === 'lowercase' ? t.toLowerCase() : t);
        const isPicture = (el) => {
            const t = el.tagName.toLowerCase();
            return t === 'svg' || t === 'img' || t === 'canvas' || (t === 'i' && ICON.test(el.className));
        };
        const decorated = (s) => alphaOf(s.backgroundColor) > 0 || s.backgroundImage !== 'none'
            || ['Top', 'Right', 'Bottom', 'Left'].some((d) => parseFloat(s[`border${d}Width`]) > 0 && s[`border${d}Style`] !== 'none' && alphaOf(s[`border${d}Color`]) > 0);
        // Text-only subtree: every descendant element is plain inline text (or <br>).
        const textOnly = (el) => {
            for (const c of el.querySelectorAll('*')) {
                if (c.tagName === 'BR') continue;
                const s = cs(c);
                if (s.display === 'none') continue;
                if (!s.display.startsWith('inline') || s.display === 'inline-block' || s.display === 'inline-flex' || s.display === 'inline-grid' || isPicture(c) || decorated(s)) return false;
            }
            return el.textContent.trim() !== '';
        };

        // Runs of styled text, with a break wherever Chromium actually started a new line
        // (balanced and hyphen-free wrapping included), so PowerPoint keeps the same lines.
        const gatherRuns = (node, opacity, runs, state = { top: null }) => {
            for (const c of node.childNodes) {
                if (c.nodeType === 3) {
                    const s = cs(c.parentElement);
                    const pre = s.whiteSpace.startsWith('pre') || s.whiteSpace === 'break-spaces';
                    const style = runStyle(s, opacity);
                    const lh = (s.lineHeight === 'normal' ? len(s.fontSize) * 1.2 : len(s.lineHeight));
                    let offset = 0;
                    for (const tok of c.textContent.split(/(\s+)/)) {
                        const at = offset;
                        offset += tok.length;
                        if (tok === '') continue;
                        if (/^\s+$/.test(tok)) {
                            if (pre && tok.includes('\n')) { tok.split('\n').slice(1).forEach(() => runs.push({ br: true })); state.top = null; continue; }
                            runs.push({ text: ' ', ...style });
                            continue;
                        }
                        const rg = document.createRange();
                        rg.setStart(c, at);
                        rg.setEnd(c, at + tok.length);
                        const top = rg.getClientRects()[0]?.top;
                        if (top !== undefined && state.top !== null && top > state.top + lh * 0.5) runs.push({ br: true, soft: true });
                        if (top !== undefined) state.top = top;
                        runs.push({ text: transform(tok, s), ...style });
                    }
                } else if (c.nodeType === 1) {
                    if (c.tagName === 'BR') { runs.push({ br: true }); state.top = null; }
                    else if (cs(c).display !== 'none') gatherRuns(c, opacity * (parseFloat(cs(c).opacity) || 1), runs, state);
                }
            }
            return runs;
        };
        const sameStyle = (a, b) => ['color', 'opacity', 'size', 'weight', 'italic', 'underline', 'underlineColor', 'font', 'spacing'].every((x) => a[x] === b[x]);
        const trimRuns = (runs) => {
            const t = runs.filter((r) => r.br || (r.text !== undefined && r.text !== ''));
            // No spaces at the start or end of a line.
            for (let i = 0; i < t.length; i++) {
                if (t[i].br) continue;
                const prevBreak = i === 0 || t[i - 1].br, nextBreak = i === t.length - 1 || t[i + 1].br;
                if (prevBreak) t[i].text = t[i].text.replace(/^\s+/, '');
                if (nextBreak) t[i].text = t[i].text.replace(/\s+$/, '');
            }
            const out = [];
            for (const r of t) {
                if (!r.br && r.text === '') continue;
                const last = out[out.length - 1];
                if (last && !last.br && !r.br && sameStyle(last, r)) last.text += r.text;
                else out.push({ ...r });
            }
            while (out.length && out[out.length - 1].br) out.pop();
            while (out.length && out[0].br) out.shift();
            return out;
        };
        const paragraph = (s, el) => {
            const rtl = s.direction === 'rtl';
            let align = s.textAlign;
            if (align === 'start') align = rtl ? 'right' : 'left';
            else if (align === 'end') align = rtl ? 'left' : 'right';
            else if (align === '-webkit-center') align = 'center';
            return { align, rtl, lang: el.closest('[lang]')?.getAttribute('lang') || null, lineHeight: s.lineHeight === 'normal' ? null : len(s.lineHeight) };
        };

        // A text box: wrapping width from the container, vertical extent from the text itself.
        const textItem = (el, s, runs, rangeOf) => {
            runs = trimRuns(runs);
            if (!runs.some((r) => !r.br)) return;
            const range = document.createRange();
            rangeOf(range);
            const rr = range.getBoundingClientRect();
            if (rr.width < 0.5 || rr.height < 0.5) return;
            const r = el.getBoundingClientRect();
            const p = paragraph(s, el);
            const flex = /flex|grid/.test(s.display);
            const lh = p.lineHeight || len(s.fontSize) * 1.2;
            const lines = Math.max(1, Math.round(rr.height / lh));
            let x = r.left + len(s.paddingLeft) + len(s.borderLeftWidth);
            let w = r.width - len(s.paddingLeft) - len(s.paddingRight) - len(s.borderLeftWidth) - len(s.borderRightWidth);
            if (flex || rr.width > w + 1 || rr.left < x - 1) { x = rr.left; w = rr.width; }
            if (flex && lines === 1) p.align = 'left';
            items.push({ kind: 'text', x: x - R.left, y: rr.top - R.top, w, h: rr.height, wrap: lines > 1, runs, ...p });
        };

        const rects = (el, s, opacity) => {
            const r = el.getBoundingClientRect();
            const sides = ['Top', 'Right', 'Bottom', 'Left'].map((d) => ({
                d, w: parseFloat(s[`border${d}Width`]) > 0 && s[`border${d}Style`] !== 'none' ? len(s[`border${d}Width`]) : 0, c: s[`border${d}Color`],
            })).map((b) => ({ ...b, on: b.w > 0 && alphaOf(b.c) > 0 }));
            const uniform = sides.every((b) => b.on && b.w === sides[0].w && b.c === sides[0].c);
            const fill = alphaOf(s.backgroundColor) > 0 ? s.backgroundColor : null;
            if (fill || uniform) {
                items.push({ kind: 'rect', ...box(r), fill, opacity, radius: len(s.borderTopLeftRadius),
                    line: uniform ? { color: sides[0].c, width: sides[0].w } : null });
            }
            // Accent bars drawn as hard inset shadows (e.g. the current agenda item).
            for (const [, color, ox, oy, blur, spread] of (s.boxShadow || '').matchAll(/((?:rgba?|color)\([^)]*\)|#[0-9a-f]+)\s+(-?[\d.]+)px\s+(-?[\d.]+)px\s+([\d.]+)px(?:\s+(-?[\d.]+)px)?\s+inset/gi)) {
                const x = parseFloat(ox) * k, y = parseFloat(oy) * k;
                if (parseFloat(blur) !== 0 || (parseFloat(spread) || 0) !== 0 || (x !== 0) === (y !== 0)) continue;
                const g = box(r);
                if (x > 0) g.w = x; else if (x < 0) { g.x += g.w + x; g.w = -x; }
                if (y > 0) g.h = y; else if (y < 0) { g.y += g.h + y; g.h = -y; }
                items.push({ kind: 'rect', ...g, fill: color, opacity, radius: 0, line: null });
            }
            if (!uniform) {
                for (const b of sides.filter((x) => x.on)) {
                    const g = box(r);
                    if (b.d === 'Top') g.h = b.w;
                    if (b.d === 'Bottom') { g.y += g.h - b.w; g.h = b.w; }
                    if (b.d === 'Left') g.w = b.w;
                    if (b.d === 'Right') { g.x += g.w - b.w; g.w = b.w; }
                    items.push({ kind: 'rect', ...g, fill: b.c, opacity, radius: 0, line: null });
                }
            }
        };

        const table = (el, opacity) => {
            const rows = [];
            const rowH = [];
            let colW = null;
            for (const tr of el.rows) {
                const ts = cs(tr);
                if (ts.display === 'none' || ts.visibility === 'hidden') continue;
                rowH.push(tr.getBoundingClientRect().height);
                const cells = [];
                // Physical order, left to right: a right-to-left table reads the same as on screen.
                for (const td of [...tr.cells].sort((a, b) => a.getBoundingClientRect().left - b.getBoundingClientRect().left)) {
                    const s = cs(td);
                    const fill = alphaOf(s.backgroundColor) > 0 ? s.backgroundColor : (alphaOf(ts.backgroundColor) > 0 ? ts.backgroundColor : null);
                    const textEl = [...td.querySelectorAll('*')].find((c) => c.childNodes.length && [...c.childNodes].some((n) => n.nodeType === 3 && n.textContent.trim())) || td;
                    const ps = paragraph(s, td);
                    cells.push({
                        text: td.innerText.replace(/\s*\n\s*/g, '\n').trim(), ...runStyle(cs(textEl), opacity), fill, align: ps.align, rtl: ps.rtl,
                        colspan: td.colSpan, rowspan: td.rowSpan,
                        pad: [len(s.paddingTop), len(s.paddingRight), len(s.paddingBottom), len(s.paddingLeft)],
                        bottom: parseFloat(s.borderBottomWidth) > 0 && s.borderBottomStyle !== 'none' ? { color: s.borderBottomColor, width: len(s.borderBottomWidth) } : null,
                    });
                }
                if (!colW && [...tr.cells].every((c) => c.colSpan === 1)) colW = [...tr.cells].map((c) => c.getBoundingClientRect()).sort((a, b) => a.left - b.left).map((r) => r.width);
                rows.push(cells);
            }
            if (rows.length && colW) items.push({ kind: 'table', ...box(el.getBoundingClientRect()), rows, colW, rowH });
            else items.push({ kind: 'image', ...box(el.getBoundingClientRect()), cap: mark(el) });
        };

        const pseudoDecorated = (root) => {
            for (const el of [root, ...root.querySelectorAll('*')]) {
                if (el.tagName === 'I' && ICON.test(el.className)) continue;
                if (cs(el).display === 'none') continue;
                for (const pse of ['::before', '::after']) {
                    const p = cs(el, pse);
                    if (!p.content || p.content === 'none' || p.content === 'normal' || p.display === 'none') continue;
                    if (decorated(p) || p.content.replace(/^["']|["']$/g, '').trim() !== '') return true;
                }
            }
            return false;
        };
        const markDeco = (el) => {
            if (!el.dataset.gxDeco) el.dataset.gxDeco = `d${++capN}`;
            return el.dataset.gxDeco;
        };

        const walk = (el, opacity = 1) => {
            if (el.nodeType !== 1) return;
            const s = cs(el);
            if (s.display === 'none' || s.visibility === 'hidden') return;
            const op = opacity * (parseFloat(s.opacity) || 0);
            if (op <= 0.01) return;
            if (el.matches('.gx-sr-only, .sr-only, .gx-slide-bgimg, .gx-s-connector-anchor')) return;
            const r = el.getBoundingClientRect();
            if ((r.width < 0.5 || r.height < 0.5) && s.overflow !== 'visible') return;

            if (el.dataset.gxType === 'shape') {
                const svg = el.querySelector('svg.gx-s-shape');
                const shp = svg?.firstElementChild;
                const props = defOf(el.dataset.gxId)?.props || {};
                if (shp) {
                    const ss = cs(shp);
                    items.push({ kind: 'shape', shape: props.shape || 'rect', ...box(svg.getBoundingClientRect()), opacity: op * (parseFloat(cs(svg).opacity) || 1),
                        fill: ss.fill === 'none' ? null : ss.fill, fillOpacity: parseFloat(ss.fillOpacity) || 1,
                        stroke: ss.stroke === 'none' || !(parseFloat(ss.strokeWidth) > 0) ? null : ss.stroke, strokeWidth: len(ss.strokeWidth), rotation: props.rotation || 0 });
                }
                const label = el.querySelector('.gx-s-shape-label');
                if (label) walk(label, op);
                return;
            }
            if (el.classList.contains('gx-chart')) {
                const get = window.__GENUI_CHARTS__?.get(el);
                let option = null;
                try { option = get ? JSON.parse(JSON.stringify(get())) : null; } catch { option = null; }
                items.push({ kind: 'chart', ...box(r), option, cap: mark(el), scale: k });
                return;
            }
            if (isPicture(el) || (s.backgroundImage !== 'none' && !el.classList.contains('gx-slide'))) {
                if (r.width >= 1 && r.height >= 1) items.push({ kind: 'image', ...box(r), cap: mark(el) });
                return;
            }
            if (el.tagName === 'TABLE') { table(el, op); return; }

            rects(el, s, op);
            if (textOnly(el)) {
                textItem(el, s, gatherRuns(el, op, []), (rg) => rg.selectNodeContents(el));
                return;
            }
            for (const c of el.childNodes) {
                if (c.nodeType === 3 && c.textContent.trim()) {
                    textItem(el, s, gatherRuns({ childNodes: [c] }, op, []), (rg) => rg.selectNodeContents(c));
                } else if (c.nodeType === 1) {
                    walk(c, op);
                }
            }
        };

        // Background: a plain colour stays editable; gradients, pictures and overlays become one picture.
        const ss = cs(slideEl);
        const before = cs(slideEl, '::before');
        const background = (ss.backgroundImage !== 'none' || slideEl.querySelector('.gx-slide-bgimg') || (before.content && before.content !== 'none' && before.content !== 'normal'))
            ? { cap: mark(slideEl) } : { color: ss.backgroundColor };

        const layer = slideEl.querySelector(':scope > .gx-slide-layer');
        if (layer) {
            rects(layer, cs(layer), 1);
            [...layer.children]
                .map((c, i) => ({ c, i, z: parseInt(cs(c).zIndex, 10) || 0 }))
                .sort((a, b) => a.z - b.z || a.i - b.i)
                .forEach(({ c }) => {
                    const start = items.length;
                    walk(c);
                    // Lines, dots and rails drawn with ::before/::after have no readable geometry: one
                    // picture of them, painted where CSS paints them (over the boxes, under the text).
                    if (cs(c).display !== 'none' && pseudoDecorated(c)) {
                        const mine = items.splice(start);
                        const boxes = mine.filter((it) => it.kind === 'rect' || it.kind === 'shape');
                        const rest = mine.filter((it) => it.kind !== 'rect' && it.kind !== 'shape');
                        items.push(...boxes, { kind: 'image', ...box(c.getBoundingClientRect()), cap: markDeco(c), deco: true }, ...rest);
                    }
                });
        }

        const conn = slideEl.querySelector(':scope > svg.gx-slide-connectors');
        if (conn) {
            const ck = conn.getBoundingClientRect().width / (conn.viewBox.baseVal?.width || W);
            for (const g of conn.querySelectorAll('g.gx-s-connector')) {
                const path = g.querySelector('path');
                const pts = [];
                let cx = 0, cy = 0;
                for (const [, cmd, args] of (path.getAttribute('d') || '').matchAll(/([MLHV])\s*([^MLHV]*)/g)) {
                    const n = args.split(/[\s,]+/).filter(Boolean).map(Number);
                    if (cmd === 'M' || cmd === 'L') { cx = n[0]; cy = n[1]; } else if (cmd === 'H') cx = n[0]; else cy = n[0];
                    pts.push({ x: cx * ck, y: cy * ck });
                }
                const ps = cs(path);
                items.push({ kind: 'connector', points: pts, color: ps.stroke, width: (parseFloat(ps.strokeWidth) || 2) * ck,
                    dashed: ps.strokeDasharray !== 'none', start: !!path.getAttribute('marker-start'), end: !!path.getAttribute('marker-end') });
                const t = g.querySelector('text');
                if (t && t.textContent.trim()) {
                    const ts = cs(t);
                    const tr = t.getBoundingClientRect();
                    items.push({ kind: 'text', ...box(tr), x: tr.left - R.left - 4, w: tr.width + 8, wrap: false, align: 'center', rtl: false, lang: null, lineHeight: null,
                        runs: [{ text: t.textContent.trim(), ...runStyle(ts, 1), color: ts.fill, size: (parseFloat(ts.fontSize) || 16) * ck }] });
                }
            }
        }

        const foot = slideEl.querySelector(':scope > .gx-slide-foot');
        if (foot) walk(foot);

        out.push({ index: si, id: slideDef.id, title: slideDef.title || '', notes: slideDef.notes || '', width: R.width, height: R.height, background, items });
    });
    return out;
}
