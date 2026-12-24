<?php

namespace Tests\Feature;

use App\Cms\Hooks;
use App\Cms\Settings;
use App\Models\Media;
use App\Models\User;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Modules\Blog\Models\Post;
use Modules\Content\Field;
use Modules\Content\Fields\TextField;
use Modules\Content\Filament\Resources\ContentTypes\Pages\CreateContentType;
use Modules\Content\Filament\Resources\ContentTypes\Pages\EditContentType;
use Modules\Content\Filament\Resources\ContentTypes\Pages\ListContentTypes;
use Modules\Content\Filament\Resources\Entries\EntryResource;
use Modules\Content\Filament\Resources\Entries\Pages\CreateEntry;
use Modules\Content\Filament\Resources\Entries\Pages\EditEntry;
use Modules\Content\Filament\Resources\Entries\Pages\ListEntries;
use Modules\Content\InvalidSchema;
use Modules\Content\Models\ContentType;
use Modules\Content\Models\Entry;
use Modules\Content\ModuleTypes;
use Modules\Content\SchemaTask;
use Modules\Content\Types;
use Modules\Content\TypeSchema;
use Modules\Content\TypeTransfer;
use Modules\Pages\Models\Page;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\OpensContentSections;
use Tests\TestCase;

class ContentModuleTest extends TestCase
{
    use OpensContentSections, RefreshDatabase;

    protected array $modules = ['pages', 'blog', 'content', 'search', 'seo'];

    /** Тип, который прошёл ту же проверку, что в админке. */
    protected function type(array $fields = [], array $attributes = []): ContentType
    {
        return ContentType::query()->create(app(TypeSchema::class)->check($attributes + [
            'key' => 'flat', 'slug' => 'flats', 'title' => 'Квартиры', 'singular' => 'Квартира', 'fields' => $fields,
        ]))->refresh();
    }

    protected function entry(array $data = [], array $attributes = []): Entry
    {
        return Entry::query()->create($attributes + ['type' => 'flat', 'title' => 'Двушка у парка', 'slug' => 'dvushka', 'status' => 'published', 'data' => $data])->refresh();
    }

    public const FIELDS = [
        ['key' => 'price', 'type' => 'number', 'label' => 'Цена', 'required' => true, 'settings' => ['unit' => 'сум']],
        ['key' => 'about', 'type' => 'html', 'label' => 'Описание'],
        ['key' => 'note', 'type' => 'textarea', 'label' => 'Заметка'],
        ['key' => 'ready', 'type' => 'date', 'label' => 'Сдача'],
        ['key' => 'balcony', 'type' => 'toggle', 'label' => 'Балкон'],
        ['key' => 'district', 'type' => 'select', 'label' => 'Район', 'settings' => ['options' => [['label' => 'Юнусабад', 'value' => 'yunusabad'], ['label' => 'Чиланзар', 'value' => 'chilanzar']]]],
        ['key' => 'street', 'type' => 'text', 'label' => 'Улица'],
    ];

    public function test_entry_opens_on_the_site_with_ready_values(): void
    {
        $this->type(self::FIELDS);
        $entry = $this->entry([
            'price' => '1250000', 'about' => '<p>Светлая <strong>кухня</strong></p>', 'note' => "Первая\nвторая", 'ready' => '2026-03-05',
            'balcony' => true, 'district' => 'yunusabad', 'street' => 'Амира Темура', 'extra' => 'лишнее',
        ]);

        $this->assertSame(1250000, $entry->field('price'));
        $this->assertSame('Юнусабад', $entry->field('district'));
        $this->assertSame('2026-03-05', $entry->field('ready')->toDateString());
        $this->assertTrue($entry->field('balcony'));
        $this->assertArrayNotHasKey('extra', $entry->data);
        $this->assertNull($entry->field('extra'));

        $this->get('/flats/dvushka')->assertOk()
            ->assertSee('<h1>Двушка у парка</h1>', false)
            ->assertSee("1\u{A0}250\u{A0}000\u{A0}сум")
            ->assertSee('<strong>кухня</strong>', false)
            ->assertSee("Первая<br />\nвторая", false)
            ->assertSee('5 марта 2026')
            ->assertSee('Юнусабад')
            ->assertSee('<link rel="canonical" href="'.url('flats/dvushka').'">', false);

        $this->get('/flats')->assertOk()->assertSee('<h1>Квартиры</h1>', false)->assertSee('/flats/dvushka');
    }

    public function test_only_published_entries_are_visible(): void
    {
        $this->type();
        $this->entry(attributes: ['title' => 'Черновик', 'slug' => 'draft', 'status' => 'draft']);
        $this->entry(attributes: ['title' => 'Будущая', 'slug' => 'future', 'published_at' => now()->addDay()]);
        $this->entry(attributes: ['title' => 'Готовая', 'slug' => 'ready']);

        $this->get('/flats')->assertOk()->assertSee('Готовая')->assertDontSee('Черновик')->assertDontSee('Будущая');
        $this->get('/flats/draft')->assertNotFound();
        $this->get('/flats/future')->assertNotFound();
        $this->get('/flats/ready/more')->assertNotFound();

        $this->travel(2)->days();
        $this->get('/flats/future')->assertOk();
    }

    public function test_type_without_archive_shows_only_entries(): void
    {
        $this->type(attributes: ['has_archive' => false]);
        $this->entry();

        $this->get('/flats')->assertNotFound();
        $this->get('/flats/dvushka')->assertOk()->assertDontSee('← Квартиры');
    }

    public function test_fallback_template_escapes_everything_except_cleaned_html(): void
    {
        $attack = '<img src=x onerror=alert(1)><script>alert(1)</script>';
        $this->type([
            ['key' => 'text', 'type' => 'text', 'label' => 'Подпись '.$attack],
            ['key' => 'area', 'type' => 'textarea', 'label' => 'Т'],
            ['key' => 'num', 'type' => 'number', 'label' => 'Ч', 'settings' => ['unit' => '<b>шт</b>']],
            ['key' => 'pick', 'type' => 'select', 'label' => 'С', 'settings' => ['options' => [['value' => 'a', 'label' => $attack]]]],
            ['key' => 'html', 'type' => 'html', 'label' => 'H'],
        ], ['title' => 'Тип '.$attack]);
        $entry = $this->entry(['text' => $attack, 'area' => $attack, 'num' => 5, 'pick' => 'a', 'html' => '<p>Можно</p>'.$attack], ['title' => 'Запись '.$attack]);

        // И данные, которые попали в базу в обход админки.
        DB::table('content_entries')->where('id', $entry->id)->update(['data' => json_encode(['text' => $attack, 'area' => $attack, 'num' => 5, 'pick' => 'a', 'html' => '<p>Можно</p>'.$attack])]);

        foreach (['/flats/dvushka', '/flats'] as $url) {
            $html = $this->get($url)->assertOk()->getContent();
            $this->assertStringNotContainsString('<script>alert', $html, $url);
            $this->assertStringNotContainsString('<b>шт', $html, $url);
            $this->assertDoesNotMatchRegularExpression('/<img[^>]*onerror/', $html, $url);
        }

        $this->get('/flats/dvushka')->assertSee('<p>Можно</p>', false);
    }

