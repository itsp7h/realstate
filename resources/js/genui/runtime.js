// GenUI display runtime — loaded on every admin page for users with access.
// Registers this tab as a display, polls for presentation events, and
// reports truthfully: "received" when it has an event, "rendered" only after
// the view is actually in the DOM, "failed" with diagnostics otherwise.
// The renderer itself (and ECharts) loads lazily on the first event.

import '../../css/genui.css';
import { api, routes } from './api.js';

const KEY = 'genui.display';
const SEQ = 'genui.seq';

const state = {
    display: null, secret: null, after: 0, timer: null, viewer: null, stopped: false, failures: 0,
    interval: 1500, hiddenInterval: 10000,
};

function device() {
    const w = window.innerWidth;
    if (w >= 2400) return 'tv';
    if (/Mobi|Android|iPhone/.test(navigator.userAgent)) return w > 700 ? 'tablet' : 'mobile';
    return 'desktop';
}

async function register() {
    const res = await api('POST', routes.displays, {
        device: device(), client: navigator.userAgent.slice(0, 300),
        viewport_w: Math.max(200, window.innerWidth), viewport_h: Math.max(200, window.innerHeight),
        capabilities: ['report', 'deck', 'echarts', 'print', ...(window.matchMedia('(prefers-reduced-motion: reduce)').matches ? ['reduced_motion'] : [])],
    });
    state.display = res.display.id;
    state.secret = res.secret;
    state.after = 0;
    state.interval = res.interval_ms || 1500;
    state.hiddenInterval = res.hidden_interval_ms || 10000;
    sessionStorage.setItem(KEY, JSON.stringify({ id: state.display, secret: state.secret, interval: state.interval, hidden: state.hiddenInterval }));
    sessionStorage.setItem(SEQ, '0');
}

function headers() { return { 'X-GenUI-Display-Secret': state.secret }; }

async function viewer() {
    if (!state.viewer) {
        const { Viewer } = await import('./viewer.js');
        state.viewer = new Viewer({ ack });
    }
    return state.viewer;
}

async function ack(seq, st, diagnostics = []) {
    try {
        await api('POST', routes.ack(state.display), { seq, state: st, diagnostics: diagnostics.slice(0, 30) }, headers());
    } catch { /* the next poll will show the event again if it mattered */ }
}

async function handle(ev) {
    await ack(ev.seq, 'received');
    try {
        const v = await viewer();
        const diags = await v.handle(ev);
        // A frame lets the browser paint before we claim it is on screen.
        await new Promise((r) => requestAnimationFrame(() => requestAnimationFrame(r)));
        const errors = (diags || []).filter((d) => d.level === 'error');
        await ack(ev.seq, 'rendered', (diags || []).map(clean));
        if (errors.length) console.warn('[genui] rendered with component errors', errors);
    } catch (e) {
        console.error('[genui] event failed', ev.type, e);
        await ack(ev.seq, 'failed', [{ level: 'error', message: String(e?.message || e).slice(0, 300) }]);
    } finally {
        state.viewer?.eventsSettled();
    }
}

function clean(d) {
    return { level: d.level || 'info', message: String(d.message || '').slice(0, 300), ...(d.component ? { component: String(d.component).slice(0, 64) } : {}) };
}

async function poll() {
    if (state.stopped) return;
    try {
        const ctx = state.viewer ? state.viewer.context() : { presentations: [], interactions: [], page: location.pathname.slice(0, 200) };
        const res = await api('POST', routes.poll(state.display), {
            after: state.after, viewport_w: Math.max(200, window.innerWidth), viewport_h: Math.max(200, window.innerHeight), context: ctx,
        }, headers());
        state.failures = 0;
        for (const ev of res.events || []) {
            state.after = Math.max(state.after, ev.seq);
            sessionStorage.setItem(SEQ, String(state.after));
            await handle(ev);
        }
        if (res.epochs && state.viewer) state.viewer.epochs(res.epochs);
        state.interval = res.interval_ms || state.interval;
    } catch (e) {
        if (e.status === 404) { await register().catch(() => {}); }
        else if (e.status === 401 || e.status === 403 || e.status === 419) { state.stopped = true; return; }
        else state.failures++;
    }
    schedule();
}

function schedule() {
    clearTimeout(state.timer);
    const base = document.hidden ? state.hiddenInterval : state.interval;
    const backoff = Math.min(60000, base * Math.pow(2, Math.min(5, state.failures)));
    state.timer = setTimeout(poll, state.failures ? backoff : base);
}

async function start() {
    if (!document.querySelector('meta[name="genui-enabled"]')) return;
    try {
        const saved = JSON.parse(sessionStorage.getItem(KEY) || 'null');
        if (saved?.id && saved?.secret) {
            Object.assign(state, { display: saved.id, secret: saved.secret, interval: saved.interval || 1500, hiddenInterval: saved.hidden || 10000 });
            state.after = Number(sessionStorage.getItem(SEQ) || 0);
            if (sessionStorage.getItem('genui.presentations') && sessionStorage.getItem('genui.presentations') !== '[]') {
                (await viewer()).restore();
            }
        } else {
            await register();
        }
    } catch {
        return; // GenUI unavailable for this user/session: stay silent.
    }
    document.addEventListener('visibilitychange', () => { if (!document.hidden) { clearTimeout(state.timer); poll(); } });
    poll();
}

if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', start); else start();

// Test/QA hook: lets the visual QA harness open a document without MCP.
window.GenUI = {
    async open(documentId, opts = {}) {
        const v = await viewer();
        return v.present({ document_id: documentId, version: opts.version, payload: opts });
    },
    state: () => ({ display: state.display, after: state.after }),
};
