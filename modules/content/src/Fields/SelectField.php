<?php

namespace Modules\Content\Fields;

use Filament\Forms\Components\Field as FormField;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Illuminate\Support\Str;
use Modules\Content\Field;

/**
 * Список вариантов. Хранится ключ варианта, поэтому подпись можно исправить, не трогая записи.
 * Шаблон получает подпись.
 */
class SelectField extends FieldType
{
    public const MAX_OPTIONS = 200;

    public function key(): string
    {
        return 'select';
    }

    public function label(): string
    {
        return __('content::content.kinds.select');
    }

    public function settingsRules(): array
    {
        return [
            'options' => ['required', 'array', 'list', 'min:1', 'max:'.self::MAX_OPTIONS],
            'options.*' => ['array:value,label'],
            'options.*.label' => ['required', 'string', 'max:255'],
            'options.*.value' => ['nullable', 'string', 'max:100', 'regex:/^[a-z0-9]+(?:[-_][a-z0-9]+)*$/', 'distinct'],
        ];
    }

    public function settingsForm(): array
    {
        return [
            Repeater::make('options')
                ->label(__('content::content.settings.options'))
                ->schema([
                    TextInput::make('label')->label(__('content::content.settings.option'))->required()->maxLength(255),
                    TextInput::make('value')->label(__('content::content.settings.option_value'))
                        ->helperText(__('content::content.settings.option_value_hint'))
                        ->maxLength(100)
                        ->regex('/^[a-z0-9]+(?:[-_][a-z0-9]+)*$/')
                        ->distinct(),
                ])
                ->columns(2)
                ->minItems(1)
                ->maxItems(self::MAX_OPTIONS)
                ->defaultItems(1)
                ->columnSpanFull(),
        ];
    }

    public function cleanSettings(array $settings): array
    {
        $used = array_filter(array_column($settings['options'], 'value'));
        $options = [];

        foreach ($settings['options'] as $option) {
            $value = $option['value'] ?? null;

            if (! $value) {
                $base = mb_substr(Str::slug($option['label']), 0, 90) ?: 'option';

                for ($value = $base, $n = 2; in_array($value, $used, true); $n++) {
                    $value = $base.'-'.$n;
                }

                $used[] = $value;
            }

            $options[] = ['value' => $value, 'label' => trim($option['label'])];
        }

        return ['options' => $options];
    }

    /** @return array<string, string> ключ => подпись */
    public function choices(Field $field): array
    {
        return array_column($field->setting('options', []), 'label', 'value');
    }

    public function component(string $name, Field $field): FormField
    {
        return Select::make($name)->options($this->choices($field))->searchable(count($this->choices($field)) > 10);
    }

    /** Есть ли такой вариант, проверяет форма. Здесь не проверяем: иначе пропал бы выбор, который владелец убрал из списка. */
    public function clean(mixed $value, Field $field, mixed $old = null): mixed
    {
        return is_scalar($value) && preg_match('/^[a-z0-9_-]{1,100}$/', (string) $value) ? (string) $value : null;
    }

    /** Если вариант убрали из списка, показывать нечего: сам ключ остаётся в базе. */
    public function value(mixed $stored, Field $field): mixed
    {
        return is_scalar($stored) ? $this->choices($field)[(string) $stored] ?? null : null;
    }

    public function searchText(mixed $stored, Field $field): string
    {
        return (string) $this->value($stored, $field);
    }

    public function indexColumn(): ?string
    {
        return 'v_string';
    }

    public function convertsFrom(): array
    {
        return ['text', 'number'];
    }

    public function convertFrom(mixed $stored, Field $from, Field $to): mixed
    {
        $text = mb_strtolower(trim($from->kind()->toText($stored, $from)));

        foreach ($this->choices($to) as $value => $label) {
            if ($text === mb_strtolower($label) || $text === (string) $value) {
                return (string) $value;
            }
        }

        return null;
    }

    public function toText(mixed $stored, Field $field): string
    {
        return is_scalar($stored) ? $this->choices($field)[(string) $stored] ?? (string) $stored : '';
    }

    public function forApi(mixed $stored, Field $field): mixed
    {
        $label = $this->value($stored, $field);

        return $label === null ? null : ['value' => $stored, 'label' => $label];
    }
}
