<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Перевод записи на один из языков сайта. Работает с ним трейт App\Cms\Content\Translatable.
 * В data лежат переведённые поля целиком, а title, slug и search_text повторены в столбцах, чтобы по ним искать.
 */
class Translation extends Model
{
    protected $table = 'content_translations';

    protected $fillable = ['translatable_type', 'translatable_id', 'locale', 'status', 'title', 'slug', 'data', 'search_text'];

    protected function casts(): array
    {
        return ['data' => 'array', 'translatable_id' => 'integer'];
    }

    public function isPublished(): bool
    {
        return $this->status === 'published';
    }
}
