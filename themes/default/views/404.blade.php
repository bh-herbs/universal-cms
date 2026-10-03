@extends('theme::layouts.app')

@section('title', 'Страница не найдена')

@section('content')
    <section class="content">
        <h1>Страница не найдена</h1>
        <p>Возможно, она была удалена или адрес набран с ошибкой.</p>
        <p><a href="{{ url('/') }}">На главную</a></p>
    </section>
@endsection
