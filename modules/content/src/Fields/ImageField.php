<?php

namespace Modules\Content\Fields;

use App\Models\Media;
use Filament\Forms\Components\Field as FormField;
use Modules\Content\Field;

/** Одна картинка из медиатеки. */
class ImageField extends ImagesField
{
    public function key(): string
    {
        return 'image';
    }

    public function label(): string
    {
        return __('content::content.kinds.image');
    }

    public function component(string $name, Field $field): FormField
    {
        return $this->picker($name, multiple: false);
    }

    public function clean(mixed $value, Field $field, mixed $old = null): mixed
    {
        return self::ids($value)[0] ?? null;
    }

    /** @return Media|null */
    public function value(mixed $stored, Field $field): mixed
    {
        return parent::value($stored, $field)->first();
    }

    public function convertsFrom(): array
    {
        return ['images'];
    }

    /** Из галереи с несколькими картинками одну не выбираем. */
    public function convertFrom(mixed $stored, Field $from, Field $to): mixed
    {
        return count(self::ids($stored)) === 1 ? $this->clean($stored, $to) : null;
    }

    public function canList(): bool
    {
        return true;
    }

    public function forApi(mixed $stored, Field $field): mixed
    {
        return parent::forApi($stored, $field)[0] ?? null;
    }
}
