@php
    $siteName = cms_setting('site_name', config('app.name'));
    $isHome = request()->is('/');
    $contacts = array_filter([theme_setting('contact_block'), theme_setting('phone'), theme_setting('email'), theme_setting('address')]);
    // Кнопка ведёт к контактам внизу главной, если владелец не указал другую ссылку.
    $button = theme_setting('button_url') ?? ($contacts ? ($isHome ? '' : url('/')).'#contacts' : null);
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
    <a class="skip" href="#main">{{ __('theme-landing::site.skip') }}</a>

    <header class="site-header">
        <div class="wrap">
            <a class="logo" href="{{ url('/') }}">{{ $siteName }}</a>
            <div class="header-side">
                @include('theme::partials.languages')
                @if ($button)
                    <a class="button button-small" href="{{ $button }}">{{ theme_setting('button_label') ?? __('theme-landing::site.contact') }}</a>
                @endif
            </div>
        </div>
    </header>

    <main id="main" @class(['wrap' => ! $__env->hasSection('full')])>
        @yield('full')
        @yield('content')
    </main>

    <footer class="site-footer">
        <div class="wrap">
            <p>© {{ date('Y') }} {{ $siteName }}</p>
            {{-- В шапке меню нет, поэтому ссылки главного меню переезжают в подвал. --}}
            @include('theme::partials.menu', ['items' => cms_menu('footer') ?: cms_menu('main'), 'class' => 'footer-menu'])
        </div>
    </footer>
</body>
</html>
