<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Requires a feature (multiplayer, group, messaging, ...). Pages show the plan offer instead of a
 * bare error; JSON calls get a 403 with a message.
 */
class EnsureFeature
{
    public function handle(Request $request, Closure $next, string $feature): Response
    {
        $user = $request->user();

        if ($user && $user->canUse($feature)) {
            return $next($request);
        }

        $message = 'This needs the Ranked plan.';
        if ($request->expectsJson()) {
            return response()->json(['message' => $message], 403);
        }

        return response()->view('billing.upsell', ['feature' => $feature], 403);
    }
}