    public function test_theme_templates_come_before_the_fallback(): void
    {
        $this->type();
        $this->entry();
        $folder = sys_get_temp_dir().'/cms-views-'.uniqid();
        mkdir($folder.'/entries/flat', 0777, true);
        app('view')->prependNamespace('theme', $folder);

        file_put_contents($folder.'/entries/show.blade.php', 'Общий: {{ $entry->title }}');
        $this->get('/flats/dvushka')->assertOk()->assertSeeText('Общий: Двушка у парка');

        app('view')->flushFinderCache();
        file_put_contents($folder.'/entries/flat/show.blade.php', 'Свой: {{ $entry->title }} {{ $type->title }}');
        $this->get('/flats/dvushka')->assertOk()->assertSeeText('Свой: Двушка у парка Квартиры');
    }

    /** @return array<string, array{0: array<string, mixed>, 1: string}> */
    public static function wrongSchemas(): array
    {
        $field = ['key' => 'a', 'type' => 'text', 'label' => 'A'];

        return [
            'имя класса вместо вида' => [['fields' => [['type' => 'App\\Models\\User'] + $field]], 'неизвестный вид поля'],
            'класс настоящего вида' => [['fields' => [['type' => 'Modules\\Content\\Fields\\TextField'] + $field]], 'неизвестный вид поля'],
            'лишний ключ типа' => [['class' => 'App\\Models\\User', 'fields' => []], 'неизвестные настройки'],
            'лишний ключ поля' => [['fields' => [['component' => 'x'] + $field]], 'неизвестные настройки'],
            'лишняя настройка' => [['fields' => [['settings' => ['callback' => 'system']] + $field]], 'неизвестные настройки'],
            'лишнее в варианте' => [['fields' => [['type' => 'select', 'settings' => ['options' => [['label' => 'A', 'call' => 'x']]]] + $field]], 'Поле «A»'],
            'поле не массив' => [['fields' => ['text']], 'Тип контента: '],
            'поля не список' => [['fields' => ['a' => $field]], 'Тип контента: '],
            'два одинаковых ключа' => [['fields' => [$field, $field]], 'одинаковый ключ'],
            'плохой ключ' => [['fields' => [['key' => '../x'] + $field]], 'Поле «A»'],
            'плохой ключ типа' => [['key' => 'a.b', 'fields' => []], 'Тип контента: '],
            'значок не из списка' => [['icon' => 'x" onload="', 'fields' => []], 'Тип контента: '],
            'слишком много полей' => [['fields' => array_map(fn (int $n) => ['key' => 'f'.$n] + $field, range(1, 101))], 'Тип контента: '],
            'слишком много вариантов' => [['fields' => [['type' => 'select', 'settings' => ['options' => array_map(fn (int $n) => ['label' => (string) $n], range(1, 201))]] + $field]], 'Поле «A»: '],
        ];
    }

    #[DataProvider('wrongSchemas')]
    public function test_wrong_schema_is_rejected(array $change, string $message): void
    {
        $this->expectException(InvalidSchema::class);
        $this->expectExceptionMessage($message);

        app(TypeSchema::class)->check($change + ['key' => 'flat', 'slug' => 'flats', 'title' => 'Квартиры', 'singular' => 'Квартира']);
    }

    public function test_keys_are_made_from_labels(): void
    {
        $fields = app(TypeSchema::class)->fields([
            ['type' => 'text', 'label' => 'Площадь, м²'], ['type' => 'text', 'label' => 'Площадь м2'], ['type' => 'text', 'label' => '2 этаж'], ['type' => 'text', 'label' => '面積'],
        ]);

        $this->assertSame(['ploshhad_m2', 'ploshhad_m2_2', 'field_2_etaz', 'field'], array_map(fn ($key) => str_replace('ploshchad', 'ploshhad', $key), array_column($fields, 'key')));
    }

    public function test_removed_field_is_hidden_and_keeps_its_data(): void
    {
        $type = $this->type(self::FIELDS);
        $entry = $this->entry(['price' => 100, 'street' => 'Навои']);

        $type->update(['fields' => array_slice($type->fields, 0, 6)]);
        $this->assertTrue($type->refresh()->allFields()['street']->removed);
        $this->assertSame(2, $type->schema_version);

        $entry = Entry::query()->find($entry->id);
        $this->assertNull($entry->field('street'));
        $this->get('/flats/dvushka')->assertOk()->assertDontSee('Навои');

        // Сохранение записи не стирает данные скрытого поля.
        $entry->update(['data' => ['price' => 200]]);
        $this->assertEquals(['street' => 'Навои', 'price' => 200, 'balcony' => false], $entry->refresh()->data);

        $type->update(['fields' => array_map(fn (array $field) => ['removed' => false] + $field, $type->fields)]);
        $this->assertSame('Навои', Entry::query()->find($entry->id)->field('street'));
    }

    public function test_type_is_created_in_admin(): void
    {
        $this->actingAs($this->userWithPermissions(['admin.access', 'content-types.manage']));

        $page = Livewire::test(CreateContentType::class)
            ->fillForm(['title' => 'Квартиры', 'singular' => 'Квартира'])
            ->assertFormSet(['slug' => 'kvartiry', 'key' => 'kvartiry'])
            ->fillForm(['key' => 'flat', 'slug' => 'flats', 'fields' => [
                ['label' => 'Цена', 'type' => 'number', 'required' => true, 'settings' => ['unit' => 'сум', 'decimals' => null, 'min' => 0, 'max' => null]],
                ['label' => 'Район', 'type' => 'select', 'settings' => ['options' => [['label' => 'Юнусабад', 'value' => null]]]],
            ]])
            ->call('create')
            ->assertHasNoFormErrors();

        $type = ContentType::query()->sole();
        $page->assertRedirect("/admin/content-types/{$type->id}/edit");
        $this->assertSame(['cena', 'raion'], array_keys($type->activeFields()));
        $this->assertEquals(['unit' => 'сум', 'min' => 0], $type->fields[0]['settings']);
        $this->assertSame([['label' => 'Юнусабад', 'value' => 'iunusabad']], array_map(fn ($o) => ['label' => $o['label'], 'value' => $o['value']], $type->fields[1]['settings']['options']));

        $this->get('/admin/content-types')->assertOk()->assertSee('Квартиры');
    }

    public function test_address_of_a_type_must_be_free(): void
    {
        $this->actingAs($this->admin());
        Page::query()->create(['title' => 'О нас', 'slug' => 'about', 'status' => 'published']);

        foreach (['about', 'blog', 'admin', 'search', 'uploads', 'ru', 'sitemap.xml', 'Bad Slug'] as $slug) {
            Livewire::test(CreateContentType::class)
                ->fillForm(['title' => 'X', 'singular' => 'X', 'key' => 'x', 'slug' => $slug])
                ->call('create')
                ->assertHasFormErrors(['slug']);
        }

        $this->assertSame(0, ContentType::query()->count());
    }

    public function test_settings_of_a_new_field_reach_the_browser_as_an_object(): void
    {
        $this->actingAs($this->admin());
        $page = Livewire::test(CreateContentType::class)->callAction(TestAction::make('add')->schemaComponent('fields'));

        // null или [] в браузере не примет ключ: настройка видна в форме, но не сохраняется.
        $settings = array_values($page->get('data.fields'))[0]['settings'];
        $this->assertIsArray($settings);
        $this->assertNotEmpty(array_filter(array_keys($settings), is_string(...)));
    }

