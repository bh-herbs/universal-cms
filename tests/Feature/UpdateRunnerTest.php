<?php

namespace Tests\Feature;

use App\Cms\Update\Runtime\DatabaseCopy;
use App\Cms\Update\Runtime\Runner;
use App\Cms\Update\Runtime\State;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use PDO;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** Замена файлов, копия базы и возврат к прежней версии на маленьком сайте из нескольких файлов. */
class UpdateRunnerTest extends TestCase
{
    private const TABLES = ['upd_rows', 'upd_pair', 'upd_plain', 'upd_guest', 'upd_changed', 'upd_new'];

    private string $base;

    protected function setUp(): void
    {
        parent::setUp();
        $this->base = sys_get_temp_dir().'/cms-runner-'.bin2hex(random_bytes(5));

        foreach ([
            'app/old.php' => 'old app', 'public/index.php' => 'old index', 'public/uploads/photo.txt' => 'photo', 'config/app.php' => 'old config', 'artisan' => 'old artisan',
            'storage/framework/cache/data/x' => 'x', 'storage/framework/maintenance.php' => 'gate', 'storage/framework/down' => '{}',
            'storage/app/cms-update/new/app/new.php' => 'new app', 'storage/app/cms-update/new/public/index.php' => 'new index', 'storage/app/cms-update/new/public/added.css' => 'added',
            // Новая версия не запускается.
            'storage/app/cms-update/new/vendor/autoload.php' => '<?php throw new RuntimeException("broken release");',
            'storage/app/cms-update/new/artisan' => 'new artisan',
        ] as $path => $content) {
            File::ensureDirectoryExists(dirname($this->base.'/'.$path));
            file_put_contents($this->base.'/'.$path, $content);
        }
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->base);

        if (DB::connection()->getDriverName() !== 'sqlite') {
            $this->drop(DB::connection()->getPdo());
        }

