<?php

namespace App\Cms\Filament;

use App\Cms\Content\DraftProblem;
use App\Cms\Content\HasRevisions;
use App\Models\Revision;
use Closure;
use Filament\Actions\Action;
use Filament\Forms\Components\DateTimePicker;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Livewire\Attributes\Url;

/**
 * Черновик рядом с опубликованной версией. Страница открывает либо то, что видят посетители, либо черновик (?draft=1).
 * Как сохранить форму черновиком, говорит сама страница: EditsDraft и TranslatePage.
 */
trait WorksWithDraft
{
    #[Url(as: 'draft', except: false)]
    public bool $draft = false;

    /** Сохраняет форму в черновик. Ошибка проверки формы прерывает и вызвавшее действие. */
    abstract protected function saveFormAsDraft(): void;

    abstract protected function draftPageUrl(bool $draft): string;

    /** Видят ли посетители то, что правит эта страница. */
    abstract protected function isContentPublished(): bool;

    protected function draftLocale(): string
    {
        return '';
    }

    /** @return Model&HasRevisions */
    protected function draftRecord(): Model
    {
        return $this->getRecord();
    }

    protected function usesDrafts(): bool
    {
        return method_exists($this->getRecord(), 'saveDraft');
    }

    protected function currentDraft(): ?Revision
    {
        return $this->usesDrafts() ? $this->draftRecord()->draft($this->draftLocale()) : null;
    }

    /** @return array<int, Action> */
    protected function draftActions(): array
    {
        $draft = $this->currentDraft();

        if (! $this->usesDrafts()) {
            return [];
        }

        $schedule = Action::make('schedule')
            ->label(__('revisions.schedule'))
            ->icon(Heroicon::OutlinedCalendar)
            ->color('gray')
            ->modalDescription(__('revisions.schedule_hint'))
            ->schema([DateTimePicker::make('publish_at')->label(__('revisions.publish_at'))->seconds(false)->required()
                ->helperText(fn () => __('revisions.site_time', ['time' => cms_date(now(), __('admin.formats.datetime')), 'zone' => cms_timezone()]))
                ->rule(fn () => function (string $attribute, mixed $value, Closure $fail): void {
                    // Форма отдаёт время по часам сайта.
                    if (! rescue(fn () => Carbon::parse((string) $value, cms_timezone())->isFuture(), false, report: false)) {
                        $fail(__('revisions.time_passed'));
                    }
                })])
            ->action(function (array $data): void {
                $this->saveFormAsDraft();
                $this->currentDraft()->update(['publish_at' => $data['publish_at'], 'problem' => null]);
                $this->notify(__('revisions.scheduled'));
                $this->redirect($this->draftPageUrl(true));
            });

        if (! $this->draft) {
            return match (true) {
                $draft !== null => [Action::make('openDraft')->label(__('revisions.open_draft'))->icon(Heroicon::OutlinedPencilSquare)->color('warning')->url($this->draftPageUrl(true))],
                ! $this->isContentPublished() => [$schedule],
                default => [],
            };
        }

        return [
            Action::make('preview')->label(__('revisions.preview'))->icon(Heroicon::OutlinedEye)->color('gray')
                ->visible($draft !== null)
                ->url(fn () => $draft ? route('content.preview', $draft) : null, shouldOpenInNewTab: true),
            Action::make('publish')->label(__('revisions.publish'))->icon(Heroicon::OutlinedCheckCircle)
                ->requiresConfirmation()
                ->modalDescription(__('revisions.publish_hint'))
                ->action(function (): void {
                    $this->saveFormAsDraft();

                    try {
                        $this->draftRecord()->publishDraft($this->currentDraft());
                    } catch (DraftProblem $e) {
                        Notification::make()->danger()->title($e->getMessage())->persistent()->send();

                        return;
                    }

                    $this->notify(__('revisions.published'));
                    $this->redirect($this->draftPageUrl(false));
                }),
            $draft?->publish_at
                ? Action::make('unschedule')->label(__('revisions.unschedule'))->icon(Heroicon::OutlinedCalendar)->color('gray')->action(function (): void {
                    $this->currentDraft()?->update(['publish_at' => null]);
                    $this->notify(__('revisions.unscheduled'));
                    $this->redirect($this->draftPageUrl(true));
                })
                : $schedule,
            Action::make('discard')->label(__('revisions.discard'))->icon(Heroicon::OutlinedTrash)->color('danger')
                ->requiresConfirmation()
                ->modalDescription(__('revisions.discard_hint'))
                ->action(function (): void {
                    $this->currentDraft()?->delete();
                    $this->notify(__('revisions.discarded'));
                    $this->redirect($this->draftPageUrl(false));
                }),
            Action::make('openPublished')->label(__('revisions.open_published'))->color('gray')->url($this->draftPageUrl(false)),
        ];
    }

    /** Кнопка рядом с "Сохранить". Если черновик уже есть, его открывают и правят, а не затирают этим текстом. */
    protected function saveDraftAction(): Action
    {
        return Action::make('saveDraft')
            ->label(__('revisions.save_draft'))
            ->color('gray')
            ->visible(fn () => $this->usesDrafts() && ! $this->draft && $this->isContentPublished() && ! $this->currentDraft())
            ->action(function (): void {
                $this->saveFormAsDraft();
                $this->notify(__('revisions.draft_saved'));
                $this->redirect($this->draftPageUrl(true));
            });
    }

    public function getSubheading(): string|Htmlable|null
    {
        $draft = $this->currentDraft();

        if (! $draft) {
            return parent::getSubheading();
        }

        $values = ['date' => cms_date($draft->updated_at, __('admin.formats.datetime')), 'author' => $draft->author()];

        return implode(' ', array_filter([
            __($this->draft ? 'revisions.note_draft' : 'revisions.note_exists', $values),
            $draft->publish_at ? __('revisions.note_scheduled', ['date' => cms_date($draft->publish_at, __('admin.formats.datetime'))]) : null,
            $draft->problem ? __('revisions.note_problem', ['problem' => $draft->problem]) : null,
            $this->draft && $draft->base_id !== $this->draftRecord()->versions($this->draftLocale())->value('id') ? __('revisions.note_outdated') : null,
        ]));
    }

    protected function notify(string $title): void
    {
        Notification::make()->success()->title($title)->send();
    }
}
