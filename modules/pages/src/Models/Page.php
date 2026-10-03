<?php

namespace Modules\Pages\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class Page extends Model
{
    public const STATUSES = [
        'draft' => 'Черновик',
        'published' => 'Опубликована',
    ];

    protected $fillable = ['title', 'slug', 'body', 'status', 'meta_title', 'meta_description'];

    public function scopePublished(Builder $query): void
    {
        $query->where('status', 'published');
    }

    public function isHome(): bool
    {
        return (int) cms_setting('home_page_id') === $this->id;
    }

    public function url(): string
    {
        return $this->isHome() ? url('/') : url($this->slug);
    }
}
