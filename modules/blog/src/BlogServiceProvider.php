<?php

namespace Modules\Blog;

use App\Cms\Hooks;
use App\Cms\Modules\ModuleServiceProvider;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Section;
use Modules\Blog\Models\Post;

class BlogServiceProvider extends ModuleServiceProvider
{
    public function bootModule(Hooks $hooks): void
    {
        $hooks->addFilter('home.blocks', fn (array $blocks) => [
            ...$blocks,
            fn () => view('blog::partials.latest', [
                'posts' => Post::query()->published()->latest('published_at')->limit(3)->get(),
            ]),
        ]);

        $hooks->addFilter('sitemap.urls', fn (array $urls) => [
            ...$urls,
            ['loc' => route('blog.index')],
            ...Post::query()->published()->get()->map(fn (Post $post) => [
                'loc' => $post->url(),
                'lastmod' => $post->updated_at,
            ]),
        ]);

        $hooks->on('cms.installed', function () {
            Post::query()->firstOrCreate(['slug' => 'welcome'], [
                'title' => 'Добро пожаловать',
                'excerpt' => 'Первая запись блога. Её можно отредактировать или удалить в админке.',
                'body' => '<p>Сайт установлен и работает. Управлять им можно в админке по адресу /admin.</p>',
                'status' => 'published',
            ]);
        });

        $hooks->addFilter('install.menu_items', fn (array $items) => [
            ...$items,
            ['label' => 'Блог', 'url' => '/blog', 'new_tab' => false, 'children' => []],
        ]);

        $hooks->addFilter('admin.settings.fields', fn (array $fields) => [
            ...$fields,
            Section::make('Блог')
                ->schema([
                    TextInput::make('blog_per_page')
                        ->label('Записей на странице')
                        ->numeric()
                        ->minValue(1)
                        ->maxValue(100)
                        ->default(10),
                ]),
        ]);
    }
}
