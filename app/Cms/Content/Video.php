<?php

namespace App\Cms\Content;

/**
 * Видео в статьях. Встроить можно только плеер YouTube и Vimeo по https,
 * а сам тег CMS собирает заново, поэтому чужие атрибуты в него не попадают.
 */
class Video
{
    protected const EMBED = '~^https://(?:(?:www\.)?youtube(?:-nocookie)?\.com/embed/[\w-]+|player\.vimeo\.com/video/\d+)(?:\?[\w=&%.,-]*)?$~D';

    protected const YOUTUBE = '~^https?://(?:(?:www\.|m\.)?youtube\.com/(?:watch\?(?:[^#]*&)?v=|shorts/|live/)|youtu\.be/)([\w-]{11})(?![\w-])~';

    protected const VIMEO = '~^https?://(?:www\.)?vimeo\.com/(\d+)(?:/([0-9a-f]+))?/?(?:[?#]|$)~';

    /** Адрес плеера для ссылки на видео или null, если это не YouTube и не Vimeo. */
    public static function embedUrl(string $url): ?string
    {
        $url = trim($url);

        return match (true) {
            self::isEmbed($url) => $url,
            preg_match(self::YOUTUBE, $url, $match) === 1 => "https://www.youtube-nocookie.com/embed/{$match[1]}",
            preg_match(self::VIMEO, $url, $match) === 1 => "https://player.vimeo.com/video/{$match[1]}".(isset($match[2]) ? "?h={$match[2]}" : ''),
            default => null,
        };
    }

    public static function isEmbed(string $url): bool
    {
        return preg_match(self::EMBED, $url) === 1;
    }

    /**
     * Плеер работает в песочнице: он не может увести посетителя с сайта и отправить форму.
     * allow-same-origin безопасен, пока адрес плеера всегда чужой, и без него видео не запускается.
     * YouTube отказывает в показе, если не получает адрес сайта, поэтому задан referrerpolicy.
     */
    public static function iframe(string $embedUrl, string $title = '', string $width = '', string $height = ''): string
    {
        if (! self::isEmbed($embedUrl)) {
            return '';
        }

        [$width, $height] = ctype_digit($width) && ctype_digit($height) ? [$width, $height] : ['560', '315'];

        return '<iframe src="'.e($embedUrl).'"'.($title === '' ? '' : ' title="'.e($title).'"')." width=\"{$width}\" height=\"{$height}\""
            .' sandbox="allow-scripts allow-same-origin allow-presentation allow-popups allow-popups-to-escape-sandbox"'
            .' allow="encrypted-media; fullscreen; picture-in-picture" referrerpolicy="strict-origin-when-cross-origin"'
            .' loading="lazy" allowfullscreen></iframe>';
    }

    /** Заменяет теги iframe в уже очищенном HTML: плеер собирается заново, остальные удаляются. */
    public static function rebuildIframes(string $html): string
    {
        $html = (string) preg_replace_callback('~<iframe\b([^>]*)>.*?</iframe>~s', function (array $match): string {
            preg_match_all('~\s(src|title|width|height)="([^"]*)"~', $match[1], $found);
            $attributes = array_map(fn (string $value) => html_entity_decode($value, ENT_QUOTES | ENT_HTML5), array_combine($found[1], $found[2]));

            return self::iframe($attributes['src'] ?? '', $attributes['title'] ?? '', $attributes['width'] ?? '', $attributes['height'] ?? '');
        }, $html);

        // Редактор держит видео отдельным блоком, внутри абзаца оно не удержится.
        return (string) preg_replace('~<p[^>]*>\s*(<iframe [^>]*></iframe>)\s*</p>~', '$1', $html);
    }
}
