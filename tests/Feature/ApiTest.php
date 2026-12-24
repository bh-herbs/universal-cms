<?php

namespace Tests\Feature;

use App\Cms\Api\ApiResource;
use App\Cms\Hooks;
use App\Filament\Pages\SiteSettings;
use App\Models\Media;
use App\Models\Menu;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Modules\Blog\Models\Category;
use Modules\Blog\Models\Post;
use Modules\Content\Models\ContentType;
use Modules\Content\Models\Entry;
use Modules\Content\TypeSchema;
use Modules\Content\TypeTransfer;
use Modules\Pages\Models\Page;
use Tests\TestCase;

/** REST API только для чтения. */
class ApiTest extends TestCase
{
    use RefreshDatabase;

    protected array $modules = ['pages', 'blog', 'content', 'forms'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->setting(['api_enabled' => true, 'locale' => 'ru']);
    }

    protected function page(array $attributes = []): Page
    {
        return Page::query()->create($attributes + ['title' => 'О нас', 'slug' => 'about', 'body' => '<p>Строим дома</p>', 'status' => 'published'])->refresh();
    }

    protected function flats(bool $inApi = true): ContentType
    {
        return ContentType::query()->create(app(TypeSchema::class)->check(['key' => 'flat', 'slug' => 'flats', 'title' => 'Квартиры', 'singular' => 'Квартира', 'in_api' => $inApi, 'fields' => [
            ['key' => 'price', 'type' => 'number', 'label' => 'Цена', 'list' => true],
            ['key' => 'about', 'type' => 'html', 'label' => 'Описание'],
            ['key' => 'ready', 'type' => 'date', 'label' => 'Сдача'],
            ['key' => 'viewing', 'type' => 'date', 'label' => 'Показ', 'settings' => ['time' => true]],
            ['key' => 'balcony', 'type' => 'toggle', 'label' => 'Балкон'],
            ['key' => 'city', 'type' => 'select', 'label' => 'Город', 'settings' => ['options' => [['value' => 'samarkand', 'label' => 'Самарканд']]]],
            ['key' => 'photo', 'type' => 'image', 'label' => 'Фото'],
            ['key' => 'page', 'type' => 'relation', 'label' => 'Страница', 'settings' => ['target' => 'page']],
            ['key' => 'posts', 'type' => 'relation', 'label' => 'Новости', 'settings' => ['target' => 'post', 'multiple' => true]],
            ['key' => 'rooms', 'type' => 'repeater', 'label' => 'Комнаты', 'settings' => ['fields' => [['key' => 'name', 'type' => 'text', 'label' => 'Название'], ['key' => 'area', 'type' => 'number', 'label' => 'Площадь']]]],
        ]]));
    }

    public function test_it_is_off_by_default(): void
    {
        $this->setting(['api_enabled' => null]);
        $this->page();

        foreach (['', '/pages', '/pages/about'] as $path) {
            $this->get('/api/v1'.$path)->assertNotFound()->assertJsonPath('error.code', 'api_off')->assertDontSee('Строим');
        }

        Livewire::actingAs($this->admin())->test(SiteSettings::class)->set('data.site_name', 'Сайт')->set('data.api_enabled', true)->call('save')->assertHasNoErrors();
        $this->get('/api/v1/pages')->assertOk();
    }

    public function test_pages(): void
    {
        $page = $this->page(['meta_title' => 'Кто мы']);
        $this->get('/api/v1')->assertOk()->assertJsonFragment(['name' => 'pages', 'url' => url('api/v1/pages')])->assertJsonPath('meta.default_language', 'ru');
        $this->get('/api/v1/pages')->assertOk()->assertHeader('Content-Type', 'application/json')
            ->assertExactJson(['data' => [['id' => $page->id, 'title' => 'О нас', 'slug' => 'about', 'url' => url('about'), 'updated_at' => $page->updated_at->toIso8601String()]],
                'meta' => ['lang' => 'ru', 'page' => 1, 'per_page' => 20, 'total' => 1, 'pages' => 1], 'links' => ['next' => null, 'previous' => null]]);
        $this->get('/api/v1/pages/about')->assertOk()->assertJsonPath('data.body', '<p>Строим дома</p>')->assertJsonPath('data.meta_title', 'Кто мы')->assertJsonPath('data.languages', ['ru' => url('about')]);
        $this->get('/api/v1/pages/none')->assertNotFound()->assertJsonPath('error.code', 'not_found');
        $this->get('/api/v1/users')->assertNotFound()->assertJsonPath('error.code', 'not_found');
        $this->get('/api/v1/pages/about/more')->assertNotFound();
    }

