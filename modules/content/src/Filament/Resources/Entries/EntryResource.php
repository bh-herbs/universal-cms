<?php

namespace Modules\Content\Filament\Resources\Entries;

use Filament\Actions\Action;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Resources\ResourceConfiguration;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Group;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Auth\Access\Response;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Unique;
use Modules\Content\Field;
use Modules\Content\Fields\SelectField;
use Modules\Content\Fields\ToggleField;
use Modules\Content\Filament\Resources\Entries\Pages\CreateEntry;
use Modules\Content\Filament\Resources\Entries\Pages\EditEntry;
use Modules\Content\Filament\Resources\Entries\Pages\EntryHistory;
use Modules\Content\Filament\Resources\Entries\Pages\ListEntries;
use Modules\Content\Filament\Resources\Entries\Pages\TranslateEntry;
use Modules\Content\Models\ContentType;
use Modules\Content\Models\Entry;
use Modules\Content\Types;
use Modules\Content\TypeSchema;
use UnitEnum;

/**
 * Записи своих типов. Ресурс один, а разделов в меню столько, сколько типов:
 * каждый подключён со своей конфигурацией, её ключ это ключ типа.
 */
class EntryResource extends Resource
{
    // Сам по себе, без типа, раздел не нужен. Его подключает ContentServiceProvider.
    protected static bool $isDiscovered = false;

    protected static ?string $configurationClass = ResourceConfiguration::class;

    protected static ?string $model = Entry::class;

    protected static string|UnitEnum|null $navigationGroup = 'Content';

    protected static ?int $navigationSort = 30;

    protected static ?string $recordTitleAttribute = 'title';

    // Поиск админки вызывает ресурс без типа.
    protected static bool $isGloballySearchable = false;

    public static function type(): ?ContentType
    {
        return app(Types::class)->find((string) static::getConfiguration()?->getKey());
    }

    /** Право у каждого типа своё. Тип, который только что удалили, не открывается. */
    public static function getAuthorizationResponse(string|UnitEnum $action, ?Model $record = null): Response
    {
        $type = static::type();

        return $type && auth()->user()?->hasPermission($type->permission()) && (! $record || $record->type === $type->key)
            ? Response::allow()
            : Response::deny();
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->where('type', (string) static::type()?->key);
    }

    public static function getModelLabel(): string
    {
        return static::type()->singular ?? '';
    }

    public static function getPluralModelLabel(): string
    {
        return static::type()->title ?? '';
    }

    /** Название пишет владелец, поэтому регистр букв не меняем. */
    public static function getNavigationLabel(): string
    {
        return static::getPluralModelLabel();
    }

    public static function getTitleCasePluralModelLabel(): string
    {
        return static::getPluralModelLabel();
    }

    public static function getNavigationIcon(): string
    {
        return 'heroicon-o-'.(static::type()->icon ?? 'rectangle-stack');
    }

    public static function form(Schema $schema): Schema
    {
        $type = static::type();

        return $schema
            ->columns(3)
            ->components([
                Group::make([
                    TextInput::make('title')
                        ->label(__('content::content.entries.title'))
                        ->required()
                        ->maxLength(255)
                        ->live(onBlur: true)
                        ->afterStateUpdated(fn (Set $set, ?string $state, string $operation) => $operation === 'create'
                            ? $set('slug', Str::slug((string) $state))
                            : null),
                    Group::make(static::components($type?->activeFields() ?? []))->statePath('data'),
                ])->columnSpan(2),
                Group::make([
                    Section::make(__('content::content.entries.publishing'))->schema([
                        Select::make('status')
                            ->label(__('content::content.entries.status'))
                            ->options(Entry::statuses())
                            ->default('draft')
                            ->selectablePlaceholder(false)
                            ->hidden(fn ($livewire) => $livewire->draft ?? false)
                            ->required(),
                        DateTimePicker::make('published_at')
                            ->label(__('content::content.entries.published_at'))
                            ->helperText(__('content::content.entries.published_at_hint'))
                            ->seconds(false),
                        TextInput::make('slug')
                            ->label(__('content::content.entries.slug'))
                            ->prefix('/'.$type?->slug.'/')
                            ->required()
                            ->maxLength(191)
                            ->regex(TypeSchema::SLUG)
                            ->unique(ignoreRecord: true, modifyRuleUsing: fn (Unique $rule) => $rule->where('type', $type?->key)),
                    ]),
                    static::seoSection(),
                ]),
            ]);
    }

