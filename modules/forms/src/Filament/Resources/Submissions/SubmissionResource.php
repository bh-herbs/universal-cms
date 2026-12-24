<?php

namespace Modules\Forms\Filament\Resources\Submissions;

use App\Cms\Filament\ChecksPermission;
use BackedEnum;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\ViewAction;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Enums\FontWeight;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Modules\Forms\Filament\Resources\Submissions\Pages\ListSubmissions;
use Modules\Forms\Filament\Resources\Submissions\Pages\ViewSubmission;
use Modules\Forms\Models\Submission;
use UnitEnum;

class SubmissionResource extends Resource
{
    use ChecksPermission;

    protected const STATE_COLORS = ['none' => 'gray', 'sent' => 'success', 'sending' => 'info', 'waiting' => 'warning', 'failed' => 'danger'];

    protected static string $permission = 'forms.submissions';

    protected static ?string $model = Submission::class;

    protected static ?string $slug = 'form-submissions';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedInboxArrowDown;

    protected static string|UnitEnum|null $navigationGroup = 'Content';

    protected static ?int $navigationSort = 41;

    public static function getModelLabel(): string
    {
        return __('forms::forms.submissions.singular');
    }

    public static function getPluralModelLabel(): string
    {
        return __('forms::forms.submissions.title');
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function getNavigationBadge(): ?string
    {
        return (string) Submission::query()->unread()->count() ?: null;
    }

    public static function infolist(Schema $schema): Schema
    {
        $answers = fn (Submission $record): array => array_map(
            fn (array $item, int $index) => TextEntry::make("answer_{$index}")
                ->label($item['label'])
                ->state(in_array($item['type'], ['checkbox', 'consent'], true)
                    ? ($item['value'] === '1' ? __('forms::forms.yes') : __('forms::forms.no'))
                    : $item['value'])
                ->placeholder('—')
                ->extraAttributes(['style' => 'white-space: pre-line; overflow-wrap: anywhere'])
                ->copyable(),
            $record->data ?? [],
            array_keys($record->data ?? []),
        );

        return $schema
            ->columns(1)
            ->components([
                Section::make(fn (Submission $record) => $record->form->name)->schema(fn (Submission $record) => $answers($record)),
                Section::make(__('forms::forms.submissions.details'))
                    ->schema([
                        TextEntry::make('created_at')->label(__('forms::forms.submissions.date'))->dateTime(__('admin.formats.datetime')),
                        TextEntry::make('page_url')->label(__('forms::forms.submissions.page'))->placeholder('—'),
                        TextEntry::make('notify_state')->label(__('forms::forms.submissions.notified'))->badge()
                            ->state(fn (Submission $record) => $record->notifyState())
                            ->formatStateUsing(fn (string $state) => __('forms::forms.states.'.$state))
                            ->color(fn (string $state) => self::STATE_COLORS[$state]),
                        TextEntry::make('notify_at')->label(__('forms::forms.submissions.next_try'))->dateTime(__('admin.formats.datetime'))
                            ->visible(fn (Submission $record) => $record->notifyState() === 'waiting'),
                        TextEntry::make('notify_error')->label(__('forms::forms.submissions.notify_error'))->color('danger')
                            ->extraAttributes(['style' => 'white-space: pre-line; overflow-wrap: anywhere'])
                            ->visible(fn (Submission $record) => filled($record->notify_error) && $record->notifyState() !== 'sending'),
                    ]),
            ]);
    }

    public static function table(Table $table): Table
    {
        $weight = fn (Submission $record) => $record->read_at ? null : FontWeight::Bold;

        return $table
            ->columns([
                TextColumn::make('created_at')->label(__('forms::forms.submissions.date'))->dateTime(__('admin.formats.datetime'))->sortable()->weight($weight),
                TextColumn::make('form.name')->label(__('forms::forms.singular_title')),
                TextColumn::make('data')->label(__('forms::forms.submissions.answers'))->state(fn (Submission $record) => $record->summary())->wrap()->weight($weight),
                IconColumn::make('notify_error')->label(__('forms::forms.submissions.notified'))
                    ->state(fn (Submission $record) => $record->notifyState())
                    ->icon(fn (string $state) => match ($state) {
                        'sent' => Heroicon::OutlinedCheckCircle,
                        'failed' => Heroicon::OutlinedXCircle,
                        'none' => Heroicon::OutlinedMinusCircle,
                        default => Heroicon::OutlinedClock,
                    })
                    ->color(fn (string $state) => self::STATE_COLORS[$state])
                    ->tooltip(fn (Submission $record, string $state) => implode("\n", array_filter([
                        __('forms::forms.states.'.$state),
                        $state === 'sending' ? null : $record->notify_error,
                    ]))),
            ])
            ->defaultSort('created_at', 'desc')
            ->filters([
                SelectFilter::make('form')->label(__('forms::forms.singular_title'))->relationship('form', 'name'),
                TernaryFilter::make('read_at')->label(__('forms::forms.submissions.read'))->nullable(),
                TernaryFilter::make('notify_error')->label(__('forms::forms.submissions.notify_error'))->nullable(),
            ])
            ->recordActions([ViewAction::make()])
            ->toolbarActions([BulkActionGroup::make([DeleteBulkAction::make()])]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListSubmissions::route('/'),
            'view' => ViewSubmission::route('/{record}'),
        ];
    }
}
