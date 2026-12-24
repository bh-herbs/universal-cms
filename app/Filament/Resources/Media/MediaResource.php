<?php

namespace App\Filament\Resources\Media;

use App\Cms\Filament\ChecksPermission;
use App\Cms\UploadLimit;
use App\Filament\Resources\Media\Pages\CreateMedia;
use App\Filament\Resources\Media\Pages\EditMedia;
use App\Filament\Resources\Media\Pages\ListMedia;
use App\Models\Media;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Support\Number;
use UnitEnum;

class MediaResource extends Resource
{
    use ChecksPermission;

    protected static string $permission = 'media.manage';

    protected static ?string $model = Media::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedPhoto;

    protected static string|UnitEnum|null $navigationGroup = 'Content';

    protected static ?int $navigationSort = 90;

    protected static ?string $recordTitleAttribute = 'name';

    /** Разрешённые типы файлов: исполняемые файлы и SVG на сайт загрузить нельзя. */
    protected const ACCEPTED_TYPES = [
        ...Media::IMAGE_TYPES, 'video/*', 'audio/*',
        'application/pdf', 'text/plain', 'text/csv',
        'application/zip', 'application/x-zip-compressed',
        'application/msword', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
        'application/vnd.ms-excel', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        'application/vnd.ms-powerpoint', 'application/vnd.openxmlformats-officedocument.presentationml.presentation',
    ];

    public static function getModelLabel(): string
    {
        return __('admin.media.singular');
    }

    public static function getPluralModelLabel(): string
    {
        return __('admin.media.plural');
    }

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                FileUpload::make('path')
                    ->label(__('admin.media.file'))
                    ->disk('uploads')
                    ->directory(fn () => 'media/'.date('Y/m'))
                    ->visibility('public')
                    ->storeFileNamesIn('name')
                    ->acceptedFileTypes(static::ACCEPTED_TYPES)
                    ->helperText(UploadLimit::hint())
                    ->required()
                    ->columnSpanFull(),
                TextInput::make('alt')
                    ->label(__('admin.media.alt'))
                    ->maxLength(255),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                ImageColumn::make('path')->label('')->disk('uploads')->square()
                    ->getStateUsing(fn (Media $record) => $record->isImage() ? $record->path : null),
                TextColumn::make('name')->label(__('admin.media.name'))->searchable(),
                TextColumn::make('mime_type')->label(__('admin.media.type')),
                TextColumn::make('size')->label(__('admin.media.size'))->formatStateUsing(fn ($state) => Number::fileSize((int) $state)),
                TextColumn::make('created_at')->label(__('admin.media.uploaded'))->dateTime(__('admin.formats.datetime'))->sortable(),
            ])
            ->defaultSort('created_at', 'desc')
            ->recordActions([
                Action::make('copyUrl')
                    ->label(__('admin.media.link'))
                    ->icon(Heroicon::OutlinedLink)
                    ->url(fn (Media $record) => $record->url(), shouldOpenInNewTab: true),
                EditAction::make(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                ]),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListMedia::route('/'),
            'create' => CreateMedia::route('/create'),
            'edit' => EditMedia::route('/{record}/edit'),
        ];
    }
}
