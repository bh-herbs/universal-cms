<?php

namespace App\Cms\Content;

use App\Models\Revision;
use App\Models\Translation;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

/**
 * История изменений модели и её переводов: каждая запись в базу оставляет версию, кто и когда её сделал.
 * Снимок хранит поля целиком, поэтому откат не зависит от соседних версий.
 */
trait HasRevisions
{
    /** Почему появилась следующая версия: откат и публикация черновика называют себя сами. */
    protected ?string $revisionReason = null;

    /** @var array{0: ?int, 1: ?string}|null чей черновик публикуется по времени: вошедшего пользователя в этот момент нет */
    protected ?array $revisionAuthor = null;

    /**
     * Поля, которые попадают в историю: ключ => подпись.
     *
     * @return array<string, string>
     */
    abstract public function revisable(): array;

    /** Право, с которым запись правят и смотрят её черновики. */
    abstract public function revisionPermission(): string;

    /** Страница сайта с этой записью: для просмотра черновика. */
    abstract public function previewResponse(): Response;

    public static function bootHasRevisions(): void
    {
        // Сайт обновили, истории ещё нет: сохраняем то, что было до первой правки.
        static::updating(function (Model $model): void {
            if (! $model->revisions()->where('locale', '')->versions()->exists()) {
                $before = (new static)->setRawAttributes($model->getRawOriginal());
                $before->exists = true;
                $model->storeRevision('', $before->snapshot(), 'before', author: false);
            }
        });
        static::saved(fn (Model $model) => $model->storeRevision('', $model->snapshot(), 'saved'));
        static::deleted(fn (Model $model) => $model->revisions()->delete());
    }

    public function revisions(): HasMany
    {
        return $this->hasMany(Revision::class, 'revisable_id')->where('revisable_type', $this->getTable());
    }

    /** @return Builder<Revision> версии на одном языке, новые первыми. Пустой язык: основной */
    public function versions(string $locale = ''): Builder
    {
        return $this->revisions()->where('locale', $locale)->versions()->latest('id')->getQuery();
    }

    /** @return array<string, mixed> поля в том виде, в котором они лежат в базе */
    public function snapshot(): array
    {
        $values = [];

        foreach (array_keys($this->revisable()) as $key) {
            $value = $this->getAttributes()[$key] ?? null;
            $values[$key] = $this->hasCast($key, ['array', 'json']) && is_string($value) ? json_decode($value, true) : $value;
        }

        return $values;
    }

    /** Вызывает Translatable::translate(): у перевода своя история. */
    public function recordTranslation(Translation $translation, string $reason = 'saved'): void
    {
        $this->storeRevision($translation->locale, ['status' => $translation->status] + ($translation->data ?? []), $reason);
    }

    /** @param  array<string, mixed>  $data */
    protected function storeRevision(string $locale, array $data, string $reason, bool $author = true): void
    {
        $previous = $this->versions($locale)->first();
        $reason = $previous || $reason !== 'saved' ? $reason : 'created';
        $changed = $previous ? $this->changedKeys($previous->data, $data) : [];

        // Сохранили без изменений: такая версия только путала бы.
        if ($previous && ! $changed) {
            $this->revisionReason = null;

            return;
        }

        [$userId, $userName] = $this->revisionAuthor ?? ($author ? [auth()->id(), auth()->user()?->name] : [null, null]);
        $this->revisions()->create([
            'revisable_type' => $this->getTable(), 'model' => static::class, 'locale' => $locale, 'kind' => 'version', 'reason' => $this->revisionReason ?? $reason,
            'data' => $data + $this->revisionContext(), 'changed' => $changed, 'user_id' => $userId, 'user_name' => $userName,
        ]);
        $this->revisionReason = null;

        $extra = $this->versions($locale)->skip(Revision::limit())->take(100)->pluck('id');
        $extra->isEmpty() ?: Revision::query()->whereKey($extra)->delete();
    }

    /** Что ещё нужно запомнить, чтобы прочитать снимок позже. Сравнение это не показывает. */
    protected function revisionContext(): array
    {
        return [];
    }

    /** @return array<string, string> все поля, включая вложенные: ключ => подпись */
    public function revisionLabels(): array
    {
        return $this->revisable();
    }

    /**
     * Ключи полей, которые отличаются. Поля внутри "data" своих типов называются "data.цена".
     *
     * @return array<int, string>
     */
    public function changedKeys(array $old, array $new): array
    {
        $flat = fn (array $data) => Arr::except($data, ['data', 'version', 'kinds']) + Arr::prependKeysWith(is_array($data['data'] ?? null) ? $data['data'] : [], 'data.');
        [$old, $new] = [$flat($old), $flat($new)];

        // Дата из базы и дата из формы записаны по-разному, а число могло прийти строкой.
        $same = fn (mixed $a, mixed $b) => $a === $b || (is_scalar($a ?? '') && is_scalar($b ?? '') ? (string) $a === (string) $b : $a == $b);

        return array_values(array_filter(array_keys($old + $new), fn (string $key) => ! $same($old[$key] ?? null, $new[$key] ?? null)));
    }

    /**
     * Версия словами, для сравнения: ключ => подпись и текст.
     *
     * @return array<string, array{label: string, text: string, source: mixed}>
     */
    public function describeRevision(array $data): array
    {
        $rows = [];

        foreach ($this->revisable() as $key => $label) {
            if (array_key_exists($key, $data)) {
                $rows[$key] = ['label' => $label, 'text' => $this->revisionText($key, $data[$key]), 'source' => $data[$key]];
            }
        }

        return $rows;
    }

