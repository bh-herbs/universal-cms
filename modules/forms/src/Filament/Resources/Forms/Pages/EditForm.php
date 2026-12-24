<?php

namespace Modules\Forms\Filament\Resources\Forms\Pages;

use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;
use Modules\Forms\Filament\Resources\Forms\FormResource;

class EditForm extends EditRecord
{
    protected static string $resource = FormResource::class;

    protected function getHeaderActions(): array
    {
        return [DeleteAction::make()->modalDescription(__('forms::forms.form.delete_warning'))];
    }

    protected function mutateFormDataBeforeSave(array $data): array
    {
        // Без chat_id токен не нужен: очищенное поле чата отключает Telegram и стирает токен.
        return blank($data['telegram_chat_id'] ?? null) ? ['telegram_token' => null] + $data : $data;
    }

    protected function afterSave(): void
    {
        // Токен не должен оставаться в состоянии страницы, которое уходит в браузер.
        $this->data['telegram_token'] = null;
    }
}
