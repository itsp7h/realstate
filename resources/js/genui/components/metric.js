// Metric components. A KPI group is one ruled strip, not a row of cards;
// figures count up once on open (skipped under reduced motion).
import { h, icon } from '../dom.js';
import { deltaTone } from '../format.js';
import { colLabel, unitSuffix, toneFor } from './shared.js';

const SVG = 'http://www.w3.org/2000/svg';
function s(tag, attrs = {}, ...kids) {
    const el = document.createElementNS(SVG, tag);
    for (const [k, v] of Object.entries(attrs)) if (v !== null && v !== undefined) el.setAttribute(k, String(v));
    kids.flat().forEach((k) => k && el.append(k));
    return el;
}

/** Figure that counts up from zero to its formatted value once. */
function figure(ctx, raw, format, col, cls = 'gx-figure', animate = true) {
    const text = ctx.fmt.value(raw, format, col);
    const el = h('span', { class: `${cls} gx-num` }, text);
    const target = ctx.fmt.num(raw);
    if (animate && ctx.motion !== 'none' && target !== null && Math.abs(target) > 0) {
        el.textContent = ctx.fmt.value(0, format, col);
        ctx.onMount(() => {
            const dur = ctx.motion === 'expressive' ? 1100 : 800;
            const t0 = performance.now() + 250; // after the sheet settles
            const step = (t) => {
                const k = Math.min(1, Math.max(0, (t - t0) / dur));
                const e = 1 - Math.pow(1 - k, 3);
                el.textContent = k >= 1 ? text : ctx.fmt.value(target * e, format === 'auto' && col?.type === 'integer' ? 'integer' : format, col);
                if (k < 1) requestAnimationFrame(step);
            };
            requestAnimationFrame(step);
        });
    }
    return el;
}

function delta(ctx, value, base, rule = 'higher_is_better', mode = 'percent', format, col) {
    const v = ctx.fmt.num(value); const b = ctx.fmt.num(base);
    if (v === null || b === null || mode === 'none') return null;
    const diff = v - b;
    const tone = deltaTone(diff, rule);
    const arrow = diff > 0 ? 'arrow-up' : diff < 0 ? 'arrow-down' : 'minus';
    const txt = mode === 'absolute' || b === 0
        ? (diff > 0 ? '+' : '') + ctx.fmt.value(diff, format, col)
        : (diff > 0 ? '+' : '') + ctx.fmt.value((diff / Math.abs(b)) * 100, 'percent', { precision: 1 });
    return { el: h('span', { class: `gx-delta gx-tone-${tone}` }, icon(arrow), txt), tone, diff };
}

function kpi(ctx, frame, row, item, animate) {
    const col = ctx.column(frame, item.value);
    const d = item.compare ? delta(ctx, row?.[item.value], row?.[item.compare], item.tone_rule, item.delta || 'percent', item.format, col) : null;
    return h('div', { class: 'gx-kpi' },
        h('p', { class: 'gx-kpi-label' }, icon(item.icon, 'gx-kpi-ic'), item.label || colLabel(ctx, frame, item.value)),
        h('p', { class: 'gx-kpi-value' }, figure(ctx, row?.[item.value], item.format || 'auto', col, 'gx-figure', animate), unitSuffix(ctx, item.format, col)),
        d ? h('p', { class: 'gx-kpi-delta' }, d.el, h('span', { class: 'gx-muted' }, ' ', item.compare_label || `vs ${colLabel(ctx, frame, item.compare).toLowerCase()}`)) : null);
}

function sparkSvg(values, tone = 'accent', area = true, w = 120, hgt = 32) {
    const nums = values.map(Number).filter(Number.isFinite);
    if (nums.length < 2) return null;
    const min = Math.min(...nums), max = Math.max(...nums), span = max - min || 1;
    const pts = nums.map((v, i) => [(i / (nums.length - 1)) * w, hgt - 3 - ((v - min) / span) * (hgt - 6)]);
    const d = pts.map((p, i) => `${i ? 'L' : 'M'}${p[0].toFixed(1)},${p[1].toFixed(1)}`).join('');
    return s('svg', { class: `gx-spark gx-tone-${tone}`, viewBox: `0 0 ${w} ${hgt}`, preserveAspectRatio: 'none', 'aria-hidden': 'true' },
        area ? s('path', { d: `${d}L${w},${hgt}L0,${hgt}Z`, class: 'gx-spark-area' }) : null,
        s('path', { d, class: 'gx-spark-line', 'vector-effect': 'non-scaling-stroke' }),
        s('circle', { cx: pts.at(-1)[0], cy: pts.at(-1)[1], r: 2.5, class: 'gx-spark-dot' }));
}

