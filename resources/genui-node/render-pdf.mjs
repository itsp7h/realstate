#!/usr/bin/env node
// GenUI PDF renderer. Usage: node render-pdf.mjs <job.json> <out.pdf>
// job.json: { payload, options, build_dir, css_dir, entry, chromium, timeout_ms, pdf: {landscape, margins, header, footer, page_numbers, page} }
import fs from 'node:fs/promises';
import { openPrintPage, readJob, esc } from './print-page.mjs';

const [, , jobPath, outPath] = process.argv;
if (!jobPath || !outPath) { console.error('usage: render-pdf.mjs <job.json> <out.pdf>'); process.exit(2); }
const job = await readJob(jobPath);
const started = Date.now();

let browser = null;
let exit = 0;
try {
    const opened = await openPrintPage(job, job.pdf?.page?.viewport || [794, 1123]);
    browser = opened.browser;
    const { page, ready, problems } = opened;

    const p = job.pdf || {};
    const m = { narrow: '10mm', normal: '14mm', wide: '20mm' }[p.margins || 'normal'];
    const small = 'font-family: Poppins, sans-serif; font-size: 7.5pt; color: #5D6880; width: 100%; padding: 0 14mm;'; // header/footer templates cannot read CSS variables
    if (p.page) {
        // Slides: edge to edge, the slide carries its own footer and number.
        // Page size comes from the document's own @page rule (Chromium would turn explicit sizes portrait).
        await page.pdf({ path: outPath, preferCSSPageSize: true, printBackground: true, margin: { top: 0, bottom: 0, left: 0, right: 0 }, displayHeaderFooter: false });
    } else await page.pdf({
        path: outPath, format: 'A4', landscape: !!p.landscape, printBackground: true, preferCSSPageSize: false,
        margin: { top: m, bottom: m, left: m, right: m },
        displayHeaderFooter: true,
        headerTemplate: `<div style="${small} display:flex; justify-content:space-between;"><span>${esc(p.header || '')}</span><span>${esc(p.confidentiality || '')}</span></div>`,
        footerTemplate: `<div style="${small} display:flex; justify-content:space-between;"><span>${esc(p.footer || '')}</span>${p.page_numbers === false ? '' : '<span><span class="pageNumber"></span> / <span class="totalPages"></span></span>'}</div>`,
    });
    const stat = await fs.stat(outPath);
    console.log(JSON.stringify({ ok: true, bytes: stat.size, ms: Date.now() - started, diagnostics: ready.diagnostics || [], problems }));
} catch (e) {
    console.log(JSON.stringify({ ok: false, error: String(e?.message || e).slice(0, 500) }));
    exit = 1;
} finally {
    await browser?.close();
}
process.exit(exit);
