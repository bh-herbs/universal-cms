<?php

namespace App\Providers;

use App\Cms\Hooks;
use App\Cms\Modules\ModuleManager;
use App\Cms\Permissions;
use App\Cms\Settings;
use App\Cms\Themes\ThemeManager;
use App\Http\Controllers\FrontController;
use App\Models\User;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

class CmsServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(Hooks::class);
        $this->app->singleton(Settings::class);
        $this->app->singleton(Permissions::class);

        $this->app->singleton(ModuleManager::class, fn ($app) => new ModuleManager(
            $app,
            $app->make(Hooks::class),
            config('cms.modules_path'),
        ));

        $this->app->singleton(ThemeManager::class, fn ($app) => new ThemeManager(
            $app->make(Settings::class),
            config('cms.themes_path'),
            config('cms.default_theme'),
        ));

        // Модули подключаются в начале загрузки приложения: к этому моменту уже доступны кэш и база,
        // а провайдеры модулей успевают загрузиться раньше админки и маршрутов сайта.
        $this->app->booting(fn () => $this->app->make(ModuleManager::class)->registerEnabled());
    }

    public function boot(): void
    {
        View::addNamespace('theme', $this->app->make(ThemeManager::class)->viewPaths());

        // Маршрут для всех оставшихся адресов сайта регистрируется последним, после маршрутов модулей.
        $this->app->booted(function () {
            if (! $this->app->routesAreCached()) {
                Route::middleware('web')
                    ->get('{path?}', FrontController::class)
                    ->where('path', '.*')
                    ->name('front');
            }
        });

        Gate::before(function (User $user, string $ability) {
            return array_key_exists($ability, $this->app->make(Permissions::class)->all()) && $user->hasPermission($ability)
                ? true
                : null;
        });
    }
}
