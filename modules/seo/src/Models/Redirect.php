<?php

namespace Modules\Seo\Models;

use App\Cms\Subfolder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;

/**
 * Переадресация 301 со старого адреса на новый. Старый адрес хранится от корня сайта, строчными буквами
 * и без процентов: "/старая-страница", "/index.php?id=5".
 */
class Redirect extends Model
{
    /** Адреса, которые нельзя увести: без них владелец не попадёт в админку. */
    protected const PROTECTED = '~^/(admin|install|livewire[^/]*|filament)(/|\?|$)~';

    /** Сколько переходов проверяем, когда ищем петлю. */
    protected const MAX_CHAIN = 10;

    protected $table = 'seo_redirects';

    protected $fillable = ['from', 'to'];

    protected function casts(): array
    {
        return ['hits' => 'integer', 'last_hit_at' => 'datetime'];
    }

    protected function from(): Attribute
    {
        return Attribute::set(fn (?string $value) => self::normalize((string) $value));
    }

    protected function to(): Attribute
    {
        return Attribute::set(fn (?string $value) => trim((string) $value));
    }

    /** Приводит адрес, введённый целиком или от корня, к одному виду. */
    public static function normalize(string $address): string
    {
        $address = trim($address);

        if (($path = self::local($address)) !== null) {
            $address = $path;
        }

        [$path, $query] = explode('?', explode('#', $address)[0], 2) + [1 => ''];
        $path = '/'.trim(preg_replace('~/+~', '/', rawurldecode($path)), '/');

        return mb_strtolower($path.($query === '' ? '' : '?'.rawurldecode($query)));
    }

    /** Адрес от корня сайта, если он ведёт на этот же сайт, иначе null. */
    public static function local(string $address): ?string
    {
        $root = rtrim(preg_replace('~^https?:~i', '', url('/')), '/');
        $address = preg_replace('~^https?:~i', '', $address);

        if ($address === $root || preg_match('~^'.preg_quote($root, '~').'[/?#]~i', $address)) {
            return '/'.ltrim(substr($address, strlen($root)), '/');
        }

        return str_starts_with($address, '/') && ! str_starts_with($address, '//') ? $address : null;
    }

    /** Подходит адрес с параметрами целиком, а если такого нет, то адрес без них. */
    public static function match(string $address): ?self
    {
        $address = self::normalize($address);
        $path = explode('?', $address)[0];

        if (preg_match(self::PROTECTED, $address)) {
            return null;
        }

        // MySQL сравнивает без учёта диакритики, поэтому точное совпадение проверяем сами.
        $found = self::query()->whereIn('from', array_unique([$address, $path]))->get()->keyBy('from');

        return $found->get($address) ?? $found->get($path);
    }

    public static function isProtected(string $address): bool
    {
        return (bool) preg_match(self::PROTECTED, self::normalize($address));
    }

    /** Вернёт ли цепочка переадресаций посетителя на тот адрес, с которого он ушёл. */
    public static function makesLoop(string $from, string $to, ?int $exceptId = null): bool
    {
        $from = self::normalize($from);

        for ($step = 0; $step < self::MAX_CHAIN; $step++) {
            if (($path = self::local($to)) === null) {
                return false;
            }

            $path = self::normalize($path);

            if ($path === $from || (! str_contains($from, '?') && explode('?', $path)[0] === $from)) {
                return true;
            }

            $next = self::match($path);

            if (! $next || $next->id === $exceptId) {
                return false;
            }

            $to = $next->to;
        }

        return true;
    }

    /** Куда отправить посетителя. Параметры адреса (метки рекламы) переходят вместе с ним. */
    public function target(string $query): string
    {
        // В заголовке Location допустимы только символы ASCII.
        $to = preg_replace_callback('/[^\x21-\x7E]+/', fn (array $match) => rawurlencode($match[0]), Subfolder::link($this->to));

        if ($query === '' || str_contains($this->from, '?') || str_contains($to, '?')) {
            return $to;
        }

        [$path, $hash] = explode('#', $to, 2) + [1 => ''];

        return $path.'?'.$query.($hash === '' ? '' : '#'.$hash);
    }
}
