<?php

namespace Tests;

use Filament\Facades\Filament;
use Illuminate\Routing\RouteCollection;
use Illuminate\Support\Facades\Route;
use Modules\Content\Filament\Resources\Entries\EntryResource;

trait OpensContentSections
{
    /** Разделы админки собираются при запуске, а тип в тесте появился позже: подключаем его так же, как это делает Filament. */
    protected function openSections(string ...$keys): void
    {
        $panel = Filament::getPanel('admin');
        Filament::setCurrentPanel($panel);

        foreach ($keys as $key) {
            $panel->resources([$configuration = EntryResource::make($key)->slug('entries/'.$key)]);

            Route::name('filament.admin.')->prefix('admin')->middleware([...$panel->getMiddleware(), 'panel:admin'])->group(
                fn () => Route::middleware($panel->getAuthMiddleware())->group(
                    fn () => EntryResource::withConfiguration($key, fn () => EntryResource::registerRoutes($panel, configuration: $configuration)),
                ),
            );
        }

        Route::getRoutes()->refreshNameLookups();
        // Маршрут сайта ловит всё, поэтому он снова должен стать последним.
        $front = Route::getRoutes()->getByName('front');
        $routes = new RouteCollection;

        foreach (Route::getRoutes()->getRoutes() as $route) {
            $route === $front ?: $routes->add($route);
        }

        $routes->add($front);
        Route::setRoutes($routes);
    }
}
