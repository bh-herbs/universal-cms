<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Установка CMS</title>
    <style>
        * { box-sizing: border-box; }
        body { margin: 0; background: #f6f7f9; color: #1f2328; font: 16px/1.5 system-ui, -apple-system, "Segoe UI", Roboto, sans-serif; }
        .wrap { max-width: 640px; margin: 40px auto; padding: 0 16px; }
        .box { background: #fff; border: 1px solid #e5e7eb; border-radius: 12px; padding: 28px; margin-bottom: 20px; }
        h1 { margin: 0 0 6px; font-size: 26px; }
        h2 { margin: 0 0 16px; font-size: 18px; }
        p.lead { margin: 0 0 24px; color: #656d76; }
        label { display: block; font-weight: 600; font-size: 14px; margin: 14px 0 6px; }
        input, select { width: 100%; padding: 10px 12px; border: 1px solid #d0d7de; border-radius: 8px; font: inherit; }
        .row { display: grid; grid-template-columns: 2fr 1fr; gap: 12px; }
        .req { list-style: none; padding: 0; margin: 0; font-size: 14px; }
        .req li { padding: 3px 0; }
        .ok { color: #1a7f37; }
        .fail { color: #cf222e; }
        .warning { background: #fff8c5; border: 1px solid #d4a72c66; color: #7d4e00; border-radius: 8px; padding: 12px 16px; margin-top: 16px; font-size: 14px; }
        .errors { background: #ffebe9; border: 1px solid #ff818266; color: #cf222e; border-radius: 8px; padding: 12px 16px; margin-bottom: 20px; }
        button { margin-top: 24px; width: 100%; padding: 12px; border: 0; border-radius: 8px; background: #4f46e5; color: #fff; font: 600 16px system-ui, sans-serif; cursor: pointer; }
        button:disabled { background: #9ca3af; cursor: not-allowed; }
        .hint { font-size: 13px; color: #656d76; margin-top: 4px; }
    </style>
</head>
<body>
<div class="wrap">
    @php($ready = ! in_array(false, $requirements, true))

    <div class="box">
        <h1>Установка CMS</h1>
        <p class="lead">Три шага: проверка хостинга, база данных и администратор.</p>

        <h2>1. Проверка хостинга</h2>
        <ul class="req">
            @foreach ($requirements as $name => $passed)
                <li class="{{ $passed ? 'ok' : 'fail' }}">{{ $passed ? '✓' : '✗' }} {{ $name }}</li>
            @endforeach
        </ul>

        @if ($phpWarning = \App\Cms\PhpSecurity::warning())
            <div class="warning">{{ $phpWarning }}</div>
        @endif
    </div>

    <form method="POST" action="{{ route('install.store') }}" class="box">
        @csrf

        @if ($errors->any())
            <div class="errors">
                @foreach ($errors->all() as $error)
                    <div>{{ $error }}</div>
                @endforeach
            </div>
        @endif

        <h2>2. База данных</h2>
        <label for="db_connection">Тип базы</label>
        <select id="db_connection" name="db_connection">
            <option value="mysql" @selected(old('db_connection', 'mysql') === 'mysql')>MySQL</option>
            <option value="mariadb" @selected(old('db_connection') === 'mariadb')>MariaDB</option>
            <option value="sqlite" @selected(old('db_connection') === 'sqlite')>SQLite (файл, для небольших сайтов и проверки)</option>
        </select>

        <div class="row">
            <div>
                <label for="db_host">Сервер</label>
                <input id="db_host" name="db_host" value="{{ old('db_host', 'localhost') }}">
            </div>
            <div>
                <label for="db_port">Порт</label>
                <input id="db_port" name="db_port" value="{{ old('db_port', '3306') }}">
            </div>
        </div>
        <label for="db_database">Имя базы</label>
        <input id="db_database" name="db_database" value="{{ old('db_database') }}">
        <label for="db_username">Пользователь</label>
        <input id="db_username" name="db_username" value="{{ old('db_username') }}">
        <label for="db_password">Пароль</label>
        <input id="db_password" name="db_password" type="password">
        <div class="hint">Эти данные выдаёт хостинг в панели управления (раздел «Базы данных»). Для SQLite поля можно не заполнять.</div>

        <h2 style="margin-top: 28px">3. Сайт и администратор</h2>
        <label for="site_name">Название сайта</label>
        <input id="site_name" name="site_name" value="{{ old('site_name') }}" required>
        <label for="admin_name">Ваше имя</label>
        <input id="admin_name" name="admin_name" value="{{ old('admin_name') }}" required>
        <label for="admin_email">Email (логин в админку)</label>
        <input id="admin_email" name="admin_email" type="email" value="{{ old('admin_email') }}" required>
        <label for="admin_password">Пароль (не короче 8 символов)</label>
        <input id="admin_password" name="admin_password" type="password" required minlength="8">
        <label for="admin_password_confirmation">Пароль ещё раз</label>
        <input id="admin_password_confirmation" name="admin_password_confirmation" type="password" required minlength="8">

        <button type="submit" @disabled(! $ready)>{{ $ready ? 'Установить' : 'Сначала исправьте требования выше' }}</button>
    </form>
</div>
</body>
</html>
