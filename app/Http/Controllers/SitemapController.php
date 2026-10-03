<?php

namespace App\Http\Controllers;

use App\Cms\Hooks;
use Illuminate\Http\Response;

class SitemapController
{
    /** Модули добавляют адреса через фильтр "sitemap.urls": [['loc' => ..., 'lastmod' => ...], ...]. */
    public function __invoke(Hooks $hooks): Response
    {
        $urls = $hooks->filter('sitemap.urls', [['loc' => url('/')]]);

        return response()
            ->view('cms.sitemap', ['urls' => collect($urls)->unique('loc')])
            ->header('Content-Type', 'application/xml; charset=UTF-8');
    }
}
