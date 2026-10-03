<?php

namespace App\Filament\Resources\Roles\Pages;

use App\Filament\Resources\Roles\RoleResource;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditRole extends EditRecord
{
    protected static string $resource = RoleResource::class;

    protected function getHeaderActions(): array
    {
        return [
            // Роль администратора удалить нельзя, иначе можно потерять доступ к сайту.
            DeleteAction::make()->hidden(fn () => $this->record->name === 'admin'),
        ];
    }
}
