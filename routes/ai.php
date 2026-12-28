<?php

use App\Http\Middleware\EnsureMcpAccess;
use App\Mcp\Servers\AdminServer;
use Laravel\Mcp\Facades\Mcp;

// Remote AI agents connect with: Authorization: Bearer <token created in Admin > MCP Access>
Mcp::web('/mcp', AdminServer::class)
    ->middleware(['auth:sanctum', EnsureMcpAccess::class, 'throttle:120,1']);
