<article class="card">
    @if ($post->coverUrl())
        <a href="{{ $post->url() }}"><img src="{{ $post->coverUrl() }}" alt="{{ $post->title }}" loading="lazy"></a>
    @endif
    <div>
        <p class="muted">
            {{ cms_date($post->published_at, __('blog::blog.date_format')) }}
            @if ($post->category)
                · <a href="{{ $post->category->url() }}">{{ $post->category->name }}</a>
            @endif
        </p>
        <h2><a href="{{ $post->url() }}">{{ $post->title }}</a></h2>
        @if ($post->excerpt)
            <p>{{ $post->excerpt }}</p>
        @endif
    </div>
</article>
