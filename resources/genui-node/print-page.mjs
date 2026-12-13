// Shared by render-pdf.mjs and render-pptx.mjs: opens the GenUI print page in
// headless Chromium. Every request is answered from local files via
// interception on a fake origin, so the page has no network, no cookies and
// no app session — it can only show the frozen payload it was given.
import { chromium } from 'playwright-core';
import fs from 'node:fs/promises';
import path from 'node:path';

export const ORIGIN = 'https://genui.print';
export const esc = (s) => String(s ?? '').replace(/[&<>"]/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]));

const TYPES = { '.js': 'text/javascript', '.css': 'text/css', '.woff2': 'font/woff2', '.woff': 'font/woff', '.ttf': 'font/ttf', '.svg': 'image/svg+xml', '.png': 'image/png', '.jpg': 'image/jpeg', '.webp': 'image/webp' };

export async function readJob(jobPath) {
    return JSON.parse(await fs.readFile(jobPath, 'utf8'));
}

/**
 * @param job { payload, options, build_dir, css_dir, entry, chromium, timeout_ms }
 * @param viewport [width, height]
 * @param scale deviceScaleFactor (PPTX captures use 3 for sharp pictures)
 * @returns { browser, page, ready, problems }
 */
export async function openPrintPage(job, viewport, scale = 1) {
    const manifest = JSON.parse(await fs.readFile(path.join(job.build_dir, 'manifest.json'), 'utf8'));
    const entry = manifest[job.entry];
    if (!entry) throw new Error(`entry ${job.entry} missing from manifest`);
    // CSS shared with other entries lives on imported chunks: collect it recursively.
    const cssFiles = [];
    (function collect(chunk, seen = new Set()) {
        if (!chunk || seen.has(chunk.file)) return;
        seen.add(chunk.file);
        for (const imp of chunk.imports || []) collect(manifest[imp], seen);
        for (const c of chunk.css || []) if (!cssFiles.includes(c)) cssFiles.push(c);
    })(entry);
    const json = JSON.stringify({ payload: job.payload, options: job.options || {} }).replace(/</g, '\\u003c');
    const html = `<!DOCTYPE html><html lang="en"><head><meta charset="utf-8"><title>${esc(job.payload?.definition?.meta?.title)}</title>
<link rel="stylesheet" href="${ORIGIN}/css/app-core.css">
${cssFiles.map((f) => `<link rel="stylesheet" href="${ORIGIN}/build/${f}">`).join('\n')}
<script>window.__GENUI_PRINT__ = ${json};</script>
<script type="module" src="${ORIGIN}/build/${entry.file}"></script></head><body></body></html>`;

    const browser = await chromium.launch({ executablePath: job.chromium, args: ['--no-sandbox', '--disable-gpu', '--font-render-hinting=none'] });
    try {
        const context = await browser.newContext({ viewport: { width: viewport[0], height: viewport[1] }, deviceScaleFactor: scale, javaScriptEnabled: true });
        const page = await context.newPage();
        const problems = [];
        page.on('pageerror', (e) => problems.push(`pageerror: ${e.message}`));
        page.on('console', (m) => { if (m.type() === 'error') problems.push(`console: ${m.text()}`); });
        await page.route('**/*', async (route) => {
            const url = new URL(route.request().url());
            if (url.origin !== ORIGIN) return route.abort(); // no network, ever
            if (url.pathname === '/') return route.fulfill({ status: 200, contentType: 'text/html', body: html });
            let file = null;
            if (url.pathname.startsWith('/build/')) file = path.join(job.build_dir, url.pathname.slice(7));
            else if (url.pathname.startsWith('/css/')) file = path.join(job.css_dir, url.pathname.slice(5));
            const root = url.pathname.startsWith('/build/') ? job.build_dir : job.css_dir;
            if (!file || !path.resolve(file).startsWith(path.resolve(root))) return route.fulfill({ status: 404, body: '' });
            try {
                return route.fulfill({ status: 200, contentType: TYPES[path.extname(file)] || 'application/octet-stream', body: await fs.readFile(file) });
            } catch { return route.fulfill({ status: 404, body: '' }); }
        });
        await page.goto(`${ORIGIN}/`, { waitUntil: 'load', timeout: job.timeout_ms || 60000 });
        await page.waitForFunction(() => window.__GENUI_READY__, null, { timeout: job.timeout_ms || 60000 });
        const ready = await page.evaluate(() => window.__GENUI_READY__);
        if (ready.error) throw new Error(`render error: ${ready.error}`);

        return { browser, page, ready, problems };
    } catch (e) {
        await browser.close();
        throw e;
    }
}
