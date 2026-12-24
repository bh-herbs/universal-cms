<?php

namespace Tests\Feature;

use App\Cms\Cache\PageCache;
use App\Cms\Hooks;
use App\Cms\Modules\ModuleManager;
use App\Cms\Settings;
use App\Filament\Pages\SiteSettings;
use App\Models\Menu;
use App\Models\Setting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Testing\TestResponse;
use Livewire\Livewire;
use Modules\Blog\Models\Post;
use Modules\Content\Models\ContentType;
use Modules\Content\Models\Entry;
use Modules\Content\TypeSchema;
use Modules\Forms\Models\Form;
use Modules\Pages\Models\Page;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class PageCacheTest extends TestCase
{
    use RefreshDatabase;

    protected array $modules = ['pages', 'blog', 'content', 'forms', 'search', 'seo'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->app->useStoragePath($storage = sys_get_temp_dir().'/cms-pages-'.getenv('TEST_TOKEN').getmypid());
        File::copyDirectory(base_path('storage/framework'), $storage.'/framework');
        $this->beforeApplicationDestroyed(fn () => File::deleteDirectory($storage));
        $this->setting(['page_cache' => true, 'locale' => 'ru']);
        $this->page();
        Cache::put('cms.page-cache.pass', true, 3600);
    }

    protected function page(array $attributes = []): Page
    {
        return Page::query()->create($attributes + ['title' => 'О нас', 'slug' => 'about', 'body' => '<p>Старый текст</p>', 'status' => 'published'])->refresh();
    }

    /** Новый посетитель: без cookie и без сессии прошлого запроса, который к этому времени закончился. */
    protected function guest(string $address, array $headers = []): TestResponse
    {
        $this->app->terminate();
        $this->app['session']->forgetDrivers();
        $this->app['auth']->forgetGuards();

        return $this->get($address, $headers);
    }

    protected function assertCached(string $address): TestResponse
    {
        $this->guest($address)->assertOk()->assertHeader('X-Page-Cache', 'miss');

        return $this->guest($address)->assertOk()->assertHeader('X-Page-Cache', 'hit');
    }

    protected function assertNotCached(string $address): void
    {
        $this->guest($address)->assertHeaderMissing('X-Page-Cache');
        $this->guest($address)->assertHeaderMissing('X-Page-Cache');
    }

    public static function themes(): array
    {
        return [['default'], ['corporate'], ['landing']];
    }

    #[DataProvider('themes')]
    public function test_cached_page_has_no_session_cookie_or_token(string $theme): void
    {
        $this->useTheme($theme);

        foreach (['/', '/about', '/blog'] as $address) {
            $page = $this->assertCached($address);
            $this->assertSame([], $page->headers->getCookies());
            $this->assertFalse($page->headers->has('Set-Cookie'));
            $this->assertDoesNotMatchRegularExpression('/csrf|_token/i', $page->getContent());
        }
    }

    /** Страница, которая попала в кэш, и первому посетителю не открывает сессию. */
    public function test_two_guests_never_share_a_session(): void
    {
        $first = $this->guest('/about');
        $second = $this->guest('/about');
        $this->assertSame([[], []], [$first->headers->getCookies(), $second->headers->getCookies()]);

        // Страница с формой открывает каждому свою.
        Form::query()->create(['name' => 'Связь', 'slug' => 'contact', 'is_active' => true, 'fields' => [['key' => 'name', 'label' => 'Имя', 'type' => 'text']]]);
        $this->page(['title' => 'Контакты', 'slug' => 'contacts', 'body' => '<p>[form contact]</p>']);
        $sessions = $tokens = [];

        foreach (range(1, 3) as $guest) {
            $page = $this->guest('/contacts')->assertOk()->assertHeaderMissing('X-Page-Cache');
            $sessions[] = $page->getCookie(config('session.cookie'))->getValue();
            $this->assertSame(1, preg_match('/name="_token" value="([^"]+)"/', $page->getContent(), $token));
            $tokens[] = $token[1];
        }

        $this->assertCount(3, array_unique($sessions));
        $this->assertCount(3, array_unique($tokens));
    }

    public function test_signed_in_users_neither_read_nor_write_the_cache(): void
    {
        $admin = $this->admin();
        $this->assertCached('/about');
        DB::table('pages')->update(['body' => '<p>Мимо кэша</p>']);
        $this->guest('/about')->assertSee('Старый текст');

        $session = $this->actingAs($admin)->withCookie(config('session.cookie'), 'some-session');
        $session->get('/about')->assertSee('Мимо кэша')->assertHeaderMissing('X-Page-Cache');
        $session->get('/blog')->assertOk()->assertHeaderMissing('X-Page-Cache');
        $this->defaultCookies = [];
        $this->guest('/blog')->assertHeader('X-Page-Cache', 'miss');

        // Вошёл, а cookie сессии почему-то нет: страница всё равно личная.
        $this->guest('/');
        app(PageCache::class)->flush();
        $this->actingAs($admin)->get('/about')->assertHeaderMissing('X-Page-Cache');
        $this->withCookie('remember_web_abc', '1')->guest('/about')->assertHeaderMissing('X-Page-Cache');
        $this->defaultCookies = [];
        $this->guest('/about')->assertHeader('X-Page-Cache', 'miss');
    }

    public function test_only_common_pages_are_kept(): void
    {
        $pages = [
            'cookie' => fn () => response('<p>x</p>')->cookie('seen', '1'),
            'token' => fn () => response('<meta name="csrf-token" content="'.csrf_token().'">'),
            'hidden' => fn () => response('<i data-x="'.session()->token().'"></i>'),
            'session' => fn () => tap(response('<p>x</p>'), fn () => session(['cart' => 1])),
            'flash' => fn () => tap(response('<p>x</p>'), fn () => session()->flash('note', 'x')),
            'json' => fn () => response()->json(['a' => 1]),
            'private' => fn () => response('<p>x</p>')->header('Cache-Control', 'no-store'),
            'plain' => fn () => response('<p>x</p>'),
        ];
        app(Hooks::class)->addFilter('front.resolve', fn ($response, string $path) => $response ?? (str_starts_with($path, 't/') ? $pages[substr($path, 2)]() : null), 1);

        foreach (['cookie', 'token', 'hidden', 'session', 'flash', 'json', 'private'] as $name) {
            $this->assertNotCached('/t/'.$name);
        }

        $this->assertCached('/t/plain');
        $this->assertNotCached('/none');
        $this->assertNotCached('/search?q=о');
        $this->assertNotCached('/about?x=1');
        $this->assertNotCached('/blog?page[]=2');
        $this->assertNotCached('/sitemap.xml');
        $this->guest('/admin/login')->assertHeaderMissing('X-Page-Cache');
        $this->guest('/about', ['X-Requested-With' => 'XMLHttpRequest'])->assertHeaderMissing('X-Page-Cache');
        // Сессия, в которую что-то положили, остаётся у посетителя.
        $this->assertNotNull($this->guest('/t/session')->getCookie(config('session.cookie')));
    }

    public function test_addresses_do_not_mix(): void
    {
        $this->setting(['languages' => ['uz']]);
        foreach (range(1, 12) as $number) {
            Post::query()->create(['title' => "Пост $number.", 'slug' => "p$number", 'status' => 'published', 'published_at' => now()->subDays($number)]);
        }

        $this->assertCached('/blog');
        $this->assertCached('/blog?page=2')->assertSee('Пост 12.')->assertDontSee('Пост 1.');
        $this->assertCached('/uz/blog')->assertSee('<html lang="uz"', false);
        $this->guest('/blog')->assertSee('<html lang="ru"', false);
        // Чужое имя сайта не попадает в страницы настоящего.
        $this->guest('http://evil.test/about')->assertHeader('X-Page-Cache', 'miss');
        $this->guest('http://localhost/about')->assertHeader('X-Page-Cache', 'miss')->assertDontSee('evil.test');
        $this->guest('https://localhost/about')->assertHeader('X-Page-Cache', 'miss');
        // Метка рекламы: готовую страницу отдаём, но новую с меткой не храним.
        $this->guest('/about?utm_source=ad')->assertHeader('X-Page-Cache', 'hit');
        app(PageCache::class)->flush();
        $this->guest('/blog?utm_source=ad')->assertHeaderMissing('X-Page-Cache');
    }

    public function test_changes_show_at_once(): void
    {
        $page = Page::query()->sole();
        $changes = [
            'страница' => fn () => $page->update(['body' => '<p>Новый текст</p>']),
            'меню' => fn () => Menu::query()->updateOrCreate(['location' => 'main'], ['name' => 'Меню', 'items' => [['label' => 'Пункт', 'url' => '/x']]]),
            'настройка' => fn () => app(Settings::class)->set(['site_name' => 'Новое имя']),
            'тема' => fn () => app(Settings::class)->set(['theme' => 'corporate']),
            'модуль выключен' => fn () => app(ModuleManager::class)->disable('blog'),
            'модуль включён' => fn () => app(ModuleManager::class)->enable('blog'),
            'удаление' => fn () => $page->delete(),
        ];

        foreach ($changes as $name => $change) {
            $this->assertCached('/');
            $change();
            $this->assertNotSame('hit', $this->guest('/')->headers->get('X-Page-Cache'), $name);
            app(PageCache::class)->flush();
        }

        $this->guest('/about')->assertNotFound();
    }

    /** То, чего посетители не видят, кэш не сбрасывает: иначе его сбрасывал бы каждый вход и каждая заявка. */
    public function test_unseen_changes_keep_the_cache(): void
    {
        $form = Form::query()->create(['name' => 'Связь', 'slug' => 'contact', 'is_active' => true, 'fields' => []]);
        $this->assertCached('/about');
        $this->admin()->update(['name' => 'Другое имя']);
        $form->submissions()->create(['data' => []]);
        Page::query()->sole()->saveDraft(['title' => 'Черновик']);
        $this->guest('/about')->assertHeader('X-Page-Cache', 'hit');
    }

    /** Страницу начали собирать до изменения, а закончили после: в кэш она не попадает. */
    public function test_page_built_before_a_change_is_not_kept(): void
    {
        app(Hooks::class)->addFilter('front.resolve', function ($response, string $path) {
            if ($path !== 't/slow') {
                return $response;
            }

            $html = '<p>'.Page::query()->value('title').'</p>';
            Page::query()->first()->update(['title' => 'Изменили во время сборки']);

            return response($html);
        }, 1);

        $this->guest('/t/slow')->assertSee('О нас')->assertHeaderMissing('X-Page-Cache');
    }

    public function test_future_posts_appear_in_time(): void
    {
        ContentType::query()->create(app(TypeSchema::class)->check(['key' => 'flat', 'slug' => 'flats', 'title' => 'Квартиры', 'singular' => 'Квартира', 'fields' => []]));
        Entry::query()->create(['type' => 'flat', 'title' => 'Будущая квартира', 'slug' => 'f', 'status' => 'published', 'published_at' => now()->addMinutes(20)]);
        Post::query()->create(['title' => 'Будущая новость', 'slug' => 'n', 'status' => 'published', 'published_at' => now()->addMinutes(10)]);

        $this->assertCached('/blog')->assertDontSee('Будущая новость');
        $this->travel(11)->minutes();
        $this->assertCached('/blog')->assertSee('Будущая новость');
        $this->assertCached('/flats')->assertDontSee('Будущая квартира');
        $this->travel(10)->minutes();
        $this->guest('/flats')->assertSee('Будущая квартира');
    }

    /** Без cron всё держится на посещениях, поэтому раз в минуту один посетитель проходит мимо кэша. */
    public function test_scheduled_drafts_are_published_without_cron(): void
    {
        $page = Page::query()->sole();
        $this->assertCached('/about');
        $page->saveDraft(['title' => 'К празднику'])->update(['publish_at' => now()->subMinute()]);
        $this->guest('/about')->assertHeader('X-Page-Cache', 'hit');
        Cache::forget('cms.page-cache.pass');
        Cache::forget('cms.publish-checked');
        $this->guest('/about')->assertSee('О нас');
        $this->guest('/about')->assertSee('К празднику');
    }

    public function test_browser_may_keep_the_page_and_ask_if_it_changed(): void
    {
        $etag = $this->assertCached('/about')->headers->get('ETag');
        $this->guest('/about', ['If-None-Match' => $etag])->assertStatus(304);
        Page::query()->sole()->update(['title' => 'Другое']);
        $this->guest('/about');
        $this->guest('/about', ['If-None-Match' => $etag])->assertOk();
    }

    public function test_module_can_refuse(): void
    {
        app(Hooks::class)->addFilter('page_cache.skip', fn (bool $skip, $request) => $skip || $request->is('about'));
        $this->assertNotCached('/about');
        $this->assertCached('/blog');
    }

    public function test_cache_is_off_by_default_and_has_a_switch(): void
    {
        Setting::query()->where('key', 'page_cache')->delete();
        app(Settings::class)->flush();
        $this->assertNotCached('/about');

        Livewire::actingAs($this->admin())->test(SiteSettings::class)->set('data.site_name', 'Сайт')->set('data.page_cache', true)->call('save')->assertHasNoErrors();
        $this->assertTrue(app(PageCache::class)->isEnabled());
        $this->assertCached('/about');
        Livewire::actingAs($this->admin())->test(SiteSettings::class)->callAction('clearPages')->assertNotified();
        $this->guest('/about')->assertHeader('X-Page-Cache', 'miss');
    }

    /** Папку нельзя записать или файл испорчен: сайт работает без кэша. */
    public function test_broken_files_do_not_break_the_site(): void
    {
        $this->assertCached('/about');
        foreach (File::allFiles(storage_path('framework/page-cache')) as $file) {
            $file->getFilename() === 'current' || File::put($file->getPathname(), 'мусор');
        }
        $this->guest('/about')->assertOk()->assertSee('Старый текст');
        File::deleteDirectory(storage_path('framework/page-cache'));
        File::put(storage_path('framework/page-cache'), 'не папка');
        $this->guest('/about')->assertOk()->assertSee('Старый текст');
    }
}
