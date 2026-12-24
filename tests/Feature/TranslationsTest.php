<?php

namespace Tests\Feature;

use App\Cms\Content\SearchQuery;
use App\Cms\Hooks;
use App\Cms\Locales;
use App\Models\Translation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use LogicException;
use Modules\Blog\Filament\Resources\Categories\Pages\TranslateCategory;
use Modules\Blog\Filament\Resources\Posts\Pages\TranslatePost;
use Modules\Blog\Models\Category;
use Modules\Blog\Models\Post;
use Modules\Content\Filament\Resources\ContentTypes\Pages\TranslateContentType;
use Modules\Content\Filament\Resources\Entries\EntryResource;
use Modules\Content\Filament\Resources\Entries\Pages\TranslateEntry;
use Modules\Content\Models\ContentType;
use Modules\Content\Models\Entry;
use Modules\Content\SchemaTask;
use Modules\Content\Types;
use Modules\Content\TypeSchema;
use Modules\Pages\Filament\Resources\Pages\Pages\EditPage;
use Modules\Pages\Filament\Resources\Pages\Pages\TranslateSitePage;
use Modules\Pages\Models\Page;
use Tests\OpensContentSections;
use Tests\TestCase;

/** Переводы страниц, записей блога, рубрик, своих типов и их записей. */
class TranslationsTest extends TestCase
{
    use OpensContentSections, RefreshDatabase;

    protected array $modules = ['pages', 'blog', 'content', 'search', 'seo'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->setting(['locale' => 'ru', 'languages' => ['uz', 'en'], 'site_name' => 'Сайт']);
    }

    protected function page(array $attributes = []): Page
    {
        return Page::query()->create($attributes + ['title' => 'О нас', 'slug' => 'about', 'body' => '<p>Строим дома</p>', 'status' => 'published']);
    }

    protected function flat(array $data = [], array $attributes = []): Entry
    {
        ContentType::query()->firstOr(fn () => ContentType::query()->create(app(TypeSchema::class)->check([
            'key' => 'flat', 'slug' => 'flats', 'title' => 'Квартиры', 'singular' => 'Квартира', 'home_count' => 3, 'fields' => [
                ['key' => 'price', 'type' => 'number', 'label' => 'Цена', 'filter' => true, 'list' => true, 'settings' => ['unit' => 'сум']],
                ['key' => 'city', 'type' => 'select', 'label' => 'Город', 'filter' => true, 'settings' => ['options' => [['value' => 'samarkand', 'label' => 'Самарканд'], ['value' => 'tashkent', 'label' => 'Ташкент']]]],
                ['key' => 'note', 'type' => 'text', 'label' => 'Примечание'],
                ['key' => 'about', 'type' => 'html', 'label' => 'Описание'],
                ['key' => 'rooms', 'type' => 'repeater', 'label' => 'Комнаты', 'settings' => ['fields' => [
                    ['key' => 'name', 'type' => 'text', 'label' => 'Название'],
                    ['key' => 'area', 'type' => 'number', 'label' => 'Площадь'],
                ]]],
            ],
        ])));

        return Entry::query()->create($attributes + ['type' => 'flat', 'title' => 'Двушка', 'slug' => 'dvushka', 'status' => 'published', 'data' => $data + [
            'price' => 500, 'city' => 'samarkand', 'note' => 'Угловая', 'about' => '<p>Тихий двор</p>',
            'rooms' => [['name' => 'Кухня', 'area' => 12], ['name' => 'Спальня', 'area' => 18]],
        ]])->refresh();
    }

