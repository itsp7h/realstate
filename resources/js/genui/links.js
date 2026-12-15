// Addresses of GenUI pages, kept free of DOM access so they can be unit-tested.

/** Where a present event's report opens: its own page, with the version/view the assistant asked for. */
export function reportUrl(ev, token) {
    const q = new URLSearchParams();
    const pl = ev.payload || {};
    if (ev.version) q.set('version', ev.version);
    if (pl.snapshot) q.set('snapshot', pl.snapshot);
    if (pl.view && pl.view !== 'live') q.set('view', pl.view);
    if (token) q.set('opened', token);
    const qs = q.toString();
    return `/ai-reports/${ev.document_id}/view${qs ? `?${qs}` : ''}`;
}
