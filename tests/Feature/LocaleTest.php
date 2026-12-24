<?php

namespace Tests\Feature;

use App\Cms\Install\Installer;
use App\Cms\Locales;
use App\Cms\Modules\Module;
use App\Cms\Modules\ModuleManager;
use App\Cms\Permissions;
use App\Cms\Settings;
use App\Cms\Themes\ThemeManager;
use App\Filament\Pages\SiteSettings;
use App\Models\Menu;
use App\Models\Role;
use Filament\Facades\Filament;
use Filament\Navigation\NavigationGroup;
use Filament\Navigation\NavigationItem;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\File;
use Livewire\Livewire;
use Modules\Blog\Models\Post;
use Modules\Pages\Models\Page;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class LocaleTest extends TestCase
{
    use RefreshDatabase;

    protected array $modules = ['pages', 'blog', 'forms', 'seo', 'search', 'gallery', 'content'];

    protected function switchTo(string $locale): void
    {
        $this->setting(['locale' => $locale]);
        app(Locales::class)->apply();
    }

    /** @return array<string, array<int, mixed>> */
    public static function locales(): array
    {
        return [
            'en' => ['en', [
                'home' => 'Latest posts', 'blog' => 'All posts', 'date' => 'March 5, 2026', 'missing' => 'Page not found',
                'admin' => ['Content', 'Site', 'System', 'Pages', 'Blog categories', 'Media', 'Settings', 'Dashboard'],
                'modules' => ['Install from zip', 'Enabled', 'News and articles with categories'],
            ]],
            'ru' => ['ru', [
                'home' => 'Последние записи', 'blog' => 'Все записи', 'date' => '5 марта 2026', 'missing' => 'Страница не найдена',
                'admin' => ['Контент', 'Сайт', 'Система', 'Страницы', 'Рубрики блога', 'Медиафайлы', 'Настройки'],
                'modules' => ['Установить из zip', 'Включён', 'Новости и статьи с рубриками'],
            ]],
            'uz' => ['uz', [
                'home' => 'So‘nggi yozuvlar', 'blog' => 'Barcha yozuvlar', 'date' => '2026-yil 5-mart', 'missing' => 'Sahifa topilmadi',
                'admin' => ['Kontent', 'Sayt', 'Tizim', 'Sahifalar', 'Blog ruknlari', 'Mediafayllar', 'Sozlamalar'],
                'modules' => ['Zip-arxivdan o‘rnatish', 'Yoqilgan', 'yangiliklar va maqolalar'],
            ]],
        ];
    }

    #[DataProvider('locales')]
    public function test_site_is_shown_in_selected_language(string $locale, array $texts): void
    {
        $this->switchTo($locale);
        Post::query()->create(['title' => 'Test', 'slug' => 'test', 'status' => 'published', 'published_at' => '2026-03-05 12:00:00']);

        $this->get('/')->assertOk()->assertSee('<html lang="'.$locale.'">', false)->assertSee($texts['home'])->assertSee($texts['date']);
        $this->get('/blog')->assertOk()->assertSee('<h1>'.__('blog::blog.title').'</h1>', false)->assertSee($texts['date']);
        $this->get('/blog/test')->assertOk()->assertSee($texts['blog'])->assertSee($texts['date']);
        $this->get('/missing')->assertNotFound()->assertSee($texts['missing']);
    }

    #[DataProvider('locales')]
    public function test_admin_is_shown_in_selected_language(string $locale, array $texts): void
    {
        $this->switchTo($locale);

        $this->get('/admin/login')->assertOk()->assertSee(__('filament-panels::auth/pages/login.form.password.label', locale: $locale));

        $this->actingAs($this->admin());
        $this->get('/admin')->assertOk()->assertSee('lang="'.$locale.'"', false)->assertSeeText($texts['admin']);
        $this->get('/admin/modules')->assertOk()->assertSeeText($texts['modules']);
    }

    #[TestWith(['en'])]
    #[TestWith(['ru'])]
    #[TestWith(['uz'])]
    public function test_every_admin_page_has_no_text_in_other_languages(string $locale): void
    {
        $this->switchTo($locale);
        $admin = $this->admin();
        $admin->update(['name' => 'Admin']);
        $this->actingAs($admin);

        $urls = ['/admin', '/admin/modules', '/admin/settings', '/admin/mail'];

        foreach (Filament::getPanel('admin')->getResources() as $resource) {
            $urls[] = $resource::getUrl('index');
            $urls[] = $resource::hasPage('create') ? $resource::getUrl('create') : $resource::getUrl('index');
        }

        foreach (array_unique($urls) as $url) {
            $html = $this->get($url)->assertOk()->getContent();
            // Названия языков в настройках и роль из теста всегда на своём языке.
            $html = str_replace(['Русский', 'Тестовая роль'], '', html_entity_decode(json_decode('"'.addcslashes($html, "\"\\\n\r\t/").'"') ?? $html));

            $this->assertDoesNotMatchRegularExpression('/\b(admin|install|modules|permissions|blog::blog|pages::pages|forms::forms|seo::seo|search::search|gallery::gallery|content::content)\.[a-z_]+\.[a-z_]+(?=[<"\s])/', strip_tags($html), "Ключ без перевода: {$url}");

            if ($locale !== 'ru') {
                preg_match_all('/[^<>"]*[А-Яа-яЁё][^<>"]*/u', $html, $found);
                $this->assertSame([], array_values(array_unique($found[0])), "Русский текст: {$url}");
            }
        }
    }

    public function test_site_without_language_setting_keeps_language_from_env(): void
    {
        app(Locales::class)->apply();
        $this->assertSame('ru', app()->getLocale());

        $this->setting(['locale' => 'de']);
        app(Locales::class)->apply();
        $this->assertSame('ru', app()->getLocale(), 'Неизвестный язык не включается');
    }

    public function test_language_is_changed_in_settings(): void
    {
        $this->actingAs($this->admin());

        Livewire::test(SiteSettings::class)
            ->assertFormSet(['locale' => 'ru'])
            ->fillForm(['site_name' => 'Site', 'locale' => 'uz'])
            ->call('save')
            ->assertHasNoFormErrors()
            ->assertRedirect(SiteSettings::getUrl());

        $this->assertSame('uz', app(Settings::class)->get('locale'));
        $this->get('/missing')->assertNotFound()->assertSee('Sahifa topilmadi');

        Livewire::test(SiteSettings::class)->fillForm(['locale' => 'de'])->call('save')->assertHasFormErrors(['locale']);
        Livewire::test(SiteSettings::class)->fillForm(['site_name' => 'New name'])->call('save')->assertNoRedirect();
    }

    public function test_starter_content_is_created_in_installation_language(): void
    {
        $expected = [
            'en' => [['Home', 'About', 'Blog'], 'Administrator', 'Welcome', 'About'],
            'uz' => [['Bosh sahifa', 'Sayt haqida', 'Blog'], 'Administrator', 'Xush kelibsiz', 'Sayt haqida'],
        ];

        foreach ($expected as $locale => [$menu, $role, $post, $page]) {
            foreach ([Menu::class, Role::class, Post::class, Page::class] as $model) {
                $model::query()->delete();
            }

            app(Installer::class)->install([
                'site_name' => 'Site', 'admin_name' => 'Admin', 'admin_email' => 'admin@example.com',
                'admin_password' => 'secret-password', 'locale' => $locale,
            ]);

            $this->assertSame($locale, app(Settings::class)->get('locale'));
            $this->assertSame($menu, array_column(Menu::query()->where('location', 'main')->value('items'), 'label'));
            $this->assertSame($role, Role::query()->where('name', 'admin')->value('label'));
            $this->assertSame($post, Post::query()->where('slug', 'welcome')->value('title'));
            $this->assertSame($page, Page::query()->where('slug', 'about')->value('title'));
        }
    }

    public function test_module_and_theme_manifests_are_translated(): void
    {
        $blog = app(ModuleManager::class)->get('blog');

        $this->assertSame('Блог', $blog->title());
        $this->assertSame('Страницы', app(Permissions::class)->all()['pages.manage']);
        $this->assertSame('Стандартная', app(ThemeManager::class)->all()['default']['title']);
        $this->assertSame('Меню в подвале', app(ThemeManager::class)->menuLocations()['footer']);

        app()->setLocale('en');
        $this->assertSame('Blog', $blog->title());
        $this->assertSame('Pages', app(Permissions::class)->all()['pages.manage']);
        $this->assertSame('Footer menu', app(ThemeManager::class)->menuLocations()['footer']);
    }

    /** Модули могут назвать группу меню на любом языке CMS: раздел попадёт в одну и ту же группу. */
    public function test_navigation_groups_do_not_depend_on_language(): void
    {
        app()->setLocale('en');
        $this->actingAs($this->admin());

        $navigation = Filament::getPanel('admin')->navigationItems([
            NavigationItem::make('Old module')->group('Контент')->url('/old'),
            NavigationItem::make('New module')->group('Content')->url('/new'),
            NavigationItem::make('Own group')->group('Магазин')->url('/shop'),
        ])->getNavigation();

        $groups = collect($navigation)->mapWithKeys(fn (NavigationGroup $group) => [
            (string) $group->getLabel() => collect($group->getItems())->map(fn (NavigationItem $item) => $item->getLabel())->all(),
        ]);

        $this->assertSame(['', 'Content', 'Site', 'System', 'Магазин'], $groups->keys()->all());
        $this->assertSame([], array_diff(['Old module', 'New module', 'Pages', 'Blog', 'Media'], $groups['Content']));
        $this->assertSame(['Own group'], $groups['Магазин']);
    }

    public function test_module_without_translations_shows_manifest_text(): void
    {
        $dir = storage_path('framework/testing/locale-'.uniqid());
        File::ensureDirectoryExists($dir.'/lang');
        File::put($dir.'/module.json', json_encode(['name' => 'old', 'title' => 'Старый модуль', 'version' => '1.0.0']));

        try {
            app()->setLocale('en');
            $this->assertSame('Старый модуль', Module::fromPath($dir)->title());

            // Испорченный файл перевода не мешает работе.
            File::put($dir.'/lang/en.json', '{broken');
            $this->assertSame('Старый модуль', Module::fromPath($dir)->title());

            File::put($dir.'/lang/en.json', '{"Старый модуль": "Old module"}');
            $this->assertSame('Old module', Module::fromPath($dir)->title());
        } finally {
            File::deleteDirectory($dir);
        }
    }

    /** Во всех языках одни и те же ключи и одни и те же подстановки (:name). */
    public function test_translations_are_complete(): void
    {
        foreach ([lang_path(), ...glob(base_path('{modules,themes}/*/lang'), GLOB_BRACE)] as $dir) {
            foreach (File::files($dir.'/en') as $file) {
                $english = Arr::dot(require $file->getPathname());

                foreach (['ru', 'uz'] as $locale) {
                    $texts = Arr::dot(require "{$dir}/{$locale}/{$file->getFilename()}");
                    $this->assertSame(array_keys($english), array_keys($texts), "{$dir}/{$locale}/{$file->getFilename()}");

                    foreach ($english as $key => $text) {
                        $this->assertSame($this->placeholders($text), $this->placeholders($texts[$key]), "{$locale}: {$key}");
                    }
                }
            }

            foreach (['ru', 'uz'] as $locale) {
                if (is_dir($dir.'/../views') || is_file($dir.'/../module.json')) {
                    $this->assertIsArray(json_decode(File::get("{$dir}/{$locale}.json"), true));
                }
            }
        }

        $validation = Arr::dot(trans('validation', locale: 'en'));

        foreach (['ru', 'uz'] as $locale) {
            foreach (Arr::dot(require lang_path("{$locale}/validation.php")) as $key => $text) {
                $this->assertArrayHasKey($key, $validation);
                $this->assertSame([], array_diff($this->placeholders($text), $this->placeholders($validation[$key])), "{$locale}: {$key}");
            }
        }
    }

    /** @return array<int, string> */
    protected function placeholders(string $text): array
    {
        preg_match_all('/:[a-z_]+/', str_replace(['https:', 'mailto:', 'tel:'], '', $text), $found);

        return collect($found[0])->unique()->sort()->values()->all();
    }
}
