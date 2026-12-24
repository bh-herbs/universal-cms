<?php

namespace App\Cms\Install;

use App\Cms\Hooks;
use App\Cms\Locales;
use App\Cms\Modules\ModuleManager;
use App\Cms\Settings;
use App\Cms\Themes\ThemeManager;
use App\Models\Menu;
use App\Models\Role;
use App\Models\User;
use Illuminate\Support\Facades\Artisan;
use RuntimeException;

/**
 * Первичная установка: таблицы, роли, администратор, модули по умолчанию и стартовое меню.
 * Подключение к базе к этому моменту уже должно быть настроено. В конце вызывающий код
 * сохраняет настройки и вызывает markInstalled().
 */
class Installer
{
    public function __construct(
        protected ModuleManager $modules,
        protected Settings $settings,
        protected ThemeManager $themes,
        protected Hooks $hooks,
        protected Locales $locales,
    ) {}

    public static function isInstalled(): bool
    {
        $forced = config('cms.installed');

        if ($forced !== null && $forced !== '') {
            return filter_var($forced, FILTER_VALIDATE_BOOLEAN);
        }

        return is_file(static::flagPath());
    }

    /** Последний шаг установки: после него сайт открывается вместо мастера установки. */
    public static function markInstalled(): void
    {
        file_put_contents(static::flagPath(), now()->toDateTimeString());
        config(['cms.installed' => null]);
    }

    public static function flagPath(): string
    {
        return storage_path('app/installed');
    }

    /** @return array<string, bool> требование => выполнено ли */
    public static function requirements(): array
    {
        $minimum = config('cms.php.minimum');
        $requirements = [__('install.requirements.php', ['minimum' => $minimum, 'current' => PHP_VERSION]) => version_compare(PHP_VERSION, $minimum, '>=')];

        foreach (['pdo', 'mbstring', 'openssl', 'tokenizer', 'xml', 'ctype', 'json', 'fileinfo', 'zip', 'intl'] as $extension) {
            $requirements[__('install.requirements.extension', ['name' => $extension])] = extension_loaded($extension);
        }

        $requirements[__('install.requirements.driver')] = extension_loaded('pdo_mysql') || extension_loaded('pdo_sqlite');

        foreach (['storage', 'bootstrap/cache', 'modules', 'themes', 'public'] as $dir) {
            $requirements[__('install.requirements.folder', ['name' => $dir])] = is_writable(base_path($dir));
        }

        $env = app()->environmentFilePath();
        $requirements[__('install.requirements.env')] = is_writable($env) || (! file_exists($env) && is_writable(dirname($env)));

        return $requirements;
    }

    /**
     * @param  array{site_name: string, admin_name: string, admin_email: string, admin_password: string, locale?: string}  $data
     */
    public function install(array $data): User
    {
        // На этом языке создаются роли, меню и стартовый контент модулей.
        $locale = $data['locale'] ?? $this->locales->current();
        $this->locales->use($locale);

        Artisan::call('migrate', ['--force' => true]);

        $admin = Role::query()->updateOrCreate(['name' => 'admin'], [
            'label' => __('install.starter.admin'),
            'permissions' => [Role::ALL],
        ]);

        Role::query()->updateOrCreate(['name' => 'editor'], [
            'label' => __('install.starter.editor'),
            'permissions' => ['admin.access', 'media.manage', 'menus.manage', 'pages.manage', 'blog.manage'],
        ]);

        $user = User::query()->updateOrCreate(['email' => $data['admin_email']], [
            'name' => $data['admin_name'],
            'password' => $data['admin_password'],
        ]);
        $user->roles()->syncWithoutDetaching([$admin->id]);

        $this->settings->set([
            'site_name' => $data['site_name'],
            'site_description' => $data['site_description'] ?? '',
            'theme' => config('cms.default_theme'),
            'locale' => $locale,
        ]);

        // Менеджер модулей читает состояние из базы только на установленном сайте,
        // поэтому до конца установки считаем сайт установленным в рамках этого запроса.
        config(['cms.installed' => true]);

        foreach (config('cms.default_modules') as $name) {
            if ($this->modules->find($name) && ! $this->modules->isEnabled($name)) {
                $this->modules->enable($name);
                // Подключаем модуль сразу, чтобы он успел подписаться на события установки.
                $this->modules->register($this->modules->get($name));

                // Без стандартного модуля сайт установится неполным, поэтому здесь ошибку не пропускаем.
                if ($reason = $this->modules->failures()[$name] ?? null) {
                    throw new RuntimeException(__('modules.failed', ['name' => $name, 'reason' => $reason]));
                }
            }
        }

        // Модули создают стартовый контент и добавляют свои пункты в главное меню.
        $this->hooks->fire('cms.installed', $user);

        $items = $this->hooks->filter('install.menu_items', [
            ['label' => __('install.starter.home'), 'url' => '/', 'new_tab' => false, 'children' => []],
        ]);

        if (isset($this->themes->menuLocations()['main']) && ! Menu::query()->where('location', 'main')->exists()) {
            Menu::query()->create(['name' => __('install.starter.main_menu'), 'location' => 'main', 'items' => $items]);
        }

        return $user;
    }
}