    public function test_page_opens_in_its_translation(): void
    {
        $page = $this->page(['meta_title' => 'Русский заголовок']);
        $page->translate('uz', ['title' => 'Biz haqimizda', 'slug' => 'biz-haqimizda', 'body' => '<p>Uylar quramiz</p>']);

        $this->get('/uz/biz-haqimizda')->assertOk()
            ->assertSee('<h1>Biz haqimizda</h1>', false)->assertSee('Uylar quramiz')->assertDontSee('Строим')
            // Заголовок для поисковиков на чужом языке хуже никакого.
            ->assertDontSee('Русский заголовок')
            ->assertSee('<link rel="canonical" href="'.url('/uz/biz-haqimizda').'">', false)
            ->assertSee('<link rel="alternate" hreflang="ru" href="'.url('/about').'">', false)
            ->assertSee('<link rel="alternate" hreflang="uz" href="'.url('/uz/biz-haqimizda').'">', false)
            ->assertSee('<link rel="alternate" hreflang="x-default" href="'.url('/about').'">', false)
            // На английский не переведено: hreflang нет, переключатель ведёт на главную.
            ->assertDontSee('hreflang="en" href="'.url('/en/about').'"', false)
            ->assertSee('<a href="'.url('/en').'" lang="en"', false);

        $this->get('/about')->assertOk()->assertSee('Строим')->assertSee('hreflang="uz" href="'.url('/uz/biz-haqimizda').'"', false);
        $this->get('/biz-haqimizda')->assertNotFound();
    }

    public function test_address_without_translation_leads_to_an_existing_page(): void
    {
        $page = $this->page();
        $this->get('/en/about')->assertStatus(302)->assertRedirect('/about');

        // Старый адрес после перевода ведёт на перевод.
        $page->translate('en', ['title' => 'About us', 'slug' => 'about-us']);
        $this->get('/en/about')->assertRedirect('/en/about-us');
        $this->get('/en/nothing')->assertNotFound();
    }

    public function test_drafts_are_not_visible(): void
    {
        $page = $this->page();
        $page->translate('uz', ['title' => 'Qoralama', 'slug' => 'qoralama'], 'draft');

        $this->get('/uz/qoralama')->assertNotFound();
        $this->get('/uz/about')->assertRedirect('/about');
        $this->get('/about')->assertDontSee('/uz/qoralama');

        // Перевод опубликован, а сама страница снята с сайта.
        $page->translate('uz', ['title' => 'Biz', 'slug' => 'biz']);
        $page->update(['status' => 'draft']);
        $this->get('/uz/biz')->assertNotFound();
        $this->get('/uz/about')->assertNotFound();
        $this->get('/sitemap.xml')->assertDontSee('/uz/biz');
    }

    public function test_home_page_opens_in_every_language(): void
    {
        $page = $this->page(['title' => 'Главная', 'slug' => 'home']);
        $this->setting(['home_page_id' => $page->id]);

        $this->get('/')->assertOk()->assertSee('Строим дома')->assertSee('hreflang="uz" href="'.url('/uz').'"', false);
        $this->get('/uz')->assertOk()->assertDontSee('Строим дома');

        $page->translate('uz', ['title' => 'Bosh sahifa', 'slug' => 'bosh', 'body' => '<p>Uylar quramiz</p>']);
        $this->get('/uz')->assertOk()->assertSee('Uylar quramiz')->assertSee('<link rel="canonical" href="'.url('/uz').'">', false);
    }

    public function test_blog_lists_only_translated_posts(): void
    {
        $category = Category::query()->create(['name' => 'Новости', 'slug' => 'news']);
        $post = Post::query()->create(['title' => 'Дом сдан', 'slug' => 'dom', 'excerpt' => 'Кратко', 'body' => '<p>Текст</p>', 'status' => 'published', 'category_id' => $category->id]);
        Post::query()->create(['title' => 'Без перевода', 'slug' => 'bez', 'status' => 'published', 'category_id' => $category->id]);
        $post->translate('uz', ['title' => 'Uy topshirildi', 'slug' => 'uy', 'excerpt' => 'Qisqacha', 'body' => '<p>Matn</p>']);

        // Рубрика ещё не переведена: название основное, но ссылки остаются на открытом языке.
        $this->get('/uz/blog')->assertOk()->assertSee('Uy topshirildi')->assertSee('Qisqacha')->assertDontSee('Без перевода')->assertSee('href="'.url('/uz/blog/category/news').'"', false);
        $this->get('/uz/blog/category/news')->assertOk()->assertSee('Uy topshirildi');

        $category->translate('uz', ['name' => 'Yangiliklar', 'slug' => 'yangiliklar']);
        $this->get('/uz/blog/category/news')->assertRedirect('/uz/blog/category/yangiliklar');
        $this->get('/uz/blog/category/yangiliklar')->assertOk()->assertSee('Yangiliklar')->assertSee('hreflang="ru" href="'.url('/blog/category/news').'"', false);
        $this->get('/uz/blog/uy')->assertOk()->assertSee('Matn')->assertSee('Yangiliklar');
        $this->get('/uz/blog/dom')->assertRedirect('/uz/blog/uy');
        $this->get('/uz/blog/bez')->assertRedirect('/blog/bez');
        $this->get('/uz/blog/feed')->assertOk()->assertSee('Uy topshirildi')->assertDontSee('Без перевода');
        $this->get('/blog')->assertSee('Дом сдан')->assertSee('Без перевода')->assertDontSee('Uy topshirildi');
    }

