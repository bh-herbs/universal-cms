@if (! empty($items))
    <nav class="{{ $class }}">
        <ul>
            @foreach ($items as $item)
                <li>
                    <a href="{{ $item['url'] }}" @if (! empty($item['new_tab'])) target="_blank" rel="noopener" @endif>{{ $item['label'] }}</a>
                    @if (! empty($item['children']))
                        <ul>
                            @foreach ($item['children'] as $child)
                                <li><a href="{{ $child['url'] }}" @if (! empty($child['new_tab'])) target="_blank" rel="noopener" @endif>{{ $child['label'] }}</a></li>
                            @endforeach
                        </ul>
                    @endif
                </li>
            @endforeach
        </ul>
    </nav>
@endif
