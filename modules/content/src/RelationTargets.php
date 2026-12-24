<?php

namespace Modules\Content;

use App\Cms\Modules\ModuleManager;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Modules\Blog\Models\Post;
use Modules\Content\Models\Entry;
use Modules\Pages\Models\Page;

/**
 * На что может указывать поле "Связь": страница, запись блога или запись своего типа ("entry:flat").
 * На сайт, в API и в поиск связь отдаёт только опубликованное. Черновики видит лишь форма в админке.
 */
class RelationTargets
{
    protected const MODULES = ['page' => ['pages', Page::class], 'post' => ['blog', Post::class]];

    public function __construct(protected ModuleManager $modules, protected Types $types) {}

    /** @return array<string, string> цель => название */
    public function options(): array
    {
        $options = [];

        foreach (self::MODULES as $target => [$module]) {
            if ($this->modules->isEnabled($module)) {
                $options[$target] = __('content::content.targets.'.$target);
            }
        }

        foreach ($this->types->all() as $type) {
            $options['entry:'.$type->key] = $type->title;
        }

        return $options;
    }

    /** Запрос к опубликованным записям цели или null, если её больше нет. */
    public function published(string $target): ?Builder
    {
        return $this->all($target)?->published();
    }

    /** Вместе с черновиками: только для форм админки. */
    public function all(string $target): ?Builder
    {
        if (str_starts_with($target, 'entry:')) {
            $type = $this->types->find(substr($target, 6));

            return $type ? Entry::query()->ofType($type->key) : null;
        }

        [$module, $class] = self::MODULES[$target] ?? [null, null];

        return $class && $this->modules->isEnabled($module) ? $class::query() : null;
    }

    /**
     * Опубликованные записи в том порядке, в котором их выбрал редактор.
     *
     * @param  array<int, int>  $ids
     * @return Collection<int, Model>
     */
    public function resolve(string $target, array $ids): Collection
    {
        $found = $ids ? $this->published($target)?->whereKey($ids)->get()->keyBy(fn (Model $model) => $model->getKey()) : null;

        return collect($ids)->map(fn (int $id) => $found?->get($id))->filter()->values();
    }
}
