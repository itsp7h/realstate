// Chart components (Apache ECharts, SVG renderer so print/PDF stays vector).
// Every option is built by a pure function — build(type, props, frame, ctx,
// theme) — so the shapes can be tested without a DOM. Colours are read from
// the app's CSS tokens at draw time and re-read when the theme flips.
import * as echarts from 'echarts/core';
import {
    LineChart, BarChart, PieChart, ScatterChart, RadarChart, HeatmapChart, FunnelChart,
    TreemapChart, SunburstChart, BoxplotChart, CandlestickChart, SankeyChart,
} from 'echarts/charts';
import {
    GridComponent, TooltipComponent, LegendComponent, MarkLineComponent, CalendarComponent,
    VisualMapComponent, DataZoomComponent, RadarComponent, TitleComponent,
} from 'echarts/components';
import { SVGRenderer } from 'echarts/renderers';
import { LegacyGridContainLabel } from 'echarts/features';
import { h, token } from '../dom.js';
import { colLabel, humanize } from './shared.js';

echarts.use([
    LineChart, BarChart, PieChart, ScatterChart, RadarChart, HeatmapChart, FunnelChart, TreemapChart,
    SunburstChart, BoxplotChart, CandlestickChart, SankeyChart, GridComponent, TooltipComponent,
    LegendComponent, MarkLineComponent, CalendarComponent, VisualMapComponent, DataZoomComponent,
    RadarComponent, TitleComponent, SVGRenderer, LegacyGridContainLabel,
]);

export const HEIGHTS = { xs: 160, s: 220, m: 300, l: 380, xl: 480 };
const FACET_HEIGHTS = { xs: 110, s: 130, m: 160, l: 200, xl: 240 };

const TYPE_LABEL = {
    line_chart: 'Line chart', area_chart: 'Area chart', bar_chart: 'Bar chart', horizontal_bar_chart: 'Horizontal bar chart',
    grouped_bar_chart: 'Grouped bar chart', stacked_bar_chart: 'Stacked bar chart', combination_chart: 'Combination chart',
    pie_chart: 'Pie chart', donut_chart: 'Donut chart', scatter_plot: 'Scatter plot', bubble_chart: 'Bubble chart',
    radar_chart: 'Radar chart', heatmap: 'Heatmap', calendar_heatmap: 'Calendar heatmap', waterfall_chart: 'Waterfall chart',
    funnel_chart: 'Funnel chart', treemap: 'Treemap', sunburst_chart: 'Sunburst chart', histogram: 'Histogram',
    box_plot: 'Box plot', pareto_chart: 'Pareto chart', candlestick_chart: 'Candlestick chart',
    small_multiples: 'Small multiples', sankey_diagram: 'Sankey diagram',
};

// ── Theme & colour ──────────────────────────────────────────────────────────

const TOKENS = {
    primary: '--chart-primary', accent: '--chart-accent', income: '--chart-income', expenses: '--chart-expenses',
    credits: '--chart-credits', debits: '--chart-debits', profit: '--chart-profit',
    text: '--text-primary', text2: '--text-secondary', muted: '--text-muted', faint: '--text-faint',
    cardBorder: '--card-border', rowBorder: '--row-border', cardBg: '--card-bg', canvas: '--page-canvas', font: '--font-body',
    success: '--tone-success-fg', danger: '--tone-danger-fg', warning: '--tone-warning-fg', info: '--tone-info-fg',
    neutral: '--tone-neutral-fg', toneAccent: '--tone-accent-fg',
};

/** Resolve every chart token once. `read` defaults to the live CSS custom properties. */
export function resolveTheme(read = token) {
    const t = {};
    for (const [k, name] of Object.entries(TOKENS)) t[k] = read(name) || '';
    // Missing tokens fall back to other tokens, never to literal colours.
    t.text ||= 'black'; t.text2 ||= t.text; t.muted ||= t.text2; t.faint ||= t.muted;
    t.primary ||= t.text; t.accent ||= t.primary; t.cardBg ||= 'white'; t.canvas ||= t.cardBg;
    t.cardBorder ||= t.faint; t.rowBorder ||= t.cardBorder;
    for (const k of ['income', 'expenses', 'credits', 'debits', 'profit']) t[k] ||= t.primary;
    for (const k of ['success', 'danger', 'warning', 'info', 'neutral', 'toneAccent']) t[k] ||= t.text2;
    t.font ||= 'sans-serif';
    return t;
}

function parseColor(c) {
    const s = String(c || '').trim();
    let m = s.match(/^#([0-9a-f]{3,8})$/i);
    if (m) {
        let x = m[1];
        if (x.length <= 4) x = x.split('').map((ch) => ch + ch).join('');
        return [parseInt(x.slice(0, 2), 16), parseInt(x.slice(2, 4), 16), parseInt(x.slice(4, 6), 16), x.length === 8 ? parseInt(x.slice(6, 8), 16) / 255 : 1];
    }
    m = s.match(/^rgba?\(([^)]+)\)$/i);
    if (m) {
        const p = m[1].split(/[\s,/]+/).filter(Boolean).map(parseFloat);
        return [p[0], p[1], p[2], p[3] ?? 1];
    }
    return null;
}

/** Linear blend a→b (t = 0..1). Unparseable colours fall back to a. */
export function mix(a, b, t) {
    const x = parseColor(a), y = parseColor(b);
    if (!x || !y) return t < 0.5 ? a : b;
    const c = x.map((v, i) => v + (y[i] - v) * t);
    return `rgba(${Math.round(c[0])},${Math.round(c[1])},${Math.round(c[2])},${+c[3].toFixed(3)})`;
}

const alpha = (c, a) => { const x = parseColor(c); return x ? `rgba(${x[0]},${x[1]},${x[2]},${a})` : c; };

function luminance(c) {
    const x = parseColor(c);
    if (!x) return 0.5;
    const [r, g, b] = x.slice(0, 3).map((v) => { v /= 255; return v <= 0.03928 ? v / 12.92 : ((v + 0.055) / 1.055) ** 2.4; });
    return 0.2126 * r + 0.7152 * g + 0.0722 * b;
}

/** Whichever of the two theme text colours reads better on `fill`. */
function onFill(fill, theme) {
    const lf = luminance(fill);
    const contrast = (c) => { const l = luminance(c); return (Math.max(l, lf) + 0.05) / (Math.min(l, lf) + 0.05); };
    return contrast(theme.text) >= contrast(theme.cardBg) ? theme.text : theme.cardBg;
}

export function toneColor(tone, theme) {
    return {
        positive: theme.success, success: theme.success, negative: theme.danger, danger: theme.danger,
        warning: theme.warning, info: theme.info, accent: theme.toneAccent, neutral: theme.neutral, muted: theme.faint,
    }[tone] || theme.neutral;
}

/** n colours for the requested strategy. */
export function palette(kind, n, theme) {
    const count = Math.max(1, n);
    const cat = [theme.primary, theme.accent, theme.income, theme.credits, theme.profit, theme.expenses, theme.debits];
    const span = (i) => (count === 1 ? 1 : i / (count - 1));
    switch (kind) {
        case 'sequential': return Array.from({ length: count }, (_, i) => mix(theme.canvas, theme.primary, 1 - 0.7 * span(i)));
        case 'tonal': return Array.from({ length: count }, (_, i) => mix(theme.primary, theme.canvas, 0.65 * span(i)));
        case 'diverging': return Array.from({ length: count }, (_, i) => {
            const t = count === 1 ? 1 : i / (count - 1);
            return t < 0.5 ? mix(theme.expenses, theme.canvas, t * 1.6) : mix(theme.canvas, theme.income, 0.2 + (t - 0.5) * 1.6);
        });
        default: return Array.from({ length: count }, (_, i) => cat[i % cat.length]);
    }
}

// ── Data helpers ────────────────────────────────────────────────────────────

