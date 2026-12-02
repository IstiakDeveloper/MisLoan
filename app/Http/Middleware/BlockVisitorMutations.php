<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class BlockVisitorMutations
{
    /**
     * Allow read-only HTTP methods and logout for Visitor users; block all mutations.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user || ! method_exists($user, 'isVisitor') || ! $user->isVisitor()) {
            return $next($request);
        }

        if (in_array($request->method(), ['GET', 'HEAD', 'OPTIONS'], true)) {
            return $next($request);
        }

        if ($request->routeIs('logout') || $request->is('logout')) {
            return $next($request);
        }

        abort(403, 'Visitor accounts have read-only access and cannot create, edit, or delete data.');
    }
}
