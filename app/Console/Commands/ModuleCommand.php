<?php

namespace App\Console\Commands;

use App\Cms\Modules\Module;
use App\Cms\Modules\ModuleManager;
use Illuminate\Console\Command;
use Throwable;

class ModuleCommand extends Command
{
    public function __construct()
    {
        $this->signature = 'cms:module
            {action=list : '.__('modules.console.action').'}
            {name? : '.__('modules.console.name').'}
            {--delete-files : '.__('modules.console.delete_files').'}';
        $this->description = __('modules.console.description');

        parent::__construct();
    }

    public function handle(ModuleManager $modules): int
    {
        $action = $this->argument('action');
        $name = (string) $this->argument('name');

        if ($action === 'list') {
            $this->table([
                __('modules.console.module'),
                __('modules.console.title'),
                __('modules.console.version'),
                __('modules.console.status'),
            ], collect($modules->all())
                ->map(fn (Module $module) => [
                    $module->name,
                    $module->title(),
                    $module->version(),
                    $modules->isEnabled($module->name) ? __('modules.console.enabled') : __('modules.console.disabled'),
                ])
                ->values()
                ->all());

            return self::SUCCESS;
        }

        if ($name === '') {
            $this->error(__('modules.console.name_required'));

            return self::FAILURE;
        }

        try {
            match ($action) {
                'enable' => $modules->enable($name),
                'disable' => $modules->disable($name),
                'uninstall' => $modules->uninstall($name, (bool) $this->option('delete-files')),
                'install' => $name = $modules->installFromZip($name)->name,
                default => throw new \InvalidArgumentException(__('modules.console.unknown_action', ['action' => $action])),
            };
        } catch (Throwable $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $this->info(__('modules.console.done', ['action' => $action, 'name' => $name]));

        return self::SUCCESS;
    }
}
