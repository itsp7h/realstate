// Slide-only components. Text sizes are px on the 1920-wide canvas and must
// match App\GenUI\Presentation\SlideLayoutValidator::TEXT_SIZES (the server
// checks text fits its frame with the same numbers).
import { h, icon } from '../dom.js';

export const TEXT_SIZES = { xs: 22, s: 28, m: 34, l: 44, xl: 60, display: 92 };

const SVG = 'http://www.w3.org/2000/svg';
const s = (tag, attrs = {}) => { const el = document.createElementNS(SVG, tag); for (const [k, v] of Object.entries(attrs)) if (v !== null && v !== undefined) el.setAttribute(k, String(v)); return el; };

export default {
    presentation_title: {
        render: (p) => h('div', { class: ['gx-s-title', p.align === 'center' && 'is-center'] },
            p.eyebrow ? h('p', { class: 'gx-s-title-kicker' }, p.eyebrow) : null,
            h('h1', { class: 'gx-s-title-text' }, p.title),
            p.subtitle ? h('p', { class: 'gx-s-title-sub' }, p.subtitle) : null,
            h('span', { class: 'gx-s-rule', 'aria-hidden': 'true' }),
            (p.presenter || p.date_label) ? h('p', { class: 'gx-s-title-meta' },
                p.presenter ? h('span', {}, p.presenter) : null, p.date_label ? h('span', {}, p.date_label) : null) : null),
    },

    section_intro: {
        render: (p) => h('div', { class: 'gx-s-section' },
            p.number ? h('span', { class: 'gx-s-section-num' }, p.number) : null,
            h('h2', { class: 'gx-s-section-title' }, p.title),
            p.subtitle ? h('p', { class: 'gx-s-section-sub' }, p.subtitle) : null),
    },

    agenda: {
        // An agenda is a real sequence, so it is numbered.
        render: (p) => h('ol', { class: 'gx-s-agenda' }, (p.items || []).map((it, i) => h('li', { class: i + 1 === p.current ? 'is-current' : (p.current && i + 1 < p.current ? 'is-done' : null) },
            h('span', { class: 'gx-s-agenda-n' }, String(i + 1).padStart(2, '0')),
            h('span', { class: 'gx-s-agenda-text' }, h('span', {}, it.label), it.detail ? h('span', { class: 'gx-s-agenda-detail' }, it.detail) : null)))),
    },

    text_block: {
        render: (p) => h('div', {
            class: ['gx-s-text', `is-${p.weight || 'regular'}`, `is-${p.font || 'body'}`, p.tone && p.tone !== 'neutral' && `gx-tone-${p.tone} is-toned`],
            style: { fontSize: `${TEXT_SIZES[p.size || 'm']}px`, textAlign: p.align || 'start', justifyContent: { top: 'flex-start', middle: 'center', bottom: 'flex-end' }[p.valign || 'top'] },
        }, String(p.text || '').split(/\n{2,}/).map((para) => h('p', {}, para))),
    },

    shape: {
        render: (p) => {
            const svg = s('svg', { class: `gx-s-shape is-fill-${p.fill || 'surface'} is-stroke-${p.stroke || 'none'}`, viewBox: '0 0 100 100', preserveAspectRatio: 'none', 'aria-hidden': p.label ? null : 'true' });
            svg.style.opacity = p.opacity ?? 1;
            if (p.rotation) svg.style.transform = `rotate(${p.rotation}deg)`;
            const sw = p.stroke_width ?? 2;
            const common = { 'vector-effect': 'non-scaling-stroke', 'stroke-width': p.stroke && p.stroke !== 'none' ? sw : 0 };
            const shapes = {
                rect: () => s('rect', { x: 0, y: 0, width: 100, height: 100, ...common }),
                rounded: () => s('rect', { x: 0, y: 0, width: 100, height: 100, rx: 8, ry: 8, ...common }),
                ellipse: () => s('ellipse', { cx: 50, cy: 50, rx: 50, ry: 50, ...common }),
                line: () => s('line', { x1: 0, y1: 50, x2: 100, y2: 50, ...common, 'stroke-width': sw || 2, class: 'is-line' }),
                arrow: () => s('path', { d: 'M0,40 H70 V20 L100,50 L70,80 V60 H0 Z', ...common }),
                chevron: () => s('path', { d: 'M0,0 H75 L100,50 L75,100 H0 L25,50 Z', ...common }),
                triangle: () => s('path', { d: 'M50,0 L100,100 L0,100 Z', ...common }),
            };
            svg.append((shapes[p.shape] || shapes.rect)());
            const wrap = h('div', { class: 'gx-s-shape-wrap' }, svg);
            if (p.label) wrap.append(h('span', { class: 'gx-s-shape-label' }, p.label));
            return wrap;
        },
    },

    // Drawn by the slide renderer (needs both endpoints' frames); this is a placeholder node.
    connector: { render: () => h('span', { class: 'gx-s-connector-anchor', 'aria-hidden': 'true' }) },

    icon: {
        render: (p) => h('div', { class: ['gx-s-icon', p.badge && 'is-badge', `gx-tone-${p.tone || 'accent'}`] }, icon(p.name)),
    },

    source_note: {
        allowEmpty: true,
        render: (p, f, ctx) => {
            const names = (p.bindings || []).map((b) => ctx.data[b]?.meta?.title || ctx.def.data?.[b]?.title || b);
            return h('p', { class: 'gx-s-source' }, p.text || '', names.length ? `${p.text ? ' ' : ''}Source: ${names.join('; ')}.` : '');
        },
    },
};