    public function test_type_is_edited_without_changing_saved_keys(): void
    {
        $this->actingAs($this->admin());
        $type = $this->type(self::FIELDS);
        $this->entry(['price' => 5]);

        $page = Livewire::test(EditContentType::class, ['record' => $type->id])->assertOk();
        $fields = array_values($page->get('data.fields'));
        $this->assertCount(7, $fields);
        $fields[0]['label'] = 'Стоимость';

        $page->fillForm(['key' => 'other', 'title' => 'Квартиры в городе', 'fields' => array_slice($fields, 0, 2)])->call('save')->assertHasNoFormErrors();

        $type->refresh();
        $this->assertSame('flat', $type->key);
        $this->assertSame('Стоимость', $type->allFields()['price']->label);
        $this->assertSame(['price', 'about'], array_keys($type->activeFields()));
        $this->assertCount(7, $type->allFields());

        // Тип с записями удалить нельзя.
        Livewire::test(EditContentType::class, ['record' => $type->id])->callAction('delete')->assertNotified('У этого типа есть записи: 1. Сначала удалите их.');
        $this->assertModelExists($type);
    }

    public function test_entries_have_their_own_section_and_permission(): void
    {
        $this->type(self::FIELDS);
        $this->type(attributes: ['key' => 'staff', 'slug' => 'team', 'title' => 'Сотрудники', 'singular' => 'Сотрудник']);
        $flat = $this->entry(['price' => 100]);
        $this->openSections('flat', 'staff');

        $this->actingAs($this->userWithPermissions(['admin.access', 'entries.flat.manage']));
        $this->get('/admin/entries/flat')->assertOk()->assertSee('Квартиры')->assertSee('Двушка у парка')->assertDontSee('Сотрудники');
        $this->get('/admin/entries/flat/create')->assertOk()->assertSee('Цена')->assertSee('сум');
        $this->get("/admin/entries/flat/{$flat->id}/edit")->assertOk();
        $this->get('/admin/entries/staff')->assertForbidden();
        $this->get('/admin/content-types')->assertForbidden();

        // Запись одного типа не открыть через раздел другого.
        $this->actingAs($this->userWithPermissions(['admin.access', 'entries.staff.manage']));
        $this->get('/admin/entries/staff')->assertOk()->assertDontSee('Двушка у парка');
        $this->get("/admin/entries/staff/{$flat->id}/edit")->assertNotFound();
    }

    public function test_entry_is_filled_in_admin(): void
    {
        $this->type(self::FIELDS);
        $this->openSections('flat');
        $this->actingAs($user = $this->userWithPermissions(['admin.access', 'entries.flat.manage']));

        EntryResource::withConfiguration('flat', function () use ($user): void {
            Livewire::test(CreateEntry::class)
                ->fillForm(['title' => 'Новая', 'slug' => 'new', 'status' => 'published', 'data.about' => '<p>Текст</p>'])
                ->call('create')
                ->assertHasFormErrors(['data.price' => 'required']);

            Livewire::test(CreateEntry::class)
                ->fillForm(['title' => 'Новая', 'slug' => 'new', 'status' => 'published', 'data' => ['price' => 300, 'district' => 'chilanzar', 'balcony' => true, 'ready' => '2027-01-15']])
                ->call('create')
                ->assertHasNoFormErrors();

            $entry = Entry::query()->sole();
            $this->assertSame(['flat', $user->id], [$entry->type, $entry->user_id]);
            $this->assertEquals(['price' => 300, 'ready' => '2027-01-15', 'balcony' => true, 'district' => 'chilanzar'], $entry->data);

            Livewire::test(EditEntry::class, ['record' => $entry->id])
                ->assertFormSet(['data.price' => 300, 'data.district' => 'chilanzar'])
                ->fillForm(['data.price' => 400])
                ->call('save')
                ->assertHasNoFormErrors();

            $this->assertSame(400, $entry->refresh()->field('price'));
            Livewire::test(ListEntries::class)->assertCanSeeTableRecords([$entry]);
        });
    }

    public function test_field_of_a_disabled_module_does_not_break_the_site(): void
    {
        $this->type(self::FIELDS);
        $this->entry(['price' => 5, 'street' => 'Навои']);
        $fields = json_decode(DB::table('content_types')->value('fields'), true);
        $fields[6]['type'] = 'color';
        DB::table('content_types')->update(['fields' => json_encode($fields)]);
        app(Types::class)->flush();

        $this->get('/flats/dvushka')->assertOk()->assertDontSee('Навои');
        Entry::query()->sole()->update(['data' => ['price' => 6]]);
        $this->assertSame('Навои', Entry::query()->sole()->data['street']);
        $this->assertNull(Field::fromArray($fields[6])->kind());
    }

    public function test_events_are_fired_around_saving(): void
    {
        $this->type(self::FIELDS);
        $log = [];
        $hooks = app(Hooks::class);
        $hooks->on('entry.saving', function (Entry $entry) use (&$log): void {
            $log[] = 'saving';
            $entry->title = 'Из модуля';
        });
        $hooks->on('entry.saved', function (Entry $entry) use (&$log): void {
            $log[] = 'saved '.$entry->title.' '.DB::transactionLevel();
        });
        $hooks->on('entry.deleted', function () use (&$log): void {
            $log[] = 'deleted';
        });

        $level = DB::transactionLevel();
        $this->entry()->delete();
        $this->assertSame(['saving', 'saved Из модуля '.$level, 'deleted'], $log);
    }

    /** Картинка в медиатеке. */
    protected function image(string $name = 'a.png', string $type = 'image/png'): Media
    {
        return Media::query()->create(['path' => 'media/'.$name, 'name' => $name, 'mime_type' => $type, 'alt' => 'Вид "из окна"']);
    }

    public function test_images_are_shown_and_missing_files_are_skipped(): void
    {
        $this->type([['key' => 'photo', 'type' => 'image', 'label' => 'Фото'], ['key' => 'plan', 'type' => 'images', 'label' => 'Планы']]);
        [$a, $b, $pdf] = [$this->image('a.png'), $this->image('b.png'), $this->image('c.pdf', 'application/pdf')];
        $entry = $this->entry(['photo' => (string) $a->id, 'plan' => [$b->id, $a->id, $pdf->id, 999, 'x', $b->id]]);

        $this->assertSame($a->id, $entry->field('photo')->id);
        $this->assertSame([$b->id, $a->id], $entry->field('plan')->pluck('id')->all());
        $this->get('/flats/dvushka')->assertOk()->assertSee('src="'.$b->url().'" alt="Вид &quot;из окна&quot;"', false)->assertDontSee('c.pdf');

        $a->delete();
        app()->forgetScopedInstances();
        $this->assertNull(Entry::query()->sole()->field('photo'));
        $this->get('/flats/dvushka')->assertOk()->assertDontSee('a.png');
    }

