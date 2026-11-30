<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * A banned player is logged out on their next request (page, game call, chat or realtime auth).
 */
class LogoutBanned
{
    public const MESSAGE = 'This account is suspended. Contact support if you think this is a mistake.';

    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->user()?->isBanned()) {
            return $next($request);
        }

        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        if ($request->expectsJson()) {
            return response()->json(['message' => self::MESSAGE], 403);
        }

        return redirect()->route('login')->with('error', self::MESSAGE);
    }
}
