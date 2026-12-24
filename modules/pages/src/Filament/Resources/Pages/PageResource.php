<?php

namespace Modules\Pages\Filament\Resources\Pages;

use App\Cms\Filament\ChecksPermission;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\RichEditor;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Group;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Support\Str;
use Modules\Pages\Filament\Resources\Pages\Pages\CreatePage;
use Modules\Pages\Filament\Resources\Pages\Pages\EditPage;
use Modules\Pages\Filament\Resources\Pages\Pages\ListPages;
use Modules\Pages\Filament\Resources\Pages\Pages\PageHistory;
use Modules\Pages\Filament\Resources\Pages\Pages\TranslateSitePage;
use Modules\Pages\Models\Page;
use UnitEnum;

class PageResource extends Resource
{
    use ChecksPermission;

    protected static string $permission = 'pages.manage';

    protected static ?string $model = Page::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedDocumentText;

    protected static string|UnitEnum|null $navigationGroup = 'Content';

    protected static ?int $navigationSort = 10;

    protected static ?string $recordTitleAttribute = 'title';

    public static function getModelLabel(): string
    {
        return __('pages::pages.singular');
    }

    public static function getPluralModelLabel(): string
    {
        return __('pages::pages.plural');
    }

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->columns(3)
            ->components([
                Group::make([
                    TextInput::make('title')
                        ->label(__('pages::pages.title'))
                        ->required()
                        ->maxLength(255)
                        ->live(onBlur: true)
                        ->afterStateUpdated(fn (Set $set, ?string $state, string $operation) => $operation === 'create'
                            ? $set('slug', Str::slug((string) $state))
                            : null),
                    static::bodyField(),
                ])->columnSpan(2),
                Group::make([
                    Section::make(__('pages::pages.publishing'))->schema([
                        Select::make('status')
                            ->label(__('pages::pages.status'))
                            ->options(Page::statuses())
                            ->default('draft')
                            ->hidden(fn ($livewire) => $livewire->draft ?? false)
                            ->required(),
                        TextInput::make('slug')
                            ->label(__('pages::pages.slug'))
                            ->prefix('/')
                            ->required()
                            ->maxLength(255)
                            ->regex('/^[a-z0-9]+(?:[-\/][a-z0-9]+)*$/')
                            ->unique(ignoreRecord: true)
                            ->helperText(__('pages::pages.slug_hint')),
                    ]),
                    static::seoSection(),
                ]),
            ]);
    }

    protected static function bodyField(): RichEditor
    {
        return RichEditor::make('body')
            ->label(__('pages::pages.body'))
            ->fileAttachmentsDisk('uploads')
            ->fileAttachmentsDirectory('content')
            ->fileAttachmentsVisibility('public');
    }

    protected static function seoSection(): Section
    {
        return Section::make('SEO')->schema([
            TextInput::make('meta_title')->label(__('pages::pages.meta_title'))->maxLength(255),
            Textarea::make('meta_description')->label(__('pages::pages.meta_description'))->rows(3)->maxLength(500),
        ])->collapsible();
    }

    /** @return array<int, Component> */
    public static function translationForm(Page $record): array
    {
        return [
            TextInput::make('title')->label(__('pages::pages.title'))->required()->maxLength(255),
            static::bodyField(),
        ];
    }

    /** @return array<int, Component> */
    public static function translationAside(Page $record): array
    {
        return [static::seoSection()];
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('title')
                    ->label(__('pages::pages.title'))
                    ->searchable()
                    ->sortable()
                    ->description(fn (Page $record) => '/'.$record->slug),
                TextColumn::make('status')
                    ->label(__('pages::pages.status'))
                    ->badge()
                    ->formatStateUsing(fn (string $state) => Page::statuses()[$state] ?? $state)
                    ->color(fn (string $state) => $state === 'published' ? 'success' : 'gray'),
                TextColumn::make('updated_at')->label(__('pages::pages.updated'))->dateTime(__('admin.formats.datetime'))->sortable(),
            ])
            ->defaultSort('updated_at', 'desc')
            ->filters([
                SelectFilter::make('status')->label(__('pages::pages.status'))->options(Page::statuses()),
            ])
            ->recordActions([
                Action::make('view')
                    ->label(__('pages::pages.view'))
                    ->icon(Heroicon::OutlinedArrowTopRightOnSquare)
                    ->url(fn (Page $record) => $record->url(), shouldOpenInNewTab: true)
                    ->visible(fn (Page $record) => $record->status === 'published'),
                EditAction::make(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                ]),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListPages::route('/'),
            'create' => CreatePage::route('/create'),
            'edit' => EditPage::route('/{record}/edit'),
            'translate' => TranslateSitePage::route('/{record}/translate/{locale}'),
            'history' => PageHistory::route('/{record}/history/{locale?}'),
        ];
    }
}