    public function test_html_in_a_translation_is_cleaned(): void
    {
        $this->page()->translate('uz', ['title' => 'Biz', 'slug' => 'biz', 'body' => '<p onclick="x()">Matn</p><script>alert(1)</script>']);
        $this->assertStringNotContainsString('script', json_encode(Translation::query()->sole()->data));

        // Попало в базу в обход админки.
        Translation::query()->update(['data' => json_encode(['title' => '<b>Biz</b>', 'slug' => 'biz', 'body' => '<p>Matn</p><script>alert(1)</script>'])]);
        $this->get('/uz/biz')->assertOk()->assertSee('Matn')->assertDontSee('alert(1)', false)->assertDontSee('<b>Biz</b>', false);

        $this->flat()->translate('uz', ['title' => 'Kvartira', 'slug' => 'kvartira', 'data' => ['about' => '<p>Hovli</p><img src=x onerror=alert(1)>', 'note' => '<i>burchak</i>']]);
        $this->get('/uz/flats/kvartira')->assertOk()->assertSee('Hovli')->assertDontSee('onerror', false)->assertDontSee('<i>burchak</i>', false);
    }

    public function test_entry_shares_numbers_and_translates_texts(): void
    {
        $entry = $this->flat();
        $rooms = $entry->data['rooms'];
        $entry->translate('uz', ['title' => 'Ikki xonali', 'slug' => 'ikki', 'data' => [
            'price' => 1, 'note' => 'Burchakdagi', 'rooms' => [['_id' => $rooms[0]['_id'], 'name' => 'Oshxona', 'area' => 999]],
        ]]);

        $this->get('/uz/flats/ikki')->assertOk()
            ->assertSee('Ikki xonali')->assertSee('Burchakdagi')->assertSee('Oshxona')->assertDontSee('Кухня')
            // Что не перевели, показываем как есть.
            ->assertSee('Тихий двор')->assertSee('Спальня')
            ->assertSee('500')->assertSee('12')->assertDontSee('999');

        // Цена общая, а текст основного языка перевод не трогает.
        $entry->refresh()->update(['data' => ['price' => 700, 'note' => 'Торцевая'] + $entry->data]);
        $this->get('/uz/flats/ikki')->assertSee('700')->assertSee('Burchakdagi')->assertDontSee('Торцевая');
        $this->get('/uz/flats/dvushka')->assertRedirect('/uz/flats/ikki');
        $this->get('/en/flats/dvushka')->assertRedirect('/flats/dvushka');
    }

