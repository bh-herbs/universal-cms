<!DOCTYPE html>
<html lang="{{ $locales->current() }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ __('install.title') }}</title>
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
        .languages { display: flex; gap: 14px; justify-content: flex-end; margin: 0 4px 12px; font-size: 14px; }
        .languages a { color: #4f46e5; }
        .hint { font-size: 13px; color: #656d76; margin-top: 4px; }
    </style>
</head>
<body>
<div class="wrap">
    <nav class="languages" aria-label="{{ __('install.language') }}">
        @foreach ($locales->all() as $code => $title)
            @if ($code === $locales->current())
                <strong lang="{{ $code }}">{{ $title }}</strong>
            @else
                <a href="{{ route('install.show', ['lang' => $code]) }}" lang="{{ $code }}" hreflang="{{ $code }}">{{ $title }}</a>
            @endif
        @endforeach
    </nav>

    @php($ready = ! in_array(false, $requirements, true))

    <div class="box">
        <h1>{{ __('install.title') }}</h1>
        <p class="lead">{{ __('install.lead') }}</p>

        <h2>{{ __('install.steps.hosting') }}</h2>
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
        <input type="hidden" name="locale" value="{{ $locales->current() }}">

        @if ($errors->any())
            <div class="errors">
                @foreach ($errors->all() as $error)
                    <div>{{ $error }}</div>
                @endforeach
            </div>
        @endif

        <h2>{{ __('install.steps.database') }}</h2>
        <label for="db_connection">{{ __('install.fields.db_connection') }}</label>
        <select id="db_connection" name="db_connection">
            <option value="mysql" @selected(old('db_connection', 'mysql') === 'mysql')>MySQL</option>
            <option value="mariadb" @selected(old('db_connection') === 'mariadb')>MariaDB</option>
            <option value="sqlite" @selected(old('db_connection') === 'sqlite')>{{ __('install.sqlite') }}</option>
        </select>

        <div class="row">
            <div>
                <label for="db_host">{{ __('install.fields.db_host') }}</label>
                <input id="db_host" name="db_host" value="{{ old('db_host', 'localhost') }}">
            </div>
            <div>
                <label for="db_port">{{ __('install.fields.db_port') }}</label>
                <input id="db_port" name="db_port" value="{{ old('db_port', '3306') }}">
            </div>
        </div>
        <label for="db_database">{{ __('install.fields.db_database') }}</label>
        <input id="db_database" name="db_database" value="{{ old('db_database') }}">
        <label for="db_username">{{ __('install.fields.db_username') }}</label>
        <input id="db_username" name="db_username" value="{{ old('db_username') }}">
        <label for="db_password">{{ __('install.fields.db_password') }}</label>
        <input id="db_password" name="db_password" type="password">
        <div class="hint">{{ __('install.database_hint') }}</div>

        <h2 style="margin-top: 28px">{{ __('install.steps.site') }}</h2>
        <label for="site_name">{{ __('install.fields.site_name') }}</label>
        <input id="site_name" name="site_name" value="{{ old('site_name') }}" required>
        <label for="admin_name">{{ __('install.fields.admin_name') }}</label>
        <input id="admin_name" name="admin_name" value="{{ old('admin_name') }}" required>
        <label for="admin_email">{{ __('install.fields.admin_email') }}</label>
        <input id="admin_email" name="admin_email" type="email" value="{{ old('admin_email') }}" required>
        <label for="admin_password">{{ __('install.fields.admin_password') }}</label>
        <input id="admin_password" name="admin_password" type="password" required minlength="8">
        <label for="admin_password_confirmation">{{ __('install.fields.admin_password_confirmation') }}</label>
        <input id="admin_password_confirmation" name="admin_password_confirmation" type="password" required minlength="8">

        <button type="submit" @disabled(! $ready)>{{ $ready ? __('install.submit') : __('install.not_ready') }}</button>
    </form>
</div>
</body>
</html>
