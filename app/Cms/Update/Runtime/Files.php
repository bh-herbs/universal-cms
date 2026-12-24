<?php

namespace App\Cms\Update\Runtime;

use RuntimeException;

/**
 * Замена файлов CMS переименованием: новые лежат в new/, прежние откладываются в old/. Каждую часть можно
 * повторить после обрыва: что уже сделано, видно по самим файлам.
 */
final class Files
{
    public function __construct(private string $base, private string $new, private string $old) {}

    /** @param  array{path: string, type: string}  $item */
    public function replace(array $item): void
    {
        [$target, $new, $old] = $this->paths($item['path']);

        if (! file_exists($new)) {
            // Уже заменили до обрыва.
            file_exists($target) || throw new RuntimeException("The new version of {$item['path']} is missing");

            return;
        }

        if ($item['type'] === 'file') {
            // Файл заменяется одним действием: без public/index.php некому было бы продолжить.
            is_file($target) && ! is_file($old) && $this->copy($target, $old);
            $this->move($new, $target);

            return;
        }

        if (is_dir($target) && ! is_dir($old)) {
            $this->move($target, $old);
        }

        $this->move($new, $target);
    }

    /** @param  array{path: string, type: string}  $item */
    public function restore(array $item): void
    {
        [$target, $new, $old] = $this->paths($item['path']);

        if (! file_exists($old)) {
            // Либо до этой части не дошли, либо раньше её не было. Во втором случае новая версия уже не в new/.
            if (file_exists($target) && ! file_exists($new) && empty($item['existed'])) {
                $this->move($target, $new);
            }

            return;
        }

        if ($item['type'] === 'file') {
            $this->copy($old, $target);
            @unlink($old);

            return;
        }

        if (is_dir($target)) {
            file_exists($new) ? $this->move($target, $new.'-'.bin2hex(random_bytes(4))) : $this->move($target, $new);
        }

        $this->move($old, $target);
    }

    /** @return array{0: string, 1: string, 2: string} */
    private function paths(string $path): array
    {
        return [$this->base.'/'.$path, $this->new.'/'.$path, $this->old.'/'.$path];
    }

    private function move(string $from, string $to): void
    {
        self::directory(dirname($to));

        if (! @rename($from, $to)) {
            throw new RuntimeException("Cannot move {$from} to {$to}: ".(error_get_last()['message'] ?? ''));
        }

        clearstatcache(true);
        function_exists('opcache_invalidate') && is_file($to) && @opcache_invalidate($to, true);
    }

    private function copy(string $from, string $to): void
    {
        self::directory(dirname($to));
        $temporary = $to.'.cms-new';

        if (! @copy($from, $temporary) || filesize($temporary) !== filesize($from) || ! @rename($temporary, $to)) {
            throw new RuntimeException("Cannot copy {$from} to {$to}: ".(error_get_last()['message'] ?? ''));
        }

        clearstatcache(true);
        function_exists('opcache_invalidate') && @opcache_invalidate($to, true);
    }

    public static function directory(string $path): void
    {
        if (! is_dir($path) && ! @mkdir($path, 0755, true) && ! is_dir($path)) {
            throw new RuntimeException("Cannot create {$path}");
        }
    }

    /**
     * Удаляет папку частями. Ссылки удаляет, но внутрь них не заходит.
     *
     * @param  callable(): bool  $enough  время этого запроса вышло
     * @return bool удалено всё
     */
    public static function delete(string $path, callable $enough): bool
    {
        if (is_link($path) || is_file($path)) {
            return @unlink($path);
        }

        if (! is_dir($path)) {
            return true;
        }

        foreach (@scandir($path) ?: [] as $name) {
            // Сначала удаляем, потом смотрим на часы: каждая порция что-нибудь да сделает.
            if ($name !== '.' && $name !== '..' && (! self::delete($path.'/'.$name, $enough) || $enough())) {
                return false;
            }
        }

        return @rmdir($path);
    }
}
