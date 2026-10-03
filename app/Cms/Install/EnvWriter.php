<?php

namespace App\Cms\Install;

/**
 * Записывает значения в файл .env, сохраняя остальные строки.
 */
class EnvWriter
{
    public function __construct(protected string $path) {}

    /** @param  array<string, string|int|bool|null>  $values */
    public function set(array $values): void
    {
        $content = is_file($this->path) ? (string) file_get_contents($this->path) : '';

        foreach ($values as $key => $value) {
            $line = $key.'='.$this->format($value);
            $pattern = '/^#?\s*'.preg_quote($key, '/').'=.*$/m';

            $content = preg_match($pattern, $content)
                ? preg_replace($pattern, str_replace(['\\', '$'], ['\\\\', '\\$'], $line), $content, 1)
                : rtrim($content, "\n")."\n".$line."\n";
        }

        file_put_contents($this->path, $content);
    }

    protected function format(string|int|bool|null $value): string
    {
        if ($value === null) {
            return 'null';
        }

        if (is_bool($value)) {
            return $value ? 'true' : 'false';
        }

        $value = (string) $value;

        if ($value === '' || preg_match('/[\s#"\'\\\\$=]/', $value)) {
            return '"'.str_replace(['\\', '"', '$'], ['\\\\', '\\"', '\\$'], $value).'"';
        }

        return $value;
    }
}
