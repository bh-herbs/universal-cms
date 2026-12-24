<?php

namespace Modules\Content\Filament\Resources\ContentTypes\Pages;

use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Forms\Components\FileUpload;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Support\Exceptions\Halt;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Arr;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Modules\Content\Filament\Resources\ContentTypes\ContentTypeResource;
use Modules\Content\InvalidSchema;
use Modules\Content\TypeTransfer;

class ListContentTypes extends ListRecords
{
    protected static string $resource = ContentTypeResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('import')
                ->label(__('content::content.import.action'))
                ->icon(Heroicon::OutlinedArrowUpTray)
                ->color('gray')
                ->modalDescription(__('content::content.import.hint'))
                ->schema([
                    FileUpload::make('file')
                        ->label(__('content::content.import.file'))
                        ->acceptedFileTypes(['application/json', 'text/plain'])
                        ->maxSize(TypeTransfer::MAX_BYTES / 1024)
                        // Файл нужен один раз, на диске его не оставляем.
                        ->storeFiles(false)
                        ->live()
                        ->required(),
                    TextEntry::make('plan')
                        ->label(__('content::content.import.plan'))
                        ->state(fn (Get $get) => $this->importPlan(Arr::first(Arr::wrap($get('file')))))
                        ->listWithLineBreaks()
                        ->visible(fn (Get $get) => filled($get('file'))),
                ])
                ->action(function (array $data): void {
                    try {
                        $transfer = app(TypeTransfer::class);
                        $type = $transfer->apply($transfer->read((string) $data['file']->get()));
                    } catch (InvalidSchema $e) {
                        Notification::make()->danger()->title(__('content::content.import.failed'))->body($e->getMessage())->send();

                        throw new Halt;
                    }

                    Notification::make()->success()->title(__('content::content.import.done', ['title' => $type->title]))->send();
                    $this->redirect(ContentTypeResource::getUrl('edit', ['record' => $type]));
                }),
            CreateAction::make(),
        ];
    }

    /** @return array<int, string> что изменится, если импортировать этот файл */
    protected function importPlan(mixed $file): array
    {
        if (! $file instanceof TemporaryUploadedFile) {
            return [];
        }

        try {
            $transfer = app(TypeTransfer::class);

            return $transfer->plan($transfer->read((string) $file->get()))['lines'];
        } catch (InvalidSchema $e) {
            return [$e->getMessage()];
        }
    }
}
