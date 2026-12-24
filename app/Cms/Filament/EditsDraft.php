<?php

namespace App\Cms\Filament;

use Filament\Support\Exceptions\Halt;
use Illuminate\Database\Eloquent\Model;

/** Черновик на обычной странице правки записи (EditRecord). */
trait EditsDraft
{
    use WorksWithDraft;

    protected bool $savingDraft = false;

    protected bool $draftSaved = false;

    protected function mutateFormDataBeforeFill(array $data): array
    {
        $draft = $this->draft ? $this->currentDraft() : null;
        $this->draft = $draft !== null;

        return $draft ? $this->draftRecord()->draftFormData($draft) + $data : $data;
    }

    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        if (! $this->draft && ! $this->savingDraft) {
            return parent::handleRecordUpdate($record, $data);
        }

        $this->draftRecord()->saveDraft($data);
        $this->draftSaved = true;

        return $record;
    }

    protected function saveFormAsDraft(): void
    {
        $this->savingDraft = true;
        $this->save(shouldRedirect: false, shouldSendSavedNotification: false);

        // Сохранение остановили: сообщение уже показано.
        $this->draftSaved || throw new Halt;
    }

    protected function draftPageUrl(bool $draft): string
    {
        return static::getResource()::getUrl('edit', ['record' => $this->getRecord()] + ($draft ? ['draft' => 1] : []));
    }

    protected function isContentPublished(): bool
    {
        return $this->getRecord()->status === 'published';
    }

    protected function getFormActions(): array
    {
        return $this->draft
            ? [$this->getSaveFormAction()->label(__('revisions.save_draft')), $this->getCancelFormAction()]
            : [$this->getSaveFormAction(), $this->saveDraftAction(), $this->getCancelFormAction()];
    }
}