    public function test_relations_never_show_unpublished_entries(): void
    {
        $this->type([
            ['key' => 'similar', 'type' => 'relation', 'label' => 'Похожие', 'settings' => ['target' => 'entry:flat', 'multiple' => true]],
            ['key' => 'page', 'type' => 'relation', 'label' => 'Условия', 'settings' => ['target' => 'page']],
            ['key' => 'news', 'type' => 'relation', 'label' => 'Новость', 'settings' => ['target' => 'post']],
            ['key' => 'rows', 'type' => 'repeater', 'label' => 'Строки', 'settings' => ['fields' => [
                ['key' => 'name', 'type' => 'text', 'label' => 'Имя'],
                ['key' => 'link', 'type' => 'relation', 'label' => 'Ссылка', 'settings' => ['target' => 'page']],
            ]]],
        ]);
        $open = $this->entry(attributes: ['title' => 'Открытая', 'slug' => 'open']);
        $draft = $this->entry(attributes: ['title' => 'Скрытая', 'slug' => 'hidden', 'status' => 'draft']);
        $future = $this->entry(attributes: ['title' => 'Отложенная', 'slug' => 'later', 'published_at' => now()->addDay()]);
        $page = Page::query()->create(['title' => 'Тайная страница', 'slug' => 'secret', 'status' => 'draft']);
        $post = Post::query()->create(['title' => 'Тайная новость', 'slug' => 'secret-post', 'status' => 'published', 'published_at' => now()->addDay()]);
        $entry = $this->entry([
            'similar' => [$draft->id, $open->id, $future->id, 999], 'page' => $page->id, 'news' => [$post->id],
            'rows' => [['name' => 'Первая', 'link' => $page->id]],
        ]);

        $this->assertSame(['Открытая'], $entry->field('similar')->pluck('title')->all());
        $this->assertNull($entry->field('page'));
        $this->assertNull($entry->field('news'));
        $this->assertNull($entry->field('rows')[0]['link']);
        $this->assertStringNotContainsString('Тайная', (string) $entry->search_text);
        $this->get('/flats/dvushka')->assertOk()->assertSee('Открытая')->assertSee('Первая')
            ->assertDontSee('Скрытая')->assertDontSee('Отложенная')->assertDontSee('Тайная')->assertDontSee('/secret');

        $page->update(['status' => 'published']);
        $this->travel(2)->days();
        $this->get('/flats/dvushka')->assertOk()->assertSee('Тайная страница')->assertSee('Тайная новость')->assertSee('Отложенная')->assertDontSee('Скрытая');
    }

    public function test_repeater_keeps_rows_and_data_of_removed_nested_fields(): void
    {
        $type = $this->type([['key' => 'rooms', 'type' => 'repeater', 'label' => 'Комнаты', 'settings' => ['fields' => [
            ['key' => 'name', 'type' => 'text', 'label' => 'Комната'],
            ['key' => 'area', 'type' => 'number', 'label' => 'Площадь', 'settings' => ['decimals' => 1, 'unit' => 'м²']],
            ['key' => 'warm', 'type' => 'toggle', 'label' => 'Тёплая'],
        ]]]]);
        $entry = $this->entry(['rooms' => [
            ['name' => 'Кухня', 'area' => '12.34'], ['name' => '', 'area' => null, 'warm' => false], 'мусор', ['name' => '<b>Зал</b>', 'area' => 20, 'warm' => true, 'x' => 1],
        ]]);

        $rows = $entry->field('rooms');
        $this->assertSame([['name' => 'Кухня', 'area' => 12.3, 'warm' => false], ['name' => '<b>Зал</b>', 'area' => 20, 'warm' => true]], $rows->all());
        $this->get('/flats/dvushka')->assertSee("12,3\u{A0}м²")->assertSee('&lt;b&gt;Зал&lt;/b&gt;', false);
        $this->assertStringContainsString('Кухня', $entry->search_text);

        // Убираем площадь, потом меняем строки местами и сохраняем: площадь остаётся у своей комнаты.
        $fields = $type->fields;
        array_splice($fields[0]['settings']['fields'], 1, 1);
        $type->update(['fields' => $fields]);
        $entry = Entry::query()->sole();
        $entry->update(['data' => ['rooms' => array_reverse($entry->data['rooms'])]]);
        $this->assertSame([20, 12.3], array_map(fn (array $row) => $row['area'] + 0, $entry->refresh()->data['rooms']));
        $this->assertSame(['name', 'warm'], array_keys($entry->field('rooms')[0]));
    }

    public function test_repeater_inside_repeater_is_refused(): void
    {
        $this->expectException(InvalidSchema::class);
        $this->expectExceptionMessage('повторитель нельзя поставить внутрь повторителя');
        $this->type([['key' => 'a', 'type' => 'repeater', 'label' => 'A', 'settings' => ['fields' => [
            ['key' => 'b', 'type' => 'repeater', 'label' => 'B', 'settings' => ['fields' => [['key' => 'c', 'type' => 'text', 'label' => 'C']]]],
        ]]]]);
    }

    public function test_entries_are_filtered_and_sorted_by_fields(): void
    {
        $type = $this->type([
            ['key' => 'price', 'type' => 'number', 'label' => 'Цена', 'filter' => true, 'settings' => ['decimals' => 2]],
            ['key' => 'city', 'type' => 'select', 'label' => 'Город', 'filter' => true, 'settings' => ['options' => [['label' => 'Самарканд', 'value' => 'samarkand'], ['label' => 'Бухара', 'value' => 'bukhara']]]],
            ['key' => 'ready', 'type' => 'date', 'label' => 'Сдача', 'filter' => true],
            ['key' => 'lift', 'type' => 'toggle', 'label' => 'Лифт', 'filter' => true],
            ['key' => 'parent', 'type' => 'relation', 'label' => 'Дом', 'settings' => ['target' => 'page', 'multiple' => true]],
            ['key' => 'note', 'type' => 'text', 'label' => 'Заметка'],
        ]);
        $house = Page::query()->create(['title' => 'Дом', 'slug' => 'house', 'status' => 'published']);
        $this->entry(['price' => 100.5, 'city' => 'samarkand', 'ready' => '2027-01-10', 'lift' => true, 'parent' => [$house->id, 77], 'note' => 'x'], ['title' => 'A', 'slug' => 'a', 'published_at' => '2026-01-01']);
        $this->entry(['price' => 90, 'city' => 'bukhara', 'ready' => '2026-05-01'], ['title' => 'B', 'slug' => 'b', 'published_at' => '2026-02-01']);
        $this->entry(['price' => 1000, 'city' => 'samarkand'], ['title' => 'C', 'slug' => 'c', 'published_at' => '2026-03-01']);
        $this->entry(['price' => 5, 'city' => 'samarkand'], ['title' => 'Черновик', 'slug' => 'd', 'status' => 'draft']);
        $titles = fn ($query) => $query->get()->pluck('title')->implode('');

        $this->assertSame('CBA', $titles(cms_entries('flat')));
        $this->assertSame('BAC', $titles(cms_entries('flat')->orderBy('price')));
        $this->assertSame('CA', $titles(cms_entries('flat')->where('city', 'Самарканд')));
        $this->assertSame('CA', $titles(cms_entries('flat')->where('city', 'samarkand')));
        $this->assertSame('B', $titles(cms_entries('flat')->where('city', '!=', 'samarkand')));
        $this->assertSame('BA', $titles(cms_entries('flat')->where('price', '<', 101)));
        $this->assertSame('A', $titles(cms_entries('flat')->where('ready', '>=', '2027-01-01')));
        $this->assertSame('A', $titles(cms_entries('flat')->where('lift', true)));
        $this->assertSame('CB', $titles(cms_entries('flat')->where('lift', false)));
        $this->assertSame('A', $titles(cms_entries('flat')->where('parent', $house)));
        $this->assertSame('CB', $titles(cms_entries('flat')->whereIn('price', [90, 1000])));
        $this->assertSame('AB', $titles(cms_entries('flat')->orderBy('title')->limit(2)));
        $this->assertSame('B', cms_entries('flat')->orderBy('price')->first()->title);
        $this->assertSame(3, cms_entries('flat')->count());
        $this->assertSame([2, 3], [cms_entries('flat')->paginate(2)->count(), cms_entries('flat')->paginate(2)->total()]);

        // Поле без галочки, опечатка и неизвестный тип не роняют сайт.
        $this->assertSame('', $titles(cms_entries('flat')->where('note', 'x')));
        $this->assertSame('CBA', $titles(cms_entries('flat')->orderBy('typo')));
        $this->assertSame('', $titles(cms_entries('unknown')->where('a', 1)));

        // Галочку поставили позже: индекс строится по уже сохранённым записям.
        $fields = $type->fields;
        $fields[5]['filter'] = true;
        $type->update(['fields' => $fields]);
        $this->assertSame('A', $titles(cms_entries('flat')->where('note', 'x')));

        Entry::query()->where('slug', 'a')->sole()->delete();
        $this->assertSame(0, DB::table('content_entry_index')->where('field', 'note')->count());
    }

