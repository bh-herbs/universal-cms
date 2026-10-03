@extends('theme::layouts.app')

@section('title', $post->meta_title ?: $post->title)
@section('meta_description', (string) ($post->meta_description ?: $post->excerpt))

@section('content')
    <article class="content">
        <p class="muted">
            <time datetime="{{ $post->published_at->toAtomString() }}">{{ $post->published_at->translatedFormat('j F Y') }}</time>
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

        <p><a href="{{ route('blog.index') }}">← Все записи</a></p>
    </article>
@endsection
