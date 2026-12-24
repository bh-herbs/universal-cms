<?php

namespace Modules\Content\Filament\Resources\ContentTypes;

use App\Cms\Filament\ChecksPermission;
use BackedEnum;
use Closure;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Group;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Support\Str;
use Modules\Content\Fields\RepeaterField;
use Modules\Content\FieldTypes;
use Modules\Content\Filament\Resources\ContentTypes\Pages\CreateContentType;
use Modules\Content\Filament\Resources\ContentTypes\Pages\EditContentType;
use Modules\Content\Filament\Resources\ContentTypes\Pages\ListContentTypes;
use Modules\Content\Filament\Resources\ContentTypes\Pages\TranslateContentType;
use Modules\Content\Models\ContentType;
use Modules\Content\TypeSchema;
use UnitEnum;

class ContentTypeResource extends Resource
{
    use ChecksPermission;

    protected static string $permission = 'content-types.manage';

    protected static ?string $model = ContentType::class;

    protected static ?string $slug = 'content-types';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedRectangleGroup;

    protected static string|UnitEnum|null $navigationGroup = 'Site';

    protected static ?int $navigationSort = 30;

    protected static ?string $recordTitleAttribute = 'title';

    public static function getModelLabel(): string
    {
        return __('content::content.types.model');
    }

