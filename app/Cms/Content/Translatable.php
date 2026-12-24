<?php

namespace App\Cms\Content;

use App\Cms\Hooks;
use App\Cms\Locales;
use App\Models\Translation;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use LogicException;

/**
 * Модель, которую переводят на языки сайта. Нужны метод translatable() и вызов inLanguage() в scopePublished():
 *
 *   public function scopePublished(Builder $query): void
 *   {
 *       $query->where('status', 'published')->inLanguage();
 *   }
 *
 * На основном языке ничего не меняется. На остальных такой запрос находит только переведённое,
 * и в моделях уже стоят переведённые поля.
 */
trait Translatable
{
    /** Поля до перевода: из них получаются адреса на других языках. */
    protected ?array $untranslated = null;

    /**
     * Какие поля переводятся.
     *
     * @return array<int, string>
     */
    abstract public function translatable(): array;

    public static function bootTranslatable(): void
    {
        // Иначе перевод записался бы поверх основного языка.
        // Без return: ответ слушателя "saving" остановил бы остальных, например дату публикации.
        static::saving(function (Model $model): void {
            if ($model->untranslated !== null) {
                throw new LogicException('Переведённую модель нельзя сохранять: используйте translate().');
            }
        });
        static::deleted(fn (Model $model) => $model->translations()->delete());
    }

    /** Короткое имя вида содержимого в таблице переводов. */
    public static function translationType(): string
    {
        return (new static)->getTable();
    }

    public function translations(): HasMany
    {
        return $this->hasMany(Translation::class, 'translatable_id')->where('translatable_type', static::translationType());
    }

    public function translation(string $locale): ?Translation
    {
        return $this->translations->firstWhere('locale', $locale);
    }

    /** Только то, что переведено на язык страницы, сразу с переводом. На основном языке ничего не делает. */
    public function scopeInLanguage(Builder $query): void
    {
        if (! app(Locales::class)->isTranslated()) {
            return;
        }

        $query->whereIn($this->getQualifiedKeyName(), static::translationsOf()->select('translatable_id'))->afterQuery(static::localizeAll(...));
    }

    /** Запись по адресу на языке страницы. */
    public function scopeWhereAddress(Builder $query, string $slug): void
    {
        app(Locales::class)->isTranslated()
            ? $query->whereIn($this->getQualifiedKeyName(), static::translationsOf()->where('slug', $slug)->select('translatable_id'))
            : $query->where($this->qualifyColumn('slug'), $slug);
    }

    /** @return Builder<Translation> опубликованные переводы на язык страницы */
    public static function translationsOf(): Builder
    {
        return Translation::query()->where('translatable_type', static::translationType())
            ->where('locale', app(Locales::class)->language())
            ->where('status', 'published');
    }

    /** Подставляет переводы в уже загруженные модели. Поля, которых нет в переводе, остаются на основном языке. */
    public static function localizeAll(mixed $models): mixed
    {
        $first = $models instanceof Collection ? $models->first() : null;

        if (! $first instanceof static || ! app(Locales::class)->isTranslated()) {
            return $models;
        }

        $translations = static::translationsOf()->whereIn('translatable_id', $models->map(fn (Model $model) => $model->getKey())->all())->get()->keyBy('translatable_id');

        foreach ($models as $model) {
            if ($translation = $translations->get($model->getKey())) {
                $model->localize($translation);
            }
        }

        return $models;
    }

    /** Модель на языке страницы, а без перевода на основном языке. */
    public function inCurrentLanguage(): static
    {
        static::localizeAll(collect([$this]));

        return $this;
    }

    public function localize(Translation $translation): void
    {
        $this->untranslated ??= $this->getAttributes();
        $values = array_map(
            fn ($value) => is_array($value) ? json_encode($value, JSON_UNESCAPED_UNICODE) : $value,
            $this->translatedAttributes($translation),
        );
        $this->setRawAttributes($values + $this->untranslated, true);
    }

    public function isLocalized(): bool
    {
        return $this->untranslated !== null;
    }

    /**
     * Сохраняет перевод. Значения проходят ту же очистку, что и поля самой модели.
     *
     * @param  array<string, mixed>  $values
     */
    public function translate(string $locale, array $values, string $status = 'published'): Translation
    {
        $data = $this->prepareTranslation($values);

        $translation = $this->translations()->updateOrCreate(['locale' => $locale, 'translatable_type' => static::translationType()], [
            'status' => $status,
            'title' => $data['title'] ?? $data['name'] ?? null,
            'slug' => $data['slug'] ?? null,
            'data' => $data,
            'search_text' => $this->translationText($data) ?: null,
        ]);
        $this->unsetRelation('translations');

        if (method_exists($this, 'recordTranslation')) {
            $this->recordTranslation($translation);
        }

        app(Hooks::class)->fire('translation.saved', $this, $translation);

        return $translation;
    }

    /**
     * Поля перевода в том виде, в котором они хранятся.
     *
     * @param  array<string, mixed>  $values
     * @return array<string, mixed>
     */
    protected function prepareTranslation(array $values): array
    {
        $data = $this->withoutUntranslated($this->cleanTranslation(Arr::only($values, $this->translatable())));

        if (in_array('slug', $this->translatable(), true) && blank($data['slug'] ?? null)) {
            $data['slug'] = Str::slug((string) ($data['title'] ?? $data['name'] ?? '')) ?: $this->slug;
        }

        return $data;
    }

