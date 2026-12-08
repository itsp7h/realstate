# TAKEONE GenUI — Security model

## Identity and authorisation
- **MCP:** personal bearer tokens (`genui_access_tokens`, SHA-256 hashed; plain shown once; expiry
  `genui.mcp.token_ttl_days`; revocable). The token resolves to one user; tools run as that user.
  Failed authentication is audited (`mcp.auth_failed`).
- **Access gate:** `EnsureGenUIAccess` / `AuthenticateGenUIToken` require the feature enabled and the user's role in
  the `allowed_roles` setting.
- **Datasets** declare an area (`portfolio`, `accounting`, `reports`, `maintenance`, `admin`, `any`) mapped to the
  same role predicates the application's own routes use. A dataset the user cannot read is not listed, cannot be
  queried, and a binding to it resolves to a `forbidden` error frame. Snapshots are only opened if the user may
  still read every dataset in them.
- **Documents and exports are owner-only.** Others get **404**, never 403, so existence is not disclosed.

## Display sessions
- A display id is not a credential. Every poll/ack/update/close needs the owner's session **and** the per-tab
  secret issued at registration (`X-GenUI-Display-Secret`, stored hashed). Wrong secret / other user → 404.
- Shared displays are reachable only by explicit name/id, and only for `public`/`internal` documents.
- Events expire if undelivered; acks are monotonic (duplicates and out-of-order acks are ignored).

## Rendering untrusted definitions
- Definitions are validated against closed schemas (unknown properties rejected, enums, length caps, max depth,
  max components, max bindings, max inline rows, max definition bytes).
- The renderer never uses `innerHTML` for definition or data text (DOM text nodes only); icons come from a
  fixed vocabulary; images only via `/genui/assets/{type}:{id}` (server-authorised), never remote URLs.
- Inline (AI-supplied) data is marked "Figures supplied by the AI, not from company records".

## Exports
- PDFs render from a frozen snapshot in headless Chromium with **all network blocked** (request interception
  on a private origin serving only `public/build` and `public/css`); no cookies or session in the page.
- CSV cells starting with `= + - @ \t \r` (non-numeric) are prefixed with `'` to prevent formula injection.
- Downloads: `Content-Disposition: attachment` (inline only for PDF preview), `nosniff`, `no-store`; files
  expire after `genui.storage.export_retention_days`.

## Audit
`genui_activity` records MCP calls (tool, outcome, duration, document), display registration and render
failures, export start/finish/failure/download, and denied access. Secrets/tokens are scrubbed.

## Known pre-existing issue (not GenUI)
`routes/web.php` on `development` contains `/__qa-auth/{id}` login-bypass routes spoofable via
`X-Forwarded-For` (`trustProxies(at: '*')`). See IMPLEMENTATION_STATUS.md → Blockers.
