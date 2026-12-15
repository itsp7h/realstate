// Data components. Tables sort, search and page on the server
// (GET …/bindings/{id}/rows) — the browser never filters a loaded dataset.
import { h, icon, clear } from '../dom.js';
import { api, routes } from '../api.js';
import { deltaTone } from '../format.js';
import { colLabel, humanize, pill, toneFor } from './shared.js';

const NUMERIC = ['integer', 'decimal', 'money', 'percent'];

/**
 * A server-paged table. `columns` are {key,label,format,align,tone_rule,bar,tones};
 * first page comes from the already-resolved frame when no params override it.
 */
export function pagedTable(ctx, frame, opts) {
    const p = ctx.viewer.presentation;
    const binding = opts.binding;
    const cols = (opts.columns?.length ? opts.columns : (frame.columns || []).slice(0, 8).map((c) => ({ key: c.key })))
        .map((c) => ({ ...c, col: frame.columns.find((x) => x.key === c.key) }));
    const per = opts.page_size || 10;
    const state = { page: 1, sort: opts.default_sort?.column || null, dir: opts.default_sort?.dir || 'asc', search: '', groupBy: opts.group_by || null };
    const totalsKeys = (opts.totals || []).filter((k) => NUMERIC.includes(frame.columns.find((c) => c.key === k)?.type));
    const maxes = {};
    for (const c of cols) if (c.bar) maxes[c.key] = Math.max(...frame.rows.map((r) => Math.abs(ctx.fmt.num(r[c.key]) ?? 0)), 1);

    const wrap = h('div', { class: ['gx-table', `is-${opts.density || 'compact'}`] });
    const tools = h('div', { class: 'gx-table-tools' });
    const scroller = h('div', { class: 'gx-table-scroll', tabindex: '0', role: 'region', 'aria-label': opts.label || 'Table' });
    const foot = h('div', { class: 'gx-table-foot' });
    wrap.append(tools, scroller, foot);

    if (opts.searchable !== false && frame.rows.length > per) {
        let t;
        tools.append(h('label', { class: 'gx-table-search' }, icon('magnifying-glass'),
            h('input', { type: 'search', class: 'gx-input', placeholder: 'Search this table', maxlength: 100, 'aria-label': 'Search this table',
                oninput: (e) => { clearTimeout(t); t = setTimeout(() => { state.search = e.target.value.trim(); state.page = 1; load(); }, 300); } })));
    }

    // Server paging needs a saved document; playground previews hold every row already.
    // A4 pages hold every row the server sent (like the PDF), so they never page or re-sort.
    const canPage = !ctx.paged && p && p.id && binding && !p.payload?.snapshot;
    let first = true;

    async function load() {
        let res;
        const useLocal = first && !opts.params && !state.sort && frame.rows.length <= per && !totalsKeys.length;
        if (useLocal || !canPage) {
            res = localSlice();
        } else {
            wrap.classList.add('is-busy');
            try {
                res = await api('GET', routes.rows(p.id, binding, {
                    version: p.version, page: state.page, per_page: per, sort: state.sort, dir: state.sort ? state.dir : null,
                    search: state.search || null, totals: totalsKeys, params: { ...(p.activeOverrides?.()[binding] || {}), ...(opts.params || {}) },
                }));
            } catch (e) {
                clear(scroller).append(h('p', { class: 'gx-state is-error' }, icon('circle-exclamation'), e.status === 422 ? 'This view could not be filtered that way.' : 'The rows could not be loaded.'));
                return;
            } finally { wrap.classList.remove('is-busy'); }
        }
        first = false;
        draw(res);
    }

    function localSlice() {
        // Only used for the first, unsorted, single-page render of rows the server already sent.
        // Totals come pre-computed server-side (exact decimals) in frame.meta.column_totals for print/snapshots.
        const totals = {};
        for (const k of totalsKeys) if (frame.meta?.column_totals?.[k] !== undefined) totals[k] = frame.meta.column_totals[k];
        return { rows: frame.rows.slice(0, per), page: 1, pages: 1, total: frame.rows.length, totals };
    }

    function header() {
        return h('thead', {}, h('tr', {}, cols.map((c) => {
            const num = NUMERIC.includes(c.col?.type);
            const label = c.label || c.col?.label || humanize(c.key);
            const sorted = state.sort === c.key;
            const th = h('th', { scope: 'col', class: [num && 'is-num', c.align && `is-${c.align}`], style: c.width ? { width: `${c.width}%` } : null,
                'aria-sort': sorted ? (state.dir === 'asc' ? 'ascending' : 'descending') : null });
            if (opts.sortable !== false && canPage) {
                th.append(h('button', { type: 'button', class: 'gx-sort', onclick: () => {
                    state.dir = sorted && state.dir === 'asc' ? 'desc' : (sorted ? 'asc' : (num ? 'desc' : 'asc'));
                    state.sort = c.key; state.page = 1; load();
                    ctx.emit('sort', opts.componentId, `${c.key} ${state.dir}`);
                } }, label, icon(sorted ? (state.dir === 'asc' ? 'arrow-up-short-wide' : 'arrow-down-wide-short') : 'sort', 'gx-sort-ic')));
            } else th.append(label);
            return th;
        })));
    }

    function cell(c, r) {
        const v = r[c.key];
        const num = NUMERIC.includes(c.col?.type);
        const td = h('td', { class: [num && 'is-num', ['date', 'datetime'].includes(c.col?.type) && 'is-date', c.align && `is-${c.align}`] });
        if (c.tones) { td.append(pill(String(v ?? '—').replace(/_/g, ' '), toneFor(v, c.tones))); return td; }
        const text = ctx.fmt.value(v, c.format || 'auto', c.col);
        if (c.tone_rule && num) {
            const n = ctx.fmt.num(v);
            td.classList.add(`gx-tone-${deltaTone(n, c.tone_rule)}`, 'is-toned');
        }
        if (c.bar && num) {
            const k = Math.min(1, Math.abs(ctx.fmt.num(v) ?? 0) / maxes[c.key]);
            td.append(h('span', { class: 'gx-cellbar' }, h('span', { class: 'gx-cellbar-fill', style: { '--gx-k': k.toFixed(3) } }), h('span', {}, text)));
        } else td.append(text);
        return td;
    }

    function rowTone(r) {
        for (const hl of opts.highlight_rows || []) {
            const a = ctx.fmt.num(r[hl.column]) ?? r[hl.column], b = hl.value;
            const hit = { eq: a == b, ne: a != b, gt: a > b, gte: a >= b, lt: a < b, lte: a <= b }[hl.op || 'eq'];
            if (hit) return hl.tone || 'warning';
        }
        return null;
    }

    function draw(res) {
        const groups = state.groupBy ? groupRows(res.rows, state.groupBy) : [[null, res.rows]];
        const tbody = groups.map(([g, rows]) => h('tbody', {},
            g !== null ? h('tr', { class: 'gx-group-row' }, h('th', { scope: 'rowgroup', colspan: cols.length }, String(g ?? '—'), h('span', { class: 'gx-muted' }, ` (${rows.length})`))) : null,
            rows.map((r) => {
                const tone = rowTone(r);
                const tr = h('tr', { class: [tone && `gx-row-${tone}`] }, cols.map((c) => cell(c, r)));
                if (opts.onRow) { tr.classList.add('is-link'); tr.tabIndex = 0; tr.addEventListener('click', () => opts.onRow(r)); tr.addEventListener('keydown', (e) => { if (e.key === 'Enter') opts.onRow(r); }); }
                return tr;
            })));
        const tfoot = totalsKeys.length && res.totals ? h('tfoot', {}, h('tr', {}, cols.map((c, i) => {
            const t = res.totals[c.key];
            return h('td', { class: NUMERIC.includes(c.col?.type) && 'is-num' }, t !== undefined ? ctx.fmt.value(t, c.format || 'auto', c.col) : (i === 0 ? 'Total' : ''));
        }))) : null;
        clear(scroller).append(h('table', {}, header(), tbody, tfoot));
        if (!res.rows.length) scroller.append(h('p', { class: 'gx-state is-empty' }, icon('inbox'), state.search ? `Nothing matches “${state.search}”.` : 'No rows.'));

        clear(foot);
        if (res.pages > 1 || res.total > res.rows.length) {
            foot.append(h('span', { class: 'gx-muted' }, `${(res.page - 1) * per + 1}–${Math.min(res.total, res.page * per)} of ${res.total}`),
                h('span', { class: 'gx-pager' },
                    h('button', { type: 'button', class: 'gx-tool is-sm', 'aria-label': 'Previous page', disabled: res.page <= 1, onclick: () => { state.page--; load(); } }, icon('chevron-left')),
                    h('button', { type: 'button', class: 'gx-tool is-sm', 'aria-label': 'Next page', disabled: res.page >= res.pages, onclick: () => { state.page++; load(); } }, icon('chevron-right'))));
        }
    }

    // If the server sent more rows than one page, ask it for page 1 properly.
    if (frame.rows.length > per || totalsKeys.length || state.sort || opts.params) { first = false; draw(localSlice()); load(); } else load();
    return wrap;
}

