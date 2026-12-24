<?php

namespace Tests\Feature;

use App\Cms\Content\DraftProblem;
use App\Cms\Content\ScheduledPublisher;
use App\Models\Revision;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Modules\Blog\Models\Post;
use Modules\Content\Models\ContentType;
use Modules\Content\Models\Entry;
use Modules\Content\SchemaTask;
use Modules\Content\TypeSchema;
use Modules\Pages\Filament\Resources\Pages\Pages\EditPage;
use Modules\Pages\Filament\Resources\Pages\Pages\TranslateSitePage;
use Modules\Pages\Models\Page;
use Tests\TestCase;

/** Черновик рядом с опубликованной версией и публикация по времени. */
class DraftsTest extends TestCase
{
    use RefreshDatabase;

    protected array $modules = ['pages', 'blog', 'content', 'search', 'seo'];

    protected function page(array $attributes = []): Page
    {
        return Page::query()->create($attributes + ['title' => 'О нас', 'slug' => 'about', 'body' => '<p>Старый текст</p>', 'status' => 'published'])->refresh();
    }

    public function test_draft_is_not_visible_until_published(): void
    {
        $page = $this->page();
        $draft = $page->saveDraft(['title' => 'Новое', 'body' => '<p>Новый текст</p><script>alert(1)</script>', 'slug' => 'new', 'status' => 'draft']);
        $page->saveDraft(['title' => 'Новое имя', 'body' => '<p>Новый текст</p>', 'slug' => 'new']);

        $this->assertSame(1, Revision::query()->drafts()->count());
        $this->assertStringNotContainsString('script', $draft->data['body']);
        $this->get('/about')->assertOk()->assertSee('Старый текст')->assertDontSee('Новый текст');
        $this->get('/new')->assertNotFound();
        $this->get('/sitemap.xml')->assertDontSee('/new');
        $this->get('/search?q=новый')->assertDontSee('Новое имя');
        $this->assertSame(1, $page->versions()->count());

        $this->assertTrue($page->publishDraft($draft));
        $this->get('/new')->assertOk()->assertSee('Новый текст')->assertSee('Новое имя');
        $this->assertSame('published', $page->versions()->first()->reason);
        $this->assertNull($page->draft());
        // Второй запрос опоздал.
        $this->assertFalse($page->publishDraft($draft));
    }

    public function test_draft_is_written_in_the_admin_panel(): void
    {
        $page = $this->page();
        $this->actingAs($this->admin());
        Livewire::test(EditPage::class, ['record' => $page->id])
            ->assertActionDoesNotExist('openDraft')
            ->set('data.title', 'Черновой заголовок')
            ->callAction('saveDraft')->assertHasNoErrors()->assertRedirect("/admin/pages/{$page->id}/edit?draft=1");
        $this->assertSame('О нас', $page->refresh()->title);

        // Обычная страница показывает то, что на сайте, и говорит о черновике.
        Livewire::test(EditPage::class, ['record' => $page->id])->assertSet('data.title', 'О нас')->assertActionVisible('openDraft')->assertActionHidden('saveDraft')->assertSee('Есть черновик');
        $draft = Livewire::withQueryParams(['draft' => 1])->test(EditPage::class, ['record' => $page->id])
            ->assertSet('draft', true)->assertSet('data.title', 'Черновой заголовок')->assertSee('Вы правите черновик')->assertFormFieldHidden('status')
            ->set('data.title', 'Готовый заголовок')->call('save')->assertHasNoErrors();
        $this->assertSame('О нас', $page->refresh()->title);
        $this->assertSame('Готовый заголовок', $page->draft()->data['title']);

        // Публикация берёт то, что сейчас в форме.
        $draft->set('data.title', 'Последний заголовок')->callAction('publish')->assertRedirect("/admin/pages/{$page->id}/edit");
        $this->assertSame('Последний заголовок', $page->refresh()->title);
    }

