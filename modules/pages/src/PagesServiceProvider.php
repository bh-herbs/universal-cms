<?php

namespace Modules\Pages;

use App\Cms\Hooks;
use App\Cms\Modules\ModuleServiceProvider;
use Filament\Forms\Components\Select;
use Filament\Schemas\Components\Section;
use Modules\Pages\Http\Controllers\PageController;
use Modules\Pages\Models\Page;

class PagesServiceProvider extends ModuleServiceProvider
{
    public function bootModule(Hooks $hooks): void
    {
        // Страницы отвечают на любые адреса, которые не заняли другие модули.
        $hooks->addFilter('front.resolve', fn ($response, string $path) => $response ?? PageController::resolve($path), 100);

        $hooks->addFilter('sitemap.urls', fn (array $urls) => [
            ...$urls,
            ...Page::query()->published()->get()->map(fn (Page $page) => [
                'loc' => $page->url(),
                'lastmod' => $page->updated_at,
            ]),
        ]);

        $hooks->on('cms.installed', function () {
            Page::query()->firstOrCreate(['slug' => 'about'], [
                'title' => 'О сайте',
                'status' => 'published',
                'body' => '<p>Это пример страницы. Отредактируйте или удалите её в админке в разделе «Страницы».</p>',
            ]);
        });

        $hooks->addFilter('install.menu_items', fn (array $items) => [
            ...$items,
            ['label' => 'О сайте', 'url' => '/about', 'new_tab' => false, 'children' => []],
        ]);

        $hooks->addFilter('admin.settings.fields', fn (array $fields) => [
            ...$fields,
            Section::make('Главная страница')
                ->schema([
                    Select::make('home_page_id')
                        ->label('Показывать на главной')
                        ->placeholder('Стандартная главная темы')
                        ->options(fn () => Page::query()->published()->orderBy('title')->pluck('title', 'id'))
                        ->searchable(),
                ]),
        ]);
    }
}
