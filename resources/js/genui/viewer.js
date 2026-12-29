// The presentation surface: one sheet per open report, rising over the app —
// or, on a report's own browser tab ("page" mode), filling that tab.
// Holds the masthead (with read-only labels for the filters the assistant set), toolbar and report body, and answers every
// display event the AI can send (update, highlight, filters, resize…).

import { h, icon, clear, reducedMotion } from './dom.js';
import { api, routes } from './api.js';
import { createContext, renderReport } from './render.js';
import { openDrill } from './drill.js';
import { DeckView } from './deck.js';
import { expandForPrint } from './printdef.js';
import { paginate, SHEET } from './paginate.js';

const EXPORT_LABELS = {
    pdf: ['file-pdf', 'PDF document (A4)'],
    data_csv: ['table', 'Data (CSV)'],
    pptx: ['file-powerpoint', 'PowerPoint (PPTX)'],
    speaker_notes_docx: ['file-word', 'Speaker notes (Word)'],
    speaker_notes_md: ['file-lines', 'Speaker notes (Markdown)'],
    speaker_notes_txt: ['file-lines', 'Speaker notes (text)'],
    narration_script: ['microphone', 'Narration script'],
    subtitles_vtt: ['closed-captioning', 'Subtitles (WebVTT)'],
    subtitles_srt: ['closed-captioning', 'Subtitles (SRT)'],
    transcript: ['file-lines', 'Transcript'],
    package_zip: ['file-zipper', 'Complete package (ZIP)'],
};
/** Menu label + icon per export format; a deck's PDF is its slides. */
function exportLabels(kind) {
    return kind === 'deck' ? { ...EXPORT_LABELS, pdf: ['file-pdf', 'Slides (PDF)'] } : EXPORT_LABELS;
}

const STORE = 'genui.presentations';

export class Viewer {
    constructor(runtime, { page = null } = {}) {
        this.runtime = runtime;
        this.page = page; // document id this tab was opened for, or null on an ordinary app page
        this.open = new Map(); // document_id → Presentation
        this.dock = null;
        this.interactions = [];
    }

    // ── event entry points (return diagnostics; throw to report failure) ──
    async present(ev, { restoring = false } = {}) {
        const id = ev.document_id;
        let p = this.open.get(id);
        if (!p) {
            p = new Presentation(this, id);
            this.open.set(id, p);
        }
        const opts = ev.payload || {};
        await p.load(ev.version, { mode: this.page === id ? 'page' : opts.mode, view: opts.view, animate: !restoring, size: opts.size, filters: opts.filters, snapshot: opts.snapshot });
        this.focusOnly(p);
        this.persist();
        return p.diagnostics();
    }

    async update(ev) {
        const p = this.open.get(ev.document_id);
        if (!p) return [];
        await p.load(ev.version, { keepState: true, touched: ev.payload?.touched });
        this.persist();
        return p.diagnostics();
    }

    async handle(ev) {
        const p = this.open.get(ev.document_id);
        switch (ev.type) {
            case 'present': return this.present(ev);
            case 'update': return this.update(ev);
            case 'close': if (p) p.close(); return [];
            case 'compare': return this.compare(ev);
            case 'slideshow': {
                const deck = p || await this.present({ ...ev, payload: { view: 'slides' } }).then(() => this.open.get(ev.document_id));
                if (!deck.deck) throw new Error('That document is not a presentation.');
                await deck.deck.control(ev.payload || {});
                this.persist();
                return deck.diagnostics();
            }
        }
        if (!p) throw new Error('That report is not open on this display.');
        const pl = ev.payload || {};
        switch (ev.type) {
            case 'highlight': pl.action === 'clear_highlight' ? p.clearHighlight() : p.highlight(pl.component_id, pl.message); break;
            case 'focus': p.highlight(pl.component_id, pl.message, true); break;
            case 'filters': await p.setFilters(pl.filters || {}, true); break;
            case 'resize': pl.size === 'minimized' ? p.minimize() : p.setSize(pl.size || 'standard'); break;
            case 'view': await p.setView(pl.view); break;
            case 'theme': p.setTheme(pl.theme); break;
            case 'refresh': await p.refreshData(); break;
            default: throw new Error(`Unsupported display action "${ev.type}".`);
        }
        this.persist();
        return p.diagnostics();
    }

