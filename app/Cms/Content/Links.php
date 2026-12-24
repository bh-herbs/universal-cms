<?php

namespace App\Cms\Content;

/**
 * Проверка ссылок, которые вводят в админке: javascript: и похожие схемы запрещены.
 */
class Links
{
    public const SCHEMES = ['http', 'https', 'mailto', 'tel', 'sms'];

    public static function isSafe(string $url): bool
    {
        // Браузер пропускает пробелы и управляющие символы внутри схемы: "java\nscript:".
        $url = (string) preg_replace('/[\x00-\x20\x7F]+/', '', $url);

        return ! preg_match('/^([^\/?#:]*):/', $url, $match)
            || in_array(strtolower($match[1]), self::SCHEMES, true);
    }
}
