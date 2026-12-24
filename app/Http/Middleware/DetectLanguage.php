<?php

namespace App\Http\Middleware;

use App\Cms\Locales;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Язык страницы из адреса: /uz/blog это /blog на узбекском. Язык снимается с адреса до маршрутов,
 * поэтому маршруты ядра и модулей о нём не знают, а url() и route() возвращают его в ссылки сами.
 */
class DetectLanguage
{
    public function __construct(protected Locales $locales) {}

    public function handle(Request $request, Closure $next): Response
    {
        [$locale, $rest] = explode('/', ltrim($request->getPathInfo(), '/'), 2) + [1 => ''];

        if (! $this->locales->isMultilingual() || ! $this->locales->isEnabled($locale) || $this->locales->isUntranslated($rest)) {
            return $next($request);
        }

        // Основной язык живёт без приставки: у каждой страницы один адрес.
        if ($locale === $this->locales->default()) {
            $query = (string) $request->server('QUERY_STRING');

            // Адрес только от корня сайта: из /ru//evil.com не должна получиться ссылка на чужой сайт.
            $target = $request->getBasePath().'/'.ltrim($rest, '/\\');

            return new RedirectResponse($target.($query === '' ? '' : '?'.$query), $request->isMethodSafe() ? 301 : 308, ['Cache-Control' => 'no-cache']);
        }

        // Меняется только путь для маршрутов. Полный адрес запроса остаётся настоящим: он нужен постраничным спискам.
        $path = '/'.$rest;
        (function () use ($path): void {
            $this->pathInfo = $path;
        })->call($request);

        return $this->locales->within($locale, fn () => $next($request));
    }
}
