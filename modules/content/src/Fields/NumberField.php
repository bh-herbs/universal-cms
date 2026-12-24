<?php

namespace Modules\Content\Fields;

use Filament\Forms\Components\Field as FormField;
use Filament\Forms\Components\TextInput;
use Modules\Content\Field;

class NumberField extends FieldType
{
    public function key(): string
    {
        return 'number';
    }

    public function label(): string
    {
        return __('content::content.kinds.number');
    }

    public function settingsRules(): array
    {
        return [
            'decimals' => ['nullable', 'integer', 'between:0,6'],
            'min' => ['nullable', 'numeric', 'between:-999999999999,999999999999'],
            'max' => ['nullable', 'numeric', 'between:-999999999999,999999999999'],
            'unit' => ['nullable', 'string', 'max:20'],
        ];
    }

    public function settingsForm(): array
    {
        return [
            TextInput::make('unit')->label(__('content::content.settings.unit'))->helperText(__('content::content.settings.unit_hint'))->maxLength(20),
            TextInput::make('decimals')->label(__('content::content.settings.decimals'))->integer()->minValue(0)->maxValue(6)->placeholder('0'),
            TextInput::make('min')->label(__('content::content.settings.min'))->numeric(),
            TextInput::make('max')->label(__('content::content.settings.max'))->numeric(),
        ];
    }

    public function cleanSettings(array $settings): array
    {
        return array_filter([
            'decimals' => (int) ($settings['decimals'] ?? 0),
            'min' => is_numeric($settings['min'] ?? null) ? $settings['min'] + 0 : null,
            'max' => is_numeric($settings['max'] ?? null) ? $settings['max'] + 0 : null,
            'unit' => trim((string) ($settings['unit'] ?? '')) ?: null,
        ], fn ($value, $name) => $value !== null && ! ($name === 'decimals' && $value === 0), ARRAY_FILTER_USE_BOTH);
    }

    public function component(string $name, Field $field): FormField
    {
        $decimals = (int) $field->setting('decimals', 0);

        return TextInput::make($name)
            ->numeric()
            ->step($decimals ? 1 / 10 ** $decimals : 1)
            ->minValue($field->setting('min') ?? -999999999999)
            ->maxValue($field->setting('max') ?? 999999999999)
            ->suffix($field->setting('unit'));
    }

    public function clean(mixed $value, Field $field, mixed $old = null): mixed
    {
        if (! is_numeric($value) || ! is_finite((float) $value)) {
            return null;
        }

        $decimals = (int) $field->setting('decimals', 0);

        return $decimals ? round((float) $value, $decimals) : (int) round((float) $value);
    }

    public function value(mixed $stored, Field $field): mixed
    {
        return is_numeric($stored) ? $stored + 0 : null;
    }

    public function render(mixed $value, Field $field): string
    {
        // Неразрывный пробел: число не должно переноситься на другую строку посередине.
        $number = number_format((float) $value, (int) $field->setting('decimals', 0), app()->getLocale() === 'en' ? '.' : ',', app()->getLocale() === 'en' ? ',' : "\u{A0}");

        return e($number.($field->setting('unit') ? "\u{A0}".$field->setting('unit') : ''));
    }

    public function indexColumn(): ?string
    {
        return 'v_number';
    }

    public function convertsFrom(): array
    {
        return ['text', 'select'];
    }

    /** "52 000", "52000,5" и "52000.5" понятны. "1,000" может быть и тысячей, и единицей: такое не переводим. */
    public function convertFrom(mixed $stored, Field $from, Field $to): mixed
    {
        $text = (string) preg_replace('/[\s\x{00A0}\x{202F}]+/u', '', $from->kind()->toText($stored, $from));

        if (! preg_match('/^-?\d+(?:[.,]\d+)?$/', $text) || preg_match('/^-?\d{1,3}[.,]\d{3}$/', $text)) {
            return null;
        }

        $number = (float) str_replace(',', '.', $text);
        $clean = $this->clean($number, $to);

        // Округление тоже потеря.
        return abs($clean - $number) < 0.0000001 ? $clean : null;
    }
}
