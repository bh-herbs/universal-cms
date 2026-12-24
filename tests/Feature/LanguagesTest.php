<?php

namespace Tests\Feature;

use App\Cms\Locales;
use App\Filament\Pages\SiteSettings;
use App\Filament\Pages\TranslateSettings;
use App\Filament\Resources\Menus\Pages\EditMenu;
use App\Filament\Resources\Menus\Pages\TranslateMenu;
use App\Models\Menu;
use App\Models\Translation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Modules\Pages\Models\Page;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class LanguagesTest extends TestCase
{
    use RefreshDatabase;

    protected array $modules = ['pages', 'blog', 'seo', 'search'];

    protected function multilingual(array $languages = ['uz', 'en']): void
    {
        $this->setting(['locale' => 'ru', 'languages' => $languages]);
    }

    public function test_site_with_one_language_has_no_prefixes_and_no_switcher(): void
    {
        $this->get('/')->assertOk()->assertDontSee('class="languages"', false)->assertDontSee('hreflang', false);
        $this->get('/uz')->assertNotFound();
        $this->get('/ru')->assertNotFound();
        $this->assertSame([], cms_languages());
    }

    public function test_language_in_the_address_changes_texts_and_links(): void
    {
        $this->multilingual();

        $this->get('/')->assertOk()->assertSee('<html lang="ru"', false)->assertSee('action="'.url('/search').'"', false);
        $this->get('/uz')->assertOk()->assertSee('<html lang="uz"', false)->assertSee('action="'.url('/uz/search').'"', false);
        $this->get('/uz/blog')->assertOk()->assertSee('Hozircha yozuvlar yo‘q.');
        $this->get('/en/blog')->assertOk()->assertSee('No posts yet.');

        // После запроса язык снова основной.
        $this->assertSame('ru', app()->getLocale());
        $this->assertSame(url('/blog'), route('blog.index'));
    }

    public function test_main_language_has_one_address(): void
    {
        $this->multilingual();

        $this->get('/ru/blog?page=2')->assertStatus(301)->assertHeader('Location', '/blog?page=2');
        $this->get('/ru')->assertRedirect('/');
    }

    #[TestWith(['/ru//evil.example'])]
    #[TestWith(['/ru/%2F/evil.example'])]
    #[TestWith(['/ru/https://evil.example'])]
    public function test_language_prefix_never_leads_to_another_site(string $address): void
    {
        $this->multilingual();
        $target = $this->call('GET', $address)->headers->get('Location');

        $this->assertStringStartsWith('/', (string) $target);
        $this->assertStringStartsNotWith('//', (string) $target);
    }

    public function test_admin_and_files_have_no_language(): void
    {
        $this->multilingual();

        $this->get('/uz/admin/login')->assertNotFound();
        $this->get('/uz/sitemap.xml')->assertNotFound();
        $this->get('/uz')->assertSee('href="'.theme_asset('style.css').'"', false)->assertDontSee('/uz/theme-assets');
    }

    public function test_switcher_and_hreflang(): void
    {
        $this->multilingual();
        $response = $this->get('/uz/blog')->assertOk();

        foreach (['ru' => '/blog', 'uz' => '/uz/blog', 'en' => '/en/blog'] as $locale => $path) {
            $response->assertSee('<link rel="alternate" hreflang="'.$locale.'" href="'.url($path).'">', false);
            $response->assertSee('<a href="'.url($path).'" lang="'.$locale.'"', false);
        }

        $response->assertSee('<link rel="alternate" hreflang="x-default" href="'.url('/blog').'">', false)
            ->assertSee('<link rel="canonical" href="'.url('/uz/blog').'">', false);

        // На странице ошибки переключатель ведёт на главную.
        $this->get('/uz/net-takoy')->assertNotFound()->assertSee('<a href="'.url('/en').'" lang="en"', false)->assertDontSee('rel="alternate"', false);
    }

    #[TestWith(['default'])]
    #[TestWith(['corporate'])]
    #[TestWith(['landing'])]
    public function test_every_theme_has_the_switcher(string $theme): void
    {
        $this->multilingual();
        $this->useTheme($theme);

        $this->get('/uz')->assertOk()->assertSee('class="languages"', false)->assertSee('aria-current="true"', false);
    }

    public function test_menu_is_translated(): void
    {
        $this->multilingual();
        $menu = Menu::query()->create(['name' => 'Главное', 'location' => 'main', 'items' => [['label' => 'О нас', 'url' => '/about', 'new_tab' => false]]]);

        // Без перевода меню остаётся на основном языке, но ведёт на страницы открытого.
        $this->get('/uz')->assertSee('О нас')->assertSee('href="/uz/about"', false);

        Livewire::actingAs($this->admin())->test(EditMenu::class, ['record' => $menu->id])->assertSee('O‘zbekcha: ');
        Livewire::test(TranslateMenu::class, ['record' => $menu->id, 'locale' => 'uz'])
            ->assertSuccessful()
            ->set('data.items', [['label' => 'Biz haqimizda', 'url' => '/biz', 'new_tab' => false, 'children' => []]])
            ->set('data.status', 'published')
            ->call('save')
            ->assertHasNoErrors();

        $this->get('/uz')->assertSee('Biz haqimizda')->assertSee('href="/uz/biz"', false)->assertDontSee('О нас');
        $this->get('/')->assertSee('О нас')->assertDontSee('Biz haqimizda');

        $menu->delete();
        $this->assertSame(0, Translation::query()->count());
    }

    public function test_menu_translation_needs_the_permission(): void
    {
        $this->multilingual();
        $menu = Menu::query()->create(['name' => 'Главное', 'location' => 'main', 'items' => []]);

        $this->actingAs($this->userWithPermissions(['admin.access']))->get("/admin/menus/{$menu->id}/translate/uz")->assertForbidden();
        $this->actingAs($this->admin())->get("/admin/menus/{$menu->id}/translate/uz")->assertOk();
        $this->get("/admin/menus/{$menu->id}/translate/ru")->assertNotFound();
        $this->get("/admin/menus/{$menu->id}/translate/xx")->assertNotFound();
    }

    public function test_site_name_and_theme_texts_are_translated(): void
    {
        $this->multilingual();
        $this->setting(['site_name' => 'Стройка', 'site_description' => 'Строим дома']);
        $this->useTheme('corporate', ['hero_title' => 'Дома', 'hero_text' => 'Под ключ']);

        Livewire::actingAs($this->admin())->test(TranslateSettings::class, ['locale' => 'uz'])
            ->assertSuccessful()
            ->set('data.site_name', 'Qurilish')
            ->set('data.theme_corporate.hero_title', 'Uylar')
            ->call('save')
            ->assertHasNoErrors();

        // Чего не перевели, остаётся на основном языке.
        $this->get('/uz')->assertSee('Qurilish')->assertSee('Uylar')->assertSee('Под ключ')->assertDontSee('Стройка');
        $this->get('/')->assertSee('Стройка')->assertSee('Дома')->assertDontSee('Qurilish');
    }

    public function test_languages_are_chosen_in_the_settings(): void
    {
        $this->setting(['locale' => 'ru', 'site_name' => 'Сайт']);
        $page = Livewire::actingAs($this->admin())->test(SiteSettings::class)->set('data.languages', ['uz'])->call('save')->assertHasNoErrors();
        $this->assertSame(['ru', 'uz'], array_keys(app(Locales::class)->languages()));

        // Переводов ещё нет, основной язык можно сменить.
        $page->set('data.locale', 'en')->call('save')->assertHasNoErrors();
        $this->setting(['locale' => 'ru']);
        Menu::query()->create(['name' => 'Главное', 'location' => 'main', 'items' => []])->translate('uz', ['items' => []]);

        Livewire::test(SiteSettings::class)->set('data.locale', 'en')->call('save')->assertHasErrors('data.locale');
        $this->assertSame('ru', app(Locales::class)->default());
    }

    public function test_language_is_not_turned_on_over_an_existing_page(): void
    {
        $this->setting(['locale' => 'ru', 'site_name' => 'Сайт']);
        Page::query()->create(['title' => 'Узбекистан', 'slug' => 'uz', 'body' => '', 'status' => 'published']);

        Livewire::actingAs($this->admin())->test(SiteSettings::class)->set('data.languages', ['uz'])->call('save')->assertHasErrors('data.languages');
        $this->assertFalse(app(Locales::class)->isMultilingual());

        Livewire::test(SiteSettings::class)->set('data.languages', ['en'])->call('save')->assertHasNoErrors();
        $this->assertTrue(app(Locales::class)->isEnabled('en'));
    }

    public function test_sitemap_lists_every_language(): void
    {
        $this->multilingual(['uz']);

        $this->get('/sitemap.xml')->assertOk()
            ->assertSee('<loc>'.url('/').'</loc>', false)
            ->assertSee('<loc>'.url('/uz').'</loc>', false)
            ->assertSee('<loc>'.url('/uz/blog').'</loc>', false);
    }
}
