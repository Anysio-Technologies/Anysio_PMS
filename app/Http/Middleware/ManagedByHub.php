<?php

namespace App\Http\Middleware;

use App\Services\Hub\HubMode;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Stops changes that the Anysio hub now owns (accounts, plans, subscriptions) while AUTH_DRIVER=hub,
 * so PMS's synced copy never drifts from the hub. Pages still open; only saving is stopped.
 */
class ManagedByHub
{
    public const MESSAGE = 'This is now managed in your Anysio account.';

    public function handle(Request $request, Closure $next): Response
    {
        if (! HubMode::enabled() || $request->isMethodSafe()) {
            return $next($request);
        }

        return $request->expectsJson()
            ? response()->json(['message' => self::MESSAGE], 409)
            : redirect()->back()->with('error', self::MESSAGE);
    }
}
