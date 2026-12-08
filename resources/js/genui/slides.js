// Renders one slide of a deck (UPD) onto a fixed logical canvas (1920 wide).
// The same element nodes as reports go through renderComponent; slide-only
// layout (frames, layers, connectors, backgrounds, footer) lives here.
import { h } from './dom.js';
import { renderComponent } from './render.js';
import { drawConnector, arrowDefs } from './components/slide.js';

export const CANVAS_W = 1920;
const RATIOS = { '16:9': 9 / 16, '4:3': 3 / 4, '16:10': 10 / 16, '1:1': 1 };

export function canvasSize(def) {
    const r = RATIOS[def?.settings?.aspect_ratio || '16:9'] || RATIOS['16:9'];
    return { W: CANVAS_W, H: Math.round(CANVAS_W * r) };
}

export function renderSlide(slide, ctx, { index = 0, total = 1, thumb = false } = {}) {
    const { W, H } = canvasSize(ctx.def);
    const bg = slide.background?.style || (slide.role === 'opening' || slide.role === 'section' ? 'inverse' : 'plain');
    const el = h('section', {
        class: ['gx-slide', `is-bg-${bg}`, `is-role-${slide.role || 'content'}`, thumb && 'is-thumb', slide.background?.overlay && `has-overlay-${slide.background.overlay}`],
        style: { width: `${W}px`, height: `${H}px` },
        dataset: { slideId: slide.id, density: ctx.def.design?.density || ctx.def.design?.visual_density || 'balanced' },
        'aria-roledescription': 'slide',
        'aria-label': `${slide.title || `Slide ${index + 1}`} (${index + 1} of ${total})`,
    });
    if (bg === 'image' && slide.background?.image) {
        el.append(h('img', { class: 'gx-slide-bgimg', alt: '', src: `/genui/assets/${encodeURIComponent(slide.background.image)}` }));
    }

    const elements = slide.elements || [];
    const frames = {};
    const grid = slide.layout?.type === 'grid';
    const layer = h('div', { class: ['gx-slide-layer', grid && 'is-grid'], style: grid ? {
        gridTemplateColumns: `repeat(${slide.layout.columns || 12}, minmax(0, 1fr))`,
        gridTemplateRows: `repeat(${slide.layout.rows || 6}, minmax(0, 1fr))`,
    } : null });

    for (const e of elements) {
        if (e.type === 'connector') continue;
        const node = renderComponent(e, ctx);
        node.classList.add('gx-el');
        if (grid && e.area) {
            node.style.gridColumn = `${e.area.col} / span ${e.area.col_span || 1}`;
            node.style.gridRow = `${e.area.row} / span ${e.area.row_span || 1}`;
        } else if (e.frame) {
            frames[e.id] = e.frame;
            Object.assign(node.style, {
                position: 'absolute',
                left: `${e.frame.x * 100}%`, top: `${e.frame.y * 100}%`,
                width: `${e.frame.w * 100}%`, height: `${e.frame.h * 100}%`,
            });
        }
        if (e.z !== undefined) node.style.zIndex = String(e.z);
        layer.append(node);
    }
    el.append(layer);

    const connectors = elements.filter((e) => e.type === 'connector');
    if (connectors.length) {
        const svg = document.createElementNS('http://www.w3.org/2000/svg', 'svg');
        svg.setAttribute('class', 'gx-slide-connectors');
        svg.setAttribute('viewBox', `0 0 ${W} ${H}`);
        svg.append(arrowDefs());
        for (const c of connectors) { const g = drawConnector(c, frames, W, H); if (g) svg.append(g); }
        el.append(svg);
    }

    if (slide.role !== 'opening') {
        const org = ctx.payload.branding?.organization;
        el.append(h('footer', { class: 'gx-slide-foot' },
            h('span', { class: 'gx-slide-src' }, slide.source || ''),
            h('span', { class: 'gx-slide-org' }, ctx.def.design?.branding === 'none' ? '' : (org || '')),
            h('span', { class: 'gx-slide-num' }, String(index + 1))));
    }
    return el;
}
