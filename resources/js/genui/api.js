// Same-origin JSON calls to the GenUI web routes (session auth + CSRF).
const csrf = () => document.querySelector('meta[name="csrf-token"]')?.content || '';

export async function api(method, url, body, extraHeaders = {}) {
    const res = await fetch(url, {
        method,
        credentials: 'same-origin',
        headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf(), 'X-Requested-With': 'XMLHttpRequest', ...extraHeaders },
        body: body === undefined ? undefined : JSON.stringify(body),
    });
    let json = null;
    try { json = await res.json(); } catch { /* empty body */ }
    if (!res.ok) {
        const err = new Error(json?.message || json?.error || `HTTP ${res.status}`);
        err.status = res.status; err.body = json;
        throw err;
    }
    return json;
}

export const routes = {
    displays: '/genui/displays',
    poll: (id) => `/genui/displays/${id}/poll`,
    ack: (id) => `/genui/displays/${id}/ack`,
    close: (id) => `/genui/displays/${id}/close`,
    render: (doc, version, snapshot) => `/genui/documents/${doc}/render${snapshot ? `?snapshot=${encodeURIComponent(snapshot)}` : (version ? `?version=${version}` : '')}`,
    resolve: (doc) => `/genui/documents/${doc}/resolve`,
    exports: (doc) => `/genui/documents/${doc}/exports`,
    exportStatus: (id) => `/genui/exports/${id}`,
    rows: (doc, binding, q) => `/genui/documents/${doc}/bindings/${encodeURIComponent(binding)}/rows?${new URLSearchParams(flatten(q))}`,
};

function flatten(q, prefix = '', out = {}) {
    for (const [k, v] of Object.entries(q || {})) {
        if (v === null || v === undefined || v === '') continue;
        const key = prefix ? `${prefix}[${k}]` : k;
        if (typeof v === 'object') flatten(v, key, out); else out[key] = v;
    }
    return out;
}
