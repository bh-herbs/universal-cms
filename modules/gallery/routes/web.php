<?php

use Illuminate\Support\Facades\Route;
use Modules\Gallery\Http\Controllers\GalleryController;
use Modules\Gallery\Http\Controllers\PreviewController;

Route::get('gallery', [GalleryController::class, 'index'])->name('gallery.index');
Route::get('gallery/preview/{photo}/{size}', PreviewController::class)->whereNumber('photo')->whereIn('size', ['small', 'large'])->name('gallery.preview');
Route::get('gallery/{slug}', [GalleryController::class, 'show'])->name('gallery.show');
