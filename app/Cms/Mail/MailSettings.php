<?php

namespace App\Cms\Mail;

use App\Cms\Settings;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Mail;

/**
 * Почта сайта (SMTP), которую настраивают в админке. Хранится в общих настройках под ключом "mail",
 * пароль зашифрован ключом APP_KEY. Пока в админке ничего не задано или выбрано "env", действуют значения MAIL_* из .env.
 */
class MailSettings
{
    public const KEY = 'mail';

    /** Соединение с почтовым сервером не должно съедать всё время запроса (на хостинге 30 секунд). */
    protected const TIMEOUT = 8;

    /** @var array<string, mixed> настройки почты из .env, какими они были до apply() */
    protected array $env;

    public function __construct(protected Settings $settings)
    {
        $this->env = config('mail');
    }

    /** Настроена ли почта в .env: так делают на VPS. */
    public function envConfigured(): bool
    {
        return ! in_array($this->env['default'] ?? null, [null, '', 'log'], true);
    }

    /** Уйдёт ли письмо получателю. Без настройки Laravel только записывает письма в лог. */
    public static function configured(): bool
    {
        return ! in_array(config('mail.default'), [null, '', 'log'], true);
    }

    /** @return array<string, mixed> настройки без пароля: их можно показывать в форме */
    public function values(): array
    {
        $saved = $this->saved();
        unset($saved['password']);

        return $saved;
    }

    /** Есть ли сохранённый пароль, который удаётся прочитать. */
    public function hasPassword(): bool
    {
        return $this->password() !== null;
    }

    /** Пароль сохранён, но APP_KEY с тех пор сменился, и его нужно ввести заново. */
    public function passwordIsLost(): bool
    {
        return isset($this->saved()['password']) && ! $this->hasPassword();
    }

    /** @param  array<string, mixed>  $values  пустой пароль оставляет прежний */
    public function save(array $values): void
    {
        $password = (string) ($values['password'] ?? '');
        $values['password'] = match (true) {
            blank($values['username'] ?? null) => null,
            $password !== '' => Crypt::encryptString($password),
            default => $this->saved()['password'] ?? null,
        };

        $this->settings->set([self::KEY => array_filter($values, fn ($value) => $value !== null && $value !== '')]);
        $this->apply();
    }

    /** Переносит настройки из админки в конфигурацию Laravel. */
    public function apply(): void
    {
        $saved = $this->saved();
        config(['mail' => $this->env]);
        Mail::purge('smtp');

        if (($saved['mailer'] ?? 'env') === 'none') {
            config(['mail.default' => 'log']);
        }

        if (($saved['mailer'] ?? null) !== 'smtp' || blank($saved['host'] ?? null)) {
            return;
        }

        $encryption = $saved['encryption'] ?? 'tls';

        config([
            'mail.default' => 'smtp',
            'mail.mailers.smtp' => [
                'transport' => 'smtp',
                'scheme' => $encryption === 'ssl' ? 'smtps' : 'smtp',
                'host' => $saved['host'],
                'port' => (int) ($saved['port'] ?? 587),
                'username' => $saved['username'] ?? null,
                'password' => $this->password(),
                'timeout' => self::TIMEOUT,
                'require_tls' => $encryption === 'tls',
                'auto_tls' => $encryption !== 'none',
                'local_domain' => parse_url((string) config('app.url'), PHP_URL_HOST) ?: null,
            ],
            'mail.from' => [
                'address' => $saved['from_address'] ?? config('mail.from.address'),
                'name' => ($saved['from_name'] ?? null) ?: $this->settings->get('site_name', config('app.name')),
            ],
        ]);
    }

    /** @return array<string, mixed> */
    protected function saved(): array
    {
        $saved = $this->settings->get(self::KEY);

        return is_array($saved) ? $saved : [];
    }

    protected function password(): ?string
    {
        try {
            return isset($this->saved()['password']) ? Crypt::decryptString($this->saved()['password']) : null;
        } catch (DecryptException) {
            return null;
        }
    }
}
