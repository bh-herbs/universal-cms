<?php

namespace Modules\Content\Fields;

use Filament\Forms\Components\Field as FormField;
use Filament\Schemas\Components\Component;
use Modules\Content\Field;

/**
 * Вид поля. Модуль добавляет свой так:
 *
 *   $hooks->addFilter('content-types.fields', fn (array $types) => [...$types, new ColorField]);
 */
abstract class FieldType
{
    /** Короткий ключ, который хранится в описании типа: "text". */
    abstract public function key(): string;

    abstract public function label(): string;

    /** Поле формы в админке. */
    abstract public function component(string $name, Field $field): FormField;

    /**
     * Правила Laravel для настроек поля. Настройки, которых здесь нет, запрещены.
     *
     * @return array<string, mixed>
     */
    public function settingsRules(): array
    {
        return [];
    }

    /**
     * Поля формы для этих настроек.
     *
     * @return array<int, Component>
     */
    public function settingsForm(): array
    {
        return [];
    }

    /**
     * Приводит проверенные настройки к виду, в котором они хранятся.
     *
     * @param  array<string, mixed>  $settings
     * @return array<string, mixed>
     */
    public function cleanSettings(array $settings): array
    {
        return array_filter($settings, fn ($value) => $value !== null && $value !== '' && $value !== false);
    }

    /**
     * Значение из формы в виде для хранения. Пустое значение: null.
     * $old — то, что лежит в записи сейчас.
     */
    public function clean(mixed $value, Field $field, mixed $old = null): mixed
    {
        $value = is_scalar($value) ? trim((string) $value) : '';

        return $value === '' ? null : $value;
    }

    /** Значение для шаблона: дата, файл, число. */
    public function value(mixed $stored, Field $field): mixed
    {
        return $stored;
    }

    /** Готовый HTML для запасного шаблона. Всё, кроме самого HTML-поля, экранируется. */
    public function render(mixed $value, Field $field): string
    {
        return is_scalar($value) ? e((string) $value) : '';
    }

    /** Обычный текст для поиска по сайту. */
    public function searchText(mixed $stored, Field $field): string
    {
        return '';
    }

    /** Столбец индекса, если по полю можно фильтровать: v_string, v_number или v_date. */
    public function indexColumn(): ?string
    {
        return null;
    }

    /**
     * Значения для индекса. Обычно одно, у множественной связи несколько.
     *
     * @return array<int, string|int|float>
     */
    public function indexValues(mixed $stored, Field $field): array
    {
        return is_scalar($stored) ? [$stored] : [];
    }

    /** Индекс нужен и без галочки "Использовать в фильтрах". */
    public function isAlwaysIndexed(): bool
    {
        return false;
    }

    /** Можно ли поставить поле внутрь повторителя. */
    public function canRepeat(): bool
    {
        return true;
    }

    /**
     * Файлы медиатеки, на которые ссылается поле: список записей загружает их одним запросом.
     *
     * @return array<int, int>
     */
    public function mediaIds(mixed $stored, Field $field): array
    {
        return [];
    }

    /**
     * Из каких видов поле можно сделать, не теряя данных: ключи видов.
     *
     * @return array<int, string>
     */
    public function convertsFrom(): array
    {
        return [];
    }

    /** Значение другого вида в виде этого поля. Перевести нельзя: null, прежнее значение останется в скрытом поле. */
    public function convertFrom(mixed $stored, Field $from, Field $to): mixed
    {
        return $this->clean($from->kind()->toText($stored, $from), $to);
    }

    /** Значение обычным текстом: из него получаются значения других видов. */
    public function toText(mixed $stored, Field $field): string
    {
        return is_scalar($stored) ? (string) $stored : '';
    }

    /** Значение пишут отдельно на каждом языке. Числа, картинки и связи у всех языков общие. */
    public function isTranslatable(Field $field): bool
    {
        return false;
    }

    /** Поле для формы перевода и для очистки перевода: у повторителя в нём только тексты. */
    public function forTranslation(Field $field): Field
    {
        return $field;
    }

    /** Поле формы перевода. */
    public function translationComponent(string $name, Field $field): FormField
    {
        return $this->component($name, $this->forTranslation($field));
    }

    /** Значение на другом языке: как хранится в записи и что записано в переводе. */
    public function localize(mixed $stored, mixed $translated, Field $field): mixed
    {
        return $translated;
    }

    /** Помещается ли значение в карточку списка: одна строка или картинка. */
    public function canList(): bool
    {
        return true;
    }

    /** Значение обычным текстом для сравнения версий: каждая часть на своей строке. */
    public function describe(mixed $stored, Field $field): string
    {
        return $this->toText($stored, $field);
    }

    /** Значение для REST API: только то, что можно записать в JSON. Своему виду поля со сложным значением нужен свой метод. */
    public function forApi(mixed $stored, Field $field): mixed
    {
        $value = $this->value($stored, $field);

        return is_scalar($value) ? $value : null;
    }
}
