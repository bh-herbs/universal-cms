<?php

namespace Modules\Blog\Filament\Resources\Posts\Pages;

use App\Cms\Filament\HistoryPage;
use Modules\Blog\Filament\Resources\Posts\PostResource;

class PostHistory extends HistoryPage
{
    protected static string $resource = PostResource::class;
}
