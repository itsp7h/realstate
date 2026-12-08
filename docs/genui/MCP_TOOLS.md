# TAKEONE GenUI — MCP tools

Endpoint: `POST /mcp/genui` (Streamable HTTP, JSON-RPC 2.0). Auth: `Authorization: Bearer genui_…`, a
personal token tied to one application user. Every tool runs with exactly that user's role and data access.
Rate limits: `genui.limits.mcp_requests_per_minute` (default 120/min per token), 600/min per address, and 20 failed logins per address per 10 minutes. Keys expire after 30, 90 or 365 days.

All results are structured JSON with `ok`. Failures carry `error` (a stable code), `message`, field-level
`errors[{path, code, message, hint}]` where relevant, and a `suggested_action`.

| Tool | Purpose | Key arguments |
|---|---|---|
| `genui_capabilities` | Start here: schema versions, limits, vocabularies, component catalog, datasets you may read, connected displays, export formats **actually available on this server** | `sections[]` |
| `genui_component_specs` | Exact props/JSON Schema for up to 15 component types | `types[]`, `context` |
| `genui_schema` | JSON Schema of the report (URD) / deck (UPD) or one part of it | `kind`, `part` |
| `genui_datasets` | List or describe datasets (columns, params, calculation notes, sensitivity) | `action`, `key` |
| `genui_query_data` | Read ≤200 rows of a dataset (with transform) before writing narrative | `dataset`, `params`, `transform` |
| `genui_validate` | Validate a definition without saving | `definition` |
| `genui_present` | Save + show on a display; returns the **true** delivery state | `definition` \| `document_id`, `display`, `view`, `wait`, `snapshot_id` (reopen a version as it was shown) |
| `genui_update` | Incremental operations (by id) or full redesign; new version; updates open displays | `document_id`, `base_version`, `operations` \| `definition` |
| `genui_display_control` | highlight / focus / filters / view / resize / theme / refresh / close / move / duplicate_to / compare | `action`, `document_id`, … |
| `genui_displays` | Connected displays, what each shows, recent user interactions; rename / set_default | `action` |
| `genui_status` | Versions, where shown, delivery of recent events (with browser diagnostics), exports | `document_id` |
| `genui_library` | list (`deleted: true` for deleted ones) / get (optionally with data) / save / duplicate / history (each version's `as_shown` snapshot) / restore / delete (moves to Deleted, kept) / undelete | `action`, … |
| `genui_export` | start / status / list exports: `pdf`, `pptx`, `data_csv`, `speaker_notes_pdf/txt/md/docx`, `narration_script`, `subtitles_srt/vtt`, `transcript`, `package_zip` (only formats `genui_capabilities` reports available) | `action`, `document_id`, `format` |
| `genui_slideshow` | Drive a deck like a presenter's remote: start / next / previous / goto / end / notes. Opens the deck on the display first if needed. Full screen needs a click in the tab; without one the player fills the window | `action`, `document_id`, `index` \| `slide_id`, `display` |

## Delivery states (never claim more than the state says)
`accepted` (stored; no display has picked it up) → `delivered` (a tab fetched it) → `acknowledged` (the browser
started rendering) → `rendered` (in the DOM and painted) or `failed` (with `diagnostics`), or `expired`
(nobody polled within `display.retain_undelivered_minutes`). `no_display` means no tab is connected.

## Typical flow
1. `genui_capabilities` → 2. `genui_datasets {describe}` → 3. `genui_query_data` to look at real values →
4. write the definition (figures only via bindings) → `genui_validate` → 5. `genui_present` → report the delivery
state → 6. follow-ups with `genui_update` operations / `genui_display_control`.

Narration is part of the deck definition (`slides[].narration.{en,ar}`); its scripts and subtitles come out through `genui_export`. There is no separate narration tool, and no audio (no voice engine on this server).
