<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class RequireRole
{
    public function handle(Request $request, Closure $next, string ...$roles): Response
    {
        $user = $request->user();

        abort_unless($user !== null && $user->isActive(), 403);
        abort_unless($user->hasRole('ADMIN') || $user->hasRole(...$roles), 403);

        return $next($request);
    }
}
