<?php

namespace Modules\Gallery\Filament\Resources\Albums\Pages;

use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;
use Filament\Support\Icons\Heroicon;
use Modules\Gallery\Filament\Resources\Albums\AlbumResource;
use Modules\Gallery\Models\Album;

class EditAlbum extends EditRecord
{
    protected static string $resource = AlbumResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('open')
                ->label(__('gallery::gallery.albums.open'))
                ->icon(Heroicon::OutlinedArrowTopRightOnSquare)
                ->color('gray')
                ->url(fn (Album $record) => $record->url(), shouldOpenInNewTab: true)
                ->visible(fn (Album $record) => $record->status === 'published'),
            DeleteAction::make()->modalDescription(__('gallery::gallery.albums.delete_hint')),
        ];
    }
}
