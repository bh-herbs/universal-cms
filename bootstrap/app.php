<?php

use App\Cms\Alternates;
use App\Cms\Api\ApiError;
use App\Cms\Install\Installer;
use App\Http\Middleware\AnswerBeforeDeferredWork;
use App\Http\Middleware\CachePages;
use App\Http\Middleware\DetectLanguage;
use App\Http\Middleware\EnsureInstalled;
use App\Http\Middleware\PublishScheduled;
use App\Http\Middleware\TrustProxies;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Middleware\TrustProxies as BaseTrustProxies;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\MethodNotAllowedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

// Первый запуск на хостинге: создаём .env из шаблона с новым ключом, чтобы открылся мастер установки.
$basePath = dirname(__DIR__);

if (! file_exists($basePath.'/.env') && file_exists($basePath.'/.env.example')) {
    $env = (string) file_get_contents($basePath.'/.env.example');
    $key = 'base64:'.base64_encode(random_bytes(32));
    file_put_contents($basePath.'/.env', preg_replace('/^APP_KEY=.*$/m', 'APP_KEY='.$key, $env));
}

return Application::configure(basePath: $basePath)
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Первым: он смотрит на ответ, который уже прошёл через всех остальных.
        $middleware->prepend([AnswerBeforeDeferredWork::class, DetectLanguage::class]);
        $middleware->replace(BaseTrustProxies::class, TrustProxies::class);
        $middleware->web(prepend: [CachePages::class], append: [EnsureInstalled::class, PublishScheduled::class]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );

        $exceptions->render(fn (MethodNotAllowedHttpException $e, Request $request) => $request->is('api/v1', 'api/v1/*')
            ? ApiError::response(405, 'read_only', 'This API is read-only: use GET.', ['Allow' => 'GET, HEAD'])
            : null);

        // Страница 404 сайта рисуется темой.
        $exceptions->render(function (NotFoundHttpException $e, Request $request) {
            if (Installer::isInstalled() && ! $request->expectsJson() && ! $request->is('admin', 'admin/*')) {
                app(Alternates::class)->set([]);

                return response()->view('theme::404', [], 404);
            }
        });
    })->create();
