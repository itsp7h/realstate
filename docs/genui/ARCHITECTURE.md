# TAKEONE GenUI — Architecture

> The developer builds the capabilities. The AI designs the experience.

This document is the contract between the layers. It is kept current as the code changes.

## 1. Key decisions

| # | Decision | Why |
|---|---|---|
| D1 | **Framework-free ES-module renderer** bundled by Vite (`resources/js/genui/`), no React. | The app is Blade + vanilla JS; §25 forbids migrating the frontend framework. One renderer serves the live modal, print/PDF (headless Chromium) and slide canvas. |
| D2 | **Apache ECharts 6** (SVG renderer) for charts. | One library covers line/area/bar/stacked/pie/donut/scatter/bubble/radar/heatmap/funnel/treemap/sunburst/boxplot/candlestick/sankey/graph/tree/calendar; SVG output is vector in PDF. Self-hosted via npm (no CDN). |
| D3 | **Polling display channel** behind a `DisplayTransport` interface. | No Reverb/WebSocket server exists and adding one is infrastructure work. Polling gives ~1–2 s latency with real delivery/ack semantics. A Reverb transport can be added without changing callers. |
| D4 | **Job runner abstraction** (`genui.jobs.driver`: `after_response` default, `queue`, `sync`). | No queue worker exists, so `queue` would silently never run. `after_response` runs work in the PHP-FPM process after the response is flushed. |
| D5 | **Per-user GenUI access tokens** for a new MCP server `POST /mcp/genui`. | The existing server uses one shared token and has no identity; display targeting and data permissions need a user. Existing server untouched. |
| D6 | **One persistence model for reports and decks** (`genui_documents` + versions + snapshots + exports). | Shared versioning, snapshots, provenance, authorization and export history (§42). |
| D6a | **Nothing is erased.** Delete archives (`status = archived`, `archived_at`); every version is kept; the first render of each version stores an `as shown` snapshot (`reason = shown`) that `?snapshot=` reopens without re-querying. | A report the team was asked about months later can be shown again exactly as it was. Prune only touches export snapshots. |
| D7 | **Headless Chromium for PDF** via a Node script with `playwright-core`; renders a *self-contained* HTML file (no network). | Native CSS paged media (margin boxes, repeated `thead`, `break-inside`), selectable text, vector SVG, Arabic shaping. DomPDF cannot do these. |
| D8 | **PptxGenJS** (Node) for PPTX, driven by the layout Chromium computed for the same slide, post-processed with JSZip (one `<a:pPr>` per paragraph). | Native editable text/shapes/tables/charts + speaker notes, and the PPTX matches the studio because the browser did the layout. Narrated PPTX (embedded audio + timing) waits for a TTS engine. |
| D9 | **Pluggable TTS** (`TtsProvider`), default Piper (local, MIT) if installed; `NullTtsProvider` otherwise. FFmpeg for audio processing. | §56: self-hosted first; core must work without TTS. |
| D10 | **No internal LLM.** The connected AI writes narratives, notes and scripts; GenUI tools hand it a structured brief (verified facts + word budgets) and accept its text back. | §25/§69: the engine must not require paid AI. Prevents fabricated prose from a template engine. |

## 2. Layers and code map

