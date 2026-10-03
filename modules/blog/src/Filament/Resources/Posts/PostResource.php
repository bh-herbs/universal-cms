<?php

namespace Modules\Blog\Filament\Resources\Posts;

use App\Cms\Filament\ChecksPermission;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\FileUpload;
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
use Modules\Blog\Filament\Resources\Posts\Pages\CreatePost;
use Modules\Blog\Filament\Resources\Posts\Pages\EditPost;
use Modules\Blog\Filament\Resources\Posts\Pages\ListPosts;
use Modules\Blog\Models\Post;
use UnitEnum;

class PostResource extends Resource
{
    use ChecksPermission;

    protected static string $permission = 'blog.manage';

    protected static ?string $model = Post::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedNewspaper;

    protected static string|UnitEnum|null $navigationGroup = 'Контент';

    protected static ?int $navigationSort = 20;

    protected static ?string $modelLabel = 'запись';

    protected static ?string $pluralModelLabel = 'Блог';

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
                    Textarea::make('excerpt')
                        ->label('Анонс')
                        ->rows(3),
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
                            ->options(Post::STATUSES)
                            ->default('draft')
                            ->required(),
                        DateTimePicker::make('published_at')
                            ->label('Дата публикации')
                            ->helperText('Можно указать будущую дату: запись появится на сайте в этот момент.'),
                        TextInput::make('slug')
                            ->label('Адрес')
                            ->prefix('/blog/')
                            ->required()
                            ->alphaDash()
                            ->unique(ignoreRecord: true),
                        Select::make('category_id')
                            ->label('Рубрика')
                            ->relationship('category', 'name')
                            ->preload(),
                        FileUpload::make('cover')
                            ->label('Обложка')
                            ->image()
                            ->disk('uploads')
                            ->directory('blog')
                            ->visibility('public'),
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
                TextColumn::make('title')->label('Заголовок')->searchable()->sortable(),
                TextColumn::make('category.name')->label('Рубрика'),
                TextColumn::make('status')
                    ->label('Статус')
                    ->badge()
                    ->formatStateUsing(fn (string $state) => Post::STATUSES[$state] ?? $state)
                    ->color(fn (string $state) => $state === 'published' ? 'success' : 'gray'),
                TextColumn::make('published_at')->label('Опубликована')->dateTime('d.m.Y H:i')->sortable(),
            ])
            ->defaultSort('created_at', 'desc')
            ->filters([
                SelectFilter::make('status')->label('Статус')->options(Post::STATUSES),
                SelectFilter::make('category')->label('Рубрика')->relationship('category', 'name'),
            ])
            ->recordActions([
                Action::make('view')
                    ->label('Открыть')
                    ->icon(Heroicon::OutlinedArrowTopRightOnSquare)
                    ->url(fn (Post $record) => $record->url(), shouldOpenInNewTab: true)
                    ->visible(fn (Post $record) => $record->status === 'published'),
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
            'index' => ListPosts::route('/'),
            'create' => CreatePost::route('/create'),
            'edit' => EditPost::route('/{record}/edit'),
        ];
    }
}
