<?php

namespace Modules\Content\Fields;

use Filament\Forms\Components\Field as FormField;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Repeater;
use Filament\Schemas\Components\Section;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Modules\Content\Field;
use Modules\Content\FieldTypes;
use Modules\Content\Filament\Resources\ContentTypes\ContentTypeResource;
use Modules\Content\Filament\Resources\Entries\EntryResource;
use Modules\Content\TypeSchema;

/**
 * Повторитель: список строк с одинаковыми полями. Повторителя внутри повторителя не бывает.
 * Шаблон получает коллекцию строк, в каждой готовые значения по ключам полей.
 */
class RepeaterField extends FieldType
{
    public const MAX_FIELDS = 30;

    protected const MAX_ROWS = 200;

    /** Постоянный номер строки: по нему находим данные скрытых полей, когда строки поменяли местами. */
    protected const ROW = '_id';

    public function key(): string
    {
        return 'repeater';
    }

    public function label(): string
    {
        return __('content::content.kinds.repeater');
    }

    public function canRepeat(): bool
    {
        return false;
    }

    public function settingsRules(): array
    {
        return ['fields' => ['required', 'array', 'list', 'min:1', 'max:'.self::MAX_FIELDS]];
    }

    public function settingsForm(): array
    {
        return [
            Section::make(__('content::content.settings.row_fields'))
                ->compact()
                ->schema([ContentTypeResource::fieldsRepeater('fields', app(FieldTypes::class)->options(nested: true), nested: true)])
                ->columnSpanFull(),
        ];
    }

    public function cleanSettings(array $settings): array
    {
        return ['fields' => app(TypeSchema::class)->fields($settings['fields'], nested: true)];
    }

    /** @return array<string, Field> */
    public function fields(Field $field, bool $all = false): array
    {
        $fields = [];

        foreach ($field->setting('fields', []) as $data) {
            $nested = Field::fromArray($data);

            if ($all || $nested->isActive()) {
                $fields[$nested->key] = $nested;
            }
        }

        return $fields;
    }

    public function component(string $name, Field $field): FormField
    {
        return Repeater::make($name)
            ->schema([Hidden::make(self::ROW), ...EntryResource::components($this->fields($field))])
            ->defaultItems(0)
            ->maxItems(self::MAX_ROWS)
            ->collapsible()
            ->itemNumbers();
    }

    public function clean(mixed $value, Field $field, mixed $old = null): mixed
    {
        $fields = $this->fields($field);
        $before = array_column(is_array($old) ? $old : [], null, self::ROW);
        $rows = [];

        foreach (array_slice(is_array($value) ? array_values($value) : [], 0, self::MAX_ROWS) as $source) {
            if (! is_array($source)) {
                continue;
            }

            $id = is_string($source[self::ROW] ?? null) && preg_match('/^[a-z0-9]{8,40}$/', $source[self::ROW]) ? $source[self::ROW] : Str::lower(Str::random(12));
            $row = array_diff_key($before[$id] ?? [], $fields);

            foreach ($fields as $key => $nested) {
                $clean = $nested->kind()->clean($source[$key] ?? null, $nested);

                if ($clean !== null) {
                    $row[$key] = $clean;
                }
            }

            // Строку, в которой ничего не заполнили, не храним. Выключенный флажок строку не заполняет.
            if (array_filter(array_diff_key($row, [self::ROW => 1]), fn ($item) => $item !== false)) {
                $rows[] = [self::ROW => $id] + $row;
            }
        }

        return $rows ?: null;
    }

    /** @return Collection<int, array<string, mixed>> */
    public function value(mixed $stored, Field $field): mixed
    {
        $fields = $this->fields($field);

        return collect(is_array($stored) ? $stored : [])->map(fn (array $row) => array_map(
            fn (Field $nested) => $nested->kind()->value($row[$nested->key] ?? null, $nested),
            $fields,
        ))->values();
    }

    public function render(mixed $value, Field $field): string
    {
        $rows = '';

        foreach ($value as $row) {
            $cells = '';

            foreach ($this->fields($field) as $key => $nested) {
                $html = $row[$key] === null ? '' : $nested->kind()->render($row[$key], $nested);
                $cells .= trim($html) === '' ? '' : '<div><dt>'.e($nested->label).'</dt><dd>'.$html.'</dd></div>';
            }

            $rows .= $cells === '' ? '' : '<li><dl>'.$cells.'</dl></li>';
        }

        return $rows === '' ? '' : '<ul class="entry-rows">'.$rows.'</ul>';
    }

    public function searchText(mixed $stored, Field $field): string
    {
        $text = [];

        foreach (is_array($stored) ? $stored : [] as $row) {
            foreach ($this->fields($field) as $key => $nested) {
                $text[] = $nested->kind()->searchText($row[$key] ?? null, $nested);
            }
        }

        return implode("\n", array_filter($text));
    }

    public function mediaIds(mixed $stored, Field $field): array
    {
        $ids = [];

        foreach (is_array($stored) ? $stored : [] as $row) {
            foreach ($this->fields($field) as $key => $nested) {
                array_push($ids, ...$nested->kind()->mediaIds($row[$key] ?? null, $nested));
            }
        }

        return $ids;
    }

    public function canList(): bool
    {
        return false;
    }

    public function isTranslatable(Field $field): bool
    {
        return $this->forTranslation($field)->setting('fields') !== [];
    }

    public function forTranslation(Field $field): Field
    {
        $texts = array_filter($this->fields($field), fn (Field $nested) => $nested->kind()->isTranslatable($nested));

        return Field::fromArray(['settings' => ['fields' => array_values(array_map(fn (Field $nested) => $nested->toArray(), $texts))]] + $field->toArray());
    }

    /** Строки у всех языков общие, переводятся только их тексты. */
    public function translationComponent(string $name, Field $field): FormField
    {
        /** @var Repeater $repeater */
        $repeater = parent::translationComponent($name, $field);

        return $repeater->addable(false)->deletable(false)->reorderable(false);
    }

    public function localize(mixed $stored, mixed $translated, Field $field): mixed
    {
        $texts = array_column(is_array($translated) ? $translated : [], null, self::ROW);

        return is_array($stored) ? array_map(fn (array $row) => ($texts[$row[self::ROW] ?? ''] ?? []) + $row, $stored) : null;
    }

    public function describe(mixed $stored, Field $field): string
    {
        $lines = [];

        foreach (is_array($stored) ? array_values($stored) : [] as $number => $row) {
            foreach ($this->fields($field) as $key => $nested) {
                if (isset($row[$key])) {
                    $lines[] = ($number + 1).'. '.$nested->label.': '.str_replace("\n", ' ', $nested->kind()->describe($row[$key], $nested));
                }
            }
        }

        return implode("\n", $lines);
    }

    public function forApi(mixed $stored, Field $field): mixed
    {
        $fields = $this->fields($field);

        return array_map(
            fn (array $row) => array_map(fn (Field $nested) => $nested->kind()->forApi($row[$nested->key] ?? null, $nested), $fields),
            array_values(array_filter(is_array($stored) ? $stored : [], is_array(...))),
        );
    }
}
