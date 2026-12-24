{{-- Блок главной страницы. Свой: themes/{тема}/views/entries/{ключ типа}/home.blade.php или entries/home.blade.php. --}}
@if ($entries->isNotEmpty())
    <section class="content">
        <h2>{{ $type->title }}</h2>
        @foreach ($entries as $entry)
            @include('content::entries.card', ['entry' => $entry])
        @endforeach
        @if ($type->has_archive)
            <p><a href="{{ $type->url() }}">{{ __('content::content.all', ['title' => $type->title]) }} →</a></p>
        @endif
    </section>
@endif
