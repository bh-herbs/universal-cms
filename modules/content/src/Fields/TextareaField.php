<?php

namespace Modules\Content\Fields;

use Filament\Forms\Components\Field as FormField;
use Filament\Forms\Components\Textarea;
use Modules\Content\Field;

class TextareaField extends FieldType
{
    protected const MAX = 20000;

    public function key(): string
    {
        return 'textarea';
    }

    public function label(): string
    {
        return __('content::content.kinds.textarea');
    }

    public function component(string $name, Field $field): FormField
    {
        return Textarea::make($name)->rows(4)->maxLength(self::MAX);
    }

    public function clean(mixed $value, Field $field, mixed $old = null): mixed
    {
        $value = parent::clean($value, $field);

        return $value === null ? null : mb_substr($value, 0, self::MAX);
    }

    public function render(mixed $value, Field $field): string
    {
        return nl2br(e((string) $value));
    }

    public function searchText(mixed $stored, Field $field): string
    {
        return is_string($stored) ? $stored : '';
    }

    public function convertsFrom(): array
    {
        return ['text', 'number', 'date', 'select'];
    }

    public function canList(): bool
    {
        return false;
    }

    public function isTranslatable(Field $field): bool
    {
        return true;
    }
}
