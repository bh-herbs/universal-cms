{{-- Переключатель языков. У сайта с одним языком ничего не выводит. --}}
@if ($languages = cms_languages())
    <nav class="languages" aria-label="{{ __('languages.switcher') }}">
        <ul>
            @foreach ($languages as $language)
                <li><a href="{{ $language['url'] }}" lang="{{ $language['locale'] }}" hreflang="{{ $language['locale'] }}" title="{{ $language['name'] }}" @if ($language['current']) aria-current="true" @endif>{{ mb_strtoupper($language['locale']) }}<span class="languages-name"> {{ $language['name'] }}</span></a></li>
            @endforeach
        </ul>
    </nav>
@endif
