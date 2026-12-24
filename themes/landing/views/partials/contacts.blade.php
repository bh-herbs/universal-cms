@if ($details)
    <dl class="contact-details">
        @foreach ($details as $key => $value)
            <div>
                <dt>{{ __("theme-{$theme}::site.{$key}") }}</dt>
                <dd>
                    @if ($key === 'phone')
                        <a href="tel:{{ preg_replace('/[^+\d]/', '', $value) }}">{{ $value }}</a>
                    @elseif ($key === 'email')
                        <a href="mailto:{{ $value }}">{{ $value }}</a>
                    @else
                        {{ $value }}
                    @endif
                </dd>
            </div>
        @endforeach
    </dl>
@endif
