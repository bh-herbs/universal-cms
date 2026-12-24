@foreach ($forms as $form)
    <section class="content">
        <h2>{{ $form->name }}</h2>
        {!! $form->render() !!}
    </section>
@endforeach
