<?php

namespace App\Cms;

/**
 * Сайт в подпапке (example.com/cms), когда домен смотрит не на public/, а на уровень выше.
 * Корневой .htaccess незаметно отправляет запрос в public/, и веб-сервер сообщает адрес скрипта
 * /cms/public/index.php, хотя посетитель открыл /cms/blog. Из-за этого Laravel не узнаёт свою папку
 * и ищет маршрут "cms/blog" вместо "blog".
 */
class Subfolder
{
    /**
     * Убирает public/ из адреса скрипта, если его нет в адресе страницы.
     *
     * @param  array<string, mixed>  $server  $_SERVER
     * @return array<string, mixed>
     */
    public static function fixServer(array $server): array
    {
        $public = str_replace('\\', '/', dirname((string) ($server['SCRIPT_NAME'] ?? '')));
        $path = rawurldecode((string) parse_url((string) ($server['REQUEST_URI'] ?? ''), PHP_URL_PATH));

        if (! str_ends_with($public, '/public') || $path === $public || str_starts_with($path, $public.'/')) {
            return $server;
        }

        $server['SCRIPT_NAME'] = $server['PHP_SELF'] = substr($public, 0, -strlen('/public')).'/index.php';

        return $server;
    }

    /** Добавляет папку сайта и язык к ссылке от корня: в меню хранится "/blog", а открыть нужно "/cms/uz/blog". */
    public static function link(string $url): string
    {
        return str_starts_with($url, '/') && ! str_starts_with($url, '//') ? request()->getBasePath().(app(Locales::class)->path($url) ?: '/') : $url;
    }
}
