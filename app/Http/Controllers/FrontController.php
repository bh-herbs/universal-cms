<?php

namespace App\Http\Controllers;

use App\Cms\Hooks;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Обрабатывает все адреса сайта, которые не заняли маршруты модулей.
 * Модули отвечают на адрес через фильтр "front.resolve": получают (null, $path)
 * и возвращают ответ, если адрес их.
 */
class FrontController
{
    public function __invoke(Request $request, Hooks $hooks, ?string $path = null): Response
    {
        $path = trim((string) $path, '/');

        $response = $hooks->filter('front.resolve', null, $path, $request);

        if ($response instanceof Response) {
            return $response;
        }

        abort_unless($path === '', 404);

        return response()->view('theme::home');
    }
}
