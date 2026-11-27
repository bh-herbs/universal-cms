<?php

namespace App\Filament\Widgets;

use App\Cms\PhpSecurity;
use Filament\Widgets\Widget;

/**
 * Предупреждение на главной админки, если PHP на хостинге без последних исправлений безопасности.
 */
class PhpSecurityWarning extends Widget
{
    protected string $view = 'filament.widgets.php-security-warning';

    protected int|string|array $columnSpan = 'full';

    protected static ?int $sort = -10;

    // Предупреждение должно быть видно сразу, без отложенной загрузки.
    protected static ?bool $isLazyLoaded = false;

    public static function canView(): bool
    {
        return PhpSecurity::warning() !== null && (bool) auth()->user()?->hasPermission('settings.manage');
    }

    protected function getViewData(): array
    {
        return ['message' => PhpSecurity::warning()];
    }
}