const esc = (s) => String(s ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
const DATE_RE = /^\d{4}-\d{2}(-\d{2})?([T ][\d:.]+Z?)?$/;

function helpers(ctx, frame, p) {
    const fmt = p.format || 'auto';
    const col = (k) => ctx.column(frame, k);
    const num = (v) => ctx.fmt.num(v);
    /** Display text with unit, e.g. "4,200.500 BHD". */
    const val = (v, k, f = fmt) => {
        const c = col(k);
        const u = ctx.fmt.unit(f, c);
        const t = ctx.fmt.value(v, f, c);
        return u && t !== '—' ? `${t} ${u}` : t;
    };
    const bare = (v, k, f = fmt) => ctx.fmt.value(v, f, col(k));
    const axis = (k, f = fmt) => {
        const r = ctx.fmt.resolveFormat(f, col(k));
        return r === 'raw' || r === 'date' || r === 'datetime' || r === 'boolean' ? (v) => ctx.fmt.value(v, 'compact') : ctx.fmt.axis(f, col(k));
    };
    const cat = (v, k) => {
        if (v === null || v === undefined || v === '') return '—';
        const c = col(k);
        if (c?.type === 'date' || c?.type === 'datetime' || (typeof v === 'string' && DATE_RE.test(v))) return ctx.fmt.date(v, c?.type === 'datetime');
        if (c && ['integer', 'decimal', 'money', 'percent'].includes(c.type)) return ctx.fmt.value(v, 'auto', c);
        return String(v);
    };
    const label = (k) => colLabel(ctx, frame, k);
    return { fmt, col, num, val, bare, axis, cat, label };
}

/** Presentation-level sort + limit on the rows we plot. */
function prepare(rows, p, key, H, defaultSort = 'none') {
    let out = [...(rows || [])];
    const sort = p.sort || defaultSort;
    if (key && (sort === 'asc' || sort === 'desc')) {
        const d = sort === 'asc' ? 1 : -1;
        out.sort((a, b) => ((H.num(a[key]) ?? -Infinity) - (H.num(b[key]) ?? -Infinity)) * d);
    }
    if (p.limit && p.limit > 0) out = out.slice(0, p.limit);
    return out;
}

function seriesList(p, frame, exclude = []) {
    if (p.series?.length) return p.series;
    if (p.y) return [{ key: p.y }];
    const c = (frame.columns || []).find((x) => ['integer', 'decimal', 'money', 'percent'].includes(x.type) && !exclude.includes(x.key));
    return c ? [{ key: c.key }] : [];
}

const isHl = (p, v) => Array.isArray(p.highlight) && p.highlight.length > 0 && p.highlight.some((x) => String(x) === String(v));
const hasHl = (p) => Array.isArray(p.highlight) && p.highlight.length > 0;

function uniq(list) { const s = new Set(); const out = []; for (const v of list) { const k = String(v); if (!s.has(k)) { s.add(k); out.push(v); } } return out; }

function quantile(sorted, q) {
    if (!sorted.length) return null;
    const pos = (sorted.length - 1) * q, lo = Math.floor(pos), hi = Math.ceil(pos);
    return sorted[lo] + (sorted[hi] - sorted[lo]) * (pos - lo);
}

function niceCeil(v) {
    if (!(v > 0)) return 1;
    const e = 10 ** Math.floor(Math.log10(v));
    return [1, 1.2, 1.5, 2, 2.5, 3, 4, 5, 6, 8, 10].map((m) => m * e).find((m) => m >= v) ?? v;
}

// ── Option scaffolding ──────────────────────────────────────────────────────

function baseOption(theme, ctx) {
    const on = ctx.motion !== 'none';
    return {
        animation: on,
        animationDuration: on ? (ctx.motion === 'expressive' ? 900 : 700) : 0,
        animationEasing: 'cubicOut',
        animationDurationUpdate: on ? 250 : 0,
        textStyle: { fontFamily: theme.font, color: theme.muted, fontSize: 11 },
        tooltip: {
            confine: true,
            backgroundColor: theme.cardBg, borderColor: theme.cardBorder, borderWidth: 1, padding: [8, 10],
            textStyle: { color: theme.text, fontSize: 12, fontFamily: theme.font },
            extraCssText: 'box-shadow:none;border-radius:6px;',
        },
    };
}

function legend(theme, ctx, show) {
    if (!show) return { show: false };
    return {
        show: true, top: 0, [ctx.dir === 'rtl' ? 'right' : 'left']: 0, icon: 'roundRect', itemWidth: 10, itemHeight: 10, itemGap: 16,
        textStyle: { color: theme.text2, fontSize: 12, fontFamily: theme.font },
        inactiveColor: theme.faint,
    };
}

function catAxis(theme, data, extra = {}) {
    return {
        type: 'category', data,
        axisLine: { show: true, lineStyle: { color: theme.cardBorder } },
        axisTick: { show: false },
        axisLabel: { color: theme.muted, fontSize: 11, hideOverlap: true, margin: 10 },
        splitLine: { show: false },
        ...extra,
    };
}

function valAxis(theme, formatter, p, extra = {}) {
    return {
        type: 'value',
        axisLine: { show: false }, axisTick: { show: false },
        axisLabel: { color: theme.muted, fontSize: 11, formatter, margin: 10 },
        splitLine: { show: p.show_grid !== false, lineStyle: { color: theme.rowBorder, width: 1 } },
        ...extra,
    };
}

function axisName(theme, name, gap) {
    return name ? { name, nameLocation: 'middle', nameGap: gap, nameTextStyle: { color: theme.muted, fontSize: 11 } } : {};
}

function tipRow(marker, name, value) {
    return `<div style="display:flex;gap:12px;justify-content:space-between;align-items:baseline">`
        + `<span>${marker || ''}${esc(name)}</span><strong style="font-variant-numeric:tabular-nums;font-weight:600">${esc(value)}</strong></div>`;
}
const tipHead = (t) => `<div style="margin-bottom:4px;font-weight:600">${esc(t)}</div>`;

function referenceLines(p, theme, H, key, horizontal) {
    if (!p.reference_lines?.length) return undefined;
    return {
        silent: true, symbol: 'none', animation: false,
        data: p.reference_lines.map((r) => {
            const c = toneColor(r.tone || 'neutral', theme);
            const txt = [r.label, H.bare(r.value, key)].filter(Boolean).join(' ');
            return {
                [horizontal ? 'xAxis' : 'yAxis']: Number(r.value),
                lineStyle: { color: c, type: 'dashed', width: 1 },
                label: { formatter: txt, color: c, fontSize: 11, position: 'insideEndTop' },
            };
        }),
    };
}

/** One-sentence description for screen readers. */
function summarize(type, measures, dim, n, peak) {
    let s = `${TYPE_LABEL[type] || 'Chart'} of ${measures.filter(Boolean).join(' and ') || 'values'}`;
    if (dim) s += ` by ${dim}`;
    s += `, ${n} ${n === 1 ? 'point' : 'points'}`;
    if (peak) s += `; highest ${peak.name ? peak.name + ' ' : ''}${peak.value}${peak.at ? ' in ' + peak.at : ''}`;
    return s + '.';
}

function peakOf(rows, key, H, catKey, name) {
    let best = null;
    for (const r of rows) { const v = H.num(r[key]); if (v !== null && (best === null || v > best.v)) best = { v, r }; }
    return best ? { name, value: H.val(best.r[key], key), at: catKey ? H.cat(best.r[catKey], catKey) : null } : null;
}

// ── Builders ────────────────────────────────────────────────────────────────
// Each returns { option, rows, rowAt(params), valueAt(params), summary, table:{head, rows} }.

function cartesian(type, p, frame, ctx, theme, o = {}) {
    const H = helpers(ctx, frame, p);
    const S = seriesList(p, frame, [p.x]);
    if (!S.length) throw new Error('No numeric column to plot.');
    const rows = prepare(frame.rows, p, S[0].key, H);
    const horizontal = !!o.horizontal;
    const rtl = ctx.dir === 'rtl';
    const cats = rows.map((r) => H.cat(r[p.x], p.x));
    const colors = palette(p.palette, S.length, theme);
    const isRight = (s) => s.axis === 'secondary' || s.axis === 'right';
    const dual = type === 'combination_chart' && S.some(isRight);
    const leftKey = (S.find((s) => !isRight(s)) || S[0]).key;
    const rightKey = dual ? S.find(isRight).key : null;
    const pct = !!o.percent;
    const totals = pct ? rows.map((r) => S.reduce((a, s) => a + Math.abs(H.num(r[s.key]) ?? 0), 0)) : null;
    const single = S.length === 1;

    const series = S.map((s, si) => {
        const kind = type === 'combination_chart' ? (s.kind || (si === 0 ? 'bar' : 'line')) : o.kind;
        const color = s.tone ? toneColor(s.tone, theme) : colors[si];
        const isBar = kind === 'bar';
        const top = !o.stacked || si === S.length - 1;
        const radius = !isBar || !top ? 0 : horizontal ? (rtl ? [2, 0, 0, 2] : [0, 2, 2, 0]) : [2, 2, 0, 0];
        const data = rows.map((r, i) => {
            let v = H.num(r[s.key]);
            if (pct && v !== null) v = totals[i] ? (Math.abs(v) / totals[i]) * 100 : 0;
            if (!hasHl(p)) return v;
            const hl = isHl(p, r[p.x]);
            if (isBar) return { value: v, itemStyle: single ? { color: hl ? theme.accent : theme.primary, opacity: hl ? 1 : 0.4 } : { opacity: hl ? 1 : 0.35 } };
            return hl ? { value: v, symbol: 'circle', symbolSize: 8, itemStyle: { color: theme.accent, borderColor: theme.cardBg, borderWidth: 2 } } : v;
        });
        const out = {
            type: isBar ? 'bar' : 'line',
            name: s.label || H.label(s.key),
            data, color,
            yAxisIndex: !horizontal && dual && isRight(s) ? 1 : 0,
            emphasis: { focus: 'none', scale: false },
        };
        if (isBar) {
            Object.assign(out, { barMaxWidth: 28, barGap: '20%', itemStyle: { borderRadius: radius, color } });
            if (s.dashed) out.itemStyle = { ...out.itemStyle, borderType: 'dashed', borderColor: color, borderWidth: 1, color: alpha(color, 0.25) };
        } else {
            Object.assign(out, {
                smooth: !!p.smooth, symbol: 'circle', symbolSize: 6, showSymbol: !!p.markers,
                lineStyle: { width: 2, type: s.dashed ? 'dashed' : 'solid', color },
                itemStyle: { color, borderColor: theme.cardBg, borderWidth: 1.5 },
            });
            if (kind === 'area') out.areaStyle = { color: alpha(color, o.stacked ? 0.22 : 0.1) };
        }
        if (o.stacked) { out.stack = 'total'; }
        if (p.show_labels) {
            out.label = {
                show: true, fontSize: 11, color: o.stacked && isBar && !s.dashed ? onFill(color, theme) : theme.text2,
                position: o.stacked && isBar ? 'inside' : (isBar ? (horizontal ? (rtl ? 'left' : 'right') : 'top') : 'top'),
                formatter: (q) => (pct ? ctx.fmt.value(q.value, 'percent', { precision: 0 }) : H.bare(rows[q.dataIndex]?.[s.key], s.key)),
            };
        }
        return out;
    });
    const ref = referenceLines(p, theme, H, leftKey, horizontal);
    if (ref) (series.find((s) => s.yAxisIndex === 0) || series[0]).markLine = ref;

    const leftFmt = pct ? (v) => ctx.fmt.value(v, 'percent', { precision: 0 }) : H.axis(leftKey);
    const vAxis = valAxis(theme, leftFmt, p, { ...(pct ? { max: 100 } : {}), ...axisName(theme, p.y_label, horizontal ? 28 : 52) });
    const cAxis = catAxis(theme, cats, {
        boundaryGap: series.some((s) => s.type === 'bar'),
        ...axisName(theme, p.x_label, horizontal ? 80 : 30),
        ...(horizontal ? { inverse: true, axisLabel: { color: theme.muted, fontSize: 11, width: 120, overflow: 'truncate', margin: 10 } } : { inverse: rtl }),
    });
    const showLegend = S.length > 1 || !!p.show_legend;
    const option = {
        ...baseOption(theme, ctx),
        legend: legend(theme, ctx, showLegend),
        grid: { left: (horizontal ? p.x_label : p.y_label) ? 24 : 8, right: 8, top: showLegend ? 36 : 14, bottom: (p.zoom ? 36 : 4) + ((horizontal ? p.y_label : p.x_label) ? 22 : 0), containLabel: true },
        series,
    };
    if (horizontal) {
        option.xAxis = { ...vAxis, inverse: rtl };
        option.yAxis = { ...cAxis, position: rtl ? 'right' : 'left' };
    } else {
        option.xAxis = cAxis;
        option.yAxis = [{ ...vAxis, position: rtl ? 'right' : 'left' }];
        if (dual) option.yAxis.push(valAxis(theme, H.axis(rightKey), p, { position: rtl ? 'left' : 'right', splitLine: { show: false } }));
    }
    option.tooltip = {
        ...option.tooltip, trigger: 'axis',
        axisPointer: series.some((s) => s.type === 'bar')
            ? { type: 'shadow', shadowStyle: { color: alpha(theme.cardBorder, 0.35) } }
            : { type: 'line', lineStyle: { color: theme.cardBorder } },
        formatter: (ps) => {
            const list = [].concat(ps);
            const i = list[0]?.dataIndex ?? 0;
            const r = rows[i];
            return tipHead(cats[i]) + list.map((q) => {
                const s = S[q.seriesIndex];
                if (!s || !r) return '';
                const raw = H.val(r[s.key], s.key);
                const shown = pct ? `${raw} (${ctx.fmt.value(q.value?.value ?? q.value, 'percent', { precision: 1 })})` : raw;
                return tipRow(q.marker, q.seriesName, shown);
            }).join('');
        },
    };
    if (p.zoom && !horizontal) {
        option.dataZoom = [{ type: 'inside' }, {
            type: 'slider', height: 16, bottom: 4, borderColor: theme.cardBorder, fillerColor: alpha(theme.primary, 0.08),
            backgroundColor: 'transparent', showDataShadow: false, handleStyle: { color: theme.cardBg, borderColor: theme.muted },
            moveHandleSize: 0, textStyle: { color: theme.muted, fontSize: 10 },
        }];
    }
    return {
        option, rows,
        rowAt: (q) => (q.componentType === 'series' ? rows[q.dataIndex] : null),
        valueAt: (q) => rows[q.dataIndex]?.[p.x],
        summary: summarize(type, S.map((s) => s.label || H.label(s.key)), H.label(p.x), rows.length,
            peakOf(rows, S[0].key, H, p.x, S.length > 1 ? (S[0].label || H.label(S[0].key)) : null)),
        table: { head: [H.label(p.x), ...S.map((s) => s.label || H.label(s.key))], rows: rows.map((r) => [H.cat(r[p.x], p.x), ...S.map((s) => H.val(r[s.key], s.key))]) },
    };
}

function pie(type, p, frame, ctx, theme) {
    const H = helpers(ctx, frame, p);
    let rows = prepare(frame.rows, { ...p, limit: null }, p.value, H);
    let other = null;
    if (p.limit && rows.length > p.limit) {
        const rest = rows.slice(p.limit);
        other = { [p.category]: p.other_label || (ctx.locale === 'ar' ? 'أخرى' : 'Other'), [p.value]: rest.reduce((a, r) => a + (H.num(r[p.value]) ?? 0), 0), __other: true };
        rows = rows.slice(0, p.limit);
    }
    const all = other ? [...rows, other] : rows;
    const colors = palette(p.palette, rows.length, theme);
    const total = all.reduce((a, r) => a + Math.max(0, H.num(r[p.value]) ?? 0), 0);
    const data = all.map((r, i) => {
        const c = r.__other ? theme.faint : hasHl(p) ? (isHl(p, r[p.category]) ? theme.accent : theme.primary) : colors[i];
        return { name: r.__other ? r[p.category] : H.cat(r[p.category], p.category), value: Math.max(0, H.num(r[p.value]) ?? 0), itemStyle: { color: c, opacity: hasHl(p) && !r.__other && !isHl(p, r[p.category]) ? 0.4 : 1 } };
    });
    const donut = type === 'donut_chart';
    const option = {
        ...baseOption(theme, ctx),
        legend: { ...legend(theme, ctx, !!p.show_legend), type: 'scroll' },
        series: [{
            type: 'pie', data, radius: donut ? ['56%', '76%'] : [0, '72%'], center: ['50%', p.show_legend ? '55%' : '50%'],
            avoidLabelOverlap: true, startAngle: 90, clockwise: ctx.dir !== 'rtl',
            itemStyle: { borderColor: theme.cardBg, borderWidth: 2 },
            label: {
                show: true, color: theme.text2, fontSize: 11,
                formatter: (q) => (p.show_labels ? `${q.name}\n${H.bare(all[q.dataIndex]?.[p.value], p.value)}` : `${q.name} ${ctx.fmt.value(q.percent, 'percent', { precision: 0 })}`),
            },
            labelLine: { lineStyle: { color: theme.cardBorder }, length: 8, length2: 8 },
            labelLayout: { hideOverlap: true },
            emphasis: { scale: false, focus: 'none' },
        }],
        tooltip: {
            ...baseOption(theme, ctx).tooltip, trigger: 'item',
            formatter: (q) => tipHead(q.name) + tipRow(q.marker, H.label(p.value), H.val(all[q.dataIndex]?.[p.value], p.value))
                + tipRow('', ctx.locale === 'ar' ? 'الحصة' : 'Share', ctx.fmt.value(q.percent, 'percent', { precision: 1 })),
        },
    };
    if (donut) {
        option.title = {
            text: H.bare(total, p.value), subtext: p.center_label || (ctx.locale === 'ar' ? 'الإجمالي' : 'Total'),
            left: 'center', top: 'middle', itemGap: 4,
            textStyle: { color: theme.text, fontSize: 18, fontWeight: 600, fontFamily: theme.font },
            subtextStyle: { color: theme.muted, fontSize: 11, fontFamily: theme.font },
        };
        option.series[0].center = ['50%', '50%'];
        if (p.show_legend) option.series[0].center = ['50%', '55%'];
        option.title.top = p.show_legend ? '47%' : 'middle';
    }
    const top = all.reduce((b, r) => ((H.num(r[p.value]) ?? -Infinity) > (H.num(b?.[p.value]) ?? -Infinity) ? r : b), null);
    return {
        option, rows: all,
        rowAt: (q) => (all[q.dataIndex]?.__other ? null : all[q.dataIndex]),
        valueAt: (q) => all[q.dataIndex]?.[p.category],
        summary: `${TYPE_LABEL[type]} of ${H.label(p.value)} by ${H.label(p.category)}, ${all.length} slices totalling ${H.val(total, p.value)}`
            + (top ? `; largest ${H.cat(top[p.category], p.category)} at ${ctx.fmt.value(total ? (H.num(top[p.value]) / total) * 100 : 0, 'percent', { precision: 0 })}.` : '.'),
        table: { head: [H.label(p.category), H.label(p.value)], rows: all.map((r) => [r.__other ? r[p.category] : H.cat(r[p.category], p.category), H.val(r[p.value], p.value)]) },
    };
}

function scatter(type, p, frame, ctx, theme) {
    const H = helpers(ctx, frame, p);
    const rows = prepare(frame.rows, p, p.y, H).filter((r) => H.num(r[p.x]) !== null && H.num(r[p.y]) !== null);
    const bubble = type === 'bubble_chart';
    const groups = p.category ? uniq(rows.map((r) => r[p.category])) : [null];
    const colors = palette(p.palette, groups.length, theme);
    const sizes = bubble ? rows.map((r) => Math.max(0, H.num(r[p.size]) ?? 0)) : [];
    const sMax = Math.max(...sizes, 0);
    const sizeOf = (r) => (bubble ? 6 + 34 * Math.sqrt((Math.max(0, H.num(r[p.size]) ?? 0)) / (sMax || 1)) : 8);
    const xf = p.x_format || 'auto';
    const series = groups.map((g, gi) => ({
        type: 'scatter', name: g === null ? H.label(p.y) : H.cat(g, p.category), color: colors[gi],
        data: rows.map((r, i) => ({ r, i })).filter(({ r }) => g === null || String(r[p.category]) === String(g)).map(({ r, i }) => {
            const hl = hasHl(p) && (isHl(p, r[p.label]) || isHl(p, r[p.category]));
            return {
                value: [H.num(r[p.x]), H.num(r[p.y])], rowIndex: i, symbolSize: sizeOf(r),
                itemStyle: hasHl(p) ? { color: hl ? theme.accent : theme.primary, opacity: hl ? 0.95 : 0.3 } : undefined,
            };
        }),
        itemStyle: { opacity: bubble ? 0.6 : 0.8, borderColor: theme.cardBg, borderWidth: 1 },
        emphasis: { scale: false },
        label: p.show_labels && p.label ? { show: true, position: 'top', fontSize: 10, color: theme.text2, formatter: (q) => String(rows[q.data.rowIndex]?.[p.label] ?? '') } : undefined,
    }));
    if (p.trend_line && rows.length >= 2) {
        const xs = rows.map((r) => H.num(r[p.x])), ys = rows.map((r) => H.num(r[p.y]));
        const n = xs.length, mx = xs.reduce((a, b) => a + b, 0) / n, my = ys.reduce((a, b) => a + b, 0) / n;
        const sxx = xs.reduce((a, x) => a + (x - mx) ** 2, 0);
        const slope = sxx ? xs.reduce((a, x, i) => a + (x - mx) * (ys[i] - my), 0) / sxx : 0;
        const lo = Math.min(...xs), hi = Math.max(...xs);
        series.push({
            type: 'line', name: ctx.locale === 'ar' ? 'الاتجاه' : 'Trend', silent: true, symbol: 'none', isTrend: true,
            data: [[lo, my + slope * (lo - mx)], [hi, my + slope * (hi - mx)]],
            lineStyle: { color: theme.accent, width: 2, type: 'dashed' }, color: theme.accent, tooltip: { show: false },
        });
    }
    const rtl = ctx.dir === 'rtl';
    const showLegend = groups.length > 1 || !!p.show_legend;
    const option = {
        ...baseOption(theme, ctx),
        legend: legend(theme, ctx, showLegend),
        grid: { left: p.y_label ? 24 : 8, right: 12, top: showLegend ? 36 : 14, bottom: 26, containLabel: true },
        xAxis: valAxis(theme, H.axis(p.x, xf), p, { scale: true, inverse: rtl, axisLine: { show: true, lineStyle: { color: theme.cardBorder } }, splitLine: { show: false }, ...axisName(theme, p.x_label || H.label(p.x), 28) }),
        yAxis: valAxis(theme, H.axis(p.y), p, { scale: true, position: rtl ? 'right' : 'left', ...axisName(theme, p.y_label, 52) }),
        series,
        tooltip: {
            ...baseOption(theme, ctx).tooltip, trigger: 'item',
            formatter: (q) => {
                const r = rows[q.data?.rowIndex];
                if (!r) return '';
                const name = p.label ? String(r[p.label] ?? '') : p.category ? H.cat(r[p.category], p.category) : '';
                return (name ? tipHead(name) : '') + tipRow('', H.label(p.x), H.val(r[p.x], p.x, xf)) + tipRow('', H.label(p.y), H.val(r[p.y], p.y))
                    + (bubble ? tipRow('', H.label(p.size), H.val(r[p.size], p.size, 'auto')) : '');
            },
        },
    };
    return {
        option, rows,
        rowAt: (q) => rows[q.data?.rowIndex] ?? null,
        valueAt: (q) => { const r = rows[q.data?.rowIndex]; return r ? (r[p.label] ?? r[p.category] ?? r[p.x]) : null; },
        summary: `${TYPE_LABEL[type]} of ${H.label(p.y)} against ${H.label(p.x)}${bubble ? `, sized by ${H.label(p.size)}` : ''}, ${rows.length} points.`,
        table: {
            head: [p.label && H.label(p.label), p.category && H.label(p.category), H.label(p.x), H.label(p.y), bubble && H.label(p.size)].filter(Boolean),
            rows: rows.map((r) => [
                ...(p.label ? [String(r[p.label] ?? '')] : []), ...(p.category ? [H.cat(r[p.category], p.category)] : []),
                H.val(r[p.x], p.x, xf), H.val(r[p.y], p.y), ...(bubble ? [H.val(r[p.size], p.size, 'auto')] : [])]),
        },
    };
}

function radar(type, p, frame, ctx, theme) {
    const H = helpers(ctx, frame, p);
    const S = seriesList(p, frame, [p.dimension]);
    const rows = prepare(frame.rows, p, null, H);
    const colors = palette(p.palette, S.length, theme);
    const indicator = rows.map((r) => {
        const m = Math.max(...S.map((s) => H.num(r[s.key]) ?? 0), 0);
        const pctCol = S.every((s) => ctx.fmt.resolveFormat(p.format || 'auto', H.col(s.key)) === 'percent');
        return { name: H.cat(r[p.dimension], p.dimension), max: p.max_value || (pctCol ? 100 : niceCeil(m)) };
    });
    const option = {
        ...baseOption(theme, ctx),
        legend: legend(theme, ctx, S.length > 1 || !!p.show_legend),
        radar: {
            indicator, shape: 'polygon', splitNumber: 4, radius: '68%', center: ['50%', S.length > 1 ? '56%' : '52%'],
            axisName: { color: theme.muted, fontSize: 11 },
            splitLine: { lineStyle: { color: theme.rowBorder } }, splitArea: { show: false },
            axisLine: { lineStyle: { color: theme.rowBorder } },
        },
        series: [{
            type: 'radar', symbol: 'circle', symbolSize: 4,
            data: S.map((s, i) => {
                const c = s.tone ? toneColor(s.tone, theme) : colors[i];
                return {
                    name: s.label || H.label(s.key), value: rows.map((r) => H.num(r[s.key]) ?? 0),
                    lineStyle: { color: c, width: 2, type: s.dashed ? 'dashed' : 'solid' }, itemStyle: { color: c }, areaStyle: { color: alpha(c, 0.1) },
                    label: p.show_labels ? { show: true, fontSize: 10, color: theme.text2, formatter: (q) => H.bare(q.value, s.key) } : undefined,
                };
            }),
            emphasis: { focus: 'none' },
        }],
        tooltip: {
            ...baseOption(theme, ctx).tooltip, trigger: 'item',
            formatter: (q) => { const s = S[q.dataIndex]; return tipHead(q.name) + rows.map((r) => tipRow('', H.cat(r[p.dimension], p.dimension), H.val(r[s.key], s.key))).join(''); },
        },
    };
    return {
        option, rows,
        rowAt: () => null,
        valueAt: (q) => S[q.dataIndex]?.key,
        summary: `${TYPE_LABEL[type]} comparing ${S.map((s) => s.label || H.label(s.key)).join(' and ')} across ${rows.length} dimensions of ${H.label(p.dimension)}.`,
        table: { head: [H.label(p.dimension), ...S.map((s) => s.label || H.label(s.key))], rows: rows.map((r) => [H.cat(r[p.dimension], p.dimension), ...S.map((s) => H.val(r[s.key], s.key))]) },
    };
}

function visualMap(p, theme, ctx, H, values, key, extra = {}) {
    const nums = values.filter((v) => v !== null);
    let min = Math.min(...nums, 0), max = Math.max(...nums, 0);
    const diverging = p.palette === 'diverging';
    if (diverging) { const m = Math.max(Math.abs(min), Math.abs(max)) || 1; min = -m; max = m; }
    if (max === min) max = min + 1;
    return {
        show: p.show_legend !== false, type: 'continuous', min, max, calculable: false, orient: 'horizontal',
        [ctx.dir === 'rtl' ? 'right' : 'left']: 0, bottom: 0, itemWidth: 10, itemHeight: 140,
        textStyle: { color: theme.muted, fontSize: 10 }, formatter: (v) => H.axis(key)(v),
        inRange: { color: diverging ? [theme.expenses, theme.canvas, theme.income] : [mix(theme.canvas, theme.primary, 0.06), theme.primary] },
        ...extra,
    };
}

function heatmap(type, p, frame, ctx, theme) {
    const H = helpers(ctx, frame, p);
    const rows = prepare(frame.rows, p, p.value, H);
    const xs = uniq(rows.map((r) => r[p.x])), ys = uniq(rows.map((r) => r[p.y]));
    const xi = new Map(xs.map((v, i) => [String(v), i])), yi = new Map(ys.map((v, i) => [String(v), i]));
    const data = rows.map((r, i) => ({ value: [xi.get(String(r[p.x])), yi.get(String(r[p.y])), H.num(r[p.value])], rowIndex: i }));
    const rtl = ctx.dir === 'rtl';
    const vm = visualMap(p, theme, ctx, H, data.map((d) => d.value[2]), p.value);
    if (p.show_labels) {
        // Labels pick whichever text colour reads on the cell's own fill.
        const stops = vm.inRange.color;
        data.forEach((d) => {
            const t = d.value[2] === null ? 0 : (d.value[2] - vm.min) / (vm.max - vm.min);
            const fill = stops.length === 3 ? (t < 0.5 ? mix(stops[0], stops[1], t * 2) : mix(stops[1], stops[2], (t - 0.5) * 2)) : mix(stops[0], stops[1], t);
            d.label = { color: onFill(fill, theme) };
        });
    }
    const option = {
        ...baseOption(theme, ctx),
        grid: { left: 8, right: 8, top: 8, bottom: vm.show ? 40 : 4, containLabel: true },
        xAxis: catAxis(theme, xs.map((v) => H.cat(v, p.x)), { inverse: rtl, axisLine: { show: false }, ...axisName(theme, p.x_label, 30) }),
        yAxis: catAxis(theme, ys.map((v) => H.cat(v, p.y)), { inverse: true, position: rtl ? 'right' : 'left', axisLine: { show: false }, axisLabel: { color: theme.muted, fontSize: 11, width: 110, overflow: 'truncate' }, ...axisName(theme, p.y_label, 80) }),
        visualMap: vm,
        series: [{
            type: 'heatmap', data,
            itemStyle: { borderColor: theme.cardBg, borderWidth: 2, borderRadius: 2 },
            label: p.show_labels ? { show: true, fontSize: 10, color: theme.text, formatter: (q) => H.bare(rows[q.data.rowIndex]?.[p.value], p.value, p.format === 'money' ? 'money_compact' : p.format || 'auto') } : { show: false },
            emphasis: { itemStyle: { borderColor: theme.accent, borderWidth: 2 } },
        }],
        tooltip: {
            ...baseOption(theme, ctx).tooltip, trigger: 'item',
            formatter: (q) => { const r = rows[q.data?.rowIndex]; return r ? tipHead(`${H.cat(r[p.y], p.y)}, ${H.cat(r[p.x], p.x)}`) + tipRow(q.marker, H.label(p.value), H.val(r[p.value], p.value)) : ''; },
        },
    };
    const pk = peakOf(rows, p.value, H, null);
    const top = rows.reduce((b, r) => ((H.num(r[p.value]) ?? -Infinity) > (H.num(b?.[p.value]) ?? -Infinity) ? r : b), null);
    return {
        option, rows,
        rowAt: (q) => rows[q.data?.rowIndex] ?? null,
        valueAt: (q) => { const r = rows[q.data?.rowIndex]; return r ? [r[p.x], r[p.y]] : null; },
        summary: `${TYPE_LABEL[type]} of ${H.label(p.value)} by ${H.label(p.x)} and ${H.label(p.y)}, ${xs.length} by ${ys.length} cells`
            + (top && pk ? `; highest ${pk.value} at ${H.cat(top[p.y], p.y)}, ${H.cat(top[p.x], p.x)}.` : '.'),
        table: { head: [H.label(p.y), H.label(p.x), H.label(p.value)], rows: rows.map((r) => [H.cat(r[p.y], p.y), H.cat(r[p.x], p.x), H.val(r[p.value], p.value)]) },
    };
}

function calendar(type, p, frame, ctx, theme) {
    const H = helpers(ctx, frame, p);
    const all = (frame.rows || []).map((r) => ({ r, d: String(r[p.date] ?? '').slice(0, 10) })).filter((x) => /^\d{4}-\d{2}-\d{2}$/.test(x.d));
    const years = all.map((x) => +x.d.slice(0, 4));
    const year = p.year || (years.length ? Math.max(...years) : new Date().getFullYear());
    const inYear = all.filter((x) => +x.d.slice(0, 4) === year);
    const dropped = (frame.rows || []).length - inYear.length;
    const rows = inYear.map((x) => x.r);
    const data = inYear.map((x, i) => ({ value: [x.d, H.num(x.r[p.value])], rowIndex: i }));
    const loc = ctx.locale === 'ar' ? 'ar' : 'en';
    const months = Array.from({ length: 12 }, (_, m) => new Intl.DateTimeFormat(loc, { month: 'short' }).format(new Date(Date.UTC(2026, m, 15))));
    const days = Array.from({ length: 7 }, (_, d) => new Intl.DateTimeFormat(loc, { weekday: 'narrow' }).format(new Date(Date.UTC(2026, 0, 4 + d))));
    const vm = visualMap(p, theme, ctx, H, data.map((d) => d.value[1]), p.value);
    const option = {
        ...baseOption(theme, ctx),
        calendar: {
            range: String(year), top: 24, bottom: vm.show ? 40 : 8, left: 28, right: 8, cellSize: ['auto', 'auto'],
            orient: 'horizontal', firstDay: 6, // the working week here starts on Saturday… shown Sat→Fri
            splitLine: { show: true, lineStyle: { color: theme.cardBorder, width: 1 } },
            itemStyle: { color: theme.canvas, borderColor: theme.cardBg, borderWidth: 2 },
            yearLabel: { show: false },
            dayLabel: { color: theme.muted, fontSize: 10, nameMap: days, firstDay: 6 },
            monthLabel: { color: theme.muted, fontSize: 11, nameMap: months },
        },
        visualMap: vm,
        series: [{ type: 'heatmap', coordinateSystem: 'calendar', data }],
        tooltip: {
            ...baseOption(theme, ctx).tooltip, trigger: 'item',
            formatter: (q) => { const r = rows[q.data?.rowIndex]; return r ? tipHead(ctx.fmt.date(String(r[p.date]).slice(0, 10))) + tipRow(q.marker, H.label(p.value), H.val(r[p.value], p.value)) : ''; },
        },
    };
    const pk = peakOf(rows, p.value, H, p.date);
    return {
        option, rows, dropped, year,
        rowAt: (q) => rows[q.data?.rowIndex] ?? null,
        valueAt: (q) => rows[q.data?.rowIndex]?.[p.date],
        summary: `${TYPE_LABEL[type]} of ${H.label(p.value)} for ${year}, ${rows.length} days with data${pk ? `; highest ${pk.value} on ${pk.at}` : ''}.`,
        table: { head: [H.label(p.date), H.label(p.value)], rows: rows.map((r) => [ctx.fmt.date(String(r[p.date]).slice(0, 10)), H.val(r[p.value], p.value)]) },
    };
}

function waterfall(type, p, frame, ctx, theme) {
    const H = helpers(ctx, frame, p);
    const rows = prepare(frame.rows, p, p.value, H);
    let cum = 0;
    const steps = rows.map((r) => {
        const v = H.num(r[p.value]) ?? 0;
        const start = cum; cum += v;
        return { r, v, start, end: cum, label: H.cat(r[p.category], p.category) };
    });
    const withTotal = p.show_total !== false;
    if (withTotal) steps.push({ r: null, v: cum, start: 0, end: cum, label: p.total_label || (ctx.locale === 'ar' ? 'الإجمالي' : 'Total'), total: true });
    const fill = (s) => (s.total ? theme.primary : s.v >= 0 ? toneColor('positive', theme) : toneColor('negative', theme));
    const rtl = ctx.dir === 'rtl';
    const option = {
        ...baseOption(theme, ctx),
        legend: { show: false },
        grid: { left: 8, right: 8, top: 18, bottom: 4, containLabel: true },
        xAxis: catAxis(theme, steps.map((s) => s.label), { inverse: rtl, ...axisName(theme, p.x_label, 30) }),
        yAxis: valAxis(theme, H.axis(p.value), p, { position: rtl ? 'right' : 'left', ...axisName(theme, p.y_label, 52) }),
        series: [
            {
                type: 'bar', name: 'base', stack: 'wf', stackStrategy: 'all', silent: true, isBase: true,
                itemStyle: { color: 'transparent', borderColor: 'transparent' }, emphasis: { disabled: true },
                data: steps.map((s) => Math.min(s.start, s.end)), tooltip: { show: false },
            },
            {
                type: 'bar', name: H.label(p.value), stack: 'wf', stackStrategy: 'all', barMaxWidth: 36,
                data: steps.map((s) => ({
                    value: Math.abs(s.end - s.start),
                    itemStyle: { color: fill(s), borderRadius: 2, opacity: hasHl(p) && s.r && !isHl(p, s.r[p.category]) ? 0.4 : 1 },
                })),
                label: p.show_labels ? {
                    show: true, position: 'top', fontSize: 11, color: theme.text2,
                    formatter: (q) => { const s = steps[q.dataIndex]; return (s.total ? '' : s.v > 0 ? '+' : '') + H.bare(s.v, p.value); },
                } : undefined,
                emphasis: { focus: 'none' },
            },
        ],
        tooltip: {
            ...baseOption(theme, ctx).tooltip, trigger: 'item',
            formatter: (q) => {
                const s = steps[q.dataIndex];
                if (!s) return '';
                return tipHead(s.label) + (s.total
                    ? tipRow('', ctx.locale === 'ar' ? 'الإجمالي' : 'Total', H.val(s.v, p.value))
                    : tipRow('', ctx.locale === 'ar' ? 'التغيّر' : 'Change', (s.v > 0 ? '+' : '') + H.val(s.v, p.value))
                      + tipRow('', ctx.locale === 'ar' ? 'المجموع التراكمي' : 'Running total', H.val(s.end, p.value)));
            },
        },
    };
    const ref = referenceLines(p, theme, H, p.value, false);
    if (ref) option.series[1].markLine = ref;
    return {
        option, rows: steps.filter((s) => s.r).map((s) => s.r),
        rowAt: (q) => steps[q.dataIndex]?.r ?? null,
        valueAt: (q) => steps[q.dataIndex]?.r?.[p.category] ?? steps[q.dataIndex]?.label,
        summary: `${TYPE_LABEL[type]} of ${H.label(p.value)} across ${rows.length} steps of ${H.label(p.category)}, ending at ${H.val(cum, p.value)}.`,
        table: { head: [H.label(p.category), H.label(p.value), ctx.locale === 'ar' ? 'المجموع التراكمي' : 'Running total'], rows: steps.map((s) => [s.label, H.val(s.v, p.value), H.val(s.end, p.value)]) },
    };
}

function funnel(type, p, frame, ctx, theme) {
    const H = helpers(ctx, frame, p);
    const rows = prepare(frame.rows, p, p.value, H);
    const first = H.num(rows[0]?.[p.value]) || 0;
    const rtl = ctx.dir === 'rtl';
    const shades = p.palette && p.palette !== 'tonal' ? palette(p.palette, rows.length, theme) : palette('tonal', rows.length, theme);
    const option = {
        ...baseOption(theme, ctx),
        legend: legend(theme, ctx, !!p.show_legend),
        series: [{
            type: 'funnel', sort: 'none', gap: 2, minSize: '8%', maxSize: '100%',
            left: rtl ? '34%' : '4%', width: '62%', top: p.show_legend ? 32 : 8, bottom: 8,
            itemStyle: { borderColor: theme.cardBg, borderWidth: 1 },
            label: {
                show: true, position: rtl ? 'left' : 'right', color: theme.text2, fontSize: 11,
                formatter: (q) => `${q.name}  ${H.bare(rows[q.dataIndex]?.[p.value], p.value)}`,
            },
            labelLine: { lineStyle: { color: theme.cardBorder } },
            emphasis: { focus: 'none', label: { fontSize: 11 } },
            data: rows.map((r, i) => ({
                name: H.cat(r[p.stage], p.stage), value: Math.max(0, H.num(r[p.value]) ?? 0),
                itemStyle: { color: hasHl(p) ? (isHl(p, r[p.stage]) ? theme.accent : theme.primary) : shades[i], opacity: hasHl(p) && !isHl(p, r[p.stage]) ? 0.4 : 1 },
            })),
        }],
        tooltip: {
            ...baseOption(theme, ctx).tooltip, trigger: 'item',
            formatter: (q) => { const r = rows[q.dataIndex]; return tipHead(q.name) + tipRow(q.marker, H.label(p.value), H.val(r?.[p.value], p.value))
                + (first ? tipRow('', ctx.locale === 'ar' ? 'من المرحلة الأولى' : 'Of first stage', ctx.fmt.value(((H.num(r?.[p.value]) ?? 0) / first) * 100, 'percent', { precision: 1 })) : ''); },
        },
    };
    const last = H.num(rows.at(-1)?.[p.value]) ?? 0;
    return {
        option, rows,
        rowAt: (q) => rows[q.dataIndex] ?? null,
        valueAt: (q) => rows[q.dataIndex]?.[p.stage],
        summary: `${TYPE_LABEL[type]} of ${H.label(p.value)} over ${rows.length} stages, from ${H.val(rows[0]?.[p.value], p.value)} to ${H.val(rows.at(-1)?.[p.value], p.value)}`
            + (first ? ` (${ctx.fmt.value((last / first) * 100, 'percent', { precision: 1 })} of the first stage).` : '.'),
        table: { head: [H.label(p.stage), H.label(p.value)], rows: rows.map((r) => [H.cat(r[p.stage], p.stage), H.val(r[p.value], p.value)]) },
    };
}

/** Nested {name, value, children} from path columns; leaves keep their row index. */
function hierarchy(rows, path, valueKey, H) {
    const root = { children: [], idx: new Map() };
    rows.forEach((r, i) => {
        const v = Math.max(0, H.num(r[valueKey]) ?? 0);
        let node = root;
        path.forEach((k, d) => {
            const raw = r[k] ?? '—';
            const key = String(raw);
            let child = node.idx.get(key);
            if (!child) { child = { name: H.cat(raw, k), raw, depth: d, value: 0, children: [], idx: new Map() }; node.idx.set(key, child); node.children.push(child); }
            child.value += v;
            if (d === path.length - 1) child.rowIndex = i;
            node = child;
        });
    });
    const clean = (n) => ({ name: n.name, raw: n.raw, value: n.value, rowIndex: n.rowIndex, ...(n.children.length ? { children: n.children.map(clean) } : {}) });
    return root.children.map(clean);
}

function treeColors(nodes, p, theme, kind) {
    const seq = (kind === 'treemap' && (!p.palette || p.palette === 'sequential'));
    const cat = palette(p.palette === 'sequential' || !p.palette ? 'categorical' : p.palette, nodes.length, theme);
    const maxAt = [];
    const scan = (list, d) => list.forEach((n) => { maxAt[d] = Math.max(maxAt[d] || 1, n.value); if (n.children) scan(n.children, d + 1); });
    scan(nodes, 0);
    const walk = (list, depth, parentColor) => {
        const max = maxAt[depth] || 1;
        list.forEach((n, i) => {
            let c;
            if (hasHl(p) && isHl(p, n.raw)) c = theme.accent;
            else if (seq) c = mix(theme.canvas, theme.primary, 0.3 + 0.7 * (n.value / max));
            else c = depth === 0 ? cat[i] : mix(parentColor, theme.canvas, Math.min(0.6, 0.22 * depth + 0.08 * (i % 3)));
            n.itemStyle = { color: c };
            n.label = { color: onFill(c, theme) };
            if (n.children) { /* header band sits on the card-coloured border */ n.upperLabel = { show: true, color: theme.text2 }; walk(n.children, depth + 1, c); }
        });
    };
    walk(nodes, 0, theme.primary);
    return nodes;
}

function tree(type, p, frame, ctx, theme) {
    const H = helpers(ctx, frame, p);
    const path = (p.path || []).filter(Boolean);
    if (!path.length) throw new Error('A path of at least one column is required.');
    const rows = prepare(frame.rows, p, p.value, H);
    const data = treeColors(hierarchy(rows, path, p.value, H), p, theme, type);
    const total = data.reduce((a, n) => a + n.value, 0);
    const tip = (q) => {
        const trail = (q.treePathInfo || []).slice(1).map((x) => x.name).join(' / ') || q.name;
        return tipHead(trail) + tipRow('', H.label(p.value), H.val(q.value, p.value))
            + (total ? tipRow('', ctx.locale === 'ar' ? 'الحصة' : 'Share', ctx.fmt.value((q.value / total) * 100, 'percent', { precision: 1 })) : '');
    };
    const series = type === 'treemap' ? {
        type: 'treemap', data, roam: false, nodeClick: false, breadcrumb: { show: false },
        left: 0, right: 0, top: 0, bottom: 0, squareRatio: 0.5 * (1 + Math.sqrt(5)),
        label: { show: true, fontSize: 11, overflow: 'truncate', formatter: (q) => (p.show_labels ? `${q.name}\n${H.bare(q.value, p.value, p.format === 'money' ? 'money_compact' : p.format || 'auto')}` : q.name) },
        upperLabel: { show: path.length > 1, height: 20, fontSize: 11 },
        itemStyle: { borderColor: theme.cardBg, borderWidth: 1, gapWidth: 1 },
        levels: [{ itemStyle: { borderColor: theme.cardBg, borderWidth: 2, gapWidth: 2 }, upperLabel: { show: path.length > 1 } }, { itemStyle: { borderWidth: 1, gapWidth: 1, borderColor: theme.cardBg } }],
        emphasis: { disabled: true },
    } : {
        type: 'sunburst', data, radius: ['14%', '92%'], center: ['50%', '50%'], nodeClick: false, sort: null,
        startAngle: 90, clockwise: ctx.dir !== 'rtl',
        itemStyle: { borderColor: theme.cardBg, borderWidth: 2 },
        label: { show: true, rotate: 'radial', fontSize: 10, minAngle: 10, overflow: 'truncate', width: 70 },
        emphasis: { focus: 'ancestor' },
    };
    const option = { ...baseOption(theme, ctx), series: [series], tooltip: { ...baseOption(theme, ctx).tooltip, trigger: 'item', formatter: tip } };
    const top = data.reduce((b, n) => (n.value > (b?.value ?? -Infinity) ? n : b), null);
    return {
        option, rows,
        rowAt: (q) => (q.data?.rowIndex !== undefined ? rows[q.data.rowIndex] : null),
        valueAt: (q) => q.data?.raw ?? q.name,
        summary: `${TYPE_LABEL[type]} of ${H.label(p.value)} by ${path.map((k) => H.label(k)).join(' then ')}, ${data.length} top-level groups totalling ${H.val(total, p.value)}`
            + (top ? `; largest ${top.name} at ${H.val(top.value, p.value)}.` : '.'),
        table: { head: [...path.map((k) => H.label(k)), H.label(p.value)], rows: rows.map((r) => [...path.map((k) => H.cat(r[k], k)), H.val(r[p.value], p.value)]) },
    };
}

function histogram(type, p, frame, ctx, theme) {
    const H = helpers(ctx, frame, p);
    const vals = (frame.rows || []).map((r) => H.num(r[p.value])).filter((v) => v !== null);
    if (!vals.length) throw new Error('No numeric values to bin.');
    const n = vals.length;
    const bins = Math.max(3, Math.min(40, p.bins || Math.ceil(Math.log2(n) + 1)));
    const lo = Math.min(...vals), hi = Math.max(...vals);
    const width = (hi - lo) / bins || 1;
    const counts = new Array(bins).fill(0);
    for (const v of vals) counts[Math.min(bins - 1, Math.floor((v - lo) / width))]++;
    const ax = H.axis(p.value);
    const ranges = counts.map((_, i) => [lo + i * width, lo + (i + 1) * width]);
    const labels = ranges.map(([a, b]) => `${ax(a)}–${ax(b)}`);
    const rtl = ctx.dir === 'rtl';
    const option = {
        ...baseOption(theme, ctx),
        legend: { show: false },
        grid: { left: 8, right: 8, top: 14, bottom: 4, containLabel: true },
        xAxis: catAxis(theme, labels, { inverse: rtl, ...axisName(theme, p.x_label || H.label(p.value), 30) }),
        yAxis: valAxis(theme, (v) => ctx.fmt.value(v, 'integer'), p, { minInterval: 1, position: rtl ? 'right' : 'left', ...axisName(theme, p.y_label, 40) }),
        series: [{
            type: 'bar', name: ctx.locale === 'ar' ? 'العدد' : 'Count', barCategoryGap: '6%', color: theme.primary,
            data: counts.map((c, i) => ({ value: c, itemStyle: { color: theme.primary, borderRadius: [2, 2, 0, 0], opacity: hasHl(p) && !p.highlight.some((x) => +x >= ranges[i][0] && +x <= ranges[i][1]) ? 0.4 : 1 } })),
            label: p.show_labels ? { show: true, position: 'top', fontSize: 11, color: theme.text2 } : undefined,
        }],
        tooltip: {
            ...baseOption(theme, ctx).tooltip, trigger: 'item',
            formatter: (q) => { const [a, b] = ranges[q.dataIndex]; return tipHead(`${H.val(a, p.value)} – ${H.val(b, p.value)}`) + tipRow(q.marker, ctx.locale === 'ar' ? 'السجلات' : 'Records', ctx.fmt.value(q.value, 'integer')); },
        },
    };
    const peak = counts.indexOf(Math.max(...counts));
    return {
        option, rows: frame.rows,
        rowAt: () => null,
        valueAt: (q) => ranges[q.dataIndex],
        summary: `${TYPE_LABEL[type]} of ${H.label(p.value)}, ${n} values in ${bins} bins; most common range ${labels[peak]} with ${counts[peak]} values.`,
        table: { head: [H.label(p.value), ctx.locale === 'ar' ? 'العدد' : 'Count'], rows: ranges.map(([a, b], i) => [`${H.val(a, p.value)} – ${H.val(b, p.value)}`, String(counts[i])]) },
    };
}

function boxplot(type, p, frame, ctx, theme) {
    const H = helpers(ctx, frame, p);
    const groups = new Map();
    for (const r of frame.rows || []) {
        const v = H.num(r[p.value]);
        if (v === null) continue;
        const g = p.group ? r[p.group] : (ctx.locale === 'ar' ? 'الكل' : 'All');
        if (!groups.has(String(g))) groups.set(String(g), { g, vals: [] });
        groups.get(String(g)).vals.push(v);
    }
    let list = [...groups.values()].map(({ g, vals }) => {
        const s = vals.sort((a, b) => a - b);
        return { g, n: s.length, five: [s[0], quantile(s, 0.25), quantile(s, 0.5), quantile(s, 0.75), s.at(-1)] };
    });
    if (p.sort === 'asc' || p.sort === 'desc') list.sort((a, b) => (a.five[2] - b.five[2]) * (p.sort === 'asc' ? 1 : -1));
    if (p.limit) list = list.slice(0, p.limit);
    const rtl = ctx.dir === 'rtl';
    const names = ['Minimum', 'Lower quartile', 'Median', 'Upper quartile', 'Maximum'];
    const option = {
        ...baseOption(theme, ctx),
        legend: { show: false },
        grid: { left: 8, right: 8, top: 14, bottom: 4, containLabel: true },
        xAxis: catAxis(theme, list.map((x) => (p.group ? H.cat(x.g, p.group) : x.g)), { inverse: rtl, boundaryGap: true, ...axisName(theme, p.x_label, 30) }),
        yAxis: valAxis(theme, H.axis(p.value), p, { scale: true, position: rtl ? 'right' : 'left', ...axisName(theme, p.y_label, 52) }),
        series: [{
            type: 'boxplot', name: H.label(p.value), boxWidth: [8, 36],
            data: list.map((x) => {
                const c = hasHl(p) && isHl(p, x.g) ? theme.accent : theme.primary;
                return { value: x.five, itemStyle: { color: alpha(c, 0.12), borderColor: c, borderWidth: 1.5, opacity: hasHl(p) && !isHl(p, x.g) ? 0.5 : 1 } };
            }),
        }],
        tooltip: {
            ...baseOption(theme, ctx).tooltip, trigger: 'item',
            formatter: (q) => { const x = list[q.dataIndex]; return x ? tipHead(`${p.group ? H.cat(x.g, p.group) : x.g} (${x.n})`) + x.five.map((v, i) => tipRow('', names[i], H.val(v, p.value))).join('') : ''; },
        },
    };
    const ref = referenceLines(p, theme, H, p.value, false);
    if (ref) option.series[0].markLine = ref;
    return {
        option, rows: frame.rows,
        rowAt: () => null,
        valueAt: (q) => list[q.dataIndex]?.g,
        summary: `${TYPE_LABEL[type]} of ${H.label(p.value)}${p.group ? ` across ${list.length} groups of ${H.label(p.group)}` : ''}; medians range from ${H.val(Math.min(...list.map((x) => x.five[2])), p.value)} to ${H.val(Math.max(...list.map((x) => x.five[2])), p.value)}.`,
        table: { head: [p.group ? H.label(p.group) : '', ...names], rows: list.map((x) => [p.group ? H.cat(x.g, p.group) : x.g, ...x.five.map((v) => H.val(v, p.value))]) },
    };
}

function pareto(type, p, frame, ctx, theme) {
    const H = helpers(ctx, frame, p);
    const sorted = prepare(frame.rows, { ...p, limit: null }, p.value, H, 'desc');
    if (p.sort !== 'asc') sorted.sort((a, b) => (H.num(b[p.value]) ?? 0) - (H.num(a[p.value]) ?? 0));
    const total = sorted.reduce((a, r) => a + Math.max(0, H.num(r[p.value]) ?? 0), 0);
    const rows = p.limit ? sorted.slice(0, p.limit) : sorted;
    let run = 0;
    const cum = rows.map((r) => { run += Math.max(0, H.num(r[p.value]) ?? 0); return total ? (run / total) * 100 : 0; });
    const rtl = ctx.dir === 'rtl';
    const cumName = ctx.locale === 'ar' ? 'النسبة التراكمية' : 'Cumulative share';
    const option = {
        ...baseOption(theme, ctx),
        legend: legend(theme, ctx, true),
        grid: { left: 8, right: 8, top: 36, bottom: 4, containLabel: true },
        xAxis: catAxis(theme, rows.map((r) => H.cat(r[p.category], p.category)), { inverse: rtl, ...axisName(theme, p.x_label, 30) }),
        yAxis: [
            valAxis(theme, H.axis(p.value), p, { position: rtl ? 'right' : 'left', ...axisName(theme, p.y_label, 52) }),
            valAxis(theme, (v) => ctx.fmt.value(v, 'percent', { precision: 0 }), p, { min: 0, max: 100, interval: 25, position: rtl ? 'left' : 'right', splitLine: { show: false } }),
        ],
        series: [
            {
                type: 'bar', name: H.label(p.value), barMaxWidth: 28, color: theme.primary,
                data: rows.map((r) => ({ value: H.num(r[p.value]), itemStyle: { borderRadius: [2, 2, 0, 0], color: hasHl(p) && isHl(p, r[p.category]) ? theme.accent : theme.primary, opacity: hasHl(p) && !isHl(p, r[p.category]) ? 0.4 : 1 } })),
                label: p.show_labels ? { show: true, position: 'top', fontSize: 11, color: theme.text2, formatter: (q) => H.bare(rows[q.dataIndex]?.[p.value], p.value) } : undefined,
            },
            {
                type: 'line', name: cumName, yAxisIndex: 1, data: cum, color: theme.accent, symbol: 'circle', symbolSize: 5, showSymbol: rows.length <= 20,
                lineStyle: { width: 2, color: theme.accent }, itemStyle: { color: theme.accent, borderColor: theme.cardBg, borderWidth: 1.5 },
                markLine: { silent: true, symbol: 'none', animation: false, data: [{ yAxis: 80, lineStyle: { color: theme.faint, type: 'dashed', width: 1 }, label: { formatter: '80%', color: theme.muted, fontSize: 10, position: 'insideEndTop' } }] },
            },
        ],
        tooltip: {
            ...baseOption(theme, ctx).tooltip, trigger: 'axis', axisPointer: { type: 'shadow', shadowStyle: { color: alpha(theme.cardBorder, 0.35) } },
            formatter: (ps) => { const i = [].concat(ps)[0]?.dataIndex ?? 0; const r = rows[i]; return r ? tipHead(H.cat(r[p.category], p.category)) + tipRow([].concat(ps)[0]?.marker, H.label(p.value), H.val(r[p.value], p.value)) + tipRow([].concat(ps)[1]?.marker, cumName, ctx.fmt.value(cum[i], 'percent', { precision: 1 })) : ''; },
        },
    };
    const vital = cum.findIndex((c) => c >= 80) + 1;
    return {
        option, rows,
        rowAt: (q) => (q.seriesIndex === 0 ? rows[q.dataIndex] : null),
        valueAt: (q) => rows[q.dataIndex]?.[p.category],
        summary: `${TYPE_LABEL[type]} of ${H.label(p.value)} by ${H.label(p.category)}, ${rows.length} categories totalling ${H.val(total, p.value)}`
            + (vital > 0 ? `; the top ${vital} make up 80% of the total.` : '.'),
        table: { head: [H.label(p.category), H.label(p.value), cumName], rows: rows.map((r, i) => [H.cat(r[p.category], p.category), H.val(r[p.value], p.value), ctx.fmt.value(cum[i], 'percent', { precision: 1 })]) },
    };
}

function candlestick(type, p, frame, ctx, theme) {
    const H = helpers(ctx, frame, p);
    const rows = prepare(frame.rows, p, null, H);
    const keys = [p.open, p.close, p.low, p.high];
    const up = toneColor('positive', theme), down = toneColor('negative', theme);
    const rtl = ctx.dir === 'rtl';
    const option = {
        ...baseOption(theme, ctx),
        legend: { show: false },
        grid: { left: 8, right: 8, top: 14, bottom: p.zoom ? 36 : 4, containLabel: true },
        xAxis: catAxis(theme, rows.map((r) => H.cat(r[p.x], p.x)), { inverse: rtl, boundaryGap: true, ...axisName(theme, p.x_label, 30) }),
        yAxis: valAxis(theme, H.axis(p.close), p, { scale: true, position: rtl ? 'right' : 'left', ...axisName(theme, p.y_label, 52) }),
        series: [{
            type: 'candlestick', name: H.label(p.close), barMaxWidth: 16,
            data: rows.map((r) => keys.map((k) => H.num(r[k]))),
            itemStyle: { color: up, color0: down, borderColor: up, borderColor0: down, borderWidth: 1 },
        }],
        tooltip: {
            ...baseOption(theme, ctx).tooltip, trigger: 'axis', axisPointer: { type: 'line', lineStyle: { color: theme.cardBorder } },
            formatter: (ps) => { const i = [].concat(ps)[0]?.dataIndex ?? 0; const r = rows[i]; return r ? tipHead(H.cat(r[p.x], p.x)) + [p.open, p.high, p.low, p.close].map((k) => tipRow('', H.label(k), H.val(r[k], k))).join('') : ''; },
        },
    };
    const ref = referenceLines(p, theme, H, p.close, false);
    if (ref) option.series[0].markLine = ref;
    return {
        option, rows,
        rowAt: (q) => rows[q.dataIndex] ?? null,
        valueAt: (q) => rows[q.dataIndex]?.[p.x],
        summary: `${TYPE_LABEL[type]} of ${H.label(p.close)} by ${H.label(p.x)}, ${rows.length} periods${rows.length ? `; last close ${H.val(rows.at(-1)[p.close], p.close)}` : ''}.`,
        table: { head: [H.label(p.x), ...[p.open, p.high, p.low, p.close].map((k) => H.label(k))], rows: rows.map((r) => [H.cat(r[p.x], p.x), ...[p.open, p.high, p.low, p.close].map((k) => H.val(r[k], k))]) },
    };
}

function sankey(type, p, frame, ctx, theme) {
    const H = helpers(ctx, frame, p);
    const rows = prepare(frame.rows, p, p.value, H).filter((r) => String(r[p.source]) !== String(r[p.target]) && (H.num(r[p.value]) ?? 0) > 0);
    // Merge duplicate edges; ECharts requires a DAG, so reject cycles with a clear message.
    const edges = new Map();
    rows.forEach((r, i) => {
        const k = `${r[p.source]}\u0000${r[p.target]}`;
        const e = edges.get(k) || { source: String(r[p.source]), target: String(r[p.target]), value: 0, rowIndex: i };
        e.value += H.num(r[p.value]); edges.set(k, e);
    });
    const links = [...edges.values()];
    const names = uniq(links.flatMap((l) => [l.source, l.target]));
    const out = new Map(names.map((n) => [n, []]));
    links.forEach((l) => out.get(l.source).push(l.target));
    const state = new Map();
    const cyclic = (n) => { state.set(n, 1); for (const m of out.get(n)) { if (state.get(m) === 1 || (!state.has(m) && cyclic(m))) return true; } state.set(n, 2); return false; };
    if (names.some((n) => !state.has(n) && cyclic(n))) throw new Error('These flows loop back on themselves, so they cannot be drawn as a Sankey diagram.');
    const colors = palette(p.palette, names.length, theme);
    const rtl = ctx.dir === 'rtl';
    const option = {
        ...baseOption(theme, ctx),
        series: [{
            type: 'sankey', left: rtl ? '18%' : 4, right: rtl ? 4 : '18%', top: 8, bottom: 8, nodeWidth: 10, nodeGap: 10, layoutIterations: 32,
            orient: 'horizontal', nodeAlign: 'justify', draggable: false,
            data: names.map((n, i) => ({ name: n, itemStyle: { color: hasHl(p) && isHl(p, n) ? theme.accent : colors[i], borderWidth: 0 } })),
            links: links.map((l) => ({ source: l.source, target: l.target, value: l.value, rowIndex: l.rowIndex })),
            lineStyle: { color: 'source', opacity: 0.22, curveness: 0.5 },
            label: { color: theme.text2, fontSize: 11, position: rtl ? 'left' : 'right', formatter: (q) => (p.show_labels ? `${q.name}  ${H.bare(q.value, p.value, p.format === 'money' ? 'money_compact' : p.format || 'auto')}` : q.name) },
            emphasis: { focus: 'adjacency', lineStyle: { opacity: 0.45 } },
        }],
        tooltip: {
            ...baseOption(theme, ctx).tooltip, trigger: 'item',
            formatter: (q) => (q.dataType === 'edge'
                ? tipHead(`${q.data.source} → ${q.data.target}`) + tipRow('', H.label(p.value), H.val(q.data.value, p.value))
                : tipHead(q.name) + tipRow('', H.label(p.value), H.val(q.value, p.value))),
        },
    };
    const big = links.reduce((b, l) => (l.value > (b?.value ?? -Infinity) ? l : b), null);
    return {
        option, rows,
        rowAt: (q) => (q.dataType === 'edge' ? rows[q.data.rowIndex] ?? null : null),
        valueAt: (q) => (q.dataType === 'edge' ? [q.data.source, q.data.target] : q.name),
        summary: `${TYPE_LABEL[type]} of ${H.label(p.value)} from ${H.label(p.source)} to ${H.label(p.target)}, ${links.length} flows between ${names.length} nodes`
            + (big ? `; largest ${big.source} to ${big.target} at ${H.val(big.value, p.value)}.` : '.'),
        table: { head: [H.label(p.source), H.label(p.target), H.label(p.value)], rows: links.map((l) => [l.source, l.target, H.val(l.value, p.value)]) },
    };
}

/** Small multiples: one compact option per facet, optionally sharing the y scale. */
function smallMultiples(type, p, frame, ctx, theme) {
    const H = helpers(ctx, frame, p);
    const kind = p.chart || 'line';
    let facets = uniq((frame.rows || []).map((r) => r[p.facet]));
    if (p.limit) facets = facets.slice(0, p.limit);
    facets = facets.slice(0, 36);
    const xs = uniq((frame.rows || []).map((r) => r[p.x]));
    const all = (frame.rows || []).map((r) => H.num(r[p.y])).filter((v) => v !== null);
    const shared = p.shared_scale !== false;
    const gMin = Math.min(0, ...all), gMax = Math.max(...all, 0);
    const rtl = ctx.dir === 'rtl';
    const list = facets.map((f) => {
        const rows = (frame.rows || []).filter((r) => String(r[p.facet]) === String(f));
        const byX = new Map(rows.map((r) => [String(r[p.x]), r]));
        const plotted = xs.map((x) => byX.get(String(x)) || null);
        const hl = hasHl(p) && isHl(p, f);
        const color = hasHl(p) ? (hl ? theme.accent : theme.primary) : theme.primary;
        const s = {
            type: kind === 'bar' ? 'bar' : 'line', name: H.label(p.y), color,
            data: plotted.map((r) => (r ? H.num(r[p.y]) : null)),
            ...(kind === 'bar' ? { barMaxWidth: 14, itemStyle: { color, borderRadius: [2, 2, 0, 0] } }
                : { showSymbol: false, symbol: 'circle', symbolSize: 5, smooth: false, connectNulls: false, lineStyle: { width: 2, color }, ...(kind === 'area' ? { areaStyle: { color: alpha(color, 0.12) } } : {}) }),
        };
        const option = {
            ...baseOption(theme, ctx),
            grid: { left: 4, right: 4, top: 8, bottom: 2, containLabel: true },
            xAxis: catAxis(theme, xs.map((x) => H.cat(x, p.x)), { inverse: rtl, boundaryGap: kind === 'bar', axisLabel: { color: theme.muted, fontSize: 10, hideOverlap: true, margin: 6 } }),
            yAxis: valAxis(theme, H.axis(p.y), p, { splitNumber: 2, position: rtl ? 'right' : 'left', axisLabel: { color: theme.muted, fontSize: 10, formatter: H.axis(p.y), margin: 6 }, ...(shared ? { min: gMin, max: niceCeil(gMax) } : {}) }),
            series: [s],
            tooltip: {
                ...baseOption(theme, ctx).tooltip, trigger: 'axis', axisPointer: { type: 'line', lineStyle: { color: theme.cardBorder } },
                formatter: (ps) => { const i = [].concat(ps)[0]?.dataIndex ?? 0; const r = plotted[i]; return tipHead(H.cat(xs[i], p.x)) + tipRow([].concat(ps)[0]?.marker, H.label(p.y), r ? H.val(r[p.y], p.y) : '—'); },
            },
        };
        return { facet: f, label: H.cat(f, p.facet), option, rows: plotted, highlighted: hl };
    });
    return {
        facets: list, rows: frame.rows,
        rowAt: () => null, valueAt: () => null,
        summary: `${TYPE_LABEL[type]}: ${list.length} ${kind} charts of ${H.label(p.y)} by ${H.label(p.x)}, one per ${H.label(p.facet)}${shared ? ', on a shared scale' : ''}.`,
        table: { head: [H.label(p.facet), H.label(p.x), H.label(p.y)], rows: (frame.rows || []).filter((r) => facets.some((f) => String(f) === String(r[p.facet]))).map((r) => [H.cat(r[p.facet], p.facet), H.cat(r[p.x], p.x), H.val(r[p.y], p.y)]) },
    };
}

const BUILDERS = {
    line_chart: (...a) => cartesian('line_chart', ...a, { kind: 'line' }),
    area_chart: (p, ...a) => cartesian('area_chart', p, ...a, { kind: 'area', stacked: !!p.stacked }),
    bar_chart: (p, ...a) => cartesian('bar_chart', p, ...a, { kind: 'bar', horizontal: !!p.horizontal, stacked: !!p.stacked }),
    horizontal_bar_chart: (p, ...a) => cartesian('horizontal_bar_chart', p, ...a, { kind: 'bar', horizontal: true, stacked: !!p.stacked }),
    grouped_bar_chart: (p, ...a) => cartesian('grouped_bar_chart', p, ...a, { kind: 'bar', horizontal: !!p.horizontal }),
    stacked_bar_chart: (p, ...a) => cartesian('stacked_bar_chart', p, ...a, { kind: 'bar', horizontal: !!p.horizontal, stacked: true, percent: !!p.percent }),
    combination_chart: (...a) => cartesian('combination_chart', ...a, {}),
    pie_chart: (...a) => pie('pie_chart', ...a),
    donut_chart: (...a) => pie('donut_chart', ...a),
    scatter_plot: (...a) => scatter('scatter_plot', ...a),
    bubble_chart: (...a) => scatter('bubble_chart', ...a),
    radar_chart: (...a) => radar('radar_chart', ...a),
    heatmap: (...a) => heatmap('heatmap', ...a),
    calendar_heatmap: (...a) => calendar('calendar_heatmap', ...a),
    waterfall_chart: (...a) => waterfall('waterfall_chart', ...a),
    funnel_chart: (...a) => funnel('funnel_chart', ...a),
    treemap: (...a) => tree('treemap', ...a),
    sunburst_chart: (...a) => tree('sunburst_chart', ...a),
    histogram: (...a) => histogram('histogram', ...a),
    box_plot: (...a) => boxplot('box_plot', ...a),
    pareto_chart: (...a) => pareto('pareto_chart', ...a),
    candlestick_chart: (...a) => candlestick('candlestick_chart', ...a),
    small_multiples: (...a) => smallMultiples('small_multiples', ...a),
    sankey_diagram: (...a) => sankey('sankey_diagram', ...a),
};

export const CHART_TYPES = Object.keys(BUILDERS);

/** Full build result (option + rows + summary + table). `theme` = resolveTheme() output. */
export function buildChart(type, props, frame, ctx, theme = resolveTheme(), comp = null) {
    const b = BUILDERS[type];
    if (!b) throw new Error(`Unknown chart type ${type}`);
    const built = b(props || {}, frame, ctx, theme);
    const pointer = comp?.interactions?.drill ? 'pointer' : 'default';
    for (const o of built.facets ? built.facets.map((f) => f.option) : [built.option]) {
        for (const s of o.series) if (!s.silent) s.cursor = pointer;
    }
    return built;
}

/** ECharts option only (small_multiples returns {facets:[{label, option}]}) — for tests and SSR. */
export function buildOption(type, props, frame, ctx, theme = resolveTheme()) {
    const b = buildChart(type, props, frame, ctx, theme);
    return b.facets ? { facets: b.facets.map((f) => ({ label: f.label, option: f.option })) } : b.option;
}

// ── DOM ─────────────────────────────────────────────────────────────────────

/**
 * Slides render on a 1920-wide canvas that is scaled down to fit, so chart
 * text is scaled up by ctx.fontScale to stay legible (labels, gaps, widths).
 */
export function scaleOption(o, k) {
    if (!k || k === 1 || o === null || typeof o !== 'object') return o;
    if (Array.isArray(o)) { o.forEach((x) => scaleOption(x, k)); return o; }
    for (const [key, v] of Object.entries(o)) {
        if (typeof v === 'number' && ['fontSize', 'lineHeight', 'margin', 'nameGap', 'itemWidth', 'itemHeight', 'itemGap', 'symbolSize', 'lineWidth', 'width', 'borderWidth'].includes(key)) {
            // 'width' only for label boxes (axisLabel/label), not series widths
            if (key === 'width' && !('overflow' in o)) continue;
            o[key] = Math.round(v * k * 10) / 10;
        } else if (v && typeof v === 'object') {
            // Plot-area offsets make room for the (now larger) legend and axis names.
            if (key === 'grid') for (const g of [v].flat()) for (const side of ['top', 'right', 'bottom', 'left']) if (typeof g[side] === 'number') g[side] = Math.round(g[side] * k);
            scaleOption(v, k);
        }
    }
    return o;
}

/** Init ECharts once the element is in the DOM; resize with it; re-theme on light/dark flips. */
function mount(el, option, rebuild, ctx, comp, built) {
    ctx.onMount(() => {
        const chart = echarts.init(el, null, { renderer: 'svg' });
        chart.setOption(scaleOption(option, ctx.fontScale));
        // Print pages only: the PPTX exporter reads the resolved option to rebuild the chart natively.
        if (ctx.print) (window.__GENUI_CHARTS__ ||= new WeakMap()).set(el, () => chart.getOption());
        const ro = typeof ResizeObserver !== 'undefined' ? new ResizeObserver(() => chart.resize()) : null;
        ro?.observe(el);
        const mo = typeof MutationObserver !== 'undefined' ? new MutationObserver(() => {
            const o = rebuild(resolveTheme());
            o.animation = false;
            chart.setOption(scaleOption(o, ctx.fontScale), true);
        }) : null;
        mo?.observe(document.documentElement, { attributes: true, attributeFilter: ['data-theme', 'class'] });
        const dispose = chart.dispose.bind(chart);
        chart.dispose = () => { ro?.disconnect(); mo?.disconnect(); dispose(); };
        chart.on('click', (q) => {
            const value = built.valueAt?.(q) ?? q.name ?? null;
            ctx.emit('click', comp.id, value);
            const row = built.rowAt?.(q);
            if (comp.interactions?.drill && row) ctx.drill(comp, row);
        });
        chart.on('legendselectchanged', (e) => ctx.emit('legend', comp.id, e.name));
        ctx.trackChart(chart);
    });
}

function srTable(table) {
    if (!table?.rows?.length) return null;
    // The wrapper is what is visually hidden: a <table> ignores height:1px, and a tall hidden
    // table under the last chart of a report printed an empty extra page.
    return h('div', { class: 'gx-sr-only' }, h('table', {},
        h('thead', {}, h('tr', {}, table.head.map((c) => h('th', { scope: 'col' }, c)))),
        h('tbody', {}, table.rows.slice(0, 50).map((r) => h('tr', {}, r.map((c) => h('td', {}, c)))))));
}

function render(type) {
    return {
        render(p, frame, ctx, comp) {
            const theme = resolveTheme();
            const built = buildChart(type, p, frame, ctx, theme, comp);
            if (built.dropped) ctx.diagnostics.push({ component: comp.id, level: 'info', message: `${built.dropped} rows fall outside ${built.year} and are not shown.` });
            const label = comp.a11y?.summary || built.summary;
            const fig = h('figure', { class: ['gx-chart-fig', `gx-chart-fig--${type.replace(/_/g, '-')}`] });

            if (built.facets) {
                const cols = Math.max(1, Math.min(p.columns || Math.min(3, built.facets.length), 6));
                const grid = h('div', { class: 'gx-sm-grid', role: 'img', 'aria-label': label, style: { '--gx-sm-cols': cols } });
                const fh = FACET_HEIGHTS[p.height] || FACET_HEIGHTS.m;
                built.facets.forEach((f, i) => {
                    const box = h('div', { class: 'gx-chart gx-sm-chart', style: { height: `${fh}px` } });
                    grid.append(h('div', { class: ['gx-sm-cell', f.highlighted && 'is-highlight'] }, h('p', { class: 'gx-sm-title' }, f.label), box));
                    mount(box, f.option, (t) => buildChart(type, p, frame, ctx, t, comp).facets[i].option, ctx, comp,
                        { valueAt: () => f.facet, rowAt: () => null });
                });
                fig.append(grid);
            } else {
                const el = h('div', {
                    class: ['gx-chart', comp.interactions?.drill && 'is-drillable'], role: 'img', 'aria-label': label,
                    style: { height: `${HEIGHTS[p.height] || HEIGHTS.m}px` },
                });
                fig.append(el);
                mount(el, built.option, (t) => buildChart(type, p, frame, ctx, t, comp).option, ctx, comp, built);
            }
            fig.append(srTable(built.table));
            if (p.caption) fig.append(h('figcaption', { class: 'gx-chart-caption' }, p.caption));
            return fig;
        },
    };
}

export default Object.fromEntries(CHART_TYPES.map((t) => [t, render(t)]));