function groupRows(rows, key) {
    const m = new Map();
    for (const r of rows) { const k = r[key]; if (!m.has(k)) m.set(k, []); m.get(k).push(r); }
    return [...m.entries()];
}

export default {
    data_table: {
        render: (p, f, ctx, comp) => pagedTable(ctx, f, { ...p, binding: comp.data_ref, componentId: comp.id, label: comp.title,
            onRow: comp.interactions?.drill ? (r) => ctx.drill(comp, r) : null }),
    },
    grouped_table: {
        render: (p, f, ctx, comp) => pagedTable(ctx, f, { ...p, binding: comp.data_ref, componentId: comp.id, label: comp.title, page_size: p.page_size || 50,
            default_sort: p.default_sort || { column: p.group_by, dir: 'asc' } }),
    },

    ranked_list: {
        render: (p, f, ctx, comp) => {
            const col = ctx.column(f, p.value_field);
            const rows = f.rows.slice(0, p.limit || 10); // server already sorted via transform
            const max = Math.max(...rows.map((r) => Math.abs(ctx.fmt.num(r[p.value_field]) ?? 0)), 1);
            return h('ol', { class: `gx-ranked gx-tone-${p.tone || 'accent'}` }, rows.map((r, i) => h('li', {
                class: comp.interactions?.drill ? 'is-link' : null, tabindex: comp.interactions?.drill ? '0' : null,
                onclick: comp.interactions?.drill ? () => ctx.drill(comp, r) : null,
            },
                h('span', { class: 'gx-ranked-n' }, i + 1),
                h('span', { class: 'gx-ranked-text' }, h('span', {}, r[p.label_field] ?? '—'), p.sublabel_field ? h('span', { class: 'gx-muted' }, r[p.sublabel_field]) : null),
                h('span', { class: 'gx-ranked-val gx-num' }, ctx.fmt.value(r[p.value_field], p.format, col)),
                p.show_bar !== false ? h('span', { class: 'gx-ranked-bar', style: { '--gx-k': ((Math.abs(ctx.fmt.num(r[p.value_field]) ?? 0)) / max).toFixed(3) }, 'aria-hidden': 'true' }) : null)));
        },
    },

    financial_statement: {
        render: (p, f, ctx) => {
            const neg = (txt, n) => (p.negative_style === 'parentheses' && n < 0 ? `(${txt.replace('-', '').replace('−', '')})` : txt);
            return h('div', { class: 'gx-table-scroll' }, h('table', { class: 'gx-fin' },
                h('thead', {}, h('tr', {}, h('th', { scope: 'col' }, ''), p.amounts.map((a) => h('th', { scope: 'col', class: 'is-num' }, a.label || colLabel(ctx, f, a.key))))),
                h('tbody', {}, f.rows.map((r) => {
                    const kind = p.kind_field ? r[p.kind_field] : 'line';
                    const lvl = p.level_field ? Number(r[p.level_field]) || 0 : 0;
                    return h('tr', { class: `is-${String(kind || 'line').replace(/[^a-z_]/gi, '')}` },
                        h('th', { scope: 'row', style: { paddingInlineStart: `${12 + lvl * 16}px` } }, r[p.line_field]),
                        p.amounts.map((a) => {
                            const col = ctx.column(f, a.key); const n = ctx.fmt.num(r[a.key]);
                            return h('td', { class: ['is-num', n < 0 && 'is-neg'] }, r[a.key] === null || r[a.key] === undefined ? '' : neg(ctx.fmt.value(r[a.key], p.format, col), n));
                        }));
                }))));
        },
    },

    aging_analysis: {
        render: (p, f, ctx) => {
            const col = ctx.column(f, p.value_field);
            const vals = f.rows.map((r) => Math.max(0, ctx.fmt.num(r[p.value_field]) ?? 0));
            const total = vals.reduce((a, b) => a + b, 0) || 1;
            const tones = ['positive', 'warning', 'accent', 'negative', 'negative'];
            const tone = (i) => tones[Math.min(tones.length - 1, Math.round((i / Math.max(1, f.rows.length - 1)) * 3))];
            return h('div', { class: 'gx-aging' },
                h('div', { class: 'gx-aging-bar', role: 'img', 'aria-label': f.rows.map((r) => `${r[p.bucket_field]}: ${ctx.fmt.value(r[p.value_field], p.format, col)}`).join('; ') },
                    f.rows.map((r, i) => vals[i] > 0 ? h('span', { class: `gx-tone-${tone(i)}`, style: { flexGrow: vals[i] / total } }) : null)),
                h('ul', { class: 'gx-aging-list' }, f.rows.map((r, i) => h('li', {},
                    h('span', { class: `gx-key gx-tone-${tone(i)}` }),
                    h('span', { class: 'gx-aging-label' }, r[p.bucket_field]),
                    h('span', { class: 'gx-num' }, ctx.fmt.value(r[p.value_field], p.format, col)),
                    h('span', { class: 'gx-muted gx-num' }, ctx.fmt.value((vals[i] / total) * 100, 'percent', { precision: 0 })),
                    p.count_field ? h('span', { class: 'gx-muted' }, `${r[p.count_field]} ${Number(r[p.count_field]) === 1 ? 'account' : 'accounts'}`) : null))));
        },
    },

    transaction_history: {
        render: (p, f, ctx, comp) => pagedTable(ctx, f, {
            binding: comp.data_ref, componentId: comp.id, page_size: p.page_size || 15, sortable: false, searchable: true,
            columns: [p.date && { key: p.date }, p.reference && { key: p.reference }, p.description && { key: p.description },
                p.debit && { key: p.debit, format: p.format }, p.credit && { key: p.credit, format: p.format }, p.balance && { key: p.balance, format: p.format }].filter(Boolean),
        }),
    },

    comparison_table: {
        render: (p, f, ctx) => {
            const best = {};
            for (const m of p.measures) {
                if (!m.better) continue;
                const nums = f.rows.map((r) => ctx.fmt.num(r[m.key])).filter((n) => n !== null);
                best[m.key] = m.better === 'lower' ? Math.min(...nums) : Math.max(...nums);
            }
            return h('div', { class: 'gx-table-scroll' }, h('table', { class: 'gx-cmp-table' },
                h('thead', {}, h('tr', {}, h('th', { scope: 'col' }, colLabel(ctx, f, p.label_field)), p.measures.map((m) => h('th', { scope: 'col', class: 'is-num' }, m.label || colLabel(ctx, f, m.key))))),
                h('tbody', {}, f.rows.map((r) => h('tr', {}, h('th', { scope: 'row' }, r[p.label_field]),
                    p.measures.map((m) => {
                        const isBest = m.better && ctx.fmt.num(r[m.key]) === best[m.key];
                        return h('td', { class: ['is-num', isBest && 'is-best'] }, ctx.fmt.value(r[m.key], m.format, ctx.column(f, m.key)), isBest ? icon('crown', 'gx-best-ic') : null);
                    }))))));
        },
    },

    data_quality: {
        allowEmpty: true,
        render: (p, f, ctx) => {
            const fr = ctx.frame(p.binding);
            if (!fr) return h('p', { class: 'gx-muted' }, 'No data to assess.');
            const cols = (p.columns?.length ? p.columns : fr.columns.map((c) => c.key));
            const n = fr.rows.length || 1;
            return h('ul', { class: 'gx-bars' }, cols.map((k) => {
                const filled = fr.rows.filter((r) => r[k] !== null && r[k] !== undefined && r[k] !== '').length;
                const k1 = filled / n;
                return h('li', { class: 'gx-bar-row' },
                    h('div', { class: 'gx-bar-head' }, h('span', {}, colLabel(ctx, fr, k)), h('span', { class: 'gx-num' }, `${Math.round(k1 * 100)}% filled`)),
                    h('div', { class: `gx-bar gx-tone-${k1 > 0.95 ? 'positive' : k1 > 0.7 ? 'warning' : 'negative'}` }, h('span', { style: { '--gx-k': k1.toFixed(3) } })));
            }));
        },
    },
};
