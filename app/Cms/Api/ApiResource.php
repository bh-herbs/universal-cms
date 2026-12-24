<?php

namespace App\Cms\Api;

use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Один раздел API. Модуль добавляет его фильтром "api.resources":
 *
 *   $hooks->addFilter('api.resources', fn (array $resources) => $resources + [
 *       'products' => new ApiResource(
 *           fn () => Product::query()->published()->latest('published_at'),
 *           fn (Product $product, bool $full) => ['id' => $product->id, 'title' => $product->title],
 *       ),
 *   ]);
 *
 * Запрос отдаёт только опубликованное: API не проверяет это сам.
 */
class ApiResource
{
    /**
     * @param  Closure(): Builder<covariant Model>  $query
     * @param  Closure(Model, bool): array<string, mixed>  $item  второй аргумент: открыта одна запись, а не список
     * @param  (Closure(Builder<covariant Model>, string): mixed)|null  $find  как искать одну запись по ключу из адреса
     */
    public function __construct(public Closure $query, public Closure $item, public ?Closure $find = null) {}

    public function find(string $key): ?Model
    {
        $query = ($this->query)();
        $this->find ? ($this->find)($query, $key) : $query->whereAddress($key);

        return $query->first();
    }
}
