<?php

namespace Tests\Feature;

use App\Cms\Hooks;
use App\Cms\Install\Installer;
use App\Cms\Modules\ModuleManager;
use App\Cms\Settings;
use App\Models\Menu;
use App\Models\User;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

class InstallerTest extends TestCase
{
    protected string $tmp;

    protected function setUp(): void
    {
        parent::setUp();

        // Не установленная CMS: флаг, .env и база живут во временной папке.
        $this->tmp = sys_get_temp_dir().'/cms-install-'.uniqid();
        File::ensureDirectoryExists($this->tmp.'/storage/app');
        File::ensureDirectoryExists($this->tmp.'/database');
        File::put($this->tmp.'/.env', "APP_NAME=Laravel\nDB_CONNECTION=sqlite\n");

        $this->app->useStoragePath($this->tmp.'/storage');
        $this->app->useEnvironmentPath($this->tmp);

        config([
            'cms.installed' => null,
            'cms.modules_override' => null,
            'cms.sqlite_path' => $this->tmp.'/database/database.sqlite',
        ]);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->tmp);

        parent::tearDown();
    }

    public function test_site_redirects_to_installer_until_installed(): void
    {
        $this->get('/')->assertRedirect(route('install.show'));
        $this->get('/admin')->assertRedirect(route('install.show'));
        $this->get('/install?lang=ru')->assertOk()->assertSee('Установка CMS')->assertSee('PHP 8.4.1 или новее');
    }

    public function test_installer_language_comes_from_browser_or_link(): void
    {
        $visit = fn (string $url, string $languages) => $this->withHeader('Accept-Language', $languages)->get($url)->assertOk();

        $visit('/install', 'ru-RU,ru;q=0.9,en;q=0.8')->assertSee('Установка CMS')->assertSee('name="locale" value="ru"', false);
        $visit('/install', 'uz-UZ,uz;q=0.9,ru;q=0.8')->assertSee('CMS’ni o‘rnatish')->assertSee('<html lang="uz">', false);
        $visit('/install', 'en-US')->assertSee('Install the CMS');
        $visit('/install', 'de-DE,de;q=0.9')->assertSee('Install the CMS')->assertDontSee('Установка');
        $visit('/install?lang=uz', 'ru')->assertSee('CMS’ni o‘rnatish');
        $visit('/install?lang=xx', 'ru')->assertSee('Установка CMS');
        $visit('/install?lang[]=ru', 'en')->assertSee('Install the CMS');
    }

    public function test_installer_errors_are_in_selected_language(): void
    {
        $messages = [
            'en' => 'The site name field is required.',
            'ru' => 'Заполните поле «Название сайта».',
            'uz' => '«Sayt nomi» maydonini to‘ldiring.',
        ];

        foreach ($messages as $locale => $message) {
            $this->post('/install', ['locale' => $locale, 'db_connection' => 'sqlite'])->assertSessionHasErrors(['site_name' => $message]);
        }
    }

    public function test_installer_warns_about_php_without_security_fixes(): void
    {
        config(['cms.php.secure' => [PHP_MAJOR_VERSION.'.'.PHP_MINOR_VERSION => '99.0.0']]);
        $this->get('/install?lang=ru')->assertOk()->assertSee('выпуска безопасности PHP');

        config(['cms.php.secure' => [PHP_MAJOR_VERSION.'.'.PHP_MINOR_VERSION => '1.0.0']]);
        $this->get('/install?lang=ru')->assertOk()->assertDontSee('выпуска безопасности PHP');
    }

    public function test_installer_sets_up_site_with_sqlite(): void
    {
        $this->post('/install', [
            'locale' => 'ru',
            'site_name' => 'Сайт компании',
            'db_connection' => 'sqlite',
            'admin_name' => 'Бахтиёр',
            'admin_email' => 'owner@example.com',
            'admin_password' => 'secret-password',
            'admin_password_confirmation' => 'secret-password',
        ])->assertRedirect('/admin');

        $this->assertTrue(Installer::isInstalled());
        $this->assertAuthenticated();

        $user = User::query()->where('email', 'owner@example.com')->firstOrFail();
        $this->assertTrue($user->hasPermission('modules.manage'));

        $modules = app(ModuleManager::class);
        $this->assertTrue($modules->isEnabled('pages'));
        $this->assertTrue($modules->isEnabled('blog'));

        $this->assertSame(['Главная', 'О сайте', 'Блог'], array_column(Menu::query()->where('location', 'main')->value('items'), 'label'));

        $env = File::get($this->tmp.'/.env');
        $this->assertStringContainsString('DB_CONNECTION=sqlite', $env);
        $this->assertStringContainsString('APP_NAME="Сайт компании"', $env);
        $this->assertStringContainsString('APP_DEBUG=false', $env);
        $this->assertStringContainsString('APP_LOCALE=ru', $env);
        $this->assertSame('ru', app(Settings::class)->get('locale'));

        // Повторно установить нельзя.
        $this->get('/install')->assertRedirect('/');
    }

    public function test_modules_take_part_in_the_installation(): void
    {
        $calls = [];
        $hooks = app(Hooks::class);
        $hooks->on('cms.installed', function (mixed ...$args) use (&$calls): void {
            $calls[] = array_map(get_debug_type(...), $args);
        });
        $hooks->addFilter('install.menu_items', function (mixed ...$args) use (&$calls): array {
            $calls[] = array_map(get_debug_type(...), $args);

            return [...$args[0], ['label' => 'Своё', 'url' => '/mine', 'new_tab' => false, 'children' => []]];
        }, 100);

        $this->post('/install', [
            'locale' => 'ru', 'site_name' => 'Сайт', 'db_connection' => 'sqlite', 'admin_name' => 'Имя', 'admin_email' => 'owner@example.com',
            'admin_password' => 'secret-password', 'admin_password_confirmation' => 'secret-password',
        ])->assertRedirect('/admin');

        $this->assertSame([[User::class], ['array']], $calls);
        $this->assertContains('Своё', array_column(Menu::query()->where('location', 'main')->value('items'), 'label'));
    }

    public function test_installer_reports_bad_database_credentials(): void
    {
        $this->from('/install')->post('/install', [
            'site_name' => 'Сайт',
            'db_connection' => 'mysql',
            'db_host' => '127.0.0.1',
            'db_port' => 1,
            'db_database' => 'cms',
            'db_username' => 'nobody',
            'admin_name' => 'Админ',
            'admin_email' => 'admin@example.com',
            'admin_password' => 'secret-password',
            'admin_password_confirmation' => 'secret-password',
        ])->assertRedirect('/install')->assertSessionHasErrors('db_database');

        $this->assertFalse(Installer::isInstalled());
    }
}
