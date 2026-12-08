#!/usr/bin/env node
// GenUI PDF renderer. Usage: node render-pdf.mjs <job.json> <out.pdf>
// job.json: { payload, options, build_dir, css_dir, entry, chromium, timeout_ms, pdf: {landscape, margins, header, footer, page_numbers} }
// Every request is answered from local files via interception on a fake
// origin, so the page has no network, no cookies and no app session.
import { chromium } from 'playwright-core';
import fs from 'node:fs/promises';
import path from 'node:path';

const [, , jobPath, outPath] = process.argv;
if (!jobPath || !outPath) { console.error('usage: render-pdf.mjs <job.json> <out.pdf>'); process.exit(2); }
const job = JSON.parse(await fs.readFile(jobPath, 'utf8'));
const ORIGIN = 'https://genui.print';
const started = Date.now();

const manifest = JSON.parse(await fs.readFile(path.join(job.build_dir, 'manifest.json'), 'utf8'));
const entry = manifest[job.entry];
if (!entry) { console.error(`entry ${job.entry} missing from manifest`); process.exit(3); }
// CSS shared with other entries lives on imported chunks: collect it recursively.
const cssFiles = [];
(function collect(chunk, seen = new Set()) {
    if (!chunk || seen.has(chunk.file)) return;
    seen.add(chunk.file);
    for (const imp of chunk.imports || []) collect(manifest[imp], seen);
    for (const c of chunk.css || []) if (!cssFiles.includes(c)) cssFiles.push(c);
})(entry);
const esc = (s) => String(s ?? '').replace(/[&<>"]/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]));
const json = JSON.stringify({ payload: job.payload, options: job.options || {} }).replace(/</g, '\\u003c');

const html = `<!DOCTYPE html><html lang="en"><head><meta charset="utf-8"><title>${esc(job.payload?.definition?.meta?.title)}</title>
<link rel="stylesheet" href="${ORIGIN}/css/app-core.css">
${cssFiles.map((f) => `<link rel="stylesheet" href="${ORIGIN}/build/${f}">`).join('\n')}
<script>window.__GENUI_PRINT__ = ${json};</script>
<script type="module" src="${ORIGIN}/build/${entry.file}"></script></head><body></body></html>`;

const types = { '.js': 'text/javascript', '.css': 'text/css', '.woff2': 'font/woff2', '.woff': 'font/woff', '.ttf': 'font/ttf', '.svg': 'image/svg+xml', '.png': 'image/png', '.jpg': 'image/jpeg', '.webp': 'image/webp' };

const browser = await chromium.launch({ executablePath: job.chromium, args: ['--no-sandbox', '--disable-gpu', '--font-render-hinting=none'] });
let exit = 0;
try {
    const vp = job.pdf?.page?.viewport || [794, 1123];
    const page = await (await browser.newContext({ viewport: { width: vp[0], height: vp[1] }, javaScriptEnabled: true, offline: false })).newPage();
    const problems = [];
    page.on('pageerror', (e) => problems.push(`pageerror: ${e.message}`));
    page.on('console', (m) => { if (m.type() === 'error') problems.push(`console: ${m.text()}`); });
    await page.route('**/*', async (route) => {
        const url = new URL(route.request().url());
        if (url.origin !== ORIGIN) return route.abort(); // no network, ever
        if (url.pathname === '/' ) return route.fulfill({ status: 200, contentType: 'text/html', body: html });
        let file = null;
        if (url.pathname.startsWith('/build/')) file = path.join(job.build_dir, url.pathname.slice(7));
        else if (url.pathname.startsWith('/css/')) file = path.join(job.css_dir, url.pathname.slice(5));
        const root = url.pathname.startsWith('/build/') ? job.build_dir : job.css_dir;
        if (!file || !path.resolve(file).startsWith(path.resolve(root))) return route.fulfill({ status: 404, body: '' });
        try {
            return route.fulfill({ status: 200, contentType: types[path.extname(file)] || 'application/octet-stream', body: await fs.readFile(file) });
        } catch { return route.fulfill({ status: 404, body: '' }); }
    });
    await page.goto(`${ORIGIN}/`, { waitUntil: 'load', timeout: job.timeout_ms || 60000 });
    await page.waitForFunction(() => window.__GENUI_READY__, null, { timeout: job.timeout_ms || 60000 });
    const ready = await page.evaluate(() => window.__GENUI_READY__);
    if (ready.error) throw new Error(`render error: ${ready.error}`);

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
    await browser.close();
}
process.exit(exit);
