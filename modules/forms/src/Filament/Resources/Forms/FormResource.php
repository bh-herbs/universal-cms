<?php

namespace Modules\Forms\Filament\Resources\Forms;

use App\Cms\Content\Links;
use App\Cms\Filament\ChecksPermission;
use App\Cms\Mail\MailSettings;
use BackedEnum;
use Closure;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TagsInput;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Group;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Support\Str;
use Modules\Forms\Filament\Resources\Forms\Pages\CreateForm;
use Modules\Forms\Filament\Resources\Forms\Pages\EditForm;
use Modules\Forms\Filament\Resources\Forms\Pages\ListForms;
use Modules\Forms\Models\Form;
use UnitEnum;

class FormResource extends Resource
{
    use ChecksPermission;

    protected static string $permission = 'forms.manage';

    protected static ?string $model = Form::class;

    protected static ?string $slug = 'forms';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedClipboardDocumentList;

    protected static string|UnitEnum|null $navigationGroup = 'Content';

    protected static ?int $navigationSort = 40;

    protected static ?string $recordTitleAttribute = 'name';

    public static function getModelLabel(): string
    {
        return __('forms::forms.singular');
    }

    public static function getPluralModelLabel(): string
    {
        return __('forms::forms.title');
    }

    public static function form(Schema $schema): Schema
    {
        $label = fn (string $key) => __("forms::forms.form.{$key}");
        $type = fn (Get $get, string ...$types): bool => in_array($get('type'), $types, true);

        return $schema
            ->columns(3)
            ->components([
                Group::make([
                    TextInput::make('name')
                        ->label($label('name'))
                        ->required()
                        ->maxLength(255)
                        ->live(onBlur: true)
                        ->afterStateUpdated(fn (Set $set, ?string $state, string $operation) => $operation === 'create'
                            ? $set('slug', Str::slug((string) $state))
                            : null),
                    Repeater::make('fields')
                        ->label($label('fields'))
                        ->schema([
                            Hidden::make('key'),
                            Select::make('type')->label($label('type'))->options(Form::types())->default('text')
                                ->selectablePlaceholder(false)->required()->live(),
                            TextInput::make('label')->label($label('label'))->required()->maxLength(255)->live(onBlur: true),
                            TagsInput::make('options')->label($label('options'))->helperText($label('options_hint'))
                                ->nestedRecursiveRules(['string', 'max:255'])
                                ->required(fn (Get $get) => $type($get, 'select'))
                                ->visible(fn (Get $get) => $type($get, 'select'))
                                ->columnSpanFull(),
                            TextInput::make('link')->label($label('link'))->helperText($label('link_hint'))->maxLength(500)
                                ->rule(fn () => fn (string $attribute, $value, Closure $fail) => Links::isSafe((string) $value) || $fail(__('admin.menus.url_forbidden')))
                                ->visible(fn (Get $get) => $type($get, 'consent'))
                                ->columnSpanFull(),
                            Toggle::make('required')->label($label('required'))->visible(fn (Get $get) => ! $type($get, 'consent')),
                        ])
                        ->columns(2)
                        ->defaultItems(1)
                        ->minItems(1)
                        ->maxItems(50)
                        ->reorderableWithButtons()
                        ->collapsible()
                        ->cloneable()
                        ->itemLabel(fn (array $state) => $state['label'] ?? null)
                        ->addActionLabel($label('add_field')),
                ])->columnSpan(2),
                Group::make([
                    Section::make($label('publishing'))->schema([
                        TextInput::make('slug')->label($label('slug'))->required()->maxLength(100)
                            ->regex('/^[a-z0-9]+(?:[-_][a-z0-9]+)*$/')->unique(ignoreRecord: true)
                            ->helperText(fn (?string $state) => __('forms::forms.form.slug_hint', ['code' => '[form '.($state ?: 'contact').']'])),
                        Toggle::make('is_active')->label($label('is_active'))->default(true),
                        Toggle::make('on_home')->label($label('on_home'))->helperText($label('on_home_hint')),
                        TextInput::make('submit_label')->label($label('submit_label'))->placeholder(__('forms::forms.submit'))->maxLength(255),
                        Textarea::make('success_message')->label($label('success_message'))->placeholder(__('forms::forms.sent'))->rows(2)->maxLength(500),
                    ]),
                    Section::make($label('notifications'))
                        ->description($label('notifications_hint'))
                        ->schema([
                            TextInput::make('notify_emails')->label($label('notify_emails'))->placeholder('a@example.com, b@example.com')->maxLength(500)
                                ->helperText(fn () => MailSettings::configured() ? null : __('forms::forms.errors.mail_not_configured'))
                                ->rule(fn () => function (string $attribute, $value, Closure $fail): void {
                                    foreach ((new Form(['notify_emails' => $value]))->emails() as $email) {
                                        if (! filter_var($email, FILTER_VALIDATE_EMAIL)) {
                                            $fail(__('forms::forms.errors.email_list', ['email' => $email]));
                                        }
                                    }
                                }),
                            TextInput::make('telegram_token')->label($label('telegram_token'))->helperText($label('telegram_token_hint'))
                                ->password()->autocomplete('new-password')->maxLength(255)
                                ->regex('/^\d+:[\w-]+$/')
                                ->placeholder(fn (?Form $record) => filled($record?->telegram_token) ? $label('token_saved') : null)
                                ->dehydrated(fn (?string $state) => filled($state)),
                            TextInput::make('telegram_chat_id')->label($label('telegram_chat_id'))->helperText($label('telegram_chat_id_hint'))
                                ->regex('/^(-?\d+|@\w+)$/')->maxLength(100),
                        ]),
                ]),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')->label(__('forms::forms.form.name'))->searchable()->sortable(),
                TextColumn::make('slug')->label(__('forms::forms.form.shortcode'))->formatStateUsing(fn (Form $record) => $record->shortcode())
                    ->copyable()->copyableState(fn (Form $record) => $record->shortcode())->fontFamily('mono'),
                TextColumn::make('submissions_count')->label(__('forms::forms.submissions.title'))->counts('submissions'),
                IconColumn::make('is_active')->label(__('forms::forms.form.is_active'))->boolean(),
            ])
            ->recordActions([EditAction::make()])
            ->toolbarActions([BulkActionGroup::make([DeleteBulkAction::make()->modalDescription(__('forms::forms.form.delete_warning'))])]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListForms::route('/'),
            'create' => CreateForm::route('/create'),
            'edit' => EditForm::route('/{record}/edit'),
        ];
    }
}
