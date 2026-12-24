<?php

namespace Tests\Feature;

use App\Cms\Modules\ModuleManager;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Bootstrap\HandleExceptions;
use Illuminate\Foundation\Bootstrap\LoadConfiguration;
use PHPUnit\Framework\TestCase;

/**
 * Приложение загружается с нуля, как при обычном запросе: список модулей лежит в базе, кэш пуст.
 */
class ModuleBootTest extends TestCase
{
    protected string $database;

    protected function setUp(): void
    {
        parent::setUp();

        $this->database = sys_get_temp_dir().'/cms-boot-'.uniqid().'.sqlite';
        touch($this->database);
    }

    protected function tearDown(): void
    {
        unlink($this->database);
        HandleExceptions::flushState($this);

        parent::tearDown();
    }

    public function test_modules_are_loaded_when_cache_is_empty(): void
    {
        $app = $this->bootApplication();
        $app->make(Kernel::class)->call('migrate', ['--force' => true]);
        $app->make('db')->table('cms_modules')->insert(['name' => 'blog', 'version' => '1.0.0', 'enabled' => true]);
        $app->flush();

        // В новом процессе модели ещё не знают о базе, пока Laravel не загрузит свои провайдеры.
        Model::unsetConnectionResolver();
        $app = $this->bootApplication();

        $this->assertSame(['blog'], $app->make(ModuleManager::class)->enabledNames());
        $this->assertTrue($app->make('router')->getRoutes()->hasNamedRoute('blog.index'));
    }

    protected function bootApplication(): Application
    {
        $app = require dirname(__DIR__, 2).'/bootstrap/app.php';
        $app->afterBootstrapping(LoadConfiguration::class, fn () => config([
            'cms.installed' => true,
            'cms.modules_override' => null,
            'cache.default' => 'array',
            'database.default' => 'sqlite',
            'database.connections.sqlite.database' => $this->database,
        ]));
        $app->make(Kernel::class)->bootstrap();

        return $app;
    }
}
