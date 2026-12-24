<?php

namespace App\Cms;

use App\Cms\Content\Translatable;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Database\Eloquent\Model;

/**
 * Адреса открытой страницы на других языках: для переключателя языков и тегов hreflang.
 * Страница с содержимым называет их сама, у остальных (список записей, поиск) адрес отличается только языком.
 */
class Alternates
{
    /** @var array<string, string>|null */
    protected ?array $urls = null;

    public function __construct(protected Application $app, protected Locales $locales, protected Hooks $hooks) {}

    /** @param  Model|array<string, string>  $urls  модель с трейтом Translatable или язык => адрес */
    public function set(Model|array $urls): void
    {
        /** @var Model&Translatable $urls */
        $this->urls = is_array($urls) ? $urls : $urls->languageUrls();
    }

    /** @return array<string, string> язык => адрес, только существующие переводы */
    public function all(): array
    {
        if (! $this->locales->isMultilingual()) {
            return [];
        }

        $urls = $this->urls ?? $this->everywhere($this->app->make('request')->path());

        return $this->hooks->filter('site.alternates', $urls, $this->app->make('request'));
    }

    /** @return array<int, array{locale: string, name: string, url: string, current: bool}> языки для переключателя, пусто у сайта с одним языком */
    public function switcher(): array
    {
        if (! $this->locales->isMultilingual()) {
            return [];
        }

        $urls = $this->all();
        $items = [];

        foreach ($this->everywhere('/') as $locale => $home) {
            $items[] = [
                'locale' => $locale,
                'name' => $this->locales->all()[$locale],
                // Перевода нет: ведём на главную этого языка.
                'url' => $urls[$locale] ?? $home,
                'current' => $locale === $this->locales->language(),
            ];
        }

        return $items;
    }

    /** @return array<string, string> */
    protected function everywhere(string $path): array
    {
        $urls = [];

        foreach (array_keys($this->locales->languages()) as $locale) {
            $urls[$locale] = $this->locales->within($locale, fn () => url('/'.ltrim($path, '/')));
        }

        return $urls;
    }
}
