// Walks a validated report definition and builds DOM. The server already
// validated structure and column references, so this file trusts shapes but
// still degrades per component: one broken component never blanks a report.

import { h, icon, reducedMotion } from './dom.js';
import { makeFormatter } from './format.js';
import { COMPONENTS } from './components/index.js';

const CONTAINERS = new Set(['section', 'stack', 'grid', 'tabs']);

// Components that read as typeset text on the canvas rather than in a panel.
const PLAIN = new Set(['heading', 'executive_summary', 'rich_text', 'section_divider', 'finding', 'recommendation',
    'quote', 'methodology', 'evidence_reference', 'statement', 'call_to_action', 'big_number', 'before_after', 'icon_features',
    // slide primitives sit on the canvas, never in a panel
    'presentation_title', 'section_intro', 'agenda', 'text_block', 'shape', 'connector', 'icon', 'source_note']);
// Components that draw their own title (no frame header).
const SELF_TITLED = new Set(['heading', 'executive_summary', 'section_divider', 'finding', 'recommendation', 'callout', 'quote', 'statement', 'big_number', 'kpi_card']);

export function createContext(payload, viewer) {
    const def = payload.definition || {};
    const meta = def.meta || {};
    const locale = meta.locale || meta.language || 'en';
    const fmt = makeFormatter({ locale, currency: meta.currency || 'BHD' });
    const mounts = [];
    const charts = new Set();
    const motion = reducedMotion() ? 'none' : (def.presentation?.animation || 'professional');

    const ctx = {
        payload, def, meta, fmt, locale,
        dir: locale === 'ar' ? 'rtl' : 'ltr',
        motion,
        data: payload.data || {},
        viewer,
        frame(id) { return id ? (ctx.data[id] || null) : null; },
        column(frame, key) { return frame?.columns?.find((c) => c.key === key) || null; },
        /** Single-value components pick a row: {index} or {column, equals}; default first row. */
        pickRow(frame, sel) {
            const rows = frame?.rows || [];
            if (!sel) return rows[0] || null;
            if (sel.column !== undefined) return rows.find((r) => String(r[sel.column]) === String(sel.equals)) || null;
            const i = sel.index ?? 0;
            return rows[i < 0 ? rows.length + i : i] || null;
        },
        onMount(fn) { mounts.push(fn); },
        trackChart(chart) { charts.add(chart); },
        charts,
        emit(type, target, value) { viewer?.interaction?.(type, target, value); },
        drill(comp, value) { viewer?.drill?.(comp, value); },
        mounted() { while (mounts.length) { try { mounts.shift()(); } catch (e) { console.error('[genui] mount', e); } } },
        diagnostics: [],
    };

    return ctx;
}

export function renderNode(node, ctx, depth = 0) {
    if (!node || typeof node !== 'object') return null;
    return CONTAINERS.has(node.type) ? renderContainer(node, ctx, depth) : renderComponent(node, ctx);
}

function spanStyle(span) {
    if (span === undefined || span === null) return {};
    if (typeof span === 'number') return { '--gx-span': span };
    return { '--gx-span': span.lg ?? span.md ?? span.xl ?? span.base ?? 12, '--gx-span-sm': span.sm ?? span.base ?? 12 };
}

/** Width bucket the CSS uses to reflow inside narrow sheets/drawers (container queries). */
function bucket(span, autoCols) {
    const n = typeof span === 'number' ? span : (span?.lg ?? span?.md ?? span?.base ?? (autoCols ? Math.floor(12 / autoCols) : 12));
    return n <= 4 ? 'sm' : n <= 8 ? 'md' : 'lg';
}

function applyStyle(el, style) {
    for (const [k, v] of Object.entries(style)) el.style.setProperty(k, String(v));
}

