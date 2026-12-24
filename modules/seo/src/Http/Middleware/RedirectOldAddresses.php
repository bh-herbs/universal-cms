<?php

namespace Modules\Seo\Http\Middleware;

use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Modules\Seo\Models\Redirect;
use Symfony\Component\HttpFoundation\Response;

class RedirectOldAddresses
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->isMethodSafe() || $request->is('admin', 'admin/*') || ! ($redirect = Redirect::match($this->address($request)))) {
            return $next($request);
        }

        $target = $redirect->target((string) $request->server('QUERY_STRING'));

        // Две строки, поправленные в базе вручную, не должны закрыть страницу петлёй.
        if (Redirect::makesLoop($redirect->from, $redirect->to)) {
            return $next($request);
        }

        if ($request->isMethod('GET')) {
            Redirect::query()->toBase()->where('id', $redirect->id)->increment('hits', 1, ['last_hit_at' => now()]);
        }

        // Без no-cache браузер запомнит переадресацию навсегда, и исправить ошибку будет нельзя.
        return new RedirectResponse($target, 301, ['Cache-Control' => 'no-cache']);
    }

    /** Адрес от корня сайта вместе с index.php, если он был в старой ссылке: Laravel такую часть отбрасывает. */
    protected function address(Request $request): string
    {
        return '/'.ltrim(substr($request->getRequestUri(), strlen($request->getBasePath())), '/');
    }
}
