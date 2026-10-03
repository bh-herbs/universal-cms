<?php

namespace App\Console\Commands;

use App\Cms\Modules\Module;
use App\Cms\Modules\ModuleManager;
use Illuminate\Console\Command;
use Throwable;

class ModuleCommand extends Command
{
    protected $signature = 'cms:module
        {action=list : list, enable, disable, uninstall или install}
        {name? : имя модуля или путь к zip-архиву для install}
        {--delete-files : при uninstall также удалить папку модуля}';

    protected $description = 'Управление модулями CMS';

    public function handle(ModuleManager $modules): int
    {
        $action = $this->argument('action');
        $name = (string) $this->argument('name');

        if ($action === 'list') {
            $this->table(['Модуль', 'Название', 'Версия', 'Состояние'], collect($modules->all())
                ->map(fn (Module $module) => [
                    $module->name,
                    $module->title(),
                    $module->version(),
                    $modules->isEnabled($module->name) ? 'включён' : 'выключен',
                ])
                ->values()
                ->all());

            return self::SUCCESS;
        }

        if ($name === '') {
            $this->error('Укажите имя модуля');

            return self::FAILURE;
        }

        try {
            match ($action) {
                'enable' => $modules->enable($name),
                'disable' => $modules->disable($name),
                'uninstall' => $modules->uninstall($name, (bool) $this->option('delete-files')),
                'install' => $name = $modules->installFromZip($name)->name,
                default => throw new \InvalidArgumentException("Неизвестное действие: {$action}"),
            };
        } catch (Throwable $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $this->info("Готово: {$action} {$name}");

        return self::SUCCESS;
    }
}
