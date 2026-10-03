<?php

namespace App\Cms;

use App\Cms\Modules\ModuleManager;

/**
 * Реестр прав. Ядро объявляет свои права здесь, модули — в module.json ("permissions").
 */
class Permissions
{
    public const CORE = [
        'admin.access' => 'Доступ в админку',
        'users.manage' => 'Пользователи и роли',
        'modules.manage' => 'Модули и темы',
        'settings.manage' => 'Настройки сайта',
        'media.manage' => 'Медиафайлы',
        'menus.manage' => 'Меню',
    ];

    public function __construct(
        protected ModuleManager $modules,
        protected Hooks $hooks,
    ) {}

    /** @return array<string, string> ключ права => описание */
    public function all(): array
    {
        return $this->hooks->filter('permissions', self::CORE + $this->modules->permissions());
    }
}
