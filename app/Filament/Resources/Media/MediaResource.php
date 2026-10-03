<?php

namespace App\Filament\Resources\Media;

use App\Cms\Filament\ChecksPermission;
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

    protected static string|UnitEnum|null $navigationGroup = 'Контент';

    protected static ?int $navigationSort = 90;

    protected static ?string $modelLabel = 'файл';

    protected static ?string $pluralModelLabel = 'Медиафайлы';

    protected static ?string $recordTitleAttribute = 'name';

    /** Разрешённые типы файлов: исполняемые файлы на сайт загрузить нельзя. */
    protected const ACCEPTED_TYPES = [
        'image/*', 'video/*', 'audio/*',
        'application/pdf', 'text/plain', 'text/csv',
        'application/zip', 'application/x-zip-compressed',
        'application/msword', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
        'application/vnd.ms-excel', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        'application/vnd.ms-powerpoint', 'application/vnd.openxmlformats-officedocument.presentationml.presentation',
    ];

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                FileUpload::make('path')
                    ->label('Файл')
                    ->disk('uploads')
                    ->directory(fn () => 'media/'.date('Y/m'))
                    ->visibility('public')
                    ->storeFileNamesIn('name')
                    ->acceptedFileTypes(static::ACCEPTED_TYPES)
                    ->maxSize(20 * 1024)
                    ->required()
                    ->columnSpanFull(),
                TextInput::make('alt')
                    ->label('Описание (alt) для изображений')
                    ->maxLength(255),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                ImageColumn::make('path')->label('')->disk('uploads')->square()
                    ->getStateUsing(fn (Media $record) => $record->isImage() ? $record->path : null),
                TextColumn::make('name')->label('Имя')->searchable(),
                TextColumn::make('mime_type')->label('Тип'),
                TextColumn::make('size')->label('Размер')->formatStateUsing(fn ($state) => Number::fileSize((int) $state)),
                TextColumn::make('created_at')->label('Загружен')->dateTime('d.m.Y H:i')->sortable(),
            ])
            ->defaultSort('created_at', 'desc')
            ->recordActions([
                Action::make('copyUrl')
                    ->label('Ссылка')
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
