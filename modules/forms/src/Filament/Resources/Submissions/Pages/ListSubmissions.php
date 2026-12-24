<?php

namespace Modules\Forms\Filament\Resources\Submissions\Pages;

use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Resources\Pages\ListRecords;
use Filament\Support\Icons\Heroicon;
use Modules\Forms\Filament\Resources\Submissions\SubmissionResource;
use Modules\Forms\Models\Form;

class ListSubmissions extends ListRecords
{
    protected static string $resource = SubmissionResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('export')
                ->label(__('forms::forms.submissions.export'))
                ->icon(Heroicon::OutlinedArrowDownTray)
                ->color('gray')
                ->schema([
                    Select::make('form')
                        ->label(__('forms::forms.singular_title'))
                        ->options(fn () => Form::query()->orderBy('name')->pluck('name', 'id'))
                        ->default(fn () => Form::query()->orderBy('name')->value('id'))
                        ->required(),
                ])
                ->modalSubmitActionLabel(__('forms::forms.submissions.download'))
                ->visible(fn () => Form::query()->exists())
                // Обычная ссылка, а не ответ Livewire: он собрал бы весь файл в памяти.
                ->action(fn (array $data) => $this->redirect(route('forms.export', $data['form']))),
        ];
    }
}
