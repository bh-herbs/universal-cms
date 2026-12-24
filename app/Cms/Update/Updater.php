<?php

namespace App\Cms\Update;

use App\Cms\Locales;
use App\Cms\Modules\ModuleManager;
use App\Cms\Themes\ThemeManager;
use App\Cms\Update\Runtime\Files;
use App\Cms\Update\Runtime\Runner;
use App\Cms\Update\Runtime\State;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\File\UploadedFile as BaseUploadedFile;
use Throwable;

/**
 * Обновление CMS, пока сайт открыт: приём архива частями, проверка и распаковка рядом. Посетители ничего не замечают,
 * и спешить некуда. Дальше сайт закрывается, и работает Runtime\Runner.
 *
 * Распаковка заодно проверяет, хватит ли места и числа файлов: до закрытия сайта на диске уже лежит вся новая версия.
 */
class Updater
{
    protected const MAX_ARCHIVE = 300 * 1024 * 1024;

    /** Сколько файлов ещё должно поместиться после распаковки: копия базы, шаблоны, кэш. */
    protected const SPARE_FILES = 500;

    /** Папки, которые целиком принадлежат CMS. */
    protected const OWN = ['app', 'bootstrap', 'config', 'resources', 'routes', 'vendor'];

    /** Папки, где рядом с файлами CMS лежит чужое: база, свои модули, темы и загруженные файлы. */
    protected const SHARED = ['database', 'lang', 'modules', 'public', 'themes'];

    protected ?State $state = null;

    public function __construct(protected ModuleManager $modules, protected ThemeManager $themes, protected Locales $locales) {}

    public function directory(string $path = ''): string
    {
        return storage_path('app/cms-update'.($path === '' ? '' : '/'.$path));
    }

    public function state(): State
    {
        if (! $this->state) {
            Files::directory($this->directory());
            is_file($this->directory('.gitignore')) || @file_put_contents($this->directory('.gitignore'), "*\n");
            // Здесь будет копия базы. Папка storage снаружи и так закрыта, это второй замок.
            is_file($this->directory('.htaccess')) || @file_put_contents($this->directory('.htaccess'), "Require all denied\n");
            $this->state = new State($this->directory());
        }

        return $this->state;
    }

    public function stage(): ?string
    {
        return $this->state()->get('stage');
    }

    /** Размер одной части: столько хостинг точно примет за раз. */
    public static function chunkSize(): int
    {
        return (int) max(65536, min(4 * 1024 * 1024, BaseUploadedFile::getMaxFilesize() * 0.9));
    }

    /**
     * Начинает загрузку или продолжает прерванную загрузку того же файла.
     *
     * @return int сколько байт уже получено
     */
    public function startUpload(string $name, int $size, string $stamp): int
    {
        if ($size < 1 || $size > self::MAX_ARCHIVE || ! str_ends_with(strtolower($name), '.zip')) {
            throw new UpdateProblem(__('update.problems.not_zip'));
        }

        $this->ensureOpen();
        $file = ['name' => mb_substr($name, 0, 200), 'size' => $size, 'stamp' => mb_substr($stamp, 0, 50)];

        if ($this->stage() === 'uploading' && $this->state()->get('file') === $file) {
            return $this->received();
        }

        @unlink($this->directory('update.zip'));
        file_put_contents($this->directory('upload.part'), '');
        // Прежнее состояние больше не нужно, а его файлы удалит распаковка.
        $this->state()->data = [];
        $this->state()->save(['stage' => 'uploading', 'file' => $file]);

        return 0;
    }

    public function received(): int
    {
        clearstatcache(true, $this->directory('upload.part'));

        return (int) @filesize($this->directory('upload.part'));
    }

    /** Принимает часть файла. Повторная или чужая часть ничего не портит: сервер отвечает, с какого места продолжать. */
    public function receive(UploadedFile $chunk, int $offset): int
    {
        return $this->state()->locked(function () use ($chunk, $offset): int {
            $received = $this->received();
            $size = (int) ($this->state()->get('file')['size'] ?? 0);

            if ($this->stage() !== 'uploading') {
                throw new UpdateProblem(__('update.problems.no_upload'));
            }

            if ($offset !== $received) {
                return $received;
            }

            $content = (string) $chunk->getContent();

            if ($content === '' || $received + strlen($content) > $size) {
                throw new UpdateProblem(__('update.problems.upload'));
            }

            if (@file_put_contents($this->directory('upload.part'), $content, FILE_APPEND) !== strlen($content)) {
                // Часть могла записаться не до конца.
                $file = @fopen($this->directory('upload.part'), 'r+');
                $file && ftruncate($file, $received) && fclose($file);

                throw new UpdateProblem(__('update.problems.disk'));
            }

            return $this->received();
        }) ?? $this->received();
    }

