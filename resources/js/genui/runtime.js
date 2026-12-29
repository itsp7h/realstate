// GenUI display runtime — loaded on every admin page for users with access.
// Registers this tab as a display, polls for presentation events, and
// reports truthfully: "received" when it has an event, "rendered" only after
// the view is actually in the DOM, "failed" with diagnostics otherwise.
// The renderer itself (and ECharts) loads lazily on the first event.
//
// A report the assistant presents opens in its own browser tab (the report
// page, /ai-reports/{id}/view). That tab is a display too, so follow-ups for
// its report (updates, highlights, filters) are routed straight to it, and it
// tells the tab that opened it when the report is on screen.

import '../../css/genui.css';
import { api, routes } from './api.js';
import { h, icon } from './dom.js';
import { reportUrl } from './links.js';

const PAGE_META = document.querySelector('meta[name="genui-page"]');
const page = PAGE_META ? {
    doc: PAGE_META.content,
    title: PAGE_META.dataset.title || '',
    version: Number(PAGE_META.dataset.version) || undefined,
    snapshot: PAGE_META.dataset.snapshot || undefined,
    view: PAGE_META.dataset.view || undefined,
    token: new URLSearchParams(location.search).get('opened'),
} : null;

// A tab opened from another one starts with a copy of its sessionStorage, so a
// report tab keeps its display under its own key instead of sharing the opener's.
const KEY = page ? `genui.display.page.${page.doc}` : 'genui.display';
const SEQ = page ? `genui.seq.page.${page.doc}` : 'genui.seq';
const channel = typeof BroadcastChannel !== 'undefined' ? new BroadcastChannel('genui') : null;
const waiting = new Map(); // token → seq of the present event that opened a report tab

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
        ...(page ? { name: `Report: ${page.title || 'untitled'}`.slice(0, 60), make_default: false } : {}),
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
        state.viewer = new Viewer({ ack }, { page: page?.doc || null });
    }
    return state.viewer;
}

async function ack(seq, st, diagnostics = []) {
    try {
        await api('POST', routes.ack(state.display), { seq, state: st, diagnostics: diagnostics.slice(0, 30) }, headers());
    } catch { /* the next poll will show the event again if it mattered */ }
}

channel?.addEventListener('message', (m) => {
    const d = m.data || {};
    if (d.type !== 'rendered' || !waiting.has(d.token)) return;
    const seq = waiting.get(d.token);
    waiting.delete(d.token);
    document.querySelector(`.gx-offer[data-token="${CSS.escape(d.token)}"]`)?.remove();
    ack(seq, d.ok ? 'rendered' : 'failed', (d.diagnostics || []).map(clean));
});

/**
 * Open the report in its own tab (one tab per report: presenting it again
 * reloads that tab). Browsers block tabs that no click opened, so when that
 * happens the report waits behind an "Open report" button instead.
 */
async function popout(ev) {
    const token = Math.random().toString(36).slice(2, 12);
    const url = reportUrl(ev, token);
    const name = `genui-${ev.document_id}`;
    waiting.set(token, ev.seq);
    setTimeout(() => waiting.delete(token), 10 * 60 * 1000);
    let win = null;
    try { win = window.open(url, name); } catch { win = null; }
    if (win) { await ack(ev.seq, 'received'); return; }
    await ack(ev.seq, 'received', [{ level: 'warning', message: 'The browser blocked the new tab, so the report is waiting behind an "Open report" button on the user\'s screen. Ask them to click it, or to allow pop-ups for this site so reports open by themselves.' }]);
    offer(ev, url, name, token);
}

function offer(ev, url, name, token) {
    let tray = document.querySelector('.gx-offers');
    if (!tray) { tray = h('div', { class: 'gx-offers', role: 'region', 'aria-label': 'Reports ready to open' }); document.body.append(tray); }
    tray.querySelector(`.gx-offer[data-doc="${CSS.escape(ev.document_id)}"]`)?.remove();
    const card = h('aside', { class: 'gx-offer', role: 'status', 'aria-live': 'polite', dataset: { doc: ev.document_id, token } },
        h('span', { class: 'gx-offer-ic', 'aria-hidden': 'true' }, icon('file-lines')),
        h('div', { class: 'gx-offer-text' },
            h('p', { class: 'gx-offer-title' }, ev.payload?.title || 'Your report is ready'),
            h('p', { class: 'gx-offer-note' }, 'Your browser stopped it opening in a new tab. Allow pop-ups for this site and reports will open by themselves.'),
            h('a', { class: 'gx-offer-open', href: url, target: name, onclick: () => card.remove() }, icon('up-right-from-square'), 'Open report')),
        h('button', { type: 'button', class: 'gx-offer-close', 'aria-label': 'Dismiss', onclick: () => card.remove() }, icon('xmark')));
    tray.append(card);
}

async function handle(ev) {
    if (ev.type === 'present' && ev.document_id && ev.document_id !== page?.doc) return popout(ev);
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
            if (!page && sessionStorage.getItem('genui.presentations') && sessionStorage.getItem('genui.presentations') !== '[]') {
                (await viewer()).restore();
            }
        } else {
            await register();
        }
    } catch {
        // GenUI unavailable for this user/session: stay silent — except on a report's
        // own tab, which can still show its report without being a display.
        if (page) await openPage();
        return;
    }
    if (page) await openPage();
    document.addEventListener('visibilitychange', () => { if (!document.hidden) { clearTimeout(state.timer); poll(); } });
    poll();
}

/** The report tab: show its report, then tell the tab that opened it. */
async function openPage() {
    let ok = true;
    let diags = [];
    try {
        const v = await viewer();
        diags = await v.present({ document_id: page.doc, version: page.version, payload: { view: page.view, snapshot: page.snapshot } }) || [];
        await new Promise((r) => requestAnimationFrame(() => requestAnimationFrame(r)));
        document.querySelector('.gx-page-loading')?.remove();
    } catch (e) {
        ok = false;
        diags = [{ level: 'error', message: String(e?.message || e).slice(0, 300) }];
        const box = document.querySelector('.gx-page-loading');
        if (box) box.replaceChildren(icon('circle-exclamation'), h('p', {}, e?.status === 404 ? 'This report is not available to you.' : 'The report could not be opened. Reload the page to try again.'));
        console.error('[genui] report page', e);
    }
    if (page.token) {
        channel?.postMessage({ type: 'rendered', token: page.token, ok, diagnostics: diags.map(clean) });
        const u = new URL(location.href);
        u.searchParams.delete('opened');
        history.replaceState(history.state, '', u);
    }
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
