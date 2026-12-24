<?php

namespace App\Cms\Modules;

use App\Cms\Hooks;
use App\Cms\Install\Installer;
use App\Models\ModuleRecord;
use Composer\Semver\Semver;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;
use ZipArchive;

/**
 * Находит модули в папке modules/, хранит их состояние (включён/выключен)
 * и подключает включённые модули к приложению.
 */
class ModuleManager
{
    protected const CACHE_KEY = 'cms.modules.enabled';

    /** @var array<string, Module>|null */
    protected ?array $modules = null;

    /** @var array<string, true> */
    protected array $autoloaded = [];

    /** @var array<string, true> */
    protected array $registered = [];

    /** @var array<string, string> модули, которые не удалось загрузить: имя => причина */
    protected array $failures = [];

    public function __construct(
        protected Application $app,
        protected Hooks $hooks,
        protected string $path,
    ) {}

    /** @return array<string, Module> все найденные модули, по имени */
    public function all(): array
    {
        if ($this->modules !== null) {
            return $this->modules;
        }

        $this->modules = [];

        foreach (glob($this->path.'/*/module.json') ?: [] as $manifest) {
            try {
                $module = Module::fromPath(dirname($manifest));
            } catch (Throwable $e) {
                report($e);

                continue;
            }

            if ($module->name !== basename(dirname($manifest))) {
                report(new RuntimeException(__('modules.folder', ['name' => $module->name])));

                continue;
            }

            $this->modules[$module->name] = $module;
        }

        ksort($this->modules);

        return $this->modules;
    }

    public function find(string $name): ?Module
    {
        return $this->all()[$name] ?? null;
    }

    public function get(string $name): Module
    {
        return $this->find($name) ?? throw new RuntimeException(__('modules.not_found', ['name' => $name]));
    }

    /** @return array<int, string> */
    public function enabledNames(): array
    {
        $override = config('cms.modules_override');

        if ($override !== null) {
            $names = array_filter(array_map('trim', explode(',', (string) $override)));
        } elseif (! Installer::isInstalled()) {
            $names = [];
        } else {
            try {
                // Модули подключаются раньше, чем Laravel привязывает модели к базе,
                // поэтому берём таблицу напрямую, а не через ModuleRecord::query().
                $names = Cache::rememberForever(self::CACHE_KEY, fn () => $this->app->make('db')
                    ->table((new ModuleRecord)->getTable())
                    ->where('enabled', true)
                    ->pluck('name')
                    ->all());
            } catch (Throwable) {
                // База ещё не настроена или таблицы нет: работаем без модулей.
                $names = [];
            }
        }

        return array_values(array_filter($names, fn (string $name) => $this->find($name) !== null));
    }

    public function isEnabled(string $name): bool
    {
        return in_array($name, $this->enabledNames(), true);
    }

    /** @return array<string, Module> включённые модули в порядке зависимостей */
    public function enabled(): array
    {
        $enabled = [];

        foreach ($this->sortByDependencies($this->enabledNames()) as $name) {
            $enabled[$name] = $this->get($name);
        }

        return $enabled;
    }

    /**
     * Подключает автозагрузку и сервис-провайдеры всех включённых модулей. Модуль с ошибкой
     * пропускается: он не должен ронять сайт и админку, где его можно отключить.
     */
    public function registerEnabled(): void
    {
        foreach ($this->enabled() as $module) {
            $this->isolate($module, fn () => $this->register($module));
        }
    }

    /** @return array<string, string> включённые модули, которые не удалось загрузить: имя => причина */
    public function failures(): array
    {
        return $this->failures;
    }

