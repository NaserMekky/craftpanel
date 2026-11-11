<?php

namespace CraftPanel\Builder\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The builder writes files, so it is disabled unless explicitly allowed.
 * By default it is enabled in the `local` environment only.
 */
final class EnsureBuilderIsEnabled
{
    public function handle(Request $request, Closure $next): Response
    {
        $enabled = config('craft.builder.enabled');

        if ($enabled === null) {
            $enabled = app()->environment('local');
        }

        abort_unless((bool) $enabled, 404);

        return $next($request);
    }
}
