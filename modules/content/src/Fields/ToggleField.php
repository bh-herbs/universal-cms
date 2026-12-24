<?php

namespace Modules\Content\Fields;

use Filament\Forms\Components\Field as FormField;
use Filament\Forms\Components\Toggle;
use Modules\Content\Field;

class ToggleField extends FieldType
{
    public function key(): string
    {
        return 'toggle';
    }

    public function label(): string
    {
        return __('content::content.kinds.toggle');
    }

    public function component(string $name, Field $field): FormField
    {
        return Toggle::make($name);
    }

    /** Выключенный флажок это тоже ответ, поэтому null здесь не бывает. */
    public function clean(mixed $value, Field $field, mixed $old = null): mixed
    {
        return filter_var($value, FILTER_VALIDATE_BOOLEAN);
    }

    public function value(mixed $stored, Field $field): mixed
    {
        return (bool) $stored;
    }

    public function render(mixed $value, Field $field): string
    {
        return e(__($value ? 'content::content.yes' : 'content::content.no'));
    }

    public function indexColumn(): ?string
    {
        return 'v_number';
    }

    public function indexValues(mixed $stored, Field $field): array
    {
        return [(int) (bool) $stored];
    }

    public function describe(mixed $stored, Field $field): string
    {
        return __('content::content.'.($stored ? 'yes' : 'no'));
    }
}
