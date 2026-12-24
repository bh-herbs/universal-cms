@php($siteName = cms_setting('site_name', config('app.name')))
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    @include('theme::partials.head')
    <link rel="stylesheet" href="{{ theme_asset('style.css') }}">
    @stack('head')
</head>
<body>
    <header class="site-header">
        <div class="container">
            <a class="logo" href="{{ url('/') }}">{{ $siteName }}</a>
            @include('theme::partials.menu', ['items' => cms_menu('main'), 'class' => 'main-menu'])
            @includeIf('search::form')
            @include('theme::partials.languages')
        </div>
    </header>

    <main class="container">
        @yield('content')
    </main>

    <footer class="site-footer">
        <div class="container">
            @include('theme::partials.menu', ['items' => cms_menu('footer'), 'class' => 'footer-menu'])
            <p class="muted">© {{ date('Y') }} {{ $siteName }}</p>
        </div>
    </footer>
</body>
</html>
