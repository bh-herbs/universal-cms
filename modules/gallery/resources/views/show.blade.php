@extends('theme::layouts.app')

@section('title', $album->title)
@section('meta_description', (string) $album->description)
@section('canonical', $album->url())
@section('meta_image', (string) $album->photos()->with('media')->first()?->previewUrl('large'))

@section('content')
    <section class="content">
        <h1>{{ $album->title }}</h1>
        @if ($album->description)
            <p>{!! nl2br(e($album->description)) !!}</p>
        @endif

        {!! $album->render() !!}

        <p><a href="{{ route('gallery.index') }}">← {{ __('gallery::gallery.all') }}</a></p>
    </section>
@endsection
