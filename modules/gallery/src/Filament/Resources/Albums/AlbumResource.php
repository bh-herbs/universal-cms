<?php

namespace Modules\Gallery\Filament\Resources\Albums;

use App\Cms\Filament\ChecksPermission;
use BackedEnum;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Support\Str;
use Modules\Gallery\Filament\Resources\Albums\Pages\CreateAlbum;
use Modules\Gallery\Filament\Resources\Albums\Pages\EditAlbum;
use Modules\Gallery\Filament\Resources\Albums\Pages\ListAlbums;
use Modules\Gallery\Filament\Resources\Albums\RelationManagers\PhotosRelationManager;
use Modules\Gallery\Models\Album;
use UnitEnum;

class AlbumResource extends Resource
{
    use ChecksPermission;

    protected static string $permission = 'gallery.manage';

    protected static ?string $model = Album::class;

    protected static ?string $slug = 'albums';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCamera;

    protected static string|UnitEnum|null $navigationGroup = 'Content';

    protected static ?int $navigationSort = 45;

    protected static ?string $recordTitleAttribute = 'title';

    public static function getModelLabel(): string
    {
        return __('gallery::gallery.albums.singular');
    }

    public static function getPluralModelLabel(): string
    {
        return __('gallery::gallery.albums.title');
    }

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('title')
                    ->label(__('gallery::gallery.albums.name'))
                    ->required()
                    ->maxLength(255)
                    ->live(onBlur: true)
                    ->afterStateUpdated(fn (Set $set, ?string $state, string $operation) => $operation === 'create'
                        ? $set('slug', Str::slug((string) $state))
                        : null),
                TextInput::make('slug')
                    ->label(__('gallery::gallery.albums.slug'))
                    ->helperText(fn (?string $state) => __('gallery::gallery.albums.slug_hint', ['code' => '[gallery '.($state ?: 'summer').']']))
                    ->required()
                    ->maxLength(100)
                    ->regex('/^[a-z0-9]+(?:[-_][a-z0-9]+)*$/')
                    ->notIn(['preview'])
                    ->unique(ignoreRecord: true),
                Textarea::make('description')->label(__('gallery::gallery.albums.description'))->rows(3)->maxLength(2000),
                Select::make('status')
                    ->label(__('gallery::gallery.albums.status'))
                    ->options(Album::statuses())
                    ->default('published')
                    ->selectablePlaceholder(false)
                    ->required(),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('title')->label(__('gallery::gallery.albums.name'))->searchable()->sortable(),
                TextColumn::make('slug')->label(__('gallery::gallery.albums.shortcode'))->formatStateUsing(fn (Album $record) => $record->shortcode())
                    ->copyable()->copyableState(fn (Album $record) => $record->shortcode())->fontFamily('mono'),
                TextColumn::make('photos_count')->label(__('gallery::gallery.photos.title'))->counts('photos'),
                TextColumn::make('status')->label(__('gallery::gallery.albums.status'))->badge()
                    ->formatStateUsing(fn (string $state) => Album::statuses()[$state] ?? $state)
                    ->color(fn (string $state) => $state === 'published' ? 'success' : 'gray'),
            ])
            ->defaultSort('id', 'desc')
            ->recordActions([EditAction::make()])
            ->toolbarActions([BulkActionGroup::make([DeleteBulkAction::make()->modalDescription(__('gallery::gallery.albums.delete_hint'))])]);
    }

    public static function getRelations(): array
    {
        return [PhotosRelationManager::class];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListAlbums::route('/'),
            'create' => CreateAlbum::route('/create'),
            'edit' => EditAlbum::route('/{record}/edit'),
        ];
    }
}
