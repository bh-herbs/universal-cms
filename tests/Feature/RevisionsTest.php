<?php

namespace Tests\Feature;

use App\Cms\Content\TextDiff;
use App\Filament\Pages\SiteSettings;
use App\Models\Revision;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Modules\Blog\Filament\Resources\Posts\Pages\PostHistory;
use Modules\Blog\Models\Category;
use Modules\Blog\Models\Post;
use Modules\Content\Filament\Resources\Entries\EntryResource;
use Modules\Content\Filament\Resources\Entries\Pages\EntryHistory;
use Modules\Content\Models\ContentType;
use Modules\Content\Models\Entry;
use Modules\Content\SchemaTask;
use Modules\Content\TypeSchema;
use Modules\Pages\Filament\Resources\Pages\Pages\EditPage;
use Modules\Pages\Filament\Resources\Pages\Pages\PageHistory;
use Modules\Pages\Models\Page;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\OpensContentSections;
use Tests\TestCase;

class RevisionsTest extends TestCase
{
    use OpensContentSections, RefreshDatabase;

    protected array $modules = ['pages', 'blog', 'content', 'search', 'seo'];

    protected function page(array $attributes = []): Page
    {
        return Page::query()->create($attributes + ['title' => 'О нас', 'slug' => 'about', 'body' => '<p>Строим дома</p>', 'status' => 'published']);
    }

    protected function flat(array $data): Entry
    {
        ContentType::query()->create(app(TypeSchema::class)->check(['key' => 'flat', 'slug' => 'flats', 'title' => 'Квартиры', 'singular' => 'Квартира', 'fields' => [
            ['key' => 'price', 'type' => 'number', 'label' => 'Цена'],
            ['key' => 'note', 'type' => 'text', 'label' => 'Примечание'],
            ['key' => 'about', 'type' => 'html', 'label' => 'Описание'],
            ['key' => 'balcony', 'type' => 'toggle', 'label' => 'Балкон'],
            ['key' => 'rooms', 'type' => 'repeater', 'label' => 'Комнаты', 'settings' => ['fields' => [['key' => 'name', 'type' => 'text', 'label' => 'Название']]]],
        ]]));

        return Entry::query()->create(['type' => 'flat', 'title' => 'Двушка', 'slug' => 'dvushka', 'status' => 'published', 'data' => $data])->refresh();
    }

    public function test_every_change_leaves_a_version(): void
    {
        $this->actingAs($admin = $this->admin());
        $page = $this->page();
        $page->update(['title' => 'О компании']);
        $page->refresh()->save();
        $page->update(['title' => 'О компании']);

        [$new, $old] = $page->versions()->get()->all();
        $this->assertSame(2, $page->versions()->count());
        $this->assertSame(['created', 'saved'], [$old->reason, $new->reason]);
        $this->assertSame(['title'], $new->changed);
        $this->assertSame('О нас', $old->data['title']);
        $this->assertSame([$admin->id, $admin->name], [$new->user_id, $new->user_name]);
    }

    /** На сайте, который обновили, у страниц ещё нет истории. */
    public function test_first_change_keeps_what_was_there_before(): void
    {
        $page = $this->page();
        Revision::query()->delete();
        $page->refresh()->update(['body' => '<p>Новый текст</p>']);

        $versions = $page->versions()->get();
        $this->assertSame(['saved', 'before'], $versions->pluck('reason')->all());
        $this->assertSame('<p>Строим дома</p>', $versions[1]->data['body']);
        $this->assertNull($versions[1]->user_name);
    }

    public function test_only_the_last_versions_are_kept(): void
    {
        $this->setting(['revisions_limit' => 3]);
        $page = $this->page();
        $other = $this->page(['title' => 'Другая', 'slug' => 'other']);

        foreach (range(1, 6) as $number) {
            $page->update(['title' => 'Версия '.$number]);
        }

        $this->assertSame(['Версия 6', 'Версия 5', 'Версия 4'], $page->versions()->get()->map(fn (Revision $revision) => $revision->data['title'])->all());
        $this->assertSame(1, $other->versions()->count());

        $page->delete();
        $this->assertSame(1, Revision::query()->count());
    }

    public function test_restore_returns_the_content_and_can_be_undone(): void
    {
        $page = $this->page();
        $page->update(['title' => 'Новое', 'body' => '<p>Новое</p>', 'status' => 'draft']);
        $page->restoreRevision($page->versions()->get()->last());

        $page->refresh();
        $this->assertSame(['О нас', '<p>Строим дома</p>'], [$page->title, $page->body]);
        // Откат не публикует и не снимает с сайта.
        $this->assertSame('draft', $page->status);
        $this->assertSame('restored', $page->versions()->first()->reason);

        $page->restoreRevision($page->versions()->get()[1]);
        $this->assertSame('Новое', $page->refresh()->title);
    }

