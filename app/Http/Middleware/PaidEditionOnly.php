<?php

namespace App\Http\Middleware;

use App\Support\Edition;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Pages that only exist on Qwarterz.com (plans, billing, contests, ads). Breeze is all free.
 */
class PaidEditionOnly
{
    public function handle(Request $request, Closure $next): Response
    {
        abort_unless(Edition::current()->hasPaidFeatures(), 404);

        return $next($request);
    }
}
