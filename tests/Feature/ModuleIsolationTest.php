<?php

namespace Tests\Feature;

use App\Cms\Hooks;
use App\Cms\Install\Installer;
use App\Cms\Modules\ModuleManager;
use App\Models\ModuleRecord;
use Filament\Facades\Filament;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Bootstrap\LoadConfiguration;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Exceptions;
use Modules\BadBoot\Filament\Resources\WidgetResource;
use Modules\Blog\Filament\Resources\Posts\PostResource;
use RuntimeException;
use Tests\TestCase;

/**
 * Приложение загружается с модулями pages и blog, рядом с которыми включены сломанные модули.
 */
class ModuleIsolationTest extends TestCase
{
    use RefreshDatabase;

    protected string $path;

    public function createApplication(): Application
    {
        $files = new Filesystem;
        $root = dirname(__DIR__, 2);
        $this->path = sys_get_temp_dir().'/cms-isolation-'.uniqid();

        $files->copyDirectory($root.'/modules/pages', $this->path.'/pages');
        $files->copyDirectory($root.'/modules/blog', $this->path.'/blog');

        $this->makeModule('no-provider', ['provider' => 'Modules\\NoProvider\\MissingServiceProvider']);
        $this->makeModule('needs-broken', ['requires' => ['modules' => ['no-provider' => '^1.0']]]);
        $this->makeModule('bad-boot', ['provider' => 'Modules\\BadBoot\\BadBootServiceProvider']);

        $files->ensureDirectoryExists($this->path.'/bad-boot/src');
        $files->put($this->path.'/bad-boot/src/BadBootServiceProvider.php', <<<'PHP'
            <?php

            namespace Modules\BadBoot;

            use App\Cms\Modules\ModuleServiceProvider;
            use RuntimeException;

            class BadBootServiceProvider extends ModuleServiceProvider
            {
                public function bootModule(): void
                {
                    throw new RuntimeException('Ошибка в bootModule');
                }
            }
            PHP);

        // Раздел админки сам по себе исправен, но модуль, которому он принадлежит, не загрузился.
        $files->ensureDirectoryExists($this->path.'/bad-boot/src/Filament/Resources/Pages');
        $files->put($this->path.'/bad-boot/src/Filament/Resources/WidgetResource.php', <<<'PHP'
            <?php

            namespace Modules\BadBoot\Filament\Resources;

            use App\Models\User;
            use Filament\Resources\Resource;
            use Modules\BadBoot\Filament\Resources\Pages\ListWidgets;

            class WidgetResource extends Resource
            {
                protected static ?string $model = User::class;

                protected static ?string $slug = 'bad-boot-items';

                protected static ?string $navigationLabel = 'Раздел сломанного модуля';

                public static function canAccess(): bool
                {
                    return true;
                }

                public static function getPages(): array
                {
                    return ['index' => ListWidgets::route('/')];
                }
            }
            PHP);
        $files->put($this->path.'/bad-boot/src/Filament/Resources/Pages/ListWidgets.php', <<<'PHP'
            <?php

            namespace Modules\BadBoot\Filament\Resources\Pages;

            use Filament\Resources\Pages\ListRecords;
            use Modules\BadBoot\Filament\Resources\WidgetResource;

            class ListWidgets extends ListRecords
            {
                protected static string $resource = WidgetResource::class;
            }
            PHP);

        // То же, что в родительском методе, но папка и список модулей подменяются до их загрузки.
        $app = require $root.'/bootstrap/app.php';
        $this->traitsUsedByTest = class_uses_recursive(static::class);
        $app->afterBootstrapping(LoadConfiguration::class, fn () => config([
            'cms.modules_path' => $this->path,
            'cms.modules_override' => 'no-provider,needs-broken,bad-boot,pages,blog',
            'logging.default' => 'null',
        ]));
        $app->make(Kernel::class)->bootstrap();

        return $app;
    }

    protected function tearDown(): void
    {
        (new Filesystem)->deleteDirectory($this->path);

        parent::tearDown();
    }

    protected function makeModule(string $name, array $manifest): void
    {
        $files = new Filesystem;
        $files->ensureDirectoryExists($this->path.'/'.$name);
        $files->put($this->path.'/'.$name.'/module.json', json_encode($manifest + [
            'name' => $name,
            'title' => 'Модуль '.$name,
            'version' => '1.0.0',
        ]));
    }

    public function test_broken_modules_do_not_break_site_and_admin(): void
    {
        $this->get('/')->assertOk();
        $this->get('/blog')->assertOk();
        $this->actingAs($this->admin())->get('/admin')->assertOk();
        $this->actingAs($this->admin())->get('/admin/posts')->assertOk();

        $this->assertSame(
            ['no-provider', 'needs-broken', 'bad-boot'],
            array_keys(app(ModuleManager::class)->failures()),
        );
    }

    public function test_admin_sees_warning_about_broken_modules(): void
    {
        $this->actingAs($this->admin())->get('/admin')
            ->assertSee('Не удалось загрузить модули')
            ->assertSee('Модуль no-provider')
            ->assertSee('MissingServiceProvider')
            ->assertSee('не загружен модуль no-provider')
            ->assertSee('Ошибка в bootModule');

        $this->actingAs($this->admin())->get('/admin/modules')->assertOk()->assertSee('Ошибка в bootModule');

        $this->actingAs($this->userWithPermissions(['admin.access']))->get('/admin')
            ->assertOk()
            ->assertDontSee('Не удалось загрузить модули');
    }

    public function test_admin_has_no_sections_of_module_that_failed_to_boot(): void
    {
        $this->actingAs($this->admin())->get('/admin')
            ->assertOk()
            ->assertSee('Рубрики блога')
            ->assertDontSee('Раздел сломанного модуля');

        $this->assertNotContains(WidgetResource::class, Filament::getPanel('admin')->getResources());
        $this->assertContains(PostResource::class, Filament::getPanel('admin')->getResources());
    }

    public function test_module_error_is_logged_with_module_name(): void
    {
        Exceptions::fake();

        (new ModuleManager($this->app, app(Hooks::class), $this->path))->registerEnabled();

        Exceptions::assertReported(fn (RuntimeException $e) => str_contains($e->getMessage(), 'no-provider')
            && str_contains((string) $e->getPrevious()?->getMessage(), 'MissingServiceProvider'));
    }

    public function test_installer_does_not_hide_broken_default_module(): void
    {
        config(['cms.modules_override' => null, 'cms.default_modules' => ['bad-boot']]);
        app(ModuleManager::class)->flush();

        $this->expectExceptionMessage('Модуль bad-boot не загружен: Ошибка в bootModule');

        app(Installer::class)->install([
            'site_name' => 'Сайт',
            'admin_name' => 'Админ',
            'admin_email' => 'admin@example.test',
            'admin_password' => 'secret123',
        ]);
    }

    public function test_broken_module_can_be_disabled(): void
    {
        config(['cms.modules_override' => null]);
        ModuleRecord::query()->create(['name' => 'bad-boot', 'version' => '1.0.0', 'enabled' => true]);
        $manager = app(ModuleManager::class);
        $manager->flush();

        $this->assertTrue($manager->isEnabled('bad-boot'));
        $manager->disable('bad-boot');
        $this->assertFalse($manager->isEnabled('bad-boot'));
    }
}
