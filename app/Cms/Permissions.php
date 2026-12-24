<?php

namespace App\Cms;

use App\Cms\Modules\ModuleManager;

/**
 * Реестр прав. Ядро объявляет свои права здесь, модули — в module.json ("permissions").
 */
class Permissions
{
    public const CORE = ['admin.access', 'users.manage', 'modules.manage', 'settings.manage', 'media.manage', 'menus.manage', 'cms.update'];

    public function __construct(
        protected ModuleManager $modules,
        protected Hooks $hooks,
    ) {}

    /** @return array<string, string> ключ права => описание */
    public function all(): array
    {
        $core = [];

        foreach (self::CORE as $permission) {
            $core[$permission] = __('permissions.'.$permission);
        }

        return $this->hooks->filter('permissions', $core + $this->modules->permissions());
    }
}
