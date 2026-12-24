<?php

namespace Modules\Blog\Http\Controllers;

use App\Cms\Alternates;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Response;
use Illuminate\View\View;
use Modules\Blog\Models\Category;
use Modules\Blog\Models\Post;

class BlogController
{
    public function index(): View
    {
        return view('blog::index', [
            'posts' => $this->posts()->paginate($this->perPage()),
            'category' => null,
        ]);
    }

    public function category(string $slug): View|RedirectResponse
    {
        $category = Category::query()->whereAddress($slug)->first() ?? Category::query()->where('slug', $slug)->firstOrFail();
        $category->inCurrentLanguage();
        app(Alternates::class)->set($category);

        // Рубрику перевели, а ссылка осталась со старым адресом.
        if ($category->slug !== $slug) {
            return redirect($category->url());
        }

        return view('blog::index', [
            'posts' => $this->posts()->whereBelongsTo($category)->paginate($this->perPage()),
            'category' => $category,
        ]);
    }

    public function show(string $slug): View|RedirectResponse
    {
        $find = fn () => Post::query()->published()->with('category', 'author')->whereAddress($slug)->first();
        $post = $find();

        if (! $post) {
            return Post::elsewhere($find) ?? abort(404);
        }

        app(Alternates::class)->set($post);

        return view('blog::show', ['post' => $post]);
    }

    public function feed(): Response
    {
        return response()
            ->view('blog::feed', ['posts' => $this->posts()->limit(20)->get()])
            ->header('Content-Type', 'application/rss+xml; charset=UTF-8');
    }

    protected function posts()
    {
        return Post::query()->published()->with('category')->latest('published_at');
    }

    protected function perPage(): int
    {
        return max(1, (int) cms_setting('blog_per_page', 10));
    }
}
