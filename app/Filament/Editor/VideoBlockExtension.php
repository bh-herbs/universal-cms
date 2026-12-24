<?php

namespace App\Filament\Editor;

use Filament\Forms\Components\RichEditor\TipTapExtensions\CustomBlockExtension;

/** Показывает iframe в редакторе блоком «Видео» и записывает блок обратно тегом iframe. */
class VideoBlockExtension extends CustomBlockExtension
{
    public function parseHTML(): array
    {
        return [...parent::parseHTML(), ['tag' => 'iframe']];
    }

    public function addAttributes(): array
    {
        $attributes = parent::addAttributes();

        $fromIframe = [
            'id' => fn () => VideoBlock::getId(),
            'config' => fn ($node) => (object) array_filter([
                'url' => $node->getAttribute('src'),
                'title' => $node->getAttribute('title'),
            ]),
        ];

        foreach ($fromIframe as $name => $read) {
            $parse = $attributes[$name]['parseHTML'];
            $attributes[$name]['parseHTML'] = fn ($node) => $node->nodeName === 'iframe' ? $read($node) : $parse($node);
        }

        return $attributes;
    }

    public function renderHTML($node, $HTMLAttributes = []): array
    {
        if (($node->attrs->id ?? null) !== VideoBlock::getId()) {
            return parent::renderHTML($node, $HTMLAttributes);
        }

        // Остальные атрибуты и проверку адреса добавляет HtmlCleaner при сохранении.
        $config = (array) ($node->attrs->config ?? []);

        return ['iframe', array_filter(['src' => $config['url'] ?? '', 'title' => $config['title'] ?? ''], fn ($value) => is_string($value) && $value !== '')];
    }
}