    public function test_images_of_a_list_are_loaded_with_one_query(): void
    {
        $this->type([['key' => 'photo', 'type' => 'image', 'label' => 'Фото']]);

        foreach (range(1, 5) as $n) {
            $this->entry(['photo' => $this->image("{$n}.png")->id], ['slug' => 'n'.$n]);
        }

        DB::enableQueryLog();
        cms_entries('flat')->get()->each(fn (Entry $entry) => $this->assertNotNull($entry->field('photo')));
        $this->assertCount(2, DB::getQueryLog());
    }

    public function test_repeater_and_filters_are_set_up_in_admin(): void
    {
        $this->actingAs($this->admin());
        Livewire::test(CreateContentType::class)
            ->fillForm(['title' => 'Квартиры', 'singular' => 'Квартира', 'key' => 'flat', 'slug' => 'flats', 'fields' => [
                ['label' => 'Цена', 'type' => 'number', 'key' => 'price', 'filter' => true, 'settings' => []],
                ['label' => 'Страница', 'type' => 'relation', 'key' => 'page', 'settings' => ['target' => 'page', 'multiple' => false]],
                ['label' => 'Комнаты', 'type' => 'repeater', 'key' => 'rooms', 'settings' => ['fields' => [
                    ['label' => 'Имя', 'type' => 'text', 'key' => 'name'], ['label' => 'Метраж', 'type' => 'number', 'key' => 'area', 'settings' => ['unit' => 'м²']],
                ]]],
            ]])
            ->call('create')
            ->assertHasNoFormErrors();

        $type = ContentType::query()->sole();
        $this->assertTrue($type->allFields()['price']->isIndexed());
        $this->assertSame(['name', 'area'], array_column($type->allFields()['rooms']->setting('fields'), 'key'));

        // Убираем вложенное поле в форме: оно скрывается, а не пропадает.
        $page = Livewire::test(EditContentType::class, ['record' => $type->id]);
        $fields = $page->get('data.fields');
        $rooms = array_key_last($fields);
        $nested = array_key_last($fields[$rooms]['settings']['fields']);
        unset($fields[$rooms]['settings']['fields'][$nested]);
        $page->set('data.fields', $fields)->call('save')->assertHasNoFormErrors();
        $this->assertSame([null, true], array_map(fn (array $field) => $field['removed'] ?? null, $type->refresh()->allFields()['rooms']->setting('fields')));

        $image = $this->image();
        $target = Page::query()->create(['title' => 'Черновая', 'slug' => 'draft', 'status' => 'draft']);
        $type->update(['fields' => [...$type->fields, ['key' => 'photo', 'type' => 'image', 'label' => 'Фото'], ['key' => 'plans', 'type' => 'images', 'label' => 'Планы']]]);
        $this->openSections('flat');

        EntryResource::withConfiguration('flat', function () use ($image, $target): void {
            Livewire::test(CreateEntry::class)
                ->fillForm(['title' => 'Новая', 'slug' => 'new', 'status' => 'published', 'data' => [
                    'price' => 7, 'page' => $target->id, 'rooms' => [['name' => 'Зал']], 'photo' => $image->id, 'plans' => [$image->id],
                ]])
                ->call('create')
                ->assertHasNoFormErrors();

            $entry = Entry::query()->sole();
            $this->assertSame('Зал', $entry->field('rooms')[0]['name']);
            $this->assertSame($target->id, $entry->data['page']);
            $this->assertNull($entry->field('page'));

            Livewire::test(EditEntry::class, ['record' => $entry->id])->assertFormSet(['data.photo' => $image->id, 'data.page' => $target->id])->call('save')->assertHasNoFormErrors();
            $this->assertEquals($entry->data, Entry::query()->sole()->data);

            Livewire::test(ListEntries::class)->assertCanSeeTableRecords([$entry])->sortTable('field_price')->assertCanSeeTableRecords([$entry]);
        });
    }

    public function test_site_works_when_the_module_is_off(): void
    {
        app()->offsetUnset('cms.entries');

        $this->assertCount(0, cms_entries('flat')->where('price', '<', 5)->whereIn('a', [1])->orderBy('price')->limit(3)->get());
        $this->assertNull(cms_entries('flat')->first());
        $this->assertSame(0, cms_entries('flat')->paginate()->total());
    }

    /** Описание типа в том виде, в котором его отдаёт экспорт. */
    protected function typeJson(array $changes = [], array $fields = [['key' => 'price', 'type' => 'number', 'label' => 'Цена']]): string
    {
        return json_encode($changes + [
            'format' => 'universal-cms/content-type', 'version' => 1, 'key' => 'house', 'slug' => 'houses', 'title' => 'Дома', 'singular' => 'Дом', 'fields' => $fields,
        ]);
    }

    public function test_text_becomes_a_number_and_unreadable_values_are_kept(): void
    {
        $type = $this->type([['key' => 'price', 'type' => 'text', 'label' => 'Цена'], ['key' => 'note', 'type' => 'text', 'label' => 'Заметка']]);

        foreach (['52 000', '61000,5', 'договорная', '1,000', null] as $n => $price) {
            $this->entry(['price' => $price, 'note' => 'n'.$n], ['slug' => 's'.$n]);
        }

        $task = app(SchemaTask::class);
        $preview = $task->preview($type, 'price', 'number', ['decimals' => 1]);
        $this->assertSame([5, 5, 4, 2, ['договорная', '1,000']], [$preview['checked'], $preview['total'], $preview['filled'], $preview['lost'], $preview['samples']]);

        $updated = Entry::query()->where('slug', 's0')->value('updated_at');
        $this->travel(1)->hours();
        $task->convert($type, 'price', 'number', ['decimals' => 1]);

        $values = fn (string $key) => Entry::query()->orderBy('id')->get()->map(fn (Entry $entry) => $entry->data[$key] ?? null)->all();
        $this->assertEquals([52000, 61000.5, null, null, null], $values('price'));
        $this->assertSame([null, null, 'договорная', '1,000', null], $values('price_old'));
        $this->assertSame(['n0', 'n1', 'n2', 'n3', 'n4'], $values('note'));
        $this->assertNull($type->task);
        $this->assertSame(['price_old' => 'Цена (прежние значения)'], $task->hidden($type));
        $this->assertEquals($updated, Entry::query()->where('slug', 's0')->value('updated_at'));

        // Все значения перевелись: скрытое поле не остаётся.
        $task->convert($type, 'price', 'text');
        $this->assertSame('61000.5', $values('price')[1]);
        $this->assertArrayNotHasKey('price_old2', $type->allFields());
        $this->assertCount(3, $type->allFields());
    }

