{{-- Запасной шаблон записи. Свой: themes/{тема}/views/entries/{ключ типа}/show.blade.php или entries/show.blade.php. --}}
@extends('theme::layouts.app')

@section('title', $entry->meta_title ?: $entry->title)
@section('meta_description', $entry->summary())
@section('canonical', $entry->url())
@section('meta_type', 'article')
@section('meta_image', (string) $entry->cover()?->url())
@section('meta_published', $entry->published_at->toAtomString())

@section('content')
    <article class="content">
        <h1>{{ $entry->title }}</h1>

        @include('content::entries.fields', ['rows' => $entry->rendered()])

        @if ($type->has_archive)
            <p><a href="{{ $type->url() }}">← {{ $type->title }}</a></p>
        @endif
    </article>
@endsection
