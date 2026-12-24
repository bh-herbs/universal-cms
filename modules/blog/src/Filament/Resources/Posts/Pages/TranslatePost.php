<?php

namespace Modules\Blog\Filament\Resources\Posts\Pages;

use App\Cms\Filament\TranslatePage;
use Modules\Blog\Filament\Resources\Posts\PostResource;

class TranslatePost extends TranslatePage
{
    protected static string $resource = PostResource::class;
}
