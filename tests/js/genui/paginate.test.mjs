// Run: npm run test:genui — the pure parts of the A4 pages (no DOM needed).
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { rowGroups, rowsThatFit, contentHeight, SHEET } from '../../../resources/js/genui/paginate.js';
import { expandForPrint } from '../../../resources/js/genui/printdef.js';
import { reportUrl } from '../../../resources/js/genui/links.js';

test('grid items that start on the same line move to a new page together', () => {
    const boxes = [{ top: 0 }, { top: 0.5 }, { top: 120 }, { top: 300 }, { top: 301 }, { top: 301 }];
    assert.deepEqual(rowGroups(boxes), [[0, 1], [2], [3, 4, 5]]);
    assert.deepEqual(rowGroups([]), []);
});

test('a table keeps only the rows that end above the limit', () => {
    assert.equal(rowsThatFit([20, 40, 60, 80], 60), 3);
    assert.equal(rowsThatFit([20, 40, 60, 80], 10), 0);
    assert.equal(rowsThatFit([20, 40], 500), 2);
});

test('the text block is an A4 sheet less its margins, in CSS pixels', () => {
    assert.equal(SHEET.width, 210);
    assert.equal(SHEET.height, 297);
    const mm = SHEET.height - SHEET.top - SHEET.bottom;
    assert.ok(Math.abs(contentHeight() - mm * 96 / 25.4) < 1e-9);
});

test('the printable form lays tabs out in order and gives tables every row', () => {
    const def = {
        layout: { type: 'grid', children: [
            { type: 'tabs', id: 'views', tabs: [
                { label: 'Income', children: [{ type: 'data_table', id: 't1', props: { page_size: 10 } }] },
                { label: 'Costs', children: [{ type: 'kpi_card', id: 'k1' }] },
            ] },
        ] },
    };
    const out = expandForPrint(def, {});
    const tabs = out.layout.children[0];
    assert.equal(tabs.type, 'section');
    assert.deepEqual(tabs.children.map((c) => c.title), ['Income', 'Costs']);
    const table = tabs.children[0].children[0];
    assert.equal(table.props.page_size, 100000);
    assert.equal(table.props.searchable, false);
    assert.equal(table.props.sortable, false);
    // The original definition is left alone.
    assert.equal(def.layout.children[0].type, 'tabs');
});

test('a presented report opens on its own page with what the assistant asked for', () => {
    const id = '01jabcdefghjkmnpqrstvwxyz0';
    assert.equal(reportUrl({ document_id: id }), `/ai-reports/${id}/view`);
    assert.equal(reportUrl({ document_id: id, version: 3, payload: { view: 'a4' } }, 'tok1'), `/ai-reports/${id}/view?version=3&view=a4&opened=tok1`);
    assert.equal(reportUrl({ document_id: id, version: 2, payload: { view: 'live', snapshot: 's1' } }), `/ai-reports/${id}/view?version=2&snapshot=s1`);
});
