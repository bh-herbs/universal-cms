<?php

namespace Modules\Content\Models;

use App\Cms\Content\Translatable;
use App\Cms\Modules\ModuleManager;
use App\Models\Translation;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Arr;
use Modules\Content\Field;
use Modules\Content\InvalidSchema;
use Modules\Content\SchemaTask;
use Modules\Content\Types;

class ContentType extends Model
{
    use Translatable;

    protected $fillable = ['key', 'slug', 'title', 'singular', 'icon', 'has_archive', 'per_page', 'home_count', 'in_api', 'fields'];

    /** @var array<string, Field>|null */
    protected ?array $fieldObjects = null;

    /** Описание, из которого сделаны объекты: после refresh() или update() оно другое. */
    protected ?string $fieldSource = null;

    protected function casts(): array
    {
        return ['has_archive' => 'boolean', 'in_api' => 'boolean', 'per_page' => 'integer', 'home_count' => 'integer', 'fields' => 'array', 'schema_version' => 'integer', 'task' => 'array'];
    }

    protected static function booted(): void
    {
        static::updating(function (ContentType $type) {
            // На ключ опираются записи, права и шаблоны тем.
            $type->key = $type->getOriginal('key');

            if ($type->isDirty('fields')) {
                app(SchemaTask::class)->ensureFree($type);
                $type->fields = self::keepMissing($type->fields, (array) $type->getOriginal('fields'));
                $type->schema_version++;
            }
        });

        static::deleting(function (ContentType $type) {
            if ($problem = $type->deletionProblem()) {
                throw new InvalidSchema($problem);
            }
        });

        static::saved(function (ContentType $type) {
            app(Types::class)->flush();

            if ($type->wasChanged('fields') && self::signature($type->fields) !== self::signature((array) json_decode((string) $type->getPrevious()['fields'], true))) {
                $type->syncOriginal();
                app(SchemaTask::class)->start($type, 'reindex');
            }
        });
        static::deleted(fn () => app(Types::class)->flush());
    }

    public function translatable(): array
    {
        return ['title', 'singular', 'texts'];
    }

    /**
     * Подписи, которые видят посетители: у полей, вариантов списка и единиц измерения.
     *
     * @return array<string, string> путь => текст, например "price", "price-unit", "city-option-samarkand", "rooms-field-name"
     */
    public function texts(): array
    {
        $texts = [];
        $this->eachText($this->fields ?? [], function (string $path, string $text) use (&$texts): string {
            return $texts[$path] = $text;
        });

        return $texts;
    }

    public function translationFormData(?Translation $translation): array
    {
        $data = $translation->data ?? [];

        return ['title' => $data['title'] ?? $this->title, 'singular' => $data['singular'] ?? $this->singular, 'texts' => ($data['texts'] ?? []) + $this->texts()];
    }

    protected function cleanTranslation(array $values): array
    {
        $texts = array_intersect_key((array) ($values['texts'] ?? []), $this->texts());

        return ['texts' => array_filter(array_map(fn ($text) => is_string($text) ? trim($text) : '', $texts))]
            + array_map(fn ($value) => trim((string) $value) ?: null, Arr::except($values, 'texts'));
    }

    protected function withoutUntranslated(array $data): array
    {
        return ['texts' => array_diff_assoc($data['texts'], $this->texts())] + $data;
    }

    protected function translatedAttributes(Translation $translation): array
    {
        $texts = $translation->data['texts'] ?? [];

        return array_filter(Arr::only($translation->data ?? [], ['title', 'singular']))
            + ['fields' => $this->eachText($this->fields ?? [], fn (string $path, string $text) => $texts[$path] ?? $text)];
    }

    protected function translationText(array $data): string
    {
        return '';
    }

    /** Адрес типа один на всех языках, поэтому переводы его не меняют. */
    public function isOnSite(): bool
    {
        return $this->has_archive;
    }

