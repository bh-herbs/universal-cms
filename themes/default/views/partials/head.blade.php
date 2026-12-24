{{-- Теги <head>, общие для всех тем. Шаблон страницы уточняет их секциями: title, meta_description, canonical, meta_type, meta_image, meta_published. --}}
@php
    // Короткие секции Blade отдаёт уже экранированными, а здесь нужен обычный текст.
    $section = fn (string $name): string => html_entity_decode(trim($__env->yieldContent($name)), ENT_QUOTES | ENT_HTML5);
    $siteName = (string) cms_setting('site_name', config('app.name'));
    $page = (int) request()->query('page');
    $meta = [
        'title' => $section('title') ?: $siteName,
        'description' => $section('meta_description') ?: (string) cms_setting('site_description'),
        'url' => ($section('canonical') ?: url()->current()).($page > 1 ? '?page='.$page : ''),
        'type' => $section('meta_type') ?: 'website',
        'image' => $section('meta_image') ?: null,
        'published' => $section('meta_published') ?: null,
        // Адреса на других языках: язык => адрес. У второй страницы списка их нет, номера страниц в языках не совпадают.
        'alternates' => $page > 1 ? [] : app(\App\Cms\Alternates::class)->all(),
    ];
@endphp
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>{{ $meta['title'] === $siteName ? $siteName : $meta['title'].' — '.$siteName }}</title>
<meta name="description" content="{{ $meta['description'] }}">
{!! cms_filter('theme.head', '', $meta) !!}
