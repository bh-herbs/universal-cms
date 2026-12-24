@php($summary = $entry->summary())
<article class="card">
    @if ($cover = $entry->cover(inList: true))
        <a href="{{ $entry->url() }}" tabindex="-1" aria-hidden="true"><img src="{{ $cover->url() }}" alt="" loading="lazy"></a>
    @endif
    <div>
        <h2><a href="{{ $entry->url() }}">{{ $entry->title }}</a></h2>
        @foreach ($entry->rendered(inList: true) as $row)
            <p>{{ $row['field']->label }}: {!! $row['html'] !!}</p>
        @endforeach
        @if ($summary)
            <p>{{ $summary }}</p>
        @endif
    </div>
</article>
