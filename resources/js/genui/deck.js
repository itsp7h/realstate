// Deck views inside a presentation sheet: the studio (rail + stage + notes)
// and the full-screen player (keyboard, transitions, remote control).
import { h, icon, clear, reducedMotion } from './dom.js';
import { createContext } from './render.js';
import { renderSlide, canvasSize } from './slides.js';

export class DeckView {
    constructor(presentation) {
        this.p = presentation;
        this.index = 0;
        this.playing = false;
        this.showNotes = true;
    }

    get def() { return this.p.payload.definition; }
    get slides() { return this.def.slides || []; }
    visible() { return this.slides.map((s, i) => ({ s, i })).filter((x) => !x.s.hidden); }

    ctxFor() {
        const ctx = createContext(this.p.payload, {
            interaction: (t, target, v) => this.p.viewer.interaction(t, target, v),
            drill: () => {},
            presentation: this.p,
        });
        ctx.fontScale = 2;      // chart text on a 1920 canvas
        ctx.isSlide = true;
        return ctx;
    }

    /** Fit a fixed-size canvas into a box, keeping its ratio. */
    fit(slideEl, box) {
        const { W, H } = canvasSize(this.def);
        const apply = () => {
            const cs = getComputedStyle(box);
            const bw = box.clientWidth - parseFloat(cs.paddingLeft) - parseFloat(cs.paddingRight);
            const bh = box.clientHeight - parseFloat(cs.paddingTop) - parseFloat(cs.paddingBottom);
            const k = Math.max(0.05, Math.min(bw / W, bh / H));
            slideEl.style.transform = `scale(${k})`;
            slideEl.parentElement.style.width = `${W * k}px`;
            slideEl.parentElement.style.height = `${H * k}px`;
        };
        apply();
        const ro = new ResizeObserver(apply);
        ro.observe(box);
        return ro;
    }

    // ── studio ───────────────────────────────────────────────────────────
    studio() {
        this.dispose();
        const root = h('div', { class: 'gx-studio' });
        this.rail = h('ol', { class: 'gx-rail', 'aria-label': 'Slides' });
        this.stage = h('div', { class: 'gx-stage', role: 'region', 'aria-label': 'Current slide' });
        this.notes = h('aside', { class: 'gx-notes', 'aria-label': 'Speaker notes' });
        root.append(this.rail, h('div', { class: 'gx-stage-col' }, this.stage, this.notes));

        const { W, H } = canvasSize(this.def);
        const io = new IntersectionObserver((entries) => {
            for (const en of entries) {
                if (!en.isIntersecting || en.target.dataset.drawn) continue;
                en.target.dataset.drawn = '1';
                const i = Number(en.target.dataset.index);
                const ctx = this.ctxFor(); ctx.motion = 'none';
                const sl = renderSlide(this.slides[i], ctx, { index: i, total: this.slides.length, thumb: true });
                const k = 176 / W;
                sl.style.transform = `scale(${k})`;
                const holder = en.target.querySelector('.gx-thumb-canvas');
                holder.style.height = `${H * k}px`;
                holder.append(sl);
                ctx.mounted();
                this.thumbCtx.push(ctx);
            }
        }, { root: this.rail, rootMargin: '200px' });
        this.io = io;
        this.thumbCtx = [];
        this.slides.forEach((s, i) => {
            const li = h('li', { class: ['gx-thumb', s.hidden && 'is-hidden'], dataset: { index: i } },
                h('button', { type: 'button', class: 'gx-thumb-btn', 'aria-label': `Slide ${i + 1}: ${s.title || ''}`, onclick: () => this.go(i) },
                    h('span', { class: 'gx-thumb-n' }, i + 1),
                    h('span', { class: 'gx-thumb-canvas' })));
            this.rail.append(li);
            io.observe(li);
        });
        this.go(Math.min(this.index, this.slides.length - 1), false);
        return root;
    }

    go(i, announce = true) {
        if (i < 0 || i >= this.slides.length) return;
        this.index = i;
        if (this.playing) return this.showInPlayer(i, announce);
        this.rail?.querySelectorAll('.gx-thumb').forEach((t, j) => t.classList.toggle('is-current', j === i));
        this.rail?.children[i]?.scrollIntoView({ block: 'nearest' });
        this.drawStage(this.stage, i);
        this.drawNotes(i);
        if (announce) this.p.viewer.interaction('slide', this.slides[i].id, i + 1);
        this.p.viewer.persist();
    }