    /** Файл получен целиком: проверяем его и показываем, что внутри. */
    public function finishUpload(): void
    {
        if ($this->stage() !== 'uploading' || $this->received() !== $this->state()->get('file')['size']) {
            throw new UpdateProblem(__('update.problems.upload'));
        }

        try {
            $info = (new Package($this->directory('upload.part')))->inspect();
        } catch (UpdateProblem $e) {
            $this->forget();

            throw $e;
        }

        $sha256 = hash_file('sha256', $this->directory('upload.part'));
        rename($this->directory('upload.part'), $this->directory('update.zip'));
        $this->state()->save(['stage' => 'uploaded', 'info' => $info, 'sha256' => $sha256, 'cursor' => []]);
    }

    /** Есть ли работа для work(): уборка, распаковка. */
    public function hasWork(): bool
    {
        return in_array($this->stage(), ['uploaded', 'cleaning'], true) || ($this->isFinished() && $this->leftovers() !== []);
    }

    /**
     * Следующая порция работы при открытом сайте.
     *
     * @return int сколько процентов сделано
     */
    public function work(float $seconds = 4): int
    {
        $until = microtime(true) + $seconds;
        $enough = fn (): bool => microtime(true) > $until;

        return $this->state()->locked(function () use ($enough): int {
            foreach ($this->leftovers() as $name) {
                if (! Files::delete($this->directory($name), $enough)) {
                    return $enough() ? 0 : throw new UpdateProblem(__('update.problems.delete', ['path' => 'storage/app/cms-update/'.$name]));
                }
            }

            if ($this->stage() === 'cleaning') {
                $this->state()->data = [];
                $this->state()->save(['stage' => null]);
            }

            if ($this->stage() !== 'uploaded') {
                return 100;
            }

            $package = new Package($this->directory('update.zip'));
            $next = $package->extract($this->directory('new'), (int) ($this->state()->get('cursor')['file'] ?? 0), $enough);
            $this->state()->save(['cursor' => ['file' => $next]]);

            if ($next < $package->count()) {
                return (int) floor($next / $package->count() * 100);
            }

            $this->probeFiles();
            $items = $this->plan($this->state()->get('info')['modules']);
            $this->state()->save(['stage' => 'ready', 'cursor' => [], 'items' => $items, 'changed' => $this->changedFiles($items)]);

            return 100;
        }) ?? 0;
    }

    /** @return array<int, string> что осталось от прошлых обновлений и мешает следующему */
    protected function leftovers(): array
    {
        $names = match ($this->stage()) {
            // Распаковка ещё не началась: прежние копии больше не нужны.
            'uploaded' => ($this->state()->get('cursor')['file'] ?? 0) === 0 ? ['new', 'old', 'database', 'trash', 'run', 'update.log'] : [],
            'cleaning' => ['new', 'old', 'database', 'trash', 'run', 'update.zip', 'upload.part', 'update.log'],
            // Удачное обновление хранит прежнюю версию и копию базы, неудачному хранить нечего: всё вернулось на место.
            'done' => ['new', 'trash', 'run', 'update.zip'],
            'undone' => ['new', 'old', 'database', 'trash', 'run', 'update.zip'],
            default => [],
        };

        return array_values(array_filter($names, fn (string $name) => file_exists($this->directory($name))));
    }

    public function isFinished(): bool
    {
        return in_array($this->stage(), ['done', 'undone'], true);
    }

    public function hasBackup(): bool
    {
        return $this->stage() === 'done' && is_dir($this->directory('old'));
    }

    /** Удалить архив, прежнюю версию и всё остальное. Большие папки уберёт work(). */
    public function forget(): void
    {
        $this->ensureOpen();
        $this->state()->save(['stage' => 'cleaning']);
        @unlink($this->directory('upload.part'));
        @unlink($this->directory('update.zip'));
    }