    /** Ни черновика, ни будущей записи, ни содержимого черновика рядом с опубликованной версией. */
    public function test_only_published_content(): void
    {
        $this->flats();
        $page = $this->page();
        $page->saveDraft(['title' => 'Тайный черновик']);
        $draft = $this->page(['title' => 'Скрытая страница', 'slug' => 'hidden', 'status' => 'draft']);
        $future = Post::query()->create(['title' => 'Скрыто до завтра', 'slug' => 'future', 'status' => 'published', 'published_at' => now()->addDay()]);
        $shown = Post::query()->create(['title' => 'Видно', 'slug' => 'shown', 'status' => 'published']);
        Entry::query()->create(['type' => 'flat', 'title' => 'Скрытая квартира', 'slug' => 'secret', 'status' => 'draft']);
        Entry::query()->create(['type' => 'flat', 'title' => 'Двушка', 'slug' => 'dvushka', 'status' => 'published', 'data' => ['page' => $draft->id, 'posts' => [$future->id, $shown->id]]]);

        foreach (['/pages', '/pages/about', '/posts', '/entries/flat', '/entries/flat/dvushka', '/pages/hidden', '/posts/future', '/entries/flat/secret'] as $path) {
            $text = $this->get('/api/v1'.$path)->getContent();
            $this->assertDoesNotMatchRegularExpression('/Тайный|Скрыт/u', $text, $path);
        }

        $this->get('/api/v1/pages/hidden')->assertNotFound();
        $this->get('/api/v1/posts/future')->assertNotFound();
        $this->get('/api/v1/entries/flat/secret')->assertNotFound();
        $this->get('/api/v1/entries/flat/dvushka')->assertOk()->assertJsonPath('data.fields.page', null)->assertJsonCount(1, 'data.fields.posts')->assertJsonPath('data.fields.posts.0.title', 'Видно');
        $this->get('/api/v1/posts')->assertJsonPath('meta.total', 1);
    }

    public function test_entries_give_their_fields(): void
    {
        $this->flats();
        $photo = Media::query()->forceCreate(['disk' => 'uploads', 'path' => 'a.jpg', 'name' => 'a.jpg', 'mime_type' => 'image/jpeg', 'size' => 1, 'alt' => 'Кухня']);
        $page = $this->page();
        $entry = Entry::query()->create(['type' => 'flat', 'title' => 'Двушка', 'slug' => 'dvushka', 'status' => 'published', 'data' => [
            'price' => 55000, 'about' => '<p>Двор</p><script>alert(1)</script><p>[form contact]</p>', 'ready' => '2027-03-01', 'viewing' => '2027-01-02 18:30:00', 'balcony' => true, 'city' => 'samarkand',
            'photo' => $photo->id, 'page' => $page->id, 'rooms' => [['name' => 'Кухня', 'area' => 12]],
        ]]);

        $this->assertEquals([
            'price' => 55000, 'about' => '<p>Двор</p><p>[form contact]</p>', 'ready' => '2027-03-01', 'viewing' => '2027-01-02T18:30:00', 'balcony' => true,
            'city' => ['value' => 'samarkand', 'label' => 'Самарканд'], 'photo' => ['url' => url($photo->url()), 'alt' => 'Кухня'],
            'page' => ['id' => $page->id, 'title' => 'О нас', 'slug' => 'about', 'url' => url('about')], 'posts' => [], 'rooms' => [['name' => 'Кухня', 'area' => 12]],
        ], $this->get('/api/v1/entries/flat/dvushka')->assertOk()->json('data.fields'));
        // В списке только поля, отмеченные для карточки.
        $this->get('/api/v1/entries/flat')->assertJsonPath('data.0.fields', ['price' => 55000])->assertJsonPath('data.0.id', $entry->id);
    }

