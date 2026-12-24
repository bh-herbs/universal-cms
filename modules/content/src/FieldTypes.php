<?php

namespace Modules\Content;

use App\Cms\Hooks;
use InvalidArgumentException;
use Modules\Content\Fields\DateField;
use Modules\Content\Fields\FieldType;
use Modules\Content\Fields\HtmlField;
use Modules\Content\Fields\ImageField;
use Modules\Content\Fields\ImagesField;
use Modules\Content\Fields\NumberField;
use Modules\Content\Fields\RelationField;
use Modules\Content\Fields\RepeaterField;
use Modules\Content\Fields\SelectField;
use Modules\Content\Fields\TextareaField;
use Modules\Content\Fields\TextField;
use Modules\Content\Fields\ToggleField;

/**
 * Реестр видов полей. Виды добавляет только код: ядро модуля и другие модули через фильтр "content-types.fields".
 * В базе и в JSON хранится короткий ключ ("text"), имена классов оттуда не берутся никогда.
 */
class FieldTypes
{
    protected const BUILT_IN = [
        TextField::class, TextareaField::class, HtmlField::class, NumberField::class, DateField::class, ToggleField::class, SelectField::class,
        ImageField::class, ImagesField::class, RelationField::class, RepeaterField::class,
    ];

    /** @var array<string, FieldType>|null */
    protected ?array $types = null;

    public function __construct(protected Hooks $hooks) {}

    /** @return array<string, FieldType> ключ => вид поля */
    public function all(): array
    {
        if ($this->types !== null) {
            return $this->types;
        }

        $this->types = [];

        foreach ($this->hooks->filter('content-types.fields', array_map(fn (string $class) => new $class, self::BUILT_IN)) as $type) {
            if (! $type instanceof FieldType) {
                throw new InvalidArgumentException('content-types.fields: expected '.FieldType::class);
            }

            $this->types[$type->key()] = $type;
        }

        return $this->types;
    }

    public function find(string $key): ?FieldType
    {
        return $this->all()[$key] ?? null;
    }

    /** @return array<string, string> ключ => название, для выбора в админке */
    public function options(bool $nested = false): array
    {
        return array_map(fn (FieldType $type) => $type->label(), array_filter($this->all(), fn (FieldType $type) => ! $nested || $type->canRepeat()));
    }
}
