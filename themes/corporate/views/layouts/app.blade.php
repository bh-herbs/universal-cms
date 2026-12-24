@php
    $siteName = cms_setting('site_name', config('app.name'));
    $phone = theme_setting('phone');
    $email = theme_setting('email');
    $details = array_filter(['address' => theme_setting('address'), 'phone' => $phone, 'email' => $email, 'hours' => theme_setting('hours')]);
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    @include('theme::partials.head')
    <meta name="color-scheme" content="light dark">
    <link rel="stylesheet" href="{{ theme_asset('style.css') }}">
    @stack('head')
</head>
<body>
    <a class="skip" href="#main">{{ __('theme-corporate::site.skip') }}</a>

    <header class="site-header">
        @if ($phone || $email)
            <div class="top-line">
                <div class="wrap">
                    @if ($phone)
                        <a href="tel:{{ preg_replace('/[^+\d]/', '', $phone) }}">{{ $phone }}</a>
                    @endif
                    @if ($email)
                        <a href="mailto:{{ $email }}">{{ $email }}</a>
                    @endif
                </div>
            </div>
        @endif
        <div class="wrap header-main">
            <a class="logo" href="{{ url('/') }}">{{ $siteName }}</a>
            @include('theme::partials.menu', ['items' => cms_menu('main'), 'class' => 'main-menu'])
            @includeIf('search::form')
            @include('theme::partials.languages')
        </div>
    </header>

    <main id="main" @class(['wrap' => ! $__env->hasSection('full')])>
        @yield('full')
        @yield('content')
    </main>

    <footer class="site-footer">
        <div class="wrap">
            <div>
                <p class="logo">{{ $siteName }}</p>
                @if (cms_setting('site_description'))
                    <p>{{ cms_setting('site_description') }}</p>
                @endif
                <p>© {{ date('Y') }}</p>
            </div>
            @include('theme::partials.menu', ['items' => cms_menu('footer') ?: cms_menu('main'), 'class' => 'footer-menu'])
            @include('theme::partials.contacts', ['details' => $details, 'theme' => 'corporate'])
        </div>
    </footer>
</body>
</html>
