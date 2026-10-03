<?php

namespace Modules\Pages\Http\Controllers;

use Modules\Pages\Models\Page;
use Symfony\Component\HttpFoundation\Response;

class PageController
{
    /** Отдаёт страницу по адресу. Пустой адрес — главная страница из настроек. */
    public static function resolve(string $path): ?Response
    {
        $query = Page::query()->published();

        if ($path === '') {
            $homeId = cms_setting('home_page_id');

            if (! $homeId) {
                return null;
            }

            $query->whereKey($homeId);
        } else {
            $query->where('slug', $path);
        }

        $page = $query->first();

        return $page ? response()->view('pages::show', ['page' => $page]) : null;
    }
}
