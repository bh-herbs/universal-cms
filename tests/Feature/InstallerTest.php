<?php

namespace Tests\Feature;

use App\Cms\Install\Installer;
use App\Cms\Modules\ModuleManager;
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
        $this->get('/install')->assertOk()->assertSee('Установка CMS')->assertSee('PHP 8.4.0 или новее');
    }

    public function test_installer_warns_about_php_without_security_fixes(): void
    {
        config(['cms.php.secure' => [PHP_MAJOR_VERSION.'.'.PHP_MINOR_VERSION => '99.0.0']]);
        $this->get('/install')->assertOk()->assertSee('выпуска безопасности PHP');

        config(['cms.php.secure' => [PHP_MAJOR_VERSION.'.'.PHP_MINOR_VERSION => '1.0.0']]);
        $this->get('/install')->assertOk()->assertDontSee('выпуска безопасности PHP');
    }

    public function test_installer_sets_up_site_with_sqlite(): void
    {
        $this->post('/install', [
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

        // Повторно установить нельзя.
        $this->get('/install')->assertRedirect('/');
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
