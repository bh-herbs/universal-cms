<?php

namespace App\Cms\Content;

/**
 * Сравнение двух текстов: сначала по абзацам, внутри изменённых абзацев по словам.
 * Память ограничена: очень длинные изменённые куски показываем целиком, без поиска общих слов.
 */
class TextDiff
{
    /** Больше ячеек таблицы не строим: на хостинге 128 МБ. */
    protected const CELLS = 400000;

    /** Текст из HTML, где каждый абзац и пункт списка на своей строке. */
    public static function fromHtml(string $html): string
    {
        $html = (string) preg_replace('#<(/p|/h[1-6]|/li|/blockquote|/tr|/pre|/div|br\s*/?|hr\s*/?)>#i', "$0\n", $html);
        $text = html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5);

        return trim((string) preg_replace(['/[^\S\n]+/u', '/\s*\n\s*/u'], [' ', "\n"], $text));
    }

    /**
     * @return array<int, array{0: string, 1: string}> куски по порядку: "=", "-" или "+" и сам текст
     */
    public static function compare(string $old, string $new): array
    {
        $result = [];
        [$removed, $added] = [[], []];

        $flush = function () use (&$result, &$removed, &$added): void {
            if ($removed && $added) {
                array_push($result, ...self::diff(self::words(implode('', $removed)), self::words(implode('', $added))));
            } else {
                $removed && $result[] = ['-', implode('', $removed)];
                $added && $result[] = ['+', implode('', $added)];
            }

            [$removed, $added] = [[], []];
        };

        foreach (self::diff(self::lines($old), self::lines($new)) as [$sign, $text]) {
            if ($sign === '=') {
                $flush();
                $result[] = ['=', $text];
            } else {
                $sign === '-' ? $removed[] = $text : $added[] = $text;
            }
        }

        $flush();

        return self::merge($result);
    }

    /** @return array<int, string> */
    protected static function lines(string $text): array
    {
        return $text === '' ? [] : preg_split('/(?<=\n)/', $text);
    }

    /** @return array<int, string> */
    protected static function words(string $text): array
    {
        return preg_split('/(?<=\s)(?=\S)/u', $text) ?: [$text];
    }

    /**
     * @param  array<int, string>  $old
     * @param  array<int, string>  $new
     * @return array<int, array{0: string, 1: string}>
     */
    protected static function diff(array $old, array $new): array
    {
        $head = [];
        $tail = [];

        while ($old && $new && reset($old) === reset($new)) {
            $head[] = ['=', array_shift($old)];
            array_shift($new);
        }

        while ($old && $new && end($old) === end($new)) {
            array_unshift($tail, ['=', array_pop($old)]);
            array_pop($new);
        }

        [$n, $m] = [count($old), count($new)];

        if ($n === 0 || $m === 0 || $n * $m > self::CELLS) {
            return [...$head, ...array_map(fn (string $text) => ['-', $text], $old), ...array_map(fn (string $text) => ['+', $text], $new), ...$tail];
        }

        // Длина наибольшей общей последовательности для каждого остатка.
        $table = [$n => array_fill(0, $m + 1, 0)];

        for ($i = $n - 1; $i >= 0; $i--) {
            $table[$i] = array_fill(0, $m + 1, 0);

            for ($j = $m - 1; $j >= 0; $j--) {
                $table[$i][$j] = $old[$i] === $new[$j] ? $table[$i + 1][$j + 1] + 1 : max($table[$i + 1][$j], $table[$i][$j + 1]);
            }
        }

        $middle = [];

        for ($i = $j = 0; $i < $n || $j < $m;) {
            if ($i < $n && $j < $m && $old[$i] === $new[$j]) {
                $middle[] = ['=', $old[$i]];
                $i++;
                $j++;
            } elseif ($j >= $m || ($i < $n && $table[$i + 1][$j] >= $table[$i][$j + 1])) {
                $middle[] = ['-', $old[$i++]];
            } else {
                $middle[] = ['+', $new[$j++]];
            }
        }

        return [...$head, ...$middle, ...$tail];
    }

    /**
     * @param  array<int, array{0: string, 1: string}>  $parts
     * @return array<int, array{0: string, 1: string}>
     */
    protected static function merge(array $parts): array
    {
        $result = [];

        foreach ($parts as [$sign, $text]) {
            $last = array_key_last($result);

            if ($last !== null && $result[$last][0] === $sign) {
                $result[$last][1] .= $text;
            } else {
                $result[] = [$sign, $text];
            }
        }

        return $result;
    }
}
