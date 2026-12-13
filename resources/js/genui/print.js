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
import { renderSlide, canvasSize } from './slides.js';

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

    if (options.layout === 'slides' || options.layout === 'notes') return printDeck(payload, def, options.layout);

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

/**
 * Decks: "slides" is one slide per page at slide proportions (the 1920
 * canvas scaled to the page); "notes" is an A4 page per slide with the slide
 * above its speaker notes, numbered and titled as in the studio.
 */
async function printDeck(payload, def, layout) {
    const ctx = createContext(payload, { interaction() {}, drill() {}, presentation: null });
    ctx.motion = 'none';
    ctx.print = true;
    ctx.fontScale = 2;
    ctx.isSlide = true;
    const { W, H } = canvasSize(def);
    const slides = (def.slides || []).map((s, i) => ({ s, i })).filter((x) => !x.s.hidden);
    // Slides run edge to edge; set only for this job so report printing keeps its margins.
    if (layout === 'slides') document.head.append(h('style', {}, `@page { size: ${(7.5 * W / H).toFixed(3)}in 7.5in; margin: 0; }`));
    // lang/dir on the root so Arabic decks print (and export) in the Arabic typeface, right to left.
    const root = h('main', { class: ['gx-print-deck', `is-${layout}`], lang: ctx.locale, dir: ctx.dir });
    for (const { s, i } of slides) {
        const el = renderSlide(s, ctx, { index: i, total: def.slides.length });
        const frame = h('div', { class: 'gx-print-slide', style: { '--gx-w': W, '--gx-h': H } }, el);
        if (layout === 'slides') { root.append(frame); continue; }
        root.append(h('section', { class: 'gx-notes-page' },
            frame,
            h('h2', { class: 'gx-notes-page-title' }, `Slide ${i + 1}: ${s.title || ''}`),
            s.notes ? h('div', { class: 'gx-notes-page-text' }, s.notes.split(/\n{2,}/).map((t) => h('p', {}, t)))
                : h('p', { class: 'gx-notes-page-text is-empty' }, 'No speaker notes for this slide.')));
    }
    document.body.append(root);
    // Fixed geometry, not measured: a slide page is exactly 7.5in (720 CSS px)
    // tall; on a notes page the slide spans the A4 text width (180mm ≈ 680px).
    const k = layout === 'slides' ? 720 / H : 680 / W;
    for (const f of root.querySelectorAll('.gx-print-slide')) {
        f.style.width = `${W * k}px`;
        f.style.height = `${H * k}px`;
        // zoom, not transform: Chromium's print "shrink to fit" still counts a
        // transformed element's unscaled 1920px box and scales every page down.
        f.firstChild.style.zoom = String(k);
    }
    ctx.mounted();
    await document.fonts.ready;
    await new Promise((r) => requestAnimationFrame(() => requestAnimationFrame(r)));
    window.__GENUI_READY__ = { diagnostics: ctx.diagnostics, slides: slides.length };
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

// Cover labels follow the report's language, like the contents heading.
const COVER_TEXT = {
    en: { period: 'Period', asOf: 'Figures as of', audience: 'Prepared for', version: 'Version', report: 'Report', conf: { internal: 'Internal', confidential: 'Confidential', restricted: 'Restricted' } },
    ar: { period: 'الفترة', asOf: 'الأرقام حتى', audience: 'مُعدّ لـ', version: 'الإصدار', report: 'تقرير', conf: { internal: 'داخلي', confidential: 'سري', restricted: 'مقيّد' } },
};

function cover(payload, meta, ctx) {
    const b = payload.branding || {};
    const t = COVER_TEXT[ctx.locale] || COVER_TEXT.en;
    const asOf = payload.data_as_of || payload.resolved_at;
    return h('section', { class: 'gx-cover' },
        h('div', { class: 'gx-cover-top' },
            b.logo ? h('img', { class: 'gx-cover-logo', src: b.logo, alt: b.organization || '' }) : h('p', { class: 'gx-cover-org' }, b.organization || ''),
            meta.confidentiality && meta.confidentiality !== 'public' ? h('p', { class: 'gx-cover-conf' }, icon('lock'), t.conf[meta.confidentiality] || cap(meta.confidentiality)) : null),
        h('div', { class: 'gx-cover-main' },
            h('h1', { class: 'gx-cover-title' }, meta.title || t.report),
            meta.subtitle ? h('p', { class: 'gx-cover-sub' }, meta.subtitle) : null,
            h('span', { class: 'gx-cover-rule', 'aria-hidden': 'true' })),
        h('dl', { class: 'gx-cover-meta' },
            meta.period_label ? item(t.period, meta.period_label) : null,
            item(t.asOf, asOf ? ctx.fmt.date(asOf, true) : '—'),
            meta.audience ? item(t.audience, meta.audience) : null,
            item(t.version, String(payload.version ?? 1))));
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