function renderContainer(node, ctx, depth) {
    const gap = node.gap || 'md';
    const style = spanStyle(node.span);
    const surface = node.style?.surface;
    const kids = (list) => (list || []).map((c) => renderNode(c, ctx, depth + 1)).filter(Boolean);

    if (node.type === 'tabs') {
        const tabs = node.tabs || [];
        const id = node.id || `tabs_${Math.random().toString(36).slice(2, 7)}`;
        const panels = tabs.map((t, i) => h('div', {
            class: 'gx-tabpanel gx-grid', role: 'tabpanel', id: `${id}-p${i}`, 'aria-labelledby': `${id}-t${i}`,
            hidden: i !== 0, dataset: { gap },
        }, kids(t.children)));
        const buttons = tabs.map((t, i) => h('button', {
            type: 'button', role: 'tab', id: `${id}-t${i}`, class: 'gx-tab', 'aria-selected': i === 0 ? 'true' : 'false',
            'aria-controls': `${id}-p${i}`, tabindex: i === 0 ? '0' : '-1',
            onclick: () => select(i),
            onkeydown: (e) => {
                const d = { ArrowRight: 1, ArrowLeft: -1 }[e.key];
                if (d) { e.preventDefault(); const n = (i + (ctx.dir === 'rtl' ? -d : d) + tabs.length) % tabs.length; select(n); buttons[n].focus(); }
            },
        }, t.label));
        function select(n) {
            buttons.forEach((b, j) => { b.setAttribute('aria-selected', j === n ? 'true' : 'false'); b.tabIndex = j === n ? 0 : -1; });
            panels.forEach((p, j) => { p.hidden = j !== n; });
            ctx.charts.forEach((c) => c.resize?.());
            ctx.emit('tab', node.id, t(n));
        }
        const t = (n) => tabs[n]?.label;
        const tabsEl = h('section', { class: ['gx-node gx-tabs', surface && `gx-surface-${surface}`], dataset: { gxId: node.id, span: bucket(node.span) } },
            heading(node),
            h('div', { class: 'gx-tablist', role: 'tablist', 'aria-label': node.title || 'Views' }, buttons),
            panels);
        applyStyle(tabsEl, style);
        return tabsEl;
    }

    const cls = node.type === 'stack'
        ? ['gx-stack', node.direction === 'row' && 'is-row']
        : ['gx-grid'];
    const body = h('div', { class: cls, dataset: { gap, align: node.align || 'stretch' } }, kids(node.children));
    if (node.columns) body.style.setProperty('--gx-auto-span', String(Math.max(1, Math.floor(12 / node.columns))));
    for (const child of body.children) if (!child.dataset.span || child.dataset.span === 'auto') child.dataset.span = node.columns ? bucket(undefined, node.columns) : 'lg';

    if (node.type === 'section' || node.title) {
        const sec = h('section', {
            class: ['gx-node gx-section', depth === 0 && 'is-root', surface && `gx-surface-${surface}`, node.print?.page_break_before && 'gx-break-before'],
            dataset: { gxId: node.id, span: node.span === undefined ? 'auto' : bucket(node.span) },
        }, depth === 0 ? null : heading(node), body);
        applyStyle(sec, style);
        return sec;
    }
    body.classList.add('gx-node');
    body.dataset.span = node.span === undefined ? 'auto' : bucket(node.span);
    applyStyle(body, style);
    if (node.id) body.dataset.gxId = node.id;
    return body;
}

function heading(node) {
    if (!node.title && !node.subtitle) return null;
    return h('header', { class: 'gx-section-head' },
        node.title ? h('h2', { class: 'gx-section-title' }, node.title) : null,
        node.subtitle ? h('p', { class: 'gx-section-sub' }, node.subtitle) : null);
}

