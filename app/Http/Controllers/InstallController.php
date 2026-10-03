<?php

namespace App\Http\Controllers;

use App\Cms\Install\EnvWriter;
use App\Cms\Install\Installer;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Throwable;

/**
 * Веб-установщик: проверка хостинга, подключение к базе, создание администратора.
 */
class InstallController
{
    public function show(): View|RedirectResponse
    {
        if (Installer::isInstalled()) {
            return redirect('/');
        }

        return view('cms.install', ['requirements' => Installer::requirements()]);
    }

    public function store(Request $request, Installer $installer): RedirectResponse
    {
        abort_if(Installer::isInstalled(), 404);

        $data = $request->validate([
            'site_name' => ['required', 'string', 'max:255'],
            'db_connection' => ['required', 'in:mysql,mariadb,sqlite'],
            'db_host' => ['required_unless:db_connection,sqlite', 'nullable', 'string', 'max:255'],
            'db_port' => ['nullable', 'integer'],
            'db_database' => ['required_unless:db_connection,sqlite', 'nullable', 'string', 'max:255'],
            'db_username' => ['required_unless:db_connection,sqlite', 'nullable', 'string', 'max:255'],
            'db_password' => ['nullable', 'string', 'max:255'],
            'admin_name' => ['required', 'string', 'max:255'],
            'admin_email' => ['required', 'email', 'max:255'],
            'admin_password' => ['required', 'string', 'min:8', 'confirmed'],
        ]);

        $env = $this->connect($data);

        config(['app.url' => $request->getSchemeAndHttpHost().$request->getBasePath()]);

        $user = $installer->install([
            'site_name' => $data['site_name'],
            'admin_name' => $data['admin_name'],
            'admin_email' => $data['admin_email'],
            'admin_password' => $data['admin_password'],
        ]);

        // .env пишем последним: если запрос прервётся раньше, настройки останутся прежними и установку можно повторить.
        (new EnvWriter(app()->environmentFilePath()))->set($env + [
            'APP_NAME' => $data['site_name'],
            'APP_URL' => $request->getSchemeAndHttpHost().$request->getBasePath(),
            'APP_ENV' => 'production',
            'APP_DEBUG' => false,
            'SESSION_COOKIE' => config('session.cookie'),
        ]);

        Installer::markInstalled();
        Auth::login($user);

        return redirect('/admin');
    }

    /**
     * Проверяет подключение к базе и переключает на неё текущий запрос.
     *
     * @return array<string, string|int|null> значения для .env
     */
    protected function connect(array $data): array
    {
        $driver = $data['db_connection'];

        if ($driver === 'sqlite') {
            $path = config('cms.sqlite_path');

            if (! file_exists($path)) {
                touch($path);
            }

            $env = ['DB_CONNECTION' => 'sqlite', 'DB_DATABASE' => $path];
            config(['database.connections.sqlite.database' => $path]);
        } else {
            $env = [
                'DB_CONNECTION' => $driver,
                'DB_HOST' => $data['db_host'],
                'DB_PORT' => $data['db_port'] ?: 3306,
                'DB_DATABASE' => $data['db_database'],
                'DB_USERNAME' => $data['db_username'],
                'DB_PASSWORD' => $data['db_password'] ?? '',
            ];

            config(["database.connections.{$driver}" => array_merge(config("database.connections.{$driver}"), [
                'host' => $env['DB_HOST'],
                'port' => $env['DB_PORT'],
                'database' => $env['DB_DATABASE'],
                'username' => $env['DB_USERNAME'],
                'password' => $env['DB_PASSWORD'],
            ])]);
        }

        config(['database.default' => $driver]);
        DB::purge($driver);

        try {
            DB::connection($driver)->getPdo();
        } catch (Throwable $e) {
            throw ValidationException::withMessages([
                'db_database' => 'Не удалось подключиться к базе данных: '.$e->getMessage(),
            ]);
        }

        return $env;
    }
}
