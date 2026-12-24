<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Defer\DeferredCallbackCollection;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Отпускает посетителя до задач defer(). PHP-FPM и LiteSpeed умеют это сами, а Apache с mod_php держит соединение,
 * пока не закончится скрипт: браузер и прокси не знают, что ответ уже весь.
 *
 * Поэтому, если задачи есть, сообщаем точную длину ответа и просим закрыть соединение. Сам ответ отправляет
 * Response::send(), он же вызывает flush().
 */
class AnswerBeforeDeferredWork
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        if (count(app(DeferredCallbackCollection::class)) === 0) {
            return $response;
        }

        // Посетитель мог уже уйти, а задачи нужно довести до конца.
        ignore_user_abort(true);

        if ($this->serverFinishesResponse() || ! $this->hasKnownLength($request, $response)) {
            return $response;
        }

        // Сжатие меняет длину, и ответ снова закончился бы только вместе со скриптом.
        if (function_exists('apache_setenv')) {
            @apache_setenv('no-gzip', '1');
            @apache_setenv('no-brotli', '1');
        }
        @ini_set('zlib.output_compression', '0');

        $response->headers->set('Content-Length', (string) strlen((string) $response->getContent()));
        // Без этого браузер отправил бы следующий запрос в то же соединение и ждал бы вместе с ним.
        $response->headers->set('Connection', 'close');

        return $response;
    }

    protected function serverFinishesResponse(): bool
    {
        return function_exists('fastcgi_finish_request') || function_exists('litespeed_finish_request');
    }

    protected function hasKnownLength(Request $request, Response $response): bool
    {
        return ! $request->isMethod('HEAD')
            && ! $response->isInformational()
            && ! $response->isEmpty()
            && ! $response instanceof StreamedResponse
            && ! $response instanceof BinaryFileResponse
            && ! $response->headers->has('Transfer-Encoding');
    }
}
