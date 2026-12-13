# TAKEONE GenUI — Delivery report

Branch `feature/ai-wonder` (from `development`), not yet pushed. Built against the brief in
[`spec/mcp-generative-reports-01.md`](spec/mcp-generative-reports-01.md) (§1–36) and
[`spec/mcp-generative-reports-02.md`](spec/mcp-generative-reports-02.md) (§37–78). This report
covers §35 and §76. The detail lives in the other documents in this folder, and each section links
to the one it summarises.

| Document | What it holds |
|---|---|
| [PROJECT_DISCOVERY.md](PROJECT_DISCOVERY.md) | What the application looked like before this work |
| [ARCHITECTURE.md](ARCHITECTURE.md) | Decisions, code map, URD and UPD definitions, display sessions, publishing, presentation pipeline |
| [MCP_TOOLS.md](MCP_TOOLS.md) | The 14 tools, delivery states, typical flow |
| [SECURITY.md](SECURITY.md) | Identity, display secrets, untrusted definitions, exports, limits, audit |
| [IMPLEMENTATION_STATUS.md](IMPLEMENTATION_STATUS.md) | Milestone checklist, PowerPoint export detail, owner decisions, dataset findings |
| [examples/](examples/) | Generated PDFs, PPTX files, notes, scripts, subtitles and a complete package, all from synthetic figures |
| [screenshots/](screenshots/) | The pop-up report viewer (modal, drawer, dark, Arabic, phone, plus a short recording of it opening) and the development playground |

## 1. Executive summary

An assistant connected over MCP can now read the company's figures within its user's permissions and
design a report or a presentation for a question nobody wrote a screen for. It shows the result in that
user's open browser tab, and reports truthfully whether the result arrived. People keep, version and
export what the assistant made from the new **AI reports** area.

- **Reports:** 78 report components (KPIs, 24 chart types, tables, statements, findings, timelines, maps
  and more) with drill-down, filters, light and dark themes, Arabic right-to-left layout, and A4 PDF.
- **Presentations:** 84 slide components on a free-form slide canvas, a studio and a full-screen player
  that an assistant can drive like a remote. Exports: slides PDF, **editable PowerPoint**, speaker notes
  (PDF/DOCX/MD/TXT), English and Arabic narration scripts, SRT/VTT subtitles, transcripts, and a complete ZIP.
- **Data:** 28 read-only real-estate datasets with exact decimal arithmetic, each tied to the same role
  checks as the application's own pages. Figures only reach a report through these datasets; numbers an
  assistant types in are labelled as such.
- **Not delivered:** narration audio, narrated PowerPoint and video. They need a voice engine and FFmpeg
  on the server, and the app says they are unavailable rather than offering them. The rest needs owner
  action at deploy time (§18).

## 2. Existing architecture discovered

Laravel 12, PHP 8.3, Blade with vanilla JavaScript built by Vite. SQLite holds the data, the cache and the
sessions. There is no queue worker, no WebSocket server, and DomPDF for the existing PDFs. A single-token
MCP server already existed (`/mcp/company-status`) and is untouched. Domain logic lives in `app/Services`
(profit and loss, rent schedules, dashboard analytics), and the GenUI datasets reuse it instead of
re-deriving figures. Full notes are in [PROJECT_DISCOVERY.md](PROJECT_DISCOVERY.md).

## 3. Architectural decisions

