@extends('theme::layouts.app')

@section('content')
    <section class="hero">
        <h1>{{ cms_setting('site_name', config('app.name')) }}</h1>
        @if (cms_setting('site_description'))
            <p>{{ cms_setting('site_description') }}</p>
        @endif
    </section>

    {{-- Модули добавляют сюда свои блоки через фильтр "home.blocks". --}}
    @foreach (cms_filter('home.blocks', []) as $block)
        {!! value($block) !!}
    @endforeach
@endsection
