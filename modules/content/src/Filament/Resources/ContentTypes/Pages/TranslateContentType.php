<?php

namespace Modules\Content\Filament\Resources\ContentTypes\Pages;

use App\Cms\Filament\TranslatePage;
use Modules\Content\Filament\Resources\ContentTypes\ContentTypeResource;

class TranslateContentType extends TranslatePage
{
    protected static string $resource = ContentTypeResource::class;
}
