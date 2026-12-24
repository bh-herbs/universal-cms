<link rel="canonical" href="{{ $meta['url'] }}">
@if (count($alternates = $meta['alternates'] ?? []) > 1)
@foreach ($alternates as $locale => $url)
<link rel="alternate" hreflang="{{ $locale }}" href="{{ $url }}">
@endforeach
@if ($main = $alternates[app(\App\Cms\Locales::class)->default()] ?? null)
<link rel="alternate" hreflang="x-default" href="{{ $main }}">
@endif
@endif
<meta property="og:type" content="{{ $meta['type'] }}">
<meta property="og:site_name" content="{{ cms_setting('site_name') }}">
<meta property="og:locale" content="{{ ['en' => 'en_US', 'ru' => 'ru_RU', 'uz' => 'uz_UZ'][app()->getLocale()] ?? app()->getLocale() }}">
<meta property="og:title" content="{{ $meta['title'] }}">
<meta property="og:url" content="{{ $meta['url'] }}">
@if ($meta['description'])
<meta property="og:description" content="{{ $meta['description'] }}">
@endif
@if ($image)
<meta property="og:image" content="{{ $image }}">
@endif
@if ($meta['published'])
<meta property="article:published_time" content="{{ $meta['published'] }}">
@endif
<meta name="twitter:card" content="{{ $image ? 'summary_large_image' : 'summary' }}">
@if ($twitter = cms_setting('seo_twitter'))
<meta name="twitter:site" content="{{ $twitter }}">
@endif
