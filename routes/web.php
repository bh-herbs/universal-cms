<?php

use App\Http\Controllers\InstallController;
use App\Http\Controllers\SitemapController;
use App\Http\Controllers\ThemeAssetController;
use Illuminate\Support\Facades\Route;

Route::get('install', [InstallController::class, 'show'])->name('install.show');
Route::post('install', [InstallController::class, 'store'])->name('install.store');

Route::get('theme-assets/{theme}/{path}', ThemeAssetController::class)
    ->where('path', '.*')
    ->name('theme.asset');

Route::get('sitemap.xml', SitemapController::class)->name('sitemap');

// Маршрут для всех остальных адресов (FrontController) регистрируется в CmsServiceProvider
// после маршрутов модулей, чтобы не перехватывать их адреса.
