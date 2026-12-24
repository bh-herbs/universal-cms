<?php

namespace Modules\Gallery;

use RuntimeException;
use Throwable;

/**
 * Удаляет из файла фотографии данные съёмки: место, время, камеру, имя автора, встроенные миниатюры.
 *
 * Картинку не пересжимаем, а вырезаем из файла лишние блоки: качество не меняется, GD не нужен, памяти уходит
 * до четырёх размеров файла. Поворот остаётся: вместо прежнего EXIF пишется новый, в котором нет ничего, кроме него.
 */
class Metadata
{
    /** Следы метаданных в форматах, которые мы не разбираем. */
    protected const TRACES = ["Exif\0\0", 'ns.adobe.com/xap', 'XMP DataXMP'];

    /** @return bool false: данные остались в файле, потому что его не удалось разобрать или не хватило памяти */
    public static function strip(string $file): bool
    {
        $temporary = $file.'.'.bin2hex(random_bytes(4)).'.tmp';

        try {
            if (! is_file($file) || ! self::fitsIntoMemory((int) filesize($file))) {
                return false;
            }

            $data = (string) file_get_contents($file);
            $clean = match (true) {
                str_starts_with($data, "\xFF\xD8") => self::jpeg($data),
                str_starts_with($data, "\x89PNG\r\n\x1A\n") => self::png($data),
                str_starts_with($data, 'RIFF') && substr($data, 8, 4) === 'WEBP' => self::webp($data),
                default => null,
            };

            if ($clean === null) {
                return array_filter(self::TRACES, fn (string $trace) => str_contains($data, $trace)) === [];
            }

            if ($clean === $data) {
                return true;
            }

            // Сначала рядом: если места на диске не хватит, оригинал не пострадает.
            if (file_put_contents($temporary, $clean) !== strlen($clean) || ! self::samePicture($file, $temporary)) {
                return false;
            }

            @chmod($temporary, fileperms($file) & 0777);

            return rename($temporary, $file);
        } catch (Throwable $e) {
            report($e);

            return false;
        } finally {
            if (is_file($temporary)) {
                @unlink($temporary);
            }
        }
    }

    protected static function jpeg(string $data): string
    {
        $orientation = 1;
        $segments = [];
        $offset = 2;
        $end = strlen($data);

        while (true) {
            // Перед маркером может стоять сколько угодно байтов FF.
            while ($offset + 1 < $end && $data[$offset] === "\xFF" && $data[$offset + 1] === "\xFF") {
                $offset++;
            }

            if ($offset + 1 >= $end || $data[$offset] !== "\xFF") {
                throw new RuntimeException('JPEG: a marker is expected');
            }

            $marker = ord($data[$offset + 1]);

            // Всё, что после конца картинки, отбрасываем: телефоны дописывают туда видео и второй снимок со своим EXIF.
            if ($marker === 0xD9) {
                break;
            }

            $length = $offset + 4 <= $end ? unpack('n', $data, $offset + 2)[1] : 0;

            if ($length < 2 || $offset + 2 + $length > $end) {
                throw new RuntimeException('JPEG: a segment is cut');
            }

            $segment = substr($data, $offset, 2 + $length);
            $content = substr($segment, 4, 12);
            $offset += 2 + $length;

            if ($marker === 0xE1 && str_starts_with($content, "Exif\0\0")) {
                $orientation = Orientation::fromTiff(substr($segment, 10));
            }

            // Из служебных блоков нужны только JFIF, цветовой профиль и признак цветов Adobe. FE: комментарий.
            if (($marker < 0xE0 || $marker > 0xEF) && $marker !== 0xFE
                || $marker === 0xE0 && str_starts_with($content, "JFIF\0")
                || $marker === 0xE2 && str_starts_with($content, 'ICC_PROFILE')
                || $marker === 0xEE && str_starts_with($content, 'Adobe')) {
                $segments[] = $segment;
            }

            // За DA идёт сама картинка, до первого маркера, который не часть её данных.
            if ($marker === 0xDA) {
                $next = preg_match('/\xFF[^\x00\xD0-\xD7\xFF]/', $data, $match, PREG_OFFSET_CAPTURE, $offset) === 1 ? $match[0][1] : $end;
                $segments[] = substr($data, $offset, $next - $offset);
                $offset = $next;

                // Недокачанный файл браузеры всё равно показывают.
                if ($next === $end) {
                    break;
                }
            }
        }

        if ($orientation !== 1) {
            $exif = "Exif\0\0".Orientation::toTiff($orientation);
            // JFIF по стандарту стоит первым.
            array_splice($segments, str_starts_with($segments[0] ?? '', "\xFF\xE0") ? 1 : 0, 0, ["\xFF\xE1".pack('n', strlen($exif) + 2).$exif]);
        }

        return "\xFF\xD8".implode('', $segments)."\xFF\xD9";
    }