    public static function getPluralModelLabel(): string
    {
        return __('content::content.types.title');
    }

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->columns(1)
            ->components([
                View::make('content::admin.task')->visible(fn (?ContentType $record) => (bool) $record?->task),
                Section::make()->columns(2)->schema([
                    TextInput::make('title')
                        ->label(__('content::content.types.name'))
                        ->helperText(__('content::content.types.name_hint'))
                        ->required()
                        ->maxLength(255)
                        ->live(onBlur: true)
                        ->afterStateUpdated(function (Get $get, Set $set, ?string $state, string $operation): void {
                            if ($operation !== 'create') {
                                return;
                            }

                            if (blank($get('slug'))) {
                                $set('slug', Str::slug((string) $state));
                            }

                            if (blank($get('key'))) {
                                $set('key', TypeSchema::keyFrom((string) $state));
                            }
                        }),
                    TextInput::make('singular')
                        ->label(__('content::content.types.singular'))
                        ->helperText(__('content::content.types.singular_hint'))
                        ->required()
                        ->maxLength(255),
                    TextInput::make('slug')
                        ->label(__('content::content.types.slug'))
                        ->helperText(__('content::content.types.slug_hint'))
                        ->prefix('/')
                        ->required()
                        ->maxLength(100)
                        ->regex(TypeSchema::SLUG)
                        ->unique(ignoreRecord: true)
                        ->rule(fn (?ContentType $record) => function (string $attribute, $value, Closure $fail) use ($record): void {
                            if ($value !== $record?->slug && app(TypeSchema::class)->addressTaken((string) $value)) {
                                $fail(__('content::content.types.slug_taken'));
                            }
                        }),
                    TextInput::make('key')
                        ->label(__('content::content.types.key'))
                        ->helperText(__('content::content.types.key_hint'))
                        ->required()
                        ->maxLength(50)
                        ->regex(TypeSchema::KEY)
                        ->unique(ignoreRecord: true)
                        ->disabledOn('edit')
                        ->dehydrated(),
                    Select::make('icon')
                        ->label(__('content::content.types.icon'))
                        ->options(fn () => collect(TypeSchema::ICONS)->mapWithKeys(fn (string $icon) => [$icon => __('content::content.icons.'.$icon)])->all())
                        ->default(TypeSchema::DEFAULT_ICON)
                        ->selectablePlaceholder(false)
                        ->required(),
                    TextInput::make('per_page')
                        ->label(__('content::content.types.per_page'))
                        ->integer()
                        ->minValue(1)
                        ->maxValue(100)
                        ->default(12)
                        ->required(),
                    TextInput::make('home_count')
                        ->label(__('content::content.types.home_count'))
                        ->helperText(__('content::content.types.home_count_hint'))
                        ->integer()
                        ->minValue(0)
                        ->maxValue(12)
                        ->default(0)
                        ->required(),
                    Toggle::make('has_archive')
                        ->label(__('content::content.types.has_archive'))
                        ->helperText(__('content::content.types.has_archive_hint'))
                        ->inline(false)
                        ->default(true),
                    Toggle::make('in_api')
                        ->label(__('content::content.types.in_api'))
                        ->helperText(__('content::content.types.in_api_hint'))
                        ->inline(false),
                ]),
                Section::make(__('content::content.fields.title'))
                    ->description(__('content::content.fields.hint'))
                    ->schema([static::fieldsRepeater('fields', app(FieldTypes::class)->options())]),
            ]);
    }

    /** @param  array<string, string>  $kinds  виды полей, которые можно выбрать */
    public static function fieldsRepeater(string $name, array $kinds, bool $nested = false): Repeater
    {
        // Поле внутри повторителя ищем в его настройках: ключ повторителя на три уровня выше.
        $isSaved = fn (?ContentType $record, ?string $key, Get $get): bool => static::isSaved($record, $key, $nested ? $get('../../../key') : null);

        return Repeater::make($name)
            ->label(__('content::content.fields.title'))
            ->hiddenLabel()
            ->schema([
                Group::make([
                    TextInput::make('label')->label(__('content::content.fields.label'))->required()->maxLength(255)->live(onBlur: true),
                    Select::make('type')
                        ->label(__('content::content.fields.type'))
                        ->options($kinds)
                        ->default('text')
                        ->selectablePlaceholder(false)
                        ->required()
                        ->live()
                        // Сменить вид у поля с данными нельзя: значения могли бы пропасть.
                        ->disabled(fn (Get $get, ?ContentType $record) => $isSaved($record, $get('key'), $get))
                        ->dehydrated(),
                    TextInput::make('key')
                        ->label(__('content::content.fields.key'))
                        ->helperText(__('content::content.fields.key_hint'))
                        ->maxLength(50)
                        ->regex(TypeSchema::KEY)
                        ->distinct()
                        ->disabled(fn (?string $state, ?ContentType $record, Get $get) => $isSaved($record, $state, $get))
                        ->dehydrated(),
                ])->columns(3),
                Group::make([
                    TextInput::make('hint')->label(__('content::content.fields.help'))->maxLength(500)->columnSpan(2),
                    Toggle::make('required')->label(__('content::content.fields.required'))->inline(false),
                    Toggle::make('filter')
                        ->label(__('content::content.fields.filter'))
                        ->helperText(__('content::content.fields.filter_hint'))
                        ->inline(false)
                        ->visible(fn (Get $get) => ! $nested && static::canFilter($get('type'))),
                    Toggle::make('list')
                        ->label(__('content::content.fields.list'))
                        ->helperText(__('content::content.fields.list_hint'))
                        ->inline(false)
                        ->visible(fn (Get $get) => ! $nested && app(FieldTypes::class)->find((string) $get('type'))?->canList()),
                ])->columns(5),
                static::settingsGroup(fn (Get $get) => $get('type')),
            ])
            ->collapsible()
            ->itemLabel(fn (array $state) => $state['label'] ?? null)
            ->addActionLabel(__('content::content.fields.add'))
            ->defaultItems(0)
            ->maxItems($nested ? RepeaterField::MAX_FIELDS : TypeSchema::MAX_FIELDS);
    }

    /**
     * Настройки выбранного вида поля.
     * Пустые настройки ушли бы в браузер как null, и введённое в них терялось бы. Скрытое поле делает их объектом.
     */
    public static function settingsGroup(Closure $kind): Group
    {
        return Group::make(fn (Get $get): array => [Hidden::make('_')->default('1'), ...static::settingsFor($kind($get))])
            ->statePath('settings')
            ->columns(2);
    }

    /** @return array<int, Component> */
    protected static function settingsFor(?string $type): array
    {
        return app(FieldTypes::class)->find((string) $type)?->settingsForm() ?? [];
    }

    protected static function isSaved(?ContentType $record, ?string $key, ?string $repeater): bool
    {
        if ($record === null || $key === null) {
            return false;
        }

        return $repeater === null
            ? isset($record->allFields()[$key])
            : in_array($key, array_column($record->allFields()[$repeater]?->setting('fields', []) ?? [], 'key'), true);
    }

    protected static function canFilter(?string $type): bool
    {
        $kind = app(FieldTypes::class)->find((string) $type);

        return $kind !== null && $kind->indexColumn() !== null && ! $kind->isAlwaysIndexed();
    }

    /** @return array<int, Component> */
    public static function translationForm(ContentType $record): array
    {
        return [
            TextInput::make('title')->label(__('content::content.types.title'))->required()->maxLength(255),
            TextInput::make('singular')->label(__('content::content.types.singular'))->required()->maxLength(255),
            Section::make(__('content::content.types.texts'))
                ->description(__('content::content.types.texts_hint'))
                ->statePath('texts')
                ->columns(2)
                ->schema(array_map(fn (string $path, string $text) => TextInput::make($path)->label($text)->maxLength(255), array_keys($record->texts()), $record->texts())),
        ];
    }

    /** @return array<int, Component> */
    public static function translationAside(ContentType $record): array
    {
        return [];
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('title')->label(__('content::content.types.name'))->searchable()->sortable()
                    ->description(fn (ContentType $record) => '/'.$record->slug),
                TextColumn::make('key')->label(__('content::content.types.key'))->fontFamily('mono'),
                TextColumn::make('entries_count')->label(__('content::content.types.entries'))->counts('entries'),
            ])
            ->defaultSort('title')
            ->recordActions([EditAction::make()]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListContentTypes::route('/'),
            'create' => CreateContentType::route('/create'),
            'edit' => EditContentType::route('/{record}/edit'),
            'translate' => TranslateContentType::route('/{record}/translate/{locale}'),
        ];
    }
}