    public function deleteTranslation(string $locale): void
    {
        $translation = $this->translation($locale);
        $translation?->delete();
        $this->unsetRelation('translations');

        if ($translation) {
            app(Hooks::class)->fire('translation.deleted', $this, $translation);
        }
    }

    /** Такой адрес на этом языке уже у другой записи. */
    public function translatedSlugTaken(string $locale, string $slug): bool
    {
        $neighbours = $this->translatedNeighbours();

        return $slug !== '' && Translation::query()->where('translatable_type', static::translationType())->where('locale', $locale)
            ->when($neighbours, fn (Builder $query) => $query->whereIn('translatable_id', $neighbours->select($this->getKeyName())))
            ->where('slug', $slug)->whereKeyNot($this->translation($locale)?->getKey() ?? 0)->exists();
    }

    /** Среди каких записей адрес должен быть единственным. null: среди всех записей модели. */
    protected function translatedNeighbours(): ?Builder
    {
        return null;
    }

    /**
     * Чем заполнить форму перевода. Нового перевода ещё нет: берём текст основного языка, а адрес получится из названия.
     *
     * @return array<string, mixed>
     */
    public function translationFormData(?Translation $translation): array
    {
        $original = Arr::only($this->attributesToArray(), $this->translatable());

        // Описание для поисковиков на чужом языке хуже пустого: пустое соберётся из перевода само.
        return ($translation->data ?? ['slug' => null, 'meta_title' => null, 'meta_description' => null]) + $original;
    }

    /** Видна ли сама запись посетителям. Перевод неопубликованной записи тоже не виден. */
    public function isOnSite(): bool
    {
        return static::query()->published()->whereKey($this->getKey())->exists();
    }

    /**
     * Адреса этой записи на всех языках, где она опубликована.
     *
     * @return array<string, string> язык => адрес
     */
    public function languageUrls(): array
    {
        $locales = app(Locales::class);

        if (! $locales->isMultilingual()) {
            return [];
        }

        $urls = [$locales->default() => $locales->within($locales->default(), fn () => $this->original()->url())];

        foreach ($this->translations as $translation) {
            if ($translation->isPublished() && $locales->isEnabled($translation->locale)) {
                $urls[$translation->locale] = $this->translatedUrl($translation);
            }
        }

        return $urls;
    }

    /** Адрес записи на этом языке, даже если перевод ещё не опубликован. */
    public function translatedUrl(Translation $translation): string
    {
        return app(Locales::class)->within($translation->locale, function () use ($translation): string {
            $copy = $this->original();
            $copy->localize($translation);

            return $copy->url();
        });
    }

    /** Та же запись на основном языке. */
    public function original(): static
    {
        $copy = clone $this;

        if ($this->untranslated !== null) {
            $copy->setRawAttributes($this->untranslated, true);
            $copy->untranslated = null;
        }

        return $copy;
    }

    /**
     * По адресу на языке страницы ничего не нашлось. Если запись есть на основном языке, отправляем на её перевод,
     * а без перевода на неё саму: ссылка остаётся рабочей, а одинаковых страниц не появляется.
     *
     * @param  callable(): (static|null)  $find  ищет опубликованную запись на основном языке
     */
    public static function elsewhere(callable $find): ?RedirectResponse
    {
        $locales = app(Locales::class);

        if (! $locales->isTranslated()) {
            return null;
        }

        $language = $locales->language();
        $urls = $locales->within($locales->default(), $find)?->languageUrls();

        // Перевод могут добавить завтра, поэтому переадресация временная.
        return $urls ? new RedirectResponse($urls[$language] ?? $urls[$locales->default()], 302, ['Cache-Control' => 'no-cache']) : null;
    }

    /** @return array<string, mixed> поля модели, которые заменяет перевод */
    protected function translatedAttributes(Translation $translation): array
    {
        return Arr::only(($translation->data ?? []) + ['meta_title' => null, 'meta_description' => null], $this->translatable());
    }

    /** Новый перевод сразу виден посетителям. У записей со своим адресом сначала черновик: их пишут не за один раз. */
    public function defaultTranslationStatus(): string
    {
        return in_array('slug', $this->translatable(), true) ? 'draft' : 'published';
    }

    /**
     * Поле, которое осталось как на основном языке, не храним: когда его там поправят, исправится и здесь.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function withoutUntranslated(array $data): array
    {
        return array_filter($data, fn ($value, string $key) => in_array($key, ['title', 'name', 'slug'], true)
            || $value === null
            || $value !== (is_array($value) ? $this->getAttribute($key) : $this->getRawOriginal($key)), ARRAY_FILTER_USE_BOTH);
    }

    /**
     * @param  array<string, mixed>  $values
     * @return array<string, mixed>
     */
    protected function cleanTranslation(array $values): array
    {
        $copy = $this->newInstance()->forceFill($values);

        return collect(Arr::only($copy->getAttributes(), array_keys($values)))
            ->map(fn ($value, string $key) => is_array($values[$key]) ? $copy->getAttribute($key) : $value)
            ->all();
    }

    /** @param  array<string, mixed>  $data */
    protected function translationText(array $data): string
    {
        $texts = array_filter(Arr::except($data, ['title', 'slug', 'meta_title', 'meta_description']), is_string(...));

        return trim(implode("\n", array_map(SearchQuery::plain(...), $texts)));
    }
}
