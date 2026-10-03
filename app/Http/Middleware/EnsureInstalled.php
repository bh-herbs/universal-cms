<?php

namespace App\Http\Middleware;

use App\Cms\Install\Installer;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Пока CMS не установлена, все запросы ведут на мастер установки.
 */
class EnsureInstalled
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! Installer::isInstalled() && ! $request->routeIs('install.*')) {
            return redirect()->route('install.show');
        }

        return $next($request);
    }
}
