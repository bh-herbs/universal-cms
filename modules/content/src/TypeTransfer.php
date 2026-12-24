<?php

namespace Modules\Content;

use Illuminate\Support\Arr;
use JsonException;
use Modules\Content\Fields\RelationField;
use Modules\Content\Models\ContentType;

/**
 * Перенос типов между сайтами в файле JSON. Записи в файл не попадают, только описание.
 * Файл проходит ту же проверку TypeSchema, что и форма: виды полей берутся из реестра по ключу, неизвестные настройки запрещены.
 */
class TypeTransfer
{
    public const FORMAT = 'universal-cms/content-type';

    public const VERSION = 1;

    public const MAX_BYTES = 256 * 1024;

    /** Самое глубокое место: тип → поля → поле → настройки → поля строки → поле → настройки → варианты → вариант. */
    protected const DEPTH = 10;

    public function __construct(protected TypeSchema $schema, protected RelationTargets $targets) {}

    public function export(ContentType $type): string
    {
        return json_encode([
            'format' => self::FORMAT,
            'version' => self::VERSION,
            ...Arr::only($type->attributesToArray(), ['key', 'slug', 'title', 'singular', 'icon', 'has_archive', 'per_page', 'home_count']),
            'fields' => $this->visible($type->fields),
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR)."\n";
    }

    /** @return array<string, mixed> проверенное описание типа */
    public function read(string $json): array
    {
        if (strlen($json) > self::MAX_BYTES) {
            throw new InvalidSchema(__('content::content.import.too_big', ['size' => self::MAX_BYTES / 1024]));
        }

        try {
            $data = json_decode($json, true, self::DEPTH, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            throw new InvalidSchema(__('content::content.import.not_json'));
        }

        if (! is_array($data) || ($data['format'] ?? null) !== self::FORMAT) {
            throw new InvalidSchema(__('content::content.import.not_type'));
        }

        if (($data['version'] ?? null) !== self::VERSION) {
            throw new InvalidSchema(__('content::content.import.version'));
        }

        $data = $this->schema->check(Arr::except($data, ['format', 'version']));
        // Отдавать ли записи через API, решают на этом сайте, а не в чужом файле.
        unset($data['in_api']);

        // Скрытое поле в файле только запутает: у нового сайта нет данных, которые оно прячет.
        $data['fields'] = $this->visible($data['fields']);

        return $data;
    }

    /**
     * Что изменится на сайте. Ничего не сохраняет.
     *
     * @param  array<string, mixed>  $data  результат read()
     * @return array{type: ContentType|null, lines: array<int, string>, values: array<string, mixed>}
     */
    public function plan(array $data): array
    {
        $type = ContentType::query()->where('key', $data['key'])->first();
        $lines = [];

        if (! $type) {
            if (ContentType::query()->where('slug', $data['slug'])->exists() || $this->schema->addressTaken($data['slug'])) {
                throw new InvalidSchema(__('content::content.import.address', ['address' => '/'.$data['slug']]));
            }

            $lines[] = __('content::content.import.new', ['title' => $data['title'], 'address' => '/'.$data['slug']]);
            $values = $data;
        } else {
            $lines[] = __('content::content.import.existing', ['title' => $type->title, 'address' => '/'.$type->slug]);
            // Адрес оставляем прежний: на него уже ведут ссылки.
            $values = Arr::except($data, ['key', 'slug', 'fields']);

            foreach (['title' => 'types.name', 'singular' => 'types.singular', 'icon' => 'types.icon', 'per_page' => 'types.per_page', 'home_count' => 'types.home_count', 'has_archive' => 'types.has_archive'] as $name => $label) {
                if ($type->{$name} !== $values[$name]) {
                    $lines[] = __('content::content.import.changed', ['name' => __('content::content.'.$label)]);
                }
            }

            $values['fields'] = $this->merge($type->fields, $data['fields']);
        }

        $old = array_column($type->fields ?? [], null, 'key');

        foreach ($data['fields'] as $field) {
            $before = $old[$field['key']] ?? null;
            $after = array_column($values['fields'], null, 'key')[$field['key']];

            if ($before === null) {
                $lines[] = __('content::content.import.field_new', ['field' => $field['label'], 'kind' => app(FieldTypes::class)->find($field['type'])->label()]);
            } elseif (! empty($before['removed'])) {
                $lines[] = __('content::content.import.field_back', ['field' => $field['label']]);
            } elseif ($before != $after) {
                $lines[] = __('content::content.import.field_changed', ['field' => $field['label']]);
            }

            if ($target = $this->missingTarget($field)) {
                $lines[] = __('content::content.import.no_target', ['field' => $field['label'], 'target' => $target]);
            }
        }

        $own = array_filter(array_diff_key($old, array_column($data['fields'], null, 'key')), fn (array $field) => empty($field['removed']));

        if ($own) {
            $lines[] = __('content::content.import.own', ['fields' => implode(', ', array_column($own, 'label'))]);
        }

        return ['type' => $type, 'lines' => $lines, 'values' => $values];
    }

    /** @param  array<string, mixed>  $data  результат read() */
    public function apply(array $data): ContentType
    {
        $plan = $this->plan($data);
        $type = $plan['type'] ?? new ContentType;
        $type->fill($plan['values'])->save();

        return $type;
    }

    /**
     * Накладывает поля из файла на поля сайта. Полей, которых нет в файле, это не касается.
     *
     * @param  array<int, array<string, mixed>>  $old
     * @param  array<int, array<string, mixed>>  $new
     * @return array<int, array<string, mixed>>
     */
    public function merge(array $old, array $new, bool $onlyAdd = false): array
    {
        $result = array_column($old, null, 'key');

        foreach ($new as $field) {
            $before = $result[$field['key']] ?? null;

            if ($before === null) {
                $result[$field['key']] = $field;

                continue;
            }

            if ($before['type'] !== $field['type']) {
                throw new InvalidSchema(__('content::content.errors.kind_changed', ['field' => $before['label'], 'key' => $field['key']]));
            }

            // onlyAdd: владелец мог переименовать или скрыть поле модуля. Новая версия модуля этого не отменяет.
            $merged = $onlyAdd ? $before : $field;

            if (isset($field['settings']['fields'])) {
                $merged['settings']['fields'] = $this->merge($before['settings']['fields'] ?? [], $field['settings']['fields'], $onlyAdd);
            }

            if (isset($field['settings']['options'])) {
                // Варианты, которые есть только на сайте, могли уже выбрать в записях.
                $merged['settings']['options'] = array_values(
                    array_column($merged['settings']['options'], null, 'value')
                    + array_column($before['settings']['options'] ?? [], null, 'value')
                    + array_column($field['settings']['options'], null, 'value')
                );
            }

            $result[$field['key']] = $merged;
        }

        return array_values($result);
    }

    /** @param  array<string, mixed>  $field */
    protected function missingTarget(array $field): ?string
    {
        $target = app(FieldTypes::class)->find($field['type']) instanceof RelationField ? (string) $field['settings']['target'] : null;

        return $target === null || $this->targets->all($target) ? null : $target;
    }

    /**
     * @param  array<int, array<string, mixed>>  $fields
     * @return array<int, array<string, mixed>>
     */
    protected function visible(array $fields): array
    {
        $fields = array_values(array_filter($fields, fn (array $field) => empty($field['removed'])));

        foreach ($fields as $index => $field) {
            if (isset($field['settings']['fields'])) {
                $fields[$index]['settings']['fields'] = $this->visible($field['settings']['fields']);
            }
        }

        return $fields;
    }
}
