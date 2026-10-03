<?php

namespace Tests\Feature;

use App\Cms\Hooks;
use App\Cms\Modules\ModuleManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use RuntimeException;
use Tests\TestCase;
use ZipArchive;

class ModuleManagerTest extends TestCase
{
    use RefreshDatabase;

    protected string $path;

    protected ModuleManager $manager;

    protected function setUp(): void
    {
        parent::setUp();

        // Состояние модулей берём из базы, а не из CMS_MODULES.
        config(['cms.modules_override' => null]);

        $this->path = sys_get_temp_dir().'/cms-modules-'.uniqid();
        File::ensureDirectoryExists($this->path);
        $this->manager = new ModuleManager($this->app, app(Hooks::class), $this->path);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->path);

        parent::tearDown();
    }

    protected function makeModule(string $name, array $manifest = [], ?string $dir = null): string
    {
        $dir ??= $this->path.'/'.$name;
        File::ensureDirectoryExists($dir.'/database/migrations');
        File::put($dir.'/module.json', json_encode($manifest + [
            'name' => $name,
            'title' => ucfirst($name),
            'version' => '1.0.0',
            'requires' => ['cms' => '^0.1'],
        ]));

        $table = str_replace('-', '_', $name).'_items';
        File::put($dir."/database/migrations/2026_01_01_000000_create_{$table}.php", <<<PHP
            <?php

            use Illuminate\Database\Migrations\Migration;
            use Illuminate\Database\Schema\Blueprint;
            use Illuminate\Support\Facades\Schema;

            return new class extends Migration
            {
                public function up(): void
                {
                    Schema::create('{$table}', fn (Blueprint \$table) => \$table->id());
                }

                public function down(): void
                {
                    Schema::dropIfExists('{$table}');
                }
            };
            PHP);

        return $dir;
    }

    public function test_enable_disable_and_uninstall_module(): void
    {
        $this->makeModule('shop');

        $this->manager->enable('shop');
        $this->assertTrue($this->manager->isEnabled('shop'));
        $this->assertTrue(Schema::hasTable('shop_items'));

        $this->manager->disable('shop');
        $this->assertFalse($this->manager->isEnabled('shop'));
        $this->assertTrue(Schema::hasTable('shop_items'), 'Отключение не должно удалять данные');

        $this->manager->uninstall('shop', deleteFiles: true);
        $this->assertFalse(Schema::hasTable('shop_items'));
        $this->assertDirectoryDoesNotExist($this->path.'/shop');
    }

    public function test_incompatible_core_version_blocks_enabling(): void
    {
        $this->makeModule('future', ['requires' => ['cms' => '^9.0']]);

        $this->assertNotEmpty($this->manager->compatibilityProblems($this->manager->get('future')));
        $this->expectException(RuntimeException::class);
        $this->manager->enable('future');
    }

    public function test_dependencies_must_be_enabled_first_and_cannot_be_disabled_while_used(): void
    {
        $this->makeModule('shop');
        $this->makeModule('delivery', ['requires' => ['cms' => '^0.1', 'modules' => ['shop' => '^1.0']]]);

        try {
            $this->manager->enable('delivery');
            $this->fail('Модуль включился без зависимости');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('shop', $e->getMessage());
        }

        $this->manager->enable('shop');
        $this->manager->enable('delivery');
        $this->assertSame(['shop', 'delivery'], array_keys($this->manager->enabled()));

        $this->expectException(RuntimeException::class);
        $this->manager->disable('shop');
    }

    public function test_module_is_installed_and_updated_from_zip(): void
    {
        $source = sys_get_temp_dir().'/cms-src-'.uniqid();
        $this->makeModule('gallery', [], $source.'/gallery');

        $this->manager->installFromZip($this->zip($source));
        $this->assertSame('1.0.0', $this->manager->get('gallery')->version());

        // Та же версия повторно не ставится.
        try {
            $this->manager->installFromZip($this->zip($source));
            $this->fail('Повторная установка той же версии должна быть запрещена');
        } catch (RuntimeException) {
        }

        $this->makeModule('gallery', ['version' => '1.1.0'], $source.'/gallery');
        $this->manager->installFromZip($this->zip($source));
        $this->assertSame('1.1.0', $this->manager->get('gallery')->version());

        File::deleteDirectory($source);
    }

    public function test_zip_with_path_traversal_is_rejected(): void
    {
        $zipPath = sys_get_temp_dir().'/evil-'.uniqid().'.zip';
        $zip = new ZipArchive;
        $zip->open($zipPath, ZipArchive::CREATE);
        $zip->addFromString('module.json', json_encode(['name' => 'evil', 'title' => 'Evil', 'version' => '1.0.0']));
        $zip->addFromString('../../evil.php', '<?php echo 1;');
        $zip->close();

        try {
            $this->manager->installFromZip($zipPath);
            $this->fail('Архив с выходом за пределы папки должен быть отклонён');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('Недопустимый путь', $e->getMessage());
        } finally {
            @unlink($zipPath);
        }

        $this->assertDirectoryDoesNotExist($this->path.'/evil');
    }

    public function test_invalid_manifest_is_ignored(): void
    {
        File::ensureDirectoryExists($this->path.'/broken');
        File::put($this->path.'/broken/module.json', '{"name": "Broken Name!"}');
        $this->makeModule('good');

        $this->assertSame(['good'], array_keys($this->manager->all()));
    }

    protected function zip(string $sourceDir): string
    {
        $zipPath = sys_get_temp_dir().'/module-'.uniqid().'.zip';
        $zip = new ZipArchive;
        $zip->open($zipPath, ZipArchive::CREATE);

        foreach (File::allFiles($sourceDir) as $file) {
            $zip->addFile($file->getPathname(), $file->getRelativePathname());
        }

        $zip->close();

        return $zipPath;
    }
}
