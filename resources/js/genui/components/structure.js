// Structure components: sequences, hierarchies, grids and schedules.
// Everything is built with h() (textContent only): definitions and data are
// untrusted. Rows arrive already filtered and ordered by the server; these
// renderers only group and lay them out, they never filter or re-sort data.
import { h, icon, token } from '../dom.js';
import { bulletList, colLabel, humanize, pill, toneFor } from './shared.js';

const SVG = 'http://www.w3.org/2000/svg';
function s(tag, attrs = {}, ...kids) {
    const el = document.createElementNS(SVG, tag);
    for (const [k, v] of Object.entries(attrs)) if (v !== null && v !== undefined) el.setAttribute(k, String(v));
    kids.flat().forEach((k) => k && el.append(k));
    return el;
}

const ASSET_REF = /^[a-z_-]+:\d+$/;
const TONE_SET = new Set(['neutral', 'positive', 'negative', 'warning', 'info', 'accent', 'muted']);

// ── small helpers ────────────────────────────────────────────────────────
const tr = (ctx, en, ar) => (ctx.locale === 'ar' ? ar : en);
const text = (v) => (v === null || v === undefined ? '' : String(v));
const tone = (t, fallback = null) => (TONE_SET.has(t) ? t : fallback);
const statusText = (v) => humanize(text(v));
/** "1 unit" / "3 units" (Arabic keeps one form: numerals carry the count). */
const count = (ctx, n, one, many, ar) => (ctx.locale === 'ar' ? `${n} ${ar}` : `${n} ${n === 1 ? one : many}`);
const rows = (frame) => frame?.rows || [];
const cell = (ctx, frame, row, key) => (key ? ctx.fmt.value(row?.[key], 'auto', ctx.column(frame, key)) : '');

/** Parse 'Y-m-d' (or a datetime prefix) to a UTC day number; null if invalid. */
function dayNum(v) {
    const m = /^(\d{4})-(\d{2})-(\d{2})/.exec(text(v));
    if (!m) return null;
    const t = Date.UTC(+m[1], +m[2] - 1, +m[3]);
    return Number.isNaN(t) ? null : t / 86400000;
}
const fromDay = (n) => new Date(n * 86400000);
function todayNum() { const d = new Date(); return Date.UTC(d.getFullYear(), d.getMonth(), d.getDate()) / 86400000; }
const intlLoc = (ctx) => (ctx.locale === 'ar' ? 'ar-BH-u-nu-latn' : 'en-BH');

/** Dates may be literal labels ("Q3 2026") on narrative items: format only real dates. */
const dateLabel = (ctx, v) => (dayNum(v) !== null || /^\d{4}-\d{2}$/.test(text(v)) ? ctx.fmt.date(v) : text(v));

/** Make an element a keyboard-reachable drill target when the component declares drill. */
function drillable(el, comp, ctx, row) {
    if (!comp?.interactions?.drill || !row) return el;
    el.classList.add('is-link');
    el.setAttribute('role', 'button');
    el.tabIndex = 0;
    el.addEventListener('click', () => ctx.drill(comp, row));
    el.addEventListener('keydown', (e) => { if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); ctx.drill(comp, row); } });
    return el;
}

function safeAsset(ref) { return ASSET_REF.test(text(ref)) ? `/genui/assets/${encodeURIComponent(ref)}` : null; }

function missingImage(ctx) {
    return h('div', { class: 'gx-image-missing' }, icon('image'), h('span', {}, tr(ctx, 'Image unavailable', 'الصورة غير متاحة')));
}

function img(ctx, ref, alt, attrs = {}) {
    const src = safeAsset(ref);
    if (!src) return missingImage(ctx);
    const el = h('img', { src, alt: alt || '', loading: 'lazy', decoding: 'async', ...attrs });
    el.addEventListener('error', () => el.replaceWith(missingImage(ctx)), { once: true });
    return el;
}

// ECharts is loaded lazily so reports without a graph never fetch it.
let echartsP = null;
function loadECharts() {
    echartsP ??= Promise.all([import('echarts/core'), import('echarts/charts'), import('echarts/components'), import('echarts/renderers')])
        .then(([core, charts, comps, renderers]) => {
            core.use([charts.GraphChart, comps.TooltipComponent, renderers.SVGRenderer]);
            return core;
        });
    return echartsP;
}

// ── timeline / event history ─────────────────────────────────────────────
function eventsFrom(p, frame, ctx) {
    if (p.items?.length && !(frame && rows(frame).length)) {
        return p.items.map((it) => ({ date: it.date, title: it.title, text: it.text, icon: it.icon, tone: tone(it.tone), row: null }));
    }
    return rows(frame).map((r) => ({
        date: r[p.date],
        title: cell(ctx, frame, r, p.title),
        text: p.description ? cell(ctx, frame, r, p.description) : '',
        tone: p.tone_field ? toneFor(r[p.tone_field], p.tones) : null,
        row: r,
    }));
}

function timeline(p, frame, ctx, comp) {
    const list = eventsFrom(p, frame, ctx).slice(0, p.limit || 30);
    if (!list.length) return h('p', { class: 'gx-muted' }, tr(ctx, 'No events to show.', 'لا توجد أحداث للعرض.'));
    const horizontal = p.orientation === 'horizontal';
    const ol = h('ol', { class: ['gx-timeline', horizontal ? 'is-horizontal' : 'is-vertical'] }, list.map((e) => drillable(
        h('li', { class: ['gx-timeline-item', e.tone && `gx-tone-${e.tone}`, e.tone && 'is-toned'] },
            h('span', { class: ['gx-timeline-dot', e.icon && 'has-icon'], 'aria-hidden': 'true' }, icon(e.icon)),
            h('div', { class: 'gx-timeline-content' },
                e.date ? h('time', { class: 'gx-timeline-date', datetime: dayNum(e.date) !== null ? text(e.date).slice(0, 10) : null }, dateLabel(ctx, e.date)) : null,
                h('p', { class: 'gx-timeline-title' }, e.title || '—'),
                e.text ? h('p', { class: 'gx-timeline-text' }, e.text) : null)),
        comp, ctx, e.row)));
    return horizontal ? h('div', { class: 'gx-timeline-scroll', tabindex: '0', role: 'region', 'aria-label': comp?.title || tr(ctx, 'Timeline', 'الخط الزمني') }, ol) : ol;
}

function eventHistory(p, frame, ctx, comp) {
    const list = rows(frame).slice(0, p.limit || 50);
    const total = rows(frame).length;
    return h('div', { class: 'gx-events-wrap' },
        h('ol', { class: 'gx-events' }, list.map((r) => {
            const t = p.tone_field ? toneFor(r[p.tone_field]) : null;
            return drillable(h('li', { class: ['gx-event', t && `gx-tone-${t}`, t && 'is-toned'] },
                h('time', { class: 'gx-event-date gx-num', datetime: dayNum(r[p.date]) !== null ? text(r[p.date]).slice(0, 10) : null }, cell(ctx, frame, r, p.date)),
                h('span', { class: 'gx-event-dot', 'aria-hidden': 'true' }),
                h('div', { class: 'gx-event-body' },
                    h('span', { class: 'gx-event-title' }, cell(ctx, frame, r, p.title)),
                    t && p.tone_field ? h('span', { class: 'gx-event-status' }, statusText(r[p.tone_field])) : null,
                    p.description && r[p.description] !== null && r[p.description] !== undefined && r[p.description] !== ''
                        ? h('span', { class: 'gx-event-text' }, cell(ctx, frame, r, p.description)) : null)),
            comp, ctx, r);
        })),
        total > list.length ? h('p', { class: 'gx-st-more' }, count(ctx, total - list.length, 'older event not shown', 'older events not shown', 'أحداث أقدم غير معروضة')) : null);
}

