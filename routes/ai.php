<?php

use App\Http\Middleware\VerifyMcpToken;
use App\Mcp\Servers\CompanyStatusServer;
use Laravel\Mcp\Facades\Mcp;

Mcp::web('/mcp/company-status', CompanyStatusServer::class)
    ->middleware([VerifyMcpToken::class]);

// TAKEONE GenUI: per-user tokens, so every tool runs as the person who
// connected the AI client (see docs/genui/MCP_TOOLS.md).
Mcp::web('/mcp/genui', \App\Mcp\Servers\GenUIServer::class)
    // Per-address cap first (before any token lookup), then the per-user cap.
    ->middleware(['throttle:genui-mcp-ip', \App\Http\Middleware\AuthenticateGenUIToken::class, 'throttle:genui-mcp']);