    public function test_restore_does_not_take_an_address_of_another_page(): void
    {
        $page = $this->page();
        $page->update(['slug' => 'company', 'title' => 'Компания']);
        $this->page(['title' => 'Занял', 'slug' => 'about']);

        $this->assertSame([__('pages::pages.slug')], $page->restoreRevision($page->versions()->get()->last()));
        $this->assertSame(['О нас', 'company'], [$page->refresh()->title, $page->slug]);
    }

    public function test_translation_has_its_own_history(): void
    {
        $this->setting(['locale' => 'ru', 'languages' => ['uz']]);
        $page = $this->page();
        $page->translate('uz', ['title' => 'Biz', 'slug' => 'biz', 'body' => '<p>Uylar</p>']);
        $page->translate('uz', ['title' => 'Biz haqimizda', 'slug' => 'biz-haqimizda', 'body' => '<p>Uylar quramiz</p>']);

        $this->assertSame(1, $page->versions()->count());
        $this->assertSame(2, $page->versions('uz')->count());
        $page->restoreRevision($page->versions('uz')->get()->last());
        $this->get('/uz/biz')->assertOk()->assertSee('Uylar')->assertDontSee('quramiz');
        $this->assertSame('О нас', $page->refresh()->title);

        // Удалённый перевод можно вернуть из истории: сначала черновиком.
        $page->deleteTranslation('uz');
        $page->restoreRevision($page->versions('uz')->first());
        $this->assertSame('draft', $page->refresh()->translation('uz')->status);
    }

    public function test_history_page_shows_changes_and_restores(): void
    {
        $page = $this->page(['body' => '<p>Строим дома из кирпича</p><p>Второй абзац</p>']);
        $page->update(['title' => 'О компании', 'body' => '<p>Строим дома из дерева</p><p>Второй абзац</p>']);
        [$new, $old] = $page->versions()->pluck('id')->all();

        Livewire::actingAs($this->admin())->test(EditPage::class, ['record' => $page->id])->assertActionVisible('history');
        $history = Livewire::test(PageHistory::class, ['record' => $page->id])
            ->assertSuccessful()->assertSee('Изменено')->assertSee('Заголовок')
            ->call('compare', $new)
            ->assertSeeHtml("<del>кирпича\n</del>")->assertSeeHtml("<ins>дерева\n</ins>")->assertSee('Второй абзац')
            ->assertSeeHtml('<del>нас</del>');

        // Наоборот: старая версия стала "новой".
        $history->set('oldId', (string) $new)->set('newId', (string) $old)->assertSeeHtml("<ins>кирпича\n</ins>");
        $history->callAction('restore', arguments: ['revision' => $old])->assertNotified('Версия возвращена');
        $this->assertSame('О нас', $page->refresh()->title);
    }

    public function test_history_never_shows_html_or_foreign_versions(): void
    {
        $page = $this->page(['title' => 'Один']);
        $page->update(['title' => '<script>alert(1)</script>']);
        $other = $this->page(['title' => 'Чужая тайна', 'slug' => 'secret']);
        $other->update(['title' => 'Чужая']);

        $history = Livewire::actingAs($this->admin())->test(PageHistory::class, ['record' => $page->id])
            ->call('compare', $page->versions()->value('id'))->assertDontSeeHtml('<script>alert(1)</script>')->assertSee('<script>alert(1)</script>');
        $history->call('compare', $other->versions()->value('id'))->assertDontSee('Чужая');
        $this->actingAs($this->userWithPermissions(['admin.access', 'blog.manage']))->get("/admin/pages/{$page->id}/history")->assertForbidden();
        $this->actingAs($this->admin())->get("/admin/pages/{$page->id}/history")->assertOk();
        $this->get("/admin/pages/{$page->id}/history/xx")->assertNotFound();
    }

    public function test_formatting_change_is_named(): void
    {
        $page = $this->page();
        $page->update(['body' => '<p><strong>Строим</strong> дома</p>']);

        Livewire::actingAs($this->admin())->test(PageHistory::class, ['record' => $page->id])->call('compare', $page->versions()->value('id'))->assertSee('Изменились оформление');
    }

    public function test_post_history_names_the_category_and_the_date(): void
    {
        $news = Category::query()->create(['name' => 'Новости', 'slug' => 'news']);
        $post = Post::query()->create(['title' => 'Дом', 'slug' => 'dom', 'status' => 'published', 'published_at' => '2026-03-05 10:00:00']);
        $post->refresh()->update(['category_id' => $news->id, 'published_at' => '2026-04-06 11:30:00']);
        $this->assertEqualsCanonicalizing(['category_id', 'published_at'], $post->versions()->first()->changed);

        Livewire::actingAs($this->admin())->test(PostHistory::class, ['record' => $post->id])->call('compare', $post->versions()->value('id'))
            ->assertSeeHtml('<ins>Новости</ins>')->assertSee('11:30');
    }