    /**
     * @param  array<int, array<string, mixed>>  $fields
     * @param  callable(string, string): string  $change
     * @return array<int, array<string, mixed>>
     */
    protected function eachText(array $fields, callable $change, string $prefix = ''): array
    {
        foreach ($fields as &$field) {
            if (! empty($field['removed'])) {
                continue;
            }

            $path = $prefix.$field['key'];
            $field['label'] = $change($path, (string) $field['label']);

            if (isset($field['settings']['unit'])) {
                $field['settings']['unit'] = $change($path.'-unit', (string) $field['settings']['unit']);
            }

            foreach ($field['settings']['options'] ?? [] as $index => $option) {
                $field['settings']['options'][$index]['label'] = $change($path.'-option-'.$option['value'], (string) $option['label']);
            }

            if (isset($field['settings']['fields'])) {
                $field['settings']['fields'] = $this->eachText($field['settings']['fields'], $change, $path.'-field-');
            }
        }

        return $fields;
    }

    public function entries(): HasMany
    {
        return $this->hasMany(Entry::class, 'type', 'key');
    }

    /** @return array<string, Field> поля, с которыми работают админка и сайт: ключ => поле */
    public function activeFields(): array
    {
        return array_filter($this->allFields(), fn (Field $field) => $field->isActive());
    }

    /** @return array<string, Field> вместе со скрытыми полями */
    public function allFields(): array
    {
        $source = $this->attributes['fields'] ?? null;

        if ($this->fieldObjects === null || $this->fieldSource !== $source) {
            $this->fieldObjects = [];
            $this->fieldSource = $source;

            foreach ($this->fields ?? [] as $data) {
                $this->fieldObjects[$data['key']] = Field::fromArray($data);
            }
        }

        return $this->fieldObjects;
    }

    /** Почему тип нельзя удалить, или null. */
    public function deletionProblem(): ?string
    {
        if ($count = $this->entries()->count()) {
            return __('content::content.types.has_entries', ['count' => $count]);
        }

        $modules = app(ModuleManager::class);

        return $this->module && $modules->isEnabled($this->module)
            ? __('content::content.types.from_module', ['module' => $modules->find($this->module)?->title() ?? $this->module])
            : null;
    }

    /**
     * Всё, от чего зависят индекс и текст для поиска. Подписи, подсказки и порядок полей записей не касаются.
     *
     * @param  array<int, array<string, mixed>>  $fields
     * @return array<string, mixed>
     */
    protected static function signature(array $fields): array
    {
        $fields = array_filter($fields, fn (array $field) => Field::fromArray($field)->isActive());
        $fields = array_map(fn (array $field) => Arr::only($field, ['key', 'type', 'filter', 'settings']), array_column($fields, null, 'key'));
        ksort($fields);

        return $fields;
    }

    public function permission(): string
    {
        return "entries.{$this->key}.manage";
    }

    public function url(): string
    {
        return url($this->slug);
    }

    /**
     * Поле, которое убрали из формы, становится скрытым: его данные остаются в записях. То же внутри повторителя.
     *
     * @param  array<int, array<string, mixed>>  $new
     * @param  array<int, array<string, mixed>>  $old
     * @return array<int, array<string, mixed>>
     */
    protected static function keepMissing(array $new, array $old): array
    {
        $old = array_column($old, null, 'key');

        foreach ($new as $index => $field) {
            $before = $old[$field['key']] ?? null;

            // Ключ занят полем другого вида, возможно скрытым: его данные новое поле прочитало бы неправильно.
            if ($before && $before['type'] !== $field['type']) {
                throw new InvalidSchema(__('content::content.errors.kind_changed', ['field' => $before['label'], 'key' => $field['key']]));
            }

            if (isset($field['settings']['fields'], $old[$field['key']]['settings']['fields'])) {
                $new[$index]['settings']['fields'] = self::keepMissing($field['settings']['fields'], $old[$field['key']]['settings']['fields']);
            }
        }

        $missing = array_diff_key($old, array_column($new, null, 'key'));

        return [...$new, ...array_values(array_map(fn (array $field) => ['removed' => true] + $field, $missing))];
    }
}
