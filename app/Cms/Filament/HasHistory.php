<?php

namespace App\Cms\Filament;

use Filament\Actions\Action;
use Filament\Support\Icons\Heroicon;

/** Кнопка "История" на странице записи или перевода. */
trait HasHistory
{
    /** @return array<int, Action> */
    protected function historyActions(string $locale = ''): array
    {
        return [
            Action::make('history')
                ->label(__('revisions.history'))
                ->icon(Heroicon::OutlinedClock)
                ->color('gray')
                ->url(fn () => static::getResource()::getUrl('history', array_filter(['record' => $this->getRecord(), 'locale' => $locale])))
                ->visible(fn () => $this->getRecord()->versions($locale)->exists()),
        ];
    }
}
