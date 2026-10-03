<?php

namespace App\Cms;

/**
 * Шина хуков ядра. Через неё модули встраиваются в CMS, не трогая код ядра.
 *
 * - action: событие, на которое можно подписаться (например, "module.enabled").
 * - filter: значение, которое модули могут изменить по цепочке (например, "sitemap.urls").
 */
class Hooks
{
    /** @var array<string, array<int, array<int, callable>>> */
    protected array $actions = [];

    /** @var array<string, array<int, array<int, callable>>> */
    protected array $filters = [];

    public function on(string $hook, callable $callback, int $priority = 10): void
    {
        $this->actions[$hook][$priority][] = $callback;
    }

    public function fire(string $hook, mixed ...$args): void
    {
        foreach ($this->sorted($this->actions[$hook] ?? []) as $callback) {
            $callback(...$args);
        }
    }

    public function addFilter(string $hook, callable $callback, int $priority = 10): void
    {
        $this->filters[$hook][$priority][] = $callback;
    }

    public function filter(string $hook, mixed $value, mixed ...$args): mixed
    {
        foreach ($this->sorted($this->filters[$hook] ?? []) as $callback) {
            $value = $callback($value, ...$args);
        }

        return $value;
    }

    public function hasFilter(string $hook): bool
    {
        return ! empty($this->filters[$hook]);
    }

    /**
     * @param  array<int, array<int, callable>>  $byPriority
     * @return array<int, callable>
     */
    protected function sorted(array $byPriority): array
    {
        ksort($byPriority);

        return array_merge(...array_values($byPriority) ?: [[]]);
    }
}
