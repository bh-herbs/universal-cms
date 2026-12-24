<?php

namespace Modules\Content;

use App\Cms\Hooks;
use App\Models\Translation;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Modules\Content\Models\ContentType;
use Modules\Content\Models\Entry;

/**
 * Изменения типа, которые затрагивают все его записи. Идут порциями: сколько успели, столько и сделано,
 * продолжает следующий запрос страницы типа или cron. Обрыв посередине ничего не портит:
 *
 * - reindex: индекс и текст для поиска строятся заново из данных записи;
 * - convert: запись, до которой очередь не дошла, переводится в новый вид в момент чтения (Entry::upgrade());
 * - clear: данные скрытого поля удаляются, описание поля исчезает последним.
 */
class SchemaTask
{
    protected const BATCH = 100;

    /** @param  array<string, mixed>  $options */
    public function start(ContentType $type, string $action, array $options = [], float $seconds = 10): void
    {
        $this->ensureFree($type);
        $this->store($type, ['task' => ['action' => $action, 'last' => 0, 'done' => 0, 'total' => $type->entries()->count()] + $options]);
        $this->run($type, $seconds);
    }

    /** Выполняет столько, сколько успевает за это время. Возвращает true, когда работа закончена. */
    public function run(ContentType $type, float $seconds = 5): bool
    {
        $until = microtime(true) + $seconds;

        do {
            $finished = DB::transaction(fn () => $this->batch($type->getKey()));
        } while (! $finished && microtime(true) < $until);

        $fresh = ContentType::query()->find($type->getKey());

        if ($fresh) {
            $type->setRawAttributes($fresh->getAttributes(), sync: true);
        }

        app(Types::class)->flush();

        return $finished;
    }

    /** Доделывает брошенное: страницу закрыли раньше, чем работа закончилась. */
    public function runPending(float $seconds = 20): void
    {
        $until = microtime(true) + $seconds;

        foreach (ContentType::query()->whereNotNull('task')->get() as $type) {
            $this->run($type, max(0, $until - microtime(true)));
        }
    }

    public function ensureFree(ContentType $type): void
    {
        if ($type->getOriginal('task')) {
            throw new InvalidSchema(__('content::content.errors.busy'));
        }
    }

    /** Прячет старый вид поля и начинает перевод значений в новый. */
    public function convert(ContentType $type, string $key, string $kind, array $settings = []): void
    {
        $this->ensureFree($type);
        $from = $type->activeFields()[$key] ?? throw new InvalidSchema(__('content::content.errors.no_field'));
        $to = $this->target($type, $key, $kind, $settings);

        $fields = array_column($type->fields, null, 'key');
        $backup = TypeSchema::keyFrom($key.'_old', array_keys($fields));
        $fields[$key] = $to->toArray();
        // Значения, которые перевести не удалось, остаются здесь.
        $fields[$backup] = ['key' => $backup, 'label' => __('content::content.convert.old_values', ['field' => $from->label]), 'removed' => true] + $from->toArray();
        $version = $type->schema_version + 1;

        DB::transaction(function () use ($type, $fields, $version, $key, $backup): void {
            $this->store($type, ['fields' => array_values($fields), 'schema_version' => $version]);
            $this->start($type, 'convert', ['field' => $key, 'backup' => $backup, 'version' => $version], seconds: 0);
        });
        $this->run($type, 10);
    }

    /**
     * Что будет, если сменить вид: сколько значений есть и сколько из них не переводится.
     *
     * @return array{checked: int, total: int, filled: int, lost: int, samples: array<int, string>}
     */
    public function preview(ContentType $type, string $key, string $kind, array $settings = []): array
    {
        $from = $type->activeFields()[$key] ?? throw new InvalidSchema(__('content::content.errors.no_field'));
        $to = $this->target($type, $key, $kind, $settings);
        $result = ['filled' => 0, 'lost' => 0, 'samples' => []];

        return $this->each($type, function (array $data) use ($key, $from, $to, &$result): void {
            if (! isset($data[$key])) {
                return;
            }

            $result['filled']++;

            if ($to->kind()->convertFrom($data[$key], $from, $to) === null) {
                $result['lost']++;

                if (count($result['samples']) < 5) {
                    $result['samples'][] = mb_strimwidth(is_scalar($data[$key]) ? (string) $data[$key] : (string) json_encode($data[$key]), 0, 60, '…');
                }
            }
        }) + $result;
    }

