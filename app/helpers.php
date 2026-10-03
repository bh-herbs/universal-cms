<?php

use App\Cms\Hooks;
use App\Cms\Settings;
use App\Cms\Themes\ThemeManager;
use App\Models\Menu;

if (! function_exists('cms_setting')) {
    function cms_setting(string $key, mixed $default = null): mixed
    {
        return app(Settings::class)->get($key, $default);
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
        return Menu::query()->where('location', $location)->value('items') ?? [];
    }
}

if (! function_exists('theme_asset')) {
    function theme_asset(string $file): string
    {
        return app(ThemeManager::class)->assetUrl($file);
    }
}
