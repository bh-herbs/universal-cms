<?php

namespace Modules\Blog\Filament\Resources\Categories\Pages;

use App\Cms\Filament\TranslatePage;
use Modules\Blog\Filament\Resources\Categories\CategoryResource;

class TranslateCategory extends TranslatePage
{
    protected static string $resource = CategoryResource::class;
}
