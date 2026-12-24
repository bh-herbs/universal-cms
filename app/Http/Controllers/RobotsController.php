<?php

namespace App\Http\Controllers;

use App\Cms\Hooks;
use Illuminate\Http\Response;

class RobotsController
{
    /** Модули меняют текст через фильтр "robots.txt". */
    public function __invoke(Hooks $hooks): Response
    {
        $text = "User-agent: *\nDisallow:\n\nSitemap: ".route('sitemap')."\n";

        return response((string) $hooks->filter('robots.txt', $text))->header('Content-Type', 'text/plain; charset=UTF-8');
    }
}
