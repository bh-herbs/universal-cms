<?php

namespace Modules\Gallery\Models;

use App\Models\Media;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Gallery\Preview;

class Photo extends Model
{
    protected $table = 'gallery_photos';

    protected $fillable = ['media_id', 'caption', 'position', 'width', 'height'];

    protected function casts(): array
    {
        return ['position' => 'integer', 'width' => 'integer', 'height' => 'integer'];
    }

    protected static function booted(): void
    {
        static::creating(function (Photo $photo): void {
            [$photo->width, $photo->height] = Preview::size($photo->media) ?? [null, null];
        });

        static::deleted(function (Photo $photo): void {
            if (! self::query()->where('media_id', $photo->media_id)->exists()) {
                Preview::forget($photo->media_id);
            }
        });
    }

    public function album(): BelongsTo
    {
        return $this->belongsTo(Album::class);
    }

    public function media(): BelongsTo
    {
        return $this->belongsTo(Media::class);
    }

    public function previewUrl(string $size): string
    {
        return Preview::url($this, $size);
    }

    /** Описание для тех, кто не видит картинку. */
    public function alt(): string
    {
        return (string) ($this->caption ?: $this->media->alt);
    }
}
