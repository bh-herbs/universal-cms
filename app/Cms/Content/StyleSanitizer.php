<?php

namespace App\Cms\Content;

use Symfony\Component\HtmlSanitizer\HtmlSanitizerConfig;
use Symfony\Component\HtmlSanitizer\Visitor\AttributeSanitizer\AttributeSanitizerInterface;

/**
 * Оставляет в атрибуте style только оформление текста, размеры и переменные редактора.
 * Без этого запись могла бы накрыть страницу своим слоем (position: fixed) или загрузить чужой файл (url()).
 */
class StyleSanitizer implements AttributeSanitizerInterface
{
    protected const PROPERTIES = [
        'text-align', 'color', 'background-color', 'font-weight', 'font-style', 'text-decoration',
        'width', 'height', 'min-width', 'max-width', '--color', '--dark-color', '--cols', '--col-span',
    ];

    public function getSupportedElements(): ?array
    {
        return null;
    }

    public function getSupportedAttributes(): ?array
    {
        return ['style'];
    }

    public function sanitizeAttribute(string $element, string $attribute, string $value, HtmlSanitizerConfig $config): ?string
    {
        $safe = [];

        foreach (explode(';', $value) as $declaration) {
            [$property, $setting] = array_map('trim', explode(':', $declaration, 2)) + ['', ''];

            if (in_array(strtolower($property), self::PROPERTIES, true)
                && preg_match('~^[\w\s#%.,()/+-]+$~u', $setting)
                && ! preg_match('/(?:url|image|expression|attr)\s*\(/i', $setting)) {
                $safe[] = "{$property}: {$setting}";
            }
        }

        return $safe ? implode('; ', $safe) : null;
    }
}