    /**
     * Выполняет шаг загрузки модуля: регистрацию провайдера или его boot(). Ошибку пишет в лог
     * и запоминает, чтобы показать её в админке.
     *
     * @internal вызывают только ядро и ModuleServiceProvider::boot()
     */
    public function isolate(Module $module, callable $step): void
    {
        // Без своей зависимости модуль работать не может.
        if ($failed = array_intersect_key($this->failures, $module->dependencies())) {
            $this->failures[$module->name] = __('modules.dependency_failed', ['names' => implode(', ', array_keys($failed))]);

            return;
        }

        try {
            $step();
        } catch (Throwable $e) {
            $this->failures[$module->name] = $e->getMessage();
            report(new RuntimeException(__('modules.failed', ['name' => $module->name, 'reason' => $e->getMessage()]), previous: $e));
        }
    }

    public function register(Module $module): void
    {
        if (isset($this->registered[$module->name])) {
            return;
        }

        $this->registerAutoloader($module);

        $class = $module->provider() ?? ModuleServiceProvider::class;
        $provider = new $class($this->app);

        if (! $provider instanceof ModuleServiceProvider) {
            throw new RuntimeException(__('modules.provider', ['name' => $module->name, 'class' => ModuleServiceProvider::class]));
        }

        $provider->setModule($module);
        $this->app->register($provider);
        $this->registered[$module->name] = true;
    }

    public function registerAutoloader(Module $module): void
    {
        if (isset($this->autoloaded[$module->name])) {
            return;
        }

        $namespace = $module->namespace();
        $src = $module->srcPath();

        spl_autoload_register(function (string $class) use ($namespace, $src): void {
            if (! str_starts_with($class, $namespace)) {
                return;
            }

            $file = $src.'/'.str_replace('\\', '/', substr($class, strlen($namespace))).'.php';

            if (is_file($file)) {
                require_once $file;
            }
        });

        $this->autoloaded[$module->name] = true;
    }

    /**
     * Проблемы, из-за которых модуль нельзя включить. Пустой массив — можно.
     * Если модуль пока только устанавливают, его зависимости могут быть ещё выключены.
     *
     * @return array<int, string>
     */
    public function compatibilityProblems(Module $module, bool $dependenciesEnabled = true): array
    {
        $problems = [];

        if (($constraint = $module->requiredCmsVersion()) && ! Semver::satisfies(config('cms.version'), $constraint)) {
            $problems[] = __('modules.problems.cms', ['required' => $constraint, 'current' => config('cms.version')]);
        }

        foreach ($module->dependencies() as $name => $constraint) {
            $dependency = $this->find($name);

            if (! $dependency) {
                $problems[] = __('modules.problems.missing', ['name' => $name]);
            } elseif (! Semver::satisfies($dependency->version(), $constraint)) {
                $problems[] = __('modules.problems.version', ['name' => $name, 'required' => $constraint, 'current' => $dependency->version()]);
            } elseif ($dependenciesEnabled && ! $this->isEnabled($name)) {
                $problems[] = __('modules.problems.disabled', ['name' => $name]);
            }
        }

        return $problems;
    }

    public function enable(string $name): void
    {
        $module = $this->get($name);

        if ($problems = $this->compatibilityProblems($module)) {
            throw new RuntimeException(__('modules.cannot_enable', ['title' => $module->title(), 'problems' => implode('; ', $problems)]));
        }

        $this->registerAutoloader($module);
        $this->migrate($module);

        ModuleRecord::query()->updateOrCreate(
            ['name' => $module->name],
            ['version' => $module->version(), 'enabled' => true],
        );

        $this->flush();
        $this->hooks->fire('module.enabled', $module);
    }

    public function disable(string $name): void
    {
        $module = $this->get($name);

        if ($module->isCore()) {
            throw new RuntimeException(__('modules.core_disable', ['title' => $module->title()]));
        }

        if ($dependents = $this->enabledDependents($name)) {
            throw new RuntimeException(__('modules.has_dependents', ['title' => $module->title(), 'modules' => implode(', ', $dependents)]));
        }

        ModuleRecord::query()->where('name', $name)->update(['enabled' => false]);

        $this->flush();
        $this->hooks->fire('module.disabled', $module);
    }

