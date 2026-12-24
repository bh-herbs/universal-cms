<?php

namespace App\Cms\Content;

use Illuminate\Contracts\Database\Eloquent\CastsAttributes;
use Illuminate\Database\Eloquent\Model;

/**
 * Приведение типа для полей модели с HTML из редактора: 'body' => CleanHtml::class.
 * Чистит и при записи, и при чтении. Чтение защищает записи, сохранённые раньше или в обход модели,
 * и шаблоны тем, которые выводят поле напрямую.
 *
 * @implements CastsAttributes<string, string>
 */
class CleanHtml implements CastsAttributes
{
    public function get(Model $model, string $key, mixed $value, array $attributes): ?string
    {
        return $value === null ? null : app(HtmlCleaner::class)->clean((string) $value);
    }

    public function set(Model $model, string $key, mixed $value, array $attributes): ?string
    {
        return $value === null ? null : app(HtmlCleaner::class)->clean((string) $value);
    }
}
