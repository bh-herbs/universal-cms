<?php

namespace App\Cms\Modules;

use App\Cms\Themes\ThemeManager;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

/**
 * Базовый провайдер модуля. Сам подключает стандартные папки модуля:
 *
 *   database/migrations  — миграции
 *   resources/views      — шаблоны (тема может переопределить их в views/modules/{модуль})
 *   lang                 — переводы
 *   routes/web.php       — маршруты сайта
 *
 * Модуль переопределяет registerModule() и объявляет public bootModule(...), чтобы добавить своё.
 */
class ModuleServiceProvider extends ServiceProvider
{
    protected Module $module;

    public function setModule(Module $module): void
    {
        $this->module = $module;
    }

    public function module(): Module
    {
        return $this->module;
    }

    final public function register(): void
    {
        $this->registerModule();
    }

    final public function boot(): void
    {
        // Ошибка одного модуля не должна ронять сайт: менеджер запишет её в лог и покажет в админке.
        $this->app->make(ModuleManager::class)->isolate($this->module, $this->bootStandardParts(...));
    }

    private function bootStandardParts(): void
    {
        $module = $this->module;

        if (is_dir($migrations = $module->path('database/migrations'))) {
            $this->loadMigrationsFrom($migrations);
        }

        if (is_dir($views = $module->path('resources/views'))) {
            $this->loadViewsFrom(array_filter([
                $this->app->make(ThemeManager::class)->overridePath($module->name),
                $views,
            ]), $module->name);
        }

        if (is_dir($lang = $module->path('lang'))) {
            $this->loadTranslationsFrom($lang, $module->name);
            $this->loadJsonTranslationsFrom($lang);
        }

        if (is_file($routes = $module->path('routes/web.php')) && ! $this->app->routesAreCached()) {
            Route::middleware('web')->group($routes);
        }

        // bootModule() может принимать любые зависимости из контейнера, например Hooks $hooks.
        if (method_exists($this, 'bootModule')) {
            $this->app->call([$this, 'bootModule']);
        }
    }

    protected function registerModule(): void {}
}
