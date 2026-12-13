// Development playground (§30, §70). Checks a definition with the server's
// real validator, then renders the returned payload (synthetic figures) with
// the same renderer the live viewer uses: reports at any width or on an A4
// sheet, decks in the studio with thumbnails, notes and narration.
// Nothing here reads company records or writes anything until "Save".

import '../../css/genui.css';
import { h, icon, clear, reducedMotion } from './dom.js';
import { api } from './api.js';
import { createContext, renderReport } from './render.js';
import { renderSlide, canvasSize } from './slides.js';
import { DeckView } from './deck.js';

const form = document.querySelector('[data-gxp-form]');
if (form) init(form);

function init(form) {
    const $ = (sel) => document.querySelector(sel);
    const ta = form.querySelector('textarea[name="definition"]');
    const fieldError = form.querySelector('#gxp-definition-error');
    const size = form.querySelector('[data-gxp-size]');
    const save = form.querySelector('[data-gxp-save]');
    const diag = form.querySelector('[data-gxp-diag]');
    const diagList = form.querySelector('[data-gxp-diag-list]');
    const verdict = $('[data-gxp-verdict]');
    const stage = $('[data-gxp-stage]');
    const replay = $('[data-gxp-replay]');
    const maxBytes = Number(ta.getAttribute('maxlength')) || 262144;

    const state = { payload: null, validText: null, theme: 'light', lang: '', width: '', deck: null, ctx: null };
    const userTheme = document.documentElement.getAttribute('data-theme') || 'light';
    state.theme = userTheme === 'dark' ? 'dark' : 'light';
    press('[data-gxp-theme]', 'gxpTheme', state.theme);

    // ── input ────────────────────────────────────────────────────────────
    const bytes = (s) => new TextEncoder().encode(s).length;
    const showSize = () => {
        const n = bytes(ta.value);
        size.textContent = n ? `${(n / 1024).toFixed(1)} KB of ${Math.round(maxBytes / 1024)} KB` : '';
        save.disabled = state.validText === null || state.validText !== ta.value;
        save.title = save.disabled ? 'Check the definition first' : '';
    };
    ta.addEventListener('input', () => { setFieldError(null); showSize(); });
    showSize();

    /** Mirrors PlaygroundPreviewRequest: required, at most 256 KB, JSON. Returns the parsed value or null. */
    function clientCheck() {
        const text = ta.value.trim();
        if (!text) return setFieldError('Paste a report or presentation definition, or load a sample.');
        if (bytes(ta.value) > maxBytes) return setFieldError('The definition is larger than 256 KB.');
        try {
            const v = JSON.parse(text);
            if (!v || typeof v !== 'object' || Array.isArray(v)) return setFieldError('A definition is a JSON object, starting with {.');
            setFieldError(null);
            return v;
        } catch (e) {
            return setFieldError(`This is not valid JSON${jsonPosition(e, text)}. Check for a missing comma, quote or bracket.`);
        }
    }

    function setFieldError(msg) {
        fieldError.hidden = !msg;
        fieldError.textContent = msg || '';
        if (msg) ta.setAttribute('aria-invalid', 'true'); else ta.removeAttribute('aria-invalid');
        return null;
    }

    form.querySelector('[data-gxp-format]').addEventListener('click', () => {
        const v = clientCheck();
        if (v) { ta.value = JSON.stringify(v, null, 2); showSize(); }
    });
    form.querySelector('[data-gxp-run]').addEventListener('click', run);
    ta.addEventListener('keydown', (e) => { if ((e.ctrlKey || e.metaKey) && e.key === 'Enter') { e.preventDefault(); run(); } });
    form.addEventListener('submit', (e) => {
        if (!clientCheck() || state.validText !== ta.value) { e.preventDefault(); if (state.validText !== ta.value) setVerdict('invalid', 'Check the definition before saving it.', 'Saving runs the same checks again.'); }
    });

    // ── check + preview ──────────────────────────────────────────────────
    async function run() {
        const v = clientCheck();
        if (!v) { ta.focus(); return; }
        setVerdict('busy', 'Checking…', 'Using the same rules as an assistant’s definitions.');
        const text = ta.value;
        try {
            const res = await api('POST', form.dataset.previewUrl, { definition: text });
            state.payload = res.payload;
            state.validText = text;
            showSize();
            const kind = res.kind === 'deck' ? 'presentation' : 'report';
            const n = res.stats?.components ?? res.stats?.elements ?? countComponents(res.payload.definition);
            const extra = res.kind === 'deck' ? `, ${(res.payload.definition.slides || []).length} slides` : '';
            setVerdict('valid', `Valid ${kind}: ${n} components${extra}.`, null, true);
            draw();
            listProblems([], res.warnings || [], state.renderDiags || []);
        } catch (err) {
            state.validText = null;
            showSize();
            const body = err.body || {};
            if (err.status === 422 && body.errors && Array.isArray(body.errors)) {
                setVerdict('invalid', body.message || 'The definition has problems.', 'Fix them in the editor and check again. The last valid preview stays below.');
                listProblems(body.errors, body.warnings || [], []);
            } else if (err.status === 422 && body.errors) {
                // Envelope errors from the form request (field => messages).
                setVerdict('invalid', 'Not checked.', null);
                setFieldError(Object.values(body.errors).flat()[0] || err.message);
                listProblems([], [], []);
            } else {
                setVerdict('invalid', 'The check did not run.', err.status === 429 ? 'Too many checks in a short time. Wait a moment and try again.' : `The server answered: ${err.message}`);
            }
        }
    }

    function setVerdict(st, line, meta, synthetic = false) {
        verdict.dataset.state = st;
        $('[data-gxp-verdict-line]').textContent = line;
        const m = $('[data-gxp-verdict-meta]');
        clear(m);
        if (synthetic) m.append(h('strong', {}, 'Synthetic figures.'), ' Invented numbers with the real columns; no company records were read.');
        else if (meta) m.append(meta);
    }

    function listProblems(errors, warnings, render) {
        clear(diagList);
        const add = (level, path, message) => diagList.append(h('li', { class: `is-${level}` },
            icon({ error: 'circle-xmark', warning: 'triangle-exclamation', info: 'circle-info' }[level]),
            h('div', {}, path ? h('code', {}, path) : null, message)));
        errors.forEach((e) => add('error', e.path, e.message + (e.hint ? ` ${e.hint}` : '')));
        warnings.forEach((w) => add('warning', w.path, w.message));
        render.forEach((d) => add(d.level === 'error' ? 'error' : d.level === 'info' ? 'info' : 'warning', d.where, d.message));
        diag.hidden = !diagList.children.length;
        diag.querySelector('h3').textContent = errors.length ? 'Problems' : 'Notes from the preview';
    }

    // ── rendering ────────────────────────────────────────────────────────
    function payloadForView() {
        const p = state.payload;
        if (!state.lang) return p;
        const def = structuredClone(p.definition);
        def.meta = { ...(def.meta || {}), language: state.lang, locale: state.lang };
        return { ...p, definition: def };
    }

    function dispose() {
        state.deck?.dispose?.();
        state.deck = null;
        state.ctx?.charts.forEach((c) => { try { c.dispose?.(); } catch { /* gone */ } });
        state.ctx = null;
    }

    function draw() {
        if (!state.payload) return;
        dispose();
        const payload = payloadForView();
        const isDeck = payload.definition.kind === 'deck' || Array.isArray(payload.definition.slides);
        document.querySelectorAll('[data-gxp-report-only]').forEach((el) => { el.hidden = isDeck; });
        replay.disabled = reducedMotion();
        replay.title = reducedMotion() ? 'Animation is off because this device asks for reduced motion' : '';
        stage.classList.toggle('is-deck', isDeck);
        isDeck ? drawDeck(payload) : drawReport(payload);
    }

    function drawReport(payload) {
        const ctx = createContext(payload, { interaction() {}, drill() {}, presentation: null });
        state.ctx = ctx;
        const body = renderReport(payload, ctx);
        if (state.width === 'a4') {
            clear(stage).append(h('div', { class: 'gx-a4-stage' }, h('div', { class: 'gx-a4-page' }, body)));
        } else {
            const frame = h('div', { class: ['gxp-frame', state.width && 'is-narrow'], style: { maxWidth: state.width ? `${state.width}px` : null } }, body);
            clear(stage).append(frame);
        }
        ctx.mounted();
        state.renderDiags = ctx.diagnostics.map((d) => ({ ...d, where: d.component ? `component ${d.component}` : '' }));
    }

    function drawDeck(payload) {
        const fake = {
            payload, ctx: null,
            viewer: { interaction() {}, persist() {}, drill() {} },
        };
        const deck = new DeckView(fake);
        state.deck = deck;
        clear(stage).append(deck.studio());
        state.renderDiags = slideDiagnostics(payload);
    }

    /**
     * Overflow check (§70): lay every slide out at full canvas size off screen
     * and report elements whose content is larger than their frame, plus any
     * component the renderer could not draw.
     */
    function slideDiagnostics(payload) {
        const def = payload.definition;
        const { W, H } = canvasSize(def);
        const host = h('div', { 'aria-hidden': 'true', style: { position: 'fixed', left: '-100000px', top: '0', width: `${W}px`, height: `${H}px`, visibility: 'hidden', pointerEvents: 'none' } });
        document.body.append(host);
        const out = [];
        try {
            (def.slides || []).forEach((s, i) => {
                const ctx = createContext(payload, { interaction() {}, drill() {}, presentation: null });
                ctx.motion = 'none'; ctx.fontScale = 2; ctx.isSlide = true;
                const el = renderSlide(s, ctx, { index: i, total: def.slides.length });
                clear(host).append(el);
                const where = `slide ${i + 1}${s.title ? ` (${s.title})` : ''}`;
                el.querySelectorAll('.gx-el').forEach((node) => {
                    // Charts size their canvas to the frame once mounted; only text can spill out.
                    if (node.querySelector('.gx-chart')) return;
                    const id = node.dataset.gxId || '';
                    if (node.scrollHeight > node.clientHeight + 2 || node.scrollWidth > node.clientWidth + 2) {
                        out.push({ level: 'warning', where: `${where}${id ? `, element ${id}` : ''}`, message: 'Content is larger than its frame and may be cut off. Enlarge the frame or shorten the text.' });
                    }
                });
                ctx.diagnostics.forEach((d) => out.push({ ...d, where: `${where}${d.component ? `, element ${d.component}` : ''}` }));
            });
        } finally {
            host.remove();
        }
        return out;
    }

    // ── toolbar ──────────────────────────────────────────────────────────
    function press(sel, key, value) {
        document.querySelectorAll(sel).forEach((b) => b.setAttribute('aria-pressed', String(b.dataset[key] === value)));
    }
    document.querySelectorAll('[data-gxp-theme]').forEach((b) => b.addEventListener('click', () => {
        state.theme = b.dataset.gxpTheme;
        press('[data-gxp-theme]', 'gxpTheme', state.theme);
        document.documentElement.setAttribute('data-theme', state.theme);
        draw(); // charts read colours from tokens when they are built
    }));
    document.querySelectorAll('[data-gxp-lang]').forEach((b) => b.addEventListener('click', () => {
        state.lang = b.dataset.gxpLang;
        press('[data-gxp-lang]', 'gxpLang', state.lang);
        draw();
    }));
    document.querySelectorAll('[data-gxp-width]').forEach((b) => b.addEventListener('click', () => {
        state.width = b.dataset.gxpWidth;
        press('[data-gxp-width]', 'gxpWidth', state.width);
        draw();
    }));
    replay.addEventListener('click', () => {
        if (!state.payload) return;
        if (state.deck) {
            state.deck.drawStage(state.deck.stage, state.deck.index, state.payload.definition.settings?.transition || 'fade');
        } else {
            draw();
        }
    });

    // A sample loaded from the list: check and preview it straight away.
    if (ta.value.trim() && new URLSearchParams(location.search).has('sample')) run();
}

function jsonPosition(err, text) {
    const m = /position (\d+)/.exec(err.message || '');
    if (!m) { const lc = /line (\d+) column (\d+)/.exec(err.message || ''); return lc ? ` (line ${lc[1]}, column ${lc[2]})` : ''; }
    const before = text.slice(0, Number(m[1]));
    const line = before.split('\n').length;
    return ` (line ${line}, column ${Number(m[1]) - before.lastIndexOf('\n')})`;
}

function countComponents(def) {
    let n = 0;
    const walk = (x) => { if (Array.isArray(x)) x.forEach(walk); else if (x && typeof x === 'object') { if (typeof x.type === 'string' && !['grid', 'stack', 'section', 'tabs'].includes(x.type)) n++; Object.values(x).forEach(walk); } };
    walk(def.layout || def.slides || def.components);
    return n;
}