    /**
     * Разные значения поля: заготовка списка, когда текст превращают в список вариантов.
     *
     * @return array<int, string>
     */
    public function distinctValues(ContentType $type, string $key, int $limit = 50): array
    {
        $values = [];
        $field = $type->activeFields()[$key] ?? null;

        $this->each($type, function (array $data) use ($key, $field, $limit, &$values): void {
            $text = trim((string) $field?->kind()->toText($data[$key] ?? null, $field));

            if ($text !== '' && mb_strlen($text) <= 100 && count($values) < $limit) {
                $values[mb_strtolower($text)] ??= $text;
            }
        });

        return array_values($values);
    }

    /** Удаляет данные скрытого поля и само поле. Поле внутри повторителя: "rooms.area". */
    public function clear(ContentType $type, string $path): void
    {
        if (! isset($this->hidden($type)[$path])) {
            throw new InvalidSchema(__('content::content.errors.no_field'));
        }

        $this->start($type, 'clear', ['field' => $path]);
    }

    /** Возвращает скрытое поле вместе с его данными. */
    public function restore(ContentType $type, string $path): void
    {
        $this->ensureFree($type);

        if (! isset($this->hidden($type)[$path])) {
            throw new InvalidSchema(__('content::content.errors.no_field'));
        }

        $type->update(['fields' => $this->mapField($type->fields, $path, fn (array $field) => Arr::except($field, 'removed'))]);
    }

    /** @return array<string, string> путь скрытого поля => подпись */
    public function hidden(ContentType $type): array
    {
        $hidden = [];

        foreach ($type->fields as $field) {
            if (! empty($field['removed'])) {
                $hidden[$field['key']] = $field['label'];

                continue;
            }

            foreach ($field['settings']['fields'] ?? [] as $nested) {
                if (! empty($nested['removed'])) {
                    $hidden[$field['key'].'.'.$nested['key']] = $field['label'].' → '.$nested['label'];
                }
            }
        }

        return $hidden;
    }

    /** @return array{checked: int, total: int, filled: int} сколько записей хранит данные этого поля */
    public function count(ContentType $type, string $path): array
    {
        $filled = 0;

        return $this->each($type, function (array $data) use ($path, &$filled): void {
            $filled += $this->without($data, $path) !== $data ? 1 : 0;
        }) + ['filled' => $filled];
    }

    /** Берёт следующую порцию записей. Строка типа заблокирована, поэтому два запроса не делают одно и то же. */
    protected function batch(int $id): bool
    {
        $type = ContentType::query()->lockForUpdate()->find($id);

        if (! $type?->task) {
            return true;
        }

        $task = $type->task;
        // Записи берут описание типа из реестра: в нём уже должно быть нынешнее.
        app(Types::class)->flush();
        $entries = $type->entries()->where('id', '>', $task['last'])->orderBy('id')->limit(self::BATCH)->get();

        foreach ($entries as $entry) {
            match ($task['action']) {
                'clear' => $entry->rewrite($this->without($entry->data ?? [], $task['field'])),
                default => $entry->rewrite(),
            };
            $entry->rewriteTranslations(fn (array $values) => match ($task['action']) {
                'clear' => ['data' => $this->without($values['data'] ?? [], $task['field'])] + $values,
                'convert' => $this->convertTranslation($type, $task, $values),
                default => $values,
            });
        }

        if ($entries->isNotEmpty()) {
            $this->store($type, ['task' => ['last' => $entries->last()->getKey(), 'done' => $task['done'] + $entries->count()] + $task]);

            return false;
        }

        $this->finish($type, $task);

        return true;
    }

    protected function finish(ContentType $type, array $task): void
    {
        $fields = $type->fields;

        if ($task['action'] === 'clear') {
            $fields = $this->mapField($fields, $task['field'], fn () => null);
        }

        // Все значения перевелись: запасное поле не понадобилось.
        if ($task['action'] === 'convert' && ! $this->isUsed($type, $task['backup'])) {
            $fields = $this->mapField($fields, $task['backup'], fn () => null);
        }

        $this->store($type, ['task' => null, 'fields' => $fields]);
    }

