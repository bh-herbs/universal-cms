<?php

namespace Modules\Content;

use App\Cms\Locales;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Support\Facades\Cache;
use Modules\Content\Models\ContentType;
use Throwable;

/**
 * Все типы контента сайта. Нужны на каждой странице и ещё до загрузки модулей, когда собирается меню админки,
 * поэтому хранятся в кэше и читаются мимо моделей.
 */
class Types
{
    protected const CACHE_KEY = 'cms.content.types';

    /** @var array<string, ContentType>|null */
    protected ?array $types = null;

    public function __construct(protected Application $app) {}

    /** @var array<string, array<string, ContentType>> язык => типы с переведёнными подписями */
    protected array $translated = [];

    /** @return array<string, ContentType> ключ => тип, подписи на языке страницы */
    public function all(): array
    {
        $locales = $this->app->make(Locales::class);

        return $locales->isTranslated() ? $this->translated[$locales->language()] ??= $this->translate() : $this->main();
    }

    /** @return array<string, ContentType> */
    protected function translate(): array
    {
        $types = array_map(fn (ContentType $type) => clone $type, $this->main());

        return ContentType::localizeAll(collect($types))->all();
    }

    /** @return array<string, ContentType> ключ => тип, подписи на основном языке */
    public function main(): array
    {
        if ($this->types !== null) {
            return $this->types;
        }

        try {
            $rows = Cache::rememberForever(self::CACHE_KEY, fn () => $this->app->make('db')->table('content_types')->orderBy('title')->get()->map(fn ($row) => (array) $row)->all());
        } catch (Throwable) {
            // Таблицы ещё нет: модуль включают прямо сейчас.
            return [];
        }

        $this->types = [];

        foreach ($rows as $row) {
            $this->types[$row['key']] = (new ContentType)->newFromBuilder($row);
        }

        return $this->types;
    }

    public function find(string $key): ?ContentType
    {
        return $this->all()[$key] ?? null;
    }

    public function bySlug(string $slug): ?ContentType
    {
        return array_find($this->all(), fn (ContentType $type) => $type->slug === $slug);
    }

    public function flush(): void
    {
        Cache::forget(self::CACHE_KEY);
        $this->types = null;
        $this->translated = [];
    }
}
