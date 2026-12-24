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
    $buttonLabel = theme_setting('button_label') ?? __('theme-landing::site.contact');
    $benefits = theme_setting('benefits');
    $works = theme_setting('works_block');
    $facts = theme_setting('facts');
    $reviews = array_filter(theme_setting('reviews'), fn (array $review) => $review['text'] && $review['author']);
@endphp

@section('full')
    <section class="intro wrap">
        <div class="intro-text">
            <h1>{{ theme_setting('hero_title') ?? cms_setting('site_name', config('app.name')) }}</h1>
            @if ($text = theme_setting('hero_text') ?? cms_setting('site_description'))
                <p class="lead">{!! nl2br(e($text)) !!}</p>
            @endif
            @if ($button)
                <p class="intro-actions">
                    <a class="button" href="{{ $button }}">{{ $buttonLabel }}</a>
                    @if ($contactDetails['phone'] ?? null)
                        <a class="phone" href="tel:{{ preg_replace('/[^+\d]/', '', $contactDetails['phone']) }}">{{ $contactDetails['phone'] }}</a>
                    @endif
                </p>
            @endif
        </div>
        <div class="intro-visual">
            @if ($image = theme_setting('hero_image'))
                <img src="{{ $image }}" alt="{{ theme_setting('hero_image_alt') }}" fetchpriority="high">
            @else
                <svg viewBox="0 0 400 480" aria-hidden="true" preserveAspectRatio="xMidYMid slice"><rect width="400" height="480" class="shape-1"/><circle cx="270" cy="170" r="110" class="shape-2"/><path d="M0 480V330c90-60 190-60 400 40v110z" class="shape-3"/></svg>
            @endif
        </div>
    </section>

    @if ($benefits)
        <section class="benefits wrap" aria-labelledby="benefits-title">
            <h2 id="benefits-title">{{ theme_setting('benefits_title') ?? __('theme-landing::site.benefits') }}</h2>
            <div class="benefit-cards count-{{ count($benefits) }}">
                @foreach ($benefits as $benefit)
                    <article class="benefit">
                        <svg viewBox="0 0 24 24" aria-hidden="true"><path d="{{ ['M4 12.5 9.5 18 20 6.5', 'M12 3v18M3 12h18', 'M4 17 10 11l4 4 6-8'][$loop->index % 3] }}"/></svg>
                        <h3>{{ $benefit['title'] }}</h3>
                        @if ($benefit['text'])
                            <p>{!! nl2br(e($benefit['text'])) !!}</p>
                        @endif
                    </article>
                @endforeach
            </div>
        </section>
    @endif

    @if ($works)
        <section class="works" aria-labelledby="works-title">
            <div class="wrap">
                <h2 id="works-title">{{ theme_setting('works_title') ?? __('theme-landing::site.works') }}</h2>
                {{ $works }}
            </div>
        </section>
    @endif

    @if ($facts || $reviews)
        <section class="trust wrap">
            @if ($facts)
                <h2 class="visually-hidden">{{ __('theme-landing::site.facts') }}</h2>
                <dl class="facts">
                    @foreach ($facts as $fact)
                        <div><dt>{{ $fact['label'] }}</dt><dd>{{ $fact['value'] }}</dd></div>
                    @endforeach
                </dl>
            @endif
            @if ($reviews)
                <h2>{{ __('theme-landing::site.reviews') }}</h2>
                <div class="reviews">
                    @foreach ($reviews as $review)
                        <figure>
                            <blockquote>{!! nl2br(e($review['text'])) !!}</blockquote>
                            <figcaption>{{ $review['author'] }}</figcaption>
                        </figure>
                    @endforeach
                </div>
            @endif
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
                <div class="contacts-text">
                    <h2 id="contacts-title">{{ theme_setting('contact_title') ?? __('theme-landing::site.contacts') }}</h2>
                    @if ($text = theme_setting('contact_text'))
                        <p class="lead">{!! nl2br(e($text)) !!}</p>
                    @endif
                    @include('theme::partials.contacts', ['details' => $contactDetails, 'theme' => 'landing'])
                </div>
                {{ $form }}
            </div>
        </section>
    @endif
@endsection
