<?php

use App\Http\Controllers\InstallController;
use App\Http\Controllers\PreviewController;
use App\Http\Controllers\RobotsController;
use App\Http\Controllers\SitemapController;
use App\Http\Controllers\ThemeAssetController;
use App\Http\Controllers\UpdateUploadController;
use Illuminate\Support\Facades\Route;

Route::get('install', [InstallController::class, 'show'])->name('install.show');
Route::post('install', [InstallController::class, 'store'])->name('install.store');

Route::get('theme-assets/{theme}/{path}', ThemeAssetController::class)
    ->where('path', '.*')
    ->name('theme.asset');

Route::get('admin/preview/{revision}', PreviewController::class)->whereNumber('revision')->name('content.preview');

Route::post('admin/update/upload', UpdateUploadController::class)->name('cms.update.upload');

Route::get('sitemap.xml', SitemapController::class)->name('sitemap');
Route::get('robots.txt', RobotsController::class)->name('robots');

// Маршрут для всех остальных адресов (FrontController) регистрируется в CmsServiceProvider
// после маршрутов модулей, чтобы не перехватывать их адреса.
