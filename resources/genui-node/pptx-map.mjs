// Turns a scene (pptx-scene.mjs) into PowerPoint objects with PptxGenJS.
// Pure functions apart from the pptx/slide objects passed in; unit-tested in
// tests/js/genui/pptx-map.test.mjs.
//
// Units in: page px on a 7.5in-tall slide (96 px per inch, 0.75 pt per px).

export const IN = (px) => Math.round((px / 96) * 10000) / 10000;
export const PT = (px) => Math.round(px * 0.75 * 100) / 100;

/** CSS colour → { hex: 'RRGGBB', alpha: 0..1 } or null. Handles #hex, rgb(), rgba(), color(srgb …). */
export function parseColor(css) {
    if (!css || typeof css !== 'string') return null;
    const c = css.trim().toLowerCase();
    if (c === 'none' || c === 'transparent') return null;
    const hex2 = (n) => Math.max(0, Math.min(255, Math.round(n))).toString(16).padStart(2, '0').toUpperCase();
    let m = c.match(/^#([0-9a-f]{3,8})$/);
    if (m) {
        let h = m[1];
        if (h.length <= 4) h = [...h].map((x) => x + x).join('');
        return { hex: h.slice(0, 6).toUpperCase(), alpha: h.length === 8 ? parseInt(h.slice(6), 16) / 255 : 1 };
    }
    m = c.match(/^rgba?\(\s*([\d.]+)[\s,]+([\d.]+)[\s,]+([\d.]+)(?:\s*[,/]\s*([\d.]+%?))?\s*\)$/);
    if (m) {
        const a = m[4] === undefined ? 1 : (m[4].endsWith('%') ? parseFloat(m[4]) / 100 : parseFloat(m[4]));
        return { hex: hex2(+m[1]) + hex2(+m[2]) + hex2(+m[3]), alpha: a };
    }
    m = c.match(/^color\(srgb\s+([-\d.e]+)\s+([-\d.e]+)\s+([-\d.e]+)(?:\s*\/\s*([\d.]+%?))?\s*\)$/);
    if (m) {
        const a = m[4] === undefined ? 1 : (m[4].endsWith('%') ? parseFloat(m[4]) / 100 : parseFloat(m[4]));
        return { hex: hex2(+m[1] * 255) + hex2(+m[2] * 255) + hex2(+m[3] * 255), alpha: a };
    }
    return null;
}

const transparency = (alpha) => Math.round((1 - Math.max(0, Math.min(1, alpha))) * 100);

/** PptxGenJS fill from a CSS colour and an extra opacity; null when invisible. */
export function fillOf(css, opacity = 1) {
    const col = parseColor(css);
    if (!col || col.alpha * opacity <= 0.01) return null;
    return { color: col.hex, transparency: transparency(col.alpha * opacity) };
}

// ── charts ───────────────────────────────────────────────────────────────────

const PIE_PLOT = { x: 0.03, y: 0.06, w: 0.6, h: 0.88 };

const num = (d) => {
    const v = d !== null && typeof d === 'object' && !Array.isArray(d) ? d.value : d;
    if (Array.isArray(v)) return null;
    const n = typeof v === 'number' ? v : (typeof v === 'string' && v.trim() !== '' && v !== '-' ? Number(v) : NaN);
    return Number.isFinite(n) ? n : null;
};
const first = (x) => (Array.isArray(x) ? x[0] : x) || {};
const colorOf = (c) => (typeof c === 'string' ? parseColor(c)?.hex : null);

/**
 * ECharts option (chart.getOption()) → native PowerPoint chart, or null when
 * the chart has no faithful native equivalent (it is then placed as a picture).
 * `k` converts the option's canvas px to page px.
 * @returns {{ types: Array<{type:string, data:Array, options:object}>, options: object } | null}
 */
export function mapChart(opt, k = 1) {
    if (!opt || !Array.isArray(opt.series) || !opt.series.length) return null;
    const series = opt.series.filter((s) => s && s.type);
    if (!series.length) return null;
    const palette = (opt.color || []).map(colorOf).filter(Boolean);
    const fontPt = (px, fallback) => PT((typeof px === 'number' ? px : fallback) * k);
    const legend = first(opt.legend);
    const showLegend = legend.show !== false && series.length > 1;
    const legendPos = (typeof legend.top === 'number' || legend.top === 'top' || legend.top === 0) && legend.bottom === undefined ? 't' : 'b';
    const textStyle = first(opt.textStyle);
    const font = (typeof textStyle.fontFamily === 'string' ? textStyle.fontFamily.split(',')[0].replace(/["']/g, '').trim() : null) || 'Poppins';

    if (series.every((s) => s.type === 'pie')) {
        if (series.length !== 1) return null;
        const s = series[0];
        const rows = (s.data || []).map((d, i) => ({ name: String(d?.name ?? i + 1), value: num(d), color: colorOf(d?.itemStyle?.color) || palette[i % (palette.length || 1)] }))
            .filter((r) => r.value !== null);
        if (!rows.length || rows.some((r) => r.value < 0)) return null;
        const radius = Array.isArray(s.radius) ? s.radius : [0, s.radius];
        const inner = parseFloat(radius[0]) || 0;
        const outer = parseFloat(radius[1]) || 100;
        const doughnut = inner > 0;
        // A donut's centre total and caption are an ECharts title: rebuilt as text over the hole.
        const title = first(opt.title);
        const overlay = doughnut && title.text ? {
            text: String(title.text), subtext: title.subtext ? String(title.subtext) : '',
            size: PT((title.textStyle?.fontSize || 18) * k), subSize: PT((title.subtextStyle?.fontSize || 11) * k),
            color: colorOf(title.textStyle?.color) || '1F2937', subColor: colorOf(title.subtextStyle?.color) || '6B7280',
            font,
        } : null;
        return {
            types: [{ type: doughnut ? 'doughnut' : 'pie', data: [{ name: s.name || 'Series 1', labels: rows.map((r) => r.name), values: rows.map((r) => r.value) }], options: {} }],
            options: {
                chartColors: rows.map((r) => r.color || '888888'),
                holeSize: doughnut ? Math.max(10, Math.min(90, Math.round((inner / outer) * 100))) : undefined,
                showLegend: true, legendPos: 'r', legendFontSize: fontPt(legend.textStyle?.fontSize, 12), legendColor: colorOf(legend.textStyle?.color) || undefined, legendFontFace: font,
                // The browser labels each slice with its share; formatter functions do not survive, so say it natively.
                showPercent: true, showValue: false, showLabel: false, dataLabelFontSize: fontPt(first(s.label).fontSize, 11), dataLabelColor: 'FFFFFF',
                dataLabelPosition: doughnut ? undefined : 'bestFit',
                firstSliceAng: typeof s.startAngle === 'number' ? (450 - s.startAngle) % 360 : 0,
                // Fixed plot area (legend to its right), so the hole's centre is known for the overlay.
                layout: { ...PIE_PLOT },
            },
            overlay,
        };
    }

    if (!series.every((s) => s.type === 'bar' || s.type === 'line')) return null;
    const xa = first(opt.xAxis);
    const ya = first(opt.yAxis);
    const horizontal = ya.type === 'category';
    const cat = horizontal ? ya : xa;
    const val = horizontal ? xa : ya;
    if (cat.type !== 'category' || !Array.isArray(cat.data)) return null;
    if (Array.isArray(opt.yAxis) && opt.yAxis.length > 2) return null;
    const labels = cat.data.map((d) => String(d !== null && typeof d === 'object' ? (d.value ?? '') : (d ?? '')));
    const secondary = (s) => (horizontal ? s.xAxisIndex : s.yAxisIndex) === 1;
    const groups = [];
    series.forEach((s, i) => {
        const kind = s.type === 'bar' ? 'bar' : (s.areaStyle ? 'area' : 'line');
        const values = labels.map((_, j) => num((s.data || [])[j]));
        const color = colorOf(s.itemStyle?.color) || colorOf(s.lineStyle?.color) || colorOf(s.color) || palette[i % (palette.length || 1)] || '888888';
        const key = `${kind}|${s.stack ? 'stack' : 'plain'}|${secondary(s) ? 2 : 1}`;
        let g = groups.find((x) => x.key === key);
        if (!g) groups.push(g = { key, kind, stacked: !!s.stack, secondary: secondary(s), series: [] });
        g.series.push({ name: s.name || `Series ${i + 1}`, labels, values: values.map((v) => (v === null ? '' : v)), color, s });
    });
    if (series.some((s) => (s.data || []).some((d) => Array.isArray(d) || (d && Array.isArray(d.value))))) return null;

    const axisLabel = first(val.axisLabel);
    const catLabel = first(cat.axisLabel);
    const split = first(val.splitLine);
    const gridColor = colorOf(first(split.lineStyle).color);
    const percent = series.some((s) => s.stack) && val.max === 100 && series.every((s) => s.type === 'bar');
    const lbl = first(series[0].label);
    const allInt = series.every((s) => (s.data || []).every((d) => { const n = num(d); return n === null || Number.isInteger(n); }));

    const types = groups.map((g) => ({
        type: g.kind,
        data: g.series.map(({ name, labels: l, values }) => ({ name, labels: l, values })),
        options: {
            chartColors: g.series.map((x) => x.color),
            barDir: horizontal ? 'bar' : 'col',
            barGrouping: g.kind === 'bar' ? (g.stacked ? (percent ? 'percentStacked' : 'stacked') : 'clustered') : (g.stacked ? 'stacked' : 'standard'),
            secondaryValAxis: g.secondary || undefined,
            secondaryCatAxis: g.secondary || undefined,
            lineSize: g.kind === 'line' ? Math.max(1, Math.round(PT((first(g.series[0].s.lineStyle).width || 2) * k))) : undefined,
            lineDataSymbol: g.kind === 'line' && g.series[0].s.showSymbol !== false ? 'circle' : 'none',
            lineDataSymbolSize: 6,
        },
    }));
    const valAxis = {
        valAxisLabelColor: colorOf(axisLabel.color) || '6B7280', valAxisLabelFontSize: fontPt(axisLabel.fontSize, 12), valAxisLabelFontFace: font,
        valAxisLineShow: false,
        valGridLine: split.show === false ? { style: 'none' } : { color: gridColor || 'E5E7EB', style: 'solid', size: 0.75 },
        valAxisLabelFormatCode: percent ? '0"%"' : (allInt ? '#,##0' : '#,##0.##'),
    };
    return {
        types,
        options: {
            barGapWidthPct: 60,
            catAxisLabelColor: colorOf(catLabel.color) || '6B7280', catAxisLabelFontSize: fontPt(catLabel.fontSize, 12), catAxisLabelFontFace: font,
            catAxisLineShow: true, catAxisLineColor: gridColor || 'D1D5DB',
            catGridLine: { style: 'none' },
            catAxisOrientation: cat.inverse ? 'maxMin' : 'minMax',
            valAxisOrientation: val.inverse ? 'maxMin' : 'minMax',
            ...valAxis,
            ...(groups.some((g) => g.secondary) ? { valAxes: [valAxis, { ...valAxis, valGridLine: { style: 'none' } }], catAxes: [{ catAxisTitle: '' }, { catAxisHidden: true }] } : {}),
            showLegend, legendPos, legendFontSize: fontPt(legend.textStyle?.fontSize, 12), legendColor: colorOf(legend.textStyle?.color) || undefined, legendFontFace: font,
            showValue: lbl.show === true, dataLabelFontSize: fontPt(lbl.fontSize, 11), dataLabelColor: colorOf(lbl.color) || undefined,
            dataLabelFormatCode: allInt ? '#,##0' : '#,##0.##',
        },
    };
}

// ── slides ───────────────────────────────────────────────────────────────────

const SHAPES = { rect: 'rect', rounded: 'roundRect', ellipse: 'ellipse', line: 'line', arrow: 'rightArrow', chevron: 'chevron', triangle: 'triangle' };
const LANGS = { ar: 'ar-SA', en: 'en-US' };

// Office installs extra weights as their own families ("Poppins SemiBold"), so
// keep the browser's weight instead of turning everything 600+ into Bold.
const WEIGHT_FACES = { Poppins: { 500: 'Poppins Medium', 600: 'Poppins SemiBold' } };
export function fontFace(font, weight = 400, bold = false) {
    const f = font || 'Poppins';
    const named = WEIGHT_FACES[f]?.[Math.round(weight / 100) * 100];
    return named ? { face: named, bold: false } : { face: f, bold: weight >= 700 || (bold && weight >= 600 && !WEIGHT_FACES[f]) };
}

function textRuns(runs, rtl = false) {
    const out = [];
    let soft = false;
    for (const r of runs) {
        if (r.br && r.soft) { soft = out.length > 0; continue; }
        if (r.br) {
            if (out.length) out[out.length - 1].options.breakLine = true;
            soft = false;
            continue;
        }
        const col = parseColor(r.color) || { hex: '000000', alpha: 1 };
        const ff = fontFace(r.font, r.weight, r.bold);
        out.push({ text: r.text, options: {
            fontFace: ff.face, fontSize: Math.max(1, PT(r.size)), color: col.hex,
            transparency: transparency(col.alpha * (r.opacity ?? 1)) || undefined,
            bold: ff.bold || undefined, italic: r.italic || undefined,
            underline: r.underline ? { style: r.underlineHeavy ? 'heavy' : 'sng' } : undefined,
            charSpacing: r.spacing ? PT(r.spacing) : undefined,
            softBreakBefore: soft || undefined,
            rtlMode: rtl || undefined,
        } });
        soft = false;
    }
    return out;
}

/**
 * Adds one scene slide. `pictures` maps capture ids to 'image/png;base64,…'
 * data. Returns counts of what was made editable and what became a picture.
 */
export function addSlide(pptx, scene, pictures) {
    const slide = pptx.addSlide();
    const stats = { text: 0, shapes: 0, tables: 0, charts: 0, pictures: 0, skipped: 0 };
    if (scene.background?.cap && pictures[scene.background.cap]) slide.background = { data: pictures[scene.background.cap] };
    else {
        const bg = parseColor(scene.background?.color);
        if (bg) slide.background = { color: bg.hex };
    }
    const geo = (it) => ({ x: IN(it.x), y: IN(it.y), w: IN(Math.max(it.w, 0.5)), h: IN(Math.max(it.h, 0.5)) });

    for (const it of scene.items) {
        if (it.kind === 'rect') {
            const fill = fillOf(it.fill, it.opacity);
            const line = it.line ? fillOf(it.line.color, it.opacity) : null;
            if (!fill && !line) continue;
            const radius = Math.min(it.radius || 0, it.w / 2, it.h / 2);
            slide.addShape(radius > 0.5 ? 'roundRect' : 'rect', {
                ...geo(it), rectRadius: radius > 0.5 ? IN(radius) : undefined,
                fill: fill || { type: 'none' },
                line: line ? { color: line.color, transparency: line.transparency, width: Math.max(0.25, PT(it.line.width)) } : { type: 'none' },
            });
            stats.shapes++;
        } else if (it.kind === 'text') {
            const runs = textRuns(it.runs, it.rtl);
            if (!runs.length) continue;
            const g = geo(it);
            // Fonts measure a little differently in PowerPoint: single lines get room to breathe instead of wrapping.
            {
                const extra = Math.max(0.08, g.w * (it.wrap ? 0.04 : 0.06));
                if (it.align === 'center') g.x -= extra / 2;
                else if (it.align === 'right') g.x -= extra;
                g.w += extra;
            }
            slide.addText(runs, {
                ...g, inset: 0, valign: 'top', align: it.align === 'justify' ? 'justify' : (it.align || 'left'), wrap: !!it.wrap, fit: 'none',
                lineSpacing: it.lineHeight ? PT(it.lineHeight) : undefined, paraSpaceBefore: 0, paraSpaceAfter: 0,
                rtlMode: it.rtl || undefined, lang: LANGS[it.lang] || it.lang || undefined,
            });
            stats.text++;
        } else if (it.kind === 'shape') {
            const fill = it.fill ? fillOf(it.fill, it.opacity * (it.fillOpacity ?? 1)) : null;
            const stroke = it.stroke ? fillOf(it.stroke, it.opacity) : null;
            const type = SHAPES[it.shape] || 'rect';
            const g = geo(it);
            if (type === 'line') {
                slide.addShape('line', { x: g.x, y: g.y + g.h / 2, w: g.w, h: 0, line: { color: (stroke || fill || { color: '888888' }).color, width: Math.max(0.5, PT(it.strokeWidth || 2)) }, rotate: it.rotation || undefined });
            } else {
                slide.addShape(type, { ...g, fill: fill || { type: 'none' }, rotate: it.rotation || undefined,
                    rectRadius: type === 'roundRect' ? Math.min(g.w, g.h) * 0.08 : undefined,
                    line: stroke ? { color: stroke.color, transparency: stroke.transparency, width: Math.max(0.25, PT(it.strokeWidth)) } : { type: 'none' } });
            }
            stats.shapes++;
        } else if (it.kind === 'connector') {
            const col = fillOf(it.color) || { color: '888888' };
            const pts = it.points;
            for (let i = 1; i < pts.length; i++) {
                const a = pts[i - 1], b = pts[i];
                if (Math.abs(b.x - a.x) < 0.01 && Math.abs(b.y - a.y) < 0.01) continue;
                slide.addShape('line', {
                    x: IN(Math.min(a.x, b.x)), y: IN(Math.min(a.y, b.y)), w: IN(Math.abs(b.x - a.x)), h: IN(Math.abs(b.y - a.y)),
                    flipH: b.x < a.x || undefined, flipV: b.y < a.y || undefined,
                    line: { color: col.color, transparency: col.transparency, width: Math.max(0.5, PT(it.width)), dashType: it.dashed ? 'dash' : 'solid',
                        beginArrowType: i === 1 && it.start ? 'triangle' : undefined, endArrowType: i === pts.length - 1 && it.end ? 'triangle' : undefined },
                });
            }
            stats.shapes++;
        } else if (it.kind === 'table') {
            const total = it.colW.reduce((a, b) => a + b, 0) || it.w;
            const rows = it.rows.map((cells) => cells.map((c) => {
                const col = parseColor(c.color) || { hex: '000000', alpha: 1 };
                const bottom = c.bottom ? fillOf(c.bottom.color) : null;
                const none = { type: 'none' };
                const ff = fontFace(c.font, c.weight, c.bold);
                return { text: c.text, options: {
                    fontFace: ff.face, fontSize: Math.max(1, PT(c.size)), color: col.hex, bold: ff.bold || undefined, italic: c.italic || undefined,
                    fill: fillOf(c.fill) || undefined, align: c.align || 'left', valign: 'middle', rtlMode: c.rtl || undefined,
                    colspan: c.colspan > 1 ? c.colspan : undefined, rowspan: c.rowspan > 1 ? c.rowspan : undefined,
                    margin: c.pad.map((p) => Math.min(0.9, IN(p))),
                    border: [none, none, bottom ? { type: 'solid', color: bottom.color, pt: Math.max(0.25, PT(c.bottom.width)) } : none, none],
                } };
            }));
            slide.addTable(rows, { x: IN(it.x), y: IN(it.y), w: IN(it.w), colW: it.colW.map((w) => IN((w / total) * it.w)), rowH: it.rowH.map(IN), autoPage: false });
            stats.tables++;
        } else if (it.kind === 'chart') {
            const spec = mapChart(it.option, it.scale || 1);
            if (spec) {
                const g = geo(it);
                const common = { ...g, ...spec.options, plotArea: { fill: { color: 'FFFFFF', transparency: 100 } }, chartArea: { fill: { color: 'FFFFFF', transparency: 100 } } };
                if (spec.types.length === 1) {
                    const t = spec.types[0];
                    slide.addChart(t.type, t.data, { ...common, ...t.options });
                } else {
                    slide.addChart(spec.types.map((t) => ({ type: t.type, data: t.data, options: t.options })), common);
                }
                if (spec.overlay) {
                    // Centred on the hole: the plot area is fixed (PIE_PLOT) and a pie is centred in it.
                    const o = spec.overlay;
                    const L = spec.options.layout;
                    const plotW = g.w * L.w;
                    const cx = g.x + g.w * (L.x + L.w / 2), cy = g.y + g.h * (L.y + L.h / 2);
                    const hTxt = (o.size + (o.subtext ? o.subSize + 2 : 0)) * 1.25 / 72;
                    const runs = [{ text: o.text, options: { fontFace: o.font, fontSize: o.size, color: o.color, bold: true, breakLine: !!o.subtext } }];
                    if (o.subtext) runs.push({ text: o.subtext, options: { fontFace: o.font, fontSize: o.subSize, color: o.subColor } });
                    slide.addText(runs, { x: cx - plotW * 0.25, y: cy - hTxt / 2, w: plotW * 0.5, h: hTxt, inset: 0, align: 'center', valign: 'middle', fit: 'none', paraSpaceBefore: 0, paraSpaceAfter: 0 });
                }
                stats.charts++;
            } else if (pictures[it.cap]) {
                slide.addImage({ data: pictures[it.cap], ...geo(it) });
                stats.pictures++;
            } else stats.skipped++;
        } else if (it.kind === 'image') {
            if (pictures[it.cap]) {
                slide.addImage({ data: pictures[it.cap], ...geo(it) });
                stats.pictures++;
            } else stats.skipped++;
        }
    }
    if (scene.notes) slide.addNotes(scene.notes);
    return stats;
}

/**
 * PptxGenJS writes an <a:pPr> before every run of a paragraph; the schema
 * allows one, first. Keep the leading one (all runs here share it), so
 * PowerPoint never offers to repair the file.
 */
export function fixParagraphs(xml) {
    const PPR = /<a:pPr\b[^>]*?(?:\/>|>[\s\S]*?<\/a:pPr>)/g;
    return xml.replace(/<a:p>([\s\S]*?)<\/a:p>/g, (whole, inner) => {
        let first = true;
        const lead = inner.match(/^\s*<a:pPr\b/) !== null;
        const body = inner.replace(PPR, (m) => {
            if (first && lead) { first = false; return m; }
            first = false;
            return '';
        });
        return `<a:p>${body}</a:p>`;
    });
}

/** Which charts in a scene need a picture (no native equivalent). */
export function capturesNeeded(scene) {
    const ids = [];
    if (scene.background?.cap) ids.push(scene.background.cap);
    for (const it of scene.items) {
        if (it.kind === 'image') ids.push(it.cap);
        if (it.kind === 'chart' && !mapChart(it.option, it.scale || 1)) ids.push(it.cap);
    }
    return ids;
}
