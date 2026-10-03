<?php

namespace App\Cms\Themes;

use App\Cms\Settings;

/**
 * Темы лежат в папке themes/{имя}: theme.json, views/ (Blade-шаблоны) и assets/ (CSS, JS, картинки).
 * Шаблоны активной темы доступны как theme::..., недостающие берутся из темы по умолчанию.
 * Тема может переопределить шаблоны модуля в views/modules/{модуль}.
 */
class ThemeManager
{
    public function __construct(
        protected Settings $settings,
        protected string $path,
        protected string $default,
    ) {}

    /** @return array<string, array> имя => данные theme.json */
    public function all(): array
    {
        $themes = [];

        foreach (glob($this->path.'/*/theme.json') ?: [] as $file) {
            $name = basename(dirname($file));
            $meta = json_decode((string) file_get_contents($file), true);
            $themes[$name] = (is_array($meta) ? $meta : []) + ['title' => $name, 'version' => '0.0.0'];
        }

        ksort($themes);

        return $themes;
    }

    public function active(): string
    {
        $theme = (string) $this->settings->get('theme', $this->default);

        return is_dir($this->path.'/'.$theme) ? $theme : $this->default;
    }

    public function path(string $relative = '', ?string $theme = null): string
    {
        $base = $this->path.'/'.($theme ?? $this->active());

        return $relative === '' ? $base : $base.'/'.$relative;
    }

    /** @return array<int, string> папки шаблонов: активная тема, затем тема по умолчанию */
    public function viewPaths(): array
    {
        return array_values(array_unique(array_filter([
            $this->path('views'),
            $this->path('views', $this->default),
        ], 'is_dir')));
    }

    /** @return array<string, string> места для меню, которые объявляет тема в theme.json ("menus") */
    public function menuLocations(): array
    {
        return $this->all()[$this->active()]['menus'] ?? ['main' => 'Главное меню'];
    }

    public function overridePath(string $module): ?string
    {
        $path = $this->path('views/modules/'.$module);

        return is_dir($path) ? $path : null;
    }

    public function assetUrl(string $file): string
    {
        $theme = $this->active();
        $full = $this->path('assets/'.$file);
        $version = is_file($full) ? filemtime($full) : null;

        return url("theme-assets/{$theme}/{$file}").($version ? "?v={$version}" : '');
    }
}
