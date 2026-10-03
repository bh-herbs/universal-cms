@if ($posts->isNotEmpty())
    <section class="content">
        <h2>Последние записи</h2>
        @foreach ($posts as $post)
            @include('blog::partials.card', ['post' => $post])
        @endforeach
        <p><a href="{{ route('blog.index') }}">Все записи →</a></p>
    </section>
@endif