function ratio(ctx, value, max) {
    const v = ctx.fmt.num(value), m = ctx.fmt.num(max);
    if (v === null || !m) return 0;
    return Math.max(0, Math.min(1, v / m));
}

export default {
    kpi_card: {
        render: (p, f, ctx, comp) => {
            const row = ctx.pickRow(f, p.row);
            const el = h('div', { class: 'gx-kpi-card' },
                comp.title ? h('p', { class: 'gx-kpi-label' }, comp.title) : null,
                kpi(ctx, f, row, { ...p, label: comp.title ? null : p.label }, p.animate !== false));
            if (comp.title) el.querySelector('.gx-kpi .gx-kpi-label')?.remove();
            if (p.sparkline) {
                const sf = ctx.frame(p.sparkline.binding);
                const sv = sparkSvg((sf?.rows || []).map((r) => r[p.sparkline.y]), 'accent');
                if (sv) el.append(sv);
            }
            return el;
        },
    },

    kpi_grid: {
        render: (p, f, ctx) => {
            let cells;
            if (p.items?.length) {
                const row = ctx.pickRow(f, p.row);
                cells = p.items.map((it) => kpi(ctx, f, row, { format: p.format, tone_rule: p.tone_rule, ...it }, p.animate !== false));
            } else {
                cells = (f.rows || []).slice(0, 8).map((r) => kpi(ctx, f, r, {
                    value: p.value_field, compare: p.compare_field, format: p.format, tone_rule: p.tone_rule,
                    label: String(r[p.label_field] ?? ''),
                }, p.animate !== false));
            }
            return h('div', { class: 'gx-kpi-strip', style: { '--gx-kpi-cols': Math.min(cells.length, p.columns || cells.length) } }, cells);
        },
    },

    big_number: {
        render: (p, f, ctx) => {
            const row = ctx.pickRow(f, p.row);
            const col = ctx.column(f, p.value);
            const d = p.compare ? delta(ctx, row?.[p.value], row?.[p.compare], p.tone_rule, 'percent', p.format, col) : null;
            const len = String(ctx.fmt.value(row?.[p.value], p.format || 'auto', col) ?? '').length;
            return h('div', { class: ['gx-big', p.align === 'center' && 'is-center'], style: { '--gx-big-len': String(Math.max(3, len)) } },
                h('p', { class: 'gx-big-value' }, figure(ctx, row?.[p.value], p.format || 'auto', col, 'gx-figure', p.animate !== false), unitSuffix(ctx, p.format, col)),
                h('p', { class: 'gx-big-label' }, p.label),
                p.context || d ? h('p', { class: 'gx-big-context' }, d?.el, p.context ? ' ' + p.context : null) : null);
        },
    },

    comparison_metric: {
        render: (p, f, ctx, comp) => {
            const side = (x) => {
                const row = ctx.pickRow(f, x.row);
                const col = ctx.column(f, x.value);
                return { row, col, raw: row?.[x.value], label: x.label || colLabel(ctx, f, x.value) };
            };
            const a = side(p.a), b = side(p.b);
            const d = delta(ctx, b.raw, a.raw, p.tone_rule, 'percent', p.format, a.col);
            const cell = (x, cls) => h('div', { class: `gx-cmp-side ${cls}` }, h('p', { class: 'gx-kpi-label' }, x.label),
                h('p', { class: 'gx-kpi-value' }, figure(ctx, x.raw, p.format || 'auto', x.col), unitSuffix(ctx, p.format, x.col)));
            return h('div', { class: 'gx-cmp' }, cell(a, 'is-a'),
                h('div', { class: 'gx-cmp-mid', 'aria-hidden': d ? null : 'true' }, d ? d.el : icon('arrow-right')), cell(b, 'is-b'));
        },
    },

    variance_indicator: {
        render: (p, f, ctx) => {
            const row = ctx.pickRow(f, p.row);
            const col = ctx.column(f, p.value);
            const abs = delta(ctx, row?.[p.value], row?.[p.base], p.tone_rule, 'absolute', p.format, col);
            const pct = delta(ctx, row?.[p.value], row?.[p.base], p.tone_rule, 'percent', p.format, col);
            return h('div', { class: 'gx-variance' },
                h('p', { class: 'gx-kpi-label' }, p.label || `${colLabel(ctx, f, p.value)} vs ${colLabel(ctx, f, p.base).toLowerCase()}`),
                h('p', { class: 'gx-variance-row' }, abs?.el, pct ? h('span', { class: 'gx-muted' }, ' (', pct.el.textContent, ')') : null),
                h('p', { class: 'gx-muted' }, `${ctx.fmt.value(row?.[p.value], p.format, col)} against ${ctx.fmt.value(row?.[p.base], p.format, col)}`));
        },
    },

    progress_bar: {
        render: (p, f, ctx) => {
            const rows = (f.rows || []).slice(0, p.limit || 12);
            const col = ctx.column(f, p.value);
            return h('ul', { class: 'gx-bars' }, rows.map((r) => {
                const max = p.max ? r[p.max] : p.max_value ?? 100;
                const k = ratio(ctx, r[p.value], max);
                const pct = k * 100;
                const tone = (p.thresholds || []).slice().sort((x, y) => x.at - y.at).reduce((t, th) => (k >= th.at ? th.tone : t), 'accent');
                return h('li', { class: 'gx-bar-row' },
                    h('div', { class: 'gx-bar-head' }, h('span', {}, p.label_field ? r[p.label_field] : (p.label || colLabel(ctx, f, p.value))),
                        h('span', { class: 'gx-num' }, ctx.fmt.value(r[p.value], p.format, col), p.max ? h('span', { class: 'gx-muted' }, ` / ${ctx.fmt.value(max, p.format, col)}`) : null)),
                    h('div', { class: `gx-bar gx-tone-${tone}`, role: 'progressbar', 'aria-valuenow': Math.round(pct), 'aria-valuemin': 0, 'aria-valuemax': 100 },
                        h('span', { style: { '--gx-k': k.toFixed(4) } })));
            }));
        },
    },

    progress_ring: {
        render: (p, f, ctx) => {
            const row = ctx.pickRow(f, p.row);
            const max = p.max ? row?.[p.max] : p.max_value ?? 100;
            const k = ratio(ctx, row?.[p.value], max);
            const r = 42, c = 2 * Math.PI * r;
            const col = ctx.column(f, p.value);
            return h('div', { class: `gx-ring gx-tone-${p.tone || 'accent'}` },
                s('svg', { viewBox: '0 0 100 100', role: 'img', 'aria-label': `${Math.round(k * 100)}%` },
                    s('circle', { cx: 50, cy: 50, r, class: 'gx-ring-track' }),
                    s('circle', { cx: 50, cy: 50, r, class: 'gx-ring-fill', 'stroke-dasharray': c.toFixed(2), 'stroke-dashoffset': (c * (1 - k)).toFixed(2), transform: 'rotate(-90 50 50)' })),
                h('div', { class: 'gx-ring-center' }, h('span', { class: 'gx-ring-value gx-num' }, ctx.fmt.value(row?.[p.value], p.format, col)),
                    p.label ? h('span', { class: 'gx-ring-label' }, p.label) : null));
        },
    },

    gauge: {
        render: (p, f, ctx) => {
            const row = ctx.pickRow(f, p.row);
            const min = p.min_value ?? 0;
            const max = p.max ? ctx.fmt.num(row?.[p.max]) : (p.max_value ?? 100);
            const v = ctx.fmt.num(row?.[p.value]) ?? min;
            const k = Math.max(0, Math.min(1, (v - min) / ((max - min) || 1)));
            const arc = (a0, a1) => {
                const pt = (a) => [50 + 40 * Math.cos(Math.PI * (1 - a)), 54 - 40 * Math.sin(Math.PI * (1 - a))];
                const [x0, y0] = pt(a0), [x1, y1] = pt(a1);
                return `M${x0.toFixed(2)},${y0.toFixed(2)} A40,40 0 0 1 ${x1.toFixed(2)},${y1.toFixed(2)}`;
            };
            let prev = 0;
            const bands = (p.bands || []).map((b) => { const to = Math.max(0, Math.min(1, (b.to - min) / ((max - min) || 1))); const el = s('path', { d: arc(prev, to), class: `gx-gauge-band gx-tone-${b.tone}` }); prev = to; return el; });
            const ang = Math.PI * (1 - k);
            const col = ctx.column(f, p.value);
            return h('div', { class: 'gx-gauge' },
                s('svg', { viewBox: '0 0 100 62', role: 'img', 'aria-label': `${p.label || ''} ${ctx.fmt.value(row?.[p.value], p.format, col)}` },
                    s('path', { d: arc(0, 1), class: 'gx-gauge-track' }), bands,
                    s('path', { d: arc(0, Math.max(0.001, k)), class: 'gx-gauge-fill' }),
                    s('line', { x1: 50, y1: 54, x2: (50 + 32 * Math.cos(ang)).toFixed(2), y2: (54 - 32 * Math.sin(ang)).toFixed(2), class: 'gx-gauge-needle' }),
                    s('circle', { cx: 50, cy: 54, r: 3, class: 'gx-gauge-hub' })),
                h('p', { class: 'gx-gauge-value gx-num' }, ctx.fmt.value(row?.[p.value], p.format, col), unitSuffix(ctx, p.format, col)),
                p.label ? h('p', { class: 'gx-muted gx-center' }, p.label) : null);
        },
    },

    target_vs_actual: {
        render: (p, f, ctx) => {
            const rows = (f.rows || []).slice(0, p.limit || 10);
            const col = ctx.column(f, p.actual);
            const max = Math.max(...rows.flatMap((r) => [ctx.fmt.num(r[p.actual]) ?? 0, ctx.fmt.num(r[p.target]) ?? 0]), 1);
            return h('div', {},
                h('p', { class: 'gx-legend' }, h('span', { class: 'gx-key is-actual' }), p.actual_label || colLabel(ctx, f, p.actual),
                    h('span', { class: 'gx-key is-target' }), p.target_label || colLabel(ctx, f, p.target)),
                h('ul', { class: 'gx-bars' }, rows.map((r) => {
                    const a = ctx.fmt.num(r[p.actual]) ?? 0, t = ctx.fmt.num(r[p.target]) ?? 0;
                    const tone = a >= t ? 'positive' : 'warning';
                    return h('li', { class: 'gx-bar-row' },
                        h('div', { class: 'gx-bar-head' }, h('span', {}, r[p.label_field]),
                            h('span', { class: 'gx-num' }, ctx.fmt.value(r[p.actual], p.format, col), h('span', { class: 'gx-muted' }, ` / ${ctx.fmt.value(r[p.target], p.format, col)}`))),
                        h('div', { class: `gx-bar is-tva gx-tone-${tone}` }, h('span', { style: { '--gx-k': (a / max).toFixed(4) } }),
                            h('i', { class: 'gx-target-mark', style: { '--gx-k': (t / max).toFixed(4) }, 'aria-hidden': 'true' })));
                })));
        },
    },

    sparkline: {
        render: (p, f, ctx) => {
            const vals = (f.rows || []).map((r) => r[p.y]);
            const last = f.rows?.at(-1)?.[p.y];
            const col = ctx.column(f, p.y);
            return h('div', { class: 'gx-sparkcard' },
                h('div', {}, h('p', { class: 'gx-kpi-label' }, p.label || colLabel(ctx, f, p.y)),
                    h('p', { class: 'gx-kpi-value is-sm gx-num' }, ctx.fmt.value(last, p.format, col))),
                sparkSvg(vals, p.tone || 'accent', p.area !== false, 160, 40));
        },
    },

    ranking_indicator: {
        render: (p, f, ctx) => {
            const row = ctx.pickRow(f, p.row);
            const rank = ctx.fmt.num(row?.[p.rank]), total = ctx.fmt.num(row?.[p.total]);
            const k = rank && total ? 1 - (rank - 1) / Math.max(1, total - 1) : 0;
            return h('div', { class: 'gx-rank' },
                h('p', { class: 'gx-rank-value gx-num' }, rank ? `#${rank}` : '—', h('span', { class: 'gx-muted' }, total ? ` of ${total}` : '')),
                p.label ? h('p', { class: 'gx-muted' }, p.label) : null,
                h('div', { class: `gx-bar gx-tone-${toneFor(k > 0.66 ? 'good' : k > 0.33 ? 'medium' : 'bad')}` }, h('span', { style: { '--gx-k': k.toFixed(3) } })));
        },
    },
};
