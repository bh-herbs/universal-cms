<?php

namespace Modules\Content\Filament\Resources\ContentTypes\Pages;

use Filament\Resources\Pages\CreateRecord;
use Modules\Content\Filament\Resources\ContentTypes\ContentTypeResource;

class CreateContentType extends CreateRecord
{
    use ChecksSchema;

    protected static string $resource = ContentTypeResource::class;

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        return $this->checkSchema($data);
    }

    /** Полный переход, а не подмена страницы: в меню должен появиться раздел нового типа. */
    protected function getRedirectUrl(): string
    {
        return static::getResource()::getUrl('edit', ['record' => $this->getRecord()]);
    }
}
