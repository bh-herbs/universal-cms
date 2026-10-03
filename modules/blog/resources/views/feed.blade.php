{!! '<'.'?xml version="1.0" encoding="UTF-8"?>' !!}
<rss version="2.0">
    <channel>
        <title>{{ cms_setting('site_name') }}</title>
        <link>{{ route('blog.index') }}</link>
        <description>{{ cms_setting('site_description') }}</description>
        @foreach ($posts as $post)
            <item>
                <title>{{ $post->title }}</title>
                <link>{{ $post->url() }}</link>
                <guid>{{ $post->url() }}</guid>
                <pubDate>{{ $post->published_at->toRssString() }}</pubDate>
                @if ($post->excerpt)
                    <description>{{ $post->excerpt }}</description>
                @endif
            </item>
        @endforeach
    </channel>
</rss>