    async compare(ev) {
        const left = this.open.get(ev.document_id) || await this.present({ ...ev, payload: {} }).then(() => this.open.get(ev.document_id));
        await left.compareWith(ev.payload.with, ev.payload.with_version);
        return left.diagnostics();
    }

    focusOnly(active) {
        for (const p of this.open.values()) if (p !== active && !p.minimized) p.minimize();
        active.restore();
    }

    closed(p) {
        this.open.delete(p.id);
        this.persist();
        this.renderDock();
        if (![...this.open.values()].some((x) => !x.minimized)) document.documentElement.classList.remove('gx-locked');
    }

    interaction(type, target, value) {
        this.interactions.push({ type, target: target ?? null, value: value === undefined || value === null ? null : String(value).slice(0, 200), at: new Date().toISOString() });
        this.interactions = this.interactions.slice(-20);
    }

    drill(p, comp, value) { return openDrill(p, comp, value); }

    /** What the AI may see about this tab (§ display context). */
    context() {
        return {
            presentations: [...this.open.values()].map((p) => p.contextEntry()).slice(0, 8),
            interactions: this.interactions.slice(-10),
            page: location.pathname.slice(0, 200),
        };
    }

    persist() {
        if (this.page) return; // a report tab reopens from its own address, not from saved state
        try {
            sessionStorage.setItem(STORE, JSON.stringify([...this.open.values()].map((p) => ({
                document_id: p.id, version: p.version, view: p.view, size: p.size, minimized: p.minimized, filters: p.filters, snapshot: p.snapshotId || null,
            }))));
        } catch { /* storage full or disabled */ }
    }

    /** Re-open what was on screen before a full-page navigation, without the entrance. */
    async restore() {
        let saved = [];
        try { saved = JSON.parse(sessionStorage.getItem(STORE) || '[]'); } catch { saved = []; }
        for (const s of saved) {
            try {
                const p = new Presentation(this, s.document_id);
                this.open.set(s.document_id, p);
                await p.load(s.version, { animate: false, view: s.view, size: s.size, filters: s.filters, snapshot: s.snapshot || null });
                if (s.minimized) p.minimize();
            } catch {
                this.open.delete(s.document_id);
            }
        }
        this.persist();
    }

    renderDock() {
        const mins = [...this.open.values()].filter((p) => p.minimized);
        if (!mins.length) { this.dock?.remove(); this.dock = null; return; }
        if (!this.dock) { this.dock = h('div', { class: 'gx-dock', role: 'region', 'aria-label': 'Minimised reports' }); document.body.append(this.dock); }
        clear(this.dock).append(...mins.map((p) => h('button', { type: 'button', class: 'gx-dock-item', onclick: () => this.focusOnly(p) },
            icon(p.kind === 'deck' ? 'person-chalkboard' : 'chart-column'), h('span', {}, p.title || 'Report'))));
    }

    epochs(epochs) {
        for (const p of this.open.values()) p.checkLive(epochs);
    }

    eventsSettled() { this.renderDock(); }
}

class Presentation {
    constructor(viewer, id) {
        this.viewer = viewer;
        this.id = id;
        this.version = null;
        this.view = 'live';
        this.size = 'standard';
        this.mode = 'modal';
        this.minimized = false;
        this.filters = {};
        this.payload = null;
        this.ctx = null;
        this.el = null;
    }

    get title() { return this.payload?.document?.title || this.payload?.definition?.meta?.title; }
    get kind() { return this.payload?.document?.kind || 'report'; }

    async load(version, { mode, view, animate = true, keepState = false, size, filters, snapshot } = {}) {
        const scroll = keepState ? this.body?.scrollTop : 0;
        // A snapshot reopens a version exactly as it was first shown; an update returns to live figures.
        this.snapshotId = keepState ? null : (snapshot || null);
        const payload = await api('GET', routes.render(this.id, version, this.snapshotId));
        this.payload = payload;
        this.version = payload.version;
        const pres = payload.definition?.presentation || {};
        if (!keepState) {
            this.mode = this.viewer.page === this.id ? 'page' : (mode || pres.mode || 'modal');
            this.size = size || pres.size || 'standard';
            this.view = payload.document?.kind === 'deck'
                ? (view === 'player' ? 'player' : 'slides')
                : (view === 'a4' ? 'a4' : 'live');
            this.theme = pres.theme || 'adaptive';
        }
        if (filters && Object.keys(filters).length) this.filters = filters;
        this.initFilterDefaults();

        this.build(animate && !reducedMotion());
        // Saved figures are shown as they were; filters would re-query today's records.
        if (!payload.as_shown && Object.keys(this.activeOverrides()).length) await this.refreshData(false);
        else this.renderBody();
        if (keepState && this.body) this.body.scrollTop = scroll;
        this.liveEpochs = pickEpochs(payload.epochs, payload.depends_on);
    }