// ── roadmap ──────────────────────────────────────────────────────────────
const PHASE = {
    done: { tone: 'positive', en: 'Done', ar: 'منجز', icon: 'check' },
    active: { tone: 'accent', en: 'In progress', ar: 'قيد التنفيذ', icon: null },
    planned: { tone: 'neutral', en: 'Planned', ar: 'مخطط', icon: null },
    at_risk: { tone: 'negative', en: 'At risk', ar: 'معرّض للخطر', icon: 'exclamation' },
};

function roadmap(p, frame, ctx) {
    const phases = p.phases || [];
    return h('ol', { class: 'gx-roadmap', style: { '--gx-phases': Math.max(1, phases.length) } }, phases.map((ph) => {
        const st = PHASE[ph.status] || PHASE.planned;
        return h('li', { class: ['gx-roadmap-phase', `is-${ph.status || 'planned'}`] },
            h('div', { class: 'gx-roadmap-rail', 'aria-hidden': 'true' },
                h('span', { class: `gx-roadmap-marker gx-tone-${st.tone}` }, icon(st.icon))),
            h('div', { class: 'gx-roadmap-head' },
                h('p', { class: 'gx-roadmap-label' }, ph.label),
                ph.period ? h('p', { class: 'gx-roadmap-period' }, ph.period) : null,
                pill(tr(ctx, st.en, st.ar), st.tone)),
            bulletList(ph.items, 'gx-roadmap-items'));
    }));
}

// ── process flow ─────────────────────────────────────────────────────────
function processFlow(p, frame, ctx, comp) {
    const steps = p.steps || [];
    const vertical = p.direction === 'vertical';
    const numbered = p.numbered !== false;
    const ids = steps.map((st, i) => st.id || `s${i}`);
    const conns = p.connectors || [];
    const idx = (id) => ids.indexOf(id);
    // With explicit connectors, the in-line link between neighbours shows only
    // when declared; other connectors (branches, loops) are drawn as arcs.
    const linkAfter = (i) => {
        if (!conns.length) return { show: true };
        const c = conns.find((x) => idx(x.from) === i && idx(x.to) === i + 1);
        return c ? { show: true, label: c.label } : { show: false };
    };
    const extra = conns.filter((c) => idx(c.from) >= 0 && idx(c.to) >= 0 && idx(c.to) !== idx(c.from) + 1);

    const nodes = [];
    const list = h('ol', { class: ['gx-flow', vertical ? 'is-vertical' : 'is-horizontal', extra.length && 'has-arcs'] });
    steps.forEach((st, i) => {
        const t = tone(st.tone);
        const node = h('li', { class: ['gx-flow-step', t && `gx-tone-${t}`, t && 'is-toned'], dataset: { step: ids[i] } },
            h('div', { class: 'gx-flow-card' },
                h('span', { class: 'gx-flow-marker', 'aria-hidden': numbered ? null : 'true' },
                    numbered ? String(i + 1) : (icon(st.icon || 'circle')),
                ),
                h('div', { class: 'gx-flow-content' },
                    h('p', { class: 'gx-flow-title' }, numbered && st.icon ? icon(st.icon, 'gx-flow-ic') : null, st.title),
                    st.text ? h('p', { class: 'gx-flow-text' }, st.text) : null)));
        nodes.push(node);
        list.append(node);
        if (i < steps.length - 1) {
            const l = linkAfter(i);
            list.append(h('li', { class: ['gx-flow-link', !l.show && 'is-gap'], 'aria-hidden': 'true' },
                l.show ? h('span', { class: 'gx-flow-line' }) : null,
                l.show ? icon(vertical ? 'chevron-down' : 'chevron-right', 'gx-flow-arrow') : null,
                l.label ? h('span', { class: 'gx-flow-link-label' }, l.label) : null));
        }
    });

    const wrap = h('div', { class: 'gx-flow-wrap' }, list);
    if (extra.length) {
        // Accessible / printable statement of the branches, plus a drawn arc overlay.
        const svg = s('svg', { class: 'gx-flow-arcs', 'aria-hidden': 'true' });
        wrap.append(svg, h('ul', { class: 'gx-flow-branches' }, extra.map((c) => h('li', {},
            icon('code-branch'),
            `${steps[idx(c.from)].title} → ${steps[idx(c.to)].title}`, c.label ? h('span', { class: 'gx-muted' }, `: ${c.label}`) : null))));
        const draw = () => {
            while (svg.firstChild) svg.firstChild.remove();
            const base = wrap.getBoundingClientRect();
            if (!base.width) return;
            const listBox = list.getBoundingClientRect();
            svg.setAttribute('width', base.width); svg.setAttribute('height', base.height);
            svg.append(s('defs', {}, s('marker', { id: `gxa-${comp?.id || 'flow'}`, viewBox: '0 0 10 10', refX: 8, refY: 5, markerWidth: 7, markerHeight: 7, orient: 'auto-start-reverse' },
                s('path', { d: 'M0,1 L9,5 L0,9 z', class: 'gx-flow-arc-head' }))));
            const stacked = getComputedStyle(list).flexDirection.startsWith('column');
            extra.forEach((c, k) => {
                const a = nodes[idx(c.from)].firstChild.getBoundingClientRect();
                const b = nodes[idx(c.to)].firstChild.getBoundingClientRect();
                let d, lx, ly;
                if (!stacked) {
                    const y = listBox.bottom - base.top;
                    const x1 = a.left + a.width / 2 - base.left, x2 = b.left + b.width / 2 - base.left;
                    const y1 = a.bottom - base.top, y2 = b.bottom - base.top;
                    const dip = y + 22 + k * 12;
                    d = `M${x1},${y1} C${x1},${dip} ${x2},${dip} ${x2},${y2 + 2}`;
                    lx = (x1 + x2) / 2; ly = dip - 4;
                } else {
                    const rtl = ctx.dir === 'rtl';
                    const edge = rtl ? listBox.left - base.left : listBox.right - base.left;
                    const x1 = (rtl ? a.left : a.right) - base.left, x2 = (rtl ? b.left : b.right) - base.left;
                    const y1 = a.top + a.height / 2 - base.top, y2 = b.top + b.height / 2 - base.top;
                    const out = edge + (rtl ? -1 : 1) * (18 + k * 12);
                    d = `M${x1},${y1} C${out},${y1} ${out},${y2} ${x2 + (rtl ? -2 : 2)},${y2}`;
                    lx = out; ly = (y1 + y2) / 2;
                }
                svg.append(s('path', { d, class: 'gx-flow-arc', 'marker-end': `url(#gxa-${comp?.id || 'flow'})` }));
                if (c.label) {
                    const t = s('text', { x: lx, y: ly, class: 'gx-flow-arc-label', 'text-anchor': 'middle' });
                    t.textContent = c.label;
                    svg.append(t);
                }
            });
        };
        ctx.onMount(() => {
            draw();
            if (typeof ResizeObserver !== 'undefined') new ResizeObserver(() => draw()).observe(wrap);
        });
    }
    return wrap;
}