    /** Удаляет таблицы модуля и запись о нём. С $deleteFiles также удаляет папку модуля. */
    public function uninstall(string $name, bool $deleteFiles = false): void
    {
        $module = $this->get($name);

        if ($this->isEnabled($name)) {
            throw new RuntimeException(__('modules.disable_first', ['title' => $module->title()]));
        }

        if (is_dir($module->path('database/migrations'))) {
            Artisan::call('migrate:reset', [
                '--path' => $module->path('database/migrations'),
                '--realpath' => true,
                '--force' => true,
            ]);
        }

        ModuleRecord::query()->where('name', $name)->delete();

        if ($deleteFiles) {
            File::deleteDirectory($module->path());
        }

        $this->flush();
        $this->hooks->fire('module.uninstalled', $module);
    }

    /** Применяет миграции модуля. Используется при включении и обновлении. */
    public function migrate(Module $module): void
    {
        if (! is_dir($module->path('database/migrations'))) {
            return;
        }

        Artisan::call('migrate', [
            '--path' => $module->path('database/migrations'),
            '--realpath' => true,
            '--force' => true,
        ]);
    }

    /**
     * Устанавливает или обновляет модуль из zip-архива. Архив должен содержать
     * module.json в корне или в единственной папке верхнего уровня. Если новую версию
     * поставить не удалось, остаётся прежняя.
     */
    public function installFromZip(string $zipPath): Module
    {
        $zip = new ZipArchive;

        if ($zip->open($zipPath) !== true) {
            throw new RuntimeException(__('modules.zip.open'));
        }

        for ($i = 0; $i < $zip->numFiles; $i++) {
            $entry = (string) $zip->getNameIndex($i);

            if (str_contains($entry, '..') || str_starts_with($entry, '/') || str_contains($entry, '\\')) {
                $zip->close();

                throw new RuntimeException(__('modules.zip.path', ['path' => $entry]));
            }
        }

        $tmp = storage_path('app/tmp/module-'.Str::random(12));
        File::ensureDirectoryExists($tmp);

        try {
            $extracted = $zip->extractTo($tmp);
            $zip->close();

            if (! $extracted) {
                throw new RuntimeException(__('modules.zip.extract'));
            }

            $root = $this->findManifestRoot($tmp);
            $module = Module::fromPath($root);
            $existing = $this->find($module->name);

            // Смотрим на установленный модуль, а не на архив: в архиве поле "core" может быть любым.
            if ($existing?->isCore()) {
                throw new RuntimeException(__('modules.zip.core', ['title' => $existing->title()]));
            }

            if ($existing && version_compare($module->version(), $existing->version(), '<=')) {
                throw new RuntimeException(__('modules.zip.same_version', ['title' => $module->title(), 'version' => $existing->version()]));
            }

            if ($problems = $this->compatibilityProblems($module, dependenciesEnabled: $this->isEnabled($module->name))) {
                throw new RuntimeException(__('modules.zip.incompatible', ['title' => $module->title(), 'problems' => implode('; ', $problems)]));
            }

            $module = $this->replaceFiles($module, $root);
        } finally {
            File::deleteDirectory($tmp);
        }

        $this->flush();

        return $module;
    }