    initFilterDefaults() {
        for (const f of this.payload.definition?.filters || []) {
            if (!(f.id in this.filters) && f.default !== undefined) this.filters[f.id] = f.default;
        }
    }

    // ── chrome ───────────────────────────────────────────────────────────
    build(animate) {
        const def = this.payload.definition || {};
        const meta = def.meta || {};
        const fresh = !this.el;
        if (fresh) {
            this.el = h('div', { class: 'gx-overlay', dataset: { gxDoc: this.id } });
            this.el.addEventListener('mousedown', (e) => { if (e.target === this.el && this.mode !== 'fullscreen' && this.mode !== 'page') this.minimize(); });
            this.el.addEventListener('keydown', (e) => this.onKey(e));
            document.body.append(this.el);
        }
        this.el.dataset.mode = this.mode;
        this.el.dataset.size = this.size;
        this.el.dataset.view = this.view;
        this.applyTheme();
        this.el.classList.toggle('is-entering', fresh && animate);
        this.el.hidden = false;

        const titleId = `gx-t-${this.id}`;
        this.masthead = h('header', { class: 'gx-mast' },
            h('div', { class: 'gx-mast-text' },
                h('h1', { class: 'gx-mast-title', id: titleId }, meta.title || 'Report'),
                meta.subtitle ? h('p', { class: 'gx-mast-sub' }, meta.subtitle) : null,
                h('div', { class: 'gx-mast-chips' },
                    meta.period_label ? h('span', { class: 'gx-chip' }, icon('calendar'), meta.period_label) : null,
                    ...this.filterChips(def.filters || [], meta),
                    this.provenanceChip(),
                    meta.confidentiality && meta.confidentiality !== 'internal' ? h('span', { class: 'gx-chip is-conf' }, icon('lock'), cap(meta.confidentiality)) : null,
                    h('span', { class: 'gx-chip is-quiet', title: 'Version' }, `v${this.version}`))),
            this.toolbar(),
            h('span', { class: 'gx-mast-rule', 'aria-hidden': 'true' }));

        this.body = h('div', { class: 'gx-body', tabindex: '-1' });
        this.sheet = h('section', {
            class: 'gx-sheet', role: 'dialog', 'aria-modal': this.mode === 'drawer' ? 'false' : 'true', 'aria-labelledby': titleId,
            dir: (meta.locale || meta.language) === 'ar' ? 'rtl' : 'ltr',
        }, this.masthead, this.body);
        clear(this.el).append(this.sheet);

        document.documentElement.classList.toggle('gx-locked', this.mode !== 'drawer');
        if (fresh) {
            this.returnFocus = document.activeElement;
            requestAnimationFrame(() => this.sheet.querySelector('.gx-mast-title')?.focus?.());
            this.masthead.querySelector('.gx-mast-title').tabIndex = -1;
            if (animate) setTimeout(() => this.el?.classList.remove('is-entering'), 1200);
        }
    }

    provenanceChip() {
        const live = this.payload.live;
        const at = new Date(this.payload.resolved_at);
        if (this.payload.as_shown) {
            const day = Number.isNaN(at.getTime()) ? '' : at.toLocaleString('en-GB', { day: 'numeric', month: 'short', year: 'numeric', hour: '2-digit', minute: '2-digit', hour12: false });
            this.provEl = h('span', { class: 'gx-chip is-conf', title: 'This version with the figures it showed the first time it was opened' },
                icon('clock-rotate-left'), `As shown on ${day}`);
            return this.provEl;
        }
        const time = Number.isNaN(at.getTime()) ? '' : at.toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' });
        this.provEl = h('span', { class: ['gx-chip', live && 'is-live'], title: live ? 'Updates when the underlying records change' : 'Figures frozen at the time shown' },
            live ? h('span', { class: 'gx-live-dot', 'aria-hidden': 'true' }) : icon('camera'),
            live ? `Live, updated ${time}` : `Snapshot, ${time}`);
        return this.provEl;
    }

