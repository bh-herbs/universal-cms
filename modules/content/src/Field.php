<?php

namespace Modules\Content;

use Modules\Content\Fields\FieldType;

/**
 * Поле типа контента, как его описал владелец. Ключ после создания не меняется: на него опираются шаблоны тем.
 */
final class Field
{
    /** @param  array<string, mixed>  $settings  настройки, свои у каждого вида поля */
    public function __construct(
        public readonly string $key,
        public readonly string $type,
        public readonly string $label,
        public readonly ?string $hint = null,
        public readonly bool $required = false,
        public readonly array $settings = [],
        public readonly bool $filter = false,
        public readonly bool $list = false,
        public readonly bool $removed = false,
    ) {}

    /** @param  array<string, mixed>  $data  поле, которое уже прошло проверку TypeSchema */
    public static function fromArray(array $data): self
    {
        return new self(
            (string) $data['key'],
            (string) $data['type'],
            (string) $data['label'],
            ($data['hint'] ?? null) ?: null,
            (bool) ($data['required'] ?? false),
            (array) ($data['settings'] ?? []),
            (bool) ($data['filter'] ?? false),
            (bool) ($data['list'] ?? false),
            (bool) ($data['removed'] ?? false),
        );
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return array_filter([
            'key' => $this->key,
            'type' => $this->type,
            'label' => $this->label,
            'hint' => $this->hint,
            'required' => $this->required,
            'settings' => $this->settings,
            'filter' => $this->filter,
            'list' => $this->list,
            'removed' => $this->removed,
        ], fn ($value) => $value !== null && $value !== false && $value !== []);
    }

    /** Вид поля или null, если его добавлял модуль, который сейчас выключен. */
    public function kind(): ?FieldType
    {
        return app(FieldTypes::class)->find($this->type);
    }

    /** Поле показываем и сохраняем. Данные остальных полей не трогаем, пока их не очистят. */
    public function isActive(): bool
    {
        return ! $this->removed && $this->kind() !== null;
    }

    /** По полю можно фильтровать и сортировать. */
    public function isIndexed(): bool
    {
        $kind = $this->kind();

        return $kind !== null && $kind->indexColumn() !== null && ($this->filter || $kind->isAlwaysIndexed());
    }

    public function setting(string $name, mixed $default = null): mixed
    {
        return $this->settings[$name] ?? $default;
    }
}