    public function test_type_labels_are_translated(): void
    {
        $this->flat()->translate('uz', ['title' => 'Ikki xonali', 'slug' => 'ikki', 'data' => []]);
        $this->flat(attributes: ['title' => 'Однушка', 'slug' => 'odnushka']);
        $type = ContentType::query()->sole();
        $this->assertSame(['price', 'price-unit', 'city', 'city-option-samarkand', 'city-option-tashkent', 'note', 'about', 'rooms', 'rooms-field-name', 'rooms-field-area'], array_keys($type->texts()));

        Livewire::actingAs($this->admin())->test(TranslateContentType::class, ['record' => $type->id, 'locale' => 'uz'])
            ->assertSuccessful()
            ->set('data.title', 'Kvartiralar')
            ->set('data.texts.price', 'Narxi')->set('data.texts.price-unit', 'so‘m')->set('data.texts.city-option-samarkand', 'Samarqand')->set('data.texts.rooms-field-area', 'Maydoni')
            ->call('save')->assertHasNoErrors();

        $this->get('/uz/flats')->assertOk()->assertSee('<h1>Kvartiralar</h1>', false)->assertSee('Narxi')->assertSee('so‘m')->assertSee('Ikki xonali')->assertDontSee('Однушка');
        $this->get('/uz/flats/ikki')->assertSee('Samarqand')->assertSee('Maydoni')->assertSee('Город');
        $this->get('/uz')->assertSee('Kvartiralar');
        $this->get('/flats')->assertSee('Квартиры')->assertSee('Цена')->assertDontSee('Narxi');

        // Шаблон темы один на все языки, поэтому вариант списка можно назвать на любом.
        app(Locales::class)->within('uz', function (): void {
            $this->assertSame(1, cms_entries('flat')->where('city', 'Самарканд')->count());
            $this->assertSame(1, cms_entries('flat')->where('city', 'Samarqand')->count());
            $this->assertSame(0, cms_entries('flat')->where('city', 'tashkent')->count());
            $this->assertSame('Ikki xonali', cms_entries('flat')->orderBy('price')->first()->title);
        });
        $this->assertSame(2, cms_entries('flat')->count());
    }

    public function test_relation_shows_only_translated_records(): void
    {
        $entry = $this->flat();
        ContentType::query()->create(app(TypeSchema::class)->check(['key' => 'agent', 'slug' => 'agents', 'title' => 'Агенты', 'singular' => 'Агент', 'fields' => [
            ['key' => 'flats', 'type' => 'relation', 'label' => 'Объекты', 'settings' => ['target' => 'entry:flat', 'multiple' => true]],
        ]]));
        $second = $this->flat(attributes: ['title' => 'Секретная', 'slug' => 'secret']);
        $agent = Entry::query()->create(['type' => 'agent', 'title' => 'Анна', 'slug' => 'anna', 'status' => 'published', 'data' => ['flats' => [$entry->id, $second->id]]]);
        $agent->translate('uz', ['title' => 'Anna', 'slug' => 'anna', 'data' => []]);
        $entry->translate('uz', ['title' => 'Ikki xonali', 'slug' => 'ikki', 'data' => []]);

        $this->get('/uz/agents/anna')->assertOk()->assertSee('Ikki xonali')->assertSee(url('/uz/flats/ikki'))->assertDontSee('Секретная');
        $this->get('/agents/anna')->assertSee('Двушка')->assertSee('Секретная');
    }

    public function test_search_works_in_the_language_of_the_page(): void
    {
        $this->page()->translate('uz', ['title' => 'Biz haqimizda', 'slug' => 'biz', 'body' => '<p>Uylar quramiz</p>']);
        Post::query()->create(['title' => 'Пост', 'slug' => 'post', 'status' => 'published'])->translate('uz', ['title' => 'Uy topshirildi', 'slug' => 'uy', 'body' => '<p>quramiz</p>'], 'draft');
        $this->flat()->translate('uz', ['title' => 'Ikki xonali', 'slug' => 'ikki', 'data' => ['about' => '<p>quramiz va sotamiz</p>']]);

        $find = fn (string $language, string $text) => app(Locales::class)->within($language, fn () => array_column(app(Hooks::class)->filter('search.results', [], new SearchQuery($text)), 'url'));

        $this->assertEqualsCanonicalizing([url('/uz/biz'), url('/uz/flats/ikki')], $find('uz', 'quramiz'));
        $this->assertSame([], $find('uz', 'Строим'));
        $this->assertSame([], $find('ru', 'quramiz'));
        $this->assertSame([url('/about')], $find('ru', 'строим'));
        $this->get('/uz/search?q=quramiz')->assertOk()->assertSee('Biz haqimizda')->assertSee('sotamiz')->assertDontSee('Uy topshirildi');
    }

    public function test_sitemap_lists_translations(): void
    {
        $this->page()->translate('uz', ['title' => 'Biz', 'slug' => 'biz']);
        $this->flat()->translate('uz', ['title' => 'Ikki xonali', 'slug' => 'ikki', 'data' => []]);

        $this->get('/sitemap.xml')->assertOk()
            ->assertSee('<loc>'.url('/about').'</loc>', false)->assertSee('<loc>'.url('/uz/biz').'</loc>', false)
            ->assertSee('<loc>'.url('/uz/flats/ikki').'</loc>', false)->assertSee('<loc>'.url('/en/flats').'</loc>', false)
            ->assertDontSee('/en/about')->assertDontSee('/en/flats/');
    }

