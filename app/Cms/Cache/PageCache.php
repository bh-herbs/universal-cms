<?php

namespace App\Cms\Cache;

use App\Cms\Hooks;
use App\Cms\Locales;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response as BaseResponse;

/**
 * Готовые страницы сайта в файлах: только для гостей и только то, что одинаково для всех.
 *
 * Страницы лежат в папке нынешнего поколения. Сброс кэша начинает новое поколение: страница, которую начали
 * собирать до изменения, в него уже не попадёт.
 */
class PageCache
{
    /** Дольше страница не живёт: так сайт заметит и то, о чём ему не сообщили, например файлы темы по FTP. */
    protected const SECONDS = 3600;

    /** Больше страниц не храним: адреса с чужими именами сайта и регистром букв можно придумывать бесконечно. */
    protected const LIMIT = 5000;

    protected const MAX_BYTES = 2 * 1024 * 1024;

    /** Метки рекламы: содержимое от них не зависит. */
    protected const TRACKING = '/^(utm_\w+|gclid|gbraid|wbraid|fbclid|yclid|ysclid|_openstat|mc_cid|mc_eid)$/';

    public function __construct(protected Hooks $hooks, protected Locales $locales) {}

    public function isEnabled(): bool
    {
        return (bool) cms_setting('page_cache');
    }

    protected function directory(string $path = ''): string
    {
        return storage_path('framework/page-cache'.($path === '' ? '' : '/'.$path));
    }

    /** Может ли этот запрос получить общую страницу. Всех, у кого есть сессия, сайт обслуживает как обычно. */
    public function accepts(Request $request): bool
    {
        if (! $this->isEnabled() || ! $request->isMethodCacheable() || $request->ajax() || $request->headers->has('X-Livewire') || $request->headers->has('Authorization')) {
            return false;
        }

        foreach (array_keys($request->cookies->all()) as $cookie) {
            if (in_array($cookie, [config('session.cookie'), 'XSRF-TOKEN'], true) || str_starts_with((string) $cookie, 'remember_')) {
                return false;
            }
        }

        return ! $this->locales->isUntranslated(ltrim($request->getPathInfo(), '/'))
            && $this->query($request) !== null
            && ! $this->hooks->filter('page_cache.skip', false, $request);
    }

    /**
     * Часть адреса после "?", от которой зависит страница. null: такую страницу не храним.
     */
    protected function query(Request $request): ?string
    {
        $query = array_filter($request->query->all(), fn (int|string $key) => ! preg_match(self::TRACKING, (string) $key), ARRAY_FILTER_USE_KEY);

        return match (true) {
            $query === [] => '',
            array_keys($query) === ['page'] && is_string($query['page']) && preg_match('/^[1-9]\d{0,3}$/D', $query['page']) === 1 => 'page='.$query['page'],
            default => null,
        };
    }

    protected function file(Request $request, string $generation): string
    {
        $key = implode("\n", [$request->getSchemeAndHttpHost(), $request->getBasePath(), strtok($request->server('REQUEST_URI', '/'), '?'), $this->query($request)]);

        return $this->directory($generation.'/'.hash('sha256', $key));
    }

    /** Нынешнее поколение. Пустая строка: хранить страницы негде. */
    public function generation(): string
    {
        [$generation, $until] = explode(' ', (string) @file_get_contents($this->directory('current'))) + ['', '0'];

        return preg_match('/^\w{20}$/D', $generation) && (int) $until > now()->timestamp ? $generation : $this->start();
    }

    protected function start(): string
    {
        $generation = Str::random(20);
        // Запись с датой в будущем появится на сайте сама: к этому моменту кэш должен устареть.
        $until = $this->hooks->filter('page_cache.until', null);
        $limit = now()->addDay();

        // Папку нельзя записать: сайт работает без кэша.
        return rescue(function () use ($generation, $until, $limit): string {
            File::ensureDirectoryExists($this->directory($generation));
            File::replace($this->directory('current'), $generation.' '.($until instanceof CarbonInterface && $until->lt($limit) ? $until : $limit)->timestamp);

            return $generation;
        }, '', report: false);
    }

    /**
     * Для фильтра "page_cache.until": более раннее из уже известного времени и ближайшей даты публикации в будущем.
     *
     * @param  Builder<*>  $query
     */
    public static function earliest(?CarbonInterface $until, Builder $query): ?CarbonInterface
    {
        $next = $query->where('published_at', '>', now())->min('published_at');
        $next = $next ? Carbon::parse($next) : null;

        return $until && $next ? $until->min($next) : ($next ?? $until);
    }

    public function get(Request $request, string $generation): ?Response
    {
        $file = $this->file($request, $generation);

        if ($generation === '' || ! is_file($file) || filemtime($file) + self::SECONDS < time()) {
            return null;
        }

        [$head, $body] = explode("\n", (string) @file_get_contents($file), 2) + ['', ''];
        $headers = json_decode($head, true);

        if (! is_array($headers) || $body === '') {
            return null;
        }

        $response = new Response($body, 200, $headers + ['X-Page-Cache' => 'hit']);
        $response->setEtag(hash('xxh128', $body), true);
        $response->isNotModified($request);

        return $response;
    }

    /**
     * Сохраняет страницу, если она одинакова для всех.
     *
     * @param  string  $generation  поколение на момент, когда страницу начали собирать
     * @param  array<int, string>  $secrets  то, чего в общей странице быть не должно: ключ CSRF и номер сессии
     */
    public function put(Request $request, BaseResponse $response, string $generation, array $secrets): bool
    {
        if ($generation === '' || ! $this->isPublic($request, $response, $secrets) || $generation !== $this->generation()) {
            return false;
        }

        $headers = array_diff_key($response->headers->all(), array_flip(['date', 'cache-control', 'set-cookie', 'content-length', 'connection']));

        if (random_int(1, 50) === 1 && count(File::files($this->directory($generation))) > self::LIMIT) {
            $this->flush();

            return false;
        }

        return rescue(function () use ($request, $response, $generation, $headers): bool {
            File::replace($this->file($request, $generation), json_encode($headers)."\n".$response->getContent());

            return true;
        }, false, report: false);
    }

    /** @param  array<int, string>  $secrets */
    protected function isPublic(Request $request, BaseResponse $response, array $secrets): bool
    {
        $html = $response instanceof Response ? (string) $response->getContent() : '';

        return $response->getStatusCode() === 200
            && $html !== '' && strlen($html) <= self::MAX_BYTES
            && $request->isMethod('GET')
            // Метки рекламы могли попасть в ссылки страницы.
            && count($request->query->all()) === ($this->query($request) === '' ? 0 : 1)
            && str_starts_with((string) $response->headers->get('Content-Type'), 'text/html')
            && $response->headers->getCookies() === [] && ! $response->headers->has('Set-Cookie')
            && ! $response->headers->hasCacheControlDirective('no-store')
            && ! preg_match('/name=["\']?_token\b|csrf-token|data-csrf|wire:snapshot/i', $html)
            && ! Str::contains($html, array_filter($secrets));
    }

    /** Содержимое сайта изменилось: прежние страницы больше не показываем. */
    public function flush(): void
    {
        if (! is_dir($this->directory())) {
            return;
        }

        File::delete($this->directory('current'));

        // Файлов может быть много: сначала убираем их из виду, потом удаляем.
        foreach (File::directories($this->directory()) as $directory) {
            rescue(fn () => File::deleteDirectory($directory), report: false);
        }
    }
}
