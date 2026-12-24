<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Modules\Blog\Models\Post;
use Modules\Pages\Models\Page;
use Modules\Seo\Filament\Pages\SeoPage;
use Modules\Seo\Filament\Resources\Redirects\Pages\ManageRedirects;
use Modules\Seo\Models\Redirect;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class SeoModuleTest extends TestCase
{
    use RefreshDatabase;

    protected array $modules = ['pages', 'blog', 'seo'];

    protected function setUp(): void
    {
        parent::setUp();

        $this->setting(['site_name' => 'Мой "сайт"', 'site_description' => 'О сайте']);
    }

    /** @return array<string, string> теги <head> страницы: имя => значение */
    protected function tags(string $url): array
    {
        $html = $this->get($url)->assertOk()->getContent();
        $document = new \DOMDocument;
        @$document->loadHTML('<?xml encoding="UTF-8">'.$html);
        $tags = ['<title>' => $document->getElementsByTagName('title')->item(0)->textContent];

        foreach ($document->getElementsByTagName('meta') as $meta) {
            $tags[$meta->getAttribute('property') ?: $meta->getAttribute('name')] = $meta->getAttribute('content');
        }

        foreach ($document->getElementsByTagName('link') as $link) {
            $tags[$link->getAttribute('rel')] = $link->getAttribute('href');
        }

        return $tags;
    }

    public function test_post_has_open_graph_twitter_and_canonical(): void
    {
        Post::query()->create(['title' => 'Скидки "до 50%" & <подарки>', 'slug' => 'sale', 'excerpt' => 'Коротко о \'скидках\'', 'cover' => 'blog/cover.jpg', 'status' => 'published', 'published_at' => '2026-01-02 03:04:05']);

        $tags = $this->tags('/blog/sale?utm_source=x');

        $this->assertSame('Скидки "до 50%" & <подарки> — Мой "сайт"', $tags['<title>']);
        $this->assertSame('Скидки "до 50%" & <подарки>', $tags['og:title']);
        $this->assertSame('Коротко о \'скидках\'', $tags['og:description']);
        $this->assertSame('article', $tags['og:type']);
        $this->assertSame('Мой "сайт"', $tags['og:site_name']);
        $this->assertSame('ru_RU', $tags['og:locale']);
        $this->assertStringStartsWith('http', $tags['og:image']);
        $this->assertStringEndsWith('/uploads/blog/cover.jpg', $tags['og:image']);
        $this->assertStringStartsWith('2026-01-02T03:04:05', $tags['article:published_time']);
        $this->assertSame('summary_large_image', $tags['twitter:card']);
        $this->assertSame(url('blog/sale'), $tags['canonical'], 'Метки рекламы не попадают в канонический адрес');
        $this->assertSame($tags['canonical'], $tags['og:url']);
    }

    public function test_page_uses_its_meta_fields_and_the_default_image(): void
    {
        $page = Page::query()->create(['title' => 'О нас', 'slug' => 'about', 'status' => 'published', 'meta_title' => 'Кто мы', 'meta_description' => 'Описание']);

        $tags = $this->tags('/about');
        $this->assertSame(['Кто мы', 'Описание', 'website', 'summary'], [$tags['og:title'], $tags['og:description'], $tags['og:type'], $tags['twitter:card']]);
        $this->assertArrayNotHasKey('og:image', $tags);

        $this->setting(['seo_image' => 'seo/share.png', 'seo_twitter' => '@example', 'home_page_id' => $page->id]);
        $tags = $this->tags('/about');
        $this->assertStringEndsWith('/uploads/seo/share.png', $tags['og:image']);
        $this->assertSame('@example', $tags['twitter:site']);
        $this->assertSame(url('/'), $tags['canonical'], 'Главная страница открывается и по своему адресу, канонический один');
        $this->assertSame(url('/'), $this->tags('/')['canonical']);
    }

    public function test_lists_have_canonical_with_page_number(): void
    {
        $this->setting(['blog_per_page' => 1]);
        foreach (['a', 'b'] as $slug) {
            Post::query()->create(['title' => $slug, 'slug' => $slug, 'status' => 'published']);
        }

        $this->assertSame(url('blog'), $this->tags('/blog')['canonical']);
        $this->assertSame(url('blog').'?page=2', $this->tags('/blog?page=2&x=1')['canonical']);
        $this->assertSame('О сайте', $this->tags('/blog')['og:description']);
    }

    public function test_robots_txt_is_edited_in_admin(): void
    {
        $this->assertFileDoesNotExist(public_path('robots.txt'));
        $this->get('/robots.txt')->assertOk()->assertHeader('Content-Type', 'text/plain; charset=UTF-8')->assertSee('Sitemap: '.route('sitemap'));

        $this->actingAs($this->userWithPermissions(['admin.access', 'seo.manage']));
        $this->get('/admin/seo')->assertOk();
        Livewire::test(SeoPage::class)
            ->fillForm(['seo_robots' => "User-agent: *\nDisallow: /private\n", 'seo_twitter' => '@example'])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame("User-agent: *\nDisallow: /private\n", $this->get('/robots.txt')->getContent());
        $this->assertSame('@example', cms_setting('seo_twitter'));
        $this->assertSame('Мой "сайт"', cms_setting('site_name'), 'Остальные настройки не тронуты');
    }

    public function test_old_robots_file_is_reported_and_removed(): void
    {
        $public = $this->app->publicPath();
        $this->app->usePublicPath($folder = storage_path('framework/testing/public-'.uniqid()));
        mkdir($folder, recursive: true);
        file_put_contents($folder.'/robots.txt', 'Disallow: /old');

        try {
            $this->actingAs($this->admin());
            Livewire::test(SeoPage::class)->assertSee('лежит файл robots.txt')->callAction('removeStaticFile')->assertNotified('Файл удалён');
            $this->assertFileDoesNotExist($folder.'/robots.txt');
            Livewire::test(SeoPage::class)->assertDontSee('лежит файл robots.txt');
        } finally {
            $this->app->usePublicPath($public);
            @unlink($folder.'/robots.txt');
            rmdir($folder);
        }
    }

    public function test_old_address_is_redirected_and_counted(): void
    {
        Redirect::query()->create(['from' => '/Old-Page/', 'to' => '/new']);
        Redirect::query()->create(['from' => '/старая', 'to' => 'https://example.com/путь?x=1#top']);
        Redirect::query()->create(['from' => '/index.php?id=5', 'to' => '/five']);
        Redirect::query()->create(['from' => '/blog/moved', 'to' => '/blog/target']);

        $this->get('/old-page')->assertStatus(301)->assertRedirect(url('new'))->assertHeader('Cache-Control', 'no-cache, private');
        $this->get('/old-page?utm_source=mail')->assertRedirect(url('new').'?utm_source=mail');
        $this->head('/old-page')->assertStatus(301);
        $this->get('/'.rawurlencode('Старая'))->assertRedirect('https://example.com/%D0%BF%D1%83%D1%82%D1%8C?x=1#top');
        $this->get('/blog/moved')->assertRedirect(url('blog/target'));

        $redirect = Redirect::query()->where('from', '/old-page')->sole();
        $this->assertSame(2, $redirect->hits, 'Проверка HEAD не считается переходом');
        $this->assertNotNull($redirect->last_hit_at);

        $this->post('/old-page')->assertStatus(405);
        $this->get('/another')->assertNotFound();
    }

    public function test_redirect_with_parameters_matches_exactly(): void
    {
        Redirect::query()->create(['from' => '/catalog?id=5', 'to' => '/five']);
        Redirect::query()->create(['from' => '/?p=12', 'to' => '/post']);

        $this->get('/catalog?id=5')->assertRedirect(url('five'));
        $this->get('/catalog?id=6')->assertNotFound();
        $this->get('/catalog')->assertNotFound();
        $this->get('/?p=12')->assertRedirect(url('post'));
        $this->get('/')->assertOk();
    }

    public function test_redirect_works_in_a_subfolder(): void
    {
        Redirect::query()->create(['from' => '/old', 'to' => '/new']);

        $this->withServerVariables(['SCRIPT_NAME' => '/cms/index.php', 'SCRIPT_FILENAME' => '/srv/cms/index.php', 'PHP_SELF' => '/cms/index.php'])
            ->get('/cms/old')->assertStatus(301)->assertHeader('Location', '/cms/new');
    }

    public function test_loop_and_admin_are_not_redirected(): void
    {
        // Такие строки можно получить только правкой базы.
        Redirect::query()->create(['from' => '/a', 'to' => '/b']);
        Redirect::query()->create(['from' => '/b', 'to' => '/a']);
        Redirect::query()->create(['from' => '/admin/login', 'to' => 'https://evil.example']);

        $this->get('/a')->assertNotFound();
        $this->get('/admin/login')->assertOk();
    }

    /** @param  array<string, string>  $data */
    #[TestWith([['from' => '/old', 'to' => '/new'], null])]
    #[TestWith([['from' => '/old', 'to' => 'https://example.com/a'], null])]
    #[TestWith([['from' => 'old', 'to' => '/new'], 'from'])]
    #[TestWith([['from' => 'https://example.com/old', 'to' => '/new'], 'from'])]
    #[TestWith([['from' => '/', 'to' => '/new'], 'from'])]
    #[TestWith([['from' => '/Admin/users', 'to' => '/new'], 'from'])]
    #[TestWith([['from' => '/TAKEN/', 'to' => '/new'], 'from'])]
    #[TestWith([['from' => '/old', 'to' => 'javascript:alert(1)'], 'to'])]
    #[TestWith([['from' => '/old', 'to' => '//evil.example'], 'to'])]
    #[TestWith([['from' => '/old', 'to' => 'new'], 'to'])]
    #[TestWith([['from' => '/old', 'to' => '/OLD'], 'to'])]
    #[TestWith([['from' => '/target', 'to' => '/taken'], 'to'])]
    public function test_redirect_form(array $data, ?string $error): void
    {
        Redirect::query()->create(['from' => '/taken', 'to' => '/target']);
        $this->actingAs($this->admin());
        $page = Livewire::test(ManageRedirects::class)->callAction('create', $data);

        $error ? $page->assertHasActionErrors([$error]) : $page->assertHasNoActionErrors();
        $this->assertSame($error ? 1 : 2, Redirect::query()->count());
    }

    public function test_access_needs_the_module_permission(): void
    {
        $this->actingAs($this->userWithPermissions(['admin.access', 'settings.manage']));
        $this->get('/admin/seo')->assertForbidden();
        $this->get('/admin/redirects')->assertForbidden();

        $this->actingAs($this->userWithPermissions(['admin.access', 'seo.manage']));
        $this->get('/admin/redirects')->assertOk();
    }
}
