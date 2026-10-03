<?php

namespace App\Cms\Modules;

use InvalidArgumentException;

/**
 * Описание модуля из его module.json.
 */
class Module
{
    public function __construct(
        public readonly string $name,
        public readonly string $path,
        public readonly array $manifest,
    ) {}

    public static function fromPath(string $path): self
    {
        $file = $path.DIRECTORY_SEPARATOR.'module.json';

        if (! is_file($file)) {
            throw new InvalidArgumentException("Не найден module.json в {$path}");
        }

        $manifest = json_decode((string) file_get_contents($file), true);

        if (! is_array($manifest)) {
            throw new InvalidArgumentException("Некорректный JSON в {$file}");
        }

        static::validate($manifest, $file);

        return new self($manifest['name'], $path, $manifest);
    }

    public static function validate(array $manifest, string $source): void
    {
        foreach (['name', 'title', 'version'] as $key) {
            if (empty($manifest[$key]) || ! is_string($manifest[$key])) {
                throw new InvalidArgumentException("В {$source} не заполнено поле \"{$key}\"");
            }
        }

        if (! preg_match('/^[a-z][a-z0-9-]*$/', $manifest['name'])) {
            throw new InvalidArgumentException("Имя модуля \"{$manifest['name']}\" может содержать только латиницу в нижнем регистре, цифры и дефис");
        }
    }

    public function title(): string
    {
        return $this->manifest['title'];
    }

    public function version(): string
    {
        return $this->manifest['version'];
    }

    public function description(): string
    {
        return $this->manifest['description'] ?? '';
    }

    /** Ограничение на версию ядра, например "^0.1". */
    public function requiredCmsVersion(): ?string
    {
        return $this->manifest['requires']['cms'] ?? null;
    }

    /** @return array<string, string> имя модуля => ограничение версии */
    public function dependencies(): array
    {
        return $this->manifest['requires']['modules'] ?? [];
    }

    /** @return array<string, string> ключ права => описание */
    public function permissions(): array
    {
        return $this->manifest['permissions'] ?? [];
    }

    /** Корневое пространство имён PHP-классов модуля, например "Modules\Blog\". */
    public function namespace(): string
    {
        $default = 'Modules\\'.str_replace(' ', '', ucwords(str_replace('-', ' ', $this->name))).'\\';

        return rtrim($this->manifest['namespace'] ?? $default, '\\').'\\';
    }

    public function provider(): ?string
    {
        return $this->manifest['provider'] ?? null;
    }

    public function isCore(): bool
    {
        return (bool) ($this->manifest['core'] ?? false);
    }

    public function path(string $relative = ''): string
    {
        return $relative === '' ? $this->path : $this->path.DIRECTORY_SEPARATOR.$relative;
    }

    public function srcPath(): string
    {
        return $this->path('src');
    }
}
