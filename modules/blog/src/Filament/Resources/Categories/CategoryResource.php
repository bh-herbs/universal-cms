<?php

namespace Modules\Blog\Filament\Resources\Categories;

use App\Cms\Filament\ChecksPermission;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Support\Str;
use Modules\Blog\Filament\Resources\Categories\Pages\CreateCategory;
use Modules\Blog\Filament\Resources\Categories\Pages\EditCategory;
use Modules\Blog\Filament\Resources\Categories\Pages\ListCategories;
use Modules\Blog\Filament\Resources\Categories\Pages\TranslateCategory;
use Modules\Blog\Models\Category;
use UnitEnum;

class CategoryResource extends Resource
{
    use ChecksPermission;

    protected static string $permission = 'blog.manage';

    protected static ?string $model = Category::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedTag;

    protected static string|UnitEnum|null $navigationGroup = 'Content';

    protected static ?int $navigationSort = 30;

    protected static ?string $recordTitleAttribute = 'name';

    public static function getModelLabel(): string
    {
        return __('blog::blog.categories.singular');
    }

    public static function getPluralModelLabel(): string
    {
        return __('blog::blog.categories.plural');
    }

    public static function getNavigationLabel(): string
    {
        return __('blog::blog.categories.plural');
    }

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('name')
                    ->label(__('blog::blog.categories.name'))
                    ->required()
                    ->maxLength(255)
                    ->live(onBlur: true)
                    ->afterStateUpdated(fn (Set $set, ?string $state, string $operation) => $operation === 'create'
                        ? $set('slug', Str::slug((string) $state))
                        : null),
                TextInput::make('slug')
                    ->label(__('blog::blog.categories.slug'))
                    ->prefix('/blog/category/')
                    ->required()
                    ->alphaDash()
                    ->unique(ignoreRecord: true),
            ]);
    }

    /** @return array<int, Component> */
    public static function translationForm(Category $record): array
    {
        return [TextInput::make('name')->label(__('blog::blog.categories.name'))->required()->maxLength(255)];
    }

    /** @return array<int, Component> */
    public static function translationAside(Category $record): array
    {
        return [];
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')->label(__('blog::blog.categories.name'))->searchable(),
                TextColumn::make('slug')->label(__('blog::blog.categories.slug')),
                TextColumn::make('posts_count')->label(__('blog::blog.categories.posts'))->counts('posts'),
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
            'translate' => TranslateCategory::route('/{record}/translate/{locale}'),
        ];
    }
}