    protected function ensureOpen(): void
    {
        $this->state()->load();

        if (in_array($this->stage(), ['update', 'undo', 'stuck'], true)) {
            throw new UpdateProblem(__('update.problems.running'));
        }
    }

    /** Лимит на число файлов (inodes) хостинг не показывает, поэтому просто пробуем создать нужное количество. */
    protected function probeFiles(): void
    {
        $directory = $this->directory('trash/probe');
        Files::directory($directory);
        $ok = true;

        for ($i = 0; $i < self::SPARE_FILES && $ok; $i++) {
            $ok = @file_put_contents($directory.'/'.$i, 'x') === 1;
        }

        Files::delete($directory, fn (): bool => false);
        $ok || throw new UpdateProblem(__('update.problems.disk'));
    }

    /**
     * Из каких частей состоит замена.
     *
     * @param  array<string, array<string, mixed>>  $modules  модули архива
     * @return array<int, array{path: string, type: string, existed: bool}>
     */
    protected function plan(array $modules): array
    {
        $items = [];
        $add = function (string $path) use (&$items): void {
            $items[] = ['path' => $path, 'type' => is_dir($this->directory('new/'.$path)) ? 'dir' : 'file', 'existed' => file_exists(base_path($path))];
        };

        foreach ($this->names('new') as $name) {
            // storage и .env принадлежат сайту. В .htaccess хостинг мог записать свою версию PHP.
            if (in_array($name, ['storage', '.htaccess'], true) || $name === '.env') {
                continue;
            }

            if (! in_array($name, self::SHARED, true)) {
                $add($name);

                continue;
            }

            foreach ($this->names('new/'.$name) as $child) {
                $path = $name.'/'.$child;

                if (in_array($path, ['public/uploads', 'public/.htaccess'], true) || str_contains($child, '.sqlite') || $this->hasNewer($name, $child, $modules)) {
                    continue;
                }

                $add($path);
            }
        }

        return $items;
    }

    /**
     * Файлы CMS, которые владелец правил сам, а обновление заменит. С чем сравнивать, записано при сборке архива.
     *
     * @param  array<int, array{path: string}>  $items
     * @return array<int, string>
     */
    protected function changedFiles(array $items): array
    {
        $release = json_decode((string) @file_get_contents(base_path('release.json')), true);

        // Файлы обновили по FTP, а release.json забыли: сравнивать не с чем.
        if (($release['version'] ?? null) !== config('cms.version') || ! is_array($release['files'] ?? null)) {
            return [];
        }

        $replaced = array_column($items, 'path');

        return array_values(array_filter(array_keys($release['files']), fn (string $path) => array_any($replaced, fn (string $item) => $path === $item || str_starts_with($path, $item.'/'))
            && is_file(base_path($path)) && md5_file(base_path($path)) !== $release['files'][$path]));
    }

    /** На сайте уже стоит более новая версия этого модуля или темы. */
    protected function hasNewer(string $folder, string $name, array $modules): bool
    {
        $installed = match ($folder) {
            'modules' => $this->modules->find($name)?->version(),
            'themes' => $this->themes->all()[$name]['version'] ?? null,
            default => null,
        };
        $offered = match ($folder) {
            'modules' => $modules[$name]['version'] ?? '0',
            'themes' => json_decode((string) @file_get_contents($this->directory("new/themes/{$name}/theme.json")), true)['version'] ?? '0',
            default => '0',
        };

        return $installed !== null && version_compare($installed, $offered, '>');
    }

    /** @return array<int, string> */
    protected function names(string $path): array
    {
        return array_values(array_diff(scandir($this->directory($path)) ?: [], ['.', '..']));
    }

