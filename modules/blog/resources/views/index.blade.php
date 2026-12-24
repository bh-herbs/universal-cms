@extends('theme::layouts.app')

@section('title', $category ? $category->name : __('blog::blog.title'))

@push('head')
    <link rel="alternate" type="application/rss+xml" title="{{ cms_setting('site_name') }}" href="{{ route('blog.feed') }}">
@endpush

@section('content')
    <section class="content">
        <h1>{{ $category ? $category->name : __('blog::blog.title') }}</h1>

        @forelse ($posts as $post)
            @include('blog::partials.card', ['post' => $post])
        @empty
            <p class="muted">{{ __('blog::blog.empty') }}</p>
        @endforelse

        {{ $posts->links('blog::partials.pagination') }}
    </section>
@endsection
