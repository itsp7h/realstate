// Tiny DOM helpers. Text always goes through textContent — definitions and
// data are untrusted, so nothing here ever assigns innerHTML from them.

export function h(tag, attrs = {}, ...children) {
    const el = document.createElement(tag);
    for (const [k, v] of Object.entries(attrs || {})) {
        if (v === null || v === undefined || v === false) continue;
        if (k === 'class') el.className = Array.isArray(v) ? v.filter(Boolean).join(' ') : v;
        else if (k === 'style' && typeof v === 'object') {
            // Custom properties (--gx-k…) are ignored by Object.assign; set them explicitly.
            for (const [sk, sv] of Object.entries(v)) {
                if (sv === null || sv === undefined) continue;
                if (sk.startsWith('--')) el.style.setProperty(sk, String(sv)); else el.style[sk] = sv;
            }
        }
        else if (k === 'dataset') Object.assign(el.dataset, v);
        else if (k.startsWith('on') && typeof v === 'function') el.addEventListener(k.slice(2).toLowerCase(), v);
        else el.setAttribute(k, v === true ? '' : String(v));
    }
    append(el, children);
    return el;
}

export function append(el, children) {
    for (const c of children.flat(Infinity)) {
        if (c === null || c === undefined || c === false) continue;
        el.append(c instanceof Node ? c : document.createTextNode(String(c)));
    }
    return el;
}

export function icon(name, extra = '') {
    if (!name) return null;
    const safe = String(name).replace(/[^a-z0-9-]/g, '');
    return h('i', { class: `fa-solid fa-${safe} ${extra}`.trim(), 'aria-hidden': 'true' });
}

export const clear = (el) => { while (el.firstChild) el.firstChild.remove(); return el; };

export const reducedMotion = () => window.matchMedia?.('(prefers-reduced-motion: reduce)').matches ?? false;

/** Read a CSS custom property from the app's token system. */
export function token(name, el = document.documentElement) {
    return getComputedStyle(el).getPropertyValue(name).trim();
}
