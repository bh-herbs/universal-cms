<?php

namespace Modules\Pages;

use App\Cms\Api\ApiResource;
use App\Cms\Content\SearchQuery;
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

        $hooks->addFilter('api.resources', fn (array $resources) => $resources + ['pages' => new ApiResource(
            fn () => Page::query()->published()->orderBy('id'),
            fn (Page $page, bool $full) => ['id' => $page->id, 'title' => $page->title, 'slug' => $page->slug, 'url' => $page->url(), 'updated_at' => $page->updated_at?->toIso8601String()]
                + ($full ? ['body' => (string) $page->body, 'meta_title' => $page->meta_title, 'meta_description' => $page->meta_description] : []),
        )]);

        $hooks->addFilter('sitemap.urls', fn (array $urls) => [
            ...$urls,
            ...Page::query()->published()->get()->map(fn (Page $page) => [
                'loc' => $page->url(),
                'lastmod' => $page->updated_at,
            ]),
        ]);

        $hooks->addFilter('search.results', fn (array $results, SearchQuery $query) => [
            ...$results,
            ...$query->find(Page::query()->published()->latest('updated_at'), ['title', 'body'])->map(fn (Page $page) => [
                'title' => $page->title,
                'url' => $page->url(),
                'text' => SearchQuery::plain($page->getRawOriginal('body')),
                'date' => null,
            ]),
        ]);

        $hooks->on('cms.installed', function () {
            Page::query()->firstOrCreate(['slug' => 'about'], [
                'title' => __('pages::pages.starter.title'),
                'status' => 'published',
                'body' => '<p>'.__('pages::pages.starter.body').'</p>',
            ]);
        });

        $hooks->addFilter('install.menu_items', fn (array $items) => [
            ...$items,
            ['label' => __('pages::pages.starter.title'), 'url' => '/about', 'new_tab' => false, 'children' => []],
        ]);

        $hooks->addFilter('admin.settings.fields', fn (array $fields) => [
            ...$fields,
            Section::make(__('pages::pages.settings.home'))
                ->schema([
                    Select::make('home_page_id')
                        ->label(__('pages::pages.settings.home_page'))
                        ->placeholder(__('pages::pages.settings.home_default'))
                        ->options(fn () => Page::query()->published()->orderBy('title')->pluck('title', 'id'))
                        ->searchable(),
                ]),
        ]);
    }
}
