<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;

class Media extends Model
{
    /**
     * Картинки, которые можно загружать на сайт. SVG здесь нет намеренно: это документ, в котором
     * может быть скрипт, а файлы из uploads отдаёт сам веб-сервер, минуя CMS.
     */
    public const IMAGE_TYPES = [
        'image/jpeg', 'image/png', 'image/gif', 'image/webp', 'image/avif', 'image/bmp', 'image/x-icon', 'image/vnd.microsoft.icon',
    ];

    protected $fillable = ['disk', 'path', 'name', 'mime_type', 'size', 'alt', 'user_id'];

    protected static function booted(): void
    {
        static::saving(function (Media $media) {
            $disk = Storage::disk($media->disk ?: 'uploads');

            if ($media->isDirty('path') && $media->path && $disk->exists($media->path)) {
                $media->mime_type = $disk->mimeType($media->path) ?: null;
                $media->size = $disk->size($media->path);
                $media->name = $media->name ?: basename($media->path);
            }
        });

        static::deleted(function (Media $media) {
            Storage::disk($media->disk ?: 'uploads')->delete($media->path);
        });
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function url(): string
    {
        return Storage::disk($this->disk ?: 'uploads')->url($this->path);
    }

    public function isImage(): bool
    {
        return str_starts_with((string) $this->mime_type, 'image/');
    }
}
