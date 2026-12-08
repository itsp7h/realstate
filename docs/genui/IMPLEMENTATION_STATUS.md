# TAKEONE GenUI — Implementation Status

Persistent checklist (§2). `[x]` done and verified · `[~]` partial · `[ ]` not started · `[!]` blocked.

## Milestones
- [x] M0 Discovery + architecture
- [x] M1 Core schema / registry / URD (86 components, DSL → JSON Schema, validator with hints)
- [x] M2 Data registry + datasets (28 real-estate datasets, transforms, role areas; accuracy tests)
- [~] M3 Persistence (models, versions, patch engine, snapshots — migration written, NOT run on staging DB: needs owner OK)
- [x] M4 Display sessions (register/poll/ack, true delivery lifecycle, per-tab secret)
- [~] M5 MCP server `/mcp/genui` — 12 tools live in tests; export/slideshow/narration tools and token UI pending
- [ ] M6 Renderer
- [ ] M7 Print + PDF
- [ ] M8 Library, settings, playground
- [ ] M9 UPD + slide composition
- [ ] M10 Studio + player
- [ ] M11 PPTX + presentation PDF + notes
- [ ] M12 Narration
- [ ] M13 Publishing center + package + video
- [ ] M14 Security hardening
- [ ] M15 E2E + visual QA + delivery report

## Blockers / owner decisions
- **SECURITY (pre-existing, not GenUI):** `routes/web.php` on `development` (since 4729357) ships three
  `/__qa-auth/{id}` login-bypass routes. The effective one trusts `request()->ip()`, which a LAN client can
  spoof with `X-Forwarded-For: 127.0.0.1` because `trustProxies(at: '*')`. Not on `main` yet. Needs a
  `fix/` branch removing them before the next development → main merge. Not changed on this branch.

## Dataset findings to raise with the owner (from building the datasets)
- Tenant P&L (`ProfitLossService::byTenant`) charges every tenant the whole portfolio's maintenance cost — GenUI's `finance.pnl_by_tenant` excludes maintenance and says so.
- Attention feed shows accountants items whose pages 403 — GenUI filters them out.
- Outstanding balances (`Invoice::balance_due`, ageing, ledger, VAT schedule) include cancelled invoices.
- `deleted_at` columns exist but no model uses SoftDeletes.
