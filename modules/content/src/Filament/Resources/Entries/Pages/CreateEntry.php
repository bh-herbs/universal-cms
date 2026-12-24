<?php

namespace Modules\Content\Filament\Resources\Entries\Pages;

use Filament\Resources\Pages\CreateRecord;
use Modules\Content\Filament\Resources\Entries\EntryResource;

class CreateEntry extends CreateRecord
{
    protected static string $resource = EntryResource::class;

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        return ['type' => EntryResource::type()->key, 'user_id' => auth()->id()] + $data;
    }
}
