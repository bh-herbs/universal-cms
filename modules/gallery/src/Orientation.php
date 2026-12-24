<?php

namespace Modules\Gallery;

/**
 * Поворот фотографии из EXIF. Телефон часто сохраняет снимок лёжа и записывает рядом, как его повернуть.
 * Читаем сами: расширение exif есть не на каждом хостинге.
 */
class Orientation
{
    protected const TAG = 0x0112;

    /** @return int от 1 до 8, где 1 означает "поворачивать не нужно" */
    public static function read(string $file): int
    {
        // Метаданные стоят в начале файла, один блок не больше 64 КБ.
        $data = (string) @file_get_contents($file, length: 256 * 1024);

        if (! str_starts_with($data, "\xFF\xD8")) {
            return 1;
        }

        for ($offset = 2; $offset + 4 <= strlen($data) && $data[$offset] === "\xFF"; $offset += 2 + $length) {
            $marker = ord($data[$offset + 1]);
            $length = unpack('n', $data, $offset + 2)[1];

            if ($marker === 0xDA || $length < 2) {
                break;
            }

            if ($marker === 0xE1 && substr($data, $offset + 4, 6) === "Exif\0\0") {
                return self::fromTiff(substr($data, $offset + 10, $length - 8));
            }
        }

        return 1;
    }

    /** EXIF, в котором нет ничего, кроме поворота. */
    public static function toTiff(int $orientation): string
    {
        return 'MM'.pack('nNnnnNnnN', 42, 8, 1, self::TAG, 3, 1, $orientation, 0, 0);
    }

    public static function fromTiff(string $tiff): int
    {
        [$short, $long] = str_starts_with($tiff, 'II') ? ['v', 'V'] : ['n', 'N'];

        if (strlen($tiff) < 14) {
            return 1;
        }

        $directory = unpack($long, $tiff, 4)[1];

        if ($directory < 8 || $directory + 2 > strlen($tiff)) {
            return 1;
        }

        $count = unpack($short, $tiff, $directory)[1];

        for ($i = 0, $entry = $directory + 2; $i < $count && $entry + 12 <= strlen($tiff); $i++, $entry += 12) {
            if (unpack($short, $tiff, $entry)[1] === self::TAG) {
                $value = unpack($short, $tiff, $entry + 8)[1];

                return $value >= 1 && $value <= 8 ? $value : 1;
            }
        }

        return 1;
    }
}