    /**
     * Ставит файлы новой версии модуля на место старых и применяет её миграции, если модуль включён.
     * Старая папка до конца хранится рядом и при любой ошибке возвращается на место.
     */
    protected function replaceFiles(Module $module, string $source): Module
    {
        $target = $this->path.DIRECTORY_SEPARATOR.$module->name;
        // Папки с точкой в начале all() не видит, поэтому копия не считается отдельным модулем.
        $backup = $this->path.DIRECTORY_SEPARATOR.'.'.$module->name.'-backup-'.Str::random(8);
        $enabled = $this->isEnabled($module->name);
        $hasBackup = is_dir($target);
        $batch = null;

        File::ensureDirectoryExists($this->path);

        if ($hasBackup && ! File::moveDirectory($target, $backup)) {
            throw new RuntimeException(__('modules.zip.backup'));
        }

        try {
            // rename() не работает между разными дисками, тогда копируем.
            if (! File::moveDirectory($source, $target) && ! File::copyDirectory($source, $target)) {
                throw new RuntimeException(__('modules.zip.copy'));
            }

            $this->modules = null;
            $module = $this->get($module->name);

            if ($enabled) {
                $batch = $this->app->make('migration.repository')->getNextBatchNumber();
                $this->migrate($module);
                ModuleRecord::query()->where('name', $module->name)->update(['version' => $module->version()]);
                $this->hooks->fire('content.changed', null);
            }
        } catch (Throwable $e) {
            $this->rollbackBatch($module, $batch);

            File::deleteDirectory($target);
            $this->modules = null;

            if ($hasBackup && ! File::moveDirectory($backup, $target)) {
                throw new RuntimeException(__('modules.zip.not_restored', ['title' => $module->title(), 'reason' => $e->getMessage(), 'path' => $backup]), previous: $e);
            }

            throw new RuntimeException(
                __('modules.zip.failed', ['title' => $module->title(), 'reason' => $e->getMessage()])
                    .($hasBackup ? '. '.__('modules.zip.restored') : ''),
                previous: $e,
            );
        }

        File::deleteDirectory($backup);

        return $module;
    }

    /** Откатывает миграции модуля, которые успели выполниться в указанном пакете. */
    protected function rollbackBatch(Module $module, ?int $batch): void
    {
        if ($batch === null || ! is_dir($module->path('database/migrations'))) {
            return;
        }

        try {
            Artisan::call('migrate:rollback', [
                '--batch' => $batch,
                '--path' => $module->path('database/migrations'),
                '--realpath' => true,
                '--force' => true,
            ]);
        } catch (Throwable $e) {
            // Файлы прежней версии нужно вернуть, даже если откат миграций не удался.
            report($e);
        }
    }

    /** @return array<int, string> включённые модули, которые зависят от $name */
    public function enabledDependents(string $name): array
    {
        return array_values(array_map(
            fn (Module $m) => $m->title(),
            array_filter($this->enabled(), fn (Module $m) => array_key_exists($name, $m->dependencies())),
        ));
    }

    /** @return array<string, string> все права, объявленные включёнными модулями */
    public function permissions(): array
    {
        $permissions = [];

        foreach ($this->enabled() as $module) {
            $permissions += $module->permissions();
        }

        return $permissions;
    }

    public function flush(): void
    {
        Cache::forget(self::CACHE_KEY);
        $this->modules = null;

        // Маршруты модулей попадают в кэш маршрутов, поэтому после изменений его нужно сбросить.
        if ($this->app->routesAreCached()) {
            Artisan::call('route:clear');
        }
    }

    /**
     * @param  array<int, string>  $names
     * @return array<int, string>
     */
    protected function sortByDependencies(array $names): array
    {
        $sorted = [];
        $visiting = [];

        $visit = function (string $name) use (&$visit, &$sorted, &$visiting, $names): void {
            if (in_array($name, $sorted, true) || isset($visiting[$name])) {
                return;
            }

            $visiting[$name] = true;

            foreach (array_keys($this->get($name)->dependencies()) as $dependency) {
                if (in_array($dependency, $names, true)) {
                    $visit($dependency);
                }
            }

            $sorted[] = $name;
        };

        foreach ($names as $name) {
            $visit($name);
        }

        return $sorted;
    }

    protected function findManifestRoot(string $dir): string
    {
        if (is_file($dir.'/module.json')) {
            return $dir;
        }

        $children = array_values(array_filter(glob($dir.'/*') ?: [], 'is_dir'));

        if (count($children) === 1 && is_file($children[0].'/module.json')) {
            return $children[0];
        }

        throw new RuntimeException(__('modules.zip.manifest'));
    }
}
