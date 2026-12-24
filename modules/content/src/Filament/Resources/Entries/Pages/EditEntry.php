<?php

namespace Modules\Content\Filament\Resources\Entries\Pages;

use App\Cms\Filament\EditsDraft;
use App\Cms\Filament\HasHistory;
use App\Cms\Filament\TranslatesRecord;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;
use Filament\Support\Icons\Heroicon;
use Modules\Content\Filament\Resources\Entries\EntryResource;
use Modules\Content\Models\Entry;

class EditEntry extends EditRecord
{
    use EditsDraft, HasHistory, TranslatesRecord;

    protected static string $resource = EntryResource::class;

    protected function getHeaderActions(): array
    {
        return [
            ...$this->draftActions(),
            ...$this->historyActions(),
            ...$this->translationActions(),
            Action::make('open')
                ->label(__('content::content.entries.view'))
                ->icon(Heroicon::OutlinedArrowTopRightOnSquare)
                ->color('gray')
                ->url(fn (Entry $record) => $record->url(), shouldOpenInNewTab: true)
                ->visible(fn (Entry $record) => $record->isPublished()),
            DeleteAction::make()->hidden(fn () => $this->draft),
        ];
    }
}