```
app/GenUI/
  Schema/        A tiny schema DSL → validates AND emits JSON Schema for discovery (one source of truth)
  Components/    ComponentRegistry, ComponentSpec, Props (report + slide components)
  Definition/    Normalizer, DefinitionValidator (URD + UPD), Schemas, ValidationResult
  Presentation/  DeckValidator, SlideLayoutValidator (frames, overlap, overflow budgets)
  Data/          DatasetRegistry, Dataset contract, DataFrame, Column, BindingResolver,
                 TransformEngine (decimal-safe, Decimal)
  Adapters/RealEstate/   the 28 domain datasets, reusing app/Services (kept separate)
  Documents/     DocumentService (create/update/version/snapshot/save/duplicate), PatchEngine
  Display/       DisplayService: sessions, events, delivery + ack lifecycle, wait slots
  Publishing/    ExportService, RunExportJob, PdfRenderer, PptxRenderer, DeckTextExporter
                 (notes / scripts / subtitles / transcript), NarrationTiming, CsvExporter,
                 PackageBuilder
  Tts/           TtsProvider interface, PiperProvider, TtsManager (reports "none" when absent)
  Playground/    Samples, SyntheticData (development playground)
  Assets/        AssetRegistry (icons, images allowed in definitions)
  Support/       Audit, Branding, Frontend (Vite entries), LiveEpochs
  Capabilities.php  probes Node / Chromium / Playwright / PptxGenJS / FFmpeg / TTS (cached)
app/Mcp/Servers/GenUIServer.php, app/Mcp/Tools/GenUI/*   (14 tools)
app/Http/Controllers/GenUI/*, app/Http/Requests/GenUI/*, app/Http/Middleware/AuthenticateGenUIToken.php
app/Models/GenUI/*, app/Console/Commands/PruneGenUI.php
resources/js/genui/      runtime.js (display client), viewer.js (modal/drawer/full screen), render.js,
                         components/*, deck.js + slides.js (studio, player), print.js, drill.js,
                         format.js, playground.js
resources/css/genui/     structure.css, charts.css, slides.css (app tokens only in the chrome)
resources/genui-node/    print-page.mjs (sandboxed page), render-pdf.mjs, render-pptx.mjs,
                         pptx-scene.mjs (reads the laid-out slide), pptx-map.mjs (PptxGenJS objects)
resources/genui/samples/ playground sample definitions (4 reports, 4 decks)
```

Domain-specific code lives only in `app/GenUI/Adapters/RealEstate`. Everything else is
domain-agnostic, which is what the future `takeone-genui/*` package split (§29/§77) needs.

## 3. Universal Report Definition (URD) v1

All definitions are **untrusted**. The validator rejects unknown keys, unknown component types,
unsafe strings (no HTML is ever rendered from a definition — text is set with `textContent`),
URLs outside the allow-list, and anything over the configured limits.

```jsonc
{
  "schema_version": "1.0",
  "kind": "report",
  "meta": {
    "title": "…", "subtitle": "…", "description": "…", "purpose": "…", "domain": "finance",
    "locale": "en" | "ar", "currency": "BHD", "timezone": "Asia/Bahrain",
    "confidentiality": "public|internal|confidential|restricted", "tags": ["…"]
  },
  "presentation": {
    "mode": "modal|drawer|fullscreen|embedded", "size": "standard|large|full",
    "theme": "adaptive|light|dark",
    "profile": "executive|financial|analytical|operational|security|profile|performance|editorial|comparison|minimal|technical",
    "accent": "<palette name>", "animation": "none|subtle|professional|expressive",
    "density": "compact|balanced|spacious", "initial_focus": "<component id>"
  },
  "data": {
    "<binding id>": { "dataset": "finance.pnl_monthly", "params": { "year": 2026 },
                      "transform": { "filter": […], "sort": […], "limit": 10, "group_by": "…",
                                     "aggregate": […], "derive": […], "select": […] } },
    "<binding id>": { "inline": { "columns": […], "rows": […] }, "provenance": "ai_supplied" }
  },
  "filters": [ { "id": "period", "type": "date_range|select|search|toggle", "label": "…",
                 "targets": ["<binding id>"], "param": "from,to", "default": … } ],
  "layout": { "type": "grid", "columns": 12, "gap": "sm|md|lg", "children": [ <node> ] },
  "components": [ <node> ],            // shorthand: flat list → 12-column grid
  "print": { "paper": "A4", "orientation": "portrait|landscape|auto", "margins": "narrow|normal|wide",
             "cover": true, "toc": "auto|on|off", "header": "…", "footer": "…", "page_numbers": true,
             "color_mode": "full|ink_saver", "watermark": "…", "appendix": ["<id>"] }
}
```

