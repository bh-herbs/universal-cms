<?php

namespace Modules\Blog\Filament\Resources\Posts;

use App\Cms\Filament\ChecksPermission;
use App\Models\Media;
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
use Modules\Blog\Filament\Resources\Posts\Pages\CreatePost;
use Modules\Blog\Filament\Resources\Posts\Pages\EditPost;
use Modules\Blog\Filament\Resources\Posts\Pages\ListPosts;
use Modules\Blog\Filament\Resources\Posts\Pages\PostHistory;
use Modules\Blog\Filament\Resources\Posts\Pages\TranslatePost;
use Modules\Blog\Models\Post;
use UnitEnum;

class PostResource extends Resource
{
    use ChecksPermission;

    protected static string $permission = 'blog.manage';

    protected static ?string $model = Post::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedNewspaper;

    protected static string|UnitEnum|null $navigationGroup = 'Content';

    protected static ?int $navigationSort = 20;

    protected static ?string $recordTitleAttribute = 'title';

    public static function getModelLabel(): string
    {
        return __('blog::blog.posts.singular');
    }

    public static function getPluralModelLabel(): string
    {
        return __('blog::blog.posts.plural');
    }

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->columns(3)
            ->components([
                Group::make([
                    TextInput::make('title')
                        ->label(__('blog::blog.posts.title'))
                        ->required()
                        ->maxLength(255)
                        ->live(onBlur: true)
                        ->afterStateUpdated(fn (Set $set, ?string $state, string $operation) => $operation === 'create'
                            ? $set('slug', Str::slug((string) $state))
                            : null),
                    ...static::textFields(),
                ])->columnSpan(2),
                Group::make([
                    Section::make(__('blog::blog.posts.publishing'))->schema([
                        Select::make('status')
                            ->label(__('blog::blog.posts.status'))
                            ->options(Post::statuses())
                            ->default('draft')
                            ->hidden(fn ($livewire) => $livewire->draft ?? false)
                            ->required(),
                        DateTimePicker::make('published_at')
                            ->label(__('blog::blog.posts.published_at'))
                            ->helperText(__('blog::blog.posts.published_at_hint')),
                        TextInput::make('slug')
                            ->label(__('blog::blog.posts.slug'))
                            ->prefix('/blog/')
                            ->required()
                            ->alphaDash()
                            ->unique(ignoreRecord: true),
                        Select::make('category_id')
                            ->label(__('blog::blog.posts.category'))
                            ->relationship('category', 'name')
                            ->preload(),
                        FileUpload::make('cover')
                            ->label(__('blog::blog.posts.cover'))
                            ->acceptedFileTypes(Media::IMAGE_TYPES)
                            ->disk('uploads')
                            ->directory('blog')
                            ->visibility('public'),
                    ]),
                    static::seoSection(),
                ]),
            ]);
    }

    /** @return array<int, Component> */
    protected static function textFields(): array
    {
        return [
            Textarea::make('excerpt')
                ->label(__('blog::blog.posts.excerpt'))
                ->rows(3),
            RichEditor::make('body')
                ->label(__('blog::blog.posts.body'))
                ->fileAttachmentsDisk('uploads')
                ->fileAttachmentsDirectory('content')
                ->fileAttachmentsVisibility('public'),
        ];
    }

    protected static function seoSection(): Section
    {
        return Section::make('SEO')->schema([
            TextInput::make('meta_title')->label(__('blog::blog.posts.meta_title'))->maxLength(255),
            Textarea::make('meta_description')->label(__('blog::blog.posts.meta_description'))->rows(3)->maxLength(500),
        ])->collapsible();
    }

    /** @return array<int, Component> */
    public static function translationForm(Post $record): array
    {
        return [
            TextInput::make('title')->label(__('blog::blog.posts.title'))->required()->maxLength(255),
            ...static::textFields(),
        ];
    }

    /** @return array<int, Component> */
    public static function translationAside(Post $record): array
    {
        return [static::seoSection()];
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('title')->label(__('blog::blog.posts.title'))->searchable()->sortable(),
                TextColumn::make('category.name')->label(__('blog::blog.posts.category')),
                TextColumn::make('status')
                    ->label(__('blog::blog.posts.status'))
                    ->badge()
                    ->formatStateUsing(fn (string $state) => Post::statuses()[$state] ?? $state)
                    ->color(fn (string $state) => $state === 'published' ? 'success' : 'gray'),
                TextColumn::make('published_at')->label(__('blog::blog.posts.published'))->dateTime(__('admin.formats.datetime'))->sortable(),
            ])
            ->defaultSort('created_at', 'desc')
            ->filters([
                SelectFilter::make('status')->label(__('blog::blog.posts.status'))->options(Post::statuses()),
                SelectFilter::make('category')->label(__('blog::blog.posts.category'))->relationship('category', 'name'),
            ])
            ->recordActions([
                Action::make('view')
                    ->label(__('blog::blog.posts.view'))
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
            'translate' => TranslatePost::route('/{record}/translate/{locale}'),
            'history' => PostHistory::route('/{record}/history/{locale?}'),
        ];
    }
}