// ── org chart ────────────────────────────────────────────────────────────
function orgChart(p, frame, ctx, comp) {
    let nodes;
    if (frame && rows(frame).length && p.id_field && p.label_field) {
        nodes = rows(frame).map((r) => ({
            id: text(r[p.id_field]), parent: text(r[p.parent_field]), label: cell(ctx, frame, r, p.label_field),
            sublabel: p.sublabel_field ? cell(ctx, frame, r, p.sublabel_field) : '', tone: null, row: r,
        }));
    } else {
        nodes = (p.nodes || []).map((n) => ({ ...n, id: text(n.id), parent: text(n.parent), tone: tone(n.tone), row: null }));
    }
    nodes = nodes.slice(0, 200);
    if (!nodes.length) return h('p', { class: 'gx-muted' }, tr(ctx, 'No structure to show.', 'لا يوجد هيكل للعرض.'));
    const byId = new Map(nodes.map((n) => [n.id, n]));
    const kids = new Map();
    const roots = [];
    for (const n of nodes) {
        if (n.parent && n.parent !== n.id && byId.has(n.parent)) {
            if (!kids.has(n.parent)) kids.set(n.parent, []);
            kids.get(n.parent).push(n);
        } else roots.push(n);
    }
    const seen = new Set();
    const branch = (list) => h('ul', {}, list.map((n) => {
        if (seen.has(n.id)) return null; // cycle guard
        seen.add(n.id);
        const ch = kids.get(n.id) || [];
        const card = drillable(h('div', { class: ['gx-org-node', n.tone && `gx-tone-${n.tone}`, n.tone && 'is-toned'] },
            h('span', { class: 'gx-org-label' }, n.label || '—'),
            n.sublabel ? h('span', { class: 'gx-org-sub' }, n.sublabel) : null), comp, ctx, n.row);
        return h('li', {}, card, ch.length ? branch(ch) : null);
    }));
    const tree = branch(roots.length ? roots : [nodes[0]]);
    const horizontal = p.orientation === 'horizontal';
    return h('div', { class: ['gx-org', horizontal ? 'is-horizontal' : 'is-vertical'], tabindex: '0', role: 'region', 'aria-label': comp?.title || tr(ctx, 'Organisation chart', 'الهيكل التنظيمي') }, tree);
}

// ── network graph ────────────────────────────────────────────────────────
const HEIGHTS = { xs: 200, s: 280, m: 360, l: 460, xl: 560 };
const TONE_TOKEN = { positive: '--success', negative: '--danger', warning: '--warning', info: '--info', accent: '--accent', muted: '--text-muted', neutral: '--chart-primary' };
const GROUP_TOKENS = ['--chart-primary', '--chart-accent', '--chart-income', '--chart-profit', '--chart-expenses', '--chart-credits'];

