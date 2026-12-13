import { h, icon } from '../dom.js';

export const TONES = ['neutral', 'positive', 'negative', 'warning', 'info', 'accent', 'muted'];

/** Map a status value to a tone via a {value: tone} map, with sensible defaults. */
export function toneFor(value, map = {}) {
    if (value === null || value === undefined) return 'neutral';
    const v = String(value);
    if (map[v]) return map[v];
    const k = v.toLowerCase();
    if (/(^|_)(paid|active|occupied|done|completed|closed|approved|ok|good|on_track|resolved)$/.test(k)) return 'positive';
    if (/(overdue|expired|failed|critical|rejected|cancel|high|late|bad|at_risk)/.test(k)) return 'negative';
    if (/(pending|partial|expiring|due|warning|medium|open|stale|waiting|review)/.test(k)) return 'warning';
    if (/(vacant|draft|upcoming|new|planned)/.test(k)) return 'info';
    return 'neutral';
}

export const pill = (text, tone = 'neutral') => h('span', { class: `gx-pill gx-tone-${tone}` }, text);

export function label(text) { return text ? h('span', { class: 'gx-label' }, text) : null; }

/** Human label for a column key when the dataset gave none. */
export function humanize(key) {
    return String(key ?? '').replace(/_/g, ' ').replace(/^\w/, (c) => c.toUpperCase());
}

export function colLabel(ctx, frame, key) {
    return ctx.column(frame, key)?.label || humanize(key);
}

/** A labelled list of fields from one row (key_value, profile cards…). */
export function fieldList(fields, row, frame, ctx, cls = 'gx-fields') {
    return h('dl', { class: cls }, fields.map((f) => {
        const col = ctx.column(frame, f.key);
        return h('div', { class: 'gx-field' },
            h('dt', {}, icon(f.icon, 'gx-field-ic'), f.label || col?.label || humanize(f.key)),
            h('dd', { class: col && ['integer', 'decimal', 'money', 'percent'].includes(col.type) ? 'gx-num' : null },
                ctx.fmt.value(row?.[f.key], f.format, col), unitSuffix(ctx, f.format, col)));
    }));
}

export function unitSuffix(ctx, format, col) {
    if (ctx.fmt.resolveFormat(format, col) === 'percent') return null; // the % is already in the figure
    const u = ctx.fmt.unit(format, col);
    return u ? h('span', { class: 'gx-unit' }, ' ', u) : null;
}

export function bulletList(points, cls = 'gx-points') {
    if (!points?.length) return null;
    return h('ul', { class: cls }, points.map((p) => h('li', {}, typeof p === 'string' ? p : (p?.text ?? ''))));
}

export const severityTone = { info: 'info', low: 'neutral', medium: 'warning', high: 'negative', critical: 'negative' };

/** A dataset period ({from,to} or a string) as human text. */
export function periodText(ctx, period) {
    if (!period) return null;
    if (typeof period === 'string') return period;
    const a = period.from ?? period.date_from, b = period.to ?? period.date_to;
    if (a && b) return `${ctx.fmt.date(a)} to ${ctx.fmt.date(b)}`;
    return period.label ?? null;
}
