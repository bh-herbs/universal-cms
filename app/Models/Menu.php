<?php

namespace App\Models;

use App\Cms\Content\Translatable;
use Illuminate\Database\Eloquent\Model;

/**
 * Меню сайта. Пункты хранятся в JSON: [{label, url, new_tab, children: [...]}].
 */
class Menu extends Model
{
    use Translatable;

    protected $fillable = ['name', 'location', 'items'];

    public function translatable(): array
    {
        return ['items'];
    }

    protected function casts(): array
    {
        return ['items' => 'array'];
    }
}
