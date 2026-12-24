@extends('theme::layouts.app')

@section('title', $post->meta_title ?: $post->title)
@section('meta_description', (string) ($post->meta_description ?: $post->excerpt))
@section('canonical', $post->url())
@section('meta_type', 'article')
@section('meta_image', (string) $post->coverUrl())
@section('meta_published', $post->published_at->toAtomString())

@section('content')
    <article class="content">
        <p class="muted">
            <time datetime="{{ $post->published_at->toAtomString() }}">{{ cms_date($post->published_at, __('blog::blog.date_format')) }}</time>
            @if ($post->category)
                · <a href="{{ $post->category->url() }}">{{ $post->category->name }}</a>
            @endif
        </p>

        <h1>{{ $post->title }}</h1>

        @if ($post->coverUrl())
            <img class="cover" src="{{ $post->coverUrl() }}" alt="{{ $post->title }}">
        @endif

        <div class="prose">
            {!! cms_filter('content.html', $post->body ?? '', $post) !!}
        </div>

        <p><a href="{{ route('blog.index') }}">← {{ __('blog::blog.all') }}</a></p>
    </article>
@endsection
