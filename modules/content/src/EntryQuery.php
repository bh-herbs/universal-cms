<?php

namespace Modules\Content;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Modules\Content\Fields\SelectField;
use Modules\Content\Models\ContentType;
use Modules\Content\Models\Entry;

/**
 * Выборка опубликованных записей для тем и модулей:
 *
 *   cms_entries('flat')->where('price', '<', 60000)->orderBy('price')->limit(3)->get()
 *
 * Фильтровать и сортировать можно по названию, адресу, дате публикации и полям с галочкой "Использовать в фильтрах".
 * Ошибка в названии поля не роняет сайт: условие с таким полем ничего не находит, сортировка пропускается, а причина попадает в лог.
 */
class EntryQuery
{
    protected const COLUMNS = ['id', 'title', 'slug', 'published_at', 'created_at', 'updated_at'];

    protected const OPERATORS = ['=', '!=', '<', '<=', '>', '>='];

    protected Builder $query;

    protected bool $ordered = false;

    public function __construct(protected ?ContentType $type)
    {
        $this->query = Entry::query()->ofType((string) $type?->key)->published();
    }

    public function where(string $field, mixed $operator, mixed $value = null): static
    {
        if (func_num_args() === 2) {
            [$operator, $value] = ['=', $operator];
        }

        if (! in_array($operator, self::OPERATORS, true)) {
            throw new InvalidArgumentException("Unknown operator: {$operator}");
        }

        if (in_array($field, self::COLUMNS, true)) {
            $this->query->where('content_entries.'.$field, $operator, $value);

            return $this;
        }

        return $this->whereValues($field, [$value], $operator);
    }

    /** @param  array<int, mixed>  $values */
    public function whereIn(string $field, array $values): static
    {
        if (in_array($field, self::COLUMNS, true)) {
            $this->query->whereIn('content_entries.'.$field, $values);

            return $this;
        }

        return $this->whereValues($field, $values);
    }

    public function orderBy(string $field, string $direction = 'asc'): static
    {
        $direction = strtolower($direction) === 'desc' ? 'desc' : 'asc';

        if (in_array($field, self::COLUMNS, true)) {
            $this->query->orderBy('content_entries.'.$field, $direction);
            $this->ordered = true;
        } elseif ($found = $this->indexed($field)) {
            $this->query->orderBy(DB::table('content_entry_index')
                ->select($found->kind()->indexColumn())
                ->whereColumn('entry_id', 'content_entries.id')
                ->where('field', $field)
                ->limit(1), $direction);
            $this->ordered = true;
        }

        return $this;
    }

    public function limit(int $limit): static
    {
        $this->query->limit(max(1, $limit));

        return $this;
    }

    /** @return Collection<int, Entry> */
    public function get(): Collection
    {
        return Entry::preload($this->sorted()->get());
    }

    public function first(): ?Entry
    {
        return $this->limit(1)->get()->first();
    }

    public function count(): int
    {
        return (clone $this->query)->count();
    }

    /** @return LengthAwarePaginator<int, Entry> */
    public function paginate(?int $perPage = null): LengthAwarePaginator
    {
        $page = $this->sorted()->paginate($perPage ?? $this->type->per_page ?? 12);
        Entry::preload($page->getCollection());

        return $page;
    }

    protected function sorted(): Builder
    {
        $query = clone $this->query;

        // id в конце: у записей с одинаковым значением порядок на соседних страницах не должен меняться.
        return ($this->ordered ? $query : $query->latest('content_entries.published_at'))->latest('content_entries.id');
    }

    /** @param  array<int, mixed>  $values */
    protected function whereValues(string $field, array $values, string $operator = '='): static
    {
        $found = $this->indexed($field);

        if (! $found) {
            $this->query->whereRaw('1 = 0');

            return $this;
        }

        $column = $found->kind()->indexColumn();
        $values = array_values(array_filter(array_map(fn ($value) => $this->comparable($found, $column, $value), $values), fn ($value) => $value !== null));
        $rows = fn ($query) => $query->select('entry_id')->from('content_entry_index')->where('type', $this->type->key)->where('field', $field);

        // Записи, сохранённые до появления поля, в индекс не попали. Для них "не равно" и "выключено" тоже верны.
        if ($operator === '!=' || ($found->type === 'toggle' && $operator === '=' && $values === [0])) {
            $this->query->whereNotIn('content_entries.id', fn ($query) => $rows($query)->whereIn($column, $operator === '!=' ? $values : [1]));
        } elseif ($operator === '=') {
            $this->query->whereIn('content_entries.id', fn ($query) => $rows($query)->whereIn($column, $values));
        } else {
            $this->query->whereIn('content_entries.id', fn ($query) => $rows($query)->where($column, $operator, $values[0] ?? null));
        }

        return $this;
    }

    protected function indexed(string $field): ?Field
    {
        $found = $this->type?->activeFields()[$field] ?? null;

        if ($found?->isIndexed()) {
            return $found;
        }

        // Выключенный модуль или удалённый тип и так ничего не находят, об этом писать незачем.
        if ($this->type) {
            logger()->warning("cms_entries('{$this->type->key}'): поле \"{$field}\" не найдено или не отмечено для фильтров.");
        }

        return null;
    }

    protected function comparable(Field $field, string $column, mixed $value): mixed
    {
        if ($value instanceof Entry || is_object($value) && method_exists($value, 'getKey')) {
            $value = $value->getKey();
        }

        // Вариант списка можно назвать и ключом, и подписью: where('city', 'Самарканд').
        // Подпись может быть и на основном языке: шаблон темы один на все языки.
        if ($field->kind() instanceof SelectField) {
            $main = app(Types::class)->main()[$this->type->key]->activeFields()[$field->key] ?? $field;
            $value = array_search($value, $field->kind()->choices($field), true) ?: array_search($value, $field->kind()->choices($main), true) ?: $value;
        }

        return match ($column) {
            'v_number' => is_bool($value) ? (int) $value : (is_numeric($value) ? $value + 0 : null),
            'v_date' => $value === null ? null : rescue(fn () => Carbon::parse($value)->format('Y-m-d H:i:s'), report: false),
            default => is_scalar($value) ? mb_substr((string) $value, 0, 191) : null,
        };
    }
}
