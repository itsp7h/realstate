<?php

use App\Http\Middleware\VerifyMcpToken;
use App\Mcp\Servers\CompanyStatusServer;
use Illuminate\Support\Facades\Route;
use Laravel\Mcp\Facades\Mcp;

Mcp::web('/mcp/company-status', CompanyStatusServer::class)
    ->middleware([VerifyMcpToken::class]);

// OAuth discovery (/.well-known/oauth-*) and dynamic client registration
// (/oauth/register) for clients that connect by URL alone — claude.ai and the
// Claude apps. Authorisation and tokens are Passport's own /oauth routes; the
// consent screen is resources/views/genui/oauth/authorize.blade.php.
// Registration is open to anyone by design (that is how a client introduces
// itself), so it is rate-limited per address to keep the clients table from
// being filled by a script.
Route::middleware('throttle:30,1')->group(fn () => Mcp::oauthRoutes());

// TAKEONE GenUI: a personal genui_ token or an OAuth token, so every tool runs
// as the person who connected the AI client (see docs/genui/MCP_TOOLS.md).
Mcp::web('/mcp/genui', \App\Mcp\Servers\GenUIServer::class)
    // Per-address cap first (before any token lookup), then the per-user cap.
    ->middleware(['throttle:genui-mcp-ip', \App\Http\Middleware\AuthenticateGenUIToken::class, 'throttle:genui-mcp']);
