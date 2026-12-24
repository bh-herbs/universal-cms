<?php

namespace Tests\Feature;

use App\Cms\Themes\ThemeSettings;
use App\Filament\Pages\SiteSettings;
use App\Models\Menu;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Livewire\Livewire;
use Modules\Blog\Models\Post;
use Modules\Forms\Models\Form;
use Modules\Pages\Models\Page;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class ThemesTest extends TestCase
{
    use RefreshDatabase;

    protected array $modules = ['pages', 'blog', 'forms', 'seo', 'search', 'gallery'];

    protected const CONTACTS = ['phone' => '+998 (71) 200-00-00', 'email' => 'info@example.com', 'address' => 'Ташкент', 'hours' => '9:00–18:00', 'contact_title' => 'Напишите нам', 'contact_block' => '[form contact]'];

    protected function setUp(): void
    {
        parent::setUp();

        $this->setting(['site_name' => 'Мастерская', 'site_description' => 'Мебель на заказ']);
    }

    #[TestWith(['landing'])]
    #[TestWith(['corporate'])]
    public function test_theme_works_before_it_is_set_up(string $theme): void
    {
        $this->useTheme($theme);
        Page::query()->create(['title' => 'О нас', 'slug' => 'about', 'status' => 'published', 'body' => '<p>Текст</p>']);
        Post::query()->create(['title' => 'Новость', 'slug' => 'news', 'status' => 'published']);

        $home = $this->get('/')->assertOk()->assertSee('<h1>Мастерская</h1>', false)->assertSee('Мебель на заказ')->assertSee('Новость')
            ->assertSee("theme-assets/{$theme}/style.css")->assertSee('rel="canonical"', false);
        // Пустые разделы не выводятся вместе с заголовками.
        foreach (['id="contacts"', 'class="benefits', 'class="services', 'class="about"', 'class="works"', 'class="trust', 'class="reviews"', 'theme-'.$theme.'::'] as $text) {
            $home->assertDontSee($text, false);
        }

        foreach (['/about', '/blog', '/blog/news', '/search?q=новость', '/gallery'] as $url) {
            $this->get($url)->assertOk()->assertSee("theme-assets/{$theme}/style.css")->assertDontSee('theme-'.$theme.'::');
        }
        $this->get('/missing')->assertNotFound()->assertSee('Страница не найдена')->assertSee("theme-assets/{$theme}/style.css");
    }

    public function test_landing_shows_filled_sections(): void
    {
        Form::query()->create(['name' => 'Связь', 'slug' => 'contact', 'fields' => [['type' => 'text', 'label' => 'Ваше имя']]]);
        Menu::query()->create(['name' => 'Главное', 'location' => 'main', 'items' => [['label' => 'Блог', 'url' => '/blog', 'new_tab' => false, 'children' => []]]]);
        $this->useTheme('landing', self::CONTACTS + [
            'hero_title' => 'Кухни <из дуба>', 'button_label' => 'Рассчитать',
            'benefits' => [['title' => 'Свой цех', 'text' => "Строка 1\nСтрока 2"], ['title' => 'Замер', 'text' => null]],
            'facts' => [['value' => '12', 'label' => 'лет']],
            'reviews' => [['author' => 'Настоящий клиент', 'text' => 'Спасибо'], ['author' => null, 'text' => 'Без автора'], ['author' => 'Без текста', 'text' => null]],
        ]);

        $html = $this->get('/')->assertOk()
            ->assertSee('Кухни &lt;из дуба&gt;', false)
            ->assertSee("Строка 1<br />\nСтрока 2", false)
            ->assertSee('Замер')->assertSee('Ваше имя')->assertSee('href="tel:+998712000000"', false)
            ->assertSee('Настоящий клиент')->assertDontSee('Без автора')->assertDontSee('Без текста')
            ->getContent();

        // В шапке только логотип и одна кнопка, меню в подвале.
        preg_match('~<header.*?</header>~s', $html, $header);
        $this->assertSame(2, substr_count($header[0], '<a '));
        $this->assertStringContainsString('href="#contacts"', $header[0]);
        $this->assertMatchesRegularExpression('~<footer.*Блог.*</footer>~s', $html);
        $this->get('/blog')->assertSee('href="'.url('/').'#contacts"', false);
    }

    public function test_corporate_shows_filled_sections(): void
    {
        Form::query()->create(['name' => 'Связь', 'slug' => 'contact', 'fields' => [['type' => 'text', 'label' => 'Ваше имя']]]);
        $this->useTheme('corporate', self::CONTACTS + [
            'services' => [['title' => 'Проектирование', 'text' => 'Чертежи', 'url' => '/design'], ['title' => 'Плохая ссылка', 'text' => null, 'url' => 'javascript:alert(1)']],
            'about_text' => 'Работаем с 2010 года', 'facts' => [['value' => '40', 'label' => 'инженеров']],
        ]);

        $this->get('/')->assertOk()->assertSeeInOrder(['Проектирование', 'href="/design"', 'Работаем с 2010 года', 'инженеров', 'Напишите нам', 'Ваше имя'], false)
            ->assertDontSee('javascript:alert', false)
            ->assertSee('role="search"', false);
    }

    public function test_block_of_a_disabled_or_unknown_module_is_hidden(): void
    {
        $this->useTheme('landing', ['contact_block' => '[form missing]', 'works_block' => '[unknown block] <script>alert(1)</script>']);

        $this->get('/')->assertOk()->assertDontSee('[form')->assertDontSee('[unknown')->assertDontSee('alert(1)', false)->assertDontSee('id="contacts"', false);
    }

    public function test_theme_fields_are_edited_in_settings(): void
    {
        $this->actingAs($this->admin());
        $this->useTheme('landing');
        $this->get('/admin/settings')->assertOk()->assertSee('Преимущества')->assertDontSee('Услуги');

        Livewire::test(SiteSettings::class)
            ->fillForm(['theme_landing' => ['hero_title' => 'Новый заголовок', 'button_url' => '/order', 'benefits' => [['title' => 'Раз', 'text' => 'Два']]]])
            ->call('save')
            ->assertHasNoFormErrors()
            ->assertNoRedirect();
        $this->assertSame('Новый заголовок', theme_setting('hero_title'));
        $this->assertSame('/order', theme_setting('button_url'));
        $this->assertSame([['title' => 'Раз', 'text' => 'Два']], theme_setting('benefits'));

        Livewire::test(SiteSettings::class)
            ->fillForm(['theme_landing' => ['button_url' => 'javascript:alert(1)', 'benefits' => array_fill(0, 4, ['title' => 'x'])]])
            ->call('save')
            ->assertHasFormErrors(['theme_landing.button_url', 'theme_landing.benefits']);

        // Другая тема: страница открывается заново уже с её полями, а тексты прежней сохраняются.
        Livewire::test(SiteSettings::class)->fillForm(['theme' => 'corporate'])->call('save')->assertRedirect();
        $this->assertNull(theme_setting('hero_title'));
        $this->assertSame('Новый заголовок', cms_setting('theme_landing')['hero_title']);
    }

    public function test_theme_without_settings_and_with_broken_settings(): void
    {
        $this->useTheme('default');
        $this->assertSame([], app(ThemeSettings::class)->components());
        $this->assertNull(theme_setting('hero_title'));

        $theme = base_path('themes/test-broken-'.getmypid());
        File::makeDirectory($theme.'/views', recursive: true);

        try {
            foreach (['"text"', '[1, {"title": "A"}, {"title": ["B"], "fields": "x"}]', '[{"title": "Ok", "fields": [{"name": "../x"}, {"name": "good", "type": ["y"], "max": "z"}, 5]}]'] as $settings) {
                File::put($theme.'/theme.json', '{"title": "Broken", "settings": '.$settings.'}');
                $this->useTheme(basename($theme));
                $this->actingAs($this->admin())->get('/admin/settings')->assertOk();
            }

            $this->assertSame(['good'], array_column(app(ThemeSettings::class)->sections()[0]['fields'], 'name'));
        } finally {
            File::deleteDirectory($theme);
        }
    }
}