    drawStage(box, i, transition = null) {
        this.stageCtx?.charts.forEach((c) => c.dispose?.());
        this.stageRO?.disconnect();
        const ctx = this.ctxFor();
        if (transition === null) ctx.motion = 'none';
        const sl = renderSlide(this.slides[i], ctx, { index: i, total: this.slides.length });
        const frame = h('div', { class: 'gx-slide-frame' }, sl);
        if (transition && transition !== 'none' && !reducedMotion()) frame.classList.add(`gx-tr-${transition}`);
        clear(box).append(frame);
        this.stageRO = this.fit(sl, box);
        ctx.mounted();
        this.stageCtx = ctx;
        this.p.ctx = ctx; // diagnostics + highlight target
    }

    drawNotes(i) {
        if (!this.notes) return;
        const s = this.slides[i];
        const lang = this.def.meta?.language || 'en';
        const script = s.narration?.[lang]?.script || Object.values(s.narration || {})[0]?.script;
        clear(this.notes).append(...[
            h('div', { class: 'gx-notes-head' }, h('p', { class: 'gx-notes-title' }, s.title || `Slide ${i + 1}`),
                h('p', { class: 'gx-muted' }, `${i + 1} of ${this.slides.length}`, s.duration_seconds ? `, about ${Math.round(s.duration_seconds)} s` : '')),
            s.notes ? h('div', { class: 'gx-notes-text' }, s.notes.split(/\n{2,}/).map((t) => h('p', {}, t))) : h('p', { class: 'gx-muted' }, 'No speaker notes for this slide.'),
            script ? h('details', { class: 'gx-notes-script' }, h('summary', {}, icon('microphone'), 'Narration script'), h('p', {}, script)) : null,
        ].filter(Boolean));
    }

    // ── player ───────────────────────────────────────────────────────────
    async play(from = this.index) {
        this.playing = true;
        this.player = h('div', { class: 'gx-player', tabindex: '-1', role: 'region', 'aria-label': `${this.def.meta?.title || 'Presentation'}, presenting` });
        this.pStage = h('div', { class: 'gx-player-stage' });
        this.progress = h('div', { class: 'gx-player-progress', 'aria-hidden': 'true' }, h('span'));
        this.pNotes = h('aside', { class: 'gx-player-notes', hidden: true });
        this.counter = h('span', { class: 'gx-player-count' });
        const btn = (ic, label, fn) => h('button', { type: 'button', class: 'gx-player-btn', 'aria-label': label, title: label, onclick: fn }, icon(ic));
        this.controls = h('div', { class: 'gx-player-controls' },
            btn('chevron-left', 'Previous slide', () => this.prev()), this.counter, btn('chevron-right', 'Next slide', () => this.next()),
            btn('note-sticky', 'Speaker notes (N)', () => this.toggleNotes()),
            btn('xmark', 'End presentation (Esc)', () => this.stop()));
        this.player.append(this.pStage, this.pNotes, this.progress, this.controls);
        this.player.addEventListener('keydown', (e) => this.onKey(e));
        let idle;
        this.player.addEventListener('mousemove', () => { this.player.classList.add('show-controls'); clearTimeout(idle); idle = setTimeout(() => this.player?.classList.remove('show-controls'), 2200); });
        this.player.addEventListener('click', (e) => { if (e.target.closest('.gx-player-controls, .gx-player-notes, a, button')) return; this.next(); });
        document.body.append(this.player);
        try { await this.player.requestFullscreen?.(); } catch { /* the browser may require a click; the overlay still covers the page */ }
        this.onFs = () => { if (!document.fullscreenElement && this.playing) this.stop(); };
        document.addEventListener('fullscreenchange', this.onFs);
        this.player.focus();
        this.showInPlayer(this.firstVisibleFrom(from), true, true);
    }

    firstVisibleFrom(i) { const v = this.visible(); return (v.find((x) => x.i >= i) || v[0] || { i: 0 }).i; }

