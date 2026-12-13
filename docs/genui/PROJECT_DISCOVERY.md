# TAKEONE GenUI — Project Discovery

Read-only discovery performed on 2026-12-08 on branch `feature/ai-wonder`, before any
application code was written. **Facts** were verified by running commands on the box;
**Assumptions** are marked as such.

## 1. Environment (facts)

| Item | Finding |
|---|---|
| Host | `Realstate-Stage` (192.168.0.50). The working copy *is* the staging deploy path (`/var/www/realstate`), not a separate dev machine. |
| PHP | 8.3.36 on the box; **CI runs PHP 8.2** → code must stay 8.2-compatible. Extensions: bcmath, gd, mbstring, zip (no intl, no imagick, no redis). |
| Laravel | 12.59.0 |
| DB | SQLite (`database/database.sqlite`) holding a copy of production data + demo rows. Tests run on `:memory:` (phpunit.xml). |
| Queue | `QUEUE_CONNECTION=database`, but **no queue worker** (no supervisor, no systemd unit, no cron). Queued jobs would never run. |
| Broadcasting | `BROADCAST_CONNECTION=log`. **No Reverb / Pusher / WebSocket server.** |
| Cache / session | `database` driver for both. |
| Node | Node 20 + npm (used at deploy for `vite build`). |
| Browsers | Playwright's Chromium build 1234 at `/root/.cache/ms-playwright/` (root-only home dir; not readable by `www-data`). |
| Media | No system `ffmpeg`, no TTS engine, no LibreOffice. Playwright ships a restricted ffmpeg (VP8 only). |
| Python | `python3` present, `pip3` absent. |
| Network | Outbound HTTPS to npm, GitHub, Hugging Face works. |
| Resources | 4 vCPU, 8 GiB RAM (6.8 GiB free), 16 GiB free disk. No GPU. |
| Fonts | Figtree (public/fonts), DejaVu (DomPDF), Noto Color Emoji. **No Arabic font installed.** App loads Poppins from Google Fonts. |
| Tests | 1123 passing, 1 risky (baseline, 156 s). |

## 2. Backend architecture (facts)

- Classic Laravel MVC: 29 controllers, 20 models, 13 services (`app/Services`).
- Reusable verified calculations: `TenantLedgerService` (ledgers, ageing, group outstanding,
  financial summary), `ProfitLossService` (P&L by building/tenant), `DashboardAnalyticsService`
  (monthly series, building performance/snapshot), `CollectionReportService`, `VatReturnService`,
  `RentScheduleService`, `AttentionFeed`.
- Auth: session login, optional 2FA. **Authorization is role-based on `users.role`**
  (`admin`, `user`, `maintenance`, `accountant`) with *area* predicates on `User`:
  `canAccessPortfolio`, `canAccessAccounting`, `canAccessMaintenance`, `canViewReports`.
  Enforced by `EnsureUserHasRole`, `RestrictScopedRoles`, `RestrictDestructiveActions` middleware.
  No Policies, no Gates.
- **Organisation/tenant isolation:** the app is single-organisation. There is no `organization_id`.
  Isolation in GenUI therefore means *per-user ownership* + *role areas* (documented, not invented).
- Audit: `audit_logs` table + `AuditLog` model.
- Document generation: `barryvdh/laravel-dompdf` (PDF views under `resources/views/**/pdf`),
  `maatwebsite/excel`, `exports` table for export history.
- Branding: `BrandingSetting` (site/company name, tagline, logo, colours, email, letterhead logo data-URI).

## 3. Frontend architecture (facts)

- **Blade templates + vanilla JavaScript.** No React/Vue/Inertia. No TypeScript.
- Vite 7 + Tailwind 4 pipeline exists (`resources/css/app.css`, `resources/js/app.js`), but the
  application UI is styled by hand-written `public/css/app-core.css` (5 052 lines, token-based,
  light/dark via `data-theme`) + `app-mobile.css` (mobile app layer ≤768 px).
- Charts: Chart.js 4.4.4 from jsDelivr CDN on the dashboard only. Font Awesome 6.5 from CDN.
- `tests/Feature/UiConsistencyTest.php` enforces: no raw hex in page CSS, no redefining shared
  components in page CSS, only the documented breakpoints (430/600/768/769/900/1200/1400 px),
  no third-party UI framework stylesheets, tables inside scroll containers.
- No RTL / Arabic support in the existing UI.

## 4. MCP (facts)

- `laravel/mcp` ^0.8.2. One server: `App\Mcp\Servers\CompanyStatusServer` at `POST /mcp/company-status`
  (streamable HTTP), protected by `VerifyMcpToken` — **one shared bearer token** from
  `services.mcp.token`. No user identity, no rate limiting, read-only.
- Tools: `maintenance-status`, `leasing-status`, `accounts-receivable-status`, `property-overview`.
- **Integration rule:** the existing server, route and token remain untouched. GenUI is a second
  server with per-user identity (see ARCHITECTURE.md §6).

## 5. Business domain (facts)

Real-estate portfolio management (Bahrain, BHD, 3-decimal money):
Buildings → Floors → Property units; Tenants; Lease contracts; Invoices (rent), Payments,
Invoice notes (credit/debit); EWA bills (electricity/water) + payments; Expenses; Revenues;
Maintenance requests; Users/roles; Audit log.

Typical questions: occupancy and vacancy, rent roll, receivables and ageing, collections,
P&L by building, VAT returns, tenant payment history, lease expiries, maintenance backlog,
EWA consumption.

## 6. Infrastructure & workflow (facts)

- Git: `feature/*` → PR → `development` (auto-deploys to staging via self-hosted runner) →
  PR → `main` (production deploy). Remote fetch currently fails (stored GitHub credential rejected).
- Staging deploy runs `composer install --no-dev`, `npm ci && npm run build`, `rsync --delete`,
  `migrate --force`, caches. **Any root-owned path in the repo breaks the rsync step.**
- CI: PHP 8.2, `npm ci`, `npm run build`, `php artisan test`.

## 7. Capability inventory for Sections 37–78 (facts)

| Capability | Present? |
|---|---|
| PowerPoint export | No |
| Presentation libraries | No |
| Document publishing | DomPDF only (no Chromium-quality CSS, no Arabic shaping) |
| Media storage | Local disk (`storage/app`) |
| Audio processing / FFmpeg | No (Playwright's VP8-only ffmpeg is unusable for MP3/AAC) |
| TTS | No |
| AI providers | None configured; no paid AI keys |
| Background processing | Database queue configured, **no worker** |
| Translation services | None |

## 8. Assumptions (not verified)

- Production (192.168.0.48) has the same toolchain as staging (CLAUDE.md says so for PHP/Node).
  Not inspected — out of bounds without permission.
- External AI clients (ChatGPT, Claude) will connect over the public staging/production URL.
