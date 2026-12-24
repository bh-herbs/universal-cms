<?php

namespace Modules\Blog\Filament\Resources\Categories\Pages;

use App\Cms\Filament\TranslatesRecord;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;
use Modules\Blog\Filament\Resources\Categories\CategoryResource;

class EditCategory extends EditRecord
{
    use TranslatesRecord;

    protected static string $resource = CategoryResource::class;

    protected function getHeaderActions(): array
    {
        return [
            ...$this->translationActions(),
            DeleteAction::make(),
        ];
    }
}
