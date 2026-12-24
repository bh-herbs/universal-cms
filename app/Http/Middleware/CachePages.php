<?php

namespace App\Http\Middleware;

use App\Cms\Cache\PageCache;
use App\Cms\Install\Installer;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * Отдаёт гостям готовые страницы. Стоит до сессии: у страницы из кэша нет ни сессии, ни cookie.
 */
class CachePages
{
    /** Раз в столько секунд один посетитель проходит обычным путём: без cron на посещениях держатся публикация по времени и повторы писем. */
    protected const PASS_SECONDS = 60;

    public function __construct(protected PageCache $cache) {}

    public function handle(Request $request, Closure $next): Response
    {
        if (! Installer::isInstalled() || ! $this->cache->accepts($request)) {
            return $next($request);
        }

        $generation = $this->cache->generation();

        if (! Cache::add('cms.page-cache.pass', true, self::PASS_SECONDS) && $page = $this->cache->get($request, $generation)) {
            return $page;
        }

        $response = $next($request);
        $secrets = $this->dropEmptySession($request, $response);

        if ($secrets !== null && $this->cache->put($request, $response, $generation, $secrets)) {
            $response->headers->set('X-Page-Cache', 'miss');
        }

        return $response;
    }

    /**
     * Laravel открывает сессию каждому гостю. Если странице она не понадобилась, убираем её вместе с cookie:
     * иначе следующую страницу этот посетитель уже не получил бы из кэша. Сессию, которой воспользовались, не трогаем.
     *
     * @return array<int, string>|null ключ CSRF и номера этой сессии. null: сессия нужна, страница личная
     */
    protected function dropEmptySession(Request $request, Response $response): ?array
    {
        if (! $request->hasSession() || auth()->check()) {
            return null;
        }

        $session = $request->session();
        $data = $session->all();
        $flash = array_filter($data['_flash'] ?? []);
        unset($data['_token'], $data['_previous'], $data['_flash'], $data['errors']);
        // Filament даёт каждой сессии случайный номер ящика для уведомлений. Сам по себе он ничего не значит.
        $secrets = [$session->token(), $session->getId(), $data['filament']['notifications']['mailbox'] ?? null];
        Arr::forget($data, 'filament.notifications.mailbox');
        $data = array_filter($data, fn (mixed $value) => $value !== ['notifications' => []] && $value !== []);

        if ($data || $flash || Str::contains((string) $response->getContent(), array_filter($secrets))) {
            return null;
        }

        foreach ($response->headers->getCookies() as $cookie) {
            if (in_array($cookie->getName(), [config('session.cookie'), 'XSRF-TOKEN'], true)) {
                $response->headers->removeCookie($cookie->getName(), $cookie->getPath(), $cookie->getDomain());
            }
        }

        $session->getHandler()->destroy($secrets[1]);

        return array_values(array_filter($secrets));
    }
}
