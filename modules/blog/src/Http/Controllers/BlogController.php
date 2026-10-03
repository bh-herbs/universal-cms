<?php

namespace Modules\Blog\Http\Controllers;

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

    public function category(string $slug): View
    {
        $category = Category::query()->where('slug', $slug)->firstOrFail();

        return view('blog::index', [
            'posts' => $this->posts()->whereBelongsTo($category)->paginate($this->perPage()),
            'category' => $category,
        ]);
    }

    public function show(string $slug): View
    {
        $post = Post::query()->published()->with('category', 'author')->where('slug', $slug)->firstOrFail();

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
