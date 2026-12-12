<?php

namespace App\Http\Middleware;

use App\Models\Shop;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class ResolveOwnedCatalogShop
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        abort_unless($user?->hasRole('SHOP_OWNER'), 403);

        $request->attributes->set(Shop::class, $user->shop()->firstOrFail());

        return $next($request);
    }
}
