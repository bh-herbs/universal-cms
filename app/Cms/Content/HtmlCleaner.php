<?php

namespace App\Cms\Content;

use Symfony\Component\HtmlSanitizer\HtmlSanitizer;
use Symfony\Component\HtmlSanitizer\HtmlSanitizerAction;
use Symfony\Component\HtmlSanitizer\HtmlSanitizerConfig;

/**
 * Очищает HTML из редактора: оставляет оформление, убирает всё, что может выполнить код.
 * Неизвестные теги снимаются, а текст внутри них остаётся.
 */
class HtmlCleaner
{
    /** Теги, которые удаляются вместе с содержимым. */
    protected const DROPPED = [
        'script', 'style', 'template', 'noscript', 'object', 'embed', 'applet', 'svg', 'math',
        'link', 'meta', 'base', 'input', 'select', 'textarea', 'button',
    ];

    /** Атрибуты, в которых редактор хранит сетки, цвета, картинки и блоки. */
    protected const EDITOR_ATTRIBUTES = [
        'class', 'data-type', 'data-id', 'data-label', 'data-char', 'data-config',
        'data-color', 'data-cols', 'data-col-span', 'data-from-breakpoint',
    ];

    protected ?HtmlSanitizer $sanitizer = null;

    public function clean(?string $html): string
    {
        if ($html === null || trim($html) === '') {
            return (string) $html;
        }

        // Санитайзер кодирует и безобидные символы. Возвращаем их, иначе сломаются
        // шорткоды модулей вида [gallery id=5]. Значения атрибутов всегда в двойных кавычках.
        return strtr(Video::rebuildIframes($this->sanitizer()->sanitize($html)), [
            '&#43;' => '+',
            '&#61;' => '=',
            '&#64;' => '@',
            '&#96;' => '`',
        ]);
    }

    protected function sanitizer(): HtmlSanitizer
    {
        if ($this->sanitizer) {
            return $this->sanitizer;
        }

        $config = (new HtmlSanitizerConfig)
            ->defaultAction(HtmlSanitizerAction::Block)
            ->allowSafeElements()
            ->allowLinkSchemes(Links::SCHEMES)
            ->allowRelativeLinks()
            ->allowMediaSchemes(['http', 'https', 'data'])
            ->allowRelativeMedias()
            ->allowAttribute('target', 'a')
            ->allowAttribute('rel', 'a')
            ->allowAttribute('style', '*')
            // Адрес и остальное проверяет Video::rebuildIframes().
            ->allowElement('iframe', ['src', 'title', 'width', 'height'])
            ->withAttributeSanitizer(new StyleSanitizer)
            // По умолчанию длинный текст обрезается, а это потеря данных.
            ->withMaxInputLength(-1);

        foreach (self::EDITOR_ATTRIBUTES as $attribute) {
            $config = $config->allowAttribute($attribute, '*');
        }

        foreach (self::DROPPED as $element) {
            $config = $config->dropElement($element);
        }

        return $this->sanitizer = new HtmlSanitizer($config);
    }
}
