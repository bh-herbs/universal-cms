<?php

namespace App\Console\Commands;

use App\Cms\Install\Installer;
use Illuminate\Console\Command;

/**
 * Установка из командной строки (для VPS и автоматизации). Подключение к базе берётся из .env.
 */
class InstallCommand extends Command
{
    protected $signature = 'cms:install
        {--site-name= : название сайта}
        {--admin-name= : имя администратора}
        {--admin-email= : email администратора}
        {--admin-password= : пароль администратора}';

    protected $description = 'Установить CMS: таблицы, администратор, модули по умолчанию';

    public function handle(Installer $installer): int
    {
        if (Installer::isInstalled()) {
            $this->warn('CMS уже установлена');

            return self::SUCCESS;
        }

        $user = $installer->install([
            'site_name' => $this->option('site-name') ?: $this->ask('Название сайта', 'Мой сайт'),
            'admin_name' => $this->option('admin-name') ?: $this->ask('Имя администратора', 'Администратор'),
            'admin_email' => $this->option('admin-email') ?: $this->ask('Email администратора'),
            'admin_password' => $this->option('admin-password') ?: $this->secret('Пароль администратора'),
        ]);

        Installer::markInstalled();

        $this->info("Готово. Войдите в админку /admin как {$user->email}");

        return self::SUCCESS;
    }
}
