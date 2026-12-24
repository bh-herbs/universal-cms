<?php

namespace Modules\Content\Fields;

use Filament\Forms\Components\Field as FormField;
use Filament\Forms\Components\TextInput;
use Modules\Content\Field;

class TextField extends FieldType
{
    protected const MAX = 255;

    public function key(): string
    {
        return 'text';
    }

    public function label(): string
    {
        return __('content::content.kinds.text');
    }

    public function component(string $name, Field $field): FormField
    {
        return TextInput::make($name)->maxLength(self::MAX);
    }

    public function clean(mixed $value, Field $field, mixed $old = null): mixed
    {
        $value = parent::clean($value, $field);

        return $value === null ? null : mb_substr($value, 0, self::MAX);
    }

    public function searchText(mixed $stored, Field $field): string
    {
        return is_string($stored) ? $stored : '';
    }

    public function indexColumn(): ?string
    {
        return 'v_string';
    }

    public function convertsFrom(): array
    {
        return ['textarea', 'number', 'date', 'select'];
    }

    public function convertFrom(mixed $stored, Field $from, Field $to): mixed
    {
        $text = trim((string) preg_replace('/\s+/u', ' ', $from->kind()->toText($stored, $from)));

        // Обрезать молча нельзя.
        return $text === '' || mb_strlen($text) > self::MAX ? null : $text;
    }

    public function isTranslatable(Field $field): bool
    {
        return true;
    }
}
