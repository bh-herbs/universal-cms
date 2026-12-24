<?php

namespace App\Filament\Resources\Roles;

use App\Cms\Filament\ChecksPermission;
use App\Cms\Permissions;
use App\Filament\Resources\Roles\Pages\CreateRole;
use App\Filament\Resources\Roles\Pages\EditRole;
use App\Filament\Resources\Roles\Pages\ListRoles;
use App\Models\Role;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use UnitEnum;

class RoleResource extends Resource
{
    use ChecksPermission;

    protected static string $permission = 'users.manage';

    protected static ?string $model = Role::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedShieldCheck;

    protected static string|UnitEnum|null $navigationGroup = 'System';

    protected static ?string $recordTitleAttribute = 'label';

    public static function getModelLabel(): string
    {
        return __('admin.roles.singular');
    }

    public static function getPluralModelLabel(): string
    {
        return __('admin.roles.plural');
    }

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('label')
                    ->label(__('admin.roles.label'))
                    ->required()
                    ->maxLength(255),
                TextInput::make('name')
                    ->label(__('admin.roles.name'))
                    ->required()
                    ->alphaDash()
                    ->unique(ignoreRecord: true)
                    ->disabled(fn (?Role $record) => $record?->name === 'admin'),
                CheckboxList::make('permissions')
                    ->label(__('admin.roles.permissions'))
                    ->options(fn () => [Role::ALL => __('admin.roles.all')] + app(Permissions::class)->all())
                    ->columns(2)
                    ->columnSpanFull()
                    ->default([]),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('label')->label(__('admin.roles.label'))->searchable(),
                TextColumn::make('name')->label(__('admin.roles.name')),
                TextColumn::make('users_count')->label(__('admin.roles.users'))->counts('users'),
            ])
            ->recordActions([
                EditAction::make(),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListRoles::route('/'),
            'create' => CreateRole::route('/create'),
            'edit' => EditRole::route('/{record}/edit'),
        ];
    }
}
