<?php

namespace Tests\Feature;

use App\Models\Menu;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Blog\Models\Category;
use Modules\Blog\Models\Post;
use Modules\Pages\Models\Page;
use Tests\TestCase;

class FrontendTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->setting(['site_name' => 'Мой сайт']);
    }

    public function test_home_page_uses_theme_and_site_name(): void
    {
        $this->get('/')
            ->assertOk()
            ->assertSee('<title>Мой сайт</title>', false)
            ->assertSee('theme-assets/default/style.css');
    }

    public function test_published_page_is_shown_by_slug(): void
    {
        Page::query()->create(['title' => 'Контакты', 'slug' => 'contacts', 'status' => 'published', 'body' => '<p>Телефон</p>']);
        Page::query()->create(['title' => 'Черновик', 'slug' => 'draft', 'status' => 'draft']);

        $this->get('/contacts')->assertOk()->assertSee('Контакты')->assertSee('<p>Телефон</p>', false);
        $this->get('/draft')->assertNotFound()->assertSee('Страница не найдена');
    }

    public function test_page_can_be_the_home_page(): void
    {
        $page = Page::query()->create(['title' => 'Добро пожаловать', 'slug' => 'start', 'status' => 'published', 'body' => '<p>Главная</p>']);
        $this->setting(['home_page_id' => $page->id]);

        $this->get('/')->assertOk()->assertSee('<p>Главная</p>', false);
    }

    public function test_blog_lists_only_published_posts(): void
    {
        $category = Category::query()->create(['name' => 'Новости', 'slug' => 'news']);
        Post::query()->create(['title' => 'Вышла новость', 'slug' => 'news-1', 'status' => 'published', 'category_id' => $category->id]);
        Post::query()->create(['title' => 'Черновик записи', 'slug' => 'draft-1', 'status' => 'draft']);
        Post::query()->create(['title' => 'Будущая запись', 'slug' => 'future-1', 'status' => 'published', 'published_at' => now()->addDay()]);

        $this->get('/blog')->assertOk()->assertSee('Вышла новость')->assertDontSee('Черновик записи')->assertDontSee('Будущая запись');
        $this->get('/blog/category/news')->assertOk()->assertSee('Вышла новость');
        $this->get('/blog/news-1')->assertOk()->assertSee('Вышла новость')->assertSee('Новости');
        $this->get('/blog/draft-1')->assertNotFound();
        $this->get('/blog/future-1')->assertNotFound();
        $this->get('/')->assertSee('Последние записи')->assertSee('Вышла новость');
    }

    public function test_rss_feed_and_sitemap(): void
    {
        Page::query()->create(['title' => 'О нас', 'slug' => 'about', 'status' => 'published']);
        Post::query()->create(['title' => 'Запись', 'slug' => 'post-1', 'status' => 'published']);

        $this->get('/blog/feed')->assertOk()->assertHeader('Content-Type', 'application/rss+xml; charset=UTF-8')->assertSee('<title>Запись</title>', false);

        $this->get('/sitemap.xml')
            ->assertOk()
            ->assertSee(url('/about'))
            ->assertSee(url('/blog/post-1'));
    }

    public function test_main_menu_is_rendered_from_admin_menu(): void
    {
        Menu::query()->create([
            'name' => 'Главное',
            'location' => 'main',
            'items' => [['label' => 'Услуги', 'url' => '/services', 'new_tab' => false, 'children' => [
                ['label' => 'Ремонт', 'url' => '/services/repair', 'new_tab' => true],
            ]]],
        ]);

        $this->get('/')->assertSee('Услуги')->assertSee('/services/repair')->assertSee('target="_blank"', false);
    }

    public function test_theme_assets_are_served_without_path_traversal(): void
    {
        $this->get('/theme-assets/default/style.css')->assertOk()->assertHeader('Content-Type', 'text/css; charset=UTF-8');
        $this->get('/theme-assets/default/../theme.json')->assertNotFound();
        $this->get('/theme-assets/default/..%2Ftheme.json')->assertNotFound();
        $this->get('/theme-assets/missing/style.css')->assertNotFound();
    }
}
