@php($siteName = cms_setting('site_name', config('app.name')))
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ trim($__env->yieldContent('title')) ? trim($__env->yieldContent('title')).' — '.$siteName : $siteName }}</title>
    <meta name="description" content="{{ trim($__env->yieldContent('meta_description')) ?: cms_setting('site_description') }}">
    <link rel="stylesheet" href="{{ theme_asset('style.css') }}">
    @stack('head')
</head>
<body>
    <header class="site-header">
        <div class="container">
            <a class="logo" href="{{ url('/') }}">{{ $siteName }}</a>
            @include('theme::partials.menu', ['items' => cms_menu('main'), 'class' => 'main-menu'])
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
