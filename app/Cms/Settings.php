<?php

namespace App\Cms;

use App\Cms\Install\Installer;
use App\Models\Setting;
use Illuminate\Support\Facades\Cache;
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
            return $this->values = Cache::rememberForever(self::CACHE_KEY, fn () => Setting::query()->pluck('value', 'key')->all());
        } catch (Throwable) {
            // База недоступна: показываем сайт с настройками по умолчанию.
            return [];
        }
    }

    public function get(string $key, mixed $default = null): mixed
    {
        return $this->all()[$key] ?? $default;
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