export function renderComponent(comp, ctx) {
    const spec = COMPONENTS[comp.type];
    const frame = ctx.frame(comp.data_ref);
    const surface = comp.style?.surface || (PLAIN.has(comp.type) ? 'plain' : 'card');
    const el = h('article', {
        class: ['gx-node gx-c', `gx-c--${comp.type.replace(/_/g, '-')}`, `gx-surface-${surface}`,
            comp.style?.tone && `gx-tone-${comp.style.tone}`, comp.style?.emphasis === 'high' && 'is-emphasis',
            comp.hide_on_mobile && 'gx-hide-sm', comp.print?.hide && 'gx-print-hide',
            comp.print?.page_break_before && 'gx-break-before', comp.print?.keep_together !== false && 'gx-keep'],
        dataset: { gxId: comp.id, gxType: comp.type, span: comp.span === undefined ? 'auto' : bucket(comp.span) },
        'aria-label': comp.a11y?.label || comp.title || null,
        tabindex: '-1',
    });
    applyStyle(el, spanStyle(comp.span));
    if (comp.animation?.order !== undefined) el.style.setProperty('--gx-order', comp.animation.order);

    if (!SELF_TITLED.has(comp.type) && (comp.title || comp.subtitle)) {
        el.append(h('header', { class: 'gx-c-head' },
            comp.title ? h('h3', { class: 'gx-c-title' }, comp.title) : null,
            comp.subtitle ? h('p', { class: 'gx-c-sub' }, comp.subtitle) : null));
    }

    const body = h('div', { class: 'gx-c-body' });
    el.append(body);

    if (!spec) {
        body.append(state('unknown', `This view type (“${comp.type}”) is not available in this version.`));
        ctx.diagnostics.push({ component: comp.id, level: 'error', message: `unknown component ${comp.type}` });
        return el;
    }
    if (comp.data_ref && frame?.meta?.error) {
        body.append(state('error', frame.meta.error_code === 'forbidden'
            ? 'You do not have access to the data behind this view.'
            : `The data for this view could not be loaded: ${frame.meta.error}`));
        ctx.diagnostics.push({ component: comp.id, level: 'error', message: String(frame.meta.error).slice(0, 280) });
        return el;
    }
    if (comp.data_ref && !frame) {
        body.append(state('error', 'The data for this view is missing.'));
        return el;
    }
    if (frame && (frame.rows || []).length === 0 && !spec.allowEmpty) {
        body.append(state('empty', comp.empty_text || 'No records match this view.'));
        return el;
    }

    try {
        const out = spec.render(comp.props || {}, frame, ctx, comp);
        if (out) body.append(out);
    } catch (e) {
        console.error('[genui]', comp.id, e);
        body.textContent = '';
        body.append(state('error', 'This view could not be drawn.'));
        ctx.diagnostics.push({ component: comp.id, level: 'error', message: String(e?.message || e).slice(0, 280) });
    }

    if (frame?.meta?.provenance === 'ai_supplied') {
        el.append(h('p', { class: 'gx-prov' }, icon('triangle-exclamation'),
            ctx.locale === 'ar' ? 'أرقام قدّمها المساعد، وليست من سجلات الشركة' : 'Figures supplied by the AI, not from company records'));
    }
    if (frame?.meta?.truncated) {
        el.append(h('p', { class: 'gx-prov is-quiet' }, `Showing the first ${frame.rows.length} of ${frame.meta.total_rows ?? 'more'} rows`));
    }
    return el;
}

function state(kind, text) {
    const ic = { empty: 'inbox', error: 'circle-exclamation', unknown: 'puzzle-piece' }[kind];
    return h('div', { class: `gx-state is-${kind}`, role: kind === 'error' ? 'alert' : null }, icon(ic), h('p', {}, text));
}

export function renderReport(payload, ctx) {
    const def = payload.definition || {};
    const root = def.layout || { type: 'grid', children: def.components || [] };
    const tree = renderNode({ ...root, type: root.type === 'tabs' ? 'tabs' : 'section' }, ctx, 0);
    const wrap = h('div', { class: 'gx-report', dir: ctx.dir, lang: ctx.locale, dataset: { density: def.presentation?.density || 'balanced', motion: ctx.motion } }, tree);
    return wrap;
}
