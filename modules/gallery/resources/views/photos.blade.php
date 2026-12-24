@if ($photos->isEmpty())
    <p class="muted">{{ __('gallery::gallery.no_photos') }}</p>
@else
    @include('gallery::styles')
    <ul class="gallery" data-gallery data-close="{{ __('gallery::gallery.close') }}" data-previous="{{ __('gallery::gallery.previous') }}" data-next="{{ __('gallery::gallery.next') }}" data-label="{{ $album->title }}">
        @foreach ($photos as $photo)
            <li>
                <figure>
                    {{-- Без JavaScript ссылка просто открывает фото. --}}
                    <a href="{{ $photo->previewUrl('large') }}" @unless ($photo->alt()) aria-label="{{ __('gallery::gallery.photo', ['number' => $loop->iteration, 'total' => $loop->count]) }}" @endunless>
                        <img src="{{ $photo->previewUrl('small') }}" alt="{{ $photo->alt() }}" loading="lazy" @if ($photo->width) width="{{ $photo->width }}" height="{{ $photo->height }}" @endif>
                    </a>
                    @if ($photo->caption)
                        <figcaption>{{ $photo->caption }}</figcaption>
                    @endif
                </figure>
            </li>
        @endforeach
    </ul>
    @include('gallery::lightbox')
@endif
