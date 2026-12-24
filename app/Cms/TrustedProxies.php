<?php

namespace App\Cms;

use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\IpUtils;

/**
 * Прокси, которым верит сайт. За прокси у всех посетителей один адрес, а настоящий записан в заголовке X-Forwarded-For.
 * Такой заголовок может прислать кто угодно, поэтому верим ему, только если соединение пришло от указанного прокси.
 */
class TrustedProxies
{
    /**
     * Адреса серверов Cloudflare, сверено с https://www.cloudflare.com/ips/ 24.12.2026.
     * Сам сайт их не запрашивает. Если список изменится, новые адреса можно дописать в "Свои прокси".
     */
    public const CLOUDFLARE = [
        '173.245.48.0/20', '103.21.244.0/22', '103.22.200.0/22', '103.31.4.0/22', '141.101.64.0/18',
        '108.162.192.0/18', '190.93.240.0/20', '188.114.96.0/20', '197.234.240.0/22', '198.41.128.0/17',
        '162.158.0.0/15', '104.16.0.0/13', '104.24.0.0/14', '172.64.0.0/13', '131.0.72.0/22',
        '2400:cb00::/32', '2606:4700::/32', '2803:f800::/32', '2405:b500::/32', '2405:8100::/32',
        '2a06:98c0::/29', '2c0f:f248::/32',
    ];

    /** Диапазон шире почти наверняка ошибка: сайт поверил бы заголовку от половины интернета. */
    protected const MIN_PREFIX = ['ipv4' => 8, 'ipv6' => 16];

    public function __construct(protected Settings $settings) {}

    /** @return array<int, string> адреса и диапазоны; пусто, если не доверяем никому */
    public function addresses(): array
    {
        return [
            ...($this->settings->get('proxy_cloudflare') ? self::CLOUDFLARE : []),
            ...array_filter(self::parse($this->settings->get('proxy_addresses')), self::isValid(...)),
        ];
    }

    /** @return array<int, string> */
    public static function parse(mixed $text): array
    {
        return is_string($text) ? preg_split('/[\s,;]+/', $text, flags: PREG_SPLIT_NO_EMPTY) : [];
    }

    public static function isValid(string $address): bool
    {
        [$ip, $prefix] = explode('/', $address, 2) + [1 => null];
        $version = match (true) {
            filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) !== false => 'ipv4',
            filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6) !== false => 'ipv6',
            default => null,
        };

        return $version !== null && ($prefix === null || (ctype_digit($prefix)
            && $prefix >= self::MIN_PREFIX[$version]
            && $prefix <= ($version === 'ipv4' ? 32 : 128)));
    }

    /** Что сайт знает об адресе того, кто открыл страницу: по этой подсказке видно, верно ли всё настроено. */
    public function hint(Request $request): string
    {
        $connection = (string) $request->server('REMOTE_ADDR');
        $hint = __('admin.settings.proxy_now', ['ip' => $request->ip(), 'connection' => $connection]);

        return $hint.match (true) {
            IpUtils::checkIp($connection, $this->addresses()) => '',
            IpUtils::checkIp($connection, self::CLOUDFLARE) => ' '.__('admin.settings.proxy_is_cloudflare'),
            $request->headers->has('X-Forwarded-For') => ' '.__('admin.settings.proxy_unknown', ['connection' => $connection]),
            default => '',
        };
    }
}
