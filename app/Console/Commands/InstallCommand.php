<?php

namespace App\Console\Commands;

use App\Cms\Install\Installer;
use App\Cms\Locales;
use Illuminate\Console\Command;

/**
 * Установка из командной строки (для VPS и автоматизации). Подключение к базе берётся из .env.
 */
class InstallCommand extends Command
{
    public function __construct(Locales $locales)
    {
        $this->signature = 'cms:install
            {--locale= : '.__('install.console.locale', ['locales' => implode(', ', array_keys($locales->all()))]).'}
            {--site-name= : '.__('install.console.site_name').'}
            {--admin-name= : '.__('install.console.admin_name').'}
            {--admin-email= : '.__('install.console.admin_email').'}
            {--admin-password= : '.__('install.console.admin_password').'}';
        $this->description = __('install.console.description');

        parent::__construct();
    }

    public function handle(Installer $installer, Locales $locales): int
    {
        if (Installer::isInstalled()) {
            $this->warn(__('install.console.already_installed'));

            return self::SUCCESS;
        }

        $locale = $this->option('locale') ?: $locales->current();

        if (! $locales->has($locale)) {
            $this->error(__('install.console.unknown_locale', [
                'locale' => $locale,
                'locales' => implode(', ', array_keys($locales->all())),
            ]));

            return self::FAILURE;
        }

        // Вопросы и ответы дальше — на выбранном языке.
        $locales->use($locale);

        $user = $installer->install([
            'locale' => $locale,
            'site_name' => $this->option('site-name') ?: $this->ask(__('install.console.ask_site_name'), __('install.console.default_site_name')),
            'admin_name' => $this->option('admin-name') ?: $this->ask(__('install.console.ask_admin_name'), __('install.starter.admin')),
            'admin_email' => $this->option('admin-email') ?: $this->ask(__('install.console.ask_admin_email')),
            'admin_password' => $this->option('admin-password') ?: $this->secret(__('install.console.ask_admin_password')),
        ]);

        Installer::markInstalled();

        $this->info(__('install.console.done', ['email' => $user->email]));

        return self::SUCCESS;
    }
}
