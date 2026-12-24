@extends('theme::layouts.app')

@section('title', $page->meta_title ?: $page->title)
@section('meta_description', (string) $page->meta_description)
@section('canonical', $page->url())

@section('content')
    <article class="content">
        @unless ($page->isHome())
            <h1>{{ $page->title }}</h1>
        @endunless

        <div class="prose">
            {!! cms_filter('content.html', $page->body ?? '', $page) !!}
        </div>
    </article>
@endsection