    public function test_type_is_given_only_when_allowed(): void
    {
        $type = $this->flats(inApi: false);
        Entry::query()->create(['type' => 'flat', 'title' => 'Двушка', 'slug' => 'dvushka', 'status' => 'published']);
        $this->get('/api/v1/entries/flat')->assertNotFound();
        $this->get('/api/v1/entries/flat/dvushka')->assertNotFound();

        $type->update(['in_api' => true]);
        $this->get('/api/v1/entries/flat')->assertOk()->assertJsonPath('meta.total', 1);

        // Файл с другого сайта этот флажок не несёт и не включает.
        $transfer = app(TypeTransfer::class);
        $json = $transfer->export($type);
        $this->assertStringNotContainsString('in_api', $json);
        $this->assertArrayNotHasKey('in_api', $transfer->read(json_encode(['in_api' => true] + json_decode($json, true))));
    }

    public function test_pagination(): void
    {
        $news = Category::query()->create(['name' => 'Новости', 'slug' => 'news']);
        foreach (range(1, 5) as $number) {
            Post::query()->create(['title' => "Пост $number", 'slug' => "p$number", 'status' => 'published', 'category_id' => $news->id, 'published_at' => now()->subDays($number)]);
        }

        $first = $this->get('/api/v1/posts?per_page=2')->assertOk()->assertJsonCount(2, 'data')->assertJsonPath('data.0.title', 'Пост 1')->assertJsonPath('data.0.category.title', 'Новости')
            ->assertJsonPath('meta', ['lang' => 'ru', 'page' => 1, 'per_page' => 2, 'total' => 5, 'pages' => 3])->assertJsonPath('links.previous', null);
        $second = $this->get($first->json('links.next'))->assertJsonPath('data.0.title', 'Пост 3');
        $this->get($second->json('links.next'))->assertJsonCount(1, 'data')->assertJsonPath('links.next', null);
        $this->get('/api/v1/posts?page=50')->assertOk()->assertJsonCount(0, 'data')->assertJsonPath('links.previous', url('api/v1/posts').'?page=1');

        foreach (['per_page=101', 'per_page=0', 'page=-1', 'page=x', 'page[]=1', 'page=999999999999', 'lang=de', 'lang[]=ru', "page=1'"] as $query) {
            $this->get('/api/v1/posts?'.$query)->assertUnprocessable()->assertJsonStructure(['error' => ['code', 'message']]);
        }
    }

    public function test_languages(): void
    {
        $this->setting(['languages' => ['uz']]);
        $page = $this->page();
        $page->translate('uz', ['title' => 'Biz haqimizda', 'slug' => 'biz', 'body' => '<p>Uylar</p>']);
        $this->page(['title' => 'Контакты', 'slug' => 'contacts']);
        $this->flats()->translate('uz', ['title' => 'Kvartiralar', 'texts' => ['city-option-samarkand' => 'Samarqand']]);
        Entry::query()->create(['type' => 'flat', 'title' => 'Двушка', 'slug' => 'dvushka', 'status' => 'published', 'data' => ['city' => 'samarkand']])->translate('uz', ['title' => 'Ikki xona', 'slug' => 'ikki']);

        $this->get('/api/v1/pages')->assertJsonPath('meta.total', 2);
        $this->get('/api/v1/pages?lang=uz')->assertJsonPath('meta.total', 1)->assertJsonPath('meta.lang', 'uz')->assertJsonPath('data.0.title', 'Biz haqimizda')->assertJsonPath('data.0.url', url('uz/biz'));
        $this->get('/api/v1/pages/biz?lang=uz')->assertOk()->assertJsonPath('data.languages', ['ru' => url('about'), 'uz' => url('uz/biz')]);
        $this->get('/api/v1/pages/contacts?lang=uz')->assertNotFound();
        $this->get('/api/v1/pages/biz')->assertNotFound();
        $this->get('/api/v1/entries/flat/ikki?lang=uz')->assertJsonPath('data.title', 'Ikki xona')->assertJsonPath('data.fields.city', ['value' => 'samarkand', 'label' => 'Samarqand']);
        $this->assertStringContainsString('lang=uz', $this->get('/api/v1/pages?lang=uz&per_page=1&page=2')->json('links.previous'));
        $this->assertSame('ru', app()->getLocale());
    }

