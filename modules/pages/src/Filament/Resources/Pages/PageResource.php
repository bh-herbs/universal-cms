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
use Modules\Pages\Models\Page;
use UnitEnum;

class PageResource extends Resource
{
    use ChecksPermission;

    protected static string $permission = 'pages.manage';

    protected static ?string $model = Page::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedDocumentText;

    protected static string|UnitEnum|null $navigationGroup = 'Контент';

    protected static ?int $navigationSort = 10;

    protected static ?string $modelLabel = 'страницу';

    protected static ?string $pluralModelLabel = 'Страницы';

    protected static ?string $recordTitleAttribute = 'title';

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->columns(3)
            ->components([
                Group::make([
                    TextInput::make('title')
                        ->label('Заголовок')
                        ->required()
                        ->maxLength(255)
                        ->live(onBlur: true)
                        ->afterStateUpdated(fn (Set $set, ?string $state, string $operation) => $operation === 'create'
                            ? $set('slug', Str::slug((string) $state))
                            : null),
                    RichEditor::make('body')
                        ->label('Текст')
                        ->fileAttachmentsDisk('uploads')
                        ->fileAttachmentsDirectory('content')
                        ->fileAttachmentsVisibility('public'),
                ])->columnSpan(2),
                Group::make([
                    Section::make('Публикация')->schema([
                        Select::make('status')
                            ->label('Статус')
                            ->options(Page::STATUSES)
                            ->default('draft')
                            ->required(),
                        TextInput::make('slug')
                            ->label('Адрес')
                            ->prefix('/')
                            ->required()
                            ->maxLength(255)
                            ->regex('/^[a-z0-9]+(?:[-\/][a-z0-9]+)*$/')
                            ->unique(ignoreRecord: true)
                            ->helperText('Латиница, цифры, дефис и /'),
                    ]),
                    Section::make('SEO')->schema([
                        TextInput::make('meta_title')->label('Заголовок для поисковиков')->maxLength(255),
                        Textarea::make('meta_description')->label('Описание для поисковиков')->rows(3)->maxLength(500),
                    ])->collapsible(),
                ]),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('title')
                    ->label('Заголовок')
                    ->searchable()
                    ->sortable()
                    ->description(fn (Page $record) => '/'.$record->slug),
                TextColumn::make('status')
                    ->label('Статус')
                    ->badge()
                    ->formatStateUsing(fn (string $state) => Page::STATUSES[$state] ?? $state)
                    ->color(fn (string $state) => $state === 'published' ? 'success' : 'gray'),
                TextColumn::make('updated_at')->label('Изменена')->dateTime('d.m.Y H:i')->sortable(),
            ])
            ->defaultSort('updated_at', 'desc')
            ->filters([
                SelectFilter::make('status')->label('Статус')->options(Page::STATUSES),
            ])
            ->recordActions([
                Action::make('view')
                    ->label('Открыть')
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
        ];
    }
}
