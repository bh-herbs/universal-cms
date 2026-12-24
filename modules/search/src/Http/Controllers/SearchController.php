<?php

namespace Modules\Search\Http\Controllers;

use App\Cms\Content\SearchQuery;
use App\Cms\Hooks;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\View\View;
use Modules\Search\Highlighter;

class SearchController
{
    protected const PER_PAGE = 10;

    /**
     * Модуль не знает, где искать: источники отвечают через фильтр "search.results" массивами
     * ['title' => обычный текст, 'url' => адрес, 'text' => обычный текст, 'date' => дата или null].
     */
    public function __invoke(Request $request, Hooks $hooks): View
    {
        $query = new SearchQuery(is_string($text = $request->query('q')) ? $text : '');
        $results = $query->isEmpty() ? collect() : collect($hooks->filter('search.results', [], $query));

        // Сначала то, что нашлось в заголовке, затем свежее.
        $results = $results->sort(fn (array $a, array $b) => [$query->matches($b['title']), $this->time($b)] <=> [$query->matches($a['title']), $this->time($a)])->values();
        $page = max(1, (int) $request->query('page'));
        $highlighter = new Highlighter($query);

        return view('search::index', [
            'query' => $query,
            'results' => (new LengthAwarePaginator(
                $results->forPage($page, self::PER_PAGE)->map(fn (array $result) => [
                    ...$result,
                    'title' => $highlighter->highlight($result['title']),
                    'text' => $highlighter->excerpt((string) ($result['text'] ?? '')),
                    'date' => $result['date'] ?? null,
                ]),
                $results->count(),
                self::PER_PAGE,
                $page,
                ['path' => route('search')],
            ))->appends(['q' => $query->text]),
        ]);
    }

    protected function time(array $result): int
    {
        return isset($result['date']) ? $result['date']->getTimestamp() : 0;
    }
}
