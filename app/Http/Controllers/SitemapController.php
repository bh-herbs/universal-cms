<?php

namespace App\Http\Controllers;

use App\Cms\Hooks;
use App\Cms\Locales;
use Illuminate\Http\Response;

class SitemapController
{
    /** Модули добавляют адреса через фильтр "sitemap.urls": [['loc' => ..., 'lastmod' => ...], ...]. На сайте с несколькими языками он вызывается для каждого. */
    public function __invoke(Hooks $hooks, Locales $locales): Response
    {
        $urls = [];

        foreach (array_keys($locales->languages()) as $locale) {
            $urls = [...$urls, ...$locales->within($locale, fn () => $hooks->filter('sitemap.urls', [['loc' => url('/')]]))];
        }

        return response()
            ->view('cms.sitemap', ['urls' => collect($urls)->unique('loc')])
            ->header('Content-Type', 'application/xml; charset=UTF-8');
    }
}
