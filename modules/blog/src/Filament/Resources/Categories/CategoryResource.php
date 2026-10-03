<?php

namespace Modules\Blog\Filament\Resources\Categories;

use App\Cms\Filament\ChecksPermission;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Support\Str;
use Modules\Blog\Filament\Resources\Categories\Pages\CreateCategory;
use Modules\Blog\Filament\Resources\Categories\Pages\EditCategory;
use Modules\Blog\Filament\Resources\Categories\Pages\ListCategories;
use Modules\Blog\Models\Category;
use UnitEnum;

class CategoryResource extends Resource
{
    use ChecksPermission;

    protected static string $permission = 'blog.manage';

    protected static ?string $model = Category::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedTag;

    protected static string|UnitEnum|null $navigationGroup = 'Контент';

    protected static ?int $navigationSort = 30;

    protected static ?string $modelLabel = 'рубрику';

    protected static ?string $pluralModelLabel = 'Рубрики блога';

    protected static ?string $navigationLabel = 'Рубрики блога';

    protected static ?string $recordTitleAttribute = 'name';

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('name')
                    ->label('Название')
                    ->required()
                    ->maxLength(255)
                    ->live(onBlur: true)
                    ->afterStateUpdated(fn (Set $set, ?string $state, string $operation) => $operation === 'create'
                        ? $set('slug', Str::slug((string) $state))
                        : null),
                TextInput::make('slug')
                    ->label('Адрес')
                    ->prefix('/blog/category/')
                    ->required()
                    ->alphaDash()
                    ->unique(ignoreRecord: true),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')->label('Название')->searchable(),
                TextColumn::make('slug')->label('Адрес'),
                TextColumn::make('posts_count')->label('Записей')->counts('posts'),
            ])
            ->recordActions([
                EditAction::make(),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListCategories::route('/'),
            'create' => CreateCategory::route('/create'),
            'edit' => EditCategory::route('/{record}/edit'),
        ];
    }
}