    public function test_translation_is_written_in_the_admin_panel(): void
    {
        $page = $this->page(['meta_description' => 'Описание']);
        $this->page(['title' => 'Другая', 'slug' => 'other'])->translate('uz', ['title' => 'Boshqa', 'slug' => 'band']);

        Livewire::actingAs($this->admin())->test(EditPage::class, ['record' => $page->id])->assertSee('O‘zbekcha: нет перевода');
        $form = Livewire::test(TranslateSitePage::class, ['record' => $page->id, 'locale' => 'uz'])
            ->assertSuccessful()
            ->assertFormSet(['title' => 'О нас', 'slug' => null, 'status' => 'draft', 'meta_description' => null])
            ->set('data.title', 'Biz haqimizda')->set('data.slug', 'band')->set('data.status', 'published')
            ->call('save')->assertHasErrors('data.slug');
        $form->set('data.slug', '')->call('save')->assertHasNoErrors();

        $translation = $page->refresh()->translation('uz');
        $this->assertSame('biz-haqimizda', $translation->slug);
        $this->assertTrue($translation->isPublished());
        // Текст остался как на основном языке: не копируем, а показываем нынешний.
        $this->assertArrayNotHasKey('body', $translation->data);
        $page->update(['body' => '<p>Новый текст</p>']);
        $this->get('/uz/biz-haqimizda')->assertSee('Новый текст');

        Livewire::test(TranslateSitePage::class, ['record' => $page->id, 'locale' => 'uz'])->assertActionVisible('view')->callAction('delete');
        $this->assertNull($page->refresh()->translation('uz'));
    }

    public function test_other_translation_pages_open_and_save(): void
    {
        $post = Post::query()->create(['title' => 'Дом', 'slug' => 'dom', 'body' => '<p>Текст</p>', 'status' => 'published']);
        $category = Category::query()->create(['name' => 'Новости', 'slug' => 'news']);

        Livewire::actingAs($this->admin())->test(TranslatePost::class, ['record' => $post->id, 'locale' => 'uz'])->set('data.title', 'Uy')->set('data.status', 'published')->call('save')->assertHasNoErrors();
        Livewire::test(TranslateCategory::class, ['record' => $category->id, 'locale' => 'uz'])->set('data.name', 'Yangiliklar')->call('save')->assertHasNoErrors();
        $this->get('/uz/blog/uy')->assertOk();
        $this->get('/uz/blog/category/yangiliklar')->assertOk();
    }

    public function test_entry_is_translated_in_the_admin_panel(): void
    {
        $entry = $this->flat();
        app(Types::class)->flush();
        $this->openSections('flat');
        $this->actingAs($this->userWithPermissions(['admin.access', 'entries.flat.manage']));

        $this->get("/admin/entries/flat/{$entry->id}/translate/uz")->assertOk()->assertSee('Примечание')->assertDontSee('Город');
        EntryResource::withConfiguration('flat', function () use ($entry): void {
            Livewire::test(TranslateEntry::class, ['record' => $entry->id, 'locale' => 'uz'])
                ->set('data.title', 'Ikki xonali')->set('data.data.note', 'Burchakdagi')->set('data.status', 'published')
                ->call('save')->assertHasNoErrors();
        });

        $data = $entry->refresh()->translation('uz')->data;
        $this->assertEquals(['note' => 'Burchakdagi'], $data['data']);
        $this->get('/uz/flats/ikki-xonali')->assertOk()->assertSee('Burchakdagi')->assertSee('Кухня');

        $this->actingAs($this->userWithPermissions(['admin.access']))->get("/admin/entries/flat/{$entry->id}/translate/uz")->assertForbidden();
    }

