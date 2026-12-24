<?php

namespace Modules\Gallery\Filament\Resources\Albums\RelationManagers;

use App\Cms\UploadLimit;
use App\Models\Media;
use Filament\Actions\Action;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\TextInputColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;
use Modules\Gallery\GalleryServiceProvider;
use Modules\Gallery\Metadata;
use Modules\Gallery\Models\Photo;

class PhotosRelationManager extends RelationManager
{
    /** Сколько фото можно выбрать за один раз. */
    protected const MAX_FILES = 30;

    protected static string $relationship = 'photos';

    public static function getTitle(Model $ownerRecord, string $pageClass): string
    {
        return __('gallery::gallery.photos.title');
    }

    public function table(Table $table): Table
    {
        return $table
            ->modelLabel(__('gallery::gallery.photos.singular'))
            ->pluralModelLabel(__('gallery::gallery.photos.title'))
            ->modifyQueryUsing(fn (Builder $query) => $query->with('media'))
            ->columns([
                ImageColumn::make('preview')->label('')->state(fn (Photo $record) => $record->previewUrl('small'))->square()->imageSize(64),
                TextInputColumn::make('caption')->label(__('gallery::gallery.photos.caption'))->rules(['nullable', 'string', 'max:500']),
                TextColumn::make('media.name')->label(__('gallery::gallery.photos.file'))->wrap(),
            ])
            ->reorderable('position')
            ->paginated([25, 50, 100])
            ->defaultPaginationPageOption(50)
            ->headerActions([
                Action::make('upload')
                    ->label(__('gallery::gallery.photos.upload'))
                    ->icon(Heroicon::OutlinedArrowUpTray)
                    ->schema([
                        FileUpload::make('files')
                            ->label(__('gallery::gallery.photos.files'))
                            ->multiple()
                            ->maxFiles(self::MAX_FILES)
                            ->maxParallelUploads(2)
                            ->disk('uploads')
                            ->directory(fn () => 'media/'.date('Y/m'))
                            ->visibility('public')
                            ->storeFileNamesIn('names')
                            ->acceptedFileTypes(Media::IMAGE_TYPES)
                            ->helperText(UploadLimit::hint())
                            ->required(),
                    ])
                    ->action(function (array $data): void {
                        $ids = $notCleaned = [];

                        foreach ($data['files'] as $path) {
                            // До записи в медиафайлы: там хранится размер файла.
                            if (cms_setting(GalleryServiceProvider::STRIP_SETTING) && ! Metadata::strip(Storage::disk('uploads')->path($path))) {
                                $notCleaned[] = $data['names'][$path] ?? basename($path);
                            }

                            $ids[] = Media::query()->create([
                                'path' => $path,
                                'name' => $data['names'][$path] ?? basename($path),
                                'user_id' => auth()->id(),
                            ])->id;
                        }

                        $this->add($ids);

                        if ($notCleaned) {
                            Notification::make()
                                ->title(__('gallery::gallery.photos.not_cleaned'))
                                ->body(e(implode(', ', $notCleaned)).'<br>'.e(__('gallery::gallery.photos.not_cleaned_hint')))
                                ->warning()
                                ->persistent()
                                ->send();
                        }
                    }),
                Action::make('choose')
                    ->label(__('gallery::gallery.photos.choose'))
                    ->icon(Heroicon::OutlinedPhoto)
                    ->color('gray')
                    ->schema([
                        Select::make('media')
                            ->label(__('gallery::gallery.photos.files'))
                            ->multiple()
                            ->maxItems(self::MAX_FILES)
                            ->searchable()
                            ->options(fn () => $this->mediaOptions())
                            ->getSearchResultsUsing(fn (string $search) => $this->mediaOptions($search))
                            ->getOptionLabelsUsing(fn (array $values) => Media::query()->whereIn('id', $values)->pluck('name', 'id')->all())
                            ->required(),
                    ])
                    ->action(fn (array $data) => $this->add(Media::query()->whereIn('id', $data['media'])->whereLike('mime_type', 'image/%')->orderBy('id')->pluck('id'))),
            ])
            ->recordActions([DeleteAction::make()->modalDescription(__('gallery::gallery.photos.delete_hint'))])
            ->toolbarActions([BulkActionGroup::make([DeleteBulkAction::make()->modalDescription(__('gallery::gallery.photos.delete_hint'))])]);
    }

    /** @return array<int, string> картинки медиатеки, которых в альбоме ещё нет */
    protected function mediaOptions(string $search = ''): array
    {
        return Media::query()
            ->whereLike('mime_type', 'image/%')
            ->when($search !== '', fn (Builder $query) => $query->whereLike('name', '%'.$search.'%'))
            ->whereNotIn('id', $this->getOwnerRecord()->photos()->reorder()->select('media_id'))
            ->latest('id')
            ->limit(50)
            ->pluck('name', 'id')
            ->all();
    }

    protected function add(iterable $ids): void
    {
        Notification::make()
            ->title(__('gallery::gallery.photos.added', ['count' => $this->getOwnerRecord()->addMedia($ids)]))
            ->success()
            ->send();
    }
}
