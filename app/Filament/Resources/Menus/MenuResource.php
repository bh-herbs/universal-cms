<?php

namespace App\Filament\Resources\Menus;

use App\Cms\Content\Links;
use App\Cms\Filament\ChecksPermission;
use App\Cms\Themes\ThemeManager;
use App\Filament\Resources\Menus\Pages\CreateMenu;
use App\Filament\Resources\Menus\Pages\EditMenu;
use App\Filament\Resources\Menus\Pages\ListMenus;
use App\Filament\Resources\Menus\Pages\TranslateMenu;
use App\Models\Menu;
use BackedEnum;
use Closure;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use UnitEnum;

class MenuResource extends Resource
{
    use ChecksPermission;

    protected static string $permission = 'menus.manage';

    protected static ?string $model = Menu::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBars3;

    protected static string|UnitEnum|null $navigationGroup = 'Site';

    protected static ?string $recordTitleAttribute = 'name';

    public static function getModelLabel(): string
    {
        return __('admin.menus.singular');
    }

    public static function getPluralModelLabel(): string
    {
        return __('admin.menus.plural');
    }

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('name')
                    ->label(__('admin.menus.name'))
                    ->required(),
                Select::make('location')
                    ->label(__('admin.menus.location'))
                    ->options(fn () => app(ThemeManager::class)->menuLocations())
                    ->required()
                    ->unique(ignoreRecord: true),
                static::itemsRepeater(),
            ]);
    }

    protected static function itemsRepeater(): Repeater
    {
        return Repeater::make('items')
            ->label(__('admin.menus.items'))
            ->schema([
                ...static::itemFields(),
                Repeater::make('children')
                    ->label(__('admin.menus.children'))
                    ->schema(static::itemFields())
                    ->collapsible()
                    ->collapsed()
                    ->itemLabel(fn (array $state) => $state['label'] ?? null)
                    ->defaultItems(0)
                    ->columnSpanFull(),
            ])
            ->collapsible()
            ->itemLabel(fn (array $state) => $state['label'] ?? null)
            ->defaultItems(0)
            ->columnSpanFull();
    }

    /** @return array<int, Component> */
    public static function translationForm(Menu $record): array
    {
        return [static::itemsRepeater()];
    }

    /** @return array<int, Component> */
    public static function translationAside(Menu $record): array
    {
        return [];
    }

    /** @return array<int, Component> */
    protected static function itemFields(): array
    {
        return [
            Grid::make(3)->schema([
                TextInput::make('label')->label(__('admin.menus.text'))->required(),
                TextInput::make('url')->label(__('admin.menus.url'))->required()
                    ->rule(fn () => fn (string $attribute, $value, Closure $fail) => Links::isSafe((string) $value) || $fail(__('admin.menus.url_forbidden')))
                    ->placeholder(__('admin.menus.url_placeholder')),
                Toggle::make('new_tab')->label(__('admin.menus.new_tab'))->inline(false),
            ]),
        ];
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')->label(__('admin.menus.name')),
                TextColumn::make('location')->label(__('admin.menus.place'))
                    ->formatStateUsing(fn (string $state) => app(ThemeManager::class)->menuLocations()[$state] ?? $state),
            ])
            ->recordActions([
                EditAction::make(),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListMenus::route('/'),
            'create' => CreateMenu::route('/create'),
            'edit' => EditMenu::route('/{record}/edit'),
            'translate' => TranslateMenu::route('/{record}/translate/{locale}'),
        ];
    }
}
