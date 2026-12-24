<?php

namespace App\Http\Controllers;

use App\Cms\Api\ApiError;
use App\Cms\Api\ApiResource;
use App\Cms\Hooks;
use App\Cms\Locales;
use App\Models\Menu;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * API только для чтения: /api/v1/{раздел} и /api/v1/{раздел}/{запись}. Разделы добавляют модули, см. ApiResource.
 */
class ApiController
{
    /** Запросов в минуту с одного адреса, если в настройках не указано другое. */
    public const RATE_LIMIT = 120;

    public const PER_PAGE = 20;

    public const MAX_PER_PAGE = 100;

    public function __construct(protected Hooks $hooks, protected Locales $locales) {}

    public function __invoke(Request $request, string $path = ''): JsonResponse
    {
        cms_setting('api_enabled') || throw new ApiError(404, 'api_off', 'The API of this site is switched off.');

        $path = trim($path, '/');
        $language = $request->query('lang', $this->locales->default());

        if (! is_string($language) || ! isset($this->locales->languages()[$language])) {
            throw new ApiError(422, 'unknown_language', 'Use one of the languages of the site: '.implode(', ', array_keys($this->locales->languages())).'.');
        }

        return $this->locales->within($language, function () use ($request, $path, $language): JsonResponse {
            $resources = $this->resources();

            if ($path === '') {
                return $this->answer($request, [
                    'data' => array_map(fn (string $name) => ['name' => $name, 'url' => $this->url($name)], array_keys($resources)),
                    'meta' => ['languages' => array_keys($this->locales->languages()), 'default_language' => $this->locales->default()],
                ]);
            }

            if (isset($resources[$path])) {
                return $this->answer($request, $this->list($request, $resources[$path], $path, $language));
            }

            // Последняя часть адреса это запись: "entries/flat/dvushka" лежит в разделе "entries/flat".
            $resource = $resources[dirname($path)] ?? null;
            $model = $resource?->find(basename($path)) ?? throw new ApiError(404, 'not_found', 'There is nothing at this address, or it is not published in this language.');

            return $this->answer($request, ['data' => $this->item($resource, $model, true), 'meta' => ['lang' => $language]]);
        });
    }

    /** @return array<string, ApiResource> */
    protected function resources(): array
    {
        $resources = array_filter($this->hooks->filter('api.resources', []), fn (mixed $resource) => $resource instanceof ApiResource);

        return $resources + ['menus' => new ApiResource(
            fn () => Menu::query()->orderBy('id'),
            fn (Menu $menu) => ['location' => $menu->location, 'items' => cms_menu($menu->location)],
            fn (Builder $query, string $location) => $query->where('location', $location),
        )];
    }

    /** @return array<string, mixed> */
    protected function list(Request $request, ApiResource $resource, string $path, string $language): array
    {
        $page = $this->number($request, 'page', 1, 100000);
        $perPage = $this->number($request, 'per_page', self::PER_PAGE, self::MAX_PER_PAGE);
        $found = ($resource->query)()->paginate($perPage, page: $page);
        $link = fn (int $number) => $this->url($path).'?'.http_build_query(array_filter([
            'lang' => $language === $this->locales->default() ? null : $language,
            'page' => $number,
            'per_page' => $perPage === self::PER_PAGE ? null : $perPage,
        ]));

        return [
            'data' => array_map(fn (Model $model) => $this->item($resource, $model, false), $found->items()),
            'meta' => ['lang' => $language, 'page' => $page, 'per_page' => $perPage, 'total' => $found->total(), 'pages' => $found->lastPage()],
            'links' => ['next' => $found->hasMorePages() ? $link($page + 1) : null, 'previous' => $page > 1 ? $link(min($page - 1, $found->lastPage())) : null],
        ];
    }

    /** @return array<string, mixed> */
    protected function item(ApiResource $resource, Model $model, bool $full): array
    {
        $item = ($resource->item)($model, $full);

        return $full && method_exists($model, 'languageUrls') && ! $model instanceof Menu ? $item + ['languages' => $model->languageUrls() ?: [$this->locales->default() => $model->url()]] : $item;
    }

    protected function number(Request $request, string $name, int $default, int $max): int
    {
        $value = $request->query($name, (string) $default);

        if (! is_string($value) || preg_match('/^[1-9]\d{0,5}$/D', $value) !== 1 || (int) $value > $max) {
            throw new ApiError(422, 'bad_parameter', "\"{$name}\" must be a number from 1 to {$max}.");
        }

        return (int) $value;
    }

    /** Адреса API без приставки языка: язык в параметре "lang". */
    protected function url(string $path): string
    {
        return $this->locales->within($this->locales->default(), fn () => url('api/v1/'.$path));
    }

    /** @param  array<string, mixed>  $data */
    protected function answer(Request $request, array $data): JsonResponse
    {
        $response = new JsonResponse($data);
        $response->setEncodingOptions(JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $response->headers->set('Cache-Control', 'no-cache');
        $response->setEtag(hash('xxh128', (string) $response->getContent()));
        $response->isNotModified($request);

        return $response;
    }
}
