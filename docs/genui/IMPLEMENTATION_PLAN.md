# TAKEONE GenUI — Implementation Plan

Branch: `feature/ai-wonder`. Each milestone is committed separately and keeps the full
existing suite green (baseline 1123 passing).

| M | Milestone | Spec | Exit criteria |
|---|---|---|---|
| M0 | Discovery + architecture docs | §3, §39 | `PROJECT_DISCOVERY.md`, `ARCHITECTURE.md` |
| M1 | Core: schema DSL, component registry, URD normaliser/validator, limits, patch engine | §7, §12, §15, §23 | Unit tests for valid/invalid/malicious definitions |
| M2 | Data registry + real-estate datasets + transform engine + provenance | §22, §17 | Dataset tests incl. decimal accuracy and role permissions |
| M3 | Persistence: documents, versions, snapshots, exports, displays, events, tokens, settings | §27, §17, §9 | Migrations + model tests (`:memory:` only) |
| M4 | Display sessions (polling transport, ack lifecycle, live epochs) | §9, §28 | Session/authorization tests |
| M5 | GenUI MCP server + tools | §8, §64 | Protocol-level tests over real HTTP JSON-RPC |
| M6 | Renderer: modal, toolbar, layout engine, component library, ECharts, motion, interactions, RTL | §10–§16 | Browser screenshots light/dark/mobile/RTL |
| M7 | Print composition + Chromium PDF + A4 print-width preview | §18–§20 | PDF dimension/page/text tests + page images inspected |
| M8 | Library UI, settings/admin, tokens UI, playground | §26, §27, §30 | Feature tests + screenshots |
| M9 | UPD + slide composition + layout validator + slide components | §42–§48 | Validator tests, overflow diagnostics |
| M10 | Presentation studio + player + remote control | §49, §50, §52 | Browser tests, screenshots |
| M11 | PPTX (standard), presentation PDF, speaker notes exports | §51, §53 | PPTX structural tests + rendered inspection |
| M12 | Narration: scripts, TTS providers, audio processing, sync manifest, subtitles, narrated PPTX | §54–§60 | Audio validity/duration tests, listening inspection where possible |
| M13 | Publishing center, package ZIP, optional video | §61–§63 | ZIP content tests |
| M14 | Security hardening, limits, cost/resource tracking | §23, §68, §69 | Security test suite |
| M15 | End-to-end scenarios, visual QA, delivery report | §31–§35, §70–§76 | `DELIVERY_REPORT.md` with real results |

Infrastructure that needs the owner's go-ahead (not done autonomously): system packages on
staging/production (ffmpeg, LibreOffice, a Chromium readable by `www-data`, Piper voices),
a queue worker service, running migrations against the staging database, any production change.