    toolbar() {
        const btn = (ic, label, fn, extra = {}) => h('button', { type: 'button', class: 'gx-tool', title: label, 'aria-label': label, onclick: fn, ...extra }, icon(ic));
        // On its own tab the report already fills the window: no enlarge or minimise, and close closes the tab.
        const page = this.mode === 'page';
        if (this.kind === 'deck') {
            return h('div', { class: 'gx-tools', role: 'toolbar', 'aria-label': 'Presentation actions' },
                h('button', { type: 'button', class: 'gx-present-btn', onclick: () => this.setView('player') }, icon('play'), 'Present'),
                this.exportControl(),
                page ? null : btn(this.size === 'full' ? 'compress' : 'expand', this.size === 'full' ? 'Exit full screen' : 'Enlarge', () => this.setSize(this.size === 'full' ? 'standard' : 'full')),
                page ? null : btn('window-minimize', 'Minimise', () => this.minimize()),
                btn('xmark', page ? 'Close tab' : 'Close presentation', () => this.close(), { class: 'gx-tool is-close' }));
        }
        const sizeIc = { standard: 'expand', large: 'up-right-and-down-left-from-center', full: 'compress' }[this.size] || 'expand';
        return h('div', { class: 'gx-tools', role: 'toolbar', 'aria-label': 'Report actions' },
            h('div', { class: 'gx-seg', role: 'group', 'aria-label': 'View' },
                h('button', { type: 'button', class: 'gx-seg-btn', 'aria-pressed': this.view === 'live' ? 'true' : 'false', onclick: () => this.setView('live') }, 'Interactive'),
                h('button', { type: 'button', class: 'gx-seg-btn', 'aria-pressed': this.view === 'a4' ? 'true' : 'false', onclick: () => this.setView('a4') }, 'A4 pages')),
            this.payload?.as_shown
                ? btn('rotate-right', 'Show today’s figures', () => this.showToday())
                : btn('rotate-right', 'Refresh data', () => this.refreshData()),
            this.exportControl(),
            btn('print', 'Print', () => this.print()),
            page ? null : btn(sizeIc, this.size === 'full' ? 'Exit full screen' : 'Enlarge', () => this.setSize(this.size === 'full' ? 'standard' : this.size === 'standard' ? 'large' : 'full')),
            page ? null : btn('window-minimize', 'Minimise', () => this.minimize()),
            btn('xmark', page ? 'Close tab' : 'Close report', () => this.close(), { class: 'gx-tool is-close' }));
    }

    exportControl() {
        const formats = this.payload.export_formats || [];
        if (!formats.length) return null;
        const labels = exportLabels(this.kind);
        const menu = h('div', { class: 'gx-menu', role: 'menu', hidden: true },
            formats.map((f) => h('button', { type: 'button', role: 'menuitem', class: 'gx-menu-item', onclick: () => { menu.hidden = true; this.exportAs(f); } },
                icon(labels[f]?.[0] || 'download'), labels[f]?.[1] || f)));
        const trigger = h('button', { type: 'button', class: 'gx-tool', title: 'Download', 'aria-label': 'Download', 'aria-haspopup': 'menu', 'aria-expanded': 'false',
            onclick: () => { menu.hidden = !menu.hidden; trigger.setAttribute('aria-expanded', String(!menu.hidden)); if (!menu.hidden) menu.querySelector('button')?.focus(); } }, icon('download'));
        menu.addEventListener('keydown', (e) => { if (e.key === 'Escape') { e.stopPropagation(); menu.hidden = true; trigger.focus(); } });
        return h('span', { class: 'gx-menu-wrap' }, trigger, menu);
    }