    protected static function png(string $data): string
    {
        $result = substr($data, 0, 8);
        $chunk = fn (string $type, string $content) => pack('N', strlen($content)).$type.$content.pack('N', crc32($type.$content));

        for ($offset = 8, $end = strlen($data); ; $offset += $length + 12) {
            $length = $offset + 12 <= $end ? unpack('N', $data, $offset)[1] : $end;
            $type = substr($data, $offset + 4, 4);

            if ($offset + $length + 12 > $end) {
                throw new RuntimeException('PNG: a chunk is cut');
            }

            if ($type === 'eXIf' && ($orientation = Orientation::fromTiff(substr($data, $offset + 8, $length))) !== 1) {
                $result .= $chunk('eXIf', Orientation::toTiff($orientation));
            }

            if (! in_array($type, ['eXIf', 'tEXt', 'zTXt', 'iTXt', 'tIME'], true)) {
                $result .= substr($data, $offset, $length + 12);
            }

            if ($type === 'IEND') {
                return $result;
            }
        }
    }

    protected static function webp(string $data): string
    {
        $chunks = [];
        $orientation = 1;
        $end = min(strlen($data), unpack('V', $data, 4)[1] + 8);

        for ($offset = 12; $offset + 8 <= $end; $offset += 8 + $length + $length % 2) {
            $type = substr($data, $offset, 4);
            $length = unpack('V', $data, $offset + 4)[1];

            if ($offset + 8 + $length > $end) {
                throw new RuntimeException('WebP: a chunk is cut');
            }

            $content = substr($data, $offset + 8, $length);

            if ($type === 'EXIF') {
                $orientation = Orientation::fromTiff(str_starts_with($content, "Exif\0\0") ? substr($content, 6) : $content);
            } elseif ($type !== 'XMP ') {
                $chunks[] = [$type, $content];
            }
        }

        if ($orientation !== 1) {
            $chunks[] = ['EXIF', Orientation::toTiff($orientation)];
        }

        $result = 'WEBP';

        foreach ($chunks as [$type, $content]) {
            if ($type === 'VP8X') {
                // Заголовок перечисляет, что есть в файле: 08 это EXIF, 04 это XMP.
                $content[0] = chr(ord($content[0]) & ~0x0C | ($orientation !== 1 ? 0x08 : 0));
            }

            $result .= $type.pack('V', strlen($content)).$content.(strlen($content) % 2 ? "\0" : '');
        }

        return 'RIFF'.pack('V', strlen($result)).$result;
    }

    protected static function samePicture(string $before, string $after): bool
    {
        $size = @getimagesize($before);

        return $size !== false && array_slice($size, 0, 3) === array_slice(@getimagesize($after) ?: [], 0, 3);
    }

    protected static function fitsIntoMemory(int $size): bool
    {
        $limit = ini_parse_quantity((string) ini_get('memory_limit'));

        // Сам файл, его части и собранный результат.
        return $limit <= 0 || memory_get_usage(true) + $size * 4 + 8 * 1024 * 1024 <= $limit;
    }
}
