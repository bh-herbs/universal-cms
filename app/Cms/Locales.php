<?php

namespace App\Cms;

use App\Models\Translation;
use Closure;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Support\Carbon;

/**
 * Язык сайта и админки. Список языков задаётся в config/cms.php ("locales"), выбор хранится
 * в настройке "locale". Пока её нет, действует APP_LOCALE из .env.
 *
 * Дополнительные языки сайта лежат в настройке "languages". Их страницы открываются с приставкой: /uz/blog.
 * Админка всегда на основном языке.
 */
class Locales
{
    /** Адреса, которых языки не касаются: админка, файлы и служебные страницы. */
    protected const UNTRANSLATED = ['admin', 'install', 'livewire', 'theme-assets', 'uploads', 'storage', 'up', 'api', 'sitemap.xml', 'robots.txt'];

    /** Язык страницы, если он не основной. */
    protected ?string $language = null;

    /** Язык из .env. Запоминаем сразу: вместе с языком страницы Laravel меняет и config('app.locale'). */
    protected string $fallback;

    public function __construct(
        protected Application $app,
        protected Settings $settings,
    ) {
        $this->fallback = (string) config('app.locale');
    }

    /** @return array<string, string> код языка => название на этом языке */
    public function all(): array
    {
        return config('cms.locales');
    }

    public function has(?string $locale): bool
    {
        return $locale !== null && array_key_exists($locale, $this->all());
    }

    public function current(): string
    {
        return $this->app->getLocale();
    }

    /** Основной язык: его страницы открываются без приставки. */
    public function default(): string
    {
        $locale = $this->settings->get('locale');

        return is_string($locale) && $this->has($locale) ? $locale : $this->fallback;
    }

    /** @return array<string, string> языки сайта: основной и включённые в настройках */
    public function languages(): array
    {
        $extra = $this->settings->get('languages');

        return array_intersect_key($this->all(), [$this->default() => 1])
            + array_intersect_key($this->all(), array_flip(array_filter(is_array($extra) ? $extra : [], is_string(...))));
    }

    /** @return array<string, string> языки, на которые переводят */
    public function translations(): array
    {
        return array_diff_key($this->languages(), [$this->default() => 1]);
    }

    public function isMultilingual(): bool
    {
        return count($this->languages()) > 1;
    }

    public function isEnabled(string $locale): bool
    {
        return isset($this->languages()[$locale]);
    }

    /** Язык открытой страницы. */
    public function language(): string
    {
        return $this->language ?? $this->default();
    }

    /** На сайте уже есть переводы: основной язык менять нельзя, иначе тексты и адреса перепутаются. */
    public function hasTranslations(): bool
    {
        return Translation::query()->exists()
            || array_any(array_keys($this->settings->all()), fn (string $key) => str_contains($key, '@') && filled($this->settings->all()[$key]));
    }

    /** Адрес на сайте, который займёт приставка языка, или null: страницу /uz включённый язык закрыл бы собой. */
    public function takenBy(string $locale): ?string
    {
        if (file_exists(public_path($locale))) {
            return '/'.$locale;
        }

        $root = rtrim(url('/'), '/').'/'.$locale;
        $urls = array_column($this->app->make(Hooks::class)->filter('sitemap.urls', []), 'loc');
        $taken = array_find($urls, fn (string $url) => $url === $root || str_starts_with($url, $root.'/'));

        return $taken === null ? null : substr($taken, strlen(rtrim(url('/'), '/')));
    }

    /** Страница открыта не на основном языке. */
    public function isTranslated(): bool
    {
        return $this->language !== null;
    }

    /**
     * Выполняет действие на другом языке сайта: тексты, настройки и ссылки будут на нём.
     *
     * @template T
     *
     * @param  Closure(): T  $callback
     * @return T
     */
    public function within(string $locale, Closure $callback): mixed
    {
        [$language, $current] = [$this->language, $this->current()];
        $this->language = $locale === $this->default() ? null : $locale;
        $this->settings->useLanguage($this->language);
        $this->use($locale);

        try {
            return $callback();
        } finally {
            $this->language = $language;
            $this->settings->useLanguage($language);
            $this->use($current);
        }
    }

    /** Добавляет приставку языка к пути внутри сайта: /blog превращается в /uz/blog. */
    public function path(string $path): string
    {
        if ($this->language === null || $this->isUntranslated($path) || $this->isEnabled($this->segment($path))) {
            return $path;
        }

        return rtrim('/'.$this->language.'/'.ltrim($path, '/'), '/');
    }

    public function isUntranslated(string $path): bool
    {
        // У Livewire в адресе есть отпечаток: livewire-1a2b3c.
        return in_array(explode('-', $this->segment($path))[0], self::UNTRANSLATED, true) || in_array($this->segment($path), self::UNTRANSLATED, true);
    }

    protected function segment(string $path): string
    {
        return (string) strtok(ltrim($path, '/').'/', '/?#');
    }

    /** Включает язык из настроек сайта. */
    public function apply(): void
    {
        $locale = $this->settings->get('locale');

        $this->use(is_string($locale) && $this->has($locale) ? $locale : $this->current());
    }

    /** Включает указанный язык до конца запроса. */
    public function use(string $locale): void
    {
        $this->app->setLocale($locale);

        // В Carbon "uz" — кириллица, а интерфейс CMS на латинице. Месяцы внутри даты пишутся со строчной буквы.
        if ($locale === 'uz') {
            Carbon::setLocale('uz_Latn');
            Carbon::getTranslator()->setMessages('uz_Latn', ['months' => [
                'yanvar', 'fevral', 'mart', 'aprel', 'may', 'iyun',
                'iyul', 'avgust', 'sentabr', 'oktabr', 'noyabr', 'dekabr',
            ]]);
        }
    }

    /**
     * Переводы текстов из module.json и theme.json: lang/{язык}.json рядом с манифестом, ключ — исходный текст.
     * Читаем файл сами, а не через переводчик Laravel: так видны и выключенные модули,
     * а испорченный файл перевода не ломает сайт.
     *
     * @return array<string, string>
     */
    public static function manifestTexts(string $path): array
    {
        $file = $path.'/lang/'.app()->getLocale().'.json';
        $texts = is_file($file) ? json_decode((string) file_get_contents($file), true) : null;

        return is_array($texts) ? array_filter($texts, is_string(...)) : [];
    }
}
