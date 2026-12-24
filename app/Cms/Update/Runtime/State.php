<?php

namespace App\Cms\Update\Runtime;

use RuntimeException;

/**
 * Состояние обновления в файле state.json. Каждое сохранение целиком заменяет файл, поэтому обрыв
 * не оставит его наполовину записанным.
 *
 * Файлы этой папки работают и без Laravel: во время замены vendor его нет.
 */
final class State
{
    /** @var array<string, mixed> */
    public array $data = [];

    public function __construct(public readonly string $directory)
    {
        $this->load();
    }

    public function path(string $name = ''): string
    {
        return $this->directory.($name === '' ? '' : '/'.$name);
    }

    public function load(): void
    {
        $data = json_decode((string) @file_get_contents($this->path('state.json')), true);
        $this->data = is_array($data) ? $data : [];
    }

    public function get(string $key, mixed $default = null): mixed
    {
        return $this->data[$key] ?? $default;
    }

    /** @param  array<string, mixed>  $values */
    public function save(array $values = []): void
    {
        $this->data = $values + $this->data;
        $json = json_encode($this->data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        $temporary = $this->path('state.json.new');

        if (@file_put_contents($temporary, $json) !== strlen($json) || ! @rename($temporary, $this->path('state.json'))) {
            throw new RuntimeException('Cannot write '.$this->path('state.json').': is the disk full?');
        }
    }

    public function log(string $text): void
    {
        @file_put_contents($this->path('update.log'), '['.gmdate('Y-m-d H:i:s').'] '.str_replace("\n", ' ', $text)."\n", FILE_APPEND);
    }

    /**
     * Выполняет действие, если его не выполняет другой запрос.
     *
     * @template T
     *
     * @param  callable(): T  $callback
     * @return T|null
     */
    public function locked(callable $callback): mixed
    {
        $lock = @fopen($this->path('lock'), 'c');

        if (! $lock || ! flock($lock, LOCK_EX | LOCK_NB)) {
            return null;
        }

        try {
            $this->load();

            return $callback();
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }
}
