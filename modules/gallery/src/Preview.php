<?php

namespace Modules\Gallery;

use App\Models\Media;
use GdImage;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Modules\Gallery\Models\Photo;
use Throwable;

/**
 * Уменьшенные копии фотографий. Копия создаётся, когда её впервые открыли, по одной за запрос: альбом из 50 фото
 * не уложился бы в 30 секунд. Нет GD, формат не поддерживается или фото не помещается в память — показываем оригинал.
 *
 * В копии нет EXIF, то есть места и времени съёмки, а поворот из него применён к самой картинке.
 */
class Preview
{
    /** Самая длинная сторона, пикселей. */
    public const SIZES = ['small' => 640, 'large' => 1600];

    public const FOLDER = 'gallery-previews';

    protected const QUALITY = 80;

    /** Больше памяти не просим, даже если хостинг разрешает. */
    protected const MAX_MEMORY = 256 * 1024 * 1024;

    protected const READERS = [
        'image/jpeg' => 'imagecreatefromjpeg',
        'image/png' => 'imagecreatefrompng',
        'image/webp' => 'imagecreatefromwebp',
        'image/avif' => 'imagecreatefromavif',
        'image/bmp' => 'imagecreatefrombmp',
    ];

    public static function url(Photo $photo, string $size): string
    {
        $disk = Storage::disk('uploads');
        $path = self::path($photo->media, $size);

        return match (true) {
            $disk->exists($path) => $disk->url($path),
            self::possible($photo, $size) => route('gallery.preview', [$photo, $size]),
            default => $photo->media->url(),
        };
    }

    /** Адрес готовой копии. null: копию сделать нельзя, нужен оригинал. */
    public static function make(Photo $photo, string $size): ?string
    {
        $media = $photo->media;
        $disk = Storage::disk('uploads');
        $path = self::path($media, $size);

        if ($disk->exists($path)) {
            return $disk->url($path);
        }

        if (! self::possible($photo, $size)) {
            return null;
        }

        // Если на этом фото PHP упадёт от нехватки памяти, отметка останется, и дальше будем показывать оригинал.
        Cache::put(self::failedKey($media, $size), true, now()->addWeek());

        try {
            $source = Storage::disk($media->disk ?: 'uploads')->path($media->path);
            $type = self::type($media);

            if (! self::reserveMemory($photo) || ! ($image = @(self::READERS[$type])($source))) {
                return null;
            }

            $image = self::turn(self::shrink($image, self::SIZES[$size]), $type === 'image/jpeg' ? Orientation::read($source) : 1);
            $disk->makeDirectory(self::FOLDER);
            // Сначала во временный файл: другой посетитель не должен получить половину картинки.
            $temporary = $disk->path($path).'.'.bin2hex(random_bytes(4)).'.tmp';

            if (! self::write($image, $temporary, $path) || ! rename($temporary, $disk->path($path))) {
                @unlink($temporary);

                return null;
            }
        } catch (Throwable $e) {
            report($e);

            return null;
        }

        Cache::forget(self::failedKey($media, $size));

        return $disk->url($path);
    }

    public static function possible(Photo $photo, string $size): bool
    {
        return $photo->width
            && self::supports(self::type($photo->media))
            && ! Cache::has(self::failedKey($photo->media, $size));
    }

    public static function supports(string $type): bool
    {
        return isset(self::READERS[$type]) && function_exists(self::READERS[$type]) && ! config('gallery.without_gd');
    }

    /** @return array{0: int, 1: int}|null ширина и высота с учётом поворота */
    public static function size(?Media $media): ?array
    {
        $path = $media ? Storage::disk($media->disk ?: 'uploads')->path($media->path) : '';
        $size = is_file($path) ? @getimagesize($path) : false;

        if (! $size || $size[0] < 1 || $size[1] < 1) {
            return null;
        }

        return self::type($media) === 'image/jpeg' && Orientation::read($path) >= 5 ? [$size[1], $size[0]] : [$size[0], $size[1]];
    }

    /** Удаляет копии файла медиатеки. */
    public static function forget(int $mediaId): void
    {
        $disk = Storage::disk('uploads');

        foreach (glob($disk->path(self::FOLDER)."/{$mediaId}-*") ?: [] as $file) {
            @unlink($file);
        }
    }

    protected static function path(Media $media, string $size): string
    {
        // Если файл в медиатеке заменят, имя копии изменится, и браузер не покажет старую.
        $hash = substr(md5($media->path.'|'.$media->size), 0, 10);
        $extension = match (true) {
            self::type($media) === 'image/jpeg' => 'jpg',
            function_exists('imagewebp') => 'webp',
            default => 'png',
        };

        return self::FOLDER."/{$media->id}-{$hash}-{$size}.{$extension}";
    }

    protected static function type(Media $media): string
    {
        return (string) $media->mime_type;
    }

    protected static function failedKey(Media $media, string $size): string
    {
        return "gallery.preview-failed.{$media->id}.{$media->size}.{$size}";
    }

    /** Хватит ли памяти. Фото 6000×4000 занимает около 100 МБ, больше, чем есть у PHP на дешёвом хостинге. */
    protected static function reserveMemory(Photo $photo): bool
    {
        $needed = memory_get_usage(true) + (int) ($photo->width * $photo->height * 5) + 24 * 1024 * 1024;
        $limit = ini_parse_quantity((string) ini_get('memory_limit'));

        if ($limit <= 0 || $needed <= $limit) {
            return true;
        }

        return $needed <= self::MAX_MEMORY && @ini_set('memory_limit', (string) self::MAX_MEMORY) !== false;
    }

    protected static function shrink(GdImage $image, int $max): GdImage
    {
        $width = imagesx($image);
        $height = imagesy($image);
        $scale = min(1, $max / max($width, $height));
        $small = imagecreatetruecolor(max(1, (int) round($width * $scale)), max(1, (int) round($height * $scale)));
        imagealphablending($small, false);
        imagesavealpha($small, true);
        imagecopyresampled($small, $image, 0, 0, 0, 0, imagesx($small), imagesy($small), $width, $height);

        return $small;
    }

    /** Поворачивает картинку так, как её показал бы просмотрщик с учётом EXIF. */
    protected static function turn(GdImage $image, int $orientation): GdImage
    {
        $image = match ($orientation) {
            3, 4 => imagerotate($image, 180, 0),
            5, 6 => imagerotate($image, -90, 0),
            7, 8 => imagerotate($image, 90, 0),
            default => $image,
        };

        if (in_array($orientation, [2, 4, 5, 7], true)) {
            imageflip($image, IMG_FLIP_HORIZONTAL);
        }

        return $image;
    }

    protected static function write(GdImage $image, string $file, string $path): bool
    {
        return match (pathinfo($path, PATHINFO_EXTENSION)) {
            'jpg' => imageinterlace($image, true) !== null && imagejpeg($image, $file, self::QUALITY),
            'webp' => imagewebp($image, $file, self::QUALITY),
            default => imagepng($image, $file),
        };
    }
}
