@extends('theme::layouts.app')

@section('title', __('gallery::gallery.title'))

@section('content')
    <section class="content">
        <h1>{{ __('gallery::gallery.title') }}</h1>

        @if ($albums->isEmpty())
            <p class="muted">{{ __('gallery::gallery.no_albums') }}</p>
        @else
            @include('gallery::styles')
            <ul class="gallery-albums">
                @foreach ($albums as $album)
                    @php($cover = $album->photos()->with('media')->first())
                    <li>
                        <a href="{{ $album->url() }}">
                            <span class="gallery-cover">
                                @if ($cover)
                                    <img src="{{ $cover->previewUrl('small') }}" alt="" loading="lazy">
                                @endif
                            </span>
                            <strong>{{ $album->title }}</strong>
                        </a>
                        <span class="muted">{{ __('gallery::gallery.count', ['count' => $album->photos_count]) }}</span>
                    </li>
                @endforeach
            </ul>

            @if ($albums->hasPages())
                <nav class="pagination" aria-label="{{ __('gallery::gallery.pages') }}">
                    @if ($albums->previousPageUrl())
                        <a href="{{ $albums->previousPageUrl() }}" rel="prev">← {{ __('gallery::gallery.previous') }}</a>
                    @endif
                    @if ($albums->hasMorePages())
                        <a href="{{ $albums->nextPageUrl() }}" rel="next">{{ __('gallery::gallery.next') }} →</a>
                    @endif
                </nav>
            @endif
        @endif
    </section>
@endsection
