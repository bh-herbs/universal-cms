<?php

namespace App\Filament\Widgets;

use App\Cms\Modules\ModuleManager;
use Filament\Widgets\Widget;

/**
 * Предупреждение на главной админки, если включённый модуль не загрузился и был пропущен.
 */
class ModuleFailuresWarning extends Widget
{
    protected string $view = 'filament.widgets.module-failures-warning';

    protected int|string|array $columnSpan = 'full';

    protected static ?int $sort = -11;

    // Предупреждение должно быть видно сразу, без отложенной загрузки.
    protected static ?bool $isLazyLoaded = false;

    public static function canView(): bool
    {
        return app(ModuleManager::class)->failures() !== [] && (bool) auth()->user()?->hasPermission('modules.manage');
    }

    protected function getViewData(): array
    {
        $modules = app(ModuleManager::class);

        return [
            'failures' => collect($modules->failures())
                ->mapWithKeys(fn (string $reason, string $name) => [$modules->find($name)?->title() ?? $name => $reason])
                ->all(),
        ];
    }
}
