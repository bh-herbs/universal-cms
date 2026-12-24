<?php

namespace Modules\Content\Fields;

use Carbon\CarbonInterface;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Field as FormField;
use Filament\Forms\Components\Toggle;
use Illuminate\Support\Carbon;
use Modules\Content\Field;
use Throwable;

class DateField extends FieldType
{
    public function key(): string
    {
        return 'date';
    }

    public function label(): string
    {
        return __('content::content.kinds.date');
    }

    public function settingsRules(): array
    {
        return ['time' => ['nullable', 'boolean']];
    }

    public function settingsForm(): array
    {
        return [Toggle::make('time')->label(__('content::content.settings.time'))];
    }

    public function cleanSettings(array $settings): array
    {
        return filter_var($settings['time'] ?? false, FILTER_VALIDATE_BOOLEAN) ? ['time' => true] : [];
    }

    public function component(string $name, Field $field): FormField
    {
        // Это время события, а не момент: "в 18:00" остаётся таким при любом часовом поясе сайта.
        return $field->setting('time') ? DateTimePicker::make($name)->seconds(false)->timezone(config('app.timezone')) : DatePicker::make($name);
    }

    public function clean(mixed $value, Field $field, mixed $old = null): mixed
    {
        return $this->parse($value)?->format($field->setting('time') ? 'Y-m-d H:i:s' : 'Y-m-d');
    }

    public function value(mixed $stored, Field $field): mixed
    {
        return $this->parse($stored);
    }

    public function render(mixed $value, Field $field): string
    {
        return $value instanceof CarbonInterface
            ? e($value->translatedFormat(__('content::content.formats.'.($field->setting('time') ? 'datetime' : 'date'))))
            : '';
    }

    protected function parse(mixed $value): ?Carbon
    {
        try {
            return is_string($value) && preg_match('/^\d{4}-\d{2}-\d{2}/', $value) ? Carbon::parse($value) : null;
        } catch (Throwable) {
            return null;
        }
    }

    public function indexColumn(): ?string
    {
        return 'v_date';
    }

    public function convertsFrom(): array
    {
        return ['text'];
    }

    public function convertFrom(mixed $stored, Field $from, Field $to): mixed
    {
        $text = trim($from->kind()->toText($stored, $from));

        foreach (['Y-m-d', 'd.m.Y', 'd/m/Y', 'Y-m-d H:i', 'd.m.Y H:i', 'd/m/Y H:i'] as $format) {
            $date = rescue(fn () => Carbon::createFromFormat('!'.$format, $text), report: false);

            // 31.02 превратилось бы в 3 марта, поэтому сверяем с исходным текстом.
            if ($date && $date->format($format) === $text && ($to->setting('time') || $date->format('H:i') === '00:00')) {
                return $this->clean($date->format('Y-m-d H:i:s'), $to);
            }
        }

        return null;
    }

    public function toText(mixed $stored, Field $field): string
    {
        return (string) $this->parse($stored)?->format($field->setting('time') ? 'd.m.Y H:i' : 'd.m.Y');
    }

    public function forApi(mixed $stored, Field $field): mixed
    {
        return $this->parse($stored)?->format($field->setting('time') ? 'Y-m-d\TH:i:s' : 'Y-m-d');
    }
}
