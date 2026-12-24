<?php

namespace Tests\Feature;

use App\Cms\Hooks;
use App\Cms\Modules\ModuleManager;
use App\Models\ModuleRecord;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use RuntimeException;
use Tests\TestCase;
use ZipArchive;

class ModuleManagerTest extends TestCase
{
    use RefreshDatabase;

    protected string $path;

    /** Папка, из которой собираются архивы модулей. */
    protected string $source;

    protected ModuleManager $manager;

    protected function setUp(): void
    {
        parent::setUp();

        // Состояние модулей берём из базы, а не из CMS_MODULES.
        config(['cms.modules_override' => null]);

        $this->path = sys_get_temp_dir().'/cms-modules-'.uniqid();
        $this->source = sys_get_temp_dir().'/cms-src-'.uniqid();
        File::ensureDirectoryExists($this->path);
        $this->manager = new ModuleManager($this->app, app(Hooks::class), $this->path);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->path);
        File::deleteDirectory($this->source);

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
        $this->makeModule('gallery', [], $this->source.'/gallery');

        $this->manager->installFromZip($this->zip($this->source));
        $this->assertSame('1.0.0', $this->manager->get('gallery')->version());

        // Та же версия повторно не ставится.
        try {
            $this->manager->installFromZip($this->zip($this->source));
            $this->fail('Повторная установка той же версии должна быть запрещена');
        } catch (RuntimeException) {
        }

        $this->makeModule('gallery', ['version' => '1.1.0'], $this->source.'/gallery');
        $this->manager->installFromZip($this->zip($this->source));
        $this->assertSame('1.1.0', $this->manager->get('gallery')->version());
    }

    public function test_zip_for_another_core_version_keeps_old_version(): void
    {
        $this->installAndEnableGallery();

        $this->assertUpdateFails(['version' => '2.0.0', 'requires' => ['cms' => '^9.0']], 'нужна версия ядра ^9.0');
        $this->assertOldGalleryWorks();
    }

    public function test_core_module_cannot_be_replaced_from_zip(): void
    {
        $dir = $this->makeModule('gallery', ['core' => true]);
        File::put($dir.'/marker.txt', 'ядро');

        // Архив новее и сам себя ядровым не называет.
        $this->assertUpdateFails(['version' => '2.0.0'], 'входит в ядро');

        $this->assertSame('1.0.0', $this->manager->get('gallery')->version());
        $this->assertTrue($this->manager->get('gallery')->isCore());
        $this->assertSame('ядро', File::get($dir.'/marker.txt'));
        $this->assertSame(['gallery'], $this->moduleDirs());
    }

    public function test_zip_without_required_module_is_rejected(): void
    {
        $this->installAndEnableGallery();

        $this->assertUpdateFails(['version' => '2.0.0', 'requires' => ['modules' => ['shop' => '^1.0']]], 'не установлен модуль shop');
        $this->assertOldGalleryWorks();
    }

    public function test_module_can_be_installed_before_its_dependency_is_enabled(): void
    {
        $this->makeModule('shop');
        $this->makeModule('gallery', ['requires' => ['modules' => ['shop' => '^1.0']]], $this->source.'/gallery');

        $this->manager->installFromZip($this->zip($this->source));

        $this->assertNotNull($this->manager->find('gallery'));
        $this->assertFalse($this->manager->isEnabled('gallery'));
    }

    public function test_zip_with_failing_migration_restores_old_version(): void
    {
        $this->installAndEnableGallery();

        // Первая новая миграция выполняется, вторая падает: откатиться должна только новая.
        $this->makeMigration('2026_02_01_000000_create_gallery_albums', "Schema::create('gallery_albums', fn (\$table) => \$table->id());", "Schema::drop('gallery_albums');");
        $this->makeMigration('2026_02_02_000000_break', "throw new RuntimeException('Миграция сломана');");

        $this->assertUpdateFails(['version' => '1.1.0'], 'Миграция сломана');
        $this->assertOldGalleryWorks();
        $this->assertFalse(Schema::hasTable('gallery_albums'));

        // Исправленная версия после этого ставится как обычно.
        File::delete($this->source.'/gallery/database/migrations/2026_02_02_000000_break.php');
        $this->makeModule('gallery', ['version' => '1.1.1'], $this->source.'/gallery');
        $this->manager->installFromZip($this->zip($this->source));

        $this->assertSame('1.1.1', ModuleRecord::query()->find('gallery')->version);
        $this->assertTrue(Schema::hasTable('gallery_albums'));
        $this->assertSame(1, DB::table('gallery_items')->count());
        $this->assertSame(['gallery'], $this->moduleDirs());
    }

    public function test_first_failing_migration_does_not_roll_back_old_tables(): void
    {
        $this->installAndEnableGallery();
        $this->makeMigration('2026_02_03_000000_break_first', "throw new RuntimeException('Миграция сломана');");

        $this->assertUpdateFails(['version' => '1.1.0'], 'Миграция сломана');
        $this->assertOldGalleryWorks();
    }

    public function test_failed_copy_restores_old_version(): void
    {
        $this->installAndEnableGallery();

        $target = $this->path.'/gallery';
        $files = File::partialMock();
        $files->shouldReceive('moveDirectory')->andReturnUsing(
            fn ($from, $to) => ! (str_contains($from, 'module-') && $to === $target) && @rename($from, $to),
        );
        $files->shouldReceive('copyDirectory')->andReturnUsing(fn ($from, $to) => mkdir($to) && false);

        $this->assertUpdateFails(['version' => '1.1.0'], 'не удалось скопировать файлы');
        $this->assertOldGalleryWorks();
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

    /** Модуль gallery 1.0.0: установлен из архива, включён, в таблице одна запись. */
    protected function installAndEnableGallery(): void
    {
        $this->makeModule('gallery', [], $this->source.'/gallery');
        $this->manager->installFromZip($this->zip($this->source));
        $this->manager->enable('gallery');
        DB::table('gallery_items')->insert(['id' => 1]);
    }

    protected function assertUpdateFails(array $manifest, string $message): void
    {
        $this->makeModule('gallery', $manifest, $this->source.'/gallery');

        try {
            $this->manager->installFromZip($this->zip($this->source));
        } catch (RuntimeException $e) {
            $this->assertStringContainsString($message, $e->getMessage());

            return;
        }

        $this->fail('Обновление должно было завершиться ошибкой');
    }

    protected function assertOldGalleryWorks(): void
    {
        $this->assertSame('1.0.0', $this->manager->get('gallery')->version());
        $this->assertSame('1.0.0', ModuleRecord::query()->find('gallery')->version);
        $this->assertTrue($this->manager->isEnabled('gallery'));
        $this->assertSame(1, DB::table('gallery_items')->count(), 'Данные прежней версии должны сохраниться');
        $this->assertSame(['gallery'], $this->moduleDirs(), 'Резервная копия не должна оставаться в папке модулей');
    }

    /** @return array<int, string> все папки в modules/, включая скрытые */
    protected function moduleDirs(): array
    {
        return array_values(array_diff(scandir($this->path), ['.', '..']));
    }

    protected function makeMigration(string $name, string $up, string $down = ''): void
    {
        File::put($this->source.'/gallery/database/migrations/'.$name.'.php', <<<PHP
            <?php

            use Illuminate\Database\Migrations\Migration;
            use Illuminate\Support\Facades\Schema;

            return new class extends Migration
            {
                public function up(): void
                {
                    {$up}
                }

                public function down(): void
                {
                    {$down}
                }
            };
            PHP);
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
