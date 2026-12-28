<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Only active admin users may call the MCP server with their token.
 */
class EnsureMcpAccess
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user || (int) $user->status !== 1) {
            return response()->json([
                'jsonrpc' => '2.0',
                'id' => null,
                'error' => [
                    'code' => -32003,
                    'message' => 'This account is inactive or not allowed to use MCP.',
                ],
            ], 403);
        }

        // Make Auth::id()/user() resolve the token owner for CMS history logging.
        Auth::shouldUse('sanctum');

        return $next($request);
    }
}
