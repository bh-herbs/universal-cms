<?php

namespace Modules\Seo;

use Illuminate\Support\Facades\Storage;

/**
 * Картинка для ссылки в соцсетях: своя у страницы или общая из настроек.
 */
class SocialImage
{
    public static function url(?string $image): ?string
    {
        if (blank($image) && filled($default = cms_setting('seo_image'))) {
            $image = Storage::disk('uploads')->url($default);
        }

        // Соцсетям нужен полный адрес.
        return blank($image) ? null : url($image);
    }
}