    public function test_wrong_form_does_not_become_a_draft(): void
    {
        $page = $this->page();
        Livewire::actingAs($this->admin())->test(EditPage::class, ['record' => $page->id])->set('data.title', '')->callAction('saveDraft')->assertHasErrors('data.title')->assertSet('draft', false);
        $this->assertNull($page->draft());
        // И после ошибки обычное сохранение остаётся обычным.
        Livewire::test(EditPage::class, ['record' => $page->id])->set('data.title', '')->callAction('saveDraft')->set('data.title', 'Сразу')->call('save')->assertHasNoErrors();
        $this->assertSame('Сразу', $page->refresh()->title);
    }

    public function test_draft_can_be_deleted_and_warns_about_newer_version(): void
    {
        $page = $this->page();
        $page->saveDraft(['title' => 'Черновик']);
        $page->update(['title' => 'Поправили на сайте']);

        Livewire::actingAs($this->admin())->withQueryParams(['draft' => 1])->test(EditPage::class, ['record' => $page->id])
            ->assertSee('опубликованная версия изменилась')->callAction('discard');
        $this->assertNull($page->draft());
        $this->assertSame('Поправили на сайте', $page->refresh()->title);
        // Черновика больше нет: адрес с ?draft=1 открывает опубликованное.
        Livewire::withQueryParams(['draft' => 1])->test(EditPage::class, ['record' => $page->id])->assertSet('draft', false)->assertSet('data.title', 'Поправили на сайте');
    }

    public function test_preview_shows_the_draft_only_to_editors(): void
    {
        $page = $this->page();
        $draft = $page->saveDraft(['title' => 'Новое', 'body' => '<p>Новый текст</p>', 'slug' => 'new']);
        $url = route('content.preview', $draft);

        $this->get($url)->assertRedirect('/admin/login');
        $this->actingAs($this->userWithPermissions(['admin.access', 'blog.manage']))->get($url)->assertNotFound();
        $response = $this->actingAs($this->userWithPermissions(['admin.access', 'pages.manage']))->get($url)->assertOk()->assertSee('Новый текст')->assertHeader('X-Robots-Tag', 'noindex');
        $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
        $this->assertSame('О нас', $page->refresh()->title);
    }

    public function test_preview_of_a_translation_and_of_a_post_that_was_never_published(): void
    {
        $this->setting(['locale' => 'ru', 'languages' => ['uz']]);
        $page = $this->page();
        $draft = $page->saveDraft(['title' => 'Biz haqimizda', 'body' => '<p>Uylar</p>'], 'uz');
        $post = Post::query()->create(['title' => 'Пост', 'slug' => 'post', 'status' => 'draft']);

        $this->actingAs($this->admin());
        $this->get(route('content.preview', $draft))->assertOk()->assertSee('Biz haqimizda')->assertSee('Uylar')->assertSee('<html lang="uz"', false);
        $this->get(route('content.preview', $post->saveDraft(['title' => 'Пост 2'])))->assertOk()->assertSee('Пост 2');
        $this->assertSame('ru', app()->getLocale());
    }

    public function test_scheduled_draft_is_published_in_time(): void
    {
        $this->actingAs($author = $this->admin());
        $page = $this->page();
        Livewire::test(EditPage::class, ['record' => $page->id])->set('data.title', 'К празднику')->callAction('saveDraft');
        $open = fn () => Livewire::withQueryParams(['draft' => 1])->test(EditPage::class, ['record' => $page->id]);
        $open()->callAction('schedule', ['publish_at' => now()->subHour()->format('Y-m-d H:i:s')])->assertHasActionErrors(['publish_at']);
        $this->assertNull($page->draft()->publish_at);
        $open()->callAction('schedule', ['publish_at' => now()->addHour()->format('Y-m-d H:i:s')])->assertHasNoActionErrors();
        auth()->logout();

        $this->artisan('schedule:run')->assertSuccessful();
        $this->assertSame('О нас', $page->refresh()->title);

        $this->travel(61)->minutes();
        $this->artisan('schedule:run')->assertSuccessful();
        $this->assertSame('К празднику', $page->refresh()->title);
        // В истории остаётся тот, кто назначил публикацию.
        $this->assertSame($author->id, $page->versions()->first()->user_id);
    }