    /** Значение поля обычным текстом. */
    protected function revisionText(string $key, mixed $value): string
    {
        return match (true) {
            $key === 'status' => __('languages.states.'.$value),
            is_string($value) && $this->hasCast($key, [CleanHtml::class]) => TextDiff::fromHtml($value),
            is_scalar($value) => (string) $value,
            default => '',
        };
    }

    /**
     * Возвращает содержимое прежней версии. Статус и дата публикации остаются нынешними: откат не должен
     * снять страницу с сайта или показать черновик. Сам откат тоже становится версией, поэтому его можно отменить.
     *
     * @return array<int, string> подписи полей, которые вернуть не удалось
     */
    public function restoreRevision(Revision $revision): array
    {
        [$data, $skipped] = $this->restorable($revision);

        $this->revisionReason = 'restored';

        if ($revision->locale !== '') {
            $this->translate($revision->locale, $data, $this->translation($revision->locale)->status ?? 'draft');
        } else {
            $this->forceFill($data)->save();
        }

        return $skipped;
    }

    /** Черновик рядом с опубликованной версией: у записи на каждом языке не больше одного. */
    public function draft(string $locale = ''): ?Revision
    {
        return $this->revisions()->where('locale', $locale)->drafts()->first();
    }

    /**
     * Сохраняет черновик. Посетители его не видят, время публикации не меняется.
     *
     * @param  array<string, mixed>  $values  поля формы
     */
    public function saveDraft(array $values, string $locale = ''): Revision
    {
        if ($locale === '') {
            $copy = static::query()->findOrFail($this->getKey())->forceFill(Arr::except($values, 'status'));
            $copy->prepareSnapshot();
            $data = Arr::except($copy->snapshot(), 'status');
        } else {
            $data = $this->prepareTranslation($values);
        }

        $draft = $this->draft($locale) ?? $this->revisions()->make([
            'revisable_type' => $this->getTable(), 'model' => static::class, 'locale' => $locale, 'kind' => 'draft', 'reason' => 'draft',
            'base_id' => $this->versions($locale)->value('id'),
        ]);
        $draft->fill(['data' => $data + $this->revisionContext(), 'user_id' => auth()->id(), 'user_name' => auth()->user()?->name, 'problem' => null])->save();

        return $draft;
    }

    /** Приводит поля к виду, в котором их сохранила бы сама модель. */
    protected function prepareSnapshot(): void {}

    /** @return array<string, mixed> поля черновика для формы */
    public function draftFormData(Revision $draft): array
    {
        return $draft->locale === ''
            ? Arr::only($draft->data, array_keys($this->revisable()))
            : $this->translationFormData(new Translation(['data' => $draft->data]));
    }

    /**
     * Публикует черновик. Возвращает false, если его уже опубликовал другой запрос.
     *
     * @throws DraftProblem
     */
    public function publishDraft(Revision $draft): bool
    {
        return DB::transaction(function () use ($draft): bool {
            $draft = Revision::query()->drafts()->lockForUpdate()->find($draft->getKey());

            if (! $draft) {
                return false;
            }

            $slug = (string) ($draft->data['slug'] ?? '');

            if ($slug !== '' && $this->isAddressTaken($slug, $draft->locale)) {
                throw new DraftProblem(__('revisions.address_taken', ['address' => $slug]));
            }

            [$data, $skipped] = $this->restorable($draft);

            if ($skipped) {
                throw new DraftProblem(__('revisions.fields_changed', ['fields' => implode(', ', $skipped)]));
            }

            $this->revisionReason = 'published';
            $this->revisionAuthor = [$draft->user_id, $draft->user_name];

            if ($draft->locale !== '') {
                $this->translate($draft->locale, $data, 'published');
            } else {
                $this->forceFill($data + Arr::only($draft->data, 'published_at') + ['status' => 'published'])->save();
            }

            $this->revisionAuthor = null;
            $draft->delete();

            return true;
        });
    }

    /** Копия записи с содержимым этой версии: только для показа. */
    public function withRevision(Revision $revision): static
    {
        $copy = $this->original();

        if ($revision->locale !== '') {
            $copy->localize(new Translation(['data' => $revision->data]));
        } else {
            $copy->forceFill($this->restorable($revision)[0]);
        }

        $copy->hasCast('published_at') && $copy->published_at ??= now();

        return $copy;
    }

    /** @return array{0: array<string, mixed>, 1: array<int, string>} данные для записи и подписи пропущенных полей */
    protected function restorable(Revision $revision): array
    {
        $data = Arr::only(Arr::except($revision->data, ['status', 'published_at']), array_keys($this->revisable()));
        $slug = $data['slug'] ?? null;

        if ($slug && $this->isAddressTaken((string) $slug, $revision->locale)) {
            unset($data['slug']);
            $data += $revision->locale === '' ? [] : ['slug' => $this->translation($revision->locale)?->slug];

            return [$data, [$this->revisable()['slug']]];
        }

        return [$data, []];
    }

    /** Адрес из прежней версии за это время могла занять другая запись. */
    public function isAddressTaken(string $slug, string $locale = ''): bool
    {
        return $locale === ''
            ? static::query()->where('slug', $slug)->whereKeyNot($this->getKey())->exists()
            : $this->translatedSlugTaken($locale, $slug);
    }
}