    showInPlayer(i, announce = true, first = false) {
        this.index = i;
        const s = this.slides[i];
        this.drawStage(this.pStage, i, first ? 'fade' : (s.transition || this.def.settings?.transition || 'fade'));
        const vis = this.visible();
        const pos = vis.findIndex((x) => x.i === i);
        this.counter.textContent = `${pos + 1} / ${vis.length}`;
        this.progress.firstChild.style.width = `${((pos + 1) / vis.length) * 100}%`;
        if (!this.pNotes.hidden) this.fillPlayerNotes();
        if (announce) this.p.viewer.interaction('slide', s.id, i + 1);
        this.p.viewer.persist();
    }

    next() { const v = this.visible(); const pos = v.findIndex((x) => x.i === this.index); if (pos < v.length - 1) this.go(v[pos + 1].i); else if (this.playing) this.endCard(); }
    prev() { const v = this.visible(); const pos = v.findIndex((x) => x.i === this.index); if (pos > 0) this.go(v[pos - 1].i); }

    endCard() {
        clear(this.pStage).append(h('div', { class: 'gx-player-end' }, h('p', {}, 'End of presentation'),
            h('button', { type: 'button', class: 'gx-player-cta', onclick: () => this.stop() }, 'Close')));
    }

    toggleNotes() { this.pNotes.hidden = !this.pNotes.hidden; if (!this.pNotes.hidden) this.fillPlayerNotes(); }
    fillPlayerNotes() { const s = this.slides[this.index]; clear(this.pNotes).append(h('p', { class: 'gx-notes-title' }, s.title || ''), h('p', {}, s.notes || 'No speaker notes.')); }

    onKey(e) {
        const k = e.key;
        const rtl = this.p.ctx?.dir === 'rtl';
        if (['ArrowRight', 'PageDown', ' ', 'Enter'].includes(k)) { e.preventDefault(); rtl && k === 'ArrowRight' ? this.prev() : this.next(); }
        else if (['ArrowLeft', 'PageUp', 'Backspace'].includes(k)) { e.preventDefault(); rtl && k === 'ArrowLeft' ? this.next() : this.prev(); }
        else if (k === 'Home') { e.preventDefault(); this.go(this.visible()[0].i); }
        else if (k === 'End') { e.preventDefault(); this.go(this.visible().at(-1).i); }
        else if (k === 'Escape') { e.preventDefault(); this.stop(); }
        else if (k.toLowerCase() === 'n') this.toggleNotes();
        else if (k.toLowerCase() === 'b') this.pStage.classList.toggle('is-blank');
    }

    stop() {
        if (!this.playing) return;
        this.playing = false;
        document.removeEventListener('fullscreenchange', this.onFs);
        if (document.fullscreenElement) document.exitFullscreen?.().catch(() => {});
        this.stageCtx?.charts.forEach((c) => c.dispose?.());
        this.stageRO?.disconnect();
        this.player?.remove();
        this.player = null;
        this.p.view = 'slides';
        this.p.renderBody();
        this.p.viewer.persist();
    }

    /** Remote control from the AI (display event "slideshow"). */
    control(pl) {
        switch (pl.action) {
            case 'start': return this.play(pl.index ? pl.index - 1 : 0);
            case 'next': return this.next();
            case 'previous': return this.prev();
            case 'goto': {
                const i = pl.slide_id ? this.slides.findIndex((s) => s.id === pl.slide_id) : (pl.index ?? 1) - 1;
                if (i < 0 || i >= this.slides.length) throw new Error('No such slide.');
                return this.go(i);
            }
            case 'end': return this.stop();
            case 'notes': return this.playing ? this.toggleNotes() : null;
            default: throw new Error(`Unknown slideshow action "${pl.action}".`);
        }
    }

    contextEntry() { return { slide: this.slides[this.index]?.id || null, slide_index: this.index, playing: this.playing }; }

    dispose() {
        this.io?.disconnect();
        this.thumbCtx?.forEach((c) => c.charts.forEach((ch) => ch.dispose?.()));
        this.thumbCtx = [];
        this.stageCtx?.charts.forEach((c) => c.dispose?.());
        this.stageRO?.disconnect();
    }
}