    async exportAs(format) {
        const toast = this.toast(`Preparing ${(exportLabels(this.kind)[format]?.[1] || format).replace(/ \(.*\)$/, '').toLowerCase()}…`, 'busy');
        try {
            let { export: ex } = await api('POST', routes.exports(this.id), { format, version: this.version, ...(this.snapshotId ? { snapshot: this.snapshotId } : {}) });
            for (let i = 0; i < 90 && ['queued', 'running'].includes(ex.status); i++) {
                await new Promise((r) => setTimeout(r, 1500));
                ({ export: ex } = await api('GET', routes.exportStatus(ex.export_id)));
                toast.update(ex.stage ? `${ex.stage}…` : 'Working…');
            }
            if (ex.status !== 'done') throw new Error(ex.error || 'The export did not finish.');
            toast.done('Download ready', ex.download_url);
            window.location.assign(ex.download_url);
            this.viewer.interaction('export', null, format);
        } catch (e) {
            toast.fail(e.body?.message || e.message || 'The export failed.');
        }
    }

    toast(text, state) {
        this.sheet.querySelector('.gx-toast')?.remove();
        const label = h('span', {}, text);
        const el = h('div', { class: `gx-toast is-${state}`, role: 'status', 'aria-live': 'polite' }, icon(state === 'busy' ? 'spinner fa-spin' : 'circle-info'), label);
        this.sheet.append(el);
        return {
            update: (t) => { label.textContent = t; },
            done: (t, href) => { el.className = 'gx-toast is-done'; el.replaceChildren(icon('circle-check'), h('a', { href }, t)); setTimeout(() => el.remove(), 6000); },
            fail: (t) => { el.className = 'gx-toast is-failed'; el.replaceChildren(icon('circle-exclamation'), h('span', {}, t),
                h('button', { type: 'button', class: 'gx-link', onclick: () => el.remove() }, 'Dismiss')); },
        };
    }

    /**
     * The report is driven from the chat: the assistant sets filters (genui_display_control
     * "filters" or a new version), so the viewer shows what is applied but offers no controls.
     */
    filterChips(filters, meta) {
        const locale = (meta.locale || meta.language) === 'ar' ? 'ar' : 'en-GB';
        const day = (d) => {
            const t = Date.parse(`${d}T00:00:00Z`);
            return Number.isNaN(t) ? String(d) : new Date(t).toLocaleDateString(locale, { day: 'numeric', month: 'short', year: 'numeric', timeZone: 'UTC' });
        };
        const chips = [];
        for (const f of filters) {
            const v = this.filters[f.id];
            if (v === undefined || v === null || v === '' || v === false || (Array.isArray(v) && v.every((x) => !x))) continue;
            const label = f.label || cap(f.id.replace(/_/g, ' '));
            let text;
            if (f.type === 'date_range') {
                const [a, b] = v;
                text = a && b ? `${day(a)} – ${day(b)}` : a ? `from ${day(a)}` : `until ${day(b)}`;
            } else if (f.type === 'toggle') {
                text = null;
            } else {
                const opt = (f.options || []).find((o) => String(o.value) === String(v));
                text = opt?.label ?? (Array.isArray(v) ? v.join(', ') : String(v));
            }
            chips.push(h('span', { class: 'gx-chip', title: 'Set by the assistant. Ask in the chat to change it.' }, icon('filter'), text ? `${label}: ${text}` : label));
        }
        return chips;
    }

    // ── body ─────────────────────────────────────────────────────────────
    renderBody() {
        this.disposeCharts();
        this.a4Resize && window.removeEventListener('resize', this.a4Resize);
        this.ctx = createContext(this.payload, {
            interaction: (t, target, v) => this.viewer.interaction(t, target, v),
            drill: (comp, value) => this.viewer.drill(this, comp, value),
            presentation: this,
        });
        if (this.kind === 'deck') {
            this.deck ??= new DeckView(this);
            clear(this.body).append(this.deck.studio());
            if (this.view === 'player') this.deck.play();
            return;
        }
        if (this.view === 'a4') {
            this.renderPages();
        } else {
            clear(this.body).append(renderReport(this.payload, this.ctx));
        }
        this.ctx.mounted();
        if (this.payload.definition?.presentation?.initial_focus) {
            setTimeout(() => this.highlight(this.payload.definition.presentation.initial_focus, null, true), 600);
        }
    }

