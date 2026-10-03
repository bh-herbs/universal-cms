<?php

namespace App\Filament\Resources\Menus;

use App\Cms\Filament\ChecksPermission;
use App\Cms\Themes\ThemeManager;
use App\Filament\Resources\Menus\Pages\CreateMenu;
use App\Filament\Resources\Menus\Pages\EditMenu;
use App\Filament\Resources\Menus\Pages\ListMenus;
use App\Models\Menu;
use BackedEnum;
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

    protected static string|UnitEnum|null $navigationGroup = 'Сайт';

    protected static ?string $modelLabel = 'меню';

    protected static ?string $pluralModelLabel = 'Меню';

    protected static ?string $recordTitleAttribute = 'name';

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('name')
                    ->label('Название')
                    ->required(),
                Select::make('location')
                    ->label('Место в теме')
                    ->options(fn () => app(ThemeManager::class)->menuLocations())
                    ->required()
                    ->unique(ignoreRecord: true),
                Repeater::make('items')
                    ->label('Пункты меню')
                    ->schema([
                        ...static::itemFields(),
                        Repeater::make('children')
                            ->label('Подпункты')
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
                    ->columnSpanFull(),
            ]);
    }

    /** @return array<int, Component> */
    protected static function itemFields(): array
    {
        return [
            Grid::make(3)->schema([
                TextInput::make('label')->label('Текст')->required(),
                TextInput::make('url')->label('Ссылка')->required()->placeholder('/about или https://...'),
                Toggle::make('new_tab')->label('В новой вкладке')->inline(false),
            ]),
        ];
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')->label('Название'),
                TextColumn::make('location')->label('Место')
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
        ];
    }
}