    /** Перевод поля идёт вслед за самим полем: что не переводится в новый вид, остаётся в запасном. */
    protected function convertTranslation(ContentType $type, array $task, array $values): array
    {
        $stored = $values['data'][$task['field']] ?? null;

        if ($stored !== null && ($values['version'] ?? 0) < $task['version']) {
            [$from, $to] = [$type->allFields()[$task['backup']], $type->allFields()[$task['field']]];
            $value = $to->kind()?->isTranslatable($to) ? $to->kind()->convertFrom($stored, $from, $to) : null;
            unset($values['data'][$task['field']]);
            $values['data'][$value === null ? $task['backup'] : $task['field']] = $value ?? $stored;
        }

        return ['version' => $task['version']] + $values;
    }

    protected function isUsed(ContentType $type, string $key): bool
    {
        return $type->entries()->whereJsonContainsKey('data->'.$key)->exists()
            || Translation::query()->where('translatable_type', Entry::translationType())
                ->whereIn('translatable_id', $type->entries()->select('id'))
                ->whereJsonContainsKey('data->data->'.$key)->exists();
    }

    /** Пишет в базу мимо событий модели: проверки и перестройка здесь уже сделаны. */
    protected function store(ContentType $type, array $values): void
    {
        $type->forceFill($values);
        $raw = Arr::only($type->getAttributes(), array_keys($values));
        DB::table('content_types')->where('id', $type->getKey())->update($raw + ['updated_at' => now()]);
        app(Hooks::class)->fire('content.changed', $type);
        $type->syncOriginal();
        app(Types::class)->flush();
    }

    protected function target(ContentType $type, string $key, string $kind, array $settings): Field
    {
        $from = $type->activeFields()[$key];
        $to = app(TypeSchema::class)->fields([['type' => $kind, 'settings' => $settings] + Arr::except($from->toArray(), ['settings', 'filter', 'list']) + array_filter(['filter' => $from->filter, 'list' => $from->list])])[0];
        $to = Field::fromArray($to);

        if ($kind === $from->type || ! in_array($from->type, $to->kind()->convertsFrom(), true)) {
            throw new InvalidSchema(__('content::content.errors.convert', ['from' => $from->kind()->label(), 'to' => $to->kind()->label()]));
        }

        return $to;
    }

    /**
     * Просматривает данные записей, но не дольше пяти секунд: это нужно только для подсказки в админке.
     *
     * @return array{checked: int, total: int}
     */
    protected function each(ContentType $type, callable $callback): array
    {
        $until = microtime(true) + 5;
        $checked = 0;

        foreach (DB::table('content_entries')->where('type', $type->key)->select('id', 'data')->lazyById(500) as $row) {
            $callback((array) json_decode((string) $row->data, true));
            $checked++;

            if ($checked % 100 === 0 && microtime(true) > $until) {
                break;
            }
        }

        return ['checked' => $checked, 'total' => $type->entries()->count()];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function without(array $data, string $path): array
    {
        [$key, $nested] = explode('.', $path, 2) + [1 => null];

        if ($nested === null) {
            return Arr::except($data, [$key]);
        }

        if (is_array($data[$key] ?? null)) {
            $data[$key] = array_map(fn ($row) => is_array($row) ? array_diff_key($row, [$nested => 1]) : $row, $data[$key]);
        }

        return $data;
    }

    /**
     * Меняет описание одного поля. Функция вернула null: поле убираем.
     *
     * @param  array<int, array<string, mixed>>  $fields
     * @return array<int, array<string, mixed>>
     */
    protected function mapField(array $fields, string $path, callable $change): array
    {
        [$key, $nested] = explode('.', $path, 2) + [1 => null];

        foreach ($fields as $index => $field) {
            if ($field['key'] !== $key) {
                continue;
            }

            if ($nested !== null) {
                $fields[$index]['settings']['fields'] = $this->mapField($field['settings']['fields'] ?? [], $nested, $change);
            } else {
                $fields[$index] = $change($field);
            }
        }

        return array_values(array_filter($fields));
    }
}