**Node** — either a *component* or a *container*:

```jsonc
{ "id": "trend", "type": "line_chart", "span": 8 | { "base": 12, "md": 6, "lg": 4 },
  "row_span": 1, "title": "…", "subtitle": "…", "data_ref": "<binding id>",
  "props": { /* per-component, validated against the registry */ },
  "style": { "tone": "neutral|positive|negative|warning|info|accent", "emphasis": "low|normal|high",
             "surface": "card|plain|tinted|inverse" },
  "print": { "keep_together": true, "page_break_before": false, "hide": false, "height": "auto|s|m|l" },
  "animation": { "entrance": "fade|rise|grow|draw|count|none", "order": 1 },
  "interactions": { "drill": { "binding": "<id>", "param": "…" }, "highlight_on_hover": true },
  "a11y": { "summary": "…" }, "empty_text": "…" }

{ "id": "s1", "type": "section|stack|grid|tabs", "title": "…", "direction": "row|column",
  "columns": 12, "gap": "md", "children": [ <node> ], "tabs": [ { "label": "…", "children": [ … ] } ] }
```

Container depth ≤ 6, components ≤ `genui.limits.max_components` (default 80).

### DataFrame (what every dataset returns)

```jsonc
{ "columns": [ { "key": "month", "label": "Month", "type": "string|integer|decimal|money|percent|date|datetime|boolean",
                 "unit": "…", "currency": "BHD", "precision": 3 } ],
  "rows": [ { "month": "2026-01", "income": "12500.000" } ],     // money/decimal as strings (exact)
  "meta": { "dataset": "finance.pnl_monthly", "title": "…", "provenance": "verified|derived|ai_supplied",
            "as_of": "2026-12-08T09:00:00+03:00", "period": { "from": "…", "to": "…" },
            "currency": "BHD", "row_count": 12, "truncated": false, "calculation": "…", "source": "…" } }
```

Transforms run server-side in PHP with bcmath (no floats for money). Allowed functions only:
`sum avg min max count` and derive ops `add sub mul div pct pct_change ratio round`.

## 4. Universal Presentation Definition (UPD) v1

Shares `meta`, `data`, design vocabulary and component specs with the URD.

```jsonc
{
  "schema_version": "1.0", "kind": "deck",
  "meta": { "title", "subtitle", "purpose", "audience", "language": "en|ar", "tone", "locale", "currency", "confidentiality" },
  "design": { "profile": "executive_editorial|…", "accent": "…", "branding": "organization|none",
              "density": "airy|balanced|dense", "type_scale": "…" },
  "settings": { "aspect_ratio": "16:9|4:3|16:10|1:1", "target_duration_minutes": 15,
                "transition": "fade|slide|push|zoom|none", "animation": "none|subtle|professional|expressive" },
  "data": { … },
  "slides": [ {
      "id": "opening", "title": "…", "role": "opening|section|content|closing|appendix",
      "layout": { "type": "freeform" } | { "type": "grid", "columns": 12, "rows": 6, "gap": "md" },
      "background": { "style": "plain|tint|inverse|accent|image", "image": "<asset id>" },
      "elements": [ { "id", "type", "frame": { "x": 0.08, "y": 0.2, "w": 0.84, "h": 0.3 } | "area": { "col", "row", "col_span", "row_span" },
                      "props", "data_ref", "style", "animation": { "entrance", "order", "delay_ms" }, "z" } ],
      "transition": "fade", "notes": "…", "narration": { "en": { "script": "…" } },
      "duration_seconds": 40, "hidden": false } ],
  "narration": { "languages": ["en","ar"], "style": "executive", "voices": { "en": "…" },
                 "audio_format": "mp3", "subtitles": true },
  "exports": { "pptx": true, "narrated_pptx": true, "pdf": true, "speaker_notes": true, "audio": true, "package": true }
}
```

