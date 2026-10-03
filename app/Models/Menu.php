<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Меню сайта. Пункты хранятся в JSON: [{label, url, new_tab, children: [...]}].
 */
class Menu extends Model
{
    protected $fillable = ['name', 'location', 'items'];

    protected function casts(): array
    {
        return ['items' => 'array'];
    }
}
