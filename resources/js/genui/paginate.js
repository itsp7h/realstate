// A4 pages on screen. The report is rendered once, off to the side, at the
// width of an A4 text block; its blocks are then poured into fixed-height
// sheets in reading order. Rows of a grid stay together, a heading never ends
// a page, and a long table carries on to the next sheet under its own header
// row. Nodes are moved, not copied, so click handlers and charts still work.

const MM = 96 / 25.4;

/** Page geometry in millimetres: an A4 sheet and its margins. */
export const SHEET = { width: 210, height: 297, top: 16, bottom: 20, side: 14 };

/** Height of the text block in CSS pixels. */
export const contentHeight = (s = SHEET) => (s.height - s.top - s.bottom) * MM;

/**
 * Items of a CSS grid that share a row start at the same top edge. Returns
 * groups of indices, in order, so a row moves to the next page as one.
 * @param {{top: number}[]} boxes
 */
export function rowGroups(boxes, tolerance = 2) {
    const groups = [];
    let current = null;
    let top = null;
    boxes.forEach((b, i) => {
        if (current && Math.abs(b.top - top) <= tolerance) { current.push(i); return; }
        current = [i];
        top = b.top;
        groups.push(current);
    });
    return groups;
}

/**
 * How many table rows fit above a limit. `bottoms` are each row's bottom
 * edge measured from the top of the page's text block.
 */
export function rowsThatFit(bottoms, limit) {
    let n = 0;
    while (n < bottoms.length && bottoms[n] <= limit) n++;
    return n;
}

/** A table worth splitting: one table that is the body of the component. */
function splittable(node) {
    if (!node.matches?.('.gx-c')) return null;
    const tables = node.querySelectorAll('table');
    if (tables.length !== 1 || tables[0].closest('.gx-sr-only')) return null;
    const t = tables[0];
    return [...t.tBodies].reduce((n, b) => n + b.rows.length, 0) > 1 ? t : null;
}

/** Break the rendered report into pieces: [{path, nodes, keepWithNext, breakBefore, table}] */
export function collect(report) {
    const out = [];
    const root = report.firstElementChild;
    if (!root) return out;
    const grid = root.matches('.gx-section') ? root.querySelector(':scope > .gx-grid') : null;
    if (grid) walk(grid, [report, root, grid], out);
    else out.push({ path: [report], nodes: [root] });
    return out;
}

function walk(grid, path, out) {
    const kids = [...grid.children];
    for (const idx of rowGroups(kids.map((k) => k.getBoundingClientRect()))) {
        const nodes = idx.map((i) => kids[i]);
        const n = nodes[0];
        const breakBefore = nodes.some((x) => x.classList.contains('gx-break-before'));
        if (nodes.length === 1 && n.matches('.gx-section')) {
            const body = n.querySelector(':scope > .gx-grid');
            if (body) {
                const head = n.querySelector(':scope > .gx-section-head');
                const start = out.length;
                if (head) out.push({ path: path.concat(n), nodes: [head], keepWithNext: true });
                walk(body, path.concat(n, body), out);
                if (breakBefore && out[start]) out[start].breakBefore = true;
                continue;
            }
        }
        if (nodes.length === 1 && n.matches('.gx-grid') && !n.matches('.gx-c')) {
            const start = out.length;
            walk(n, path.concat(n), out);
            if (breakBefore && out[start]) out[start].breakBefore = true;
            continue;
        }
        out.push({ path, nodes, breakBefore, table: nodes.length === 1 ? splittable(n) : null });
    }
}

/**
 * Pour pieces into pages. `newPage()` must append a sheet to the document and
 * return { content } — the element that holds the text block.
 */
export function paginate(report, newPage, { lead = [] } = {}) {
    const pieces = [...lead.map((n) => ({ path: [], nodes: [n] })), ...collect(report)];
    const flow = new Flow(newPage);
    for (const p of pieces) flow.place(p);
    flow.finish();
    return flow.pages;
}

class Flow {
    constructor(newPage) {
        this.newPage = newPage;
        this.pages = [];
        this.limit = contentHeight();
        this.seen = new Set();
        this.start();
    }

    start() {
        this.page = this.newPage();
        this.page.placed = [];
        this.pages.push(this.page);
        this.open = [];
    }

    /** The innermost shell for a path on this page, opening shells as needed. */
    shell(path) {
        let i = 0;
        while (i < this.open.length && i < path.length && this.open[i].orig === path[i] && this.open[i].el.isConnected) i++;
        this.open.length = i;
        let parent = i ? this.open[i - 1].el : this.page.content;
        for (; i < path.length; i++) {
            const el = path[i].cloneNode(false);
            el.removeAttribute('id');
            // A section split over pages keeps its id on its first part only, so highlight finds the start.
            if (el.dataset.gxId) { if (this.seen.has(path[i])) delete el.dataset.gxId; else this.seen.add(path[i]); }
            el.classList.remove('gx-break-before');
            parent.append(el);
            this.open.push({ orig: path[i], el });
            parent = el;
        }
        return parent;
    }

