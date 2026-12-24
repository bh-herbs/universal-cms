@extends('theme::layouts.app')

@section('title', __('theme-default::site.not_found.title'))

@section('content')
    <section class="content">
        <h1>{{ __('theme-default::site.not_found.title') }}</h1>
        <p>{{ __('theme-default::site.not_found.text') }}</p>
        <p><a href="{{ url('/') }}">{{ __('theme-default::site.not_found.home') }}</a></p>
    </section>
@endsection