    public function test_without_cron_visits_publish(): void
    {
        $page = $this->page();
        $page->saveDraft(['title' => 'К празднику'])->update(['publish_at' => now()->addMinutes(5)]);
        $this->get('/about')->assertSee('О нас');

        $this->travel(6)->minutes();
        $this->get('/about');
        $this->get('/about')->assertSee('К празднику');
        // Не чаще раза в минуту.
        $page->saveDraft(['title' => 'Ещё'])->update(['publish_at' => now()->subMinute()]);
        $this->get('/about');
        $this->assertSame('К празднику', $page->refresh()->title);
        Cache::forget('cms.publish-checked');
        $this->get('/about');
        $this->assertSame('Ещё', $page->refresh()->title);
    }

    public function test_unpublished_page_can_be_scheduled(): void
    {
        $page = $this->page(['status' => 'draft']);
        Livewire::actingAs($this->admin())->test(EditPage::class, ['record' => $page->id])->assertActionHidden('saveDraft')
            ->callAction('schedule', ['publish_at' => now()->addHour()->format('Y-m-d H:i:s')])->assertHasNoActionErrors();
        $this->get('/about')->assertNotFound();
        $this->travel(2)->hours();
        app(ScheduledPublisher::class)->run();
        $this->get('/about')->assertOk();
    }

    public function test_problem_is_shown_and_not_repeated(): void
    {
        $page = $this->page();
        $page->saveDraft(['title' => 'Новое', 'slug' => 'taken'])->update(['publish_at' => now()->subMinute()]);
        $this->page(['title' => 'Другая', 'slug' => 'taken']);

        $this->assertSame(0, app(ScheduledPublisher::class)->run());
        $draft = $page->draft();
        $this->assertNull($draft->publish_at);
        $this->assertStringContainsString('taken', $draft->problem);
        $this->assertSame('О нас', $page->refresh()->title);
        Livewire::actingAs($this->admin())->test(EditPage::class, ['record' => $page->id])->assertSee('Опубликовать не удалось');
        $this->expectException(DraftProblem::class);
        $page->publishDraft($draft);
    }

    /** Модуль выключен или запись удалили, а публикация назначена. */
    public function test_missing_records_do_not_stop_the_others(): void
    {
        $page = $this->page();
        $page->saveDraft(['title' => 'Новое'])->update(['publish_at' => now()->subMinute()]);
        DB::table('content_revisions')->insert(['revisable_type' => 'gone', 'revisable_id' => 1, 'model' => 'Modules\Gone\Thing', 'kind' => 'draft', 'reason' => 'draft', 'data' => '{}', 'publish_at' => now()->subHour()]);
        DB::table('content_revisions')->insert(['revisable_type' => 'users', 'revisable_id' => 1, 'model' => 'App\Models\User', 'kind' => 'draft', 'reason' => 'draft', 'data' => '{}', 'publish_at' => now()->subHour()]);

        $this->assertSame(1, app(ScheduledPublisher::class)->run());
        $this->assertSame('Новое', $page->refresh()->title);
        $page->saveDraft(['title' => 'Ещё']);
        $page->delete();
        $this->assertSame(0, Revision::query()->where('model', Page::class)->count());
    }

    public function test_translation_has_its_own_draft(): void
    {
        $this->setting(['locale' => 'ru', 'languages' => ['uz']]);
        $page = $this->page();
        $page->translate('uz', ['title' => 'Biz', 'slug' => 'biz', 'body' => '<p>Eski matn</p>']);
        $page->saveDraft(['title' => 'Русский черновик']);

        $this->actingAs($this->admin());
        Livewire::test(TranslateSitePage::class, ['record' => $page->id, 'locale' => 'uz'])->set('data.body', '<p>Yangi matn</p>')->callAction('saveDraft')->assertHasNoErrors()->assertRedirect("/admin/pages/{$page->id}/translate/uz?draft=1");
        $this->get('/uz/biz')->assertSee('Eski matn');
        $draft = Livewire::withQueryParams(['draft' => 1])->test(TranslateSitePage::class, ['record' => $page->id, 'locale' => 'uz'])->assertSet('data.title', 'Biz');
        $draft->set('data.title', 'Biz haqimizda')->call('save')->assertHasNoErrors();
        $this->assertSame('Biz', $page->refresh()->translation('uz')->title);
        $draft->callAction('publish');

        $this->get('/uz/biz')->assertOk()->assertSee('Yangi matn')->assertSee('Biz haqimizda');
        $this->assertSame('О нас', $page->refresh()->title);
        $this->assertNotNull($page->draft());
    }

