<?php

namespace App\Cms\Content;

use App\Cms\Locales;
use Illuminate\Database\Connection;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Pdo\Sqlite;

/**
 * Поисковый запрос посетителя. Модули получают его в фильтре "search.results" и ищут в своих таблицах методом find().
 * Работает одинаково на SQLite, MySQL и MariaDB: регистр, "ё" и вид апострофа в узбекских словах не важны.
 */
class SearchQuery
{
    /** Сколько результатов берём из одного источника: на дешёвом хостинге мало памяти. */
    public const LIMIT = 200;

    public const MIN_LENGTH = 2;

    protected const MAX_LENGTH = 100;

    protected const MAX_WORDS = 6;

    /** Записи читаем порциями: текст одной может занимать сотни килобайт. */
    protected const CHUNK = 20;

    public readonly string $text;

    /** @var array<int, string> слова запроса в виде, готовом для сравнения; результат содержит их все */
    public readonly array $words;

    public function __construct(string $text)
    {
        $text = trim((string) preg_replace('/[\s\x{00A0}\p{Cc}]+/u', ' ', mb_scrub($text)));
        $this->text = trim(mb_substr($text, 0, self::MAX_LENGTH));

        $this->words = array_slice(array_values(array_unique(array_filter(
            explode(' ', self::fold($this->text)),
            fn (string $word) => preg_match('/[\p{L}\p{N}]/u', $word),
        ))), 0, self::MAX_WORDS);
    }

    public function isEmpty(): bool
    {
        return mb_strlen(implode('', $this->words)) < self::MIN_LENGTH;
    }

    /**
     * Записи, в которых есть все слова запроса. Порядок задаёт сам запрос.
     *
     * @param  array<int, string>  $columns  столбцы с текстом или HTML
     * @return Collection<int, Model>
     */
    public function find(Builder $query, array $columns, int $limit = self::LIMIT): Collection
    {
        if ($this->isEmpty()) {
            return collect();
        }

        $sqlite = $query->getConnection()->getDriverName() === 'sqlite' && $this->prepareSqlite($query->getConnection());
        $grammar = $query->getQuery()->getGrammar();

        $model = $query->getModel();
        // На другом языке слова ищем в переводах, а какие записи показывать, решает исходный запрос.
        $translated = in_array(Translatable::class, class_uses_recursive($model), true) && app(Locales::class)->isTranslated();

        if ($translated) {
            $columns = ['title', 'search_text'];
            $source = $model::translationsOf();
        } else {
            $source = $query;
        }

        foreach ($this->words as $word) {
            // Знаки, которые в HTML записываются иначе (& и &amp;), и любой апостроф заменяем подстановкой: точно проверим ниже.
            $like = '%'.strtr($word, ['!' => '!!', '%' => '!%', '_' => '!_', '&' => '%', '<' => '%', '>' => '%', '"' => '%', "'" => '%']).'%';

            $source->where(function (Builder $any) use ($columns, $like, $sqlite, $grammar): void {
                foreach ($columns as $column) {
                    $name = $grammar->wrap($column);
                    $any->orWhereRaw(($sqlite ? "cms_fold({$name})" : $name)." like ? escape '!'", [$like]);
                }
            });
        }

        if ($translated) {
            $query->whereIn($model->getQualifiedKeyName(), $source->select('translatable_id'));
        }

        $key = $model->getKeyName();

        return (clone $query)->limit($limit)->pluck($query->getModel()->getQualifiedKeyName())
            ->chunk(self::CHUNK)
            ->flatMap(function (Collection $ids) use ($query, $key, $columns, $model, $translated): Collection {
                $models = $query->getModel()->newQuery()->with($query->getEagerLoads())->findMany($ids)->keyBy($key);

                if ($translated) {
                    $texts = $model::translationsOf()->whereIn('translatable_id', $ids)->get()->keyBy('translatable_id');
                    $model::localizeAll($models);

                    return $ids->map(fn ($id) => $models->get($id))
                        ->filter(fn (?Model $found) => $found && $this->matches($texts[$found->getKey()]->title.' '.$texts[$found->getKey()]->search_text));
                }

                return $ids->map(fn ($id) => $models->get($id))
                    ->filter()
                    // База нашла слово и внутри тега: <strong> по запросу "strong". Такие записи не нужны.
                    ->filter(fn (Model $model) => $this->matches(implode(' ', array_map(fn (string $column) => self::plain($model->getRawOriginal($column)), $columns))));
            })
            ->values();
    }

    /** Есть ли в обычном тексте все слова запроса. */
    public function matches(string $text): bool
    {
        $text = self::fold($text);

        return ! $this->isEmpty() && array_all($this->words, fn (string $word) => str_contains($text, $word));
    }

    /** Обычный текст из HTML: без тегов и шорткодов. */
    public static function plain(?string $html): string
    {
        $text = preg_replace(['~<(script|style)\b.*?</\1\s*>~is', '~<(?:/?(?:p|div|h[1-6]|li|ul|ol|tr|td|th|table|blockquote|pre|figure|figcaption)|br|hr)\b[^>]*>~i'], ' ', (string) $html) ?? (string) $html;
        $text = html_entity_decode(strip_tags($text), ENT_QUOTES | ENT_HTML5);
        $text = preg_replace('/\[[a-z]+[\s\x{00A0}]+[A-Za-z0-9_-]+\s*\]/u', ' ', $text) ?? $text;

        return trim((string) preg_replace('/[\s\x{00A0}]+/u', ' ', $text));
    }

    /** Приводит текст к виду для сравнения. Число букв не меняется, поэтому найденное место подходит и к исходному тексту. */
    public static function fold(string $text): string
    {
        return strtr(mb_convert_case($text, MB_CASE_LOWER_SIMPLE), ['ё' => 'е', '‘' => "'", '’' => "'", 'ʻ' => "'", 'ʼ' => "'", '`' => "'"]);
    }

    /** SQLite не знает, что "Н" и "н" это одна буква, поэтому сравнение отдаём PHP. */
    protected function prepareSqlite(Connection $connection): bool
    {
        $pdo = $connection->getReadPdo();
        $fold = fn ($value): string => self::fold((string) $value);

        return $pdo instanceof Sqlite ? $pdo->createFunction('cms_fold', $fold, 1) : $pdo->sqliteCreateFunction('cms_fold', $fold, 1);
    }
}