    /**
     * A4 pages: the printable form of the report (every tab laid out, tables with
     * all their rows), set on white sheets with a running footer, exactly as it prints.
     */
    renderPages() {
        const def = this.payload.definition || {};
        const meta = def.meta || {};
        const ctx = this.ctx;
        ctx.paged = true;
        ctx.motion = 'none';
        const printable = { ...this.payload, definition: expandForPrint(def, def.print || {}) };
        const report = renderReport(printable, ctx);

        const pages = h('div', { class: 'gx-a4-pages' });
        const measure = h('div', { class: 'gx-a4-page gx-a4-measure', 'aria-hidden': 'true' }, report);
        const stage = h('div', { class: 'gx-a4-stage', role: 'document', 'aria-label': `${meta.title || 'Report'}, A4 pages` }, pages, measure);
        clear(this.body).append(stage);
        report.style.padding = '0';

        const sheets = paginate(report, () => {
            const content = h('div', { class: 'gx-a4-content', dir: ctx.dir, lang: ctx.locale });
            const foot = h('footer', { class: 'gx-a4-foot', dir: ctx.dir });
            const el = h('section', { class: 'gx-a4-page' }, content, foot);
            pages.append(el);
            return { el, content, foot };
        }, { lead: [this.titleBlock(meta, ctx)] });
        measure.remove();

        const total = sheets.length;
        const ar = ctx.locale === 'ar';
        sheets.forEach((s, i) => {
            s.el.setAttribute('aria-label', ar ? `صفحة ${i + 1} من ${total}` : `Page ${i + 1} of ${total}`);
            s.foot.append(h('span', { class: 'gx-a4-foot-title' }, meta.title || 'Report'),
                h('span', { class: 'gx-a4-foot-page' }, ar ? `صفحة ${i + 1} من ${total}` : `Page ${i + 1} of ${total}`));
        });

        // Narrow windows see the whole sheet, scaled; the layout itself never changes.
        const fit = () => {
            const room = stage.clientWidth - 24;
            const k = Math.min(1, room / (SHEET.width * 96 / 25.4));
            pages.style.zoom = k < 1 ? String(Math.max(0.3, k)) : '';
        };
        fit();
        this.a4Resize = fit;
        window.addEventListener('resize', fit);
    }

    /** Page one opens with the title, as the printed document does. */
    titleBlock(meta, ctx) {
        const asOf = this.payload.data_as_of || this.payload.resolved_at;
        const ar = ctx.locale === 'ar';
        const facts = [
            meta.period_label ? meta.period_label : null,
            asOf ? `${ar ? 'الأرقام حتى' : 'Figures as of'} ${ctx.fmt.date(asOf, true)}` : null,
        ].filter(Boolean);
        return h('header', { class: 'gx-a4-title', dir: ctx.dir },
            h('h1', {}, meta.title || (ar ? 'تقرير' : 'Report')),
            meta.subtitle ? h('p', { class: 'gx-a4-title-sub' }, meta.subtitle) : null,
            facts.length ? h('p', { class: 'gx-a4-title-facts' }, facts.map((f) => h('span', {}, f))) : null,
            h('span', { class: 'gx-a4-title-rule', 'aria-hidden': 'true' }));
    }

    diagnostics() { return this.ctx?.diagnostics || []; }

    disposeCharts() {
        this.deck?.dispose();
        this.ctx?.charts.forEach((c) => { try { c.dispose?.(); } catch { /* gone */ } });
    }

    activeOverrides() {
        const out = {};
        for (const f of this.payload.definition?.filters || []) {
            const v = this.filters[f.id];
            if (v === undefined || v === null || v === '' || (Array.isArray(v) && v.every((x) => !x))) continue;
            const params = f.type === 'date_range' ? String(f.param).split(',').map((s) => s.trim()) : [f.param];
            for (const b of f.targets || []) {
                out[b] ??= {};
                if (f.type === 'date_range') { if (v[0]) out[b][params[0]] = v[0]; if (v[1] && params[1]) out[b][params[1]] = v[1]; }
                else out[b][params[0]] = Array.isArray(v) ? v.join(',') : (typeof v === 'boolean' ? (v ? 1 : 0) : v);
            }
        }
        return out;
    }

    async setFilters(filters, fromAI = false) {
        this.filters = { ...filters };
        if (fromAI) this.build(false);
        this.viewer.interaction('filter', null, JSON.stringify(this.filters));
        await this.refreshData();
        this.viewer.persist();
    }

    /** Leave an "as shown" copy for the same version with today's figures. */
    async showToday() {
        await this.load(this.version, { keepState: true, animate: false });
        this.viewer.persist();
    }

