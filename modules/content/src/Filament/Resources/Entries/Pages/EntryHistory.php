<?php

namespace Modules\Content\Filament\Resources\Entries\Pages;

use App\Cms\Filament\HistoryPage;
use Modules\Content\Filament\Resources\Entries\EntryResource;

class EntryHistory extends HistoryPage
{
    protected static string $resource = EntryResource::class;
}