        parent::tearDown();
    }

    private function state(array $values = []): State
    {
        $state = new State($this->base.'/storage/app/cms-update');

        if ($values) {
            $state->save($values + [
                'stage' => 'update', 'position' => array_search('files', Runner::STEPS['update'], true), 'cursor' => [], 'heartbeat' => time(), 'migrated' => false,
                'texts' => ['step_failed' => ':step / :reason', 'timeout' => 'timeout', 'interrupted' => 'interrupted'],
                'items' => [
                    ['path' => 'app', 'type' => 'dir', 'existed' => true], ['path' => 'vendor', 'type' => 'dir', 'existed' => false], ['path' => 'artisan', 'type' => 'file', 'existed' => true],
                    ['path' => 'public/index.php', 'type' => 'file', 'existed' => true], ['path' => 'public/added.css', 'type' => 'file', 'existed' => false],
                ],
            ]);
        }

        return $state;
    }

    private function step(int $times = 1): State
    {
        for ($i = 0; $i < $times; $i++) {
            (new Runner($this->base, $this->base.'/storage/app/cms-update'))->step();
        }

        return $this->state();
    }

    private function assertOldSite(): void
    {
        $this->assertSame('old app', file_get_contents($this->base.'/app/old.php'));
        $this->assertFileDoesNotExist($this->base.'/app/new.php');
        $this->assertSame('old index', file_get_contents($this->base.'/public/index.php'));
        $this->assertSame('old artisan', file_get_contents($this->base.'/artisan'));
        $this->assertFileDoesNotExist($this->base.'/public/added.css');
        $this->assertDirectoryDoesNotExist($this->base.'/vendor');
        $this->assertSame('photo', file_get_contents($this->base.'/public/uploads/photo.txt'));
        $this->assertFileDoesNotExist($this->base.'/storage/framework/maintenance.php');
        $this->assertFileDoesNotExist($this->base.'/storage/framework/down');
    }

    public function test_files_are_replaced_and_come_back_when_the_new_version_fails(): void
    {
        $this->state(['stage' => 'update']);
        $state = $this->step();

        $this->assertSame('migrate', Runner::STEPS['update'][$state->get('position')]);
        $this->assertSame('new app', file_get_contents($this->base.'/app/new.php'));
        $this->assertFileDoesNotExist($this->base.'/app/old.php');
        $this->assertSame('new index', file_get_contents($this->base.'/public/index.php'));
        $this->assertSame('photo', file_get_contents($this->base.'/public/uploads/photo.txt'));
        $this->assertSame('old config', file_get_contents($this->base.'/config/app.php'));
        $this->assertFileDoesNotExist($this->base.'/storage/framework/cache/data/x');

        $state = $this->step();
        $this->assertSame('undo', $state->get('stage'));
        $this->assertStringContainsString('broken release', $state->get('reason'));
        $this->assertSame('undone', $this->step(3)->get('stage'));
        $this->assertOldSite();
    }

    /** @return array<string, array{int}> */
    public static function breaks(): array
    {
        return ['до первой части' => [0], 'после первой' => [1], 'после второй' => [2], 'после третьей' => [3], 'после четвёртой' => [4], 'после всех' => [5]];
    }

    #[DataProvider('breaks')]
    public function test_a_break_while_replacing_files_is_continued_and_can_be_undone(int $done): void
    {
        // Сделано больше, чем записано в состоянии: процесс убили между заменой и записью.
        $full = $this->state(['stage' => 'update'])->get('items');
        $this->state(['stage' => 'update', 'items' => array_slice($full, 0, $done)]);
        $done && $this->step();
        $this->state(['stage' => 'update', 'items' => $full, 'running' => ['step' => 'files', 'tries' => 0]]);

        $state = $this->step();
        $this->assertSame('migrate', Runner::STEPS['update'][$state->get('position')]);
        $this->assertSame('new app', file_get_contents($this->base.'/app/new.php'));
        $this->assertSame('new index', file_get_contents($this->base.'/public/index.php'));

        // Возврат тоже оборвали: начинаем его ещё раз с самого начала.
        $state->save(['stage' => 'undo', 'position' => 0, 'cursor' => [], 'running' => null]);
        $this->step();
        $this->state()->save(['stage' => 'undo', 'position' => 0, 'cursor' => [], 'running' => ['step' => 'undoFiles', 'tries' => 0]]);
        $this->assertSame('undone', $this->step(3)->get('stage'));
        $this->assertOldSite();
    }

    public function test_a_broken_migration_is_not_repeated(): void
    {
        $this->state(['stage' => 'update']);
        $this->step();
        $this->state()->save(['running' => ['step' => 'migrate', 'tries' => 0, 'error' => 'Allowed memory size']]);

        $state = $this->step();
        $this->assertSame('undo', $state->get('stage'));
        $this->assertStringContainsString('Allowed memory size', $state->get('reason'));
    }

    public function test_timeout_counts_from_the_last_step(): void
    {
        // Обновление началось давно, но шаги идут.
        $this->state(['closed_at' => time() - 7200, 'heartbeat' => time() - Runner::TIMEOUT + 60]);
        (new Runner($this->base, $this->base.'/storage/app/cms-update'))->resumeAbandoned();
        $this->assertSame('update', $this->state()->get('stage'));

        // Первый же посетитель возвращает прежнюю версию.
        $this->state(['heartbeat' => time() - Runner::TIMEOUT - 1]);
        $this->assertTrue((new Runner($this->base, $this->base.'/storage/app/cms-update'))->resumeAbandoned());
        $this->assertSame(['undone', 'timeout'], [$this->state()->get('stage'), $this->state()->get('reason')]);
        $this->assertOldSite();
    }

    public function test_visitors_finish_a_rollback_that_was_left_halfway(): void
    {
        $this->state(['stage' => 'update']);
        $this->step(2);
        $this->assertSame('undo', $this->state()->get('stage'));

        // Администратор ещё здесь: посетители не вмешиваются.
        $this->assertFalse((new Runner($this->base, $this->base.'/storage/app/cms-update'))->resumeAbandoned());
        $this->assertSame('new app', file_get_contents($this->base.'/app/new.php'));

        $this->state()->save(['heartbeat' => time() - 61]);
        $this->assertTrue((new Runner($this->base, $this->base.'/storage/app/cms-update'))->resumeAbandoned());
        $this->assertSame('undone', $this->state()->get('stage'));
        $this->assertOldSite();
    }

    public function test_time_is_not_counted_until_the_site_is_closed(): void
    {
        foreach (['uploading', 'uploaded', 'ready'] as $stage) {
            $this->state(['stage' => $stage, 'heartbeat' => null]);
            (new Runner($this->base, $this->base.'/storage/app/cms-update'))->resumeAbandoned();
            $this->assertSame($stage, $this->step()->get('stage'));
        }

        $this->assertSame('old app', file_get_contents($this->base.'/app/old.php'));
    }

    public function test_two_requests_do_not_work_at_the_same_time(): void
    {
        $this->state(['stage' => 'update']);
        $lock = fopen($this->base.'/storage/app/cms-update/lock', 'c');
        flock($lock, LOCK_EX);
        $this->step();
        $this->assertSame('old app', file_get_contents($this->base.'/app/old.php'));

        flock($lock, LOCK_UN);
        $this->step();
        $this->assertFileExists($this->base.'/app/new.php');
    }

    public function test_after_three_failures_the_rollback_asks_for_help(): void
    {
        $this->state(['stage' => 'undo', 'position' => 1, 'migrated' => true, 'reason' => 'почему']);
        // Нечем подключиться к базе: настоящего сайта здесь нет.
        File::ensureDirectoryExists($this->base.'/vendor');
        File::ensureDirectoryExists($this->base.'/bootstrap');
        file_put_contents($this->base.'/vendor/autoload.php', '<?php');
        file_put_contents($this->base.'/bootstrap/app.php', '<?php throw new RuntimeException("no database");');

        $this->assertSame('undo', $this->step(2)->get('stage'));
        $state = $this->step();
        $this->assertSame(['stuck', 'no database', 'почему'], [$state->get('stage'), $state->get('problem'), $state->get('reason')]);
        // Сайт остаётся закрытым: открывать половину старого и половину нового нельзя.
        $this->assertFileExists($this->base.'/storage/framework/maintenance.php');
    }

    private function pdo(): PDO
    {
        if (DB::connection()->getDriverName() !== 'sqlite') {
            return DB::connection()->getPdo();
        }

        return new PDO('sqlite:'.$this->base.'/database.sqlite', options: [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    }

    private function drop(PDO $pdo): void
    {
        $pdo->exec('SET foreign_key_checks = 0');

        foreach (self::TABLES as $table) {
            $pdo->exec("DROP TABLE IF EXISTS {$table}");
        }

        $pdo->exec('SET foreign_key_checks = 1');
    }

    /** @return array<string, mixed> всё содержимое таблиц */
    private function contents(PDO $pdo, array $tables): array
    {
        return array_combine($tables, array_map(fn (string $table) => $pdo->query("SELECT * FROM {$table} ORDER BY 1")->fetchAll(PDO::FETCH_ASSOC), $tables));
    }

    public function test_copy_of_the_database_returns_every_value(): void
    {
        $pdo = $this->pdo();
        $sqlite = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite';
        $sqlite || $this->drop($pdo);
        $pdo->exec('CREATE TABLE upd_rows (id INTEGER PRIMARY KEY '.($sqlite ? '' : 'AUTO_INCREMENT').', body '.($sqlite ? 'TEXT' : 'LONGTEXT').' NULL, data '.($sqlite ? 'BLOB' : 'VARBINARY(300)').' NULL, price DECIMAL(10,2), made '.($sqlite ? 'TEXT' : 'TIMESTAMP').' NULL'
            .($sqlite ? '' : ', twice DECIMAL(12,2) GENERATED ALWAYS AS (price * 2) VIRTUAL, tripled DECIMAL(12,2) GENERATED ALWAYS AS (price * 3) STORED, note VARCHAR(50) DEFAULT \'a\nb\'').')');
        $pdo->exec('CREATE TABLE upd_pair (a INTEGER, b VARCHAR(20), PRIMARY KEY (a, b)'.($sqlite ? '' : ', CONSTRAINT upd_fk FOREIGN KEY (a) REFERENCES upd_rows (id)').')');
        $pdo->exec('CREATE TABLE upd_plain (x INTEGER, y VARCHAR(20))');
        $pdo->exec('CREATE TABLE upd_guest (x INTEGER, y VARCHAR(20))');
        $pdo->exec('CREATE TABLE upd_changed (x INTEGER, y VARCHAR(20))');
        $pdo->exec("INSERT INTO upd_guest VALUES (1, 'before')");
        $pdo->exec("INSERT INTO upd_changed VALUES (1, 'before'), (2, 'second')");
        $insert = $pdo->prepare('INSERT INTO upd_rows (body, data, price, made) VALUES (?, ?, ?, ?)');
        $strange = ["строка\nвторая\r\nтретья", "кавычки ' \" ` и \\ черта \\n", "O‘zbek 🏠\0\x1a", ';'."\n", '', null, '0', str_repeat('Длинная статья; ', 20000)];
        $pdo->beginTransaction();

        for ($i = 0; $i < 1203; $i++) {
            $insert->execute([$strange[$i % 200] ?? 'x', $i % 3 ? random_bytes(40) : ($i % 2 ? '' : null), $i / 100, $i % 2 ? '2026-12-24 10:00:0'.$i % 10 : null]);
            $i < 600 && $pdo->exec('INSERT INTO upd_pair VALUES ('.($i + 1).", 'b{$i}')");
            $i < 700 && $pdo->exec("INSERT INTO upd_plain VALUES ({$i}, 'y')");
        }

        $pdo->commit();
        $own = ['upd_rows', 'upd_pair', 'upd_plain'];
        $before = $this->contents($pdo, $own);
        $copy = fn () => new DatabaseCopy($this->pdo(), $sqlite, $this->base.'/database.sqlite', $this->base.'/copy', $own, ['upd_new']);
        $portions = $this->portions(fn (array &$cursor) => $copy()->backup($cursor, fn (): bool => true));
        $this->assertTrue($copy()->isReady());
        $sqlite || $this->assertGreaterThan(8, $portions);

        // Новая версия успела изменить базу, а чужой сайт в той же базе продолжал работать.
        $pdo = $this->pdo();
        $sqlite || $pdo->exec('SET foreign_key_checks = 0');
        $pdo->exec('DELETE FROM upd_rows WHERE id > 5');
        $pdo->exec('DROP TABLE upd_plain');
        $pdo->exec('ALTER TABLE upd_changed ADD COLUMN extra INTEGER');
        $pdo->exec('CREATE TABLE upd_new (id INTEGER)');
        $pdo->exec("INSERT INTO upd_guest VALUES (2, 'during')");
        $pdo = null;

        $this->portions(fn (array &$cursor) => $copy()->restore($cursor, fn (): bool => true), break: ! $sqlite);

        $pdo = $this->pdo();
        $this->assertEquals($before, $this->contents($pdo, $own));
        $this->assertSame([['x' => 1, 'y' => 'before'], ['x' => 2, 'y' => 'second']], $this->contents($pdo, ['upd_changed'])['upd_changed']);

        if (! $sqlite) {
            $this->assertCount(2, $this->contents($pdo, ['upd_guest'])['upd_guest']);
            $this->assertSame([], $pdo->query("SHOW TABLES LIKE 'upd_new'")->fetchAll());
            // Следующий номер прежний, а вычисляемые колонки снова считает база.
            $pdo->exec("INSERT INTO upd_rows (body, price) VALUES ('новая', 2)");
            $row = $pdo->query('SELECT id, twice, tripled, note FROM upd_rows ORDER BY id DESC LIMIT 1')->fetch(PDO::FETCH_ASSOC);
            $this->assertEquals(['id' => 1204, 'twice' => 4, 'tripled' => 6, 'note' => "a\nb"], $row);
        }
    }

    /**
     * Вызывает действие, пока оно не закончится. С $break каждую третью порцию повторяет, как после обрыва.
     *
     * @param  callable(array<string, mixed>): bool  $work
     */
    private function portions(callable $work, bool $break = false): int
    {
        $cursor = [];

        for ($i = 1; $i < 3000; $i++) {
            $saved = $cursor;

            if ($work($cursor)) {
                return $i;
            }

            // Порция выполнилась, но запомнить это не успели.
            if ($break && $i % 3 === 0 && $i < 30) {
                $cursor = DatabaseCopy::rewind($saved);
            }
        }

        $this->fail('Работа не закончилась');
    }

    public function test_damaged_copy_is_not_loaded(): void
    {
        $pdo = $this->pdo();
        $sqlite = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite';
        $sqlite || $this->drop($pdo);
        $pdo->exec('CREATE TABLE upd_plain (x INTEGER)');
        $pdo->exec('INSERT INTO upd_plain VALUES (1)');
        $copy = new DatabaseCopy($pdo, $sqlite, $this->base.'/database.sqlite', $this->base.'/copy', ['upd_plain']);
        $cursor = [];
        while (! $copy->backup($cursor, fn (): bool => false)) {
        }
        $file = $this->base.'/copy/database.'.($sqlite ? 'sqlite' : 'sql');
        $sqlite ? file_put_contents($file, str_repeat('x', 9000)) : unlink($this->base.'/copy/database.json');

        $this->expectException(\Exception::class);
        $cursor = [];
        while (! $copy->restore($cursor, fn (): bool => false)) {
        }
    }
}
