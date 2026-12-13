import { test } from 'node:test';
import assert from 'node:assert/strict';
import PptxGenJS from 'pptxgenjs';
import JSZip from 'jszip';
import { parseColor, fillOf, mapChart, fontFace, addSlide, capturesNeeded, fixParagraphs, IN, PT } from '../../../resources/genui-node/pptx-map.mjs';

test('only the leading paragraph properties survive', () => {
    const xml = '<a:p><a:pPr algn="r"><a:lnSpc><a:spcPts val="3000"/></a:lnSpc></a:pPr><a:r><a:t>a</a:t></a:r><a:pPr algn="r"/><a:r><a:t>b</a:t></a:r><a:br/><a:pPr algn="r"></a:pPr><a:r><a:t>c</a:t></a:r></a:p><a:p><a:r><a:t>d</a:t></a:r><a:pPr algn="l"/></a:p>';
    assert.equal(fixParagraphs(xml), '<a:p><a:pPr algn="r"><a:lnSpc><a:spcPts val="3000"/></a:lnSpc></a:pPr><a:r><a:t>a</a:t></a:r><a:r><a:t>b</a:t></a:r><a:br/><a:r><a:t>c</a:t></a:r></a:p><a:p><a:r><a:t>d</a:t></a:r></a:p>');
});

test('units: 96 px per inch, 0.75 pt per px', () => {
    assert.equal(IN(96), 1);
    assert.equal(IN(720), 7.5);
    assert.equal(PT(32), 24);
});

test('colours parse from every form Chromium reports', () => {
    assert.deepEqual(parseColor('rgb(30, 44, 79)'), { hex: '1E2C4F', alpha: 1 });
    assert.deepEqual(parseColor('rgba(30, 44, 79, 0.5)'), { hex: '1E2C4F', alpha: 0.5 });
    assert.deepEqual(parseColor('rgb(30 44 79 / 25%)'), { hex: '1E2C4F', alpha: 0.25 });
    assert.deepEqual(parseColor('color(srgb 1 0.5 0 / 0.4)'), { hex: 'FF8000', alpha: 0.4 });
    assert.deepEqual(parseColor('#abc'), { hex: 'AABBCC', alpha: 1 });
    assert.equal(parseColor('transparent'), null);
    assert.equal(parseColor('none'), null);
    assert.equal(parseColor('oklch(0.5 0.1 20)'), null, 'unknown forms are skipped, not guessed');
    assert.equal(fillOf('rgba(0, 0, 0, 0)'), null, 'invisible fills are dropped');
    assert.deepEqual(fillOf('rgba(255, 255, 255, 0.5)', 0.5), { color: 'FFFFFF', transparency: 75 });
});

test('Poppins weights map to the families Office installs', () => {
    assert.deepEqual(fontFace('Poppins', 600, true), { face: 'Poppins SemiBold', bold: false });
    assert.deepEqual(fontFace('Poppins', 500), { face: 'Poppins Medium', bold: false });
    assert.deepEqual(fontFace('Poppins', 700, true), { face: 'Poppins', bold: true });
    assert.deepEqual(fontFace('Poppins', 400), { face: 'Poppins', bold: false });
    assert.deepEqual(fontFace('IBM Plex Sans Arabic', 600, true), { face: 'IBM Plex Sans Arabic', bold: true });
});

const lineOption = {
    color: ['#1E2C4F', '#D8B25F'],
    legend: [{ show: true, top: 0, textStyle: { fontSize: 22 } }],
    xAxis: [{ type: 'category', data: ['Jan', 'Feb', 'Mar'], axisLabel: { fontSize: 22, color: '#6B7280' } }],
    yAxis: [{ type: 'value', axisLabel: { fontSize: 22 }, splitLine: { lineStyle: { color: '#E5E7EB' } } }],
    series: [
        { type: 'line', name: 'Income', data: [100, 120, { value: 130 }], lineStyle: { width: 2, color: '#1E2C4F' } },
        { type: 'line', name: 'Expenses', data: [80, '-', 90], areaStyle: {} },
    ],
};

