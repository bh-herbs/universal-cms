<?php

namespace App\Cms\Update;

use App\Cms\Hooks;
use App\Cms\Modules\ModuleManager;
use App\Cms\Settings;
use App\Models\ModuleRecord;
use Illuminate\Support\Facades\Artisan;

/** Последний шаг обновления: его выполняет уже новая версия CMS, до открытия сайта. */
class AfterUpdate
{
    public function __construct(protected ModuleManager $modules, protected Settings $settings, protected Hooks $hooks) {}

    public function handle(string $from, string $to): void
    {
        foreach ($this->modules->enabled() as $module) {
            ModuleRecord::query()->where('name', $module->name)->update(['version' => $module->version()]);
        }

        Artisan::call('cache:clear');
        $this->modules->flush();
        $this->settings->flush();

        // Ошибка в чужом обработчике не повод возвращать прежнюю версию: всё остальное уже сделано.
        rescue(fn () => $this->hooks->fire('cms.updated', $from, $to));
        rescue(fn () => $this->hooks->fire('content.changed', null));
    }
}