The ten decisions are in [ARCHITECTURE.md §1](ARCHITECTURE.md#1-key-decisions). In short:

- **No React.** A framework-free ES-module renderer serves the live viewer, print and the slide canvas alike.
- **Rendering engines:** ECharts 6 draws charts as SVG; headless Chromium makes the PDFs; PptxGenJS builds
  the PowerPoint from the layout Chromium computed.
- **Live displays poll.** The display channel sits behind an interface, so a WebSocket transport can replace
  polling later.
- **Jobs:** exports run after the HTTP response by default, because no queue worker exists.
- **One identity per connection.** Each person who connects an assistant gets a personal token, and the
  assistant acts as that person.
- **No built-in language model.** The connected assistant writes all prose, and the server only checks and
  renders it.

## 4. Features implemented

| Area | What exists | Where |
|---|---|---|
| Definitions | URD (reports) and UPD (presentations) v1: closed schemas, validator with JSON-path errors and fix hints, normaliser, patch engine | `app/GenUI/Definition`, `Documents/PatchEngine.php` |
| Data | 28 datasets, transforms (filter, derive incl. percent change / share / running total / rank, group, aggregate, sort, select, limit) in exact decimals, provenance and "as of" on every frame | `app/GenUI/Data`, `Adapters/RealEstate` |
| Documents | Versions, restore, duplicate, frozen snapshots, live or frozen mode, library with server-side filters and pagination | `app/GenUI/Documents`, `/ai-reports` |
| History | Nothing is erased: Delete (by a person or the assistant) moves a report to **Deleted**, from where it can be restored. Every version is kept. The first time a version is shown, its figures are kept, so it can be reopened later **as shown** that day, from the report page or by the assistant | `DocumentService::archive`, `rememberShown`, `library/show.blade.php` |
| Displays | Register, poll, acknowledge, render confirmation, per-tab secret, named screens, delivery states that never over-claim | `app/GenUI/Display`, `resources/js/genui/runtime.js` |
| Viewer | Modal, drawer and full screen; drill, highlight and focus from the assistant; filters are set from the chat and shown as read-only labels (no filter controls in the report); light and dark; Arabic RTL; A4 width | `resources/js/genui/viewer.js`, `render.js`, `components/*` |
| Presentations | Slide canvas (frames, grid, connectors, backgrounds), layout validator, studio (rail, stage, notes), player with transitions, remote control | `deck.js`, `slides.js`, `app/GenUI/Presentation` |
| Exports | Report PDF (A4, cover, contents, watermark, exact column totals), CSV, slides PDF, PPTX, notes, scripts, subtitles, transcript, package ZIP | `app/GenUI/Publishing`, `resources/genui-node` |
| AI reports pages | Library, document page with downloads, Assistants (keys), Screens, Settings, Playground | `resources/views/genui`, `app/Http/Controllers/GenUI` |
| Playground | Eight samples, component catalog, validation and preview with synthetic figures, save to library | [IMPLEMENTATION_STATUS.md](IMPLEMENTATION_STATUS.md#development-playground-m8-30--70) |
| Housekeeping | `genui:prune` daily retention clean-up | `app/Console/Commands/PruneGenUI.php` |

## 5. MCP tools

Fourteen tools at `POST /mcp/genui`. See [MCP_TOOLS.md](MCP_TOOLS.md) for arguments and the delivery states.

- **Discovery:** `genui_capabilities`, `genui_component_specs`, `genui_schema`, `genui_datasets`.
- **Data and checking:** `genui_query_data`, `genui_validate`.
- **Showing and changing:** `genui_present`, `genui_update`, `genui_display_control`, `genui_displays`,
  `genui_slideshow`.
- **Keeping and exporting:** `genui_status`, `genui_library`, `genui_export`.

These tools serve presentations too: a deck is a definition with `kind: "deck"` and goes through the same
tools. There is no separate narration tool, because narration is part of each slide in the definition.

## 6. Component catalog

There are 86 component types. Each declares the contexts it works in (78 in reports, 84 on slides). Every
component publishes its props as JSON Schema through `genui_component_specs`, and the playground catalog
lists them with search, filters and a detail panel.

| Category | Count | Types |
|---|---|---|
| Information | 16 | heading, executive_summary, rich_text, section_divider, profile_card, entity_overview, key_value, metadata_grid, contact_card, status_indicator, finding, recommendation, callout, evidence_reference, methodology, quote |
| Metric | 11 | kpi_card, kpi_grid, comparison_metric, variance_indicator, progress_bar, progress_ring, gauge, target_vs_actual, sparkline, ranking_indicator, big_number |
| Chart | 24 | line, area, bar, horizontal bar, grouped bar, stacked bar, combination, pie, donut, scatter, bubble, radar, heatmap, calendar heatmap, waterfall, funnel, treemap, sunburst, histogram, box plot, pareto, candlestick, small multiples, sankey |
| Structure | 13 | timeline, event_history, roadmap, process_flow, org_chart, network_graph, comparison_matrix, risk_matrix, decision_matrix, gantt_chart, kanban_summary, calendar_view, occupancy_map |
| Data | 8 | data_table (server-paged), grouped_table, ranked_list, financial_statement, aging_analysis, transaction_history, comparison_table, data_quality |
| Media | 2 | image, image_gallery (asset store only, never remote URLs) |
| Narrative (slides) | 6 | presentation_title, section_intro, statement, agenda, call_to_action, source_note |
| Visual (slides) | 2 | icon_features, before_after |
| Primitive (slides) | 4 | text_block, shape, connector, icon |

## 7. Database changes

One migration, `database/migrations/2026_12_08_100000_create_genui_tables.php`, creates nine new tables and
changes no existing table. **It has not been run on any shared database.** It runs with the deploy's
`php artisan migrate --force` when the branch merges to `development`.

| Table | Holds |
|---|---|
| `genui_documents` | One row per report or presentation: owner, kind, title, mode, current version, visibility, `archived_at` when deleted |
| `genui_document_versions` | Each saved definition, with who or what made it |
| `genui_snapshots` | Frozen definition and resolved data for exports, frozen documents and the "as shown" copy of each version |
| `genui_displays` | Registered browser tabs and named screens (secret stored hashed) |
| `genui_display_events` | What was sent to a display and its delivery state |
| `genui_exports` | Export jobs, files, status, metrics, expiry |
| `genui_access_tokens` | Personal MCP keys, stored as SHA-256 hashes |
| `genui_settings` | Admin settings (allowed roles, presentations on or off, disabled categories, branding) |
| `genui_activity` | Audit log |

## 8. Dependencies added

The branch adds no Composer packages; `laravel/mcp` was already there. It adds these npm dependencies, all
self-hosted and loaded from no CDN:

| Package | Version | Use |
|---|---|---|
| `echarts` | 6.1.0 | Charts (SVG renderer) |
| `playwright-core` | 1.65.2 | Drives headless Chromium for PDF and PPTX. It does **not** include a browser |
| `pptxgenjs` | 4.0.1 | Writes the PowerPoint file |
| `jszip` | 3.10.2 | Corrects PptxGenJS's paragraph markup |
| `@fontsource/poppins`, `@fontsource/ibm-plex-sans-arabic` | 5.3.1 | Fonts embedded in exports |
| `@fortawesome/fontawesome-free` | 6.7.2 | Icon vocabulary |

`npm audit` reports `image-size` (via PptxGenJS) for denial of service in JXL/HEIF/ICNS parsing. Only the
exporter's own PNG captures, with explicit sizes, reach PptxGenJS, so that code cannot be reached.

## 9. Security measures

These are summarised from [SECURITY.md](SECURITY.md). An independent read-only review of the branch found
no cross-user data access and no XSS. Its other findings are fixed; see
[IMPLEMENTATION_STATUS.md → Security review fixes](IMPLEMENTATION_STATUS.md#security-review-fixes-m14).

- **Identity:** keys are personal, hashed and always expire. Owners revoke their own keys and admins can
  revoke anyone's. Each tool runs as the key's user, with that user's role.
- **Authorisation:** documents, exports and displays are visible only to their owner, and anyone else gets a
  404. Datasets apply the same role checks as the app's pages. A dataset that cannot be read is not listed,
  cannot be queried, and is never faked in the playground.
- **Untrusted definitions:** schemas are closed, with size, depth and count limits. No definition text is
  inserted as HTML. Chart formatters come from a fixed set, icons from a fixed vocabulary, and images only
  from the asset store.
- **Exports:** Chromium renders with no network, no cookies and no session. CSV output is guarded against
  formula injection. Downloads are attachments marked `nosniff` and `no-store`, and expired files answer 410.
- **Abuse limits:**
  - Failed logins are capped per address, and the MCP endpoint is throttled per address and per key.
  - At most 2 exports render at once server-wide, and at most 2 assistant calls wait on a browser at once.
  - Each person can keep up to 1,000 documents, and data is cleaned up after the retention period.
- **Audit:** MCP calls, failed logins, deliveries, render failures, exports and downloads are recorded in
  `genui_activity`, with secrets scrubbed.

**Not GenUI, but found during this work:** `development` ships `/__qa-auth/{id}` login-bypass routes that a
LAN client can reach by spoofing `X-Forwarded-For`, because of `trustProxies(at: '*')`. They should be removed
in a `fix/` branch before the next development → main merge.

## 10. Real-time communication

A browser tab that has the runtime registers itself as a display with a per-tab secret, then polls about every
1–2 seconds. An assistant's `genui_present`, `genui_update` or `genui_display_control` stores an event, and the
tab fetches it, acknowledges it, renders it, and confirms the render, or reports a failure with diagnostics.
The tool can wait briefly for that confirmation, so the assistant can tell the user what actually happened:
`accepted`, `delivered`, `acknowledged`, `rendered`, `failed`, `expired` or `no_display`. See
[ARCHITECTURE.md §5](ARCHITECTURE.md#5-display-sessions-and-delivery-states). Polling was chosen because the
server has no WebSocket service. The transport is behind an interface, so a Reverb transport can replace it.

## 11. PDF generation

The same renderer the user sees is printed by headless Chromium from a frozen snapshot. The print page runs on
a fake origin that serves only the built assets from disk, so it has no network. Reports are A4 with a cover,
a table of contents, running headers and footers, repeated table headers, exact column totals, an optional
watermark and an ink-saver mode. Decks print one slide per page, and speaker notes have their own layout.
Charts stay vector graphics, and Arabic text is shaped correctly. See
[ARCHITECTURE.md §7](ARCHITECTURE.md#7-publishing).

## 12. Presentation engine, PowerPoint, notes, narration

- **Universal Presentation Definition:** described in [ARCHITECTURE.md §4](ARCHITECTURE.md#4-universal-presentation-definition-upd-v1).
  It covers slides with frames on a 16:9 canvas, roles, design profiles, backgrounds, transitions, notes,
  and per-language narration. The layout validator flags overlaps, off-canvas frames and text over budget.
- **PowerPoint:** `render-pptx.mjs` lays each slide out in Chromium. `pptx-scene.mjs` reads the resulting
  positions, and `pptx-map.mjs` rebuilds them as native PowerPoint objects.
  - **Editable:** text with the browser's line breaks, boxes, shapes, connectors with arrowheads, tables,
    and bar/line/area/pie/donut/combination charts with their data sheets.
  - **Pictures:** gauges, maps, treemaps, sankeys, icons and CSS decorations, captured at 3x.
  - Full detail is in [IMPLEMENTATION_STATUS.md → PowerPoint export](IMPLEMENTATION_STATUS.md#powerpoint-export-m11).
- **Speaker notes** come from each slide's `notes` and are exported as PDF, DOCX (written directly as
  OOXML), Markdown and text. PPTX files carry them in the notes pane.
- **Narration:**
  - The assistant writes a script per slide and per language. GenUI produces the narration script, SRT and
    VTT subtitles, a transcript, and a synchronisation manifest.
  - Timing is **estimated** from script length and a per-language speaking pace, and every file says so.
- **TTS providers:**
  - Piper (local, MIT) is wired behind `TtsProvider` and configured with `GENUI_PIPER` and
    `GENUI_PIPER_VOICES`. With no engine installed, capabilities report no voices.
  - **No voices are installed, so no audio, narrated PPTX or video has been produced or measured.**
- **Languages:**
  - Presentation and narration text: English and Arabic, in Modern Standard Arabic as the assistant writes
    it. Arabic decks render right to left in IBM Plex Sans Arabic.
  - Dialect support depends on the voice installed, and none is installed today.

### Export compatibility matrix

| Format | Reports | Decks | Needs | Verified |
|---|---|---|---|---|
| PDF (A4 / slides) | yes | yes | Chromium | Rendered and page images inspected |
| Speaker notes PDF | — | yes | Chromium | Rendered and inspected |
| PPTX (editable) | — | yes | Chromium, PptxGenJS | Package structure, every relationship, native charts, notes. Slide-by-slide visual comparison with a QA renderer. **Not yet opened in PowerPoint or LibreOffice** |
| Notes DOCX / MD / TXT | — | yes | nothing | DOCX parsed. MD/TXT read |
| Narration script, transcript | — | yes | nothing | Read |
| SRT / VTT subtitles | — | yes | nothing | Format tests |
| CSV data | yes | yes | nothing | Tests, including the injection guard |
| Package ZIP | yes | yes | Uses whatever above is available | Contents and README checked |
| Narration audio, narrated PPTX, video | — | — | TTS voice and FFmpeg | Not available on this server |

## 13. Automated test results

Run on 2026-12-08 on this branch, including the report-history work:

| Suite | Result |
|---|---|
| Whole application, `php artisan test` | **1,302 passed**, 1 risky (pre-existing, not GenUI), 0 failed. 8,313 assertions in 170 s |
| GenUI only (`tests/Feature/GenUI`) | **179 passed**, 2,698 assertions, covering Core, Datasets, Display, MCP, Pages, Playground, Publishing and Security |
| JavaScript, `npm run test:genui` | **20 passed** (number formatting, slide geometry, PPTX mapping) |

The dataset tests compare GenUI's figures with the application's own services on the same fixtures, so a
report cannot disagree with the screens it summarises.

## 14. End-to-end and visual results

All end-to-end checks ran locally, in a scratch copy of the app with its own SQLite file, never the server's
database. They covered:

- **MCP over HTTP:**
  - The feature suite calls `/mcp/genui` with real JSON-RPC requests and bearer keys.
  - Covered paths: discovery, a dataset query, validate, present, update and slideshow, delivery states,
    flood limiting, and revoked or expired keys.
- **Browser:** Playwright in headless Chromium against the scratch server.
  - The library, document pages, Assistants, Screens, Settings and the playground.
  - The viewer in light, dark and Arabic, and at A4 width.
  - The studio and player.
  - Every sample: each was checked for overflow, clipped labels and layout faults, and the faults found were
    fixed. Among them: right-to-left axis labels hidden behind bars, data tables fetching with no document,
    oversized big numbers in print, a blank final PDF page, and root-grid spans that printed at a third width.
- **Exports:** real Chromium and PptxGenJS runs on every sample. Every PDF page was rasterised and looked at,
  and every PPTX was re-rendered slide by slide and compared with its PDF.

**Not done:**

- An external AI client (for example Claude Desktop) connecting over the network to a deployed server,
  because the branch is not deployed.
- Opening the PPTX files in PowerPoint or Impress.
- Anything involving audio.

Screenshots of the studio and player taken against the staging data copy are **not** committed, because they
show company records. The committed screenshots use synthetic figures only. The viewer screenshots open real saved
documents in the real viewer, in a scratch copy of the app with no company data, with the playground's synthetic
figures in place of live data.

**Found and fixed while preparing the viewer screenshots:**

- Report PDFs were laid out in a window the full width of the paper, so charts were drawn wider than the printed
  column and their right edge was cut off (the last month, the net profit bar). They are now laid out at the
  printable width.
- The cover bled past the page edges, which shifted every page of an Arabic PDF sideways. The cover no longer
  overflows, and its labels follow the report's language.
- In the side drawer, the toolbar squeezed the title until words broke mid-letter. The title now sits above the toolbar.
- The viewer had its own date-picker filter bar. Reports are driven from the chat, so it is gone: filters the
  assistant sets (`genui_display_control set_filters`) show as read-only labels in the header.
- The financial sample's income-to-profit waterfall added expenses instead of subtracting them. The statement
  dataset now has a `signed_amount` column (expenses negative, line items only) for waterfalls, and the sample uses it.
- Synthetic preview data now has a real income statement whose totals add up, proper ageing buckets with shares
  that total 100%, codes that look like codes, and lease end dates after their start dates.

## 15. Performance

Measured locally on 2026-12-08 (Node 22.23, Chromium from playwright-core 1.65, this container's CPU). One
export at a time; times include starting Chromium.

| Work | Time | Output |
|---|---|---|
| Validate a sample and build synthetic data | 1.1–2.8 ms | 7–19 KB render payload |
| Report PDF, A4 | 1.49–1.54 s | 2–3 pages, 174–196 KB |
| Slides PDF | 1.32–1.41 s | 3–5 slides, 24–56 KB |
| Editable PPTX | 1.58–1.93 s | 33–40 KB. For example, the technical deck has 28 text boxes, 17 shapes, 1 table, 1 native chart and 1 picture |
| Package ZIP (educational deck, English and Arabic narration) | 4.70 s | 19 files, 126 KB |
| Notes, scripts, subtitles | not timed separately (text generation, no browser) | 0.3–2 KB each |
| `genui_capabilities` response | — | about 20 KB |
| `genui_component_specs` for 5 types | — | about 10 KB |

Chromium is the costly part: one browser process per export for the 1.3–4.7 s above. Its memory was not
measured. The cost is why the server-wide cap is 2 concurrent exports. Audio generation was not measured, because no
engine is installed.

**Estimated AI token cost.** Responses are compact JSON, and these are rough estimates at about 4 bytes per
token, not measured from a client:

- Discovery: about 5,000 tokens for capabilities and about 600 per component spec.
- Writing a definition: about 700–2,500 output tokens; the samples are 1.9–7.5 KB.
- Typical round: one report with a validate and present round-trip comes to roughly 15,000–25,000 input
  tokens and 1,000–3,000 output tokens, depending on how many specs and data previews the assistant asks for.

GenUI itself makes no AI calls and has no AI cost.

## 16. Screenshots and samples

`screenshots/` (synthetic figures; the user name is a scratch admin):

| File | Shows |
|---|---|
| `viewer-opening.webm` | 17-second recording: the report opens as a pop-up, figures count up, the gold rule draws, it scrolls and switches to the A4 view |
| `viewer-report.png` | The pop-up viewer over the dashboard: verdict, KPIs, ageing, balances |
| `viewer-dark.png` | Dark theme, full screen: income statement and the income-to-profit waterfall |
| `viewer-arabic.png` | Arabic report, right to left |
| `viewer-drawer.png` | Side-drawer layout |
| `viewer-phone.png` | Phone width |
| `playground-report-top.png`, `playground-report-bench.png` | Executive report sample: samples list, editor, verdict, live preview |
| `playground-deck-top.png`, `playground-deck-bench.png` | Educational deck in the studio view with thumbnails, notes and narration |
| `playground-arabic-top.png` | Arabic report, right to left |
| `playground-dark-top.png` | Dark theme |
| `playground-a4-top.png` | A4 print-width preview |
| `playground-catalog.png` | Component catalog with filters and detail panel |
| `playground-phone.png` | Phone width |

`examples/`: all generated from the eight playground samples with synthetic figures labelled "Synthetic
demonstration data, not company records".

| Type | Files |
|---|---|
| Report PDFs | `report-executive_A4.pdf`, `report-financial_A4.pdf`, `report-arabic_A4.pdf` |
| Presentation PDFs | `deck-{executive,financial,technical,educational}_slides.pdf` |
| Editable PowerPoint | `deck-{executive,financial,technical,educational}.pptx` |
| Speaker notes | `deck-*_notes-speaker-notes.docx` and `.md` |
| Narration scripts | `deck-executive_en-narration-en.md`, `deck-educational_{en,ar}-narration-*.md` |
| Subtitles | `.srt` and `.vtt` for the same, English and Arabic |
| Complete package | `deck-educational-package.zip`: PDF, PPTX, notes (PDF/DOCX/MD), both narration languages, subtitles, transcripts, sync manifests, metadata, README |
| Audio, narrated PPTX | None: no voice engine |

## 17. Integration instructions for an external AI client

1. In the app, open **AI reports → Assistants** and create a key. Name it, pick a lifetime of 30, 90 or 365
   days, and copy the `genui_…` value. It is shown once.
2. Leave a browser tab of the app open, signed in as the same person. That tab is the display. To show
   things on a wall screen, register it under **AI reports → Screens**.
3. Add the server to the client. The endpoint is `https://<app host>/mcp/genui` (Streamable HTTP), with the
   header `Authorization: Bearer genui_…`.
   - Claude Code:
     `claude mcp add --transport http genui https://<app host>/mcp/genui --header "Authorization: Bearer genui_…"`
   - Any other client that speaks MCP over HTTP: use the same URL and header.
4. Ask for something, for example: "Show me which buildings lost occupancy this year and why." The assistant
   should call `genui_capabilities`, then `genui_datasets`, `genui_query_data`, `genui_validate` and
   `genui_present`, and tell you the delivery state. The report opens in your tab.
5. **Testing the presentation workflow:** ask for "a five-slide board presentation on this year's income, with
   speaker notes and English and Arabic narration".
   - Then ask the assistant to start the slideshow (`genui_slideshow start`), move to the next slide, and
     export `pptx` and `package_zip` (`genui_export`).
   - The files appear on the document's page under **AI reports → Library**.
6. Revoke the key from the same Assistants page when done.

The assistant sees exactly what that person may see. An accountant's key cannot read data the accountant's
own pages would refuse.

## 18. Deployment instructions

Nothing below has been done; each step needs the owner's go-ahead. The order is staging first, then
production through `development` → `main`.

1. **Merge the PR into `development`.** The staging deploy runs `npm ci`, `npm run build`, `composer install`
   and `php artisan migrate --force`. The migration only adds the nine GenUI tables.
2. **Install a browser for PDF and PPTX.** Install Chromium readable by `www-data` (for example
   `npx playwright-core install chromium` into a shared path, or a system package). Then set
   `GENUI_CHROMIUM=/path/to/chrome` in `.env` and run `php artisan config:cache`. Until then, the app and the
   tools report PDF and PPTX as unavailable, with the reason.
3. **Run the scheduler:** add the cron entry `* * * * * php /var/www/realstate/artisan schedule:run`. It drives
   the daily `genui:prune` clean-up.
4. **Optional, a queue worker:** set `GENUI_JOBS=queue` and run `php artisan queue:work` under systemd. This
   moves exports out of PHP-FPM.
5. **Optional, narration audio:** install Piper with voices at `/opt/genui/piper` (or set `GENUI_PIPER` and
   `GENUI_PIPER_VOICES`), plus FFmpeg.
6. **Proxy settings:**
   - Narrow `trustProxies(at: '*')` to the reverse proxy's address.
   - Add an nginx `limit_req` on `/mcp/`.
   - Remove the `/__qa-auth` routes.
7. **Playground:** it stays off unless `GENUI_PLAYGROUND=true`, so it is off in production by default.
8. **PowerPoint check:** open one exported PPTX in PowerPoint (and Impress) on a desktop before announcing the
   feature.

## 19. Known limitations

- **Missing engines:** there is no narration audio, narrated PowerPoint or video until a TTS engine and
  FFmpeg are installed. Subtitle timing is estimated.
- **PowerPoint:**
  - The PPTX is untested in real PowerPoint and Impress.
  - Fonts are named but not embedded.
  - Transitions and builds are not exported.
  - Some charts and decorations become pictures.
- **Live updates** arrive by polling every 1–2 seconds rather than by push.
- **Exports** run inside PHP-FPM unless a queue worker is configured.
- **The A4 toggle** is a print-width preview; the PDF itself is the download.
- **History and accounts:** reports belong to their owner. Deleting the person's user account also removes their
  reports (database cascade), so deactivate rather than delete a user whose reports must stay. The 1,000-document
  limit counts deleted reports too.
- **"As shown" starts with this release:** reports shown before it have no kept copy of their figures; they
  reopen with today's figures.
- **Data findings that need owner decisions:**
  - Tenant P&L charges the whole portfolio's maintenance to every tenant.
  - Outstanding balances include cancelled invoices.
  - The attention feed shows accountants items they cannot open.
  - Details are in [IMPLEMENTATION_STATUS.md](IMPLEMENTATION_STATUS.md#dataset-findings-to-raise-with-the-owner-from-building-the-datasets).
    GenUI's own datasets work around the first and third, and say so.

## 20. Future improvements

- A Reverb transport for live displays.
- Piper voices with clip-timed subtitles, and narrated PPTX with timing and auto-advance.
- MP4 export through FFmpeg.
- More real-estate datasets: leasing pipeline, utility consumption.
- Shared documents between colleagues; documents are owner-only today.
- Scheduled reports by e-mail.
- Splitting the domain-agnostic layers into `takeone-genui/*` packages (§29, §77). The adapter boundary
  (`app/GenUI/Adapters/RealEstate`) is already in place for that.

## 21. Branch and commits

Branch `feature/ai-wonder`, based on `development`. The commits before this report touch 242 files
(+33,366 / −6):

```
1f6250a GenUI: print layout fixes found by the sample exports
2311165 GenUI: security review fixes
33eb32d GenUI: development playground
167f013 GenUI: editable PowerPoint export
8a38855 GenUI: complete package ZIP
c0aee47 GenUI: AI reports pages - library, assistant connections, screens, settings
92d2c07 GenUI: deck exports - slides PDF, speaker notes, narration, subtitles
6c0a7c3 GenUI: browser renderer, PDF/CSV exports, slide studio and player
dd276e7 GenUI: real-estate datasets, display sessions, MCP server with presentation tools
29e3089 GenUI core: schema DSL, component registry, URD/UPD validation, data layer, documents
```

The branch is not pushed, and no deploy, database change or server change has been made.
