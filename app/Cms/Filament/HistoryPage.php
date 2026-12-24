<?php

namespace App\Cms\Filament;

use App\Cms\Content\HasRevisions;
use App\Cms\Content\TextDiff;
use App\Cms\Content\Translatable;
use App\Cms\Locales;
use App\Models\Revision;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\Concerns\InteractsWithRecord;
use Filament\Resources\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\WithPagination;

/**
 * История записи на одном языке: список версий, сравнение двух любых и откат.
 * Ресурс подключает её страницей 'history' с адресом '/{record}/history/{locale?}'.
 */
abstract class HistoryPage extends Page
{
    use InteractsWithRecord, WithPagination;

    protected const PER_PAGE = 20;

    protected string $view = 'filament.history';

    #[Locked]
    public string $locale = '';

    /** Какую версию сравниваем и с какой: номера ревизий. */
    #[Url(as: 'new')]
    public ?string $newId = null;

    #[Url(as: 'old')]
    public ?string $oldId = null;

    public function mount(int|string $record, string $locale = ''): void
    {
        abort_unless($locale === '' || app(Locales::class)->has($locale), 404);
        $this->record = $this->resolveRecord($record);
        $this->locale = $locale;
        $this->authorizeAccess();
    }

    public function hydrate(): void
    {
        $this->authorizeAccess();
    }

    protected function authorizeAccess(): void
    {
        abort_unless(static::getResource()::canEdit($this->getRecord()), 403);
    }

    public function getTitle(): string|Htmlable
    {
        $title = __('revisions.title', ['title' => $this->getRecordTitle()]);

        return $this->locale === '' ? $title : __('languages.title', ['title' => $title, 'language' => app(Locales::class)->all()[$this->locale]]);
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('back')
                ->label(__('languages.back'))
                ->color('gray')
                ->icon(Heroicon::OutlinedArrowLeft)
                ->url(fn () => $this->locale === ''
                    ? static::getResource()::getUrl('edit', ['record' => $this->getRecord()])
                    : static::getResource()::getUrl('translate', ['record' => $this->getRecord(), 'locale' => $this->locale])),
        ];
    }

    public function compare(int $new, ?int $old = null): void
    {
        $this->newId = (string) $new;
        $this->oldId = $old === null ? null : (string) $old;
    }

    public function restoreAction(): Action
    {
        return Action::make('restore')
            ->label(__('revisions.restore'))
            ->icon(Heroicon::OutlinedArrowUturnLeft)
            ->color('gray')
            ->size('sm')
            ->requiresConfirmation()
            ->modalHeading(__('revisions.restore'))
            ->modalDescription(__('revisions.restore_hint'))
            ->action(function (array $arguments): void {
                $this->authorizeAccess();
                $revision = $this->historyRecord()->versions($this->locale)->findOrFail($arguments['revision'] ?? 0);
                $skipped = $this->historyRecord()->restoreRevision($revision);

                Notification::make()->title(__('revisions.restored'))
                    ->body($skipped ? __('revisions.skipped', ['fields' => implode(', ', $skipped)]) : null)
                    ->status($skipped ? 'warning' : 'success')
                    ->send();
                [$this->newId, $this->oldId] = [null, null];
                $this->resetPage();
            });
    }

    protected function getViewData(): array
    {
        $record = $this->historyRecord();
        $versions = $record->versions($this->locale)->select(['id', 'locale', 'reason', 'changed', 'user_name', 'created_at'])->paginate(self::PER_PAGE);

        return [
            'versions' => $versions,
            'current' => $record->versions($this->locale)->value('id'),
            'labels' => fn (Revision $revision) => $this->labels($record, $revision->changed ?? []),
            'options' => $record->versions($this->locale)->select(['id', 'user_name', 'created_at'])->get()
                ->mapWithKeys(fn (Revision $revision) => [$revision->id => cms_date($revision->created_at, __('admin.formats.datetime')).' · '.$revision->author()]),
            'diff' => $this->diff($record),
        ];
    }

    /** @return array{old: ?Revision, new: Revision, rows: array<int, array<string, mixed>>}|null */
    protected function diff(Model $record): ?array
    {
        $new = $this->newId === null ? null : $record->versions($this->locale)->find((int) $this->newId);

        if (! $new) {
            return null;
        }

        $old = $this->oldId
            ? $record->versions($this->locale)->find((int) $this->oldId)
            : $record->versions($this->locale)->where('id', '<', $new->id)->first();
        $changed = $record->changedKeys($old->data ?? [], $new->data);
        [$before, $after] = [$old ? $record->describeRevision($old->data) : [], $record->describeRevision($new->data)];
        $rows = [];

        foreach ($after + $before as $key => $row) {
            if (! in_array($key, $changed, true)) {
                continue;
            }

            [$a, $b] = [$before[$key]['text'] ?? '', $after[$key]['text'] ?? ''];
            $rows[] = ['label' => $row['label'], 'parts' => $a === $b ? [] : TextDiff::compare($a, $b)];
        }

        return ['old' => $old, 'new' => $new, 'rows' => $rows];
    }

    /** @return Collection<int, string> */
    protected function labels(Model $record, array $keys): Collection
    {
        $labels = $record->revisionLabels();

        return collect($keys)->map(fn (string $key) => $labels[$key] ?? null)->filter()->unique()->values();
    }

    /** @return Model&HasRevisions&Translatable */
    protected function historyRecord(): Model
    {
        return $this->getRecord();
    }
}
