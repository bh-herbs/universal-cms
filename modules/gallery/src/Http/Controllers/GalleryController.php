<?php

namespace Modules\Gallery\Http\Controllers;

use Illuminate\View\View;
use Modules\Gallery\Models\Album;

class GalleryController
{
    public function index(): View
    {
        return view('gallery::index', [
            'albums' => Album::query()->published()->withCount('photos')->latest('id')->paginate(24),
        ]);
    }

    public function show(string $slug): View
    {
        return view('gallery::show', ['album' => Album::query()->published()->where('slug', $slug)->firstOrFail()]);
    }
}