    public function test_entry_draft_keeps_its_fields(): void
    {
        ContentType::query()->create(app(TypeSchema::class)->check(['key' => 'flat', 'slug' => 'flats', 'title' => 'Квартиры', 'singular' => 'Квартира', 'fields' => [
            ['key' => 'price', 'type' => 'number', 'label' => 'Цена'], ['key' => 'note', 'type' => 'text', 'label' => 'Примечание'], ['key' => 'about', 'type' => 'html', 'label' => 'Описание'],
        ]]));
        $entry = Entry::query()->create(['type' => 'flat', 'title' => 'Двушка', 'slug' => 'dvushka', 'status' => 'published', 'published_at' => '2026-01-02 03:04:05', 'data' => ['price' => 500, 'note' => '15']])->refresh();
        $draft = $entry->saveDraft(['title' => 'Двушка', 'slug' => 'dvushka', 'data' => ['price' => '700', 'note' => '16', 'about' => '<p>Двор</p><script>x</script>', 'extra' => 'лишнее']]);
        $this->assertEquals(['price' => 700, 'note' => '16', 'about' => '<p>Двор</p>'], $draft->data['data']);
        $this->get('/flats/dvushka')->assertSee('500')->assertDontSee('Двор');
        $this->actingAs($this->admin())->get(route('content.preview', $draft))->assertOk()->assertSee('700')->assertSee('Двор');

        // Поле успело стать другого вида: молча терять значение нельзя.
        app(SchemaTask::class)->convert(ContentType::query()->sole(), 'note', 'number');
        $entry = Entry::query()->sole();

        try {
            $entry->publishDraft($draft);
            $this->fail('Черновик со старым видом поля опубликован.');
        } catch (DraftProblem $e) {
            $this->assertStringContainsString('Примечание', $e->getMessage());
        }

        $entry->saveDraft(['data' => ['price' => 700, 'note' => 17]] + $draft->data);
        $entry->publishDraft($entry->draft());
        $entry->refresh();
        $this->assertSame([700, 17, '2026-01-02 03:04:05'], [$entry->data['price'], $entry->data['note'], $entry->published_at->toDateTimeString()]);
    }

    /** В базе UTC, а редактор вводит и видит время по часам сайта. */
    public function test_time_is_by_the_clock_of_the_site(): void
    {
        $this->setting(['timezone' => 'Asia/Tashkent']);
        $this->travelTo('2026-05-01 06:00:00');
        $page = $this->page();
        $this->actingAs($this->admin());
        $page->saveDraft(['title' => 'Новое']);
        $open = fn () => Livewire::withQueryParams(['draft' => 1])->test(EditPage::class, ['record' => $page->id]);
        // В Ташкенте уже 11:00, хотя по UTC ещё 06:00.
        $open()->callAction('schedule', ['publish_at' => '2026-05-01 10:30:00'])->assertHasActionErrors(['publish_at']);
        $open()->callAction('schedule', ['publish_at' => '2026-05-01 11:30:00'])->assertHasNoActionErrors();
        $this->assertSame('2026-05-01 06:30:00', $page->draft()->publish_at->toDateTimeString());
        $open()->assertSee('11:30');

        $post = Post::query()->create(['title' => 'Ночь', 'slug' => 'night', 'status' => 'published', 'published_at' => '2026-04-30 20:00:00']);
        $this->get('/blog/night')->assertSee(cms_date($post->published_at, __('blog::blog.date_format')))->assertSee('2026-04-30T20:00:00+00:00');
        $this->assertSame('01', cms_date($post->published_at, 'd'));
        $this->setting(['timezone' => 'Mars/Base']);
        $this->assertSame('UTC', cms_timezone());
    }
}