    public function test_entry_history_compares_its_fields(): void
    {
        $entry = $this->flat(['price' => 500, 'note' => 'Угловая', 'about' => '<p>Тихий двор</p>', 'rooms' => [['name' => 'Кухня'], ['name' => 'Спальня']]]);
        $data = $entry->data;
        $data['price'] = 700;
        $data['balcony'] = true;
        $data['rooms'][1]['name'] = 'Гостиная';
        $entry->update(['data' => $data]);
        $this->assertEqualsCanonicalizing(['data.price', 'data.balcony', 'data.rooms'], $entry->versions()->first()->changed);

        $this->openSections('flat');
        $this->actingAs($this->userWithPermissions(['admin.access', 'entries.flat.manage']));
        $this->get("/admin/entries/flat/{$entry->id}/history")->assertOk()->assertSee('Цена, ');
        EntryResource::withConfiguration('flat', function () use ($entry): void {
            Livewire::test(EntryHistory::class, ['record' => $entry->id])->call('compare', $entry->versions()->value('id'))
                ->assertSeeHtml('<del>500</del>')->assertSeeHtml('<ins>700</ins>')->assertSee('Балкон')->assertSee('2. Название:')->assertSeeHtml('<ins>Гостиная</ins>');
        });

        $entry->restoreRevision($entry->versions()->get()->last());
        $entry->refresh();
        $this->assertSame([500, false], [$entry->data['price'], $entry->data['balcony']]);
        $this->assertSame(500, (int) DB::table('content_entries')->value('data->price'));
    }

    /** Тип с тех пор изменился: возвращаем то, что можно, и говорим об остальном. */
    public function test_restore_after_the_type_has_changed(): void
    {
        $entry = $this->flat(['price' => 500, 'note' => '15']);
        $entry->update(['title' => 'Другое', 'data' => ['price' => 700, 'note' => '16']]);
        $type = ContentType::query()->sole();
        app(SchemaTask::class)->convert($type, 'note', 'number');
        $type->refresh()->update(['fields' => app(TypeSchema::class)->check(['fields' => [...$type->fields, ['key' => 'floor', 'type' => 'number', 'label' => 'Этаж']]] + $type->only('key', 'slug', 'title', 'singular'))['fields']]);
        $entry = Entry::query()->sole();
        $entry->update(['data' => ['floor' => 5] + $entry->data]);

        $this->assertSame(['Примечание'], $entry->restoreRevision($entry->versions()->get()->last()));
        $entry->refresh();
        $this->assertSame(['Двушка', 500, 16, 5], [$entry->title, $entry->data['price'], $entry->data['note'], $entry->data['floor']]);
    }

    public function test_limit_is_a_setting(): void
    {
        $this->setting(['site_name' => 'Сайт', 'locale' => 'ru']);
        $this->assertSame(50, Revision::limit());
        Livewire::actingAs($this->admin())->test(SiteSettings::class)->set('data.revisions_limit', 0)->call('save')->assertHasErrors('data.revisions_limit')
            ->set('data.revisions_limit', 5)->call('save')->assertHasNoErrors();
        $this->assertSame(5, Revision::limit());
    }

    public static function texts(): array
    {
        return [
            'слово' => ['один два три', 'один пять три', '=один |-два |+пять |=три'],
            'вставка' => ['один', "один\nдва", '-один|+one'],
            'пусто' => ['', 'новое', '+новое'],
            'удалено' => ['старое', '', '-старое'],
            'абзац' => ["а\nб\nв", "а\nв", "=а\n|-б\n|=в"],
        ];
    }

    #[DataProvider('texts')]
    public function test_texts_are_compared(string $old, string $new, string $expected): void
    {
        $parts = TextDiff::compare($old, $new);
        // Из кусков всегда собираются оба текста целиком.
        $this->assertSame($old, implode('', array_map(fn (array $part) => $part[0] === '+' ? '' : $part[1], $parts)));
        $this->assertSame($new, implode('', array_map(fn (array $part) => $part[0] === '-' ? '' : $part[1], $parts)));

        if (! str_contains($expected, 'one')) {
            $this->assertSame($expected, implode('|', array_map(implode(...), $parts)));
        }
    }

    public function test_long_texts_are_compared_within_limits(): void
    {
        $words = fn (int $seed) => implode(' ', array_map(fn (int $i) => 'слово'.($i * $seed % 7919), range(1, 20000)));
        $before = memory_get_usage();
        memory_reset_peak_usage();
        $started = microtime(true);
        $this->assertNotEmpty(TextDiff::compare($words(3), $words(5)));
        $this->assertNotEmpty(TextDiff::compare(str_replace(' ', "\n", $words(3)), str_replace(' ', "\n", $words(5))));
        $this->assertLessThan(3, microtime(true) - $started);
        $this->assertLessThan(48 * 1024 * 1024, memory_get_peak_usage() - $before);
    }
}
