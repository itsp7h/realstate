// The printable form of a report definition, shared by the PDF print entry and
// the on-screen A4 pages: every tab's content is laid out one after another,
// tables carry all their rows (no search, sort or paging), methodology is open.
// Pure data in, data out, so it has no DOM or CSS imports.

export function expandForPrint(def, print) {
    const walk = (n) => {
        if (!n || typeof n !== 'object') return n;
        if (n.type === 'tabs' && (n.print?.expand_tabs ?? true)) {
            return { type: 'section', id: n.id, title: n.title, children: (n.tabs || []).map((t, i) => ({ type: 'section', id: `${n.id || 'tabs'}_${i}`, title: t.label, children: (t.children || []).map(walk) })) };
        }
        const out = { ...n };
        if (out.children) out.children = out.children.map(walk);
        if (out.print?.span) out.span = out.print.span;
        if (['data_table', 'grouped_table', 'transaction_history'].includes(out.type)) out.props = { ...(out.props || {}), page_size: 100000, searchable: false, sortable: false };
        if (out.type === 'methodology') out.props = { ...(out.props || {}), open: true };
        return out;
    };
    const layout = def.layout || { type: 'grid', children: def.components || [] };
    return { ...def, layout: walk(layout), components: undefined };
}
