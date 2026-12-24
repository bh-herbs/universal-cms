<?php

namespace Tests\Feature;

use App\Cms\Update\Package;
use App\Cms\Update\Runtime\State;
use App\Cms\Update\UpdateProblem;
use App\Cms\Update\Updater;
use App\Filament\Pages\UpdateCms;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;
use ZipArchive;

/**
 * Обновление, пока сайт открыт: приём архива, проверка, распаковка, закрытие сайта. Что происходит дальше,
 * проверяют UpdateRunnerTest и docker/hosting/browser/update.py.
 */
class UpdateTest extends TestCase
{
    use RefreshDatabase;

    private string $storage;

    protected function setUp(): void
    {
        parent::setUp();
        // Рядом с сайтом: заодно проверяется перенос папок между storage и сайтом.
        $this->storage = base_path('storage/framework/testing/update-'.bin2hex(random_bytes(5)));
        File::makeDirectory($this->storage.'/framework/views', recursive: true);
        $this->app->useStoragePath($this->storage);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->storage);
        parent::tearDown();
    }

    /** @param  array<string, string|null>  $files  что изменить в архиве, null убирает файл */
    private function archive(string $version = '0.1.99', array $files = []): string
    {
        $files += [
            'universal-cms/config/cms.php' => "<?php return ['version' => '{$version}', 'php' => ['minimum' => '8.4.1']];",
            'universal-cms/vendor/autoload.php' => '<?php',
            'universal-cms/public/index.php' => '<?php // новый',
            'universal-cms/public/uploads/.htaccess' => 'x',
            'universal-cms/public/css/new.css' => '',
            'universal-cms/composer.lock' => '{"packages": [{"name": "a/b", "require": {"ext-json": "*"}}, {"name": "symfony/polyfill-other", "require": {"ext-other": "*"}}, {"name": "a/c", "require": {"ext-nosuch": "*"}}]}',
            'universal-cms/modules/blog/module.json' => '{"name": "blog", "title": "Blog", "version": "9.0.0", "requires": {"cms": "^0.1"}}',
            'universal-cms/modules/pages/module.json' => '{"name": "pages", "title": "Pages", "version": "0.0.1", "requires": {"cms": "^0.1"}}',
            'universal-cms/themes/default/theme.json' => '{"name": "default", "version": "9.0.0"}',
            'universal-cms/database/database.sqlite' => 'чужая база',
            'universal-cms/database/migrations/2030_01_01_000000_new.php' => "<?php Schema::create('brand_new', fn () => 1);",
            'universal-cms/storage/app/x.txt' => 'x',
            'universal-cms/.env' => 'APP_KEY=bad',
            'universal-cms/README.md' => 'readme',
        ];
        $path = $this->storage.'/archive-'.bin2hex(random_bytes(4)).'.zip';
        $zip = new ZipArchive;
        $zip->open($path, ZipArchive::CREATE);

        foreach (array_filter($files, fn (?string $content) => $content !== null) as $name => $content) {
            $zip->addFromString($name, $content);
        }

        $zip->close();

        return $path;
    }

    private function updater(): Updater
    {
        $this->app->forgetInstance(Updater::class);

        return $this->app->make(Updater::class);
    }

    /** Загружает архив и распаковывает его до конца. */
    private function prepare(string $archive): Updater
    {
        $updater = $this->updater();
        $updater->startUpload('universal-cms.zip', filesize($archive), '1');
        $updater->receive(new UploadedFile($archive, 'part', test: true), 0);
        $updater->finishUpload();

        for ($i = 0; $i < 200 && $updater->hasWork(); $i++) {
            // Ноль секунд: за раз распаковывается один файл.
            $updater->work(0);
        }

        return $updater;
    }

    public function test_only_people_with_the_permission_can_update(): void
    {
        $editor = $this->userWithPermissions(['admin.access', 'settings.manage', 'modules.manage']);
        $this->actingAs($editor)->get('/admin/update')->assertForbidden();
        $this->actingAs($editor)->post('/admin/update/upload', ['offset' => 0, 'part' => UploadedFile::fake()->create('part', 1)])->assertForbidden();
        $this->actingAs($this->userWithPermissions(['cms.update']))->post('/admin/update/upload', ['offset' => 0, 'part' => UploadedFile::fake()->create('part', 1)])->assertForbidden();
        $this->actingAs($this->userWithPermissions(['admin.access', 'cms.update']))->get('/admin/update')->assertOk();
        $this->actingAs($this->admin())->get('/admin/update')->assertOk()->assertSee(config('cms.releases_url'));
    }

    public function test_permission_is_checked_on_every_request_of_the_page(): void
    {
        $user = $this->userWithPermissions(['admin.access', 'cms.update']);
        $page = Livewire::actingAs($user)->test(UpdateCms::class);
        $user->roles()->first()->update(['permissions' => ['admin.access']]);
        $this->actingAs($user->fresh());

        $page->call('startUpload', 'a.zip', 10, '1')->assertForbidden();
    }

    public function test_guest_cannot_upload(): void
    {
        $this->post('/admin/update/upload', ['offset' => 0])->assertForbidden();
        $this->assertDirectoryDoesNotExist($this->storage.'/app/cms-update');
    }

    public function test_archive_arrives_in_parts_and_an_interrupted_upload_continues(): void
    {
        $archive = $this->archive();
        $content = file_get_contents($archive);
        $half = intdiv(strlen($content), 2);
        $send = fn (int $offset, string $part) => $this->postJson('/admin/update/upload', ['offset' => $offset, 'part' => UploadedFile::fake()->createWithContent('part', $part)]);

        $this->actingAs($this->admin());
        $this->assertSame(0, $this->updater()->startUpload('cms.zip', strlen($content), '1'));
        $send(0, substr($content, 0, $half))->assertOk()->assertJson(['received' => $half]);
        // Часть пришла второй раз: ответ потерялся по дороге.
        $send(0, substr($content, 0, $half))->assertOk()->assertJson(['received' => $half]);
        $send($half, $content)->assertStatus(422);

        // Тот же файл выбрали ещё раз.
        $this->assertSame($half, $this->updater()->startUpload('cms.zip', strlen($content), '1'));
        $this->assertThrowsProblem(fn () => $this->updater()->finishUpload());
        $send($half, substr($content, $half))->assertOk();
        $this->updater()->finishUpload();

        $this->assertSame(hash('sha256', $content), $this->updater()->state()->get('sha256'));
        $this->assertFileEquals($archive, $this->storage.'/app/cms-update/update.zip');
        // Лишняя часть уже никуда не попадёт.
        $send(strlen($content), 'x')->assertStatus(422);
        // Другой файл начинается сначала.
        $this->assertSame(0, $this->updater()->startUpload('other.zip', 100, '2'));
    }

    /** @return array<string, array{array<string, string|null>, string}> */
    public static function badArchives(): array
    {
        return [
            'исходный код с GitHub' => [['universal-cms/vendor/autoload.php' => null], 'not_release'],
            'чужой архив' => [['other/file.php' => 'x'], 'not_release'],
            'путь наружу' => [['universal-cms/../evil.php' => 'x'], 'path'],
            'путь Windows' => [['universal-cms/..\\evil.php' => 'x'], 'path'],
            'диск' => [['universal-cms/C:/evil.php' => 'x'], 'path'],
            'нет версии' => [['universal-cms/config/cms.php' => '<?php return [];'], 'not_release'],
        ];
    }

    #[DataProvider('badArchives')]
    public function test_bad_archive_is_refused(array $files, string $problem): void
    {
        $archive = $this->archive(files: $files);

        try {
            (new Package($archive))->inspect();
            $this->fail('Архив принят');
        } catch (UpdateProblem $e) {
            $this->assertStringStartsWith(strtok(__('update.problems.'.$problem), ':'), $e->getMessage());
        }
    }

    public function test_file_that_is_not_a_zip_is_refused_and_forgotten(): void
    {
        $updater = $this->updater();
        $this->assertThrowsProblem(fn () => $updater->startUpload('photo.png', 10, '1'));
        $updater->startUpload('cms.zip', 5, '1');
        $updater->receive(UploadedFile::fake()->createWithContent('part', 'hello'), 0);
        $this->assertThrowsProblem(fn () => $updater->finishUpload());
        $this->assertFileDoesNotExist($this->storage.'/app/cms-update/upload.part');
    }

    public function test_plan_keeps_what_belongs_to_the_site(): void
    {
        $updater = $this->prepare($this->archive());

        $this->assertSame('ready', $updater->stage());
        $items = array_column($updater->state()->get('items'), null, 'path');

        $this->assertSame(['path' => 'vendor', 'type' => 'dir', 'existed' => true], $items['vendor']);
        $this->assertSame(['path' => 'public/index.php', 'type' => 'file', 'existed' => true], $items['public/index.php']);
        $this->assertArrayHasKey('database/migrations', $items);
        $this->assertArrayHasKey('modules/blog', $items);
        // На сайте более новый модуль, свои файлы и своя база.
        foreach (['modules/pages', 'public/uploads', 'storage', '.env', 'database/database.sqlite'] as $path) {
            $this->assertArrayNotHasKey($path, $items);
        }
        // Проба на число файлов за собой убирает.
        $this->assertDirectoryDoesNotExist($this->storage.'/app/cms-update/trash/probe');
    }

    public function test_requirements_are_checked_before_the_start(): void
    {
        $problems = implode(' ', $this->prepare($this->archive())->problems());
        $this->assertStringContainsString('nosuch', $problems);
        $this->assertStringNotContainsString('other', $problems);

        $lock = ['universal-cms/composer.lock' => '{"packages": []}'];
        $this->assertSame([], $this->prepare($this->archive(files: $lock))->problems());
        $this->assertStringContainsString(config('cms.version'), $this->prepare($this->archive(config('cms.version'), $lock))->problems()[0]);
        $this->assertStringContainsString('99.0', $this->prepare($this->archive(files: $lock + [
            'universal-cms/config/cms.php' => "<?php return ['version' => '0.1.99', 'php' => ['minimum' => '99.0']];",
        ]))->problems()[0]);

        // Модуль блога не готов к новой версии, а о выключенных модулях молчим.
        $problems = $this->prepare($this->archive('0.2.0', $lock + ['universal-cms/modules/pages/module.json' => '{"name": "pages", "title": "Pages", "version": "9.0.0", "requires": {"cms": "^0.2"}}']))->problems();
        $this->assertCount(1, $problems);
        $this->assertStringContainsString('^0.1', $problems[0]);
    }

    public function test_files_changed_by_the_owner_are_listed(): void
    {
        $release = base_path('release.json');
        $this->assertFileDoesNotExist($release);

        try {
            File::put($release, json_encode(['version' => config('cms.version'), 'files' => [
                'README.md' => 'другая сумма', 'public/index.php' => md5_file(base_path('public/index.php')), 'modules/pages/module.json' => 'другая, но модуль не заменяется',
                'public/css/deleted-by-the-owner.css' => 'x',
            ]]));
            $updater = $this->prepare($this->archive());
            $this->assertSame(['README.md'], $updater->state()->get('changed'));
            $this->assertStringContainsString('README.md', $updater->warnings()[0]);

            // Суммы от другой версии ничего не говорят.
            File::put($release, json_encode(['version' => '0.0.9', 'files' => ['README.md' => 'x']]));
            $this->assertSame([], $this->prepare($this->archive())->state()->get('changed'));
        } finally {
            File::delete($release);
        }
    }

    public function test_dependency_of_a_module_is_checked_against_the_new_version(): void
    {
        $info = ['version' => '0.1.99', 'modules' => ['blog' => ['version' => '9.0.0', 'requires' => ['cms' => '^0.1', 'modules' => ['pages' => '^5.0', 'nosuch' => '*']]]]];

        $this->assertCount(2, Package::moduleProblems($info, app('App\Cms\Modules\ModuleManager')));
    }

    public function test_page_shows_the_checksum_and_closes_the_site_only_after_the_button(): void
    {
        $archive = $this->archive(files: ['universal-cms/composer.lock' => '{"packages": []}']);
        $sha256 = hash_file('sha256', $archive);
        $this->prepare($archive);
        $gate = $this->storage.'/framework/maintenance.php';

        $page = Livewire::actingAs($this->admin())->test(UpdateCms::class)
            ->assertSee($sha256)->assertSee('0.1.99')->assertSee(config('cms.version'))->assertSee(config('cms.releases_url'));
        $this->assertFileDoesNotExist($gate);
        $this->assertNull($this->updater()->state()->get('heartbeat'));

        $page->callAction('begin')->assertRedirect(url('/').'?cms-update=1');
        $state = new State($this->storage.'/app/cms-update');
        $this->assertFileExists($gate);
        $this->assertFileExists($this->storage.'/framework/down');
        $this->assertSame('update', $state->get('stage'));
        $this->assertEqualsWithDelta(time(), $state->get('heartbeat'), 5);
        $this->assertContains('users', $state->get('tables')['own']);
        $this->assertContains('brand_new', $state->get('tables')['new']);

        // Ключ знает только браузер администратора, на диске его хеш.
        $cookie = collect(app('cookie')->getQueuedCookies())->first(fn ($cookie) => $cookie->getName() === 'cms_update');
        $this->assertTrue($cookie->isHttpOnly());
        $this->assertSame('strict', $cookie->getSameSite());
        $this->assertSame(hash('sha256', $cookie->getValue()), $state->get('key'));
        $this->assertStringNotContainsString($cookie->getValue(), file_get_contents($this->storage.'/app/cms-update/state.json'));

        // Пока идёт обновление, начать другое нельзя.
        $this->assertThrowsProblem(fn () => $this->updater()->startUpload('cms.zip', 10, '1'));
        $this->assertThrowsProblem(fn () => $this->updater()->forget());
    }

    public function test_site_does_not_close_when_there_is_a_problem(): void
    {
        $updater = $this->prepare($this->archive('0.0.1'));

        $this->assertThrowsProblem(fn () => $updater->begin('/admin/update'));
        $this->assertFileDoesNotExist($this->storage.'/framework/maintenance.php');
        $this->assertFileDoesNotExist($this->storage.'/framework/down');
    }

    public function test_archive_can_be_removed(): void
    {
        $updater = $this->prepare($this->archive());
        $updater->forget();

        for ($i = 0; $i < 200 && $updater->hasWork(); $i++) {
            $updater->work(0);
        }

        $this->assertNull($updater->stage());
        $this->assertEqualsCanonicalizing(['.', '..', '.gitignore', '.htaccess', 'lock', 'state.json'], scandir($this->storage.'/app/cms-update'));
    }

    public function test_after_an_update_the_backup_stays_until_it_is_deleted(): void
    {
        $updater = $this->prepare($this->archive());
        File::ensureDirectoryExists($this->storage.'/app/cms-update/old/app');
        File::ensureDirectoryExists($this->storage.'/app/cms-update/database');
        $updater->state()->save(['stage' => 'done', 'from' => '0.1.3', 'to' => '0.1.99']);
        $updater->work();

        $this->assertDirectoryDoesNotExist($this->storage.'/app/cms-update/new');
        $this->assertTrue($updater->hasBackup());
        Livewire::actingAs($this->admin())->test(UpdateCms::class)->assertSee('0.1.99')->assertActionVisible('forget')->callAction('forget');
        $this->updater()->work();
        $this->assertDirectoryDoesNotExist($this->storage.'/app/cms-update/old');
        $this->assertDirectoryDoesNotExist($this->storage.'/app/cms-update/database');
    }

    public function test_page_tells_why_the_update_was_rolled_back(): void
    {
        $this->updater()->state()->save(['stage' => 'undone', 'to' => '0.1.99', 'reason' => 'Не удалась <миграция>']);

        $this->actingAs($this->admin())->get('/admin/update')->assertOk()->assertSee('Не удалась <миграция>')->assertDontSee('<миграция>', false);
    }

    private function assertThrowsProblem(callable $callback): void
    {
        try {
            $callback();
        } catch (UpdateProblem $e) {
            $this->assertNotSame('', $e->getMessage());

            return;
        }

        $this->fail('Ошибки нет');
    }
}
