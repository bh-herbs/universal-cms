<?php

namespace App\Http\Middleware;

use App\Cms\TrustedProxies;
use Illuminate\Http\Middleware\TrustProxies as Middleware;
use Illuminate\Http\Request;

/**
 * Доверяет прокси из настроек сайта. Из заголовков берём только адрес посетителя и https: имя сайта (X-Forwarded-Host)
 * Cloudflare передаёт таким, каким его прислал посетитель, и с чужим именем сайт выдавал бы чужие ссылки.
 */
class TrustProxies extends Middleware
{
    protected $headers = Request::HEADER_X_FORWARDED_FOR | Request::HEADER_X_FORWARDED_PROTO;

    protected function proxies(): array|string|null
    {
        return parent::proxies() ?: (app(TrustedProxies::class)->addresses() ?: null);
    }
}