    public function test_changing_the_kind_of_a_field_changes_translations_too(): void
    {
        $entry = $this->flat();
        $entry->translate('uz', ['title' => 'Ikki xonali', 'slug' => 'ikki', 'data' => ['note' => "Burchak <script>alert(1)</script>\n\nTinch"]]);
        $type = ContentType::query()->sole();

        app(SchemaTask::class)->convert($type, 'note', 'html');
        $this->get('/uz/flats/ikki')->assertOk()->assertSee('Burchak &lt;script&gt;', false)->assertDontSee('<script>alert(1)', false);
    }

    public function test_untouched_translation_waits_for_its_turn(): void
    {
        $entry = $this->flat();
        $entry->translate('uz', ['title' => 'Ikki xonali', 'slug' => 'ikki', 'data' => ['note' => '<img src=x onerror=alert(1)>']]);
        $type = ContentType::query()->sole();

        // Работа только началась: поле уже HTML, а перевод ещё обычный текст.
        $fields = array_map(fn (array $field) => $field['key'] === 'note' ? ['type' => 'html'] + $field : $field, $type->fields);
        $fields[] = ['key' => 'note_old', 'type' => 'text', 'label' => 'Старое', 'removed' => true];
        DB::table('content_types')->update(['fields' => json_encode($fields), 'schema_version' => 2, 'task' => json_encode(['action' => 'convert', 'field' => 'note', 'backup' => 'note_old', 'version' => 2, 'last' => 0, 'done' => 0, 'total' => 1])]);
        app(Types::class)->flush();

        $this->get('/uz/flats/ikki')->assertOk()->assertSee('Угловая')->assertDontSee('onerror');
        $this->assertTrue(app(SchemaTask::class)->run($type->refresh()));
        $this->get('/uz/flats/ikki')->assertOk()->assertSee('&lt;img src=x onerror', false)->assertDontSee('<img src=x', false);
    }

    public function test_text_that_does_not_fit_the_new_kind_is_kept(): void
    {
        $entry = $this->flat(['note' => '15']);
        $entry->translate('uz', ['title' => 'Ikki xonali', 'slug' => 'ikki', 'data' => ['note' => 'o‘n besh']]);
        $type = ContentType::query()->sole();
        app(SchemaTask::class)->convert($type, 'note', 'number');

        $this->assertEquals('o‘n besh', $entry->refresh()->translation('uz')->data['data']['note_old']);
        $this->assertArrayHasKey('note_old', app(SchemaTask::class)->hidden($type->refresh()));
        $this->get('/uz/flats/ikki')->assertOk()->assertSee('15')->assertDontSee('o‘n besh');

        app(SchemaTask::class)->clear($type, 'note_old');
        $this->assertArrayNotHasKey('note_old', $entry->refresh()->translation('uz')->data['data']);
    }

    public function test_translated_model_is_never_saved_over_the_original(): void
    {
        $this->page()->translate('uz', ['title' => 'Biz', 'slug' => 'biz']);
        $page = app(Locales::class)->within('uz', fn () => Page::query()->published()->sole());
        $this->assertSame('Biz', $page->title);
        $this->assertSame('О нас', $page->original()->title);

        $this->expectException(LogicException::class);
        $page->update(['title' => 'Всё пропало']);
    }

    public function test_translations_disappear_with_the_record(): void
    {
        $page = $this->page();
        $page->translate('uz', ['title' => 'Biz', 'slug' => 'biz']);
        $entry = $this->flat();
        $entry->translate('uz', ['title' => 'Ikki', 'slug' => 'ikki', 'data' => []]);
        $page->delete();
        $entry->delete();
        $this->assertSame(0, Translation::query()->count());
    }

    public function test_hooks_tell_about_translations(): void
    {
        $seen = [];
        app(Hooks::class)->on('translation.saved', function ($model, Translation $translation) use (&$seen): void {
            $seen[] = ['saved', $model->title, $translation->locale];
        });
        app(Hooks::class)->on('translation.deleted', function ($model, Translation $translation) use (&$seen): void {
            $seen[] = ['deleted', $model->title, $translation->locale];
        });

        $page = $this->page();
        $page->translate('uz', ['title' => 'Biz']);
        $page->deleteTranslation('uz');
        $page->deleteTranslation('uz');
        $this->assertSame([['saved', 'О нас', 'uz'], ['deleted', 'О нас', 'uz']], $seen);
    }
}