    overflows() { return this.page.content.scrollHeight > this.limit + 1; }

    /** Take nodes off this page and drop the shells they leave empty. */
    lift(nodes) {
        for (const n of nodes) n.remove();
        for (let i = this.open.length - 1; i >= 0 && !this.open[i].el.children.length; i--) {
            this.open[i].el.remove();
            this.open.length = i;
        }
    }

    place(piece, { fresh = false } = {}) {
        if (piece.breakBefore && this.page.placed.length) this.start();
        const parent = this.shell(piece.path);
        parent.append(...piece.nodes);
        if (!this.overflows()) { this.page.placed.push(piece); return; }

        if (piece.table) { this.split(piece, fresh); return; }

        if (this.page.placed.length && !fresh) {
            this.lift(piece.nodes);
            // Headings travel with what follows them.
            const carry = [];
            while (this.page.placed.length > 1 && this.page.placed.at(-1).keepWithNext) carry.unshift(this.page.placed.pop());
            for (const c of carry) this.lift(c.nodes);
            this.start();
            for (const c of carry) this.place(c, { fresh: true });
            this.place(piece, { fresh: true });
            return;
        }

        // Taller than a whole page on its own (a large chart, a long list): shrink it to fit.
        this.page.placed.push(piece);
        const over = this.page.content.scrollHeight;
        const k = Math.max(0.4, this.limit / over);
        for (const n of piece.nodes) n.style.zoom = String(Math.floor(k * 1000) / 1000);
    }

    /** Fill this page with as many table rows as fit; the rest go on as a continuation. */
    split(piece, fresh = false) {
        const node = piece.nodes[0];
        const table = piece.table;
        const top = this.page.content.getBoundingClientRect().top;
        const rows = [...table.tBodies].flatMap((b) => [...b.rows]);
        // Room below the last row: the totals row and anything after the table inside the component.
        const tail = (table.tFoot?.getBoundingClientRect().height || 0)
            + Math.max(0, node.getBoundingClientRect().bottom - table.getBoundingClientRect().bottom);
        let n = rowsThatFit(rows.map((r) => r.getBoundingClientRect().bottom - top), this.limit - tail);
        // A table that would start with only a couple of rows at the foot of a page starts on the next one.
        if (n < Math.min(3, rows.length) && this.page.placed.length && !fresh && !piece.continued) {
            this.lift(piece.nodes);
            const carry = [];
            while (this.page.placed.length > 1 && this.page.placed.at(-1).keepWithNext) carry.unshift(this.page.placed.pop());
            for (const c of carry) this.lift(c.nodes);
            this.start();
            for (const c of carry) this.place(c, { fresh: true });
            this.place(piece, { fresh: true });
            return;
        }
        n = Math.max(1, n);
        this.page.placed.push(piece);
        if (n >= rows.length) return;

        const rest = continuation(node, table);
        const moved = new Map();
        for (const r of rows.slice(n)) {
            const body = r.parentElement;
            if (!moved.has(body)) {
                const copy = body.cloneNode(false);
                rest.table.append(copy);
                moved.set(body, copy);
            }
            moved.get(body).append(r);
        }
        for (const b of moved.keys()) if (!b.rows.length) b.remove();
        if (table.tFoot) rest.table.append(table.tFoot);
        // Notes after the table ("showing the first 500 rows", provenance) belong at its end.
        let after = rest.bodyNext;
        while (after) { const next = after.nextSibling; rest.node.append(after); after = next; }

        this.start();
        this.place({ path: piece.path, nodes: [rest.node], table: rest.table, continued: true }, { fresh: true });
    }

    finish() {
        const last = this.pages.at(-1);
        if (this.pages.length > 1 && !last.content.children.length) { last.el?.remove(); this.pages.pop(); }
    }
}

/** A copy of the component's frame around a fresh table that repeats the header row. */
function continuation(node, table) {
    const copy = node.cloneNode(false);
    delete copy.dataset.gxId;
    copy.classList.add('is-continued');
    copy.classList.remove('gx-break-before');
    let target = copy;
    let bodyNext = null;
    for (const child of node.children) {
        if (!child.contains(table)) continue;
        bodyNext = child.nextSibling;
        // Rebuild the chain of wrappers from the component down to the table.
        let src = child;
        while (src !== table) {
            const shell = src.cloneNode(false);
            target.append(shell);
            target = shell;
            src = [...src.children].find((c) => c.contains(table));
        }
        break;
    }
    const head = node.querySelector(':scope > .gx-c-head');
    if (head) {
        const h = head.cloneNode(true);
        h.classList.add('is-continued');
        copy.prepend(h);
    }
    const t = table.cloneNode(false);
    if (table.tHead) t.append(table.tHead.cloneNode(true));
    target.append(t);
    return { node: copy, table: t, bodyNext };
}
