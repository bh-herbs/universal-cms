<?php

namespace Modules\Forms\Filament\Resources\Submissions\Pages;

use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Filament\Support\Icons\Heroicon;
use Modules\Forms\Filament\Resources\Submissions\SubmissionResource;
use Modules\Forms\Models\Submission;
use Modules\Forms\Notifier;

class ViewSubmission extends ViewRecord
{
    protected static string $resource = SubmissionResource::class;

    public function mount(int|string $record): void
    {
        parent::mount($record);

        if (! $this->getRecord()->read_at) {
            $this->getRecord()->update(['read_at' => now()]);
        }
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('resend')
                ->label(__('forms::forms.submissions.resend'))
                ->icon(Heroicon::OutlinedPaperAirplane)
                ->color('gray')
                ->visible(fn (Submission $record) => in_array($record->notifyState(), ['waiting', 'failed'], true))
                ->action(function (Submission $record): void {
                    $sent = app(Notifier::class)->notify($record, force: true);
                    $record->refresh();

                    Notification::make()
                        ->title(__($sent ? 'forms::forms.submissions.resent' : 'forms::forms.submissions.not_resent'))
                        ->status($sent ? 'success' : 'danger')
                        ->send();
                }),
            DeleteAction::make(),
        ];
    }
}
