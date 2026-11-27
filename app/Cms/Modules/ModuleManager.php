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
                report(new RuntimeException("Папка модуля должна называться так же, как модуль: {$module->name}"));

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
        return $this->find($name) ?? throw new RuntimeException("Модуль \"{$name}\" не найден");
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
                $names = Cache::rememberForever(self::CACHE_KEY, fn () => ModuleRecord::query()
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

    /** Подключает автозагрузку и сервис-провайдеры всех включённых модулей. */
    public function registerEnabled(): void
    {
        foreach ($this->enabled() as $module) {
            $this->register($module);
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
            throw new RuntimeException("Провайдер модуля {$module->name} должен наследовать ".ModuleServiceProvider::class);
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
     *
     * @return array<int, string>
     */
    public function compatibilityProblems(Module $module): array
    {
        $problems = [];

        if (($constraint = $module->requiredCmsVersion()) && ! Semver::satisfies(config('cms.version'), $constraint)) {
            $problems[] = "нужна версия ядра {$constraint}, установлена ".config('cms.version');
        }

        foreach ($module->dependencies() as $name => $constraint) {
            $dependency = $this->find($name);

            if (! $dependency) {
                $problems[] = "не установлен модуль {$name}";
            } elseif (! Semver::satisfies($dependency->version(), $constraint)) {
                $problems[] = "нужен модуль {$name} {$constraint}, установлен {$dependency->version()}";
            } elseif (! $this->isEnabled($name)) {
                $problems[] = "сначала включите модуль {$name}";
            }
        }

        return $problems;
    }

    public function enable(string $name): void
    {
        $module = $this->get($name);

        if ($problems = $this->compatibilityProblems($module)) {
            throw new RuntimeException("Нельзя включить модуль {$module->title()}: ".implode('; ', $problems));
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
            throw new RuntimeException("Модуль {$module->title()} входит в ядро и не может быть отключён");
        }

        if ($dependents = $this->enabledDependents($name)) {
            throw new RuntimeException("Модуль {$module->title()} нужен модулям: ".implode(', ', $dependents));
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
            throw new RuntimeException("Сначала отключите модуль {$module->title()}");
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
     * module.json в корне или в единственной папке верхнего уровня.
     */
    public function installFromZip(string $zipPath): Module
    {
        $zip = new ZipArchive;

        if ($zip->open($zipPath) !== true) {
            throw new RuntimeException('Не удалось открыть zip-архив');
        }

        for ($i = 0; $i < $zip->numFiles; $i++) {
            $entry = (string) $zip->getNameIndex($i);

            if (str_contains($entry, '..') || str_starts_with($entry, '/') || str_contains($entry, '\\')) {
                $zip->close();

                throw new RuntimeException("Недопустимый путь в архиве: {$entry}");
            }
        }

        $tmp = storage_path('app/tmp/module-'.Str::random(12));
        File::ensureDirectoryExists($tmp);

        try {
            $zip->extractTo($tmp);
            $zip->close();

            $root = $this->findManifestRoot($tmp);
            $module = Module::fromPath($root);
            $target = $this->path.DIRECTORY_SEPARATOR.$module->name;
            $existing = $this->find($module->name);

            if ($existing && version_compare($module->version(), $existing->version(), '<=')) {
                throw new RuntimeException("Модуль {$module->title()} версии {$existing->version()} уже установлен");
            }

            File::ensureDirectoryExists($this->path);
            File::deleteDirectory($target);

            // rename() не работает между разными дисками, тогда копируем.
            if (! File::moveDirectory($root, $target) && ! File::copyDirectory($root, $target)) {
                throw new RuntimeException('Не удалось скопировать файлы модуля');
            }
        } finally {
            File::deleteDirectory($tmp);
        }

        $this->modules = null;
        $module = $this->get($module->name);

        if ($existing && $this->isEnabled($module->name)) {
            $this->migrate($module);
            ModuleRecord::query()->where('name', $module->name)->update(['version' => $module->version()]);
        }

        $this->flush();

        return $module;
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

        throw new RuntimeException('В архиве не найден module.json');
    }
}
