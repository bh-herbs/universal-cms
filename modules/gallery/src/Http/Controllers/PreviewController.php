<?php

namespace Modules\Gallery\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Modules\Gallery\Models\Photo;
use Modules\Gallery\Preview;

class PreviewController
{
    /** Создаёт копию одного фото и отправляет на готовый файл: дальше его отдаёт сам веб-сервер. */
    public function __invoke(Request $request, string $photo, string $size): RedirectResponse
    {
        $photo = Photo::query()->with('media', 'album')->findOrFail($photo);
        abort_unless($photo->album->status === 'published' || $request->user()?->hasPermission('gallery.manage'), 404);

        return redirect()->away(Preview::make($photo, $size) ?? $photo->media->url())->header('Cache-Control', 'no-store');
    }
}