    public function test_entries_are_read_in_the_new_kind_while_the_change_is_unfinished(): void
    {
        $type = $this->type([['key' => 'price', 'type' => 'text', 'label' => 'Цена', 'filter' => true]]);
        // Больше одной порции.
        $rows = array_map(fn (int $n) => [
            'type' => 'flat', 'title' => 'T', 'slug' => 'b'.$n, 'status' => 'published', 'published_at' => now()->subDay(), 'schema_version' => 1,
            'data' => json_encode(['price' => $n === 240 ? 'много' : (string) $n]), 'created_at' => now(), 'updated_at' => now(),
        ], range(1, 250));
        DB::table('content_entries')->insert($rows);

        $task = app(SchemaTask::class);
        $this->partialMock(SchemaTask::class, fn ($mock) => $mock->shouldReceive('run')->andReturn(false));
        app(SchemaTask::class)->convert($type, 'price', 'number');
        $type->refresh();
        app(Types::class)->flush();
        $this->assertSame(0, $type->task['done']);

        // До записей очередь не дошла, но сайт и форма уже видят число.
        $this->assertSame(200, Entry::query()->where('slug', 'b200')->sole()->field('price'));
        $entry = Entry::query()->where('slug', 'b240')->sole();
        $this->assertNull($entry->field('price'));
        $entry->update(['title' => 'Изменена посередине']);
        $this->assertSame('много', Entry::query()->where('slug', 'b240')->sole()->data['price_old']);

        // Пока записи не готовы, менять поля нельзя, а название можно.
        $type->update(['title' => 'Дома и квартиры']);

        try {
            $type->update(['fields' => []]);
            $this->fail('Поля изменились посреди работы');
        } catch (InvalidSchema $e) {
            $this->assertStringContainsString('ещё обновляются', $e->getMessage());
        }

        // Обрыв: следующий запрос продолжает с того же места.
        $this->app->instance(SchemaTask::class, $task);
        $this->assertFalse($task->run($type->refresh(), 0));
        $this->assertSame(100, $type->task['done']);
        $task->runPending();
        $this->assertNull($type->refresh()->task);
        $this->assertSame(249, cms_entries('flat')->where('price', '>', 0)->count());
        $this->assertEquals(200, json_decode(DB::table('content_entries')->where('slug', 'b200')->value('data'), true)['price']);
        $this->assertSame(1, app(SchemaTask::class)->count($type, 'price_old')['filled']);
    }

    public function test_other_safe_changes_of_kind(): void
    {
        $field = fn (string $type, array $settings = []) => Field::fromArray(['key' => 'a', 'label' => 'A', 'type' => $type, 'settings' => $settings]);
        $convert = fn (mixed $value, Field $from, Field $to) => $to->kind()->convertFrom($value, $from, $to);
        $cities = ['options' => [['value' => 'samarkand', 'label' => 'Самарканд']]];

        $this->assertSame('<p>a &lt;b&gt;<br />'."\n".'c</p><p>d</p>', $convert("a <b>\nc\n\nd", $field('textarea'), $field('html')));
        $this->assertSame('samarkand', $convert(' самарканд ', $field('text'), $field('select', $cities)));
        $this->assertNull($convert('Бухара', $field('text'), $field('select', $cities)));
        $this->assertSame('Самарканд', $convert('samarkand', $field('select', $cities), $field('text')));
        $this->assertSame('2026-12-31', $convert('31.12.2026', $field('text'), $field('date')));
        $this->assertNull($convert('31.02.2026', $field('text'), $field('date')));
        $this->assertNull($convert('31.12.2026 15:30', $field('text'), $field('date')));
        $this->assertSame([5], $convert(5, $field('image'), $field('images')));
        $this->assertSame(5, $convert([5], $field('images'), $field('image')));
        $this->assertNull($convert([5, 6], $field('images'), $field('image')));
        $this->assertNull($convert(str_repeat('я', 300), $field('textarea'), $field('text')));

        $type = $this->type([['key' => 'body', 'type' => 'html', 'label' => 'Описание']]);
        $this->expectExceptionMessage('нельзя превратить');
        app(SchemaTask::class)->convert($type, 'body', 'number');
    }

    public function test_key_of_a_hidden_field_is_not_reused_by_another_kind(): void
    {
        $type = $this->type([['key' => 'price', 'type' => 'number', 'label' => 'Цена'], ['key' => 'rooms', 'type' => 'repeater', 'label' => 'Комнаты', 'settings' => ['fields' => [
            ['key' => 'name', 'type' => 'text', 'label' => 'Имя'], ['key' => 'area', 'type' => 'number', 'label' => 'Метраж'],
        ]]]]);
        $entry = $this->entry(['price' => 5, 'rooms' => [['name' => 'Зал', 'area' => 20]]]);
        $rooms = $type->fields[1];
        $task = app(SchemaTask::class);

        $rooms['settings']['fields'] = [$rooms['settings']['fields'][0]];
        $type->update(['fields' => [$rooms]]);
        $this->assertSame(['rooms.area' => 'Комнаты → Метраж', 'price' => 'Цена'], $task->hidden($type));

        try {
            $type->update(['fields' => [['key' => 'price', 'type' => 'text', 'label' => 'Новая цена']]]);
            $this->fail('Ключ скрытого поля занят, а тип сохранился');
        } catch (InvalidSchema $e) {
            $this->assertStringContainsString('занят полем «Цена»', $e->getMessage());
        }

        // Вернуть можно вместе с данными, удалить насовсем только отдельной кнопкой.
        $task->restore($type->refresh(), 'price');
        $this->assertSame(5, Entry::query()->sole()->field('price'));
        $this->assertSame(1, $task->count($type, 'rooms.area')['filled']);
        $task->clear($type, 'rooms.area');
        $this->assertSame(['name' => 'Зал'], Arr::except(Entry::query()->sole()->data['rooms'][0], '_id'));
        $this->assertSame([], $task->hidden($type));
        $this->assertCount(1, $type->allFields()['rooms']->setting('fields'));
    }

    public function test_text_of_a_hidden_field_leaves_the_search(): void
    {
        $type = $this->type([['key' => 'note', 'type' => 'text', 'label' => 'Заметка']]);
        $this->entry(['note' => 'только для своих']);
        $this->assertSame('только для своих', Entry::query()->sole()->search_text);

        $type->update(['fields' => []]);
        $this->assertNull(Entry::query()->sole()->search_text);
        $this->assertSame('только для своих', Entry::query()->sole()->data['note']);
    }

