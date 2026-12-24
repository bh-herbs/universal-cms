@extends('theme::layouts.app')

@section('title', $query->text === '' ? __('search::search.title') : __('search::search.title_for', ['query' => $query->text]))

@push('head')
    <meta name="robots" content="noindex">
@endpush

@section('content')
    <section class="content search">
        <h1>{{ __('search::search.title') }}</h1>

        @include('search::form', ['value' => $query->text])

        @if ($query->isEmpty())
            <p class="muted">{{ __('search::search.hint', ['count' => $query::MIN_LENGTH]) }}</p>
        @elseif ($results->total() === 0)
            <p role="status">{{ __('search::search.empty', ['query' => $query->text]) }}</p>
        @else
            <p class="muted" role="status">{{ __('search::search.found', ['count' => $results->total()]) }}</p>

            @foreach ($results as $result)
                <article class="card search-result">
                    <h2><a href="{{ $result['url'] }}">{{ $result['title'] }}</a></h2>
                    @if ($result['date'])
                        <p class="muted"><time datetime="{{ $result['date']->toAtomString() }}">{{ cms_date($result['date'], __('search::search.date_format')) }}</time></p>
                    @endif
                    <p>{{ $result['text'] }}</p>
                </article>
            @endforeach

            {{ $results->links('search::pagination') }}
        @endif
    </section>
@endsection
