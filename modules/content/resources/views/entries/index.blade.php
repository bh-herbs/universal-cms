{{-- Запасной шаблон списка. Свой: themes/{тема}/views/entries/{ключ типа}/index.blade.php или entries/index.blade.php. --}}
@extends('theme::layouts.app')

@section('title', $type->title)

@section('content')
    <section class="content">
        <h1>{{ $type->title }}</h1>

        @forelse ($entries as $entry)
            @include('content::entries.card', ['entry' => $entry])
        @empty
            <p class="muted">{{ __('content::content.empty') }}</p>
        @endforelse

        {{ $entries->links('content::entries.pagination') }}
    </section>
@endsection