    public function test_type_is_moved_to_another_site(): void
    {
        $type = $this->type([
            ['key' => 'price', 'type' => 'number', 'label' => 'Цена', 'required' => true, 'filter' => true, 'settings' => ['unit' => '$']],
            ['key' => 'old', 'type' => 'text', 'label' => 'Старое', 'removed' => true],
            ['key' => 'rooms', 'type' => 'repeater', 'label' => 'Комнаты', 'settings' => ['fields' => [['key' => 'kind', 'type' => 'select', 'label' => 'Вид', 'settings' => ['options' => [['value' => 'hall', 'label' => 'Зал']]]]]]],
        ]);
        $transfer = app(TypeTransfer::class);
        $json = $transfer->export($type);
        $fields = $type->activeFields();
        $this->assertStringNotContainsString('Старое', $json);
        $this->assertStringContainsString('"title": "Квартиры"', $json);

        $type->delete();
        $plan = $transfer->plan($transfer->read($json));
        $this->assertNull($plan['type']);
        $this->assertSame('Новый тип «Квартиры» с адресом /flats.', $plan['lines'][0]);
        $this->assertDatabaseCount('content_types', 0);

        $copy = $transfer->apply($transfer->read($json));
        $this->assertEquals($fields, $copy->allFields());
    }

    public function test_import_over_an_existing_type_shows_the_difference_and_loses_nothing(): void
    {
        $this->type([
            ['key' => 'price', 'type' => 'number', 'label' => 'Цена'],
            ['key' => 'city', 'type' => 'select', 'label' => 'Город', 'settings' => ['options' => [['value' => 'bukhara', 'label' => 'Бухара']]]],
            ['key' => 'own', 'type' => 'text', 'label' => 'Своё'],
        ]);
        $this->entry(['price' => 5, 'city' => 'bukhara', 'own' => 'x']);
        $transfer = app(TypeTransfer::class);
        $data = $transfer->read($this->typeJson(['key' => 'flat', 'slug' => 'other', 'title' => 'Жильё', 'singular' => 'Квартира'], [
            ['key' => 'price', 'type' => 'number', 'label' => 'Стоимость'],
            ['key' => 'city', 'type' => 'select', 'label' => 'Город', 'settings' => ['options' => [['value' => 'samarkand', 'label' => 'Самарканд']]]],
            ['key' => 'house', 'type' => 'relation', 'label' => 'Дом', 'settings' => ['target' => 'entry:house']],
        ]));

        $this->assertSame([
            'Тип «Квартиры» уже есть. Его адрес останется /flats.', 'Изменится: Название.', 'Поле изменится: Стоимость.', 'Поле изменится: Город.',
            'Новое поле: Дом (Связь с другой записью).', 'Поле «Дом» связано с «entry:house», а этого на сайте пока нет.', 'Поля, которых нет в файле, останутся как есть: Своё.',
        ], $transfer->plan($data)['lines']);

        $type = $transfer->apply($data);
        $this->assertSame(['flats', 'Жильё'], [$type->slug, $type->title]);
        $this->assertSame(['price', 'city', 'own', 'house'], array_keys($type->activeFields()));
        $entry = Entry::query()->sole();
        $this->assertSame([5, 'Бухара', 'x'], [$entry->field('price'), $entry->field('city'), $entry->field('own')]);

        $this->expectExceptionMessage('другого вида');
        $transfer->plan($transfer->read($this->typeJson(['key' => 'flat'], [['key' => 'own', 'type' => 'number', 'label' => 'Своё']])));
    }

    public function test_dangerous_and_broken_files_are_refused(): void
    {
        $field = ['key' => 'a', 'label' => 'A'];
        $deep = array_reduce(range(1, 20), fn ($inner) => ['x' => $inner], 1);
        $files = [
            'имя класса вместо вида' => $this->typeJson([], [$field + ['type' => User::class]]),
            'имя класса вида из модуля' => $this->typeJson([], [$field + ['type' => TextField::class]]),
            'имя класса с косыми чертами' => $this->typeJson([], [$field + ['type' => 'Modules/Content/Fields/TextField']]),
            'вид не строка' => $this->typeJson([], [$field + ['type' => ['text']]]),
            'класс в настройках' => $this->typeJson([], [$field + ['type' => 'text', 'settings' => ['class' => User::class]]]),
            'класс в поле' => $this->typeJson([], [$field + ['type' => 'text', 'component' => User::class]]),
            'класс в поле повторителя' => $this->typeJson([], [$field + ['type' => 'repeater', 'settings' => ['fields' => [$field + ['type' => User::class]]]]]),
            'повторитель в повторителе' => $this->typeJson([], [$field + ['type' => 'repeater', 'settings' => ['fields' => [$field + ['type' => 'repeater', 'settings' => ['fields' => [$field + ['type' => 'text']]]]]]]]),
            'класс вместо цели связи' => $this->typeJson([], [$field + ['type' => 'relation', 'settings' => ['target' => User::class]]]),
            'лишний ключ типа' => $this->typeJson(['module' => 'blog']),
            'чужой значок' => $this->typeJson(['icon' => '../../x']),
            'адрес с путём' => $this->typeJson(['slug' => '../admin']),
            'занятый адрес' => $this->typeJson(['slug' => 'admin']),
            'поля не списком' => $this->typeJson(['fields' => ['a' => $field + ['type' => 'text']]]),
            'слишком много полей' => $this->typeJson(['fields' => array_map(fn (int $n) => ['key' => 'f'.$n, 'type' => 'text', 'label' => 'F'], range(1, 101))]),
            'слишком глубоко' => $this->typeJson(['fields' => [$field + ['type' => 'text', 'settings' => $deep]]]),
            'слишком большой' => $this->typeJson(['title' => str_repeat('a', 300 * 1024)]),
            'другой формат' => $this->typeJson(['format' => 'x']),
            'новая версия' => $this->typeJson(['version' => 2]),
            'не JSON' => '<?php echo 1;',
            'не объект' => '"text"',
        ];
        $transfer = app(TypeTransfer::class);

        foreach ($files as $name => $json) {
            try {
                $transfer->apply($transfer->read($json));
                $this->fail('Файл принят: '.$name);
            } catch (InvalidSchema $e) {
                $this->assertNotSame('', $e->getMessage());
            }
        }

        $this->assertDatabaseCount('content_types', 0);
        $this->assertSame('house', $transfer->apply($transfer->read($this->typeJson()))->key);
    }

    public function test_module_brings_its_types(): void
    {
        $path = base_path('modules/blog/content-types');
        File::ensureDirectoryExists($path);
        $sync = function (string $version): void {
            app(Settings::class)->set(['content.module_types' => $version]);
            app(ModuleTypes::class)->sync();
        };

        try {
            File::put($path.'/house.json', $this->typeJson());
            File::put($path.'/broken.json', '{');
            Exceptions::fake();
            $sync('1');
            Exceptions::assertReported(InvalidSchema::class);
            $type = ContentType::query()->sole();
            $this->assertSame(['house', 'blog'], [$type->key, $type->module]);

            // Владелец переименовал поле, скрыл его и добавил своё. Новая версия модуля добавляет только новое.
            $type->update(['fields' => [['key' => 'mine', 'type' => 'text', 'label' => 'Моё']]]);
            File::put($path.'/house.json', $this->typeJson([], [['key' => 'price', 'type' => 'number', 'label' => 'Новая цена'], ['key' => 'floor', 'type' => 'number', 'label' => 'Этаж']]));
            $sync('2');
            $type->refresh();
            $this->assertSame(['mine', 'floor'], array_keys($type->activeFields()));
            $this->assertSame('Цена', $type->allFields()['price']->label);

            $this->assertStringContainsString('Сначала выключите модуль', (string) $type->deletionProblem());

            // Свой тип с тем же ключом модуль не трогает.
            DB::table('content_types')->update(['module' => null, 'title' => 'Мой тип']);
            $sync('3');
            $this->assertSame('Мой тип', ContentType::query()->sole()->title);
        } finally {
            File::deleteDirectory($path);
        }
    }

