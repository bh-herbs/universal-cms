<?php

namespace App\Cms;

use Illuminate\Support\Number;
use Symfony\Component\HttpFoundation\File\UploadedFile;

/**
 * Сколько можно загрузить в админке. На дешёвом хостинге PHP часто принимает только 2 МБ, и без этой
 * проверки большой файл молча не загружался бы. Верхняя граница в 12 МБ — ограничение Livewire.
 */
class UploadLimit
{
    protected const LIVEWIRE = 12 * 1024;

    public static function kilobytes(): int
    {
        return (int) min(self::LIVEWIRE, floor(UploadedFile::getMaxFilesize() / 1024));
    }

    public static function hint(): string
    {
        return __('admin.upload_limit', ['size' => Number::fileSize(self::kilobytes() * 1024)]);
    }
}
