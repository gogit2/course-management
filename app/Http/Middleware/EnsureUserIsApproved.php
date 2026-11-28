<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureUserIsApproved
{
    /**
     * Block users whose account is still waiting for admin approval.
     */
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->user()?->isPending()) {
            abort(403, 'Your account is pending admin approval.');
        }

        return $next($request);
    }
}
