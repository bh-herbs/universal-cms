<?php

namespace App\Providers\Filament;

use App\Cms\Hooks;
use App\Cms\Modules\ModuleManager;
use App\Filament\AdminNavigation;
use App\Http\Middleware\EnsureInstalled;
use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Pages\Dashboard;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\PanelRegistry;
use Filament\Support\Colors\Color;
use Filament\Widgets\AccountWidget;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\View\Middleware\ShareErrorsFromSession;
use Throwable;

class AdminPanelProvider extends PanelProvider
{
    public function boot(): void
    {
        // Filament собирает панель для своих маршрутов раньше, чем загружаются провайдеры модулей.
        // Если модуль упал при загрузке, забываем эту панель: при первом обращении она соберётся
        // заново, уже без разделов этого модуля.
        $this->app->booted(function (): void {
            if ($this->app->make(ModuleManager::class)->failures() !== []) {
                $this->app->forgetInstance(PanelRegistry::class);
            }
        });
    }

    public function panel(Panel $panel): Panel
    {
        $panel = $panel
            ->default()
            ->id('admin')
            ->path('admin')
            ->login()
            ->brandName(fn () => cms_setting('site_name', config('app.name')))
            ->colors([
                'primary' => Color::Indigo,
            ])
            ->navigationGroups(AdminNavigation::groups())
            ->discoverResources(in: app_path('Filament/Resources'), for: 'App\Filament\Resources')
            ->discoverPages(in: app_path('Filament/Pages'), for: 'App\Filament\Pages')
            ->pages([
                Dashboard::class,
            ])
            ->discoverWidgets(in: app_path('Filament/Widgets'), for: 'App\Filament\Widgets')
            ->widgets([
                AccountWidget::class,
            ])
            ->middleware([
                EnsureInstalled::class,
                EncryptCookies::class,
                AddQueuedCookiesToResponse::class,
                StartSession::class,
                AuthenticateSession::class,
                ShareErrorsFromSession::class,
                PreventRequestForgery::class,
                SubstituteBindings::class,
                DisableBladeIconComponents::class,
                DispatchServingFilamentEvent::class,
            ])
            ->authMiddleware([
                Authenticate::class,
            ]);

        $modules = app(ModuleManager::class);

        // Каждый включённый модуль добавляет свои разделы админки из src/Filament.
        foreach (array_diff_key($modules->enabled(), $modules->failures()) as $module) {
            $namespace = $module->namespace().'Filament\\';

            foreach (['Resources', 'Pages', 'Widgets'] as $type) {
                if (is_dir($dir = $module->srcPath().'/Filament/'.$type)) {
                    $panel->{'discover'.$type}(in: $dir, for: $namespace.$type);
                }
            }
        }

        // Разделы, которые появляются по данным, а не по файлам: например, свои типы контента.
        // Ошибка здесь не должна закрыть вход в админку.
        try {
            $panel->resources(app(Hooks::class)->filter('admin.resources', []));
        } catch (Throwable $e) {
            report($e);
        }

        return $panel;
    }
}