function networkGraph(p, frame, ctx, comp) {
    let nodes = [], edges = [];
    if (frame && rows(frame).length && p.source && p.target) {
        const seen = new Map();
        const add = (v) => { const id = text(v); if (id && !seen.has(id)) seen.set(id, { id, label: id }); return id; };
        edges = rows(frame).slice(0, 400).map((r) => ({
            source: add(r[p.source]), target: add(r[p.target]),
            label: p.label ? text(r[p.label]) : '', value: p.value ? ctx.fmt.num(r[p.value]) : null,
            valueText: p.value ? cell(ctx, frame, r, p.value) : '', row: r,
        })).filter((e) => e.source && e.target);
        nodes = [...seen.values()];
    } else {
        nodes = (p.nodes || []).map((n) => ({ ...n, id: text(n.id) }));
        const ids = new Set(nodes.map((n) => n.id));
        edges = (p.edges || []).filter((e) => ids.has(text(e.source)) && ids.has(text(e.target))).map((e) => ({ ...e, source: text(e.source), target: text(e.target) }));
    }
    if (!nodes.length) return h('p', { class: 'gx-muted' }, tr(ctx, 'No relationships to show.', 'لا توجد علاقات للعرض.'));

    const variant = p.variant || 'relationship';
    const layout = p.layout || (variant === 'dependency' ? 'layered' : variant === 'topology' ? 'force' : 'force');
    const height = HEIGHTS[p.height] || HEIGHTS.m;
    const groups = [...new Set(nodes.map((n) => n.group).filter(Boolean))];
    const label = (id) => nodes.find((n) => n.id === id)?.label || id;

    const plot = h('div', { class: 'gx-graph-plot', dir: 'ltr', style: { height: `${height}px` }, role: 'img',
        'aria-label': `${comp?.title || tr(ctx, 'Relationship graph', 'مخطط العلاقات')}: ${nodes.length} ${tr(ctx, 'nodes', 'عقد')}, ${edges.length} ${tr(ctx, 'links', 'روابط')}` });
    const legend = groups.length > 1 ? h('ul', { class: 'gx-graph-legend' }, groups.map((g, i) => h('li', {},
        h('span', { class: 'gx-graph-key', style: { background: `var(${GROUP_TOKENS[i % GROUP_TOKENS.length]})` } }), g))) : null;
    // Text equivalent of the picture: read by screen readers, hidden on screen.
    const a11y = h('ul', { class: 'gx-graph-a11y' }, edges.slice(0, 160).map((e) => h('li', {},
        `${label(e.source)} → ${label(e.target)}${e.label ? `: ${e.label}` : ''}${e.valueText ? ` (${e.valueText})` : ''}`)));

    ctx.onMount(async () => {
        let echarts;
        try { echarts = await loadECharts(); } catch (e) {
            plot.replaceChildren(h('p', { class: 'gx-muted' }, tr(ctx, 'The graph could not be drawn.', 'تعذر رسم المخطط.')));
            console.error('[genui] echarts', e); return;
        }
        const tk = (n) => token(n) || token('--text-primary');
        const ink = tk('--text-primary'), muted = tk('--text-muted'), line = tk('--card-border'), bg = tk('--card-bg');
        const degree = new Map();
        edges.forEach((e) => { degree.set(e.source, (degree.get(e.source) || 0) + 1); degree.set(e.target, (degree.get(e.target) || 0) + 1); });
        const maxDeg = Math.max(1, ...degree.values());

        // Layered layout (dependencies): longest-path rank from sources, computed here.
        let pos = null;
        if (layout === 'layered') {
            const rank = new Map(nodes.map((n) => [n.id, 0]));
            for (let pass = 0; pass < nodes.length; pass++) {
                let changed = false;
                for (const e of edges) { const r = rank.get(e.source) + 1; if (r > rank.get(e.target) && r < nodes.length) { rank.set(e.target, r); changed = true; } }
                if (!changed) break;
            }
            const layers = new Map();
            nodes.forEach((n) => { const r = rank.get(n.id); if (!layers.has(r)) layers.set(r, []); layers.get(r).push(n.id); });
            const nl = Math.max(...layers.keys()) + 1;
            pos = new Map();
            const rtl = ctx.dir === 'rtl';
            for (const [r, ids] of layers) ids.forEach((id, i) => pos.set(id, { x: (rtl ? nl - 1 - r : r) * 220, y: (i - (ids.length - 1) / 2) * 90 }));
        }

        // Group colour matches the legend; a tone then shows as the node's ring.
        const color = (n) => {
            if (n.group && groups.length) return tk(GROUP_TOKENS[groups.indexOf(n.group) % GROUP_TOKENS.length]);
            if (n.tone && TONE_TOKEN[n.tone]) return tk(TONE_TOKEN[n.tone]);
            return tk('--chart-primary');
        };
        const ring = (n) => (n.group && groups.length && n.tone && TONE_TOKEN[n.tone]
            ? { borderColor: tk(TONE_TOKEN[n.tone]), borderWidth: 3 } : { borderColor: bg, borderWidth: 1.5 });
        const vals = edges.map((e) => e.value).filter((v) => v !== null && v !== undefined);
        const maxVal = Math.max(1, ...vals.map(Math.abs));
        const chart = echarts.init(plot, null, { renderer: 'svg' });
        ctx.trackChart(chart);
        chart.setOption({
            animation: ctx.motion !== 'none',
            animationDuration: 400,
            tooltip: {
                confine: true, backgroundColor: bg, borderColor: line, textStyle: { color: ink, fontFamily: token('--font-body') || 'sans-serif', fontSize: 12 },
                formatter: (x) => (x.dataType === 'edge'
                    ? `${esc(label(x.data.source))} → ${esc(label(x.data.target))}${x.data.lbl ? `<br>${esc(x.data.lbl)}` : ''}${x.data.vt ? `<br>${esc(x.data.vt)}` : ''}`
                    : `${esc(x.data.name)}${x.data.grp ? `<br>${esc(x.data.grp)}` : ''}`),
            },
            series: [{
                type: 'graph',
                layout: layout === 'layered' ? 'none' : layout,
                roam: false,
                draggable: false,
                // Sized to the plot so a small graph does not push nodes past the edges.
                force: { repulsion: Math.max(80, Math.min(height, 900 / Math.sqrt(nodes.length))), edgeLength: [70, Math.max(100, height / 2.4)], gravity: 0.12, layoutAnimation: ctx.motion !== 'none' },
                circular: { rotateLabel: false },
                left: 80, right: 80, top: 30, bottom: 36,
                label: { show: true, position: layout === 'circular' ? 'right' : 'bottom', color: ink, fontSize: 11, fontFamily: token('--font-body') || 'sans-serif', distance: 6 },
                edgeSymbol: variant === 'relationship' ? ['none', 'none'] : ['none', 'arrow'],
                edgeSymbolSize: 7,
                edgeLabel: { show: edges.some((e) => e.label), formatter: (x) => x.data.lbl || '', color: muted, fontSize: 10, fontFamily: token('--font-body') || 'sans-serif' },
                lineStyle: { color: line, width: 1.2, curveness: layout === 'circular' ? 0.2 : 0.05, opacity: 1 },
                emphasis: { focus: 'adjacency', lineStyle: { width: 2, color: muted } },
                data: nodes.map((n) => ({
                    id: n.id, name: n.label || n.id, grp: n.group || '',
                    symbolSize: 12 + 14 * ((degree.get(n.id) || 0) / maxDeg),
                    itemStyle: { color: color(n), ...ring(n) },
                    ...(pos ? { x: pos.get(n.id).x, y: pos.get(n.id).y } : {}),
                })),
                links: edges.map((e) => ({
                    source: e.source, target: e.target, lbl: e.label || '', vt: e.valueText || '',
                    lineStyle: {
                        ...(e.tone && TONE_TOKEN[e.tone] ? { color: tk(TONE_TOKEN[e.tone]) } : {}),
                        ...(e.value !== null && e.value !== undefined ? { width: 1 + 3 * (Math.abs(e.value) / maxVal) } : {}),
                    },
                })),
            }],
        });
        if (comp?.interactions?.drill && edges[0]?.row) {
            chart.on('click', (x) => { if (x.dataType === 'edge') { const e = edges[x.dataIndex]; if (e?.row) ctx.drill(comp, e.row); } });
        }
    });
    return h('div', { class: 'gx-graph' }, plot, legend, a11y);
}
function esc(v) { return text(v).replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c])); }

// ── comparison matrix ────────────────────────────────────────────────────
function truthy(v) { return v === true || v === 1 || v === '1' || v === 'true' || v === 'yes'; }
function falsy(v) { return v === false || v === 0 || v === '0' || v === 'false' || v === 'no'; }

function comparisonMatrix(p, frame, ctx) {
    let rLabels, cLabels, grid;
    if (frame && rows(frame).length && p.row_field && p.column_field) {
        rLabels = []; cLabels = [];
        const map = new Map();
        const vcol = ctx.column(frame, p.value_field);
        for (const r of rows(frame)) {
            const rk = text(r[p.row_field]), ck = text(r[p.column_field]);
            if (!rLabels.includes(rk)) rLabels.push(rk);
            if (!cLabels.includes(ck)) cLabels.push(ck);
            const v = p.value_field ? r[p.value_field] : true;
            map.set(`${rk}\u0000${ck}`, vcol?.type === 'boolean' || truthy(v) || falsy(v) ? { check: truthy(v) } : { text: ctx.fmt.value(v, 'auto', vcol) });
        }
        grid = rLabels.map((rk) => cLabels.map((ck) => map.get(`${rk}\u0000${ck}`) || null));
    } else {
        rLabels = p.rows || []; cLabels = p.columns || []; grid = p.cells || [];
    }
    const hl = Number.isInteger(p.highlight_column) ? p.highlight_column : -1;
    const yes = tr(ctx, 'Yes', 'نعم'), no = tr(ctx, 'No', 'لا');
    const td = (c, j) => {
        let body;
        if (!c) body = h('span', { class: 'gx-cmx-empty' }, '—');
        else if (c.check === true && !c.text) body = h('span', { class: 'gx-cmx-yes', title: yes }, icon('check'), h('span', { class: 'gx-st-sr' }, yes));
        else if (c.check === false && !c.text) body = h('span', { class: 'gx-cmx-no', title: no }, icon('xmark'), h('span', { class: 'gx-st-sr' }, no));
        else {
            const t = tone(c.tone);
            body = h('span', { class: ['gx-cmx-text', t && `gx-tone-${t}`, t && 'is-toned'] },
                c.check === true ? icon('check', 'gx-cmx-yes') : c.check === false ? icon('xmark', 'gx-cmx-no') : null, c.text);
        }
        return h('td', { class: j === hl && 'is-highlight' }, body);
    };
    return h('div', { class: 'gx-cmx-scroll', tabindex: '0', role: 'region', 'aria-label': tr(ctx, 'Comparison', 'مقارنة') },
        h('table', { class: 'gx-cmx' },
            h('thead', {}, h('tr', {}, h('td', { class: 'gx-cmx-corner' }),
                cLabels.map((c, j) => h('th', { scope: 'col', class: j === hl && 'is-highlight' }, c)))),
            h('tbody', {}, rLabels.map((r, i) => h('tr', {}, h('th', { scope: 'row' }, r),
                cLabels.map((c, j) => td(grid[i]?.[j], j)))))));
}

