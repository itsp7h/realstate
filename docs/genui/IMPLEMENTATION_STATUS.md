# TAKEONE GenUI — Implementation Status

Persistent checklist (§2). `[x]` done and verified · `[~]` partial · `[ ]` not started · `[!]` blocked.

## Milestones
- [x] M0 Discovery + architecture
- [x] M1 Core schema / registry / URD (86 components, DSL → JSON Schema, validator with hints)
- [x] M2 Data registry + datasets (28 real-estate datasets, transforms, role areas; accuracy tests)
- [~] M3 Persistence (models, versions, patch engine, snapshots — migration written, NOT run on staging DB: needs owner OK)
- [x] M4 Display sessions (register/poll/ack, true delivery lifecycle, per-tab secret)
- [x] M5 MCP server `/mcp/genui` — 14 tools (incl. `genui_export`, `genui_slideshow`); token UI on the AI reports page
- [x] M6 Renderer — framework-free runtime + viewer, 86 component renderers, ECharts 6 (SVG), server-paged tables, drill, live epochs, light/dark/RTL; visually QA'd
- [x] M7 Print + PDF (Arabic decks now print in IBM Plex Sans Arabic: the deck root carries lang/dir) — headless Chromium (playwright-core), frozen snapshot, cover/TOC/watermark, exact totals; CSV/zip. **Engine not installed on the server** (see blockers)
- [~] M8 Library, settings — AI reports pages (library with server-side filters, detail, assistants/tokens, screens, admin settings) done; playground not started
- [x] M9 UPD + slide composition — slide renderer (frames, grid, connectors, backgrounds), layout validator
- [x] M10 Studio + player — rail/stage/notes studio, full-screen player, transitions, `genui_slideshow` remote
- [x] M11 Presentation PDF, speaker notes (TXT/MD/DOCX/PDF) and **editable PPTX** (see below). Opening the PPTX in PowerPoint / LibreOffice Impress is **not yet tested** (neither is on this server)
- [~] M12 Narration — scripts, SRT/VTT, transcript, sync manifest with *estimated* timing; **no TTS audio** (no engine installed)
- [~] M13 Package ZIP done (slides PDF + PPTX when the engine is present, notes, scripts, subtitles, metadata, README); publishing centre UI is the document page's Downloads list; video not enabled
- [~] M14 Security — owner-only everywhere (404), CSV-injection guard, PDF renderer network-blocked, token hashing; review pass pending
- [~] M15 E2E + visual QA — scratch-environment screenshots of reports, decks, PDFs and pages; delivery report pending

## PowerPoint export (M11)
- **How:** `resources/genui-node/render-pptx.mjs` loads the deck in the same sandboxed print page as the PDF
  (no network, snapshot data only), reads what Chromium laid out (`pptx-scene.mjs`) and rebuilds each slide
  with PptxGenJS (`pptx-map.mjs`). Chosen over hand-written OOXML: PptxGenJS writes native charts with their
  embedded data workbook, tables and notes, and the browser layout keeps the PPTX faithful to the studio.
- **Editable in PowerPoint:** all text (titles, paragraphs, labels, table cells, footers), boxes and borders,
  shapes, connectors with arrowheads, tables, speaker notes, slide backgrounds (plain colours), and
  bar / line / area / pie / donut / combination charts (native, data editable in PowerPoint's data sheet).
  Line breaks are taken from the browser so wrapped text keeps the same lines.
- **Pictures (3x, transparent PNG):** charts with no native equivalent (gauges, maps, treemaps, sankey,
  time axes, small multiples), icons, gradient/image backgrounds, and decorations CSS draws with
  `::before/::after` (timeline rails, roadmap lines, org connectors, bullet dots).
- **Known differences:** fonts are named, not embedded (Poppins, or IBM Plex Sans Arabic for Arabic decks;
  Office substitutes if missing — Poppins weights map to "Poppins Medium/SemiBold"); underline colour follows the text colour; slide transitions and builds are
  not exported; narrated PPTX needs TTS audio (not installed).
- **Verified:** package structure (every part parses, every relationship resolves, one `<a:pPr>` per
  paragraph — PptxGenJS 4.0.1 writes one per run, which the exporter corrects), native chart parts with
  embedded workbooks, notes on every slide; slide-by-slide visual comparison against the PDF for an English
  and an Arabic (RTL) deck using a QA renderer of the PPTX XML. Not verified: PowerPoint/Impress rendering.
- **Dependency note:** `npm audit` flags `image-size` (via PptxGenJS) for DoS in JXL/HEIF/ICNS parsing. Only
  the exporter's own PNG/JPEG captures, with explicit sizes, reach PptxGenJS, so the parsers are not reachable.

## Blockers / owner decisions
- **Database migration:** the GenUI tables arrive with the deploy's `php artisan migrate --force` when this branch merges to `development`. Not run by hand on staging.
- **PDF engine:** Chromium readable by `www-data` (e.g. a system package) and `GENUI_CHROMIUM` set; until then PDF is reported unavailable, truthfully.
- **Narration audio:** needs a TTS engine (e.g. Piper voices) + FFmpeg on the server; scripts and subtitles work without them.
- **PPTX compatibility check:** open a sample export in PowerPoint (and LibreOffice Impress) once; not possible on this server.
- **Queue worker:** exports run after the response by default; a worker would allow `GENUI_JOBS=queue`.
- **SECURITY (pre-existing, not GenUI):** `routes/web.php` on `development` (since 4729357) ships three
  `/__qa-auth/{id}` login-bypass routes. The effective one trusts `request()->ip()`, which a LAN client can
  spoof with `X-Forwarded-For: 127.0.0.1` because `trustProxies(at: '*')`. Not on `main` yet. Needs a
  `fix/` branch removing them before the next development → main merge. Not changed on this branch.

## Dataset findings to raise with the owner (from building the datasets)
- Tenant P&L (`ProfitLossService::byTenant`) charges every tenant the whole portfolio's maintenance cost — GenUI's `finance.pnl_by_tenant` excludes maintenance and says so.
- Attention feed shows accountants items whose pages 403 — GenUI filters them out.
- Outstanding balances (`Invoice::balance_due`, ageing, ledger, VAT schedule) include cancelled invoices.
- `deleted_at` columns exist but no model uses SoftDeletes.