    async refreshData(rerender = true) {
        this.sheet?.classList.add('is-busy');
        try {
            const res = await api('POST', routes.resolve(this.id), { version: this.version, overrides: this.activeOverrides() });
            this.payload = { ...this.payload, data: res.data, resolved_at: res.resolved_at };
            this.liveEpochs = pickEpochs(res.epochs, this.payload.depends_on);
            this.provEl?.replaceWith(this.provenanceChip());
            const scroll = this.body.scrollTop;
            this.renderBody();
            this.body.scrollTop = scroll;
        } finally {
            this.sheet?.classList.remove('is-busy');
        }
        return rerender;
    }

    checkLive(epochs) {
        if (!this.payload?.live || !this.liveEpochs || this.minimized) return;
        const now = pickEpochs(epochs, this.payload.depends_on);
        if (Object.keys(now).some((k) => now[k] !== this.liveEpochs[k])) {
            this.liveEpochs = now;
            this.refreshData().catch(() => {});
        }
    }

    async setView(view) {
        if (this.kind === 'deck') {
            if (view !== 'slides' && view !== 'player') throw new Error(`Unknown presentation view "${view}".`);
            if (view === 'player') { this.view = 'player'; await this.deck?.play(); this.viewer.persist(); return; }
            this.deck?.stop(); this.view = 'slides'; return;
        }
        if (view !== 'live' && view !== 'a4') throw new Error(`Unknown view "${view}".`);
        this.view = view;
        this.el.dataset.view = view;
        this.applyTheme(); // paper is white whatever the app theme
        this.sheet.querySelectorAll('.gx-seg-btn').forEach((b, i) => b.setAttribute('aria-pressed', (i === 0) === (view === 'live') ? 'true' : 'false'));
        this.renderBody();
        this.viewer.persist();
    }

    setSize(size) {
        this.size = ['standard', 'large', 'full'].includes(size) ? size : 'standard';
        this.el.dataset.size = this.size;
        this.masthead.querySelector('.gx-tools')?.replaceWith(this.toolbar());
        setTimeout(() => this.ctx?.charts.forEach((c) => c.resize?.()), 320);
        this.viewer.persist();
    }

    setTheme(theme) {
        this.theme = theme;
        this.applyTheme();
        this.renderBody(); // charts read tokens at draw time
    }

    /** Tokens live on <html data-theme>; a report may ask for light/dark while it is open. */
    applyTheme() {
        const root = document.documentElement;
        if (!('gxUserTheme' in root.dataset)) root.dataset.gxUserTheme = root.getAttribute('data-theme') || 'light';
        const paper = this.view === 'a4' && this.kind !== 'deck';
        const want = paper ? 'light' : this.theme === 'light' || this.theme === 'dark' ? this.theme : root.dataset.gxUserTheme;
        if (root.getAttribute('data-theme') !== want) root.setAttribute('data-theme', want);
    }

    resetTheme() {
        const root = document.documentElement;
        if (root.dataset.gxUserTheme) root.setAttribute('data-theme', root.dataset.gxUserTheme);
        delete root.dataset.gxUserTheme;
    }

    highlight(componentId, message, focus = false) {
        const el = this.body?.querySelector(`[data-gx-id="${CSS.escape(componentId)}"]`);
        if (!el) throw new Error(`No component "${componentId}" in this report.`);
        const panel = el.closest('.gx-tabpanel');
        if (panel?.hidden) document.getElementById(panel.getAttribute('aria-labelledby'))?.click();
        this.clearHighlight();
        el.scrollIntoView({ behavior: reducedMotion() ? 'auto' : 'smooth', block: 'center' });
        el.classList.add('is-highlighted');
        if (focus) this.body.classList.add('is-focusing');
        if (message) el.append(h('p', { class: 'gx-highlight-note', role: 'status' }, icon('wand-magic-sparkles'), message));
        el.focus({ preventScroll: true });
        this.focused = componentId;
    }

    clearHighlight() {
        this.body?.classList.remove('is-focusing');
        this.body?.querySelectorAll('.is-highlighted').forEach((n) => n.classList.remove('is-highlighted'));
        this.body?.querySelectorAll('.gx-highlight-note').forEach((n) => n.remove());
        this.focused = null;
    }