    /**
     * @param  array<string, Field>  $fields
     * @return array<int, Component>
     */
    public static function components(array $fields): array
    {
        return array_values(array_map(fn (Field $field) => $field->kind()->component($field->key, $field)
            ->label($field->label)
            ->helperText($field->hint)
            ->required($field->required && ! $field->kind() instanceof ToggleField), $fields));
    }

    protected static function seoSection(): Section
    {
        return Section::make('SEO')->schema([
            TextInput::make('meta_title')->label(__('content::content.entries.meta_title'))->maxLength(255),
            Textarea::make('meta_description')->label(__('content::content.entries.meta_description'))->rows(3)->maxLength(500),
        ])->collapsible();
    }

    /** @return array<int, Component> */
    public static function translationForm(Entry $record): array
    {
        return [
            TextInput::make('title')->label(__('content::content.entries.title'))->required()->maxLength(255),
            Group::make(array_values(array_map(fn (Field $field) => $field->kind()->translationComponent($field->key, $field)
                ->label($field->label)
                ->helperText($field->hint), $record->translatableFields())))->statePath('data'),
        ];
    }

    /** @return array<int, Component> */
    public static function translationAside(Entry $record): array
    {
        return [static::seoSection()];
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('title')->label(__('content::content.entries.title'))->searchable()->sortable()
                    ->description(fn (Entry $record) => '/'.static::type()?->slug.'/'.$record->slug),
                TextColumn::make('status')->label(__('content::content.entries.status'))->badge()
                    ->formatStateUsing(fn (string $state) => Entry::statuses()[$state] ?? $state)
                    ->color(fn (string $state) => $state === 'published' ? 'success' : 'gray'),
                TextColumn::make('published_at')->label(__('content::content.entries.published_at'))->dateTime(__('admin.formats.datetime'))->sortable(),
                ...static::filterColumns(),
            ])
            ->defaultSort('id', 'desc')
            ->filters([
                SelectFilter::make('status')->label(__('content::content.entries.status'))->options(Entry::statuses()),
                ...static::fieldFilters(),
            ])
            ->recordActions([
                Action::make('view')
                    ->label(__('content::content.entries.view'))
                    ->icon(Heroicon::OutlinedArrowTopRightOnSquare)
                    ->url(fn (Entry $record) => $record->url(), shouldOpenInNewTab: true)
                    ->visible(fn (Entry $record) => $record->isPublished()),
                EditAction::make(),
            ])
            ->toolbarActions([BulkActionGroup::make([DeleteBulkAction::make()])]);
    }

    /** @return array<int, TextColumn> поля, отмеченные для фильтров, видны и в списке админки */
    protected static function filterColumns(): array
    {
        $fields = array_filter(static::type()?->activeFields() ?? [], fn (Field $field) => $field->filter && $field->isIndexed());

        return array_values(array_map(fn (Field $field) => TextColumn::make('field_'.$field->key)
            ->label($field->label)
            ->state(fn (Entry $record) => ($value = $record->field($field->key)) === null ? null : html_entity_decode($field->kind()->render($value, $field)))
            ->toggleable()
            ->sortable(query: fn (Builder $query, string $direction) => $query->orderBy(DB::table('content_entry_index')
                ->select($field->kind()->indexColumn())
                ->whereColumn('entry_id', 'content_entries.id')
                ->where('field', $field->key)
                ->limit(1), $direction)), $fields));
    }

    /** @return array<int, SelectFilter> */
    protected static function fieldFilters(): array
    {
        $filters = [];

        foreach (static::type()?->activeFields() ?? [] as $key => $field) {
            $options = match (true) {
                ! $field->isIndexed() => null,
                $field->kind() instanceof SelectField => $field->kind()->choices($field),
                $field->kind() instanceof ToggleField => [1 => __('content::content.yes'), 0 => __('content::content.no')],
                default => null,
            };

            if ($options) {
                $filters[] = SelectFilter::make('field_'.$key)->label($field->label)->options($options)->query(
                    fn (Builder $query, array $data) => filled($data['value'] ?? null)
                        ? $query->whereIn('content_entries.id', DB::table('content_entry_index')->select('entry_id')->where('field', $key)->where($field->kind()->indexColumn(), $data['value']))
                        : $query,
                );
            }
        }

        return $filters;
    }

    public static function getPages(): array
    {
        return [
            'index' => ListEntries::route('/'),
            'create' => CreateEntry::route('/create'),
            'edit' => EditEntry::route('/{record}/edit'),
            'translate' => TranslateEntry::route('/{record}/translate/{locale}'),
            'history' => EntryHistory::route('/{record}/history/{locale?}'),
        ];
    }
}