// ── risk matrix ──────────────────────────────────────────────────────────
function riskBand(score, n) {
    const k = score / (n * n);
    return k <= 0.17 ? 'positive' : k <= 0.4 ? 'warning' : 'negative';
}

function riskMatrix(p, frame, ctx, comp) {
    const n = Math.min(5, Math.max(3, p.size || 5));
    const clamp = (v) => Math.min(n, Math.max(1, Math.round(Number(v) || 1)));
    let items;
    if (frame && rows(frame).length && p.label_field && p.likelihood_field && p.impact_field) {
        items = rows(frame).map((r) => ({ label: text(r[p.label_field]), likelihood: r[p.likelihood_field], impact: r[p.impact_field], row: r }));
    } else items = (p.items || []).map((it) => ({ ...it, row: null }));
    items = items.slice(0, 60).map((it, i) => ({ ...it, ref: text(it.id) || String(i + 1), l: clamp(it.likelihood), i: clamp(it.impact) }));

    const grid = h('div', { class: 'gx-risk-grid', style: { '--gx-risk-n': n }, role: 'grid', 'aria-label': tr(ctx, 'Likelihood by impact', 'الاحتمالية مقابل الأثر') });
    for (let l = n; l >= 1; l--) {
        grid.append(h('span', { class: 'gx-risk-ytick', 'aria-hidden': 'true' }, String(l)));
        for (let im = 1; im <= n; im++) {
            const here = items.filter((it) => it.l === l && it.i === im);
            grid.append(h('div', { class: `gx-risk-cell gx-tone-${riskBand(l * im, n)}`, role: 'gridcell',
                'aria-label': `${tr(ctx, 'Likelihood', 'الاحتمالية')} ${l}, ${tr(ctx, 'impact', 'الأثر')} ${im}${here.length ? `: ${here.map((x) => x.label).join(', ')}` : ''}` },
                here.map((it) => h('span', { class: 'gx-risk-dot', title: it.label, 'aria-hidden': 'true' }, it.ref))));
        }
    }
    grid.append(h('span', { class: 'gx-risk-corner', 'aria-hidden': 'true' }));
    for (let im = 1; im <= n; im++) grid.append(h('span', { class: 'gx-risk-xtick', 'aria-hidden': 'true' }, String(im)));

    const sorted = items; // listed in the order given; numbering matches the dots
    return h('div', { class: 'gx-risk' },
        h('div', { class: 'gx-risk-plot' },
            h('span', { class: 'gx-risk-yaxis' }, tr(ctx, 'Likelihood', 'الاحتمالية')),
            grid,
            h('span', { class: 'gx-risk-xaxis' }, tr(ctx, 'Impact', 'الأثر'))),
        items.length ? h('ol', { class: 'gx-risk-list' }, sorted.map((it) => drillable(h('li', {},
            h('span', { class: 'gx-risk-dot' }, it.ref),
            h('span', { class: 'gx-risk-name' }, it.label),
            h('span', { class: `gx-risk-score gx-num gx-tone-${riskBand(it.l * it.i, n)}` }, `${it.l} × ${it.i} = ${it.l * it.i}`)), comp, ctx, it.row))) : null,
        h('p', { class: 'gx-risk-note' }, tr(ctx, `Likelihood and impact are assessed on a 1–${n} scale; they are judgements, not measured values.`,
            `تُقدَّر الاحتمالية والأثر على مقياس 1–${n}؛ وهي تقديرات وليست قيمًا مقيسة.`)));
}

// ── decision matrix ──────────────────────────────────────────────────────
function decisionMatrix(p, frame, ctx) {
    const opts = p.options || [];
    const crit = p.criteria || [];
    const sc = p.scores || [];
    const wsum = crit.reduce((a, c) => a + (Number(c.weight) || 0), 0) || 1;
    const totals = opts.map((o, j) => crit.reduce((a, c, i) => a + (Number(c.weight) || 0) * (Number(sc[i]?.[j]) || 0), 0) / wsum);
    const best = Math.max(...totals);
    const isBest = (j) => totals.length > 1 && Math.abs(totals[j] - best) < 1e-9;
    const f1 = (v) => ctx.fmt.value(v, 'decimal', { precision: 1 });
    return h('div', { class: 'gx-cmx-scroll', tabindex: '0', role: 'region', 'aria-label': tr(ctx, 'Decision matrix', 'مصفوفة القرار') },
        h('table', { class: 'gx-dmx' },
            h('thead', {}, h('tr', {},
                h('th', { scope: 'col', class: 'gx-dmx-crit' }, tr(ctx, 'Criterion', 'المعيار')),
                h('th', { scope: 'col', class: 'gx-dmx-w' }, tr(ctx, 'Weight', 'الوزن')),
                opts.map((o, j) => h('th', { scope: 'col', class: ['gx-dmx-opt', isBest(j) && 'is-best'] }, o)))),
            h('tbody', {}, crit.map((c, i) => h('tr', {},
                h('th', { scope: 'row' }, c.label),
                h('td', { class: 'gx-dmx-w gx-num' }, `${ctx.fmt.value((Number(c.weight) || 0) / wsum * 100, 'percent', { precision: 0 })}`),
                opts.map((o, j) => {
                    const v = Number(sc[i]?.[j]);
                    return h('td', { class: ['gx-num gx-dmx-score', isBest(j) && 'is-best'] },
                        Number.isFinite(v) ? h('span', { class: 'gx-dmx-val' }, ctx.fmt.value(v, 'decimal', { precision: 1 })) : '—',
                        Number.isFinite(v) ? h('span', { class: 'gx-dmx-bar', 'aria-hidden': 'true', style: { '--gx-k': Math.max(0, Math.min(1, v / 10)).toFixed(3) } }) : null);
                })))),
            h('tfoot', {}, h('tr', {},
                h('th', { scope: 'row' }, tr(ctx, 'Weighted score', 'النتيجة المرجحة')),
                h('td', { class: 'gx-dmx-w gx-muted' }, tr(ctx, 'out of 10', 'من 10')),
                opts.map((o, j) => h('td', { class: ['gx-num gx-dmx-total', isBest(j) && 'is-best'] },
                    h('span', { class: 'gx-dmx-total-val' }, f1(totals[j])),
                    isBest(j) ? h('span', { class: 'gx-dmx-best' }, icon('star'), tr(ctx, 'Highest', 'الأعلى')) : null))))));
}

