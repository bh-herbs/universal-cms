<?php

use Illuminate\Support\Facades\Route;
use Modules\Forms\Http\Controllers\ExportController;
use Modules\Forms\Http\Controllers\SubmitController;

Route::post('forms/{slug}', SubmitController::class)->name('forms.submit');
Route::get('admin/forms-export/{form}', ExportController::class)->whereNumber('form')->name('forms.export');
