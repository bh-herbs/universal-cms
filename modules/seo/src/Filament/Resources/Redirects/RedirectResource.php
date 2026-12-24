<?php

namespace Modules\Seo\Filament\Resources\Redirects;

use App\Cms\Content\Links;
use App\Cms\Filament\ChecksPermission;
use BackedEnum;
use Closure;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Modules\Seo\Filament\Resources\Redirects\Pages\ManageRedirects;
use Modules\Seo\Models\Redirect;
use UnitEnum;

class RedirectResource extends Resource
{
    use ChecksPermission;

    protected static string $permission = 'seo.manage';

    protected static ?string $model = Redirect::class;

    protected static ?string $slug = 'redirects';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedArrowUturnRight;

    protected static string|UnitEnum|null $navigationGroup = 'Site';

    protected static ?int $navigationSort = 51;

    public static function getModelLabel(): string
    {
        return __('seo::seo.redirects.singular');
    }

    public static function getPluralModelLabel(): string
    {
        return __('seo::seo.redirects.title');
    }

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->columns(1)
            ->components([
                TextInput::make('from')
                    ->label(__('seo::seo.redirects.from'))
                    ->helperText(__('seo::seo.redirects.from_hint'))
                    ->placeholder('/old-page')
                    ->required()
                    ->maxLength(500)
                    ->rule(fn (?Redirect $record) => function (string $attribute, $value, Closure $fail) use ($record): void {
                        $from = Redirect::normalize((string) $value);

                        if (Redirect::local((string) $value) === null) {
                            $fail(__('seo::seo.redirects.errors.from'));
                        } elseif ($from === '/' || Redirect::isProtected($from)) {
                            $fail(__('seo::seo.redirects.errors.protected'));
                        } elseif (Redirect::query()->where('from', $from)->whereKeyNot($record?->id)->exists()) {
                            $fail(__('seo::seo.redirects.errors.exists'));
                        }
                    }),
                TextInput::make('to')
                    ->label(__('seo::seo.redirects.to'))
                    ->helperText(__('seo::seo.redirects.to_hint'))
                    ->placeholder('/new-page')
                    ->required()
                    ->maxLength(2000)
                    ->rule(fn (Get $get, ?Redirect $record) => function (string $attribute, $value, Closure $fail) use ($get, $record): void {
                        $to = (string) $value;

                        if (! Links::isSafe($to) || ! (Redirect::local($to) !== null || preg_match('~^https?://[^/\s]+~i', $to)) || preg_match('/[\x00-\x20]/', trim($to))) {
                            $fail(__('seo::seo.redirects.errors.to'));
                        } elseif (Redirect::makesLoop((string) $get('from'), $to, $record?->id)) {
                            $fail(__('seo::seo.redirects.errors.loop'));
                        }
                    }),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('from')->label(__('seo::seo.redirects.from'))->searchable()->sortable()->wrap(),
                TextColumn::make('to')->label(__('seo::seo.redirects.to'))->searchable()->wrap(),
                TextColumn::make('hits')->label(__('seo::seo.redirects.hits'))->numeric()->sortable(),
                TextColumn::make('last_hit_at')->label(__('seo::seo.redirects.last_hit'))->dateTime(__('admin.formats.datetime'))->placeholder('—')->sortable(),
            ])
            ->defaultSort('id', 'desc')
            ->recordActions([EditAction::make(), DeleteAction::make()])
            ->toolbarActions([BulkActionGroup::make([DeleteBulkAction::make()])]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageRedirects::route('/')];
    }
}