// ── gantt ────────────────────────────────────────────────────────────────
function gantt(p, frame, ctx, comp) {
    const all = rows(frame).slice(0, p.limit || 40).map((r) => {
        let a = dayNum(r[p.start]), b = dayNum(r[p.end]);
        if (a !== null && b !== null && b < a) [a, b] = [b, a];
        return { r, a, b: b ?? a };
    });
    const tasks = all.filter((t) => t.a !== null);
    const skipped = all.length - tasks.length;
    if (!tasks.length) return h('p', { class: 'gx-muted' }, tr(ctx, 'No dated tasks to show.', 'لا توجد مهام مؤرخة للعرض.'));
    const min = Math.min(...tasks.map((t) => t.a));
    const max = Math.max(...tasks.map((t) => t.b)) + 1; // end date is inclusive
    const span = Math.max(1, max - min);
    const pct = (d) => `${(((d - min) / span) * 100).toFixed(3)}%`;

    // Ticks: months, or quarters/years for long ranges.
    const d0 = fromDay(min);
    const months = Math.ceil(span / 30.44);
    const stepM = months > 48 ? 12 : months > 20 ? 3 : months > 10 ? 2 : 1;
    const ticks = [];
    let y = d0.getUTCFullYear(), m = d0.getUTCMonth();
    m = Math.ceil(m / stepM) * stepM; // first boundary at or after start
    if (Date.UTC(y, m, 1) / 86400000 < min) m += stepM;
    for (let k = 0; k < 80; k++) {
        const t = Date.UTC(y, m, 1) / 86400000;
        if (t >= max) break;
        ticks.push(t);
        m += stepM;
    }
    const tickFmt = new Intl.DateTimeFormat(intlLoc(ctx), stepM === 12 ? { year: 'numeric', timeZone: 'UTC' } : { month: 'short', year: '2-digit', timeZone: 'UTC' });
    const today = todayNum();
    const showToday = p.today_marker && today >= min && today < max;

    const grid = h('div', { class: 'gx-gantt', role: 'table', 'aria-label': comp?.title || tr(ctx, 'Schedule', 'الجدول الزمني') });
    grid.append(h('div', { class: 'gx-gantt-row is-head', role: 'row' },
        h('div', { class: 'gx-gantt-label', role: 'columnheader' }, colLabel(ctx, frame, p.task)),
        h('div', { class: 'gx-gantt-track is-axis', role: 'columnheader', 'aria-label': `${ctx.fmt.date(fromDay(min).toISOString().slice(0, 10))} – ${ctx.fmt.date(fromDay(max - 1).toISOString().slice(0, 10))}` },
            ticks.map((t) => h('span', { class: 'gx-gantt-tick', style: { insetInlineStart: pct(t) } }, (t - min) / span < 0.93 ? tickFmt.format(fromDay(t)) : '')),
            showToday ? h('span', { class: 'gx-gantt-today-label', style: { insetInlineStart: pct(today) } }, tr(ctx, 'Today', 'اليوم')) : null)));

    const guides = () => [
        ticks.map((t) => h('span', { class: 'gx-gantt-guide', style: { insetInlineStart: pct(t) }, 'aria-hidden': 'true' })),
        showToday ? h('span', { class: 'gx-gantt-today', style: { insetInlineStart: pct(today) }, 'aria-hidden': 'true' }) : null,
    ];

    let lastGroup;
    for (const t of tasks) {
        if (p.group) {
            const g = text(t.r[p.group]);
            if (g !== lastGroup) {
                grid.append(h('div', { class: 'gx-gantt-row is-group', role: 'row' },
                    h('div', { class: 'gx-gantt-group', role: 'rowheader' }, g ? cell(ctx, frame, t.r, p.group) : tr(ctx, 'Ungrouped', 'بدون مجموعة'))));
                lastGroup = g;
            }
        }
        const tn = p.tone_field ? toneFor(t.r[p.tone_field]) : null;
        const range = `${ctx.fmt.date(t.r[p.start])} – ${ctx.fmt.date(t.r[p.end] ?? t.r[p.start])}`;
        const row = h('div', { class: 'gx-gantt-row', role: 'row' },
            h('div', { class: 'gx-gantt-label', role: 'rowheader' },
                h('span', { class: 'gx-gantt-name' }, cell(ctx, frame, t.r, p.task)),
                h('span', { class: 'gx-gantt-dates' }, range)),
            h('div', { class: 'gx-gantt-track', role: 'cell' }, guides(),
                h('span', {
                    class: ['gx-gantt-bar', tn && `gx-tone-${tn}`, tn && 'is-toned'],
                    style: { insetInlineStart: pct(t.a), width: `max(4px, ${(((t.b + 1 - t.a) / span) * 100).toFixed(3)}%)` },
                    title: `${cell(ctx, frame, t.r, p.task)}: ${range}${tn ? ` (${statusText(t.r[p.tone_field])})` : ''}`,
                })));
        grid.append(drillable(row, comp, ctx, t.r));
    }
    return h('div', { class: 'gx-gantt-wrap' }, grid,
        skipped ? h('p', { class: 'gx-st-more' }, count(ctx, skipped, 'row without a start date is not shown', 'rows without a start date are not shown', 'صفوف بلا تاريخ بداية غير معروضة')) : null);
}

// ── kanban summary ───────────────────────────────────────────────────────
function kanban(p, frame, ctx, comp) {
    const groups = new Map();
    for (const st of p.order || []) groups.set(text(st), []);
    for (const r of rows(frame)) {
        const k = text(r[p.status_field]);
        if (!groups.has(k)) groups.set(k, []);
        groups.get(k).push(r);
    }
    const per = p.per_column || 3;
    return h('div', { class: 'gx-kanban', style: { '--gx-kanban-cols': Math.max(1, groups.size) } }, [...groups].map(([st, list]) => {
        const t = toneFor(st, p.tones);
        return h('section', { class: `gx-kanban-col gx-tone-${t}` },
            h('header', { class: 'gx-kanban-head' },
                h('span', { class: 'gx-kanban-dot', 'aria-hidden': 'true' }),
                h('h4', { class: 'gx-kanban-title' }, st ? statusText(st) : tr(ctx, 'No status', 'بدون حالة')),
                h('span', { class: 'gx-kanban-count gx-num' }, String(list.length))),
            list.length ? h('ul', { class: 'gx-kanban-cards' }, list.slice(0, per).map((r) => drillable(h('li', { class: 'gx-kanban-card' },
                h('span', { class: 'gx-kanban-card-title' }, cell(ctx, frame, r, p.title_field)),
                p.meta_field && r[p.meta_field] !== null && r[p.meta_field] !== undefined && r[p.meta_field] !== ''
                    ? h('span', { class: 'gx-kanban-meta' }, cell(ctx, frame, r, p.meta_field)) : null), comp, ctx, r)))
                : h('p', { class: 'gx-kanban-none' }, tr(ctx, 'Nothing here', 'لا شيء هنا')),
            list.length > per ? h('p', { class: 'gx-st-more' }, tr(ctx, `+${list.length - per} more`, `+${list.length - per} أخرى`)) : null);
    }));
}

// ── calendar ─────────────────────────────────────────────────────────────
function firstWeekday(ctx) {
    try {
        const l = new Intl.Locale(intlLoc(ctx));
        const wi = l.getWeekInfo?.() || l.weekInfo;
        if (wi?.firstDay) return wi.firstDay % 7; // ISO 1=Mon..7=Sun → JS 0=Sun
    } catch { /* fall through */ }
    return 0;
}

