<?php

namespace Modules\Gallery\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Album extends Model
{
    protected $table = 'gallery_albums';

    protected $fillable = ['title', 'slug', 'description', 'status'];

    /** @return array<string, string> статус => название */
    public static function statuses(): array
    {
        return [
            'draft' => __('gallery::gallery.statuses.draft'),
            'published' => __('gallery::gallery.statuses.published'),
        ];
    }

    public function scopePublished(Builder $query): void
    {
        $query->where('status', 'published');
    }

    public function photos(): HasMany
    {
        return $this->hasMany(Photo::class)->orderBy('position')->orderBy('id');
    }

    public function url(): string
    {
        return route('gallery.show', $this->slug);
    }

    public function shortcode(): string
    {
        return "[gallery {$this->slug}]";
    }

    /** Сетка фотографий: для страницы альбома и шорткода. */
    public function render(): string
    {
        return view('gallery::photos', ['album' => $this, 'photos' => $this->photos()->with('media')->get()])->render();
    }

    /** Добавляет файлы медиатеки в конец альбома. Файл, который уже в альбоме, второй раз не добавляется. */
    public function addMedia(iterable $ids): int
    {
        $added = 0;
        $position = (int) $this->photos()->max('position');

        foreach ($ids as $id) {
            $photo = $this->photos()->firstOrNew(['media_id' => $id]);

            if (! $photo->exists) {
                $photo->fill(['position' => ++$position])->save();
                $added++;
            }
        }

        return $added;
    }
}
