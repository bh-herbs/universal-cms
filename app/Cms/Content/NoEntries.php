<?php

namespace App\Cms\Content;

use BadMethodCallException;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;

/**
 * Что возвращает cms_entries(), пока модуль "Типы контента" выключен: та же цепочка методов и пустой результат,
 * поэтому тема не проверяет, включён ли модуль.
 */
class NoEntries
{
    public function __call(string $method, array $arguments): static
    {
        if (! in_array($method, ['where', 'whereIn', 'orderBy', 'limit'], true)) {
            throw new BadMethodCallException("cms_entries(): {$method}()");
        }

        return $this;
    }

    public function get(): Collection
    {
        return collect();
    }

    public function first(): null
    {
        return null;
    }

    public function count(): int
    {
        return 0;
    }

    public function paginate(?int $perPage = null): LengthAwarePaginator
    {
        return new LengthAwarePaginator([], 0, max(1, $perPage ?? 12));
    }
}
