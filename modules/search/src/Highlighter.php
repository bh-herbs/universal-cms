<?php

namespace Modules\Search;

use App\Cms\Content\SearchQuery;
use Illuminate\Support\HtmlString;

/**
 * Отрывок текста вокруг найденных слов и их подсветка. На входе обычный текст, на выходе безопасный HTML.
 */
class Highlighter
{
    protected const LENGTH = 220;

    /** Сколько букв показать перед первым найденным словом. */
    protected const BEFORE = 60;

    public function __construct(protected SearchQuery $query) {}

    public function excerpt(string $text): HtmlString
    {
        if (mb_strlen($text) <= self::LENGTH) {
            return $this->highlight($text);
        }

        $first = array_key_first($this->ranges($text)) ?? 0;
        $start = max(0, min($first - self::BEFORE, mb_strlen($text) - self::LENGTH));

        // Начинаем с целого слова.
        if ($start > 0 && ($space = mb_strpos($text, ' ', $start)) !== false && $space < $first) {
            $start = $space + 1;
        }

        $part = mb_substr($text, $start, self::LENGTH);
        $end = $start + mb_strlen($part) < mb_strlen($text);

        if ($end && ($space = mb_strrpos($part, ' ')) !== false && $space > self::LENGTH / 2) {
            $part = mb_substr($part, 0, $space);
        }

        return new HtmlString(($start > 0 ? '… ' : '').$this->highlight($part).($end ? ' …' : ''));
    }

    public function highlight(string $text): HtmlString
    {
        $html = '';
        $position = 0;

        foreach ($this->ranges($text) as $start => $end) {
            $html .= e(mb_substr($text, $position, $start - $position)).'<mark>'.e(mb_substr($text, $start, $end - $start)).'</mark>';
            $position = $end;
        }

        return new HtmlString($html.e(mb_substr($text, $position)));
    }

    /** @return array<int, int> начало => конец найденных мест, без пересечений, по порядку */
    protected function ranges(string $text): array
    {
        $folded = SearchQuery::fold($text);
        $found = [];

        foreach ($this->query->words as $word) {
            for ($offset = 0; ($start = mb_strpos($folded, $word, $offset)) !== false; $offset = $start + mb_strlen($word)) {
                $found[] = [$start, $start + mb_strlen($word)];
            }
        }

        sort($found);
        $ranges = [];
        $last = null;

        foreach ($found as [$start, $end]) {
            if ($last !== null && $start <= $ranges[$last]) {
                $ranges[$last] = max($ranges[$last], $end);
            } else {
                $ranges[$last = $start] = $end;
            }
        }

        return $ranges;
    }
}
