<?php

namespace App\Filament\Resources\Menus\Pages;

use App\Cms\Filament\TranslatesRecord;
use App\Filament\Resources\Menus\MenuResource;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditMenu extends EditRecord
{
    use TranslatesRecord;

    protected static string $resource = MenuResource::class;

    protected function getHeaderActions(): array
    {
        return [
            ...$this->translationActions(),
            DeleteAction::make(),
        ];
    }
}
