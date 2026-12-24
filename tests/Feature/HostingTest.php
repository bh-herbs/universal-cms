<?php

namespace Tests\Feature;

use App\Cms\Subfolder;
use App\Cms\UploadLimit;
use App\Models\Menu;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** Особенности обычного хостинга. Полный прогон на Apache: scripts/test-hosting.sh. */
class HostingTest extends TestCase
{
    use RefreshDatabase;

    /** @return array<string, array{string, string, string, string}> адрес, скрипт => папка сайта, путь страницы */
    public static function addresses(): array
    {
        return [
            'домен на public/' => ['/blog?page=2', '/index.php', '', '/blog'],
            'домен на папку CMS' => ['/blog', '/public/index.php', '', '/blog'],
            'главная в корне' => ['/', '/public/index.php', '', '/'],
            'подпапка' => ['/cms/blog?page=2', '/cms/public/index.php', '/cms', '/blog'],
            'главная в подпапке' => ['/cms/', '/cms/public/index.php', '/cms', '/'],
            'адрес похож на public' => ['/cms/publications', '/cms/public/index.php', '/cms', '/publications'],
            'вложенная папка' => ['/a/b/blog', '/a/b/public/index.php', '/a/b', '/blog'],
            'папка с пробелом' => ['/my%20site/blog', '/my site/public/index.php', '/my%20site', '/blog'],
            'public в адресе' => ['/cms/public/blog', '/cms/public/index.php', '/cms/public', '/blog'],
        ];
    }

    #[DataProvider('addresses')]
    public function test_site_folder_is_detected(string $uri, string $script, string $folder, string $path): void
    {
        $server = Subfolder::fixServer([
            'HTTP_HOST' => 'example.com',
            'REQUEST_URI' => $uri,
            'SCRIPT_NAME' => $script,
            'PHP_SELF' => $script,
            'SCRIPT_FILENAME' => '/home/user/site'.$script,
        ]);
        $request = new Request(server: $server);

        $this->assertSame($folder, $request->getBaseUrl());
        $this->assertSame($path, $request->getPathInfo());
    }

    public function test_menu_links_lead_into_the_site_folder(): void
    {
        Menu::query()->create(['name' => 'Главное', 'location' => 'main', 'items' => [
            ['label' => 'Блог', 'url' => '/blog', 'children' => [['label' => 'Метка', 'url' => '#top']]],
            ['label' => 'Сайт', 'url' => 'https://example.com/about', 'children' => []],
            ['label' => 'CDN', 'url' => '//cdn.example.com/x', 'children' => []],
        ]]);

        $urls = fn () => array_column(cms_menu('main'), 'url');
        $this->assertSame(['/blog', 'https://example.com/about', '//cdn.example.com/x'], $urls());

        $this->app->instance('request', new Request(server: Subfolder::fixServer([
            'REQUEST_URI' => '/cms/', 'SCRIPT_NAME' => '/cms/public/index.php', 'SCRIPT_FILENAME' => '/home/user/cms/public/index.php',
        ])));

        $this->assertSame(['/cms/blog', 'https://example.com/about', '//cdn.example.com/x'], $urls());
        $this->assertSame('#top', cms_menu('main')[0]['children'][0]['url']);
    }

    public function test_upload_limit_follows_the_hosting(): void
    {
        $this->assertLessThanOrEqual(12 * 1024, UploadLimit::kilobytes());
        $this->assertGreaterThan(0, UploadLimit::kilobytes());

        $this->actingAs($this->admin())->get('/admin/media/create')->assertOk()->assertSee(UploadLimit::hint());
    }

    public function test_files_stay_closed_without_mod_rewrite(): void
    {
        $this->assertMatchesRegularExpression(
            '~<IfModule !mod_rewrite\.c>\s*Require all denied\s*</IfModule>~',
            (string) file_get_contents(base_path('.htaccess')),
        );
    }
}
