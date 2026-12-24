<?php

namespace Modules\Content\Filament\Resources\ContentTypes\Pages;

use Illuminate\Support\Arr;
use Illuminate\Validation\ValidationException;
use Modules\Content\FieldTypes;
use Modules\Content\InvalidSchema;
use Modules\Content\TypeSchema;

/** Форма типа проходит ту же проверку, что и импорт. */
trait ChecksSchema
{
    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function checkSchema(array $data): array
    {
        $data['fields'] = $this->fieldsFromForm($data['fields'] ?? []);

        try {
            return app(TypeSchema::class)->check($data);
        } catch (InvalidSchema $e) {
            throw ValidationException::withMessages(['data.fields' => $e->getMessage()]);
        }
    }

    /**
     * Настройки вида поля из формы: лишнее, что осталось от прежнего вида, отбрасываем.
     *
     * @return array<string, mixed>
     */
    protected function settingsFromForm(?string $kind, mixed $settings): array
    {
        return $this->fieldsFromForm([['type' => $kind, 'settings' => $settings]])[0]['settings'];
    }

    /**
     * От прежнего вида поля в форме могли остаться чужие настройки: берём только свои.
     *
     * @param  array<int|string, array<string, mixed>>  $fields
     * @return array<int, array<string, mixed>>
     */
    protected function fieldsFromForm(array $fields): array
    {
        return array_values(array_map(function (array $field): array {
            $kind = app(FieldTypes::class)->find((string) ($field['type'] ?? ''));
            $settings = Arr::only((array) ($field['settings'] ?? []), array_map(fn (string $key) => explode('.', $key)[0], array_keys($kind?->settingsRules() ?? [])));

            if (is_array($settings['fields'] ?? null)) {
                $settings['fields'] = $this->fieldsFromForm($settings['fields']);
            }

            return ['settings' => $settings] + Arr::only($field, ['key', 'type', 'label', 'hint', 'required', 'filter', 'list']);
        }, $fields));
    }

    /**
     * Скрытые поля в форме не показываем, и внутри повторителя тоже.
     *
     * @param  array<int, array<string, mixed>>  $fields
     * @return array<int, array<string, mixed>>
     */
    protected function fieldsForForm(array $fields): array
    {
        $fields = array_values(array_filter($fields, fn (array $field) => empty($field['removed'])));

        foreach ($fields as $index => $field) {
            if (is_array($field['settings']['fields'] ?? null)) {
                $fields[$index]['settings']['fields'] = $this->fieldsForForm($field['settings']['fields']);
            }
        }

        return $fields;
    }
}
