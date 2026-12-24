<?php

use App\Cms\Alternates;
use App\Cms\Content\Links;
use App\Cms\Content\NoEntries;
use App\Cms\Hooks;
use App\Cms\Settings;
use App\Cms\Subfolder;
use App\Cms\Themes\ThemeManager;
use App\Cms\Themes\ThemeSettings;
use App\Models\Menu;
use Carbon\CarbonInterface;
use Modules\Content\EntryQuery;

if (! function_exists('cms_setting')) {
    function cms_setting(string $key, mixed $default = null): mixed
    {
        return app(Settings::class)->get($key, $default);
    }
}

if (! function_exists('cms_timezone')) {
    /** Часовой пояс сайта. В базе время всегда в UTC, а показываем и спрашиваем его по часам сайта. */
    function cms_timezone(): string
    {
        $zone = (string) cms_setting('timezone');

        return in_array($zone, timezone_identifiers_list(), true) ? $zone : config('app.timezone');
    }
}

if (! function_exists('cms_date')) {
    /** Время из базы по часам сайта и на его языке. Формат как у date(). */
    function cms_date(CarbonInterface $date, string $format): string
    {
        return $date->toImmutable()->setTimezone(cms_timezone())->translatedFormat($format);
    }
}

if (! function_exists('cms_filter')) {
    function cms_filter(string $hook, mixed $value, mixed ...$args): mixed
    {
        return app(Hooks::class)->filter($hook, $value, ...$args);
    }
}

if (! function_exists('cms_menu')) {
    /** Пункты меню для места в теме (main, footer, ...). */
    function cms_menu(string $location): array
    {
        $clean = function (array $items) use (&$clean): array {
            return array_map(fn (array $item) => [
                ...$item,
                'url' => Links::isSafe((string) ($item['url'] ?? '')) ? Subfolder::link((string) ($item['url'] ?? '')) : '#',
                'children' => $clean($item['children'] ?? []),
            ], $items);
        };

        return $clean(Menu::query()->where('location', $location)->first()?->inCurrentLanguage()->items ?? []);
    }
}

if (! function_exists('cms_languages')) {
    /**
     * Языки сайта для переключателя, пусто у сайта с одним языком.
     *
     * @return array<int, array{locale: string, name: string, url: string, current: bool}>
     */
    function cms_languages(): array
    {
        return app(Alternates::class)->switcher();
    }
}

if (! function_exists('cms_entries')) {
    /**
     * Опубликованные записи своего типа: cms_entries('event')->where('city', 'Самарканд')->orderBy('starts_at')->limit(3)->get().
     * Если модуль "Типы контента" выключен, результат пустой.
     *
     * @return EntryQuery|NoEntries
     */
    function cms_entries(string $type): object
    {
        return app()->bound('cms.entries') ? app('cms.entries')($type) : new NoEntries;
    }
}

if (! function_exists('theme_asset')) {
    function theme_asset(string $file): string
    {
        return app(ThemeManager::class)->assetUrl($file);
    }
}

if (! function_exists('theme_setting')) {
    /** Значение поля из раздела "settings" файла theme.json активной темы: текст, адрес картинки, ссылка, блок или список. */
    function theme_setting(string $name): mixed
    {
        return app(ThemeSettings::class)->get($name);
    }
}