function calendar(p, frame, ctx, comp) {
    const firstRow = rows(frame).find((r) => dayNum(r[p.date]) !== null);
    const ym = /^\d{4}-\d{2}$/.test(text(p.month)) ? p.month : (firstRow ? text(firstRow[p.date]).slice(0, 7) : null);
    if (!ym) return h('p', { class: 'gx-muted' }, tr(ctx, 'No dated entries to show.', 'لا توجد إدخالات مؤرخة للعرض.'));
    const [Y, M] = ym.split('-').map(Number);
    const start = Date.UTC(Y, M - 1, 1) / 86400000;
    const end = Date.UTC(Y, M, 1) / 86400000;
    const byDay = new Map();
    let outside = 0;
    for (const r of rows(frame)) {
        const d = dayNum(r[p.date]);
        if (d === null) continue;
        if (d < start || d >= end) { outside++; continue; }
        if (!byDay.has(d)) byDay.set(d, []);
        byDay.get(d).push(r);
    }
    const fw = firstWeekday(ctx);
    const lead = (fromDay(start).getUTCDay() - fw + 7) % 7;
    const wdFmt = new Intl.DateTimeFormat(intlLoc(ctx), { weekday: 'short', timeZone: 'UTC' });
    const longFmt = new Intl.DateTimeFormat(intlLoc(ctx), { weekday: 'long', day: 'numeric', month: 'long', timeZone: 'UTC' });
    const today = todayNum();
    const MAXCHIPS = 3;

    const head = h('div', { class: 'gx-cal-week is-head', role: 'row' }, Array.from({ length: 7 }, (_, i) =>
        h('span', { class: 'gx-cal-wd', role: 'columnheader' }, wdFmt.format(fromDay(3 + ((fw + i) % 7))))));
    // day 3 is 1970-01-04, a Sunday, so day 3 + w has JS weekday w.

    const cells = [];
    for (let i = 0; i < lead; i++) cells.push(h('div', { class: 'gx-cal-day is-pad', role: 'gridcell', 'aria-hidden': 'true' }));
    for (let d = start; d < end; d++) {
        const list = byDay.get(d) || [];
        const dn = fromDay(d).getUTCDate();
        cells.push(h('div', { class: ['gx-cal-day', d === today && 'is-today', list.length && 'has-entries'], role: 'gridcell',
            'aria-label': `${longFmt.format(fromDay(d))}${list.length ? `: ${list.map((r) => text(r[p.label])).join(', ')}` : ''}` },
            h('span', { class: 'gx-cal-num gx-num', 'aria-hidden': 'true' }, String(dn)),
            list.length ? h('ul', { class: 'gx-cal-chips', 'aria-hidden': 'true' }, list.map((r, i) => {
                const t = p.tone_field ? toneFor(r[p.tone_field]) : 'accent';
                const label = cell(ctx, frame, r, p.label);
                // Chips past the limit are hidden as text but still shown as dots in narrow panels.
                const over = list.length > MAXCHIPS && i >= MAXCHIPS - 1;
                return drillable(h('li', { class: ['gx-cal-chip', `gx-tone-${t}`, over && 'is-overflow'], title: label }, label), comp, ctx, r);
            }), list.length > MAXCHIPS ? h('li', { class: 'gx-cal-more' }, tr(ctx, `+${list.length - MAXCHIPS + 1} more`, `+${list.length - MAXCHIPS + 1} أخرى`)) : null) : null));
    }
    while (cells.length % 7) cells.push(h('div', { class: 'gx-cal-day is-pad', role: 'gridcell', 'aria-hidden': 'true' }));

    // Agenda list: shown instead of chip text when the panel is narrow.
    const agenda = h('ol', { class: 'gx-cal-agenda' }, [...byDay.keys()].sort((a, b) => a - b).flatMap((d) => byDay.get(d).map((r) => {
        const t = p.tone_field ? toneFor(r[p.tone_field]) : 'accent';
        return h('li', { class: `gx-tone-${t}` }, h('span', { class: 'gx-cal-agenda-date gx-num' }, ctx.fmt.date(fromDay(d).toISOString().slice(0, 10))),
            h('span', { class: 'gx-cal-agenda-dot', 'aria-hidden': 'true' }), h('span', {}, cell(ctx, frame, r, p.label)));
    })));

    return h('div', { class: 'gx-cal' },
        h('p', { class: 'gx-cal-month' }, ctx.fmt.date(ym), h('span', { class: 'gx-cal-count' }, count(ctx, [...byDay.values()].reduce((a, l) => a + l.length, 0), 'entry', 'entries', 'إدخالات'))),
        h('div', { class: 'gx-cal-grid', role: 'grid', 'aria-label': ctx.fmt.date(ym) }, head, h('div', { class: 'gx-cal-days', role: 'rowgroup' }, cells)),
        byDay.size ? agenda : null,
        outside ? h('p', { class: 'gx-st-more' }, count(ctx, outside, 'entry falls outside this month', 'entries fall outside this month', 'إدخالات خارج هذا الشهر')) : null);
}

// ── occupancy map ────────────────────────────────────────────────────────
function occupancy(p, frame, ctx, comp) {
    const groups = new Map();
    const counts = new Map();
    for (const r of rows(frame)) {
        const g = p.group_field ? text(r[p.group_field]) : '';
        if (!groups.has(g)) groups.set(g, { label: p.group_field ? cell(ctx, frame, r, p.group_field) : '', rows: [] });
        groups.get(g).rows.push(r);
        const st = text(r[p.status_field]);
        counts.set(st, (counts.get(st) || 0) + 1);
    }
    const stLabel = (st) => (st ? statusText(st) : tr(ctx, 'No status', 'بدون حالة'));
    const total = rows(frame).length;
    const tile = (r) => {
        const st = text(r[p.status_field]);
        const lbl = cell(ctx, frame, r, p.label_field);
        return drillable(h('li', { class: `gx-occ-tile gx-tone-${toneFor(st, p.tones)}`, title: `${lbl}: ${stLabel(st)}`, 'aria-label': `${lbl}: ${stLabel(st)}` }, lbl), comp, ctx, r);
    };
    return h('div', { class: 'gx-occ' },
        p.legend !== false ? h('ul', { class: 'gx-occ-legend' }, [...counts].map(([st, n]) => h('li', {},
            h('span', { class: `gx-occ-key gx-tone-${toneFor(st, p.tones)}`, 'aria-hidden': 'true' }),
            h('span', {}, stLabel(st)),
            h('span', { class: 'gx-occ-n gx-num' }, `${n}`),
            h('span', { class: 'gx-occ-pct gx-num' }, ctx.fmt.value((n / total) * 100, 'percent', { precision: 0 }))))) : null,
        [...groups.values()].map((g) => {
            const occ = g.rows.length;
            return h('section', { class: 'gx-occ-group' },
                p.group_field ? h('header', { class: 'gx-occ-head' },
                    h('h4', { class: 'gx-occ-title' }, g.label || tr(ctx, 'Unassigned', 'غير محدد')),
                    h('span', { class: 'gx-occ-sub gx-num' }, count(ctx, occ, 'unit', 'units', 'وحدات'))) : null,
                h('ul', { class: 'gx-occ-tiles' }, g.rows.map(tile)));
        }));
}