test('line and area series become native chart data with their colours', () => {
    const spec = mapChart(lineOption, 2 / 3);
    assert.ok(spec);
    assert.deepEqual(spec.types.map((t) => t.type), ['line', 'area']);
    assert.deepEqual(spec.types[0].data[0], { name: 'Income', labels: ['Jan', 'Feb', 'Mar'], values: [100, 120, 130] });
    assert.deepEqual(spec.types[1].data[0].values, [80, '', 90], 'gaps stay gaps');
    assert.deepEqual(spec.types[0].options.chartColors, ['1E2C4F']);
    assert.equal(spec.options.catAxisLabelFontSize, 11, '22 canvas px at 2/3 zoom = 11 pt');
    assert.equal(spec.options.showLegend, true);
    assert.equal(spec.options.legendPos, 't');
});

test('horizontal stacked bars, combinations and a secondary axis map; unknown shapes do not', () => {
    const bars = mapChart({
        xAxis: [{ type: 'value' }], yAxis: [{ type: 'category', data: ['A', 'B'], inverse: true }],
        series: [{ type: 'bar', stack: 's', data: [1, 2] }, { type: 'bar', stack: 's', data: [3, 4] }],
    });
    assert.equal(bars.types.length, 1);
    assert.equal(bars.types[0].options.barDir, 'bar');
    assert.equal(bars.types[0].options.barGrouping, 'stacked');
    assert.equal(bars.options.catAxisOrientation, 'maxMin', 'right-to-left and ranked axes keep their order');

    const combo = mapChart({
        xAxis: [{ type: 'category', data: ['Q1', 'Q2'] }], yAxis: [{ type: 'value' }, { type: 'value' }],
        series: [{ type: 'bar', name: 'Revenue', data: [10, 20] }, { type: 'line', name: 'Margin', yAxisIndex: 1, data: [0.1, 0.2] }],
    });
    assert.deepEqual(combo.types.map((t) => [t.type, !!t.options.secondaryValAxis]), [['bar', false], ['line', true]]);
    assert.equal(combo.options.valAxes.length, 2);

    assert.equal(mapChart({ series: [{ type: 'gauge', data: [{ value: 60 }] }] }), null);
    assert.equal(mapChart({ series: [{ type: 'treemap', data: [] }] }), null);
    assert.equal(mapChart({ xAxis: [{ type: 'time' }], yAxis: [{ type: 'value' }], series: [{ type: 'line', data: [['2026-01-01', 3]] }] }), null, 'time axes are pictures');
    assert.equal(mapChart(null), null);
});

test('a donut keeps its slice colours, hole and centre total', () => {
    const spec = mapChart({
        title: [{ text: '70', subtext: 'occupied', textStyle: { fontSize: 36, color: '#1F2937' }, subtextStyle: { fontSize: 22 } }],
        series: [{ type: 'pie', radius: ['55%', '78%'], data: [
            { name: 'Plaza 1', value: 15, itemStyle: { color: '#2E7D4F' } }, { name: 'Plaza 2', value: 26 }, { name: 'Plaza 3', value: 29 }] }],
        color: ['#111111', '#222222', '#333333'],
    }, 0.5);
    assert.equal(spec.types[0].type, 'doughnut');
    assert.deepEqual(spec.options.chartColors, ['2E7D4F', '222222', '333333']);
    assert.equal(spec.options.holeSize, 71);
    assert.equal(spec.overlay.text, '70');
    assert.equal(spec.overlay.size, 13.5);
    assert.ok(spec.options.layout && spec.options.layout.w < 1, 'plot area is fixed so the overlay lands on the hole');
    assert.equal(mapChart({ series: [{ type: 'pie', data: [{ name: 'x', value: -1 }] }] }), null, 'negative slices are not a pie');
});