    public function test_menus(): void
    {
        $menu = Menu::query()->updateOrCreate(['location' => 'main'], ['name' => 'Внутреннее имя', 'items' => [['label' => 'О нас', 'url' => '/about', 'new_tab' => false, 'children' => []], ['label' => 'x', 'url' => 'javascript:alert(1)', 'new_tab' => false, 'children' => []]]]);
        $this->get('/api/v1/menus')->assertOk()->assertJsonPath('data.0.location', $menu->location)->assertDontSee('Внутреннее имя');
        $this->get('/api/v1/menus/main')->assertOk()->assertJsonPath('data.items.0.label', 'О нас')->assertJsonPath('data.items.1.url', '#');
        $this->get('/api/v1/menus/none')->assertNotFound();
    }

    public function test_it_is_read_only_and_has_no_session(): void
    {
        $this->page();

        foreach (['post', 'put', 'patch', 'delete'] as $method) {
            $this->{$method}('/api/v1/pages/about')->assertStatus(405)->assertJsonPath('error.code', 'read_only');
        }

        $this->assertSame(1, Page::query()->count());
        $response = $this->get('/api/v1/pages', ['Origin' => 'https://other.test'])->assertOk()->assertHeader('Access-Control-Allow-Origin', '*')->assertHeaderMissing('Access-Control-Allow-Credentials');
        $this->assertSame([], $response->headers->getCookies());
        $this->get('/api/v1/pages', ['If-None-Match' => $response->headers->get('ETag')])->assertStatus(304);
    }

    public function test_requests_are_limited(): void
    {
        $this->setting(['api_rate_limit' => 3]);
        foreach (range(1, 3) as $request) {
            $this->get('/api/v1/pages')->assertOk();
        }
        $this->get('/api/v1/pages')->assertStatus(429)->assertJsonPath('error.code', 'too_many_requests')->assertHeader('Retry-After');
        $this->withServerVariables(['REMOTE_ADDR' => '10.1.1.1'])->get('/api/v1/pages')->assertOk();
    }

    public function test_module_adds_a_resource(): void
    {
        $this->page();
        app(Hooks::class)->addFilter('api.resources', fn (array $resources) => $resources + [
            'titles' => new ApiResource(fn () => Page::query()->published(), fn (Page $page) => ['title' => $page->title]),
            'broken' => 'не раздел',
        ]);
        $this->get('/api/v1/titles')->assertJsonPath('data', [['title' => 'О нас']]);
        $this->get('/api/v1/broken')->assertNotFound();
    }

    /** Число запросов к базе не растёт вместе со списком. */
    public function test_list_does_not_query_for_every_item(): void
    {
        $this->flats();
        $count = function (int $entries): int {
            foreach (range(1, $entries) as $number) {
                $page = $this->page(['slug' => uniqid('p')]);
                Entry::query()->create(['type' => 'flat', 'title' => 'К', 'slug' => uniqid('f'), 'status' => 'published', 'data' => ['price' => 1, 'page' => $page->id]]);
            }
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->get('/api/v1/entries/flat')->assertOk();
            $this->get('/api/v1/pages')->assertOk();

            return count(DB::getQueryLog());
        };

        $count(1);
        $few = $count(2);
        $this->assertSame($few, $count(10));
    }
}