    /** @return array<int, string> из-за чего начать нельзя. Сайт ещё открыт, и на нём ничего не изменилось */
    public function problems(): array
    {
        $info = $this->state()->get('info');

        if (! $info) {
            return [];
        }

        $problems = [];

        if (version_compare($info['version'], config('cms.version'), '<=')) {
            $problems[] = __('update.problems.old_version', ['version' => $info['version'], 'current' => config('cms.version')]);
        }

        if (version_compare(PHP_VERSION, $info['php'], '<')) {
            $problems[] = __('update.problems.php', ['required' => $info['php'], 'current' => PHP_VERSION]);
        }

        if ($missing = array_filter($info['extensions'], fn (string $name) => ! extension_loaded($name === 'zend-opcache' ? 'Zend OPcache' : $name))) {
            $problems[] = __('update.problems.extensions', ['names' => implode(', ', $missing)]);
        }

        if (! in_array(DB::connection()->getDriverName(), ['sqlite', 'mysql', 'mariadb'], true)) {
            $problems[] = __('update.problems.database');
        }

        try {
            array_push($problems, ...Package::moduleProblems($info, $this->modules));
        } catch (Throwable $e) {
            $problems[] = $e->getMessage();
        }

        if ($locked = $this->notWritable()) {
            $problems[] = __('update.problems.not_writable', ['paths' => implode(', ', array_slice($locked, 0, 8))]);
        } elseif ($this->stage() === 'ready' && ! $this->canRename()) {
            $problems[] = __('update.problems.rename');
        }

        if (($free = $this->freeSpace()) !== null && $free < $this->databaseSize() * 1.5 + 50 * 1024 * 1024) {
            $problems[] = __('update.problems.disk');
        }

        return $problems;
    }

    /** @return array<int, string> то, что стоит знать, но начинать не мешает */
    public function warnings(): array
    {
        $warnings = [];

        if ($changed = $this->state()->get('changed', [])) {
            $warnings[] = __('update.warnings.changed', ['paths' => implode(', ', array_slice($changed, 0, 10)).(count($changed) > 10 ? ' (+'.(count($changed) - 10).')' : '')]);
        }

        foreach (['.htaccess', 'public/.htaccess'] as $path) {
            if (is_file($this->directory('new/'.$path)) && @file_get_contents($this->directory('new/'.$path)) !== @file_get_contents(base_path($path))) {
                $warnings[] = __('update.warnings.htaccess', ['path' => $path]);
            }
        }

        return $warnings;
    }

    /** @return array<int, string> */
    protected function notWritable(): array
    {
        $paths = ['', 'storage/framework'];

        foreach ($this->state()->get('items', []) as $item) {
            $paths[] = $item['path'];
            $paths[] = dirname($item['path']) === '.' ? '' : dirname($item['path']);
        }

        return array_values(array_map(
            fn (string $path) => $path === '' ? base_path() : $path,
            array_filter(array_unique($paths), fn (string $path) => file_exists(base_path($path)) && ! is_writable(base_path($path))),
        ));
    }

    /** Папка storage может быть ссылкой на другой диск, а оттуда папку одним действием не перенести. */
    protected function canRename(): bool
    {
        $name = '.cms-update-'.Str::random(8);
        Files::directory($this->directory($name));
        $moved = @rename($this->directory($name), base_path($name));
        $moved ? @rmdir(base_path($name)) : @rmdir($this->directory($name));

        return $moved;
    }

    protected function freeSpace(): ?float
    {
        $free = function_exists('disk_free_space') ? @disk_free_space(storage_path()) : false;

        return $free === false ? null : $free;
    }

    protected function databaseSize(): int
    {
        return (int) rescue(fn () => DB::connection()->getDriverName() === 'sqlite'
            ? filesize((string) DB::connection()->getConfig('database'))
            : array_sum(array_column(Schema::getTables(), 'size')), 0, report: false);
    }

