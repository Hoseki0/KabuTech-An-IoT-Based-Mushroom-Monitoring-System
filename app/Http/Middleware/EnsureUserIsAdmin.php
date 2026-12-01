<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class EnsureUserIsAdmin
{
    public function handle(Request $request, Closure $next): Response
    {
        $isAdminGuard = Auth::guard('admin')->check();
        $isWebAdmin   = Auth::guard('web')->check() && Auth::guard('web')->user()?->isAdmin();

        if (! $isAdminGuard && ! $isWebAdmin) {
            abort(403, 'Administrator access required.');
        }

        return $next($request);
    }
}
