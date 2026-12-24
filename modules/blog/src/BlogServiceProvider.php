<?php

namespace Modules\Blog;

use App\Cms\Api\ApiResource;
use App\Cms\Cache\PageCache;
use App\Cms\Content\SearchQuery;
use App\Cms\Hooks;
use App\Cms\Modules\ModuleServiceProvider;
use Carbon\CarbonInterface;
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

        $hooks->addFilter('api.resources', fn (array $resources) => $resources + ['posts' => new ApiResource(
            fn () => Post::query()->published()->with('category')->latest('published_at')->orderByDesc('id'),
            fn (Post $post, bool $full) => [
                'id' => $post->id, 'title' => $post->title, 'slug' => $post->slug, 'url' => $post->url(), 'excerpt' => $post->excerpt,
                'cover' => $post->cover ? url($post->coverUrl()) : null,
                'category' => $post->category ? ['title' => $post->category->name, 'url' => $post->category->url()] : null,
                'published_at' => $post->published_at->toIso8601String(), 'updated_at' => $post->updated_at?->toIso8601String(),
            ] + ($full ? ['body' => (string) $post->body, 'meta_title' => $post->meta_title, 'meta_description' => $post->meta_description] : []),
        )]);

        $hooks->addFilter('page_cache.until', fn (?CarbonInterface $until) => PageCache::earliest($until, Post::query()->where('status', 'published')));

        $hooks->addFilter('sitemap.urls', fn (array $urls) => [
            ...$urls,
            ['loc' => route('blog.index')],
            ...Post::query()->published()->get()->map(fn (Post $post) => [
                'loc' => $post->url(),
                'lastmod' => $post->updated_at,
            ]),
        ]);

        $hooks->addFilter('search.results', fn (array $results, SearchQuery $query) => [
            ...$results,
            ...$query->find(Post::query()->published()->latest('published_at'), ['title', 'excerpt', 'body'])->map(fn (Post $post) => [
                'title' => $post->title,
                'url' => $post->url(),
                'text' => trim($post->excerpt.' '.SearchQuery::plain($post->getRawOriginal('body'))),
                'date' => $post->published_at,
            ]),
        ]);

        $hooks->on('cms.installed', function () {
            Post::query()->firstOrCreate(['slug' => 'welcome'], [
                'title' => __('blog::blog.starter.title'),
                'excerpt' => __('blog::blog.starter.excerpt'),
                'body' => '<p>'.__('blog::blog.starter.body').'</p>',
                'status' => 'published',
            ]);
        });

        $hooks->addFilter('install.menu_items', fn (array $items) => [
            ...$items,
            ['label' => __('blog::blog.title'), 'url' => '/blog', 'new_tab' => false, 'children' => []],
        ]);

        $hooks->addFilter('admin.settings.fields', fn (array $fields) => [
            ...$fields,
            Section::make(__('blog::blog.title'))
                ->schema([
                    TextInput::make('blog_per_page')
                        ->label(__('blog::blog.settings.per_page'))
                        ->numeric()
                        ->minValue(1)
                        ->maxValue(100)
                        ->default(10),
                ]),
        ]);
    }
}
