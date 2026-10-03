<?php

namespace App\Http\Controllers;

use App\Cms\Themes\ThemeManager;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Отдаёт файлы из themes/{тема}/assets. Темы лежат вне public/, чтобы их можно было
 * устанавливать и обновлять как единое целое вместе с шаблонами.
 */
class ThemeAssetController
{
    protected const TYPES = [
        'css' => 'text/css',
        'js' => 'application/javascript',
        'svg' => 'image/svg+xml',
        'png' => 'image/png',
        'jpg' => 'image/jpeg',
        'jpeg' => 'image/jpeg',
        'gif' => 'image/gif',
        'webp' => 'image/webp',
        'avif' => 'image/avif',
        'ico' => 'image/x-icon',
        'woff' => 'font/woff',
        'woff2' => 'font/woff2',
    ];

    public function __invoke(ThemeManager $themes, string $theme, string $path): BinaryFileResponse
    {
        $root = realpath($themes->path('assets', $theme));
        $file = $root ? realpath($root.'/'.$path) : false;
        $type = self::TYPES[strtolower(pathinfo((string) $file, PATHINFO_EXTENSION))] ?? null;

        abort_unless($file && $type && str_starts_with($file, $root.DIRECTORY_SEPARATOR) && is_file($file), 404);

        return response()->file($file, [
            'Content-Type' => $type,
            'Cache-Control' => 'public, max-age=31536000, immutable',
        ]);
    }
}
