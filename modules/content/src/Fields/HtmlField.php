<?php

namespace Modules\Content\Fields;

use App\Cms\Content\HtmlCleaner;
use App\Cms\Content\SearchQuery;
use App\Cms\Content\TextDiff;
use Filament\Forms\Components\Field as FormField;
use Filament\Forms\Components\RichEditor;
use Illuminate\Support\HtmlString;
use Modules\Content\Field;

/**
 * Текст из редактора. Проходит ту же очистку, что страницы и записи блога, и при записи, и при чтении:
 * чтение защищает от данных, которые попали в базу в обход админки.
 */
class HtmlField extends FieldType
{
    public function key(): string
    {
        return 'html';
    }

    public function label(): string
    {
        return __('content::content.kinds.html');
    }

    public function component(string $name, Field $field): FormField
    {
        return RichEditor::make($name)
            ->fileAttachmentsDisk('uploads')
            ->fileAttachmentsDirectory('content')
            ->fileAttachmentsVisibility('public');
    }

    public function clean(mixed $value, Field $field, mixed $old = null): mixed
    {
        $html = is_string($value) ? app(HtmlCleaner::class)->clean($value) : '';

        return trim(SearchQuery::plain($html)) === '' && ! preg_match('/<(img|iframe|video|hr)\b/i', $html) ? null : $html;
    }

    /** Уже чистый HTML: в шаблоне темы его выводит обычное {{ $entry->field('body') }}. */
    public function value(mixed $stored, Field $field): mixed
    {
        return is_string($stored) ? new HtmlString((string) cms_filter('content.html', app(HtmlCleaner::class)->clean($stored), null)) : null;
    }

    public function render(mixed $value, Field $field): string
    {
        return $value instanceof HtmlString ? '<div class="prose">'.$value->toHtml().'</div>' : '';
    }

    public function searchText(mixed $stored, Field $field): string
    {
        return is_string($stored) ? SearchQuery::plain($stored) : '';
    }

    public function convertsFrom(): array
    {
        return ['text', 'textarea'];
    }

    public function convertFrom(mixed $stored, Field $from, Field $to): mixed
    {
        $paragraphs = preg_split('/\R{2,}/u', trim($from->kind()->toText($stored, $from))) ?: [];

        return $this->clean(implode('', array_map(fn (string $text) => '<p>'.nl2br(e($text)).'</p>', $paragraphs)), $to);
    }

    public function canList(): bool
    {
        return false;
    }

    public function isTranslatable(Field $field): bool
    {
        return true;
    }

    public function describe(mixed $stored, Field $field): string
    {
        return is_string($stored) ? TextDiff::fromHtml($stored) : '';
    }

    /** Без вставок модулей: форма из текста вне сайта всё равно не работает. */
    public function forApi(mixed $stored, Field $field): mixed
    {
        return is_string($stored) ? app(HtmlCleaner::class)->clean($stored) : null;
    }
}