test('a slide becomes native text, shapes, tables, charts and notes in a valid package', async () => {
    const pptx = new PptxGenJS();
    pptx.defineLayout({ name: 'T', width: 13.333, height: 7.5 });
    pptx.layout = 'T';
    const run = (text, extra = {}) => ({ text, color: 'rgb(30, 44, 79)', size: 30, weight: 600, bold: true, font: 'Poppins', spacing: 0, opacity: 1, ...extra });
    const scene = {
        background: { color: 'rgb(255, 255, 255)' },
        notes: 'Point at the occupancy figure first.',
        items: [
            { kind: 'rect', x: 10, y: 10, w: 400, h: 200, fill: 'rgb(248, 250, 252)', opacity: 1, radius: 12, line: { color: 'rgb(226, 232, 240)', width: 1 } },
            { kind: 'text', x: 20, y: 20, w: 380, h: 80, wrap: true, align: 'right', rtl: true, lang: 'ar', lineHeight: 40,
                runs: [run('مراجعة'), run(' المحفظة', { weight: 400, bold: false }), { br: true, soft: true }, run('٢٠٢٦')] },
            { kind: 'shape', shape: 'chevron', x: 500, y: 20, w: 200, h: 100, fill: 'rgb(216, 178, 95)', fillOpacity: 1, opacity: 1, stroke: null, strokeWidth: 0, rotation: 0 },
            { kind: 'connector', points: [{ x: 700, y: 70 }, { x: 800, y: 70 }, { x: 800, y: 200 }], color: 'rgb(100, 100, 100)', width: 2, dashed: false, start: false, end: true },
            { kind: 'table', x: 10, y: 300, w: 600, h: 90, colW: [300, 300], rowH: [30, 30, 30], rows: [
                [{ ...run(''), text: 'Building', fill: 'rgb(241, 245, 249)', align: 'left', pad: [6, 8, 6, 8], bottom: { color: 'rgb(226, 232, 240)', width: 1 }, colspan: 1, rowspan: 1 },
                    { ...run(''), text: 'Units', fill: null, align: 'right', pad: [6, 8, 6, 8], bottom: null, colspan: 1, rowspan: 1 }],
                [{ ...run(''), text: 'Plaza 1', fill: null, align: 'left', pad: [6, 8, 6, 8], bottom: null, colspan: 1, rowspan: 1 },
                    { ...run(''), text: '29', fill: null, align: 'right', pad: [6, 8, 6, 8], bottom: null, colspan: 1, rowspan: 1 }],
                [{ ...run(''), text: 'Total', fill: null, align: 'left', pad: [6, 8, 6, 8], bottom: null, colspan: 2, rowspan: 1 }],
            ] },
            { kind: 'chart', x: 640, y: 300, w: 560, h: 380, option: lineOption, scale: 2 / 3, cap: 'c1' },
            { kind: 'chart', x: 0, y: 0, w: 10, h: 10, option: { series: [{ type: 'gauge' }] }, scale: 1, cap: 'c2' },
            { kind: 'image', x: 0, y: 600, w: 32, h: 32, cap: 'c3' },
        ],
    };
    assert.deepEqual(capturesNeeded(scene), ['c2', 'c3'], 'only charts without a native form are pictured');
    const png = 'image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==';
    const stats = addSlide(pptx, scene, { c2: png, c3: png });
    assert.deepEqual(stats, { text: 1, shapes: 3, tables: 1, charts: 1, pictures: 2, skipped: 0 });

    const zip = await JSZip.loadAsync(await pptx.write({ outputType: 'nodebuffer' }));
    const slide = fixParagraphs(await zip.file('ppt/slides/slide1.xml').async('string'));
    for (const [, inner] of slide.matchAll(/<a:p>([\s\S]*?)<\/a:p>/g)) {
        assert.ok((inner.match(/<a:pPr\b/g) || []).length <= 1, 'one paragraph-properties element per paragraph');
        if (inner.includes('<a:pPr')) assert.match(inner, /^\s*<a:pPr\b/, 'and it comes first');
    }
    assert.match(slide, /<a:t>Building<\/a:t>/);
    assert.match(slide, /<a:t>مراجعة<\/a:t>/);
    assert.match(slide, /<a:br\/>/, 'the browser\'s line break is kept as a soft break');
    assert.match(slide, /rtl="1"/);
    assert.match(slide, /typeface="Poppins SemiBold"/);
    assert.match(slide, /prst="chevron"/);
    assert.match(slide, /prst="roundRect"/);
    assert.match(slide, /<a:tailEnd type="triangle"/, 'the connector ends in an arrowhead');
    assert.match(slide, /<a:tbl>/);
    assert.match(slide, /gridSpan="2"/);
    assert.match(slide, /bIns="0"/, 'text boxes have no inner padding');
    assert.ok(zip.file('ppt/charts/chart1.xml'), 'native chart part');
    const chart = await zip.file('ppt/charts/chart1.xml').async('string');
    assert.match(chart, /<c:lineChart>/);
    assert.match(chart, /<c:v>Income<\/c:v>/);
    assert.ok(Object.keys(zip.files).some((n) => /^ppt\/embeddings\/.+\.xlsx$/.test(n)), 'chart figures are editable in a data sheet');
    const notes = await zip.file('ppt/notesSlides/notesSlide1.xml').async('string');
    assert.match(notes, /Point at the occupancy figure first\./);
});
