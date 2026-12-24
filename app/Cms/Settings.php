<?php

namespace App\Cms;

use App\Cms\Install\Installer;
use App\Models\Setting;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Настройки сайта (ключ => значение), хранятся в таблице settings и кэшируются.
 */
class Settings
{
    protected const CACHE_KEY = 'cms.settings';

    protected ?array $values = null;

    public function all(): array
    {
        if ($this->values !== null) {
            return $this->values;
        }

        if (! Installer::isInstalled()) {
            return [];
        }

        try {
            // Язык сайта нужен раньше, чем Laravel привязывает модели к базе, поэтому берём таблицу напрямую.
            return $this->values = Cache::rememberForever(self::CACHE_KEY, fn () => DB::table((new Setting)->getTable())
                ->pluck('value', 'key')
                ->map(fn ($value) => json_decode((string) $value, true))
                ->all());
        } catch (Throwable) {
            // База недоступна: показываем сайт с настройками по умолчанию.
            return [];
        }
    }

    /** Язык страницы, если он не основной: настройки с переводом отдаём на нём. */
    protected ?string $language = null;

    public function useLanguage(?string $language): void
    {
        $this->language = $language;
    }

    /** Под каким ключом лежит перевод настройки. */
    public static function translatedKey(string $key, string $language): string
    {
        return $key.'@'.$language;
    }

    public function get(string $key, mixed $default = null): mixed
    {
        $value = $this->all()[$key] ?? null;
        $translated = $this->language === null ? null : $this->all()[self::translatedKey($key, $this->language)] ?? null;

        // Настройки темы лежат одним массивом: переводим только те поля, которые заполнены.
        if (is_array($value) && is_array($translated)) {
            return array_filter($translated, fn ($item) => filled($item)) + $value;
        }

        return (filled($translated) ? $translated : $value) ?? $default;
    }

    /** @param  array<string, mixed>  $values */
    public function set(array $values): void
    {
        foreach ($values as $key => $value) {
            Setting::query()->updateOrCreate(['key' => $key], ['value' => $value]);
        }

        $this->flush();
    }

    public function flush(): void
    {
        Cache::forget(self::CACHE_KEY);
        $this->values = null;
    }
}