    public function test_type_is_changed_and_imported_in_admin(): void
    {
        $this->actingAs($this->admin());
        $type = $this->type([['key' => 'city', 'type' => 'text', 'label' => 'Город'], ['key' => 'old', 'type' => 'number', 'label' => 'Старое', 'removed' => true]]);
        $this->entry(['city' => 'Самарканд'], ['slug' => 'a']);
        $this->entry(['city' => 'Бухара'], ['slug' => 'b']);

        $page = Livewire::test(EditContentType::class, ['record' => $type->id])
            ->mountAction('convert')
            ->set('mountedActions.0.data.field', 'city')
            ->set('mountedActions.0.data.kind', 'select')
            ->assertMountedActionModalSee('Заполненных значений: 2, превратятся: 2.');
        $this->assertSame(['Самарканд', 'Бухара'], array_column($page->get('mountedActions.0.data.settings.options'), 'label'));
        $page->callMountedAction()->assertHasNoFormErrors()->assertRedirect();
        $this->assertSame('select', $type->refresh()->allFields()['city']->type);
        $this->assertSame('Самарканд', Entry::query()->where('slug', 'a')->sole()->field('city'));

        Livewire::test(EditContentType::class, ['record' => $type->id])->callAction('clear', ['field' => 'old'])->assertHasNoFormErrors();
        $this->assertArrayNotHasKey('old', $type->refresh()->allFields());

        $response = Livewire::test(EditContentType::class, ['record' => $type->id])->callAction('export');
        $response->assertFileDownloaded('flat.json', app(TypeTransfer::class)->export($type));

        Livewire::test(ListContentTypes::class)
            ->mountAction('import')
            ->set('mountedActions.0.data.file', [UploadedFile::fake()->createWithContent('house.json', $this->typeJson())])
            ->assertMountedActionModalSee('Новый тип «Дома» с адресом /houses.')
            ->callMountedAction()
            ->assertHasNoFormErrors()
            ->assertRedirect();
        $this->assertSame('houses', ContentType::query()->where('key', 'house')->sole()->slug);

        Livewire::test(ListContentTypes::class)
            ->mountAction('import')
            ->set('mountedActions.0.data.file', [UploadedFile::fake()->createWithContent('bad.json', $this->typeJson([], [['key' => 'a', 'label' => 'A', 'type' => User::class]]))])
            ->assertMountedActionModalSee('неизвестный вид поля')
            ->callMountedAction()
            ->assertNotified('Тип не импортирован');
        $this->assertSame(2, ContentType::query()->count());
    }

    /** Пример из docs/content-types.md: файл импортируют как есть, и всё остальное работает само. */
    public function test_apartments_example_works_everywhere_on_the_site(): void
    {
        $transfer = app(TypeTransfer::class);
        $type = $transfer->apply($transfer->read((string) file_get_contents(base_path('docs/examples/apartments.json'))));
        $photo = $this->image('park.jpg', 'image/jpeg');
        $flat = fn (string $title, array $attributes = [], array $data = []) => Entry::query()->create($attributes + [
            'type' => 'apartments', 'title' => $title, 'slug' => Str::slug($title), 'status' => 'published', 'published_at' => now()->subDay(),
            'data' => $data + ['photo' => $photo->id, 'price' => 52000, 'floor' => 4, 'district' => 'yunusabad', 'about' => '<p>Окна во двор & тишина</p><script>alert(1)</script>'],
        ]);
        $flat('Two rooms');
        $flat('Hidden flat', ['status' => 'draft']);
        $flat('Future flat', ['published_at' => now()->addDay()]);
        $flat('Old flat', ['published_at' => now()->subYear()], ['price' => 30000, 'about' => null]);

        // Список, главная и сама запись.
        foreach (['/apartments', '/'] as $address) {
            $this->get($address)->assertOk()->assertSee('Two rooms')->assertSee($photo->url())->assertSee("52\u{A0}000\u{A0}USD")->assertSee('District: Yunusabad')
                ->assertSee('Окна во двор &amp; тишина', false)->assertDontSee('Floor')->assertDontSee('Hidden flat')->assertDontSee('Future flat');
        }

        $this->get('/apartments/two-rooms')->assertOk()->assertDontSee('alert(1)')
            ->assertSee('<meta property="og:image" content="'.url($photo->url()).'">', false)
            ->assertSee('<meta property="og:type" content="article">', false)
            ->assertSee('<meta name="description" content="Окна во двор &amp; тишина">', false)
            ->assertSee('<link rel="canonical" href="'.url('/apartments/two-rooms').'">', false);

        $this->get('/sitemap.xml')->assertOk()->assertSee('<loc>'.url('/apartments').'</loc>', false)->assertSee(url('/apartments/two-rooms'))
            ->assertDontSee('hidden-flat')->assertDontSee('future-flat');
        $this->get('/search?q='.urlencode('ТИШИНА'))->assertOk()->assertSee('Two rooms')->assertDontSee('Hidden flat')->assertDontSee('Future flat')->assertDontSee('Old flat');
        $this->get('/search?q=yunusabad')->assertSee('Two rooms')->assertSee('Old flat');
        $this->assertSame(['Old flat', 'Two rooms'], cms_entries('apartments')->where('district', 'Yunusabad')->orderBy('price')->get()->pluck('title')->all());

        $type->update(['home_count' => 0, 'has_archive' => false]);
        $this->get('/')->assertOk()->assertDontSee('Two rooms');
        $this->get('/apartments')->assertNotFound();
        $this->get('/sitemap.xml')->assertDontSee('<loc>'.url('/apartments').'</loc>', false)->assertSee(url('/apartments/two-rooms'));
        // У типа без списка на сайте никто не ссылается на список.
        $this->get('/apartments/two-rooms')->assertOk()->assertDontSee('href="'.url('/apartments').'"', false);
    }

    public function test_relation_to_a_draft_is_not_found_by_search(): void
    {
        $this->type([['key' => 'page', 'type' => 'relation', 'label' => 'Условия', 'list' => true, 'settings' => ['target' => 'page']]], ['home_count' => 3]);
        $page = Page::query()->create(['title' => 'Секретные условия', 'slug' => 'secret', 'status' => 'draft']);
        $this->entry(['page' => $page->id]);

        $this->get('/search?q='.urlencode('секретные'))->assertOk()->assertDontSee('Секретные условия</a>', false)->assertDontSee('/flats/');
        $this->get('/')->assertOk()->assertSee('/flats/dvushka')->assertDontSee('Секретные');
        $this->get('/flats')->assertOk()->assertDontSee('Секретные');
    }
}
