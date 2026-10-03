@extends('theme::layouts.app')

@section('title', $category ? $category->name : 'Блог')

@push('head')
    <link rel="alternate" type="application/rss+xml" title="{{ cms_setting('site_name') }}" href="{{ route('blog.feed') }}">
@endpush

@section('content')
    <section class="content">
        <h1>{{ $category ? $category->name : 'Блог' }}</h1>

        @forelse ($posts as $post)
            @include('blog::partials.card', ['post' => $post])
        @empty
            <p class="muted">Записей пока нет.</p>
        @endforelse

        {{ $posts->links('blog::partials.pagination') }}
    </section>
@endsection