/** Connector geometry between two element frames (canvas px). Returns an SVG <g>. */
export function drawConnector(el, frames, W, H) {
    const a = frames[el.props?.from], b = frames[el.props?.to];
    if (!a || !b) return null;
    const ca = { x: (a.x + a.w / 2) * W, y: (a.y + a.h / 2) * H };
    const cb = { x: (b.x + b.w / 2) * W, y: (b.y + b.h / 2) * H };
    // Leave from the edge facing the other element.
    const edge = (f, toward) => {
        const c = { x: (f.x + f.w / 2) * W, y: (f.y + f.h / 2) * H };
        const dx = toward.x - c.x, dy = toward.y - c.y;
        const hw = (f.w * W) / 2, hh = (f.h * H) / 2;
        const k = Math.min(hw / Math.abs(dx || 1e-6), hh / Math.abs(dy || 1e-6));
        return { x: c.x + dx * k, y: c.y + dy * k };
    };
    const p1 = edge(a, cb), p2 = edge(b, ca);
    const d = el.props.route === 'elbow'
        ? `M${p1.x},${p1.y} H${(p1.x + p2.x) / 2} V${p2.y} H${p2.x}`
        : `M${p1.x},${p1.y} L${p2.x},${p2.y}`;
    const g = s('g', { class: `gx-s-connector gx-tone-${el.props.tone || 'neutral'}` });
    const arrow = el.props.arrow || 'end';
    g.append(s('path', { d, 'marker-end': arrow !== 'none' ? 'url(#gx-arrow)' : null, 'marker-start': arrow === 'both' ? 'url(#gx-arrow-start)' : null }));
    if (el.props.label) {
        const t = s('text', { x: (p1.x + p2.x) / 2, y: (p1.y + p2.y) / 2 - 12, 'text-anchor': 'middle' });
        t.textContent = el.props.label;
        g.append(t);
    }
    return g;
}

export function arrowDefs() {
    const defs = s('defs');
    for (const [id, orient] of [['gx-arrow', 'auto'], ['gx-arrow-start', 'auto-start-reverse']]) {
        const m = s('marker', { id, viewBox: '0 0 10 10', refX: 9, refY: 5, markerWidth: 9, markerHeight: 9, orient });
        m.append(s('path', { d: 'M0,0 L10,5 L0,10 z', class: 'gx-s-arrowhead' }));
        defs.append(m);
    }
    return defs;
}
