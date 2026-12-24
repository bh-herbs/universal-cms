<?php

namespace App\Cms;

/**
 * Проверяет, получила ли текущая версия PHP последние исправления безопасности.
 * Список безопасных версий по веткам задаётся в config/cms.php ("php.secure").
 */
class PhpSecurity
{
    /** Предупреждение для администратора или null, если версия актуальна или ветка неизвестна. */
    public static function warning(string $version = PHP_VERSION): ?string
    {
        $branch = implode('.', array_slice(explode('.', $version), 0, 2));
        // Ключи вида "8.4" содержат точку, поэтому берём массив целиком, а не config("...8.4").
        $secure = config('cms.php.secure', [])[$branch] ?? null;

        if (! $secure || version_compare($version, $secure, '>=')) {
            return null;
        }

        return __('admin.warnings.php_text', ['version' => $version, 'secure' => $secure]);
    }
}
