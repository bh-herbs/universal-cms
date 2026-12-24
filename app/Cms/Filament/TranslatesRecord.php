<?php

namespace App\Cms\Filament;

use App\Cms\Content\Translatable;
use App\Cms\Locales;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Model;

/**
 * Кнопка "Переводы" на странице записи в админке. У сайта с одним языком её нет.
 * Ресурсу нужны страница 'translate' (TranslatePage) и метод translationForm().
 */
trait TranslatesRecord
{
    /** @return array<int, ActionGroup> */
    protected function translationActions(): array
    {
        /** @var Model&Translatable $record */
        $record = $this->getRecord();
        $languages = app(Locales::class)->translations();

        if (! $languages) {
            return [];
        }

        return [
            ActionGroup::make(array_map(fn (string $locale, string $name) => Action::make('translate_'.$locale)
                ->label($name.': '.__('languages.states.'.($record->translation($locale)->status ?? 'none')))
                ->icon($record->translation($locale)?->isPublished() ? Heroicon::OutlinedCheckCircle : Heroicon::OutlinedPencilSquare)
                ->url(static::getResource()::getUrl('translate', ['record' => $record, 'locale' => $locale])), array_keys($languages), $languages))
                ->label(__('languages.translations'))
                ->icon(Heroicon::OutlinedLanguage)
                ->color('gray')
                ->button(),
        ];
    }
}
