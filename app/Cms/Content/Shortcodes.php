<?php

namespace App\Cms\Content;

/**
 * Шорткоды модулей в тексте страниц и записей: [form contact], [gallery summer-2026].
 * Модуль вызывает replace() в фильтре "content.html", то есть после очистки HTML.
 */
class Shortcodes
{
    /**
     * Заменяет [name slug] на HTML. Шорткод внутри <pre>, <code> и атрибутов остаётся текстом,
     * а абзац, в котором кроме шорткода ничего нет, убирается: форма или галерея внутри <p> невозможна.
     *
     * @param  callable(string): string  $render  получает slug, возвращает готовый HTML
     */
    public static function replace(string $html, string $name, callable $render): string
    {
        if (! str_contains($html, '['.$name)) {
            return $html;
        }

        $name = preg_quote($name, '~');
        $code = "\\[{$name}(?:\\s|&nbsp;)+([A-Za-z0-9_-]+)(?:\\s|&nbsp;)*\\]";
        $space = '(?:\s|&nbsp;|<br\s*/?>)*';

        return (string) preg_replace_callback(
            '~<(pre|code)\\b.*?</\\1\\s*>(*SKIP)(*FAIL)'
                ."|<p\\b[^>]*>{$space}{$code}{$space}</p>"
                .'|<(?:"[^"]*"|[^">])*>(*SKIP)(*FAIL)'
                ."|{$code}~su",
            fn (array $match): string => $render(end($match)),
            $html,
        );
    }
}
