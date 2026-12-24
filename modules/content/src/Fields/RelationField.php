<?php

namespace Modules\Content\Fields;

use Filament\Forms\Components\Field as FormField;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Toggle;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Modules\Content\Field;
use Modules\Content\RelationTargets;

/**
 * Связь со страницей, записью блога или записью своего типа. Хранит id, шаблон получает записи с title и url().
 * Черновики, отложенные и удалённые записи в шаблон не попадают никогда.
 */
class RelationField extends FieldType
{
    protected const MAX = 100;

    protected const FOUND = 30;

    public function key(): string
    {
        return 'relation';
    }

    public function label(): string
    {
        return __('content::content.kinds.relation');
    }

    public function settingsRules(): array
    {
        return [
            'target' => ['required', 'string', 'max:60', 'regex:/^(page|post|entry:[a-z][a-z0-9_]*)$/'],
            'multiple' => ['nullable', 'boolean'],
        ];
    }

    public function settingsForm(): array
    {
        return [
            Select::make('target')
                ->label(__('content::content.settings.target'))
                ->options(fn () => app(RelationTargets::class)->options())
                ->selectablePlaceholder(false)
                ->required(),
            Toggle::make('multiple')->label(__('content::content.settings.multiple'))->inline(false),
        ];
    }

    public function cleanSettings(array $settings): array
    {
        return ['target' => $settings['target']] + (filter_var($settings['multiple'] ?? false, FILTER_VALIDATE_BOOLEAN) ? ['multiple' => true] : []);
    }

    public function component(string $name, Field $field): FormField
    {
        $query = fn () => app(RelationTargets::class)->all((string) $field->setting('target'));
        $labels = fn (?Collection $models): array => $models?->mapWithKeys(fn (Model $model) => [$model->getKey() => $this->optionLabel($model)])->all() ?? [];

        return Select::make($name)
            ->multiple((bool) $field->setting('multiple'))
            ->reorderable((bool) $field->setting('multiple'))
            ->maxItems($field->setting('multiple') ? self::MAX : null)
            ->searchable()
            // Галочку "Несколько записей" могли переключить после того, как запись сохранили.
            ->formatStateUsing(fn ($state) => $field->setting('multiple') ? ImagesField::ids($state) : ImagesField::ids($state)[0] ?? null)
            ->options(fn () => $labels($query()?->latest('id')->limit(self::FOUND)->get()))
            ->getSearchResultsUsing(fn (string $search) => $labels($query()?->where('title', 'like', '%'.addcslashes($search, '%_\\').'%')->latest('id')->limit(self::FOUND)->get()))
            ->getOptionLabelUsing(fn ($value) => $labels($query()?->findMany(ImagesField::ids($value)))[$value] ?? null)
            ->getOptionLabelsUsing(fn (array $values) => $labels($query()?->findMany(ImagesField::ids($values))));
    }

    public function clean(mixed $value, Field $field, mixed $old = null): mixed
    {
        $ids = array_slice(ImagesField::ids($value), 0, self::MAX);

        return $field->setting('multiple') ? ($ids ?: null) : $ids[0] ?? null;
    }

    /** Одна запись или null, а у множественной связи коллекция. */
    public function value(mixed $stored, Field $field): mixed
    {
        $found = app(RelationTargets::class)->resolve((string) $field->setting('target'), ImagesField::ids($stored));

        return $field->setting('multiple') ? $found : $found->first();
    }

    public function render(mixed $value, Field $field): string
    {
        return collect($value instanceof Model ? [$value] : $value)
            ->map(fn (Model $model) => '<a href="'.e($model->url()).'">'.e($model->title).'</a>')
            ->implode(', ');
    }

    /** По связям фильтруют всегда: "квартиры этого дома". */
    public function indexColumn(): ?string
    {
        return 'v_number';
    }

    public function indexValues(mixed $stored, Field $field): array
    {
        return ImagesField::ids($stored);
    }

    public function isAlwaysIndexed(): bool
    {
        return true;
    }

    protected function optionLabel(Model $model): string
    {
        $published = $model->status === 'published' && (! $model->published_at || $model->published_at->isPast());

        return $model->title.($published ? '' : ' ('.__('content::content.statuses.draft').')');
    }

    public function describe(mixed $stored, Field $field): string
    {
        $ids = ImagesField::ids($stored);
        $titles = app(RelationTargets::class)->all((string) $field->setting('target'))?->whereKey($ids)->pluck('title', 'id') ?? collect();

        return implode("\n", array_map(fn (int $id) => $titles[$id] ?? '#'.$id, $ids));
    }

    public function forApi(mixed $stored, Field $field): mixed
    {
        $found = app(RelationTargets::class)->resolve((string) $field->setting('target'), ImagesField::ids($stored))
            ->map(fn (Model $model) => ['id' => $model->getKey(), 'title' => $model->title, 'slug' => $model->slug, 'url' => $model->url()])->all();

        return $field->setting('multiple') ? $found : $found[0] ?? null;
    }
}
