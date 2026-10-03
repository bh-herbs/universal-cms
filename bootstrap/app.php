<?php

use App\Cms\Install\Installer;
use App\Http\Middleware\EnsureInstalled;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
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
        $middleware->web(append: [EnsureInstalled::class]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );

        // Страница 404 сайта рисуется темой.
        $exceptions->render(function (NotFoundHttpException $e, Request $request) {
            if (Installer::isInstalled() && ! $request->expectsJson() && ! $request->is('admin', 'admin/*')) {
                return response()->view('theme::404', [], 404);
            }
        });
    })->create();
