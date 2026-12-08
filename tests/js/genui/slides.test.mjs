import { test } from 'node:test';
import assert from 'node:assert/strict';
import { scaleOption } from '../../../resources/js/genui/components/charts.js';
import { canvasSize, CANVAS_W } from '../../../resources/js/genui/slides.js';
import { TEXT_SIZES } from '../../../resources/js/genui/components/slide.js';
import fs from 'node:fs';

test('canvas is 1920 wide and follows the aspect ratio', () => {
    assert.equal(CANVAS_W, 1920);
    assert.deepEqual(canvasSize({ settings: { aspect_ratio: '16:9' } }), { W: 1920, H: 1080 });
    assert.deepEqual(canvasSize({ settings: { aspect_ratio: '4:3' } }), { W: 1920, H: 1440 });
    assert.deepEqual(canvasSize({}), { W: 1920, H: 1080 }, 'defaults to 16:9');
    assert.deepEqual(canvasSize({ settings: { aspect_ratio: 'odd' } }), { W: 1920, H: 1080 });
});

test('slide text sizes match the server-side fit check', () => {
    const php = fs.readFileSync(new URL('../../../app/GenUI/Presentation/SlideLayoutValidator.php', import.meta.url), 'utf8');
    const m = php.match(/'text_block' => \[([^\]]+)\]/);
    const server = Object.fromEntries([...m[1].matchAll(/'(\w+)' => (\d+)/g)].map(([, k, v]) => [k, Number(v)]));
    assert.deepEqual(TEXT_SIZES, server);
});

test('scaleOption scales text, marks and plot offsets but not data', () => {
    const o = {
        textStyle: { fontSize: 11 },
        legend: { itemWidth: 10, itemGap: 12, top: 0 },
        grid: { left: 8, right: 8, top: 36, bottom: 4, containLabel: true },
        xAxis: { axisLabel: { fontSize: 11, width: 80, overflow: 'truncate' }, nameGap: 20 },
        series: [{ type: 'line', lineWidth: 2, symbolSize: 4, data: [10, 20, 30], barWidth: 12 }],
        visualMap: { width: 300 },
    };
    scaleOption(o, 2);
    assert.equal(o.textStyle.fontSize, 22);
    assert.equal(o.legend.itemWidth, 20);
    assert.deepEqual([o.grid.left, o.grid.top, o.grid.bottom], [16, 72, 8]);
    assert.equal(o.grid.containLabel, true);
    assert.equal(o.xAxis.axisLabel.width, 160, 'label boxes scale');
    assert.equal(o.xAxis.nameGap, 40);
    assert.deepEqual(o.series[0].data, [10, 20, 30], 'data is untouched');
    assert.equal(o.series[0].lineWidth, 4);
    assert.equal(o.visualMap.width, 300, 'component widths without overflow stay');
});

test('scaleOption is a no-op at scale 1', () => {
    const o = { textStyle: { fontSize: 11 }, grid: { top: 36 } };
    assert.deepEqual(scaleOption(structuredClone(o), 1), o);
    assert.deepEqual(scaleOption(structuredClone(o), undefined), o);
});
