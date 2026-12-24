<?php

namespace Modules\Gallery;

use App\Cms\Content\SearchQuery;
use App\Cms\Content\Shortcodes;
use App\Cms\Hooks;
use App\Cms\Modules\ModuleServiceProvider;
use App\Models\Media;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Modules\Gallery\Models\Album;

class GalleryServiceProvider extends ModuleServiceProvider
{
    /** Удалять ли данные съёмки из фотографий, которые загружают в альбом. */
    public const STRIP_SETTING = 'gallery_strip_metadata';

    public function bootModule(Hooks $hooks): void
    {
        $hooks->addFilter('content.html', fn (string $html) => Shortcodes::replace(
            $html,
            'gallery',
            fn (string $slug) => (string) Album::query()->published()->where('slug', $slug)->first()?->render(),
        ));

        $hooks->addFilter('sitemap.urls', function (array $urls): array {
            $albums = Album::query()->published()->get();

            return $albums->isEmpty() ? $urls : [
                ...$urls,
                ['loc' => route('gallery.index')],
                ...$albums->map(fn (Album $album) => ['loc' => $album->url(), 'lastmod' => $album->updated_at]),
            ];
        });

        $hooks->addFilter('search.results', fn (array $results, SearchQuery $query) => [
            ...$results,
            ...$query->find(Album::query()->published()->latest('id'), ['title', 'description'])->map(fn (Album $album) => [
                'title' => $album->title,
                'url' => $album->url(),
                'text' => SearchQuery::plain($album->description),
                'date' => null,
            ]),
        ]);

        $hooks->addFilter('admin.settings.fields', fn (array $fields) => [
            ...$fields,
            Section::make(__('gallery::gallery.title'))
                ->schema([
                    Toggle::make(self::STRIP_SETTING)
                        ->label(__('gallery::gallery.settings.strip'))
                        ->helperText(__('gallery::gallery.settings.strip_hint')),
                ]),
        ]);

        Media::deleted(fn (Media $media) => Preview::forget($media->id));
    }
}
