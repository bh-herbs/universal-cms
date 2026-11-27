<?php

namespace App\Cms\Install;

use App\Cms\Hooks;
use App\Cms\Modules\ModuleManager;
use App\Cms\Settings;
use App\Cms\Themes\ThemeManager;
use App\Models\Menu;
use App\Models\Role;
use App\Models\User;
use Illuminate\Support\Facades\Artisan;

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
        $requirements = ["PHP {$minimum} или новее (у вас ".PHP_VERSION.')' => version_compare(PHP_VERSION, $minimum, '>=')];

        foreach (['pdo', 'mbstring', 'openssl', 'tokenizer', 'xml', 'ctype', 'json', 'fileinfo', 'zip', 'intl'] as $extension) {
            $requirements["Расширение PHP {$extension}"] = extension_loaded($extension);
        }

        $requirements['Драйвер MySQL (pdo_mysql) или SQLite (pdo_sqlite)'] = extension_loaded('pdo_mysql') || extension_loaded('pdo_sqlite');

        foreach (['storage', 'bootstrap/cache', 'modules', 'themes', 'public'] as $dir) {
            $requirements["Запись в папку {$dir}"] = is_writable(base_path($dir));
        }

        $env = app()->environmentFilePath();
        $requirements['Запись в файл .env'] = is_writable($env) || (! file_exists($env) && is_writable(dirname($env)));

        return $requirements;
    }

    /**
     * @param  array{site_name: string, admin_name: string, admin_email: string, admin_password: string}  $data
     */
    public function install(array $data): User
    {
        Artisan::call('migrate', ['--force' => true]);

        $admin = Role::query()->updateOrCreate(['name' => 'admin'], [
            'label' => 'Администратор',
            'permissions' => [Role::ALL],
        ]);

        Role::query()->updateOrCreate(['name' => 'editor'], [
            'label' => 'Редактор',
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
        ]);

        // Менеджер модулей читает состояние из базы только на установленном сайте,
        // поэтому до конца установки считаем сайт установленным в рамках этого запроса.
        config(['cms.installed' => true]);

        foreach (config('cms.default_modules') as $name) {
            if ($this->modules->find($name) && ! $this->modules->isEnabled($name)) {
                $this->modules->enable($name);
                // Подключаем модуль сразу, чтобы он успел подписаться на события установки.
                $this->modules->register($this->modules->get($name));
            }
        }

        // Модули создают стартовый контент и добавляют свои пункты в главное меню.
        $this->hooks->fire('cms.installed', $user);

        $items = $this->hooks->filter('install.menu_items', [
            ['label' => 'Главная', 'url' => '/', 'new_tab' => false, 'children' => []],
        ]);

        if (isset($this->themes->menuLocations()['main']) && ! Menu::query()->where('location', 'main')->exists()) {
            Menu::query()->create(['name' => 'Главное меню', 'location' => 'main', 'items' => $items]);
        }

        return $user;
    }
}
