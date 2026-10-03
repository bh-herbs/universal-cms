<?php

namespace App\Cms\Filament;

use Illuminate\Auth\Access\Response;
use Illuminate\Database\Eloquent\Model;
use UnitEnum;

/**
 * Доступ к ресурсу админки по одному праву CMS. Ресурс объявляет:
 *
 *   protected static string $permission = 'pages.manage';
 */
trait ChecksPermission
{
    public static function getAuthorizationResponse(string|UnitEnum $action, ?Model $record = null): Response
    {
        return auth()->user()?->hasPermission(static::$permission)
            ? Response::allow()
            : Response::deny();
    }
}
