// Drill-down: a panel that slides over the report and shows the records
// behind a clicked mark, re-queried on the server with that value.
import { h, icon } from './dom.js';
import { pagedTable } from './components/data.js';
import { api, routes } from './api.js';

export async function openDrill(p, comp, value) {
    const d = comp.interactions?.drill;
    if (!d) return;
    const raw = value && typeof value === 'object' ? value[d.column] : value;
    if (raw === undefined || raw === null) return;
    p.viewer.interaction('drill', comp.id, raw);

    p.sheet.querySelector('.gx-drill')?.remove();
    const close = () => { panel.remove(); opener?.focus?.(); };
    const opener = document.activeElement;
    const body = h('div', { class: 'gx-drill-body' }, h('p', { class: 'gx-muted' }, 'Loading records…'));
    const panel = h('aside', { class: 'gx-drill', role: 'dialog', 'aria-label': d.title || 'Details',
        onkeydown: (e) => { if (e.key === 'Escape') { e.stopPropagation(); close(); } } },
        h('header', { class: 'gx-drill-head' },
            h('div', {}, h('p', { class: 'gx-drill-title' }, d.title || 'Details'), h('p', { class: 'gx-muted' }, String(raw))),
            h('button', { type: 'button', class: 'gx-tool', 'aria-label': 'Close details', onclick: close }, icon('xmark'))),
        body);
    p.sheet.append(panel);
    panel.querySelector('button')?.focus();

    try {
        const params = { [d.param]: raw };
        const first = await api('GET', routes.rows(p.id, d.binding, { version: p.version, per_page: 15, params }));
        body.replaceChildren(pagedTable(p.ctx, { columns: first.columns, rows: first.rows, meta: first.meta }, {
            binding: d.binding, params, page_size: 15, label: d.title,
        }));
    } catch (e) {
        body.replaceChildren(h('p', { class: 'gx-state is-error' }, icon('circle-exclamation'),
            e.status === 404 ? 'These details are not available.' : 'The details could not be loaded.'));
    }
}
