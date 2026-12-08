// Print entry: renders a frozen snapshot as an A4 document for headless
// Chromium (PDF export). Same renderer as the live view, with motion off,
// tables expanded, tabs expanded, and a cover/contents when asked.
// Fonts and icons are bundled so printing never needs the network.

import '@fontsource/poppins/400.css';
import '@fontsource/poppins/500.css';
import '@fontsource/poppins/600.css';
import '@fontsource/poppins/700.css';
import '@fontsource/ibm-plex-sans-arabic/400.css';
import '@fontsource/ibm-plex-sans-arabic/600.css';
import '@fortawesome/fontawesome-free/css/fontawesome.css';
import '@fortawesome/fontawesome-free/css/solid.css';
import '../../css/genui.css';
import '../../css/genui-print.css';
import { h, icon } from './dom.js';
import { createContext, renderReport } from './render.js';

async function main() {
    const job = window.__GENUI_PRINT__;
    if (!job) return;
    const { payload, options = {} } = job;
    const def = payload.definition || {};
    const meta = def.meta || {};
    const print = def.print || {};
    const locale = meta.locale || meta.language || 'en';
    document.documentElement.lang = locale;
    document.documentElement.dir = locale === 'ar' ? 'rtl' : 'ltr';
    document.documentElement.setAttribute('data-theme', 'light');
    if ((options.color_mode || print.color_mode) === 'ink_saver') document.documentElement.classList.add('gx-ink-saver');

    // Expand interactive structures: every tab's content prints, tables print all rows.
    const printDef = expandForPrint(def, print);
    const ctx = createContext({ ...payload, definition: printDef }, { interaction() {}, drill() {}, presentation: null });
    ctx.motion = 'none';
    ctx.print = true;

    const root = h('main', { class: 'gx-print-doc' });
    if (print.cover ?? options.cover ?? true) root.append(cover(payload, meta, ctx));
    const body = renderReport({ ...payload, definition: printDef }, ctx);
    const wantToc = (print.toc ?? 'auto') === 'on' || ((print.toc ?? 'auto') === 'auto' && countSections(body) >= 4);
    if (wantToc) root.append(toc(body, ctx));
    if (print.watermark) root.append(h('div', { class: 'gx-watermark', 'aria-hidden': 'true' }, print.watermark));
    root.append(body);
    document.body.append(root);

    ctx.mounted();
    await document.fonts.ready;
    await new Promise((r) => requestAnimationFrame(() => requestAnimationFrame(r)));
    window.__GENUI_READY__ = { diagnostics: ctx.diagnostics, sections: countSections(body) };
}

function expandForPrint(def, print) {
    const walk = (n) => {
        if (!n || typeof n !== 'object') return n;
        if (n.type === 'tabs' && (n.print?.expand_tabs ?? true)) {
            return { type: 'section', id: n.id, title: n.title, children: (n.tabs || []).map((t, i) => ({ type: 'section', id: `${n.id || 'tabs'}_${i}`, title: t.label, children: (t.children || []).map(walk) })) };
        }
        const out = { ...n };
        if (out.children) out.children = out.children.map(walk);
        if (out.print?.span) out.span = out.print.span;
        if (['data_table', 'grouped_table', 'transaction_history'].includes(out.type)) out.props = { ...(out.props || {}), page_size: 100000, searchable: false, sortable: false };
        if (out.type === 'methodology') out.props = { ...(out.props || {}), open: true };
        return out;
    };
    const layout = def.layout || { type: 'grid', children: def.components || [] };
    return { ...def, layout: walk(layout), components: undefined };
}

function cover(payload, meta, ctx) {
    const b = payload.branding || {};
    const asOf = payload.data_as_of || payload.resolved_at;
    return h('section', { class: 'gx-cover' },
        h('div', { class: 'gx-cover-top' },
            b.logo ? h('img', { class: 'gx-cover-logo', src: b.logo, alt: b.organization || '' }) : h('p', { class: 'gx-cover-org' }, b.organization || ''),
            meta.confidentiality && meta.confidentiality !== 'public' ? h('p', { class: 'gx-cover-conf' }, icon('lock'), cap(meta.confidentiality)) : null),
        h('div', { class: 'gx-cover-main' },
            h('h1', { class: 'gx-cover-title' }, meta.title || 'Report'),
            meta.subtitle ? h('p', { class: 'gx-cover-sub' }, meta.subtitle) : null,
            h('span', { class: 'gx-cover-rule', 'aria-hidden': 'true' })),
        h('dl', { class: 'gx-cover-meta' },
            meta.period_label ? item('Period', meta.period_label) : null,
            item('Figures as of', asOf ? ctx.fmt.date(asOf, true) : '—'),
            meta.audience ? item('Prepared for', meta.audience) : null,
            item('Version', String(payload.version ?? 1))));
}

function item(label, value) { return h('div', {}, h('dt', {}, label), h('dd', {}, value)); }

function countSections(body) { return body.querySelectorAll('.gx-section-title, .gx-divider-label').length; }

function toc(body, ctx) {
    const items = [...body.querySelectorAll('.gx-section-title, .gx-divider-label')].map((el, i) => {
        const id = `gx-sec-${i}`;
        el.id = id;
        return h('li', {}, h('a', { href: `#${id}` }, el.textContent));
    });
    return h('nav', { class: 'gx-toc' }, h('h2', {}, ctx.locale === 'ar' ? 'المحتويات' : 'Contents'), h('ol', {}, items));
}

function cap(s) { return String(s).charAt(0).toUpperCase() + String(s).slice(1); }

main().catch((e) => { window.__GENUI_READY__ = { error: String(e?.message || e) }; });