    /** Закрывает сайт и передаёт работу Runner. */
    public function begin(string $back): void
    {
        $this->state()->locked(function () use ($back): bool {
            if ($this->stage() !== 'ready') {
                throw new UpdateProblem(__('update.problems.running'));
            }

            if ($problems = $this->problems()) {
                throw new UpdateProblem(implode(' ', $problems));
            }

            $key = Str::random(64);
            Files::directory($this->directory('run'));

            // Копии: сами файлы CMS будут заменены посреди работы.
            foreach (['State', 'Files', 'DatabaseCopy', 'Runner'] as $class) {
                copy(app_path("Cms/Update/Runtime/{$class}.php"), $this->directory("run/{$class}.php")) || throw new UpdateProblem(__('update.problems.disk'));
            }

            foreach (['.htaccess', 'public/.htaccess'] as $path) {
                $new = $this->directory('new/'.$path);
                is_file($new) && @file_get_contents($new) !== @file_get_contents(base_path($path)) && @copy($new, base_path($path.'.new'));
            }

            $down = storage_path('framework/down');
            $wasDown = is_file($down);
            $this->state()->save([
                'stage' => 'update', 'position' => 0, 'cursor' => [], 'running' => null, 'migrated' => false, 'reason' => null, 'problem' => null, 'abandoned' => false,
                'heartbeat' => time(), 'closed_at' => time(), 'key' => hash('sha256', $key), 'from' => config('cms.version'), 'to' => $this->state()->get('info')['version'],
                'tables' => $this->tables(), 'failures' => array_keys($this->modules->failures()), 'was_down' => $wasDown,
                'url' => rtrim(url('/'), '/'), 'back' => $back, 'site' => (string) cms_setting('site_name', config('app.name')), 'lang' => app()->getLocale(), 'texts' => $this->texts(),
            ]);
            // Laravel по этому файлу не запускает задания cron.
            $wasDown || file_put_contents($down, json_encode(['retry' => 60]));
            // Runner читает её без Laravel, поэтому не шифруем: в ней только случайный ключ.
            EncryptCookies::except('cms_update');
            Cookie::queue(Cookie::make('cms_update', $key, 60 * 24, request()->getBasePath() ?: '/', secure: request()->isSecure(), sameSite: 'strict'));
            $this->state()->log('update '.config('cms.version').' -> '.$this->state()->get('to'));
            // Последним: с этого мгновения сайт закрыт.
            File::replace(storage_path('framework/maintenance.php'), self::gate());

            return true;
        }) ?? throw new UpdateProblem(__('update.problems.running'));
    }

    protected static function gate(): string
    {
        return <<<'PHP'
            <?php

            // Идёт обновление CMS. Файл появляется и удаляется сам, см. App\Cms\Update.
            (static function (): void {
                $base = dirname(__DIR__, 2);
                $directory = dirname(__DIR__).'/app/cms-update';

                foreach (['State', 'Files', 'DatabaseCopy', 'Runner'] as $class) {
                    if (! is_file($directory."/run/{$class}.php")) {
                        return;
                    }

                    require_once $directory."/run/{$class}.php";
                }

                (new App\Cms\Update\Runtime\Runner($base, $directory))->handle();
            })();

            PHP;
    }

    /** @return array{own: array<int, string>, new: array<int, string>} таблицы CMS до обновления и те, что может создать новая версия */
    protected function tables(): array
    {
        $prefix = DB::connection()->getTablePrefix();
        $named = fn (string $base): array => array_map(fn (string $name) => $prefix.$name, self::tableNames([$base.'/database/migrations', ...(glob($base.'/modules/*/database/migrations') ?: [])]));
        $own = [...$named(base_path()), $prefix.config('database.migrations.table', 'migrations')];

        if ($prefix !== '') {
            $own = [...$own, ...array_filter(array_column(Schema::getTables(), 'name'), fn (string $name) => str_starts_with($name, $prefix))];
        }

        return ['own' => array_values(array_unique($own)), 'new' => $named($this->directory('new'))];
    }

    /**
     * Имена таблиц из миграций.
     *
     * @param  array<int, string>  $directories
     * @return array<int, string>
     */
    protected static function tableNames(array $directories): array
    {
        $names = [];

        foreach ($directories as $directory) {
            foreach (glob($directory.'/*.php') ?: [] as $file) {
                preg_match_all('/Schema::(?:create|table|rename|drop|dropIfExists)\(\s*[\'"]([\w-]+)[\'"](?:\s*,\s*[\'"]([\w-]+)[\'"])?/', (string) file_get_contents($file), $matches);
                array_push($names, ...$matches[1], ...array_filter($matches[2]));
            }
        }

        return array_values(array_unique($names));
    }

    /** @return array<string, string> тексты для страниц Runner: словарей Laravel у него нет */
    protected function texts(): array
    {
        $texts = [];

        foreach (['closed', 'closed_text', 'updating', 'going_back', 'stuck', 'stuck_text', 'keep_open', 'cancel', 'cancel_confirm', 'cancelled', 'retry', 'timeout', 'interrupted', 'step_failed'] as $key) {
            $texts[$key] = __('update.runner.'.$key);
        }

        foreach (array_unique(array_merge(...array_values(Runner::STEPS))) as $step) {
            $texts['steps.'.$step] = __('update.runner.steps.'.$step);
        }

        return $texts;
    }

    /** @return array<int, string> последние строки журнала */
    public function log(): array
    {
        return array_slice(array_filter(explode("\n", (string) @file_get_contents($this->directory('update.log')))), -20);
    }
}
