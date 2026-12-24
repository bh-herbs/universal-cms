@extends('theme::layouts.app')

@php
    $contactDetails = array_filter([
        'phone' => theme_setting('phone'),
        'email' => theme_setting('email'),
        'address' => theme_setting('address'),
        'hours' => theme_setting('hours'),
    ]);
    $form = theme_setting('contact_block');
    $button = theme_setting('button_url') ?? ($form || $contactDetails ? '#contacts' : null);
    $services = theme_setting('services');
    $aboutText = theme_setting('about_text');
    $aboutImage = theme_setting('about_image');
    $facts = theme_setting('facts');
@endphp

@section('full')
    <section class="intro">
        <div class="wrap">
            <div class="intro-text">
                <h1>{{ theme_setting('hero_title') ?? cms_setting('site_name', config('app.name')) }}</h1>
                @if ($text = theme_setting('hero_text') ?? cms_setting('site_description'))
                    <p class="lead">{!! nl2br(e($text)) !!}</p>
                @endif
                @if ($button)
                    <a class="button" href="{{ $button }}">{{ theme_setting('button_label') ?? __('theme-corporate::site.contact') }}</a>
                @endif
            </div>
            <div class="intro-visual">
                @if ($image = theme_setting('hero_image'))
                    <img src="{{ $image }}" alt="{{ theme_setting('hero_image_alt') }}" fetchpriority="high">
                @else
                    <svg viewBox="0 0 480 360" aria-hidden="true" preserveAspectRatio="xMidYMid slice"><path class="shape-1" d="M0 0h480v360H0z"/><path class="shape-2" d="M60 360V150l120-60v270zM330 360V60l110 40v260z"/><path class="shape-3" d="M190 360V30h130v330z"/></svg>
                @endif
            </div>
        </div>
    </section>

    @if ($services)
        <section class="services wrap" id="services" aria-labelledby="services-title">
            <div class="section-head">
                <h2 id="services-title">{{ theme_setting('services_title') ?? __('theme-corporate::site.services') }}</h2>
                @if ($text = theme_setting('services_text'))
                    <p>{!! nl2br(e($text)) !!}</p>
                @endif
            </div>
            <ul>
                @foreach ($services as $service)
                    <li>
                        <h3>{{ $service['title'] }}</h3>
                        <div>
                            @if ($service['text'])
                                <p>{!! nl2br(e($service['text'])) !!}</p>
                            @endif
                            @if ($service['url'])
                                <a href="{{ $service['url'] }}">{{ __('theme-corporate::site.more') }}<span class="visually-hidden">: {{ $service['title'] }}</span></a>
                            @endif
                        </div>
                    </li>
                @endforeach
            </ul>
        </section>
    @endif

    @if ($aboutText || $aboutImage || $facts)
        <section class="about" id="about" aria-labelledby="about-title">
            <div class="wrap">
                @if ($aboutImage)
                    <img src="{{ $aboutImage }}" alt="{{ theme_setting('about_image_alt') }}" loading="lazy">
                @endif
                <div class="about-text">
                    <h2 id="about-title">{{ theme_setting('about_title') ?? __('theme-corporate::site.about') }}</h2>
                    @if ($aboutText)
                        <p>{!! nl2br(e($aboutText)) !!}</p>
                    @endif
                    @if ($facts)
                        <dl class="facts" aria-label="{{ __('theme-corporate::site.facts') }}">
                            @foreach ($facts as $fact)
                                <div><dt>{{ $fact['label'] }}</dt><dd>{{ $fact['value'] }}</dd></div>
                            @endforeach
                        </dl>
                    @endif
                </div>
            </div>
        </section>
    @endif

    {{-- Блоки модулей: последние записи блога и другие. --}}
    @foreach (cms_filter('home.blocks', []) as $block)
        @php($html = trim((string) value($block)))
        @if ($html !== '')
            <div class="wrap module-block">{!! $html !!}</div>
        @endif
    @endforeach

    @if ($form || $contactDetails)
        <section class="contacts" id="contacts" aria-labelledby="contacts-title">
            <div class="wrap">
                <div>
                    <h2 id="contacts-title">{{ theme_setting('contact_title') ?? __('theme-corporate::site.contacts') }}</h2>
                    @if ($text = theme_setting('contact_text'))
                        <p class="lead">{!! nl2br(e($text)) !!}</p>
                    @endif
                    @include('theme::partials.contacts', ['details' => $contactDetails, 'theme' => 'corporate'])
                </div>
                {{ $form }}
            </div>
        </section>
    @endif
@endsection