Aliases accepted for AI robustness: `components` → `elements`, `position{x,y,width,height}` → `frame`.
Frames are normalised (0–1) against a logical **1920×1080** canvas (16:9; other ratios scale the height).
The **SlideLayoutValidator** checks bounds, overlap (except declared layering), estimated text
overflow (font metrics table per family), minimum font size on a 1080p display, density, and contrast.
It returns *diagnostics + suggested fixes*; it never silently shrinks text below the minimum.

## 5. Display sessions and delivery states

Each open, authenticated app tab registers a **display** (`genui_displays`): id, user, name,
device type, viewport, capabilities, default flag, last heartbeat, expiry.

```
MCP present ─▶ DocumentService (validate, resolve, version) ─▶ genui_display_events (seq per display)
                                                                      │  state: accepted
browser poll  GET /genui/displays/{id}/events?after=seq ◀────────────┘  state: delivered
browser       POST /genui/displays/{id}/ack {seq, state: received|rendered|failed, diagnostics}
```

MCP results always report the *true* state: `accepted`, `delivered`, `acknowledged`, `rendered`,
`render_failed`, or `no_display`. The `present` tool waits up to `genui.display.ack_wait_seconds`
(default 6 s) for the ack and says so if it did not arrive. A display only ever receives events
for documents its own user is authorised to see.

Live mode: model `saved/deleted` events bump a per-domain **data epoch** (cache). Poll responses
carry the epochs; a live document whose bindings depend on a changed domain re-fetches only the
affected bindings.

## 6. MCP server `GenUIServer` — `POST /mcp/genui`

Authentication: `Authorization: Bearer <genui token>` → `genui_access_tokens` (SHA-256 hashed,
owned by a user, optional expiry, last used). Every tool runs as that user with that user's
role areas. Rate-limited per token. Tools are consolidated (§64 allows it) — see `MCP_TOOLS.md`.

## 7. Publishing

`ExportService` freezes a **snapshot** (definition + resolved data + data timestamp + branding) and
hands the payload to a renderer. `PdfRenderer` and `PptxRenderer` write a job file and spawn Node
(`render-pdf.mjs` / `render-pptx.mjs`). Both open the same page through `print-page.mjs`: headless
Chromium on a fake origin where every request is answered from the built assets on disk, so the
page has no network, no cookies and no session and can only show the frozen payload. It waits for
the renderer to report ready, then prints with CSS paged media (A4 reports; slide-sized pages for
decks; a notes layout for speaker notes). Exports run after the response by default
(`genui.jobs.driver`), at most 2 at a time server-wide. The viewer's A4 toggle is a print-width
preview in the browser, not the PDF itself.

## 8. Presentation pipeline

```
UPD ─▶ validate + resolve data ─▶ snapshot ─┬─▶ browser renderer (studio / player / display)
                                            ├─▶ render-pdf.mjs   slides PDF, speaker-notes PDF
                                            ├─▶ render-pptx.mjs  Chromium layout → PptxGenJS
                                            │                    (native text, shapes, tables,
                                            │                    charts, notes; pictures otherwise)
                                            ├─▶ DeckTextExporter notes txt / md / docx,
                                            │                    narration script, SRT / VTT,
                                            │                    transcript, sync manifest
                                            └─▶ PackageBuilder   ZIP of everything available + README
```

Narration timing is *estimated* from script length and speaking pace (`NarrationTiming`). Audio
(TTS → FFmpeg → clips → narrated PPTX / video) is designed behind `TtsProvider` but produces
nothing until a voice engine is installed; capabilities say so rather than offering it.

## 9. Security summary

Definitions are data, never code. No `innerHTML` from definitions; ECharts `formatter` strings are
never accepted from clients (formatters are chosen from an enum). Images only from the asset
store or same-origin storage. All downloads go through authorized controllers (no public paths).
Node renderers run with network blocked, a temp dir per job, timeouts and size caps. ZIP entries
are generated from a fixed directory map (no client-supplied paths). Full list: `SECURITY.md`.
