<?php

namespace Tests;

use App\Cms\Settings;
use App\Cms\Themes\ThemeManager;
use App\Cms\Themes\ThemeSettings;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    /** @var array<int, string> модули, включённые в тесте */
    protected array $modules = ['pages', 'blog'];

    /** @var array<int, string>|null модули, с таблицами которых создана тестовая база */
    private static ?array $migratedModules = null;

    public function createApplication(): Application
    {
        $_ENV['CMS_MODULES'] = $_SERVER['CMS_MODULES'] = implode(',', $this->modules);
        putenv('CMS_MODULES='.$_ENV['CMS_MODULES']);

        // У другого набора модулей другие таблицы, поэтому RefreshDatabase должен создать базу заново.
        if (self::$migratedModules !== null && self::$migratedModules !== $this->modules) {
            RefreshDatabaseState::$migrated = false;
        }

        self::$migratedModules = $this->modules;

        return parent::createApplication();
    }

    /** Пользователь с ролью, у которой есть только перечисленные права. */
    protected function userWithPermissions(array $permissions): User
    {
        $role = Role::query()->create([
            'name' => 'role-'.uniqid(),
            'label' => 'Тестовая роль',
            'permissions' => $permissions,
        ]);

        $user = User::factory()->create();
        $user->roles()->attach($role);

        return $user;
    }

    protected function admin(): User
    {
        return $this->userWithPermissions([Role::ALL]);
    }

    protected function setting(array $values): void
    {
        app(Settings::class)->set($values);
    }

    /** Включает тему с её текстами. */
    protected function useTheme(string $theme, array $values = []): void
    {
        $this->setting(['theme' => $theme, 'theme_'.$theme => $values]);
        // Шаблоны темы подключаются при запуске сайта, поэтому запускаем его заново.
        app()->forgetInstance(ThemeSettings::class);
        app('view')->getFinder()->flush();
        app('view')->replaceNamespace('theme', app(ThemeManager::class)->viewPaths());

        foreach (app(ThemeManager::class)->langPaths() as $namespace => $path) {
            app('translator')->addNamespace($namespace, $path);
        }
    }
}
