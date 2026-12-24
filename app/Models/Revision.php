<?php

namespace App\Models;

use App\Cms\Cache\NotOnSite;
use App\Cms\Content\HasRevisions;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Снимок содержимого: прежняя версия или черновик. Создаёт и читает его трейт App\Cms\Content\HasRevisions.
 */
class Revision extends Model implements NotOnSite
{
    protected $table = 'content_revisions';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['data' => 'array', 'changed' => 'array', 'publish_at' => 'datetime', 'revisable_id' => 'integer', 'base_id' => 'integer'];
    }

    /** Сколько версий хранить у каждой записи на каждом языке. */
    public static function limit(): int
    {
        return min(500, max(1, (int) (cms_setting('revisions_limit') ?: 50)));
    }

    /**
     * Запись, к которой относится версия. null: записи больше нет или её модуль выключен.
     *
     * @return (Model&HasRevisions)|null
     */
    public function record(): ?Model
    {
        $class = (string) $this->model;

        return class_exists($class) && in_array(HasRevisions::class, class_uses_recursive($class), true) ? $class::query()->find($this->revisable_id) : null;
    }

    public function scopeVersions(Builder $query): void
    {
        $query->where('kind', 'version');
    }

    public function scopeDrafts(Builder $query): void
    {
        $query->where('kind', 'draft');
    }

    public function author(): string
    {
        return $this->user_name ?: __('revisions.system');
    }
}
