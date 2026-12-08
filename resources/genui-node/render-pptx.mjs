#!/usr/bin/env node
// GenUI PowerPoint renderer. Usage: node render-pptx.mjs <job.json> <out.pptx>
// The deck is laid out by the same renderer as the browser (print page,
// slides layout), then every slide is rebuilt from what Chromium drew:
// text, boxes, lines, tables and common charts as native, editable
// PowerPoint objects; anything with no native equivalent (gauges, maps,
// icons, gradient backgrounds) as a sharp picture of exactly that part.
import fs from 'node:fs/promises';
import PptxGenJS from 'pptxgenjs';
import JSZip from 'jszip';
import { openPrintPage, readJob } from './print-page.mjs';
import { collectScene } from './pptx-scene.mjs';
import { addSlide, capturesNeeded, fixParagraphs } from './pptx-map.mjs';

const [, , jobPath, outPath, scenePath] = process.argv;
if (!jobPath || !outPath) { console.error('usage: render-pptx.mjs <job.json> <out.pptx> [scene.json]'); process.exit(2); }
const job = await readJob(jobPath);
const started = Date.now();

// While capturing one part, everything else is invisible and the page is transparent.
const CAPTURE_CSS = `
html.gx-capturing, html.gx-capturing body, html.gx-capturing .gx-print-deck, html.gx-capturing .gx-print-slide { background: transparent !important; }
html.gx-capturing body * { visibility: hidden !important; }
html.gx-capturing [data-gx-cap-on], html.gx-capturing [data-gx-cap-on] * { visibility: visible !important; }
html.gx-capturing .gx-slide[data-gx-cap-on] * { visibility: hidden !important; }
html.gx-capturing .gx-slide[data-gx-cap-on] > .gx-slide-bgimg { visibility: visible !important; }
html.gx-capturing [data-gx-deco-on] *::before, html.gx-capturing [data-gx-deco-on] *::after,
html.gx-capturing [data-gx-deco-on]::before, html.gx-capturing [data-gx-deco-on]::after { visibility: visible !important; }
html.gx-capturing [data-gx-deco-on] i[class*="fa-"]::before { visibility: hidden !important; }
`;

let browser = null;
let exit = 0;
try {
    const vp = job.pptx?.viewport || [1280, 720];
    const opened = await openPrintPage(job, vp, 3);
    browser = opened.browser;
    const { page, ready, problems } = opened;

    const scene = await page.evaluate(collectScene);
    if (scenePath) await fs.writeFile(scenePath, JSON.stringify(scene, null, 1));

    await page.addStyleTag({ content: CAPTURE_CSS });
    const pictures = {};
    for (const s of scene) {
        for (const id of capturesNeeded(s)) {
            if (pictures[id]) continue;
            const isBg = s.background?.cap === id;
            const attr = id.startsWith('d') ? 'data-gx-deco' : 'data-gx-cap';
            await page.evaluate(([a, cid]) => {
                document.documentElement.classList.add('gx-capturing');
                document.querySelector(`[${a}="${cid}"]`)?.setAttribute(`${a}-on`, '');
            }, [attr, id]);
            // Clip to the part's own box (a decorations target is itself hidden, so no element screenshot).
            const clip = await page.evaluate(([a, cid]) => {
                const el = document.querySelector(`[${a}="${cid}"]`);
                el.scrollIntoView({ block: 'center' });
                const r = el.getBoundingClientRect();
                return { x: Math.max(0, r.left), y: Math.max(0, r.top), width: Math.max(1, Math.min(r.width, innerWidth - Math.max(0, r.left))), height: Math.max(1, Math.min(r.height, innerHeight - Math.max(0, r.top))) };
            }, [attr, id]);
            const buf = isBg
                ? await page.screenshot({ clip, type: 'jpeg', quality: 88, animations: 'disabled' })
                : await page.screenshot({ clip, type: 'png', omitBackground: true, animations: 'disabled' });
            pictures[id] = `${isBg ? 'image/jpeg' : 'image/png'};base64,${buf.toString('base64')}`;
            await page.evaluate(([a, cid]) => {
                document.querySelector(`[${a}="${cid}"]`)?.removeAttribute(`${a}-on`);
                document.documentElement.classList.remove('gx-capturing');
            }, [attr, id]);
        }
    }

    const def = job.payload?.definition || {};
    const meta = def.meta || {};
    const pptx = new PptxGenJS();
    const height = 7.5;
    const width = Math.round((vp[0] / vp[1]) * height * 1000) / 1000;
    pptx.defineLayout({ name: 'GENUI', width, height });
    pptx.layout = 'GENUI';
    pptx.title = meta.title || 'Presentation';
    pptx.subject = meta.description || meta.purpose || '';
    pptx.company = job.payload?.branding?.organization || '';
    pptx.author = job.payload?.branding?.organization || '';
    if (meta.language === 'ar') pptx.rtlMode = true;
    pptx.theme = { headFontFace: 'Poppins', bodyFontFace: 'Poppins' };

    const totals = { text: 0, shapes: 0, tables: 0, charts: 0, pictures: 0, skipped: 0 };
    for (const s of scene) {
        const st = addSlide(pptx, s, pictures);
        for (const k of Object.keys(totals)) totals[k] += st[k];
    }
    const zip = await JSZip.loadAsync(await pptx.write({ outputType: 'nodebuffer' }));
    for (const name of Object.keys(zip.files).filter((n) => /^ppt\/(slides|notesSlides)\/[^/]+\.xml$/.test(n))) {
        zip.file(name, fixParagraphs(await zip.file(name).async('string')));
    }
    const buf = await zip.generateAsync({ type: 'nodebuffer', compression: 'DEFLATE', mimeType: 'application/vnd.openxmlformats-officedocument.presentationml.presentation' });
    await fs.writeFile(outPath, buf);
    console.log(JSON.stringify({ ok: true, bytes: buf.length, ms: Date.now() - started, slides: scene.length, objects: totals, diagnostics: ready.diagnostics || [], problems }));
} catch (e) {
    console.log(JSON.stringify({ ok: false, error: String(e?.message || e).slice(0, 500) }));
    exit = 1;
} finally {
    await browser?.close();
}
process.exit(exit);
