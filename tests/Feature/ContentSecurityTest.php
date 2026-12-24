<?php

namespace Tests\Feature;

use App\Cms\Content\HtmlCleaner;
use App\Cms\Content\Links;
use App\Cms\Content\Video;
use App\Cms\Hooks;
use App\Filament\Resources\Media\Pages\CreateMedia;
use App\Filament\Resources\Menus\Pages\CreateMenu;
use App\Models\Media;
use App\Models\Menu;
use Dom\HTMLDocument;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Modules\Blog\Filament\Resources\Posts\Pages\CreatePost;
use Modules\Blog\Filament\Resources\Posts\Pages\EditPost;
use Modules\Blog\Models\Post;
use Modules\Pages\Models\Page;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ContentSecurityTest extends TestCase
{
    use RefreshDatabase;

    protected const SVG = '<?xml version="1.0"?><svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>';

    protected const PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==';

    /** @return array<string, array{string, string}> опасный HTML => что в нём не должно остаться */
    public static function dangerousHtml(): array
    {
        return [
            'script' => ['<p>Текст</p><script>alert(1)</script>', 'alert'],
            'onerror' => ['<p>Текст</p><img src="x.png" onerror="alert(1)">', 'onerror'],
            'обработчик без кавычек' => ['<p onclick=alert(1)>Текст</p>', 'onclick'],
            'javascript: в ссылке' => ['<p>Текст <a href="javascript:alert(1)">ссылка</a></p>', 'javascript'],
            'javascript: с переводом строки' => ["<p>Текст <a href=\"java\nscript:alert(1)\">ссылка</a></p>", 'script:'],
            'javascript: в HTML-кодах' => ['<p>Текст <a href="&#106;avascript:alert(1)">ссылка</a></p>', 'avascript'],
            'data: в ссылке' => ['<p>Текст <a href="data:text/html,<script>alert(1)</script>">ссылка</a></p>', 'data:'],
            'svg в тексте' => ['<p>Текст</p><svg onload="alert(1)"><a xlink:href="javascript:alert(1)">x</a></svg>', 'svg'],
            'iframe' => ['<p>Текст</p><iframe srcdoc="<script>alert(1)</script>"></iframe>', 'iframe'],
            'iframe с чужого сайта' => ['<p>Текст</p><iframe src="https://evil.test/embed/1"></iframe>', 'iframe'],
            'iframe с javascript:' => ['<p>Текст</p><iframe src="javascript:alert(1)"></iframe>', 'iframe'],
            'iframe с data:' => ['<p>Текст</p><iframe src="data:text/html,<script>alert(1)</script>"></iframe>', 'iframe'],
            'iframe без адреса' => ['<p>Текст</p><iframe>alert</iframe>', 'alert'],
            'iframe YouTube с кодом' => ['<p>Текст</p><iframe src="https://www.youtube.com/embed/aqz-KE-bpKQ" srcdoc="&lt;script&gt;alert(1)&lt;/script&gt;" onload="alert(1)">alert</iframe>', 'alert'],
            'форма' => ['<p>Текст</p><form action="https://evil.test"><input name="password"></form>', '<input'],
            'Alpine и Livewire' => ['<p x-init="alert(1)" wire:click="delete" @click="alert(1)">Текст</p>', 'alert'],
            'слой поверх страницы' => ['<p style="position: fixed; inset: 0; background: url(https://evil.test/x)">Текст</p>', 'position'],
            'чужой файл в style' => ['<p style="color: red; background-color: url(https://evil.test/x)">Текст</p>', 'evil.test'],
            'незакрытый тег' => ['<p>Текст</p><img src="x" onerror="alert(1)"', 'onerror'],
        ];
    }

    #[DataProvider('dangerousHtml')]
    public function test_dangerous_html_is_removed_on_save_and_on_output(string $html, string $forbidden): void
    {
        $page = Page::query()->create(['title' => 'Страница', 'slug' => 'test', 'status' => 'published', 'body' => $html]);
        $post = Post::query()->create(['title' => 'Запись', 'slug' => 'test', 'status' => 'published', 'body' => $html]);

        foreach (['pages' => $page, 'blog_posts' => $post] as $table => $model) {
            $stored = DB::table($table)->where('id', $model->id)->value('body');
            $this->assertStringContainsString('Текст', $stored);
            $this->assertStringNotContainsStringIgnoringCase($forbidden, $stored);

            // Запись, которая попала в базу раньше или в обход модели.
            DB::table($table)->where('id', $model->id)->update(['body' => $html]);
        }

        foreach (['/test', '/blog/test'] as $url) {
            $this->assertStringNotContainsStringIgnoringCase($forbidden, $this->prose($url));
            $this->assertStringContainsString('Текст', $this->prose($url));
        }
    }

    public function test_formatting_is_kept(): void
    {
        $html = '<h2>Заголовок</h2><p style="text-align: center"><strong>Жирный</strong> <em>курсив</em> <u>черта</u> <s>нет</s> <mark>маркер</mark></p>'
            .'<ul><li><p>Пункт</p></li></ul><ol start="3"><li>Три</li></ol><blockquote><p>Цитата</p></blockquote><pre><code>$a = 1 + 2;</code></pre><hr>'
            .'<p><a href="https://example.com/?a=1" target="_blank" rel="noopener">Ссылка</a> <a href="/about">своя</a> <a href="mailto:a@example.com">a@example.com</a></p>'
            .'<img src="/uploads/a.png" alt="Фото" width="300" height="200">'
            .'<table><tbody><tr><th colspan="2">Шапка</th></tr><tr><td rowspan="2">1</td></tr></tbody></table>'
            .'<details><summary>Подробнее</summary><div data-type="detailsContent"><p>Внутри</p></div></details>'
            .'<div class="grid-layout" data-cols="2" style="--cols: repeat(2, minmax(0, 1fr))"><div class="grid-layout-col" data-col-span="1" style="--col-span: span 1 / span 1"><p>Колонка</p></div></div>'
            .'<p><span class="color" data-color="red" style="--color: #ef4444; --dark-color: oklch(0.7 0.2 25)">Красный</span></p>'
            .'<div data-type="customBlock" data-config="{&quot;a&quot;:1}" data-id="hero"></div>';

        $clean = app(HtmlCleaner::class)->clean($html);

        $normalize = function (string $html): string {
            $dom = HTMLDocument::createFromString('<!DOCTYPE html><meta charset="utf-8"><body>'.$html, LIBXML_NOERROR);

            return $dom->body->innerHTML;
        };
        $this->assertSame($normalize($html), $normalize($clean));
        $this->assertSame($clean, app(HtmlCleaner::class)->clean($clean), 'Повторная очистка ничего не меняет');
    }

    public function test_long_text_and_unknown_tags_do_not_lose_content(): void
    {
        $long = str_repeat('<p>Абзац длинной статьи.</p>', 12000);
        $this->assertSame(12000, substr_count(app(HtmlCleaner::class)->clean($long), '<p>'));

        $this->assertStringContainsString('важный текст', app(HtmlCleaner::class)->clean('<my-tag>важный текст</my-tag>'));
        $this->assertSame('[gallery id=5]', app(HtmlCleaner::class)->clean('[gallery id=5]'));
    }

    public function test_module_filter_can_still_add_its_own_markup(): void
    {
        app(Hooks::class)->addFilter('content.html', fn (string $html) => str_replace('[video id=5]', '<iframe src="https://video.example/5"></iframe>', $html));
        Page::query()->create(['title' => 'Видео', 'slug' => 'video', 'status' => 'published', 'body' => '<p>[video id=5]</p>']);

        $this->get('/video')->assertSee('<iframe src="https://video.example/5"></iframe>', false);
    }

    public function test_only_youtube_and_vimeo_players_can_be_embedded(): void
    {
        $clean = fn (string $url) => app(HtmlCleaner::class)->clean('<iframe src="'.e($url).'"></iframe>');

        foreach ([
            'https://www.youtube.com/embed/aqz-KE-bpKQ',
            'https://youtube.com/embed/aqz-KE-bpKQ',
            'https://www.youtube-nocookie.com/embed/aqz-KE-bpKQ?start=10&rel=0',
            'https://player.vimeo.com/video/76979871?h=8272103f6e',
        ] as $url) {
            $this->assertStringContainsString('src="'.e($url).'"', $clean($url), $url);
        }

        foreach ([
            'http://www.youtube.com/embed/aqz-KE-bpKQ',
            '//www.youtube.com/embed/aqz-KE-bpKQ',
            '/embed/aqz-KE-bpKQ',
            'https://www.youtube.com.evil.test/embed/aqz-KE-bpKQ',
            'https://evil.test/www.youtube.com/embed/aqz-KE-bpKQ',
            'https://www.youtube.com@evil.test/embed/aqz-KE-bpKQ',
            'https://www.youtube.com:8443/embed/aqz-KE-bpKQ',
            'https://www.youtube.com/redirect?q=https://evil.test',
            'https://www.youtube.com/embed/../redirect?q=x',
            'https://vimeo.com/76979871',
        ] as $url) {
            $this->assertSame('', $clean($url), $url);
        }
    }

    public function test_player_is_rebuilt_with_a_sandbox(): void
    {
        $cleaner = app(HtmlCleaner::class);
        $clean = $cleaner->clean('<p>До</p><p><iframe src="https://www.youtube.com/embed/aqz-KE-bpKQ" width="640" height="360" title="Ролик" name="x" '
            .'style="width: 100%" class="big" allow="camera; microphone" sandbox="allow-top-navigation allow-forms">текст</iframe></p><p>После</p>');

        $this->assertSame('<p>До</p><iframe src="https://www.youtube.com/embed/aqz-KE-bpKQ" title="Ролик" width="640" height="360"'
            .' sandbox="allow-scripts allow-same-origin allow-presentation allow-popups allow-popups-to-escape-sandbox"'
            .' allow="encrypted-media; fullscreen; picture-in-picture" referrerpolicy="strict-origin-when-cross-origin"'
            .' loading="lazy" allowfullscreen></iframe><p>После</p>', $clean);
        $this->assertSame($clean, $cleaner->clean($clean), 'Повторная очистка ничего не меняет');
    }

    public function test_video_survives_editing_in_the_admin_panel(): void
    {
        $this->actingAs($this->admin());
        Filament::setCurrentPanel('admin');

        $body = '<p>До</p>'.Video::iframe('https://player.vimeo.com/video/76979871?h=8272103f6e', 'Ролик').'<p>После</p>';
        $post = Post::query()->create(['title' => 'Запись', 'slug' => 'video', 'status' => 'published', 'body' => $body]);

        Livewire::test(EditPost::class, ['record' => $post->getRouteKey()])->fillForm(['title' => 'Другой заголовок'])->call('save')->assertHasNoFormErrors();

        $post->refresh();
        $this->assertSame('Другой заголовок', $post->title);
        $this->assertSame($body, $post->body);
        $this->assertStringContainsString('<iframe src="https://player.vimeo.com/video/76979871?h=8272103f6e"', $this->prose('/blog/video'));

        // Подмена адреса в запросе редактора: проверка формы обойдена, но тег не сохранится.
        $block = ['type' => 'customBlock', 'attrs' => ['id' => 'video', 'config' => ['url' => 'https://evil.test/embed/1']]];
        Livewire::test(EditPost::class, ['record' => $post->getRouteKey()])
            ->set('data.body', ['type' => 'doc', 'content' => [['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => 'Текст']]], $block]])
            ->call('save')->assertHasNoFormErrors();
        $this->assertStringContainsString('Текст', $post->refresh()->body);
        $this->assertStringNotContainsString('iframe', $post->body);
    }

    public function test_video_links_become_player_addresses(): void
    {
        $youtube = 'https://www.youtube-nocookie.com/embed/aqz-KE-bpKQ';

        foreach ([
            'https://www.youtube.com/watch?v=aqz-KE-bpKQ' => $youtube,
            'https://m.youtube.com/watch?list=PL1&v=aqz-KE-bpKQ&t=5s' => $youtube,
            ' https://youtu.be/aqz-KE-bpKQ?si=abc ' => $youtube,
            'https://www.youtube.com/shorts/aqz-KE-bpKQ' => $youtube,
            'https://vimeo.com/76979871' => 'https://player.vimeo.com/video/76979871',
            'https://vimeo.com/76979871/8272103f6e' => 'https://player.vimeo.com/video/76979871?h=8272103f6e',
            'https://www.youtube.com/@channel' => null,
            'https://evil.test/watch?v=aqz-KE-bpKQ' => null,
            'javascript:alert(1)//youtu.be/aqz-KE-bpKQ' => null,
        ] as $link => $player) {
            $this->assertSame($player, Video::embedUrl($link), $link);
        }
    }

    public function test_svg_cannot_be_uploaded(): void
    {
        Storage::fake('uploads');
        $this->actingAs($this->admin());
        Filament::setCurrentPanel('admin');

        Livewire::test(CreateMedia::class)
            ->fillForm(['path' => UploadedFile::fake()->createWithContent('logo.svg', self::SVG)])
            ->call('create')
            ->assertHasFormErrors(['path']);

        Livewire::test(CreatePost::class)
            ->fillForm(['title' => 'Запись', 'slug' => 'post', 'cover' => UploadedFile::fake()->createWithContent('cover.svg', self::SVG)])
            ->call('create')
            ->assertHasFormErrors(['cover']);

        $this->assertSame([], Storage::disk('uploads')->allFiles());

        Livewire::test(CreateMedia::class)
            ->fillForm(['path' => UploadedFile::fake()->createWithContent('photo.png', base64_decode(self::PNG))])
            ->call('create')
            ->assertHasNoFormErrors();

        $this->assertSame(1, Media::query()->count());
    }

    public function test_menu_link_cannot_run_script(): void
    {
        $this->actingAs($this->admin());
        Filament::setCurrentPanel('admin');

        $menu = fn (string $url) => ['name' => 'Меню', 'location' => 'main', 'items' => [['label' => 'Пункт', 'url' => $url, 'new_tab' => false, 'children' => []]]];

        Livewire::test(CreateMenu::class)->fillForm($menu('javascript:alert(1)'))->call('create')->assertHasFormErrors();
        $this->assertSame(0, Menu::query()->count());

        Livewire::test(CreateMenu::class)->fillForm($menu('/about'))->call('create')->assertHasNoFormErrors();

        // Пункт, сохранённый раньше.
        Menu::query()->first()->update($menu("java\tscript:alert(1)"));
        $this->get('/')->assertSee('Пункт')->assertDontSee('script:alert');
    }

    public function test_safe_links(): void
    {
        foreach (['/about', 'about', '#top', '?page=2', '//example.com', 'https://example.com/a:b', 'mailto:a@example.com', 'tel:+998901234567', '/a:b'] as $url) {
            $this->assertTrue(Links::isSafe($url), $url);
        }

        foreach (['javascript:alert(1)', ' JavaScript:alert(1)', "java\nscript:alert(1)", 'data:text/html,1', 'vbscript:x'] as $url) {
            $this->assertFalse(Links::isSafe($url), $url);
        }
    }

    /** Текст страницы без шапки, подвала и мета-тегов темы. */
    protected function prose(string $url): string
    {
        $html = $this->get($url)->assertOk()->getContent();
        $this->assertSame(1, preg_match('~<div class="prose">(.*?)</article>~s', $html, $match));

        return $match[1];
    }
}
