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
- [x] M7 Print + PDF — headless Chromium (playwright-core), frozen snapshot, cover/TOC/watermark, exact totals; CSV/zip. **Engine not installed on the server** (see blockers)
- [~] M8 Library, settings — AI reports pages (library with server-side filters, detail, assistants/tokens, screens, admin settings) done; playground not started
- [x] M9 UPD + slide composition — slide renderer (frames, grid, connectors, backgrounds), layout validator
- [x] M10 Studio + player — rail/stage/notes studio, full-screen player, transitions, `genui_slideshow` remote
- [~] M11 Presentation PDF + speaker notes (TXT/MD/DOCX/PDF) done; **PPTX not started**
- [~] M12 Narration — scripts, SRT/VTT, transcript, sync manifest with *estimated* timing; **no TTS audio** (no engine installed)
- [ ] M13 Publishing center + package ZIP (video: not enabled)
- [~] M14 Security — owner-only everywhere (404), CSV-injection guard, PDF renderer network-blocked, token hashing; review pass pending
- [~] M15 E2E + visual QA — scratch-environment screenshots of reports, decks, PDFs and pages; delivery report pending

## Blockers / owner decisions
- **Database migration:** the GenUI tables arrive with the deploy's `php artisan migrate --force` when this branch merges to `development`. Not run by hand on staging.
- **PDF engine:** Chromium readable by `www-data` (e.g. a system package) and `GENUI_CHROMIUM` set; until then PDF is reported unavailable, truthfully.
- **Narration audio:** needs a TTS engine (e.g. Piper voices) + FFmpeg on the server; scripts and subtitles work without them.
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
