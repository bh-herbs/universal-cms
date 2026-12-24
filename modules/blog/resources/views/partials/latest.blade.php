@if ($posts->isNotEmpty())
    <section class="content">
        <h2>{{ __('blog::blog.latest') }}</h2>
        @foreach ($posts as $post)
            @include('blog::partials.card', ['post' => $post])
        @endforeach
        <p><a href="{{ route('blog.index') }}">{{ __('blog::blog.all') }} →</a></p>
    </section>
@endif