    async compareWith(otherId, version) {
        const other = await api('GET', routes.render(otherId, version));
        const otherCtx = createContext(other, { interaction: () => {}, drill: () => {}, presentation: this });
        this.disposeCharts();
        this.ctx = createContext(this.payload, { interaction: () => {}, drill: (c, v) => this.viewer.drill(this, c, v), presentation: this });
        const col = (payload, c) => h('div', { class: 'gx-compare-col' },
            h('p', { class: 'gx-compare-title' }, payload.definition?.meta?.title, h('span', { class: 'gx-muted' }, ` v${payload.version}`)),
            renderReport(payload, c));
        clear(this.body).append(h('div', { class: 'gx-compare' }, col(this.payload, this.ctx), col(other, otherCtx)));
        this.setSize('full');
        this.ctx.mounted(); otherCtx.mounted();
        otherCtx.charts.forEach((c) => this.ctx.charts.add(c));
    }

    print() {
        if (this.view !== 'a4') this.setView('a4');
        document.documentElement.classList.add('gx-printing');
        this.el.classList.add('is-printing');
        const done = () => { document.documentElement.classList.remove('gx-printing'); this.el?.classList.remove('is-printing'); window.removeEventListener('afterprint', done); };
        window.addEventListener('afterprint', done);
        setTimeout(() => window.print(), 50);
    }

    minimize() {
        if (this.minimized || this.mode === 'page') return;
        this.minimized = true;
        this.resetTheme();
        this.el.hidden = true;
        if (![...this.viewer.open.values()].some((x) => !x.minimized)) document.documentElement.classList.remove('gx-locked');
        this.returnFocus?.focus?.();
        this.viewer.renderDock();
        this.viewer.persist();
    }

    restore() {
        this.minimized = false;
        this.applyTheme();
        if (this.el) this.el.hidden = false;
        if (this.mode !== 'drawer') document.documentElement.classList.add('gx-locked');
        this.viewer.renderDock();
        setTimeout(() => this.ctx?.charts.forEach((c) => c.resize?.()), 50);
    }

    close() {
        if (this.mode === 'page') {
            // A tab the assistant opened can close itself; one the person opened goes back to the library.
            window.close();
            setTimeout(() => { if (!window.closed) window.location.assign(`/ai-reports/${this.id}`); }, 150);
            return;
        }
        this.deck?.stop();
        this.resetTheme();
        this.disposeCharts();
        this.el?.remove();
        this.el = null;
        this.returnFocus?.focus?.();
        this.viewer.closed(this);
    }

    onKey(e) {
        if (e.key === 'Escape') {
            if (document.querySelector('.gx-drill')) return; // drill panel handles its own Escape
            if (this.mode === 'page') return; // nothing to minimise to on a report's own tab
            e.preventDefault();
            this.minimize();
            return;
        }
        if (e.key === 'Tab' && this.mode !== 'drawer' && this.mode !== 'page') {
            const f = [...this.sheet.querySelectorAll('button, [href], input, select, textarea, [tabindex]:not([tabindex="-1"])')].filter((n) => !n.disabled && n.offsetParent !== null);
            if (!f.length) return;
            const first = f[0], last = f.at(-1);
            if (e.shiftKey && document.activeElement === first) { e.preventDefault(); last.focus(); }
            else if (!e.shiftKey && document.activeElement === last) { e.preventDefault(); first.focus(); }
        }
    }

    contextEntry() {
        if (this.kind === 'deck') {
            return { document_id: this.id, version: this.version, view: this.view === 'player' ? 'player' : 'slides', minimized: this.minimized, ...(this.deck?.contextEntry() || {}) };
        }
        return {
            document_id: this.id, version: this.version, view: this.view === 'a4' ? 'a4' : 'live',
            focused: this.focused || null, minimized: this.minimized,
            filters: Object.keys(this.filters).length ? Object.fromEntries(Object.entries(this.filters).slice(0, 10).map(([k, v]) => [k, Array.isArray(v) ? v.join(',') : v])) : null,
        };
    }
}

/** depends_on is {binding: [tables]}; watch the union of those tables' epochs. */
function pickEpochs(epochs = {}, dependsOn = {}) {
    const tables = new Set(Array.isArray(dependsOn) ? dependsOn : Object.values(dependsOn || {}).flat());
    const out = {};
    for (const t of tables) out[t] = epochs?.[t] ?? 0;
    return out;
}

function cap(s) { return String(s).charAt(0).toUpperCase() + String(s).slice(1); }