// ── media ────────────────────────────────────────────────────────────────
const FOCUS = { center: 'center', top: 'center top', bottom: 'center bottom', left: 'left center', right: 'right center' };

function image(p, frame, ctx) {
    const fit = p.fit === 'contain' ? 'contain' : 'cover';
    const notes = (p.annotations || []).slice(0, 8);
    const el = img(ctx, p.asset, p.caption || tr(ctx, 'Report image', 'صورة التقرير'), { style: `object-fit:${fit};object-position:${FOCUS[p.focus] || 'center'}` });
    const clamp01 = (v) => Math.max(0, Math.min(1, Number(v) || 0));
    return h('figure', { class: ['gx-image', `is-${fit}`, p.rounded !== false && 'is-rounded'] },
        h('div', { class: 'gx-image-frame' }, el,
            notes.map((a, i) => h('span', { class: ['gx-image-pin', tone(a.tone) && `gx-tone-${a.tone}`, tone(a.tone) && 'is-toned'],
                style: { left: `${(clamp01(a.x) * 100).toFixed(2)}%`, top: `${(clamp01(a.y) * 100).toFixed(2)}%` }, title: a.label, 'aria-hidden': 'true' }, String(i + 1)))),
        notes.length ? h('ol', { class: 'gx-image-notes' }, notes.map((a, i) => h('li', {},
            h('span', { class: ['gx-image-pin is-inline', tone(a.tone) && `gx-tone-${a.tone}`, tone(a.tone) && 'is-toned'], 'aria-hidden': 'true' }, String(i + 1)), a.label))) : null,
        p.caption ? h('figcaption', { class: 'gx-image-caption' }, p.caption) : null);
}

function gallery(p, frame, ctx) {
    const assets = (p.assets || []).slice(0, 8);
    const cols = Math.min(4, Math.max(2, p.columns || (assets.length === 4 ? 2 : Math.min(3, assets.length))));
    return h('ul', { class: 'gx-gallery', style: { '--gx-gallery-cols': cols } }, assets.map((ref, i) => {
        const cap = p.captions?.[i];
        return h('li', {}, h('figure', { class: 'gx-gallery-item' },
            h('div', { class: 'gx-gallery-frame' }, img(ctx, ref, cap || tr(ctx, `Image ${i + 1}`, `صورة ${i + 1}`))),
            cap ? h('figcaption', {}, cap) : null));
    }));
}

// ── narrative / slide primitives ─────────────────────────────────────────
/** Split text around emphasis phrases into text nodes and <strong> — never HTML. */
function emphasise(str, phrases) {
    const list = (phrases || []).map(text).filter(Boolean).sort((a, b) => b.length - a.length);
    if (!list.length) return [str];
    const re = new RegExp(list.map((x) => x.replace(/[.*+?^${}()|[\]\\]/g, '\\$&')).join('|'), 'gi');
    const out = [];
    let last = 0, m;
    while ((m = re.exec(str))) {
        if (m.index > last) out.push(str.slice(last, m.index));
        out.push(h('strong', { class: 'gx-statement-em' }, m[0]));
        last = m.index + m[0].length;
        if (!m[0].length) re.lastIndex++;
    }
    if (last < str.length) out.push(str.slice(last));
    return out;
}

function statement(p) {
    return h('figure', { class: ['gx-statement', `is-${p.size || 'l'}`, p.align === 'center' && 'is-center'] },
        h('p', { class: 'gx-statement-text' }, emphasise(text(p.text), p.emphasis)),
        p.attribution ? h('figcaption', { class: 'gx-statement-by' }, p.attribution) : null);
}

function callToAction(p, frame, ctx) {
    return h('div', { class: 'gx-cta' },
        p.headline ? h('p', { class: 'gx-cta-headline' }, p.headline) : null,
        h('ul', { class: 'gx-cta-list' }, (p.actions || []).map((a) => h('li', { class: 'gx-cta-item' },
            h('span', { class: 'gx-cta-box', 'aria-hidden': 'true' }),
            h('div', { class: 'gx-cta-main' },
                h('p', { class: 'gx-cta-label' }, a.label),
                a.detail ? h('p', { class: 'gx-cta-detail' }, a.detail) : null),
            a.owner || a.due ? h('dl', { class: 'gx-cta-meta' },
                a.owner ? h('div', { class: 'is-owner' }, h('dt', {}, tr(ctx, 'Owner', 'المسؤول')), h('dd', {}, a.owner)) : null,
                a.due ? h('div', { class: 'is-due' }, h('dt', {}, tr(ctx, 'Due', 'الموعد')), h('dd', {}, dateLabel(ctx, a.due))) : null) : null))));
}

function iconFeatures(p) {
    const items = p.items || [];
    const arr = p.arrangement || (items.length > 4 ? 'grid' : 'row');
    return h('ul', { class: ['gx-features', `is-${arr}`], style: { '--gx-feat-cols': arr === 'row' ? Math.max(1, items.length) : (items.length === 4 ? 2 : 3) } },
        items.map((it) => {
            const t = tone(it.tone);
            return h('li', { class: ['gx-feature', t && `gx-tone-${t}`, t && 'is-toned'] },
                h('span', { class: 'gx-feature-ic', 'aria-hidden': 'true' }, icon(it.icon || 'circle')),
                h('div', { class: 'gx-feature-body' },
                    h('p', { class: 'gx-feature-title' }, it.title),
                    it.text ? h('p', { class: 'gx-feature-text' }, it.text) : null));
        }));
}

function beforeAfter(p, frame, ctx) {
    const side = (x, cls, def) => h('section', { class: `gx-ba-side ${cls}` },
        h('p', { class: 'gx-ba-label' }, x?.label || def),
        h('p', { class: 'gx-ba-title' }, x?.title || ''),
        bulletList(x?.points, 'gx-ba-points'));
    return h('div', { class: 'gx-ba' },
        side(p.before, 'is-before', tr(ctx, 'Before', 'قبل')),
        h('span', { class: 'gx-ba-arrow', 'aria-hidden': 'true' }, icon('arrow-right')),
        side(p.after, 'is-after', tr(ctx, 'After', 'بعد')));
}

export default {
    timeline: { allowEmpty: true, render: timeline },
    event_history: { render: eventHistory },
    roadmap: { allowEmpty: true, render: roadmap },
    process_flow: { allowEmpty: true, render: processFlow },
    org_chart: { allowEmpty: true, render: orgChart },
    network_graph: { allowEmpty: true, render: networkGraph },
    comparison_matrix: { allowEmpty: true, render: comparisonMatrix },
    risk_matrix: { allowEmpty: true, render: riskMatrix },
    decision_matrix: { allowEmpty: true, render: decisionMatrix },
    gantt_chart: { render: gantt },
    kanban_summary: { render: kanban },
    calendar_view: { render: calendar },
    occupancy_map: { render: occupancy },
    image: { allowEmpty: true, render: image },
    image_gallery: { allowEmpty: true, render: gallery },
    statement: { allowEmpty: true, render: statement },
    call_to_action: { allowEmpty: true, render: callToAction },
    icon_features: { allowEmpty: true, render: iconFeatures },
    before_after: { allowEmpty: true, render: beforeAfter },
};
