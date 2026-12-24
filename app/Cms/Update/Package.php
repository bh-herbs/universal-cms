<?php

namespace App\Cms\Update;

use App\Cms\Modules\ModuleManager;
use App\Cms\Update\Runtime\Files;
use Composer\Semver\Semver;
use ZipArchive;

/**
 * Архив с новой версией CMS. Его код до обновления не выполняется: версию и требования читаем как текст.
 */
class Package
{
    protected const ROOT = 'universal-cms/';

    protected const MAX_FILES = 100000;

    protected const MAX_BYTES = 1024 * 1024 * 1024;

    protected const MAX_FILE_BYTES = 64 * 1024 * 1024;

    protected ZipArchive $zip;

    public function __construct(string $path)
    {
        $this->zip = new ZipArchive;

        if ($this->zip->open($path, ZipArchive::RDONLY) !== true) {
            throw new UpdateProblem(__('update.problems.not_zip'));
        }
    }

    public function count(): int
    {
        return $this->zip->numFiles;
    }

    /**
     * Проверяет устройство архива и читает, что внутри.
     *
     * @return array{version: string, php: string, files: int, bytes: int, extensions: array<int, string>, modules: array<string, array<string, mixed>>}
     */
    public function inspect(): array
    {
        $bytes = 0;

        if ($this->count() > self::MAX_FILES) {
            throw new UpdateProblem(__('update.problems.too_big'));
        }

        for ($i = 0; $i < $this->count(); $i++) {
            $entry = $this->zip->statIndex($i);
            $name = (string) ($entry['name'] ?? '');
            $bytes += (int) $entry['size'];

            if ($bytes > self::MAX_BYTES || $entry['size'] > self::MAX_FILE_BYTES) {
                throw new UpdateProblem(__('update.problems.too_big'));
            }

            if (! str_starts_with($name, self::ROOT)) {
                throw new UpdateProblem(__('update.problems.not_release'));
            }

            self::isSafe($name) || throw new UpdateProblem(__('update.problems.path', ['path' => mb_substr($name, 0, 200)]));
        }

        $config = $this->read('config/cms.php');

        // Исходный код с GitHub сюда не подходит: в нём нет библиотек.
        if (! preg_match("/'version' => '(\\d+\\.\\d+\\.\\d+(?:-[0-9A-Za-z.]+)?)'/", $config, $version) || $this->read('vendor/autoload.php') === '' || $this->read('public/index.php') === '') {
            throw new UpdateProblem(__('update.problems.not_release'));
        }

        preg_match("/'minimum' => '([\\d.]+)'/", $config, $php);

        return [
            'version' => $version[1], 'php' => $php[1] ?? '0', 'files' => $this->count(), 'bytes' => $bytes,
            'extensions' => $this->extensions(), 'modules' => $this->manifests('modules', 'module.json'),
        ];
    }

    public static function isSafe(string $name): bool
    {
        return $name !== '' && ! str_starts_with($name, '/') && ! preg_match('#(^|/)\.\.?(/|$)|[\\\\\x00-\x1f:]#', $name);
    }

    /** Файл архива текстом, пустая строка, если его нет. */
    public function read(string $path): string
    {
        return (string) $this->zip->getFromName(self::ROOT.$path);
    }

    /** @return array<int, string> расширения PHP, без которых новая версия не работает */
    protected function extensions(): array
    {
        $packages = json_decode($this->read('composer.lock'), true)['packages'] ?? [];
        $needed = $replaced = [];

        foreach ($packages as $package) {
            foreach (array_keys((array) ($package['require'] ?? [])) as $name) {
                str_starts_with($name, 'ext-') && $needed[] = substr($name, 4);
            }

            preg_match('#^symfony/polyfill-(\w+)$#', (string) ($package['name'] ?? ''), $match) && $replaced[] = $match[1];
        }

        return array_values(array_diff(array_unique($needed), $replaced));
    }

    /** @return array<string, array<string, mixed>> имя папки => манифест */
    protected function manifests(string $folder, string $file): array
    {
        $manifests = [];

        for ($i = 0; $i < $this->count(); $i++) {
            if (preg_match('#^'.preg_quote(self::ROOT.$folder, '#').'/([^/]+)/'.preg_quote($file, '#').'$#', (string) $this->zip->getNameIndex($i), $match)) {
                $manifest = json_decode((string) $this->zip->getFromIndex($i), true);
                is_array($manifest) && $manifests[$match[1]] = $manifest;
            }
        }

        return $manifests;
    }

    /**
     * Распаковывает файлы архива, начиная с указанного.
     *
     * @param  callable(): bool  $enough
     * @return int с какого файла продолжать
     */
    public function extract(string $target, int $from, callable $enough): int
    {
        for ($i = $from; $i < $this->count(); $i++) {
            $entry = $this->zip->statIndex($i);
            $name = substr((string) $entry['name'], strlen(self::ROOT));

            if (! self::isSafe((string) $entry['name'])) {
                throw new UpdateProblem(__('update.problems.path', ['path' => $name]));
            }

            if ($name === '' || str_ends_with($name, '/')) {
                Files::directory(rtrim($target.'/'.$name, '/'));
            } else {
                Files::directory(dirname($target.'/'.$name));
                // Повреждённый файл libzip не отдаёт: контрольная сумма не сходится.
                $content = $this->zip->getFromIndex($i);

                if ($content === false || strlen($content) !== (int) $entry['size'] || @file_put_contents($target.'/'.$name, $content) !== strlen($content)) {
                    throw new UpdateProblem(__('update.problems.unpack', ['path' => $name]));
                }

                $name === 'artisan' && @chmod($target.'/'.$name, 0755);
            }

            if ($enough()) {
                return $i + 1;
            }
        }

        return $this->count();
    }

    /**
     * Включённые модули, которым не подойдёт новая версия.
     *
     * @param  array{version: string, modules: array<string, array<string, mixed>>}  $info
     * @return array<int, string>
     */
    public static function moduleProblems(array $info, ModuleManager $modules): array
    {
        $after = [];

        foreach ($modules->all() as $name => $module) {
            $after[$name] = ['title' => $module->title(), 'version' => $module->version(), 'cms' => $module->requiredCmsVersion(), 'modules' => $module->dependencies()];
        }

        foreach ($info['modules'] as $name => $manifest) {
            if (! isset($after[$name]) || version_compare((string) ($manifest['version'] ?? '0'), $after[$name]['version'], '>=')) {
                $after[$name] = ['title' => $after[$name]['title'] ?? $name, 'version' => (string) ($manifest['version'] ?? '0'), 'cms' => $manifest['requires']['cms'] ?? null, 'modules' => $manifest['requires']['modules'] ?? []];
            }
        }

        $problems = [];
        // Предварительные версии (0.2.0-beta) для модулей считаются обычными.
        $version = strtok($info['version'], '-');

        foreach ($modules->enabledNames() as $name) {
            $module = $after[$name];

            if ($module['cms'] && ! Semver::satisfies($version, $module['cms'])) {
                $problems[] = __('update.problems.module', ['title' => $module['title'], 'required' => $module['cms'], 'version' => $info['version']]);
            }

            foreach ($module['modules'] as $dependency => $constraint) {
                if (! isset($after[$dependency]) || ! Semver::satisfies($after[$dependency]['version'], $constraint)) {
                    $problems[] = __('update.problems.dependency', ['title' => $module['title'], 'name' => $after[$dependency]['title'] ?? $dependency, 'required' => $constraint]);
                }
            }
        }

        return $problems;
    }
}
